<?php

namespace App\GenUI\Publishing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Queue-driver wrapper (genui.jobs.driver = queue). */
class RunExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 330;

    public function __construct(public string $exportId) {}

    public function handle(ExportService $exports): void
    {
        $exports->run($this->exportId);
    }
}
