<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * QR code PNG rendu avec GD (sans Imagick) : noir sur blanc, marge de 4 modules (charte Kimia).
 * Utilisé dans les emails (les clients mail bloquent le SVG) et le PDF.
 */
final class QrPng
{
    /**
     * @param  string|null  $logoPath  logo PNG posé au centre (le niveau de correction passe alors à H, 30 %).
     */
    public static function make(string $content, int $moduleSize = 10, int $margin = 4, ?string $logoPath = null): string
    {
        $level = $logoPath ? ErrorCorrectionLevel::H() : ErrorCorrectionLevel::M();
        $matrix = Encoder::encode($content, $level, 'UTF-8')->getMatrix();
        $modules = $matrix->getWidth();
        $size = ($modules + 2 * $margin) * $moduleSize;

        $img = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $white);

        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = ($x + $margin) * $moduleSize;
                    $py = ($y + $margin) * $moduleSize;
                    imagefilledrectangle($img, $px, $py, $px + $moduleSize - 1, $py + $moduleSize - 1, $black);
                }
            }
        }

        if ($logoPath && is_file($logoPath)) {
            $logo = imagecreatefrompng($logoPath);
            $target = (int) round($modules * $moduleSize * 0.22); // ≤ 22 % de la largeur : lecture garantie en niveau H
            $offset = (int) round(($size - $target) / 2);
            imagealphablending($img, true);
            imagecopyresampled($img, $logo, $offset, $offset, 0, 0, $target, $target, imagesx($logo), imagesy($logo));
            imagedestroy($logo);
        }

        ob_start();
        imagepng($img, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }

    public static function dataUri(string $content, int $moduleSize = 10, ?string $logoPath = null): string
    {
        return 'data:image/png;base64,'.base64_encode(self::make($content, $moduleSize, 4, $logoPath));
    }

    /** QR du billet Kimia : symbole au centre, comme sur le modèle officiel. */
    public static function billet(string $code, int $moduleSize = 12): string
    {
        return self::make($code, $moduleSize, 4, public_path('brand/billet/qr-logo.png'));
    }
}
