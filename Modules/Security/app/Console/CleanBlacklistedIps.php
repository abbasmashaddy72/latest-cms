<?php

declare(strict_types=1);

namespace Modules\Security\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\Security\Models\BlacklistedIp;

class CleanBlacklistedIps extends Command
{
    protected $signature = 'firewall:clean';

    protected $description = 'Remove expired blacklisted IPs older than 30 days';

    public function handle()
    {
        $cutoffDate = Carbon::now()->subDays(30);
        $count = BlacklistedIp::whereNotNull('expires_at')->where('expires_at', '<', $cutoffDate)->delete();
        $this->info("🧹 Permanently deleted {$count} blacklisted IP(s) expired more than 30 days ago.");
    }
}
