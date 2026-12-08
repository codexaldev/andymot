<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

/**
 * Generates crisp SUNAT QR PNG data URIs using BaconQrCode + GD (already installed, zero remote calls).
 */
final readonly class ElectronicQrGenerator
{
    public function toPngDataUri(string $payload, int $size = 160): ?string
    {
        if (trim($payload) === '' || ! extension_loaded('gd')) {
            return null;
        }

        $renderer = new GDLibRenderer($size, 2, 'png');
        $writer = new Writer($renderer);
        $pngBytes = $writer->writeString($payload);

        if ($pngBytes === '') {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($pngBytes);
    }
}
