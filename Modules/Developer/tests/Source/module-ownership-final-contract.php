<?php

declare(strict_types=1);

/** Standalone source compatibility checks; deliberately no Laravel/vendor dependencies. */
$root = dirname(__DIR__, 4);
$assertions = 0;
$check = function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;

    if (! $condition) {
        fwrite(STDERR, "FAILED: {$message}\n");

        exit(1);
    }
};
$file = fn (string $path): string => file_get_contents($root . '/' . $path) ?: '';
$canonicalFiles = [
    'Modules/IAM/resources/views/livewire/custom-session-component.blade.php',
    'Modules/Filament/resources/views/modals/key-value.blade.php',
    'Modules/Filament/resources/views/modals/data-item.blade.php',
    'Modules/Filament/resources/views/components/ui/searchable-select.blade.php',
    'Modules/Filament/resources/views/filament/components/forms/browser-sessions.blade.php',
    'Modules/Filament/resources/views/filament/footer/powered-by.blade.php',
    'Modules/Filament/resources/views/filament/footer/loading-indicator.blade.php',
    'Modules/Filament/resources/views/filament/header/welcome_user.blade.php',
    'Modules/Filament/resources/views/filament/header/tenant_sub_details.blade.php',
    'Modules/Filament/resources/views/filament/resources/pages/view-no-form.blade.php',
    'Modules/Comms/resources/views/emails/password.blade.php',
    'Modules/CMS/resources/views/livewire/contact-form.blade.php',
    'Modules/Filament/resources/stubs/policy.stub',
];

foreach (['card', 'info-table', 'section', 'table', 'layouts/base'] as $name) {
    $canonicalFiles[] = "Modules/Base/resources/views/components/pdf/{$name}.blade.php";
}

foreach (['atharv-assurance', 'be-wealthy', 'capital-expert', 'policy-depot', 'vahan-dekho'] as $name) {
    $canonicalFiles[] = "Modules/Tenant/database/seeders/assets/tenants/{$name}-logo.png";
}

foreach ($canonicalFiles as $path) {
    $check(is_file($root . '/' . $path), "missing canonical module file {$path}");
}
$check(! is_dir($root . '/Modules/Filament/resources/views/legacy-app'), 'Filament has no legacy view directory');
$check(! is_dir($root . '/Modules/CMS/resources/views/legacy-app'), 'CMS has no legacy view directory');
$check(! is_dir($root . '/Modules/Comms/resources/views/legacy-app'), 'Comms has no legacy view directory');
$check(is_file($root . '/Modules/Support/resources/views/components/whatsapp-support.blade.php'), 'Support owns the WhatsApp component');
$check(str_contains($file('resources/views/components/whatsapp-support.blade.php'), "view()->exists('support::components.whatsapp-support')"), 'root WhatsApp shim has a safe disabled-module fallback');
$check(str_contains($file('Modules/IAM/app/Livewire/CustomSessionComponent.php'), 'iam::livewire.custom-session-component'), 'IAM Livewire uses its namespaced view');
$check(str_contains($file('Modules/Filament/app/View/Components/Ui/SearchableSelect.php'), 'filament-infrastructure::components.ui.searchable-select'), 'Filament searchable-select uses its namespaced view');
$check(! str_contains($file('Modules/Filament/app/Providers/FilamentServiceProvider.php'), 'View::addLocation('), 'Filament resolves views by module namespace only');
$check(! str_contains($file('Modules/CMS/app/Providers/CMSServiceProvider.php'), 'View::addLocation('), 'CMS resolves views by module namespace only');
$check(! str_contains($file('Modules/Comms/app/Providers/CommsServiceProvider.php'), 'View::addLocation('), 'Comms resolves views by module namespace only');
$check(str_contains($file('Modules/Tenant/app/Providers/Internal/FilamentSettingsServiceProvider.php'), 'filament-infrastructure::filament.footer.powered-by'), 'Filament render hooks resolve owned views');
$check(str_contains($file('Modules/IAM/app/Livewire/CustomSessionComponent.php'), 'filament-infrastructure::filament.components.forms.browser-sessions'), 'IAM browser sessions view resolves Filament module namespace');
$check(str_contains($file('Modules/Filament/resources/views/modals/key-value.blade.php'), 'filament-infrastructure::modals.data-item'), 'Key value modal includes module-owned recursive data item');
$check(str_contains($file('Modules/Base/app/Providers/BaseServiceProvider.php'), 'Blade::anonymousComponentPath'), 'Base PDF component resolver');
$check(str_contains($file('Modules/Support/app/Providers/SupportServiceProvider.php'), "'support'"), 'Support views registration');
$check(str_contains($file('Modules/Filament/app/Console/Developer/GenerateModulePolicies.php'), "module_path('Filament', 'resources/stubs/policy.stub')"), 'policy stub located by module');
$check(str_contains($file('resources/css/pdf.css'), 'Modules/Base/resources/views/components/pdf'), 'PDF Tailwind scans Base components');
$check(count(glob($root . '/database/migrations/*.php') ?: []) === 5, 'five framework cache and queue migrations retained at root');
$check(is_file($root . '/public/css/pdf.css') && is_file($root . '/public/assets/js/commission-comparison.js'), 'published PDF and commission assets remain available');
$check(is_file($root . '/scripts/bootstrap.sh'), 'long-term locked bootstrap helper is retained');
$check(is_file($root . '/scripts/README.md') && is_file($root . '/scripts/database/README.md') && is_file($root . '/scripts/maintenance/README.md'), 'scripts directory and planning areas are retained');
$check(is_file($root . '/scripts/verification/audit_migrations.php') && is_file($root . '/scripts/verification/audit_published_docs.php'), 'long-term source auditors are retained');
$check(! is_file($root . '/Modules/CMS/resources/views/checkout/create.blade.php') && ! is_file($root . '/Modules/CMS/resources/views/checkout/show.blade.php'), 'unreferenced CMS legacy checkout forwarding views removed');
$check(! str_contains($file('Modules/CRM/config/config.php'), 'PRESALES_MAP_PROVIDER'), 'CRM no longer uses obsolete pre-sales environment key');
$check(str_contains($file('Modules/CRM/config/config.php'), 'CRM_MAP_PROVIDER') && str_contains($file('.env.example'), 'CRM_MAP_PROVIDER=openstreet_map'), 'CRM location provider uses canonical enum-compatible configuration');
$modules = ['Acct', 'AI', 'Base', 'CMS', 'Comms', 'CRM', 'Developer', 'Filament', 'HRM', 'IAM', 'InCore', 'InHealth', 'InLife', 'InMotor', 'InSME', 'Payment', 'Portal', 'Security', 'Support', 'Tenant'];

foreach ($modules as $module) {
    $check(is_file("{$root}/Modules/{$module}/composer.json"), "missing manifest for {$module}");
}
echo "PASS: {$assertions} standalone module ownership assertions\n";
