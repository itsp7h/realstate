<?php

namespace App\GenUI\Adapters\RealEstate;

use App\GenUI\Data\Dataset;
use App\GenUI\Schema\IntegerNode;
use App\GenUI\Schema\S;
use App\GenUI\Schema\StringNode;
use App\Models\Building;
use Illuminate\Support\Carbon;

/**
 * Shared plumbing for the real-estate datasets: parameter nodes and the
 * date-range defaults the app's own report pages use.
 *
 * Soft deletes: the core tables carry a deleted_at column but no model uses
 * the SoftDeletes trait yet (see the 2026_08_20 migration), so every page and
 * service reads all rows. These datasets do the same, so their figures agree
 * with the pages they mirror.
 */
abstract class RealEstateDataset extends Dataset
{
    /** Bills dated before this are "all history" for ledger/ageing defaults. */
    public const HISTORY_START = '2000-01-01';

    protected static function dateParam(string $description): StringNode
    {
        return S::date()->nullable()->describe($description);
    }

    protected static function idParam(string $description): IntegerNode
    {
        return S::int(1)->nullable()->describe($description);
    }

    protected static function limitParam(int $default = 500, int $max = 5000): IntegerNode
    {
        return S::int(1, $max)->nullable()->describe("Maximum rows returned (default {$default}).");
    }

    protected static function yearParam(): IntegerNode
    {
        return S::int(2000, 2100)->nullable()->describe('Calendar year (default: the current year).');
    }

    /**
     * date_from / date_to resolved exactly like ReportController::resolveDateRange:
     * from defaults to 1 January of this year (or $defaultFrom), to defaults to
     * today; both start-of-day.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function period(array $params, ?string $defaultFrom = null): array
    {
        $from = ! empty($params['date_from'])
            ? Carbon::parse($params['date_from'])
            : ($defaultFrom ? Carbon::parse($defaultFrom) : Carbon::now()->startOfYear());
        $to = ! empty($params['date_to'])
            ? Carbon::parse($params['date_to'])
            : Carbon::today();

        return [$from->startOfDay(), $to->startOfDay()];
    }

    protected static function periodMeta(Carbon $from, Carbon $to): array
    {
        return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')];
    }

    protected function limit(array $params, int $default = 500): int
    {
        return max(1, min((int) ($params['limit'] ?? $default), $this->maxRows()));
    }

    protected static function building(?int $id): ?Building
    {
        return $id ? Building::find($id) : null;
    }

    protected static function ymd(mixed $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        return $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : Carbon::parse($date)->format('Y-m-d');
    }
}
