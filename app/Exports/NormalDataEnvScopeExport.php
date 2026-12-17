<?php

namespace App\Exports;

use App\Models\DataEnv;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use App\Exports\Concerns\ScalesSpendCost;

class NormalDataEnvScopeExport implements FromQuery, WithHeadings, WithTitle, WithMapping, WithColumnFormatting
{
    use ScalesSpendCost;
    protected array $ids;

    public function __construct(array $ids)
    {
        $this->ids = $ids;
    }

    public function headings(): array
    {
        return [
            // 'Organization Link',
            'Organization',
            'Location',
            // 'Location Ref',
            // 'Account Style Link',
            'Account Style Caption',
            // 'Account Subtype',
            'Account Number',
            'Account Reference',
            'Account Supplier',
            // 'Account Reader',
            'Record Start YYYY-MM-DD',
            'Record End YYYY-MM-DD',

            'Quantity',
            'Total cost (incl. Tax) in local currency',

            // 'Record Billing Type',
            // 'Record Subtype',
            // 'Record Entry Method',

            'Record Reference',
            'Record Invoice Number',
            'Record Data Quality',
        ];
    }

    public function query()
    {
        return DataEnv::query()
            ->whereIn('id', $this->ids)
            ->orderBy('id');
    }

    // ✅ This forces Excel to treat dates as real dates (not text)
    public function map($row): array
    {
        // ÷1000 for ALL Scope 3 (quantity + cost); other scopes unchanged
        $quantity  = $this->scaleScope3($row->scope, $row->quantity);
        $totalCost = $this->scaleScope3($row->scope, $row->total_cost_incl_tax_local_currency);

        return [
            'PT. Buma International Group Tbk.',
            $row->location,
            $row->account_style_caption,
            $row->account_number,
            $row->account_reference,
            $row->account_supplier,
            $row->record_start ? substr($row->record_start, 0, 10) : '',
            $row->record_end   ? substr($row->record_end, 0, 10) : '',
            $quantity,     // ÷1000 if scope 3
            $totalCost,    // ÷1000 if scope 3
            $row->record_reference,
            $row->record_invoice_number,
            $row->record_data_quality ?? 'Actual',
        ];
    }

    public function columnFormats(): array
    {
        return [];
    }

    public function title(): string
    {
        return 'Records to load';
    }
}
