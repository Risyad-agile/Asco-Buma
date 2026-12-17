<?php

namespace App\Exports\Concerns;

use Illuminate\Support\Collection;

trait SpreadsTocMonths
{
    /**
     * Expand one annual TOC row into 12 monthly rows with the SAME values.
     * The Power Report averages across months, so each month carries the
     * annual value. Record Start/End are at index 11 and 12.
     */
    protected function spreadMonths(array $base, $year): Collection
    {
        $year = $year ?: date('Y');
        return collect(range(1, 12))->map(function ($m) use ($base, $year) {
            $date = sprintf('%s-%02d-01', $year, $m); // same single-day style as now, per month
            $row = $base;
            $row[11] = $date; // Record Start YYYY-MM-DD
            $row[12] = $date; // Record End   YYYY-MM-DD
            return $row;
        });
    }
}