<?php

namespace App\Support;

/**
 * A minimal, dependency-free single-page PDF writer (built-in Helvetica only
 * — no external library, no Composer). Just enough to print a receipt: lines
 * of text, a divider rule, and a status badge. Coordinates are in points
 * from the bottom-left, matching the PDF spec.
 */
class SimplePdf
{
    private array $ops = [];
    private float $width;
    private float $height;

    public function __construct(float $width = 320, float $height = 520)
    {
        $this->width = $width;
        $this->height = $height;
    }

    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, array $color = [0.05, 0.09, 0.14]): void
    {
        $font = $bold ? 'F2' : 'F1';
        $escaped = $this->escape($text);
        [$r, $g, $b] = $color;
        $this->ops[] = sprintf('%.3F %.3F %.3F rg BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET', $r, $g, $b, $font, $size, $x, $y, $escaped);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.6, array $color = [0.85, 0.87, 0.9]): void
    {
        [$r, $g, $b] = $color;
        $this->ops[] = sprintf('%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S', $r, $g, $b, $width, $x1, $y1, $x2, $y2);
    }

    public function rect(float $x, float $y, float $w, float $h, array $fill): void
    {
        [$r, $g, $b] = $fill;
        $this->ops[] = sprintf('%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f', $r, $g, $b, $x, $y, $w, $h);
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    public function output(): string
    {
        $stream = implode("\n", $this->ops);
        $objects = [];
        $objects[1] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objects[2] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $objects[3] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->width} {$this->height}] "
            . "/Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>\nendobj\n";
        $objects[4] = "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj\n";
        $objects[5] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n";
        $objects[6] = "6 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $body;
        }

        $xrefStart = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefStart}\n%%EOF";

        return $pdf;
    }
}
