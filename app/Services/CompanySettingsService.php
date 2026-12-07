<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CurrencyCode;
use App\Enums\TaxRegime;
use App\Models\CompanySetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CompanySettingsService
{
    public function getSetting(): CompanySetting
    {
        $existing = CompanySetting::query()->first();

        if ($existing instanceof CompanySetting) {
            return $existing;
        }

        return new CompanySetting([
            'business_name' => (string) config('codexal.app_name', 'CODEXAL'),
            'trade_name' => (string) config('codexal.app_name', 'CODEXAL'),
            'ruc' => '20601234565',
            'tax_regime' => TaxRegime::Rmt,
            'currency_code' => CurrencyCode::Pen,
            'currency_symbol' => CurrencyCode::Pen->symbol(),
            'logo_path' => null,
            'primary_color' => (string) config('codexal.branding.default_primary_color', '#1D4ED8'),
            'address' => '',
            'phone' => null,
            'email' => null,
            'website' => null,
            'receipt_footer' => null,
            'whatsapp_templates' => CompanySetting::defaultWhatsappTemplates(),
        ]);
    }

    /**
     * @return array{
     *     trade_name: string,
     *     business_name: string,
     *     logo_url: ?string,
     *     primary_color: string,
     *     primary_foreground: string,
     *     tax_regime: string,
     *     allows_facturas: bool,
     *     discriminates_igv: bool,
     *     currency_code: string,
     *     currency_symbol: string
     * }
     */
    public function getPublicBranding(): array
    {
        $cacheKey = (string) config('codexal.branding.cache_key', 'codexal:company_settings:branding');

        try {
            if (! Schema::hasTable('company_settings')) {
                return $this->defaultBranding();
            }

            /** @var array{
             *     trade_name: string,
             *     business_name: string,
             *     logo_url: ?string,
             *     primary_color: string,
             *     primary_foreground: string,
             *     tax_regime: string,
             *     allows_facturas: bool,
             *     discriminates_igv: bool,
             *     currency_code: string,
             *     currency_symbol: string
             * } $branding
             */
            $branding = Cache::rememberForever($cacheKey, function (): array {
                $setting = $this->getSetting();

                return $this->formatBranding($setting);
            });

            return $branding;
        } catch (Throwable) {
            return $this->defaultBranding();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CompanySetting $setting, array $data): CompanySetting
    {
        $updated = DB::transaction(function () use ($setting, $data): CompanySetting {
            $currencyCode = CurrencyCode::from((string) $data['currency_code']);
            $currencySymbol = isset($data['currency_symbol']) && is_string($data['currency_symbol']) && trim($data['currency_symbol']) !== ''
                ? trim($data['currency_symbol'])
                : $currencyCode->symbol();

            /** @var array<string, string> $templates */
            $templates = is_array($data['whatsapp_templates'] ?? null)
                ? array_merge(CompanySetting::defaultWhatsappTemplates(), $data['whatsapp_templates'])
                : ($setting->whatsapp_templates ?? CompanySetting::defaultWhatsappTemplates());

            $setting->fill([
                'business_name' => trim((string) $data['business_name']),
                'trade_name' => trim((string) $data['trade_name']),
                'ruc' => trim((string) $data['ruc']),
                'tax_regime' => TaxRegime::from((string) $data['tax_regime']),
                'currency_code' => $currencyCode,
                'currency_symbol' => $currencySymbol,
                'primary_color' => strtoupper(trim((string) $data['primary_color'])),
                'address' => trim((string) $data['address']),
                'phone' => $this->nullableTrim($data['phone'] ?? null),
                'email' => $this->nullableTrim($data['email'] ?? null),
                'website' => $this->nullableTrim($data['website'] ?? null),
                'receipt_footer' => $this->nullableTrim($data['receipt_footer'] ?? null),
                'whatsapp_templates' => $templates,
            ]);

            $setting->save();

            return $setting->refresh();
        });

        $this->forgetCache();

        return $updated;
    }

    public function updateLogo(CompanySetting $setting, UploadedFile $file): CompanySetting
    {
        $encodedPng = $this->reencodeLogoToPng($file);
        $newPath = 'company/logo-'.Str::uuid()->toString().'.png';
        $previousPath = $setting->logo_path;

        Storage::disk('public')->put($newPath, $encodedPng);

        try {
            $updated = DB::transaction(function () use ($setting, $newPath): CompanySetting {
                $setting->logo_path = $newPath;
                $setting->save();

                return $setting->refresh();
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($newPath);
            throw $exception;
        }

        if (is_string($previousPath) && $previousPath !== '' && $previousPath !== $newPath) {
            Storage::disk('public')->delete($previousPath);
        }

        $this->forgetCache();

        return $updated;
    }

    public function removeLogo(CompanySetting $setting): CompanySetting
    {
        $previousPath = $setting->logo_path;

        $updated = DB::transaction(function () use ($setting): CompanySetting {
            $setting->logo_path = null;
            $setting->save();

            return $setting->refresh();
        });

        if (is_string($previousPath) && $previousPath !== '') {
            Storage::disk('public')->delete($previousPath);
        }

        $this->forgetCache();

        return $updated;
    }

    public function forgetCache(): void
    {
        $cacheKey = (string) config('codexal.branding.cache_key', 'codexal:company_settings:branding');
        Cache::forget($cacheKey);
    }

    public function computeContrastingForeground(string $hexColor): string
    {
        $clean = ltrim(trim($hexColor), '#');

        if (preg_match('/^[0-9A-Fa-f]{6}$/', $clean) !== 1) {
            return '#FFFFFF';
        }

        $red = (int) hexdec(substr($clean, 0, 2));
        $green = (int) hexdec(substr($clean, 2, 2));
        $blue = (int) hexdec(substr($clean, 4, 2));

        // Integer YIQ luminance threshold (128 * 1000 = 128000) avoiding floats.
        $yiqScaled = ($red * 299) + ($green * 587) + ($blue * 114);

        return $yiqScaled >= 160000 ? '#0F172A' : '#FFFFFF';
    }

    public function logoUrl(?string $logoPath): ?string
    {
        if (! is_string($logoPath) || $logoPath === '') {
            return null;
        }

        return Storage::disk('public')->url($logoPath);
    }

    /**
     * @return array{
     *     trade_name: string,
     *     business_name: string,
     *     logo_url: ?string,
     *     primary_color: string,
     *     primary_foreground: string,
     *     tax_regime: string,
     *     allows_facturas: bool,
     *     discriminates_igv: bool,
     *     currency_code: string,
     *     currency_symbol: string
     * }
     */
    private function formatBranding(CompanySetting $setting): array
    {
        $primaryColor = strtoupper($setting->primary_color);

        return [
            'trade_name' => $setting->trade_name,
            'business_name' => $setting->business_name,
            'logo_url' => $this->logoUrl($setting->logo_path),
            'primary_color' => $primaryColor,
            'primary_foreground' => $this->computeContrastingForeground($primaryColor),
            'tax_regime' => $setting->tax_regime->value,
            'allows_facturas' => $setting->tax_regime->allowsFacturas(),
            'discriminates_igv' => $setting->tax_regime->discriminatesIgv(),
            'currency_code' => $setting->currency_code->value,
            'currency_symbol' => $setting->currency_symbol,
        ];
    }

    /**
     * @return array{
     *     trade_name: string,
     *     business_name: string,
     *     logo_url: ?string,
     *     primary_color: string,
     *     primary_foreground: string,
     *     tax_regime: string,
     *     allows_facturas: bool,
     *     discriminates_igv: bool,
     *     currency_code: string,
     *     currency_symbol: string
     * }
     */
    private function defaultBranding(): array
    {
        $appName = (string) config('codexal.app_name', 'CODEXAL');
        $primaryColor = strtoupper((string) config('codexal.branding.default_primary_color', '#1D4ED8'));

        return [
            'trade_name' => $appName,
            'business_name' => $appName,
            'logo_url' => null,
            'primary_color' => $primaryColor,
            'primary_foreground' => $this->computeContrastingForeground($primaryColor),
            'tax_regime' => TaxRegime::Rmt->value,
            'allows_facturas' => true,
            'discriminates_igv' => true,
            'currency_code' => CurrencyCode::Pen->value,
            'currency_symbol' => CurrencyCode::Pen->symbol(),
        ];
    }

    private function reencodeLogoToPng(UploadedFile $file): string
    {
        $contents = file_get_contents($file->getRealPath());

        if ($contents === false) {
            throw ValidationException::withMessages([
                'logo' => 'No se pudo leer el archivo de imagen proporcionado.',
            ]);
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw ValidationException::withMessages([
                'logo' => 'El archivo seleccionado no es una imagen válida o está dañado.',
            ]);
        }

        $srcWidth = imagesx($source);
        $srcHeight = imagesy($source);
        $maxDimension = max(1, (int) config('codexal.branding.logo_max_dimension', 1024));

        $targetWidth = $srcWidth;
        $targetHeight = $srcHeight;

        if ($srcWidth > $maxDimension || $srcHeight > $maxDimension) {
            if ($srcWidth >= $srcHeight) {
                $targetWidth = $maxDimension;
                $targetHeight = max(1, intdiv($srcHeight * $maxDimension, $srcWidth));
            } else {
                $targetHeight = $maxDimension;
                $targetWidth = max(1, intdiv($srcWidth * $maxDimension, $srcHeight));
            }
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        if ($canvas === false) {
            imagedestroy($source);

            throw ValidationException::withMessages([
                'logo' => 'No se pudo procesar el logotipo en el servidor.',
            ]);
        }

        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);

        if ($transparent !== false) {
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);
        }

        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $srcWidth,
            $srcHeight,
        );

        ob_start();
        imagepng($canvas, null, 6);
        $pngData = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($source);

        if (! is_string($pngData) || $pngData === '') {
            throw ValidationException::withMessages([
                'logo' => 'No se pudo generar el archivo PNG del logotipo.',
            ]);
        }

        return $pngData;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
