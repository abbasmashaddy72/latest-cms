<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Developer\Services\HorizonConfiguration;
use Throwable;

class HorizonProfile extends Command
{
    protected $signature = 'horizon:profile {--profile=small-shared} {--cpu=} {--ram=} {--mode=} {--reserve=} {--hosts=1} {--cluster-workers=32} {--peak-memory=256} {--dry-run} {--apply} {--reason=}';

    protected $description = 'Preview and validate a bounded Horizon profile; deliberate apply writes a config override.';

    public function handle(): int
    {
        try {
            $configuration = app(HorizonConfiguration::class);
            $input = [
                'profile' => $this->option('profile'),
                'cpu' => $this->option('cpu'),
                'ram' => $this->option('ram'),
                'mode' => $this->option('mode'),
                'reserve' => $this->option('reserve'),
                'hosts' => $this->option('hosts'),
                'cluster_workers' => $this->option('cluster-workers'),
                'peak_memory' => $this->option('peak-memory'),
            ];
            $profile = $configuration->preview($input);
            $this->line(json_encode($profile, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            if ($this->option('apply')) {
                if ($this->option('dry-run')) {
                    $this->error('Apply requires central context, a review reason and no dry-run flag.');

                    return self::FAILURE;
                }
                $configuration->apply($input, (string) $this->option('reason'));
                $this->info('Profile saved. Review config:cache, deploy it on every matching worker host, then horizon:terminate under process supervision. Running workers were not restarted.');
            }

            return $profile['queue_validation']['status'] === 'configuration_valid' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            Diagnostics::failure('developer', 'developer.console.failed', $exception);
            $this->error('Operation failed. Review the sanitized application incident log.');

            return self::FAILURE;
        }
    }
}
