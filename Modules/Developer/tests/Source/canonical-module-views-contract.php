<?php

declare(strict_types=1);

/** Dependency-free assertions that check the module view boundaries after removing legacy-app. */
$root = dirname(__DIR__, 4);
$checks = 0;
$check = static function (bool $ok, string $reason) use (&$checks): void {
    $checks++;

    if (! $ok) {
        fwrite(STDERR, "FAIL: {$reason}\n");

        exit(1);
    }
};
$read = static fn (string $path): string => file_get_contents($root . '/' . $path) ?: '';
$views = [
    'Filament' => [
        'modals/key-value', 'modals/data-item',
        'filament/footer/powered-by', 'filament/footer/loading-indicator',
        'filament/header/welcome_user', 'filament/header/tenant_sub_details',
        'filament/components/forms/browser-sessions', 'filament/resources/pages/view-no-form',
    ],
    'CMS' => ['livewire/contact-form'],
    'Comms' => ['emails/password'],
];

foreach ($views as $module => $names) {
    $viewDir = "Modules/{$module}/resources/views";
    $check(! is_dir("{$root}/{$viewDir}/legacy-app"), "{$module} has no legacy view search tree");
    $provider = $read("Modules/{$module}/app/Providers/{$module}ServiceProvider.php");
    $check(! str_contains($provider, 'View::addLocation('), "{$module} does not inject unnamespaced view search locations");

    foreach ($names as $name) {
        $check(is_file("{$root}/{$viewDir}/{$name}.blade.php"), "{$module} owns canonical {$name} template");
    }
}

$filament = $read('Modules/Filament/app/Providers/FilamentServiceProvider.php');
$check(str_contains($filament, "Livewire::component('filament-infrastructure.key-value-modal', KeyValueModal::class)"), 'modal registered under canonical module ID');
$modal = $read('Modules/Filament/app/Livewire/KeyValueModal.php');
$check(str_contains($modal, "view('filament-infrastructure::modals.key-value')"), 'modal class renders namespaced canonical template');
$check(str_contains($read('Modules/Filament/resources/views/modals/key-value.blade.php'), "@include('filament-infrastructure::modals.data-item'"), 'modal uses module-scoped data item template');
$settings = $read('Modules/Tenant/app/Providers/Internal/FilamentSettingsServiceProvider.php');

foreach (['filament.footer.powered-by', 'filament.header.welcome_user', 'filament.header.tenant_sub_details'] as $view) {
    $check(str_contains($settings, "filament-infrastructure::{$view}"), "hook references {$view} by namespace");
}
$check(str_contains($read('Modules/IAM/app/Livewire/CustomSessionComponent.php'), 'filament-infrastructure::filament.components.forms.browser-sessions'), 'IAM browser session view is namespaced');

$widgets = glob("{$root}/Modules/InCore/app/Filament/Widgets/*.php") ?: [];
$referencedWidgets = 0;

foreach ($widgets as $widget) {
    $source = file_get_contents($widget) ?: '';
    $check(! str_contains($source, 'components.modals.key-value-modal'), 'no legacy modal ID in ' . basename($widget));

    if (str_contains($source, "'filament-infrastructure.key-value-modal'")) {
        $referencedWidgets++;
    }
}
$check($referencedWidgets === 7, 'seven insurance statistics widgets use the canonical modal registration');
$check(! str_contains($read('Modules/Developer/tests/Source/module-ownership-final-contract.php'), '$relocations'), 'module ownership test no longer carries an old-to-new relocation map');

foreach (['CRM', 'InMotor', 'InHealth', 'InLife', 'InSME'] as $module) {
    foreach (glob("{$root}/Modules/{$module}/docs/*.md") ?: [] as $path) {
        $name = strtolower($module === 'InSME' ? 'sme' : ($module === 'InMotor' ? 'motor' : ($module === 'InHealth' ? 'health' : ($module === 'InLife' ? 'life' : 'crm'))));
        $mirror = "{$root}/resources/docs/1.0/{$name}-" . basename($path);

        if (is_file($mirror)) {
            $header = '<!-- Generated from Modules/' . $module . '/docs/' . basename($path) . '. Edit the source. -->' . "\n\n";
            $source = file_get_contents($path) ?: '';
            $frontMatter = preg_match('/\A---\R.*?\R---\R?/s', $source, $matches) === 1 ? $matches[0] : null;
            $expected = $frontMatter === null
                ? $header . $source
                : $frontMatter . "\n" . $header . substr($source, strlen($frontMatter));
            $check(file_get_contents($mirror) === $expected, "published documentation matches {$module}/" . basename($path));
        }
    }
}

echo "PASS: {$checks} canonical module view and documentation assertions\n";
