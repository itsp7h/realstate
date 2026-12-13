<?php

namespace App\Console\Commands;

use App\GenUI\Display\DisplayService;
use App\GenUI\Publishing\ExportService;
use App\Models\GenUI\Activity;
use App\Models\GenUI\Snapshot;
use Illuminate\Console\Command;

/**
 * Retention for AI reports (scheduled daily): expired export files, the data
 * snapshots only those exports used, stale display sessions and old activity
 * rows. Snapshots saved on purpose (a document kept "as of" a date) stay.
 */
class PruneGenUI extends Command
{
    protected $signature = 'genui:prune';

    protected $description = 'Delete expired AI report exports, unused export snapshots, stale screens and old activity';

    public function handle(ExportService $exports, DisplayService $displays): int
    {
        $files = $exports->prune();
        $screens = $displays->prune();

        $days = max(1, (int) config('genui.storage.export_retention_days', 30));
        $snapshots = Snapshot::where('reason', 'export')->where('created_at', '<', now()->subDays($days))
            ->whereDoesntHave('exports', fn ($q) => $q->where('status', '!=', 'expired')->where('status', '!=', 'failed'))
            ->delete();

        $activity = Activity::where('created_at', '<', now()->subDays(max(7, (int) config('genui.storage.activity_retention_days', 180))))->delete();

        $this->info("Expired exports: {$files}; export snapshots: {$snapshots}; screens: {$screens['deleted_displays']}; "
            ."undelivered events: {$screens['expired_events']}; activity rows: {$activity}.");

        return self::SUCCESS;
    }
}
