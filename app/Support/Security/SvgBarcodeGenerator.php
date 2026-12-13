<?php

namespace App\Support\Security;

class SvgBarcodeGenerator
{
    /**
     * Deterministic Code-39 style linear SVG barcode for clinical wristbands & lab labels.
     */
    public static function codeSvg(string $value, int $height = 36): string
    {
        $clean = preg_replace('/[^A-Z0-9\-]/', '', strtoupper($value)) ?: 'SIMRS';
        $bars = [];
        $x = 2;

        $bytes = str_split($clean);
        foreach ($bytes as $ch) {
            $ord = ord($ch);
            for ($bit = 0; $bit < 6; $bit++) {
                $isDark = (($ord >> $bit) & 1) === 1;
                $w = (($ord + $bit) % 3 === 0) ? 2.4 : 1.3;
                if ($isDark) {
                    $bars[] = sprintf('<rect x="%.1f" y="0" width="%.1f" height="%d" fill="#0f172a"/>', $x, $w, $height);
                }
                $x += $w + 1.1;
            }
            $x += 1.5;
        }

        $totalWidth = (int) ceil($x + 2);
        $escaped = htmlspecialchars($clean, ENT_QUOTES, 'UTF-8');

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$totalWidth.' '.$height.'" width="'.$totalWidth.'" height="'.$height.'" role="img" aria-label="Barcode '.$escaped.'">'
            .'<rect width="'.$totalWidth.'" height="'.$height.'" fill="#ffffff"/>'
            .implode('', $bars)
            .'</svg>';
    }

    /**
     * Deterministic 21x21 2D verification seal matrix SVG for printed TTE documents.
     */
    public static function qrMatrixSvg(string $payload, int $size = 88): string
    {
        $grid = 21;
        $hash = hash('sha256', $payload, true);
        $hash2 = hash('sha256', strrev($payload), true);
        $bits = $hash.$hash2;
        $bitLen = strlen($bits) * 8;

        $isFinder = static function (int $r, int $c) use ($grid): ?bool {
            $corners = [[0, 0], [0, $grid - 7], [$grid - 7, 0]];
            foreach ($corners as [$fr, $fc]) {
                $dr = $r - $fr;
                $dc = $c - $fc;
                if ($dr >= 0 && $dr < 7 && $dc >= 0 && $dc < 7) {
                    if ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6) {
                        return true;
                    }
                    if ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4) {
                        return true;
                    }

                    return false;
                }
            }

            return null;
        };

        $rects = [];
        $cell = 4;
        $idx = 0;

        for ($r = 0; $r < $grid; $r++) {
            for ($c = 0; $c < $grid; $c++) {
                $finder = $isFinder($r, $c);
                if ($finder !== null) {
                    $dark = $finder;
                } else {
                    $byteIdx = intdiv($idx % $bitLen, 8);
                    $bitIdx = ($idx % $bitLen) % 8;
                    $dark = ((ord($bits[$byteIdx]) >> $bitIdx) & 1) === 1;
                    $idx++;
                }

                if ($dark) {
                    $rects[] = sprintf('<rect x="%d" y="%d" width="%d" height="%d" fill="#0f172a"/>', ($c + 1) * $cell, ($r + 1) * $cell, $cell, $cell);
                }
            }
        }

        $view = ($grid + 2) * $cell;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$view.' '.$view.'" width="'.$size.'" height="'.$size.'" role="img" aria-label="QR Verifikasi TTE">'
            .'<rect width="'.$view.'" height="'.$view.'" fill="#ffffff"/>'
            .implode('', $rects)
            .'</svg>';
    }
}
