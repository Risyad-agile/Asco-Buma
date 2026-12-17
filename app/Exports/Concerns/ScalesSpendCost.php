<?php

namespace App\Exports\Concerns;

use App\Models\AccountStyles;
use Illuminate\Support\Collection;

trait ScalesSpendCost
{
    /** caption => flag; captions whose Total Cost must be ÷1000 */
    protected ?Collection $spendDivideSet = null;

    /**
     * Scope-3 spend-based styles:
     *  - standard: acc_style_category = 'Scope 3 Spend-based'
     *  - custom cost styles: acc_style_xls_header = 'Cost (USD)'
     */
    protected function loadSpendDivideSet(): void
    {
        $this->spendDivideSet = AccountStyles::query()
            ->where('acc_style_category', 'Scope 3 Spend-based')
            ->orWhere('acc_style_xls_header', 'Cost (USD)')
            ->pluck('acc_style_caption')
            ->map(fn($c) => trim((string) $c))
            ->flip(); // keys = fast lookup
    }

    /** Divide by 1000 only for spend-based styles; otherwise return unchanged. */
    protected function scaleSpendCost(?string $caption, $cost): float
    {
        if ($this->spendDivideSet === null) {
            $this->loadSpendDivideSet();
        }

        $value = is_numeric($cost) ? (float) $cost : 0.0;

        return $this->spendDivideSet->has(trim((string) $caption))
            ? $value / 1000
            : $value;
    }

    /** True if this caption is a spend/cost style (value lives in cost, not quantity). */
    protected function isSpendStyle(?string $caption): bool
    {
        if ($this->spendDivideSet === null) {
            $this->loadSpendDivideSet();
        }
        return $this->spendDivideSet->has(trim((string) $caption));
    }

    /** Divide ALL Scope 3 values (quantity AND cost) by 1000. Other scopes unchanged. */
    protected function scaleScope3($scope, $value): float
    {
        $v = is_numeric($value) ? (float) $value : 0.0;
        return ((int) $scope === 3) ? $v / 1000 : $v;
    }
}
