<?php

declare(strict_types=1);

namespace Modules\Filament\Reports;

use Illuminate\Support\Facades\Storage;
use Modules\Filament\Models\GeneratedReport;
use RuntimeException;

class ReportCleanup
{
    public function prune(bool $dryRun = false): int
    {
        $query = GeneratedReport::where('expires_at', '<=', now());

        if ($dryRun) {
            return $query->count();
        }
        $count = 0;
        $query->chunkById(100, function ($reports) use (&$count): void {
            foreach ($reports as $report) {
                $disk = Storage::disk($report->disk);

                if ($disk->exists($report->path) && ! $disk->delete($report->path)) {
                    throw new RuntimeException('Expired report could not be removed. Its record was preserved for retry.');
                }
                $report->delete();
                $count++;
            }
        });

        return $count;
    }
}
