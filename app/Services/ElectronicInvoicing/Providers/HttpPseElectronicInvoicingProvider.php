<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing\Providers;

use App\Contracts\ElectronicInvoicingProvider;
use App\Enums\InvoiceElectronicStatus;
use App\Models\CompanySetting;
use App\Models\ElectronicInvoicingSetting;
use App\Models\ElectronicVoidRequest;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\ElectronicInvoicing\Data\ConnectionTestResult;
use App\Services\ElectronicInvoicing\Data\ElectronicDispatchResult;
use App\Services\ElectronicInvoicing\ElectronicInvoicingSettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Decoupled REST/JSON PSE/OSE HTTP adapter for Peruvian SUNAT electronic invoicing (R-TAX-03 / R-CONT-01).
 *
 * Sends standardized UBL-aligned JSON payloads with Idempotency-Key header, encrypted Bearer token,
 * and classifies network/5xx faults as transient failures for automatic queue retry with backoff.
 */
final readonly class HttpPseElectronicInvoicingProvider implements ElectronicInvoicingProvider
{
    private const int TIMEOUT_SECONDS = 20;

    public function __construct(
        private ElectronicInvoicingSettingsService $settingsService,
    ) {}

    public function name(): string
    {
        return 'pse_http';
    }

    public function sendDocument(
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult {
        $endpoint = $settings->pse_endpoint_url;
        $token = $this->settingsService->decryptPseToken($settings);

        if ($endpoint === null || $endpoint === '' || $token === null || $token === '') {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Pending,
                responseCode: 'CONFIG_MISSING',
                responseDescription: 'Falta configurar la URL o el token cifrado del proveedor PSE/OSE.',
                isTransientFailure: true,
            );
        }

        $invoice->loadMissing(['branch', 'items', 'relatedInvoice']);

        $payload = [
            'environment' => $settings->environment->value,
            'dispatch_mode' => $invoice->document_type->value === 'boleta'
                ? $settings->boleta_dispatch_mode->value
                : 'individual',
            'emitter' => [
                'ruc' => $company->ruc,
                'business_name' => $company->business_name,
                'trade_name' => $company->trade_name,
                'tax_regime' => $company->tax_regime->value,
                'establishment_code' => $invoice->branch->sunat_establishment_code,
            ],
            'document' => [
                'sunat_type_code' => $invoice->document_type->sunatCode(),
                'series' => $invoice->series,
                'correlative' => $invoice->correlative,
                'full_number' => $invoice->full_number,
                'issued_at' => $invoice->issued_at->toIso8601String(),
                'currency_code' => $invoice->currency_code->value,
                'payment_condition' => $invoice->payment_condition->value,
                'due_date' => $invoice->due_date?->toDateString(),
                'related_document' => $invoice->relatedInvoice instanceof Invoice ? [
                    'sunat_type_code' => $invoice->relatedInvoice->document_type->sunatCode(),
                    'full_number' => $invoice->relatedInvoice->full_number,
                    'reason_code' => $invoice->sunat_note_reason_code,
                    'reason_description' => $invoice->sunat_note_reason_description,
                ] : null,
            ],
            'customer' => [
                'sunat_doc_type' => $invoice->client_document_type->sunatCode(),
                'doc_number' => $invoice->client_document_number,
                'name' => $invoice->client_name,
                'address' => $invoice->client_address,
            ],
            'totals' => [
                'tax_rate_percent' => $invoice->tax_rate_percent,
                'taxable_amount' => $invoice->taxable_amount,
                'exempt_amount' => $invoice->exempt_amount,
                'unaffected_amount' => $invoice->unaffected_amount,
                'discount_total' => $invoice->discount_total,
                'subtotal' => $invoice->subtotal,
                'tax_amount' => $invoice->tax_amount,
                'total' => $invoice->total,
            ],
            'items' => $invoice->items->map(static fn (InvoiceItem $item): array => [
                'code' => $item->code,
                'description' => $item->description,
                'sunat_unit_code' => $item->sunat_unit_code->value,
                'tax_affectation' => $item->tax_affectation->value,
                'quantity' => $item->quantity,
                'unit_base' => $item->unit_base,
                'unit_price' => $item->unit_price,
                'line_subtotal' => $item->line_subtotal,
                'line_tax' => $item->line_tax,
                'line_total' => $item->line_total,
            ])->values()->all(),
        ];

        $headers = [];
        if (is_string($invoice->idempotency_key) && $invoice->idempotency_key !== '') {
            $headers['Idempotency-Key'] = $invoice->idempotency_key;
        }

        return $this->postToPse($endpoint.'/documents', $token, $payload, $headers, InvoiceElectronicStatus::Accepted);
    }

    public function sendVoidCommunication(
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult {
        return $this->dispatchVoid('/voids/communication', $voidRequest, $invoice, $company, $settings);
    }

    public function sendDailySummaryVoid(
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult {
        return $this->dispatchVoid('/voids/daily-summary', $voidRequest, $invoice, $company, $settings);
    }

    public function testConnection(
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ConnectionTestResult {
        $endpoint = $settings->pse_endpoint_url;
        $token = $this->settingsService->decryptPseToken($settings);

        if ($endpoint === null || $endpoint === '' || $token === null || $token === '') {
            return new ConnectionTestResult(
                ok: false,
                provider: $this->name(),
                environment: $settings->environment->value,
                message: 'Configura la URL del endpoint PSE y el token de autenticación antes de probar la conexión.',
            );
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(10)
                ->get($endpoint.'/health', [
                    'ruc' => $company->ruc,
                    'environment' => $settings->environment->value,
                ]);

            if ($response->successful()) {
                return new ConnectionTestResult(
                    ok: true,
                    provider: $this->name(),
                    environment: $settings->environment->value,
                    message: "Conexión exitosa con el PSE ({$settings->environment->value}) para RUC {$company->ruc}.",
                    httpStatus: $response->status(),
                );
            }

            return new ConnectionTestResult(
                ok: false,
                provider: $this->name(),
                environment: $settings->environment->value,
                message: "El proveedor PSE respondió HTTP {$response->status()}.",
                httpStatus: $response->status(),
            );
        } catch (ConnectionException $exception) {
            return new ConnectionTestResult(
                ok: false,
                provider: $this->name(),
                environment: $settings->environment->value,
                message: 'No se pudo conectar al endpoint PSE: '.$exception->getMessage(),
            );
        }
    }

    private function dispatchVoid(
        string $path,
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult {
        $endpoint = $settings->pse_endpoint_url;
        $token = $this->settingsService->decryptPseToken($settings);

        if ($endpoint === null || $endpoint === '' || $token === null || $token === '') {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Pending,
                responseCode: 'CONFIG_MISSING',
                responseDescription: 'Falta configurar la URL o el token cifrado del proveedor PSE/OSE.',
                isTransientFailure: true,
            );
        }

        $payload = [
            'environment' => $settings->environment->value,
            'ruc' => $company->ruc,
            'void_type' => $voidRequest->void_type->value,
            'batch_code' => $voidRequest->batch_code,
            'reason' => $voidRequest->reason,
            'document' => [
                'sunat_type_code' => $invoice->document_type->sunatCode(),
                'series' => $invoice->series,
                'correlative' => $invoice->correlative,
                'full_number' => $invoice->full_number,
                'issued_at' => $invoice->issued_at->toDateString(),
            ],
        ];

        return $this->postToPse(
            $endpoint.$path,
            $token,
            $payload,
            ['Idempotency-Key' => $voidRequest->batch_code],
            InvoiceElectronicStatus::Voided,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function postToPse(
        string $url,
        string $token,
        array $payload,
        array $headers,
        InvoiceElectronicStatus $successStatus,
    ): ElectronicDispatchResult {
        try {
            $response = Http::withToken($token)
                ->withHeaders($headers)
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->post($url, $payload);
        } catch (ConnectionException $exception) {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Pending,
                responseCode: 'NETWORK_ERROR',
                responseDescription: 'Fallo de red al contactar al PSE: '.$exception->getMessage(),
                isTransientFailure: true,
            );
        }

        return $this->mapResponse($response, $successStatus);
    }

    private function mapResponse(Response $response, InvoiceElectronicStatus $successStatus): ElectronicDispatchResult
    {
        $status = $response->status();
        $json = $response->json();
        $body = is_array($json) ? $json : [];

        if ($status >= 500 || $status === 429) {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Pending,
                responseCode: (string) ($body['code'] ?? $status),
                responseDescription: (string) ($body['message'] ?? "Error temporal del PSE (HTTP {$status})."),
                isTransientFailure: true,
                httpStatus: $status,
            );
        }

        if ($status >= 400) {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Rejected,
                responseCode: (string) ($body['code'] ?? $status),
                responseDescription: (string) ($body['message'] ?? "Comprobante rechazado por PSE/SUNAT (HTTP {$status})."),
                xmlContent: $this->decodeBase64OrNull($body['xml_base64'] ?? null),
                isTransientFailure: false,
                httpStatus: $status,
            );
        }

        $accepted = (bool) ($body['accepted'] ?? true);
        $rawNotes = is_array($body['notes'] ?? null) ? $body['notes'] : [];
        $notes = array_values(array_filter($rawNotes, static fn (mixed $v): bool => is_string($v) && $v !== ''));

        return new ElectronicDispatchResult(
            status: $accepted ? $successStatus : InvoiceElectronicStatus::Pending,
            responseCode: is_scalar($body['code'] ?? null) ? (string) $body['code'] : '0',
            responseDescription: is_scalar($body['description'] ?? null) ? (string) $body['description'] : 'Aceptado por SUNAT/PSE.',
            ticket: is_string($body['ticket'] ?? null) && $body['ticket'] !== '' ? $body['ticket'] : null,
            digestHash: is_string($body['digest_hash'] ?? null) && $body['digest_hash'] !== '' ? $body['digest_hash'] : null,
            xmlContent: $this->decodeBase64OrNull($body['xml_base64'] ?? null),
            cdrContent: $this->decodeBase64OrNull($body['cdr_base64'] ?? null),
            notes: $notes,
            isTransientFailure: false,
            httpStatus: $status,
        );
    }

    private function decodeBase64OrNull(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $decoded = base64_decode($value, true);

        return is_string($decoded) && $decoded !== '' ? $decoded : null;
    }
}
