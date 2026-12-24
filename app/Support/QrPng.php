<?php

namespace App\Support;

use RuntimeException;

/** Renders a QR code as a PNG data URI using GD, so it works inside dompdf PDFs and HTML pages alike. */
final class QrPng
{
    public static function dataUri(string $text, int $scale = 6, int $border = 3): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('The GD extension is required to draw QR codes.');
        }
        $matrix = QrCode::encode($text)['matrix'];
        $modules = count($matrix);
        $size = ($modules + 2 * $border) * $scale;

        $image = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 0, 0, 0);
        imagefill($image, 0, 0, $white);
        foreach ($matrix as $row => $cells) {
            foreach ($cells as $column => $dark) {
                if ($dark) {
                    $x = ($column + $border) * $scale;
                    $y = ($row + $border) * $scale;
                    imagefilledrectangle($image, $x, $y, $x + $scale - 1, $y + $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
