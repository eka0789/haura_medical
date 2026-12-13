<?php

namespace App\Services\Simrs;

use App\Models\Simrs\IcdCode;
use App\Models\Simrs\Medicine;
use App\Models\User;
use App\Services\Audit\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;

class MasterImportService
{
    public function __construct(private readonly AuditTrailService $audit) {}

    /**
     * Bulk upsert ICD-10, ICD-9-CM, or KFA Formularium medicine records from CSV or JSON content.
     *
     * @return array{type: string, format: string, imported: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function import(string $type, string $content, string $format = 'csv', ?User $actor = null): array
    {
        $normalizedType = strtolower(trim($type));
        if (! in_array($normalizedType, ['icd10', 'icd9cm', 'kfa'], true)) {
            throw new DomainException("Tipe master '{$type}' tidak dikenali. Gunakan icd10, icd9cm, atau kfa.", 422);
        }

        $normalizedFormat = strtolower(trim($format));
        $rows = $normalizedFormat === 'json'
            ? $this->parseJson($content)
            : $this->parseCsv($content);

        if ($rows === []) {
            throw new DomainException('Berkas impor kosong atau tidak memiliki baris data yang valid.', 422);
        }

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        DB::transaction(function () use ($normalizedType, $rows, &$imported, &$updated, &$skipped, &$errors) {
            foreach ($rows as $index => $row) {
                $rowNo = $index + 1;
                $clean = [];
                foreach ($row as $k => $v) {
                    $clean[strtolower(trim((string) $k))] = is_string($v) ? trim($v) : $v;
                }

                if ($normalizedType === 'kfa') {
                    $code = strtoupper((string) ($clean['code'] ?? $clean['kode_obat'] ?? ''));
                    $kfaCode = (string) ($clean['kfa_code'] ?? $clean['kode_kfa'] ?? '');
                    $name = (string) ($clean['name'] ?? $clean['nama_obat'] ?? '');

                    if ($name === '' || ($code === '' && $kfaCode === '')) {
                        $skipped++;
                        $errors[] = "Baris {$rowNo}: wajib berisi name dan code/kfa_code.";

                        continue;
                    }

                    if ($code === '') {
                        $code = 'KFA-'.substr(preg_replace('/[^A-Za-z0-9]/', '', $kfaCode) ?: (string) $rowNo, 0, 24);
                    }

                    $allergensRaw = $clean['allergen_tags'] ?? '';
                    $allergens = is_array($allergensRaw)
                        ? $allergensRaw
                        : array_values(array_filter(array_map('trim', explode('|', (string) $allergensRaw))));

                    $existing = Medicine::query()->where('code', $code)->first();
                    $attrs = [
                        'kfa_code' => $kfaCode !== '' ? $kfaCode : ($existing?->kfa_code),
                        'name' => $name,
                        'category' => strtoupper((string) ($clean['category'] ?? 'OBAT')),
                        'unit' => strtoupper((string) ($clean['unit'] ?? $clean['satuan'] ?? 'TABLET')),
                        'is_formularium' => filter_var($clean['is_formularium'] ?? true, FILTER_VALIDATE_BOOLEAN),
                        'allergen_tags' => $allergens,
                        'min_stock' => max(0, (int) ($clean['min_stock'] ?? 20)),
                        'cost_price' => max(0, (float) ($clean['cost_price'] ?? 0)),
                        'sell_price' => max(0, (float) ($clean['sell_price'] ?? 0)),
                        'is_active' => true,
                    ];

                    if ($existing) {
                        $existing->update($attrs);
                        $updated++;
                    } else {
                        Medicine::create(['code' => $code] + $attrs);
                        $imported++;
                    }
                } else {
                    $system = $normalizedType === 'icd9cm' ? 'ICD-9-CM' : 'ICD-10';
                    $code = strtoupper((string) ($clean['code'] ?? $clean['kode'] ?? ''));
                    $description = (string) ($clean['description'] ?? $clean['nama_en'] ?? $clean['description_id'] ?? '');
                    $descriptionId = (string) ($clean['description_id'] ?? $clean['nama_id'] ?? $description);

                    if ($code === '' || ($description === '' && $descriptionId === '')) {
                        $skipped++;
                        $errors[] = "Baris {$rowNo}: wajib berisi code dan description.";

                        continue;
                    }

                    $existing = IcdCode::query()->where('system', $system)->where('code', $code)->first();
                    if ($existing) {
                        $existing->update([
                            'description' => $description !== '' ? $description : $descriptionId,
                            'description_id' => $descriptionId !== '' ? $descriptionId : $description,
                            'is_active' => true,
                        ]);
                        $updated++;
                    } else {
                        IcdCode::create([
                            'system' => $system,
                            'code' => $code,
                            'description' => $description !== '' ? $description : $descriptionId,
                            'description_id' => $descriptionId !== '' ? $descriptionId : $description,
                            'is_active' => true,
                        ]);
                        $imported++;
                    }
                }
            }
        });

        $this->audit->record(
            action: 'simrs.master.bulk_imported',
            module: 'master_data',
            auditableType: $normalizedType === 'kfa' ? Medicine::class : IcdCode::class,
            auditableId: null,
            newValues: [
                'type' => $normalizedType,
                'format' => $normalizedFormat,
                'imported' => $imported,
                'updated' => $updated,
                'skipped' => $skipped,
            ],
            actor: $actor
        );

        return [
            'type' => $normalizedType,
            'format' => $normalizedFormat,
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => array_slice($errors, 0, 20),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseJson(string $content): array
    {
        $decoded = json_decode(trim($content), true);
        if (! is_array($decoded)) {
            throw new DomainException('Format JSON tidak valid.', 422);
        }

        if (isset($decoded['data']) && is_array($decoded['data'])) {
            $decoded = $decoded['data'];
        }

        return array_values(array_filter($decoded, fn ($row) => is_array($row)));
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function parseCsv(string $content): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];
        $lines = array_values(array_filter($lines, fn ($l) => trim($l) !== ''));
        if (count($lines) < 2) {
            return [];
        }

        $firstLine = preg_replace('/^\xEF\xBB\xBF/', '', $lines[0]) ?? $lines[0];
        $delimiter = str_contains($firstLine, ';') && ! str_contains($firstLine, ',') ? ';' : ',';
        $headers = str_getcsv($firstLine, $delimiter);
        $headers = array_map(fn ($h) => trim((string) $h), $headers);

        $rows = [];
        for ($i = 1, $len = count($lines); $i < $len; $i++) {
            $values = str_getcsv($lines[$i], $delimiter);
            if ($values === [null] || $values === []) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $idx => $key) {
                if ($key === '') {
                    continue;
                }
                $assoc[$key] = trim((string) ($values[$idx] ?? ''));
            }
            if ($assoc !== []) {
                $rows[] = $assoc;
            }
        }

        return $rows;
    }
}
