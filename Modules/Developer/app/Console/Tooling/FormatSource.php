<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Modules\Developer\Developer\SourceDiscovery;
use Symfony\Component\Process\Process;

class FormatSource extends Command
{
    protected $signature = 'infrastructure:format {--check : Check without writing} {--module= : Limit to one module}';

    protected $description = 'Format project PHP with the existing PHP-CS-Fixer configuration and its Filament-only fluent rule';

    public function handle(SourceDiscovery $sources): int
    {
        $module = $this->option('module');
        $directory = $module ? $sources->moduleDirectory((string) $module) : null;

        if ($module && $directory === null) {
            $this->error('Unknown module.');

            return self::FAILURE;
        }
        $binary = base_path('vendor/bin/php-cs-fixer');

        if (! is_file($binary)) {
            $this->error('Install the project development dependencies before running this command.');

            return self::FAILURE;
        }
        $arguments = [PHP_BINARY, $binary, 'fix', '--config=' . base_path('.php-cs-fixer.dist.php'), '--path-mode=intersection'];

        if ($this->option('check')) {
            $arguments[] = '--dry-run';
            $arguments[] = '--diff';
        }

        if ($directory !== null) {
            $arguments[] = $directory;
        }
        $process = new Process($arguments, base_path());
        $process->setTimeout(null);
        $exitCode = $process->run(function (string $type, string $output): void {
            $this->output->write($output);
        });

        return $exitCode === 0 ? self::SUCCESS : self::FAILURE;
    }
}
