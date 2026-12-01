<?php

namespace App\Support;

/**
 * Minimal dependency-free PDF writer for simple report tables.
 *
 * Produces a landscape A4 document with a title, a subtitle, a table that
 * repeats its header on every page, and an optional totals row. Uses the
 * built-in Helvetica font, so no fonts or packages are needed.
 */
class SimplePdf
{
    private const PAGE_W = 842.0;

    private const PAGE_H = 595.0;

    private const MARGIN = 36.0;

    private const SIZE = 8.0;

    private const ROW_H = 14.0;

    /**
     * @param  list<string>  $headers
     * @param  list<list<string>>  $rows  Pre-formatted cell text.
     * @param  list<bool>  $rightAlign  One flag per column.
     * @param  list<string>|null  $totals  Pre-formatted totals row.
     */
    public static function table(string $title, string $subtitle, array $headers, array $rows, array $rightAlign = [], ?array $totals = null): string
    {
        $cols = count($headers);
        $usable = self::PAGE_W - 2 * self::MARGIN;

        // Column widths follow the longest content, clamped, then scaled to fit.
        $want = [];
        foreach ($headers as $i => $h) {
            $max = mb_strlen($h);
            foreach (array_merge($rows, $totals ? [$totals] : []) as $r) {
                $max = max($max, min(mb_strlen((string) ($r[$i] ?? '')), 40));
            }
            $want[$i] = max($max, 4) * self::SIZE * 0.55 + 10;
        }
        $scale = $usable / max(array_sum($want), 1);
        $widths = array_map(fn ($w) => $w * ($scale < 1 ? $scale : 1), $want);

        $perPage = (int) floor((self::PAGE_H - 2 * self::MARGIN - 54) / self::ROW_H);
        $bodyRows = $rows;
        if ($totals) {
            $bodyRows[] = $totals;
        }
        $chunks = array_chunk($bodyRows ?: [[]], max($perPage, 1));

        $pages = [];
        foreach ($chunks as $n => $chunk) {
            $y = self::PAGE_H - self::MARGIN;
            $c = '';
            if ($n === 0) {
                $c .= self::text(self::MARGIN, $y - 12, $title, 14, true);
                $c .= self::text(self::MARGIN, $y - 28, $subtitle, 8, false, 0.4);
            } else {
                $c .= self::text(self::MARGIN, $y - 12, $title.' (continued)', 10, true);
            }
            $y -= 44;

            $c .= self::row($y, $headers, $widths, $rightAlign, true, false);
            $y -= self::ROW_H;

            foreach ($chunk as $k => $r) {
                if ($r === []) {
                    continue;
                }
                $isTotal = $totals && $n === count($chunks) - 1 && $k === count($chunk) - 1;
                $c .= self::row($y, $r, $widths, $rightAlign, false, $isTotal, $k % 2 === 1);
                $y -= self::ROW_H;
            }

            $c .= self::text(self::PAGE_W - self::MARGIN - 60, self::MARGIN - 18, 'Page '.($n + 1).' of '.count($chunks), 7, false, 0.4);
            $pages[] = $c;
        }

        return self::assemble($pages);
    }

    private static function row(float $y, array $cells, array $widths, array $right, bool $header, bool $bold, bool $shade = false): string
    {
        $out = '';
        $x = self::MARGIN;
        $total = array_sum($widths);

        if ($header) {
            $out .= sprintf("0.93 0.94 0.96 rg %.2F %.2F %.2F %.2F re f\n", $x, $y - 4, $total, self::ROW_H);
        } elseif ($shade) {
            $out .= sprintf("0.97 0.97 0.98 rg %.2F %.2F %.2F %.2F re f\n", $x, $y - 4, $total, self::ROW_H);
        }
        if ($bold && ! $header) {
            $out .= sprintf("0.2 w 0.5 G %.2F %.2F m %.2F %.2F l S\n", $x, $y + 9, $x + $total, $y + 9);
        }

        foreach ($widths as $i => $w) {
            $text = (string) ($cells[$i] ?? '');
            $maxChars = max((int) floor(($w - 8) / (self::SIZE * 0.52)), 1);
            if (mb_strlen($text) > $maxChars) {
                $text = mb_substr($text, 0, max($maxChars - 1, 1)).'…';
            }
            $tx = $x + 4;
            if ($right[$i] ?? false) {
                $tx = $x + $w - 4 - mb_strlen($text) * self::SIZE * 0.52;
            }
            $out .= self::text($tx, $y, $text, self::SIZE, $header || $bold);
            $x += $w;
        }

        return $out;
    }

    private static function text(float $x, float $y, string $text, float $size, bool $bold = false, float $gray = 0.0): string
    {
        $text = self::encode($text);

        return sprintf("BT /%s %.1F Tf %.2F g %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $gray, $x, $y, $text);
    }

    /** Convert UTF-8 to the PDF's WinAnsi font encoding and escape it. */
    private static function encode(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F]+/', ' ', $text) ?? '';
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        $converted = $converted === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) $converted);
    }

    /** @param list<string> $pages */
    private static function assemble(array $pages): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $n = count($pages);
        for ($i = 0; $i < $n; $i++) {
            $kids[] = (6 + $i * 2).' 0 R';
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$n.' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Producer (SOMFIX) >>';
        foreach ($pages as $i => $content) {
            $pageId = 6 + $i * 2;
            $objects[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::PAGE_W, self::PAGE_H, $pageId + 1);
            $objects[$pageId + 1] = '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream';
        }

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        ksort($objects);
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objects));
        $pdf .= "xref\n0 ".($max + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= 'trailer << /Size '.($max + 1).' /Root 1 0 R /Info 5 0 R >>'."\nstartxref\n".$xref."\n%%EOF";

        return $pdf;
    }
}
