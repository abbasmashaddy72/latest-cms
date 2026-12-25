<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Gate;
use Modules\Developer\Developer\SourceDiscovery;
use ReflectionClass;

class UpdateAuthServiceProvider extends Command
{
    protected $signature = 'infrastructure:policies {--module= : Inspect one installed module}';

    protected $aliases = ['update:auth-provider'];

    protected $description = 'Inspect policy registrations in model-owning module providers';

    public function handle(SourceDiscovery $sources): int
    {
        $missing = [];
        $rows = [];

        foreach ($sources->modules() as $module) {
            if ($this->option('module') && strcasecmp(basename($module), $this->option('module')) !== 0) {
                continue;
            }

            foreach ($sources->files([$module . '/app/Models']) as $file) {
                $source = $file->getContents();

                if (! preg_match('/namespace\s+([^;]+);/', $source, $namespace) || ! preg_match('/(?:^|\s)class\s+(\w+)/', $source, $class)) {
                    continue;
                }
                $model = trim($namespace[1]) . '\\' . $class[1];

                if (! class_exists($model) || (new ReflectionClass($model))
                    ->isAbstract()) {
                    continue;
                }
                $policy = Gate::getPolicyFor($model);

                if ($policy) {
                    $rows[] = [
                        basename($module),
                        $model,
                        $policy::class,
                    ];
                } elseif (is_file($module . '/app/Policies/' . $class[1] . 'Policy.php')) {
                    $missing[] = $model;
                }
            }
        }
        $this->table([
            'Module',
            'Model',
            'Registered policy',
        ], $rows);

        foreach ($missing as $model) {
            $this->error('Register the owning policy for ' . $model);
        }

        return $missing ? self::FAILURE : self::SUCCESS;
    }
}
