<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\LeaseContract;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Leases here renew by themselves: a contract keeps running, term after term,
 * until someone terminates it. This moves the end date of every contract that
 * has run out on by however many terms it takes to cover today.
 *
 * It leaves alone a contract that was terminated, and one that a later
 * contract on the same unit has replaced.
 */
class RenewLeases extends Command
{
    protected $signature = 'leases:auto-renew
                            {--dry-run : List what would be renewed without saving anything}';

    protected $description = 'Roll over every lease past its end date that has not been terminated';

    public function handle(): int
    {
        $today  = Carbon::today();
        $dryRun = (bool) $this->option('dry-run');
        $renewed = 0;

        LeaseContract::query()->dueForRenewal($today)->orderBy('id')->get()
            ->each(function (LeaseContract $lease) use ($today, $dryRun, &$renewed) {
                $ref = $lease->lease_agreement_no ?: '#'.$lease->id;

                if ($successor = $lease->successor()) {
                    $this->line(sprintf('  skip  %s — replaced by %s', $ref, $successor->lease_agreement_no ?: '#'.$successor->id));

                    return;
                }

                $from = $lease->lease_end_date->format('d M Y');
                $plan = $lease->plannedRenewal($today);

                if ($plan === null) {
                    return;
                }

                $terms = $dryRun ? $plan['terms'] : $lease->renewIfDue($today);
                $end   = $plan['end'];

                if ($terms > 0) {
                    $renewed++;
                    $this->line(sprintf('  renew %s — %s: %s → %s (%d term%s)',
                        $ref, $lease->tenant_name, $from, $end->format('d M Y'), $terms, $terms === 1 ? '' : 's'));
                }
            });

        $verb = $dryRun ? 'would be renewed' : 'renewed';
        $this->info("{$renewed} lease(s) {$verb}.");

        if (! $dryRun && $renewed > 0) {
            AuditLog::record('auto-renewed', 'LeaseContract', null, "{$renewed} lease(s)");
        }

        return self::SUCCESS;
    }
}
