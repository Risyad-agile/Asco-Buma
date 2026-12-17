<?php

namespace App\Exports;

use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class SetupCustomFactorsExport implements FromCollection, WithHeadings
{
    protected int $companyId;
    protected array $records;
    protected string $orgName;
    protected string $assocLink;

    public function __construct(int $companyId, array $records = [])
    {
        $this->companyId = $companyId;
        $this->records   = $records;

        $company = DB::table('companies')->where('id', $companyId)->first(['org_link', 'comp_name']);
        $this->orgName   = $company->comp_name ?? '';
        $this->assocLink = $company->org_link ?? '';
    }

    public function collection()
    {
        $ef = fn($v) => $v === null ? '' : $v;
        $rows = [];
        foreach ($this->records as $d) {
            $d = (array) $d;
            $n = strtoupper(trim((string)($d['name'] ?? '')));
            $scope = str_starts_with($n, 'S1') ? 'Scope 1'
                   : (str_starts_with($n, 'S2') ? 'Scope 2'
                   : (str_starts_with($n, 'S3') ? 'Scope 3' : ''));

            $country = trim(explode(',', (string)($d['country'] ?? ''))[0]);
            $state   = trim(explode(',', (string)($d['state']   ?? ''))[0]);
            $city    = trim(explode(',', (string)($d['city']    ?? ''))[0]);
            if ($city !== '' && $state === '') $city = '';

            $dt   = trim((string)($d['dataType'] ?? ''));
            $from = !empty($d['effectiveFrom']) ? date('Y/m/d', strtotime($d['effectiveFrom'])) : '';
            $to   = !empty($d['effectiveTo'])   ? date('Y/m/d', strtotime($d['effectiveTo']))   : '';

            $rows[] = [
                'CREATE', $this->orgName, $this->assocLink, '',      // Action, Organization, Associate_Link, Factor_Link (blank)
                $country, $state, $city,
                $ef($d['factorSet'] ?? ''), $scope,
                $dt, '', $dt, $dt,                                   // Data Type, Sub Type(blank), Name, Description
                $ef($d['totalCO2ePerUnit'] ?? ''), $ef($d['cO2KgCO2ePerUnit'] ?? ''), $ef($d['cH4KgCO2ePerUnit'] ?? ''),
                $ef($d['n2OKgCO2ePerUnit'] ?? ''), $ef($d['bioCO2KgCO2ePerUnit'] ?? ''), $ef($d['indirectCO2eKgCO2ePerUnit'] ?? ''),
                $ef($d['energyGJPerUnit'] ?? ''), $ef($d['massKgPerUnit'] ?? ''), $ef($d['volumeLPerUnit'] ?? ''),
                $ef($d['areaM2PerUnit'] ?? ''), $ef($d['distanceMPerUnit'] ?? ''),
                $from, $to, $from, $to,                              // Effective & Published From/To
                $ef($d['reviewOn'] ?? ''), $ef($d['factorSource'] ?? ''), $ef($d['notes'] ?? ''),
            ];
        }
        return collect($rows);
    }

    public function headings(): array
    {
        return [
            'Action','Organization','Associate_Link','Factor_Link','Country','State','City','Factor Set','Scope',
            'Data Type','Sub Type','Name','Description','Total CO2e(kgCO2e/unit)','CO2(kgCO2e/unit)','CH4(kgCO2e/unit)',
            'N2O(kgCO2e/unit)','BioCO2','Indirect CO2e(kgCO2e/unit)','Energy(GJ)/unit','Mass(Kg)/unit','Volumn(L)/unit',
            'Area(m2)/unit','Distance(m)/unit','Effective_From','Effective_To','Published_From','Published_To',
            'Review_On','Factor_Source','Notes',
        ];
    }
}
