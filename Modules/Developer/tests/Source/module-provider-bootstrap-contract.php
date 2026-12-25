<?php

declare(strict_types=1);

$root = dirname(__DIR__, 4);
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (! $condition) {
        $failures[] = $message;
    }
};

$files = glob($root . '/Modules/*/app/Providers/*ServiceProvider.php') ?: [];
$expect(count($files) === 21, 'Expected 21 module owners.');

foreach ($files as $file) {
    $source = file_get_contents($file);
    $owner = basename(dirname(dirname(dirname(dirname($file)))));
    $expect(str_contains($source, 'extends ModuleServiceProvider'), $owner . ': shared lifecycle');
    $expect(! preg_match('/public function (register|boot)\(/', $source), $owner . ': no final-method overrides');
}

$base = file_get_contents($root . '/Modules/Base/app/Modules/ModuleServiceProvider.php');
$expect(str_contains($base, "config('modules.auto-discover.migrations', true)"), 'nwidart migration registration');
$expect(str_contains($base, "config('modules.auto-discover.translations', false)"), 'nwidart translation registration');
$bootstrap = file_get_contents($root . '/bootstrap/app.php');
$expect(str_contains($bootstrap, 'Facade::getFacadeApplication()'), 'early reporting guard');
$expect(! str_contains($bootstrap, "Context::get('request_id')"), 'bootstrap context must not call a facade');
$role = file_get_contents($root . '/Modules/IAM/app/Filament/Resources/RoleResource.php');
$view = file_get_contents($root . '/Modules/IAM/app/Filament/Resources/RoleResource/Pages/ViewRole.php');
$expect(! str_contains($role, 'function infolist('), 'remove Role Infolist');
$expect(str_contains($view, 'RoleResource::form($schema)->disabled()'), 'view uses read-only edit form');
$manifest = json_decode(file_get_contents($root . '/Modules/Comms/module.json'), true, flags: JSON_THROW_ON_ERROR);
$permissions = array_column($manifest['custom_permissions'], 'name');
foreach (['force_delete_message::automation', 'force_delete_any_message::automation', 'reorder_message::automation', 'replicate_message::automation', 'restore_any_message::automation'] as $permission) {
    $expect(! in_array($permission, $permissions, true), $permission . ' is retired');
}
foreach (['delete_event_campaign', 'create_event_campaign', 'trigger_event_campaign'] as $permission) {
    $expect(in_array($permission, $permissions, true), $permission . ' retains existing authorization');
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo 'Module providers, early bootstrap, read-only roles, and permission contract OK.' . PHP_EOL;
