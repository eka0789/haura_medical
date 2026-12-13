<?php

namespace App\Console\Commands;

use App\Services\Simrs\MasterImportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Throwable;

class ImportSimrsMasterCommand extends Command
{
    protected $signature = 'simrs:import-master {type : icd10|icd9cm|kfa} {file : Path ke berkas CSV atau JSON}';

    protected $description = 'Impor massal referensi ICD-10, ICD-9-CM, atau Obat KFA ke database SIMRS.';

    public function handle(MasterImportService $importer): int
    {
        $type = (string) $this->argument('type');
        $file = (string) $this->argument('file');

        if (! File::exists($file) || ! File::isReadable($file)) {
            $this->error("Berkas tidak ditemukan atau tidak dapat dibaca: {$file}");

            return self::FAILURE;
        }

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $format = $ext === 'json' ? 'json' : 'csv';

        try {
            $result = $importer->import($type, File::get($file), $format);
            $this->info(sprintf(
                'Selesai impor %s (%s): %d baru, %d diperbarui, %d dilewati.',
                strtoupper($result['type']),
                strtoupper($result['format']),
                $result['imported'],
                $result['updated'],
                $result['skipped']
            ));

            foreach ($result['errors'] as $err) {
                $this->warn($err);
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Gagal impor master data: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
