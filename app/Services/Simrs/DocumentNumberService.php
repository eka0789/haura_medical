<?php

namespace App\Services\Simrs;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DocumentNumberService
{
    /**
     * Atomically allocates the next monotonic document number for a prefix
     * without wrapping at 4 digits or colliding on empty-prefix races.
     */
    public function next(string $prefix, int $padLength = 4, ?callable $seedCurrentMax = null): string
    {
        return DB::transaction(function () use ($prefix, $padLength, $seedCurrentMax): string {
            $row = DB::table('document_sequences')
                ->where('prefix', $prefix)
                ->lockForUpdate()
                ->first();

            if (! $row) {
                $initialMax = $seedCurrentMax ? max(0, (int) $seedCurrentMax()) : 0;

                try {
                    DB::table('document_sequences')->insert([
                        'prefix' => $prefix,
                        'last_number' => $initialMax,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (QueryException) {
                    // Concurrent worker created the prefix row first; re-read under lock below.
                }

                $row = DB::table('document_sequences')
                    ->where('prefix', $prefix)
                    ->lockForUpdate()
                    ->first();
            }

            $next = ((int) $row->last_number) + 1;

            DB::table('document_sequences')
                ->where('id', $row->id)
                ->update([
                    'last_number' => $next,
                    'updated_at' => now(),
                ]);

            $width = max($padLength, strlen((string) $next));

            return $prefix.str_pad((string) $next, $width, '0', STR_PAD_LEFT);
        });
    }

    /**
     * Parses trailing numeric sequence from an existing prefixed code (supports >=4 digits).
     */
    public static function extractTrailingNumber(?string $code, string $prefix): int
    {
        if ($code === null || ! str_starts_with($code, $prefix)) {
            return 0;
        }

        $suffix = substr($code, strlen($prefix));

        return ctype_digit($suffix) ? (int) $suffix : 0;
    }
}
