<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Client;
use App\Models\CompanySetting;
use App\Services\CompanySettingsService;

/**
 * Builds consent-enforced Peruvian WhatsApp (`https://wa.me/51...`) deep links using company_settings templates.
 */
final readonly class WhatsappLinkBuilder
{
    public function __construct(
        private CompanySettingsService $companySettingsService,
    ) {}

    public function normalizePeruvianPhone(?string $rawPhone): ?string
    {
        if (! is_string($rawPhone) || trim($rawPhone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '9')) {
            return '51'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '519')) {
            return $digits;
        }

        return null;
    }

    /**
     * @param  array<string, string>  $placeholders
     * @return array{
     *     allowed: bool,
     *     reason: ?string,
     *     phone: ?string,
     *     message: string,
     *     url: ?string
     * }
     */
    public function buildForClient(
        Client $client,
        string $templateKey,
        array $placeholders,
        bool $requiresMarketingConsent = false,
    ): array {
        $phone = $this->normalizePeruvianPhone($client->phone_whatsapp);
        $company = $this->companySettingsService->getSetting();
        $templates = array_merge(
            CompanySetting::defaultWhatsappTemplates(),
            $company->whatsapp_templates ?? [],
        );

        $template = $templates[$templateKey] ?? $templates['order_ready'] ?? '';
        $mergedPlaceholders = [
            '{empresa}' => $company->trade_name,
            '{cliente}' => $client->full_name,
            ...$placeholders,
        ];

        $message = str_replace(
            array_keys($mergedPlaceholders),
            array_values($mergedPlaceholders),
            $template,
        );

        if ($client->is_anonymized || ! $client->is_active) {
            return [
                'allowed' => false,
                'reason' => 'El cliente está inactivo o anonimizado.',
                'phone' => null,
                'message' => $message,
                'url' => null,
            ];
        }

        if ($phone === null) {
            return [
                'allowed' => false,
                'reason' => 'El cliente no tiene un número WhatsApp válido (+51 9XXXXXXXX).',
                'phone' => null,
                'message' => $message,
                'url' => null,
            ];
        }

        $hasConsent = $requiresMarketingConsent
            ? $client->whatsapp_marketing_consent
            : $client->whatsapp_operational_consent;

        if (! $hasConsent) {
            return [
                'allowed' => false,
                'reason' => $requiresMarketingConsent
                    ? 'El cliente no otorgó consentimiento de recordatorios/marketing por WhatsApp.'
                    : 'El cliente no otorgó consentimiento operativo por WhatsApp.',
                'phone' => $phone,
                'message' => $message,
                'url' => null,
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
            'phone' => $phone,
            'message' => $message,
            'url' => 'https://wa.me/'.$phone.'?text='.rawurlencode($message),
        ];
    }
}
