<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\SetupCustomFactorsExport;
use App\Services\IntegrationLogger;

class ExportEF extends Command
{
    protected $signature = 'export:data-ef {companyId} {--seed}';
    protected $description = 'CREATE-only custom-factor export. Pushes only NEW factors; --seed records current Envizi factors as exported without uploading.';

    public function handle(IntegrationLogger $logger)
    {
        $companyId = (int) $this->argument('companyId');
        $seed = (bool) $this->option('seed');

        $run = $logger->start(['run_type' => 'EF_EXPORT', 'source' => 'EF']);
        $this->info($seed ? "EF Seed (record existing as exported)..." : "Start EF Pipeline (CREATE-only)...");

        $connector = app(\App\Services\ConnectorService::class);
        $efData = $connector->fetchEFFromSource($companyId);
        $this->info("Fetched EF rows: " . count($efData));
        $logger->log($run, 'fetch_ef', 'Fetch EF', ['rows' => count($efData)]);

        $connector->setDynamicConnection($companyId);
        $db = DB::connection('dynamic');

        $baseKey  = fn($dt) => preg_replace('/^\s*\d+\s*-\s*/', '', trim((string) $dt));
        $regionOf = function ($country, $state, $city) {
            $c = trim(explode(',', (string) $country)[0]);
            $s = trim(explode(',', (string) $state)[0]);
            $t = trim(explode(',', (string) $city)[0]);
            if ($t !== '' && $s === '') $t = '';
            return "$c|$s|$t";
        };
        $dstr = fn($d) => substr((string) $d, 0, 10); // YYYY-MM-DD

        // registered-datatype whitelist (= Envizi data config)
        $validTypes = $db->table('ef_factor_links')->pluck('data_type_key')
            ->map(fn($k) => trim((string) $k))->flip();

        // --- normalize API, skip unregistered (warn), dedup identical ---
        $warnMismatch = [];
        $warnSkipped  = [];
        $byIdentity = [];
        foreach ($efData as $d) {
            $d = (array) $d;
            $base = $baseKey($d['dataType'] ?? '');
            if (!$validTypes->has($base)) { $warnMismatch[$base] = true; continue; }
            $reg  = $regionOf($d['country'] ?? '', $d['state'] ?? '', $d['city'] ?? '');
            $from = $dstr($d['effectiveFrom'] ?? '');
            $to   = $dstr($d['effectiveTo'] ?? '');
            $d['_base'] = $base; $d['_reg'] = $reg; $d['_from'] = $from; $d['_to'] = $to;
            $id = "$base|$reg|$from|$to";
            if (!isset($byIdentity[$id])) $byIdentity[$id] = $d;
            else $warnSkipped[$base] = true; // exact duplicate in API
        }

        // --- what already exists in Envizi (data_ef) ---
        $existing = [];
        $existingRanges = [];
        foreach ($db->table('data_ef')->get() as $r) {
            $base = $baseKey($r->data_type);
            $reg  = $regionOf($r->country, $r->state, $r->city);
            $from = $dstr($r->effective_from); $to = $dstr($r->effective_to);
            $existing["$base|$reg|$from|$to"] = true;
            $existingRanges["$base|$reg"][] = [$from, $to];
        }

        // --- choose rows to push (overlap-guarded) ---
        $cand = array_values($byIdentity);
        usort($cand, fn($a, $b) => [$a['_base'], $a['_reg'], $a['_from']] <=> [$b['_base'], $b['_reg'], $b['_from']]);

        $toPush = [];
        $keptRanges = $existingRanges;
        foreach ($cand as $d) {
            $id  = "{$d['_base']}|{$d['_reg']}|{$d['_from']}|{$d['_to']}";
            if (!$seed && isset($existing[$id])) continue; // already in Envizi
            $grp = "{$d['_base']}|{$d['_reg']}";
            $clash = false;
            foreach (($keptRanges[$grp] ?? []) as [$kf, $kt]) {
                if ($d['_from'] <= $kt && $kf <= $d['_to']) { $clash = true; break; }
            }
            if ($clash) { $warnSkipped[$d['_base']] = true; continue; }
            $toPush[] = $d;
            $keptRanges[$grp][] = [$d['_from'], $d['_to']];
        }

        // --- map an API record to a data_ef row (exported) ---
        $ts = now()->toDateTimeString();
        $mapRow = function ($d) use ($dstr, $ts) {
            $utc = fn($x) => !empty($x) ? date('Y-m-d H:i:s', strtotime($x)) : null;
            return [
                'parent_region' => $d['parentRegion'] ?? null,
                'country' => $d['country'] ?? null, 'city' => $d['city'] ?? null, 'state' => $d['state'] ?? null,
                'data_type' => $d['dataType'] ?? null, 'factor_set' => $d['factorSet'] ?? null,
                'subtype' => $d['subtype'] ?? null, 'name' => $d['name'] ?? null, 'description' => $d['description'] ?? null,
                'total_co2e_per_unit' => $d['totalCO2ePerUnit'] ?? null,
                'co2_kg_co2e_per_unit' => $d['cO2KgCO2ePerUnit'] ?? null,
                'ch4_kg_co2e_per_unit' => $d['cH4KgCO2ePerUnit'] ?? null,
                'n2o_kg_co2e_per_unit' => $d['n2OKgCO2ePerUnit'] ?? null,
                'bio_co2_kg_co2e_per_unit' => $d['bioCO2KgCO2ePerUnit'] ?? null,
                'indirect_co2e_kg_per_unit' => $d['indirectCO2eKgCO2ePerUnit'] ?? null,
                'energy_gj_per_unit' => $d['energyGJPerUnit'] ?? null,
                'mass_kg_per_unit' => $d['massKgPerUnit'] ?? null,
                'volume_l_per_unit' => $d['volumeLPerUnit'] ?? null,
                'area_m2_per_unit' => $d['areaM2PerUnit'] ?? null,
                'distance_m_per_unit' => $d['distanceMPerUnit'] ?? null,
                'uncertainty_factor' => $d['uncertaintyFactor'] ?? null,
                'category1' => $d['category1'] ?? null, 'category2' => $d['category2'] ?? null,
                'category3' => $d['category3'] ?? null, 'category4' => $d['category4'] ?? null,
                'category5' => $d['category5'] ?? null, 'epa_source_site_ratio' => $d['epaSourceSiteRatio'] ?? null,
                'effective_from' => $dstr($d['effectiveFrom'] ?? '') ?: null,
                'effective_to' => $dstr($d['effectiveTo'] ?? '') ?: null,
                'review_on' => $d['reviewOn'] ?? null, 'factor_source' => $d['factorSource'] ?? null,
                'notes' => $d['notes'] ?? null, 'is_active' => 1,
                'created_utc_date' => $utc($d['createdUtcDate'] ?? null),
                'modified_utc_date' => $utc($d['modifiedUtcDate'] ?? null),
                'export_status' => 'exported', 'exported_at' => $ts,
                'created_at' => $ts, 'updated_at' => $ts,
            ];
        };

        $recorded = 0;

        if ($seed) {
            foreach (array_chunk(array_map($mapRow, $toPush), 200) as $chunk) $db->table('data_ef')->insert($chunk);
            $recorded = count($toPush);
            $this->info("✅ Seeded {$recorded} existing factors as exported (no upload).");
        } elseif (empty($toPush)) {
            $this->info("No new custom factors to create.");
        } else {
            // pack so no file repeats a (data type + region)
            $files = [];
            foreach ($toPush as $d) {
                $grp = "{$d['_base']}|{$d['_reg']}";
                $placed = false;
                foreach ($files as &$f) { if (!isset($f['seen'][$grp])) { $f['seen'][$grp] = true; $f['rows'][] = $d; $placed = true; break; } }
                unset($f);
                if (!$placed) $files[] = ['seen' => [$grp => true], 'rows' => [$d]];
            }

            $prefix = rtrim(env('AWS_AGILE_POC_PREFIX', ''), '/') . '/';
            $uploaded = [];
            foreach ($files as $i => $f) {
                $label = $i === 0 ? 'CREATE' : 'CREATE_' . ($i + 1);
                $filename = 'Setup_Custom_Factors_' . $label . '_' . now()->format('Ymd_His') . '.xlsx';
                $localPath = 'ef_exports/' . $filename;
                Excel::store(new SetupCustomFactorsExport($companyId, $f['rows']), $localPath, 'local');
                $this->info("⚙ {$label}: " . count($f['rows']) . " factors");
                try {
                    Storage::disk('s3_agile_poc')->put($prefix . $filename, Storage::disk('local')->get($localPath));
                    $this->info("☁ Uploaded: {$filename}");
                    $uploaded = array_merge($uploaded, $f['rows']);
                    $logger->log($run, 's3_uploaded', 'Uploaded', ['file' => $filename, 'rows' => count($f['rows'])]);
                } catch (\Throwable $e) {
                    $this->error("❌ Upload failed {$filename}: " . $e->getMessage());
                    $logger->log($run, 's3_failed', 'Upload failed', ['file' => $filename, 'error' => $e->getMessage()], 'error');
                }
            }
            if (!empty($uploaded)) {
                foreach (array_chunk(array_map($mapRow, $uploaded), 200) as $chunk) $db->table('data_ef')->insert($chunk);
                $recorded = count($uploaded);
                $this->info("✅ Recorded {$recorded} new factors as exported.");
            }
        }

        if (!empty($warnMismatch)) {
            $this->warn(count($warnMismatch) . " data type(s) in API NOT registered in Envizi (skipped, not stored):");
            foreach (array_keys($warnMismatch) as $t) $this->line("   - {$t}");
        }
        if (!empty($warnSkipped)) {
            $this->warn(count($warnSkipped) . " data type(s) had duplicate/overlapping ranges (extra skipped):");
            foreach (array_keys($warnSkipped) as $t) $this->line("   - {$t}");
        }

        $logger->success($run, ['recorded' => $recorded]);
        $this->info("EF Pipeline Done.");
        return self::SUCCESS;
    }
}
