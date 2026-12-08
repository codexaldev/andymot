<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing\Providers;

use App\Contracts\ElectronicInvoicingProvider;
use App\Enums\InvoiceElectronicStatus;
use App\Models\CompanySetting;
use App\Models\ElectronicInvoicingSetting;
use App\Models\ElectronicVoidRequest;
use App\Models\Invoice;
use App\Services\ElectronicInvoicing\Data\ConnectionTestResult;
use App\Services\ElectronicInvoicing\Data\ElectronicDispatchResult;

/**
 * Deterministic SUNAT/PSE test & sandbox adapter supporting acceptance, rejection,
 * and transient outage simulation for Pest suites (CA-09-02 / CA-09-04).
 */
final class FakeElectronicInvoicingProvider implements ElectronicInvoicingProvider
{
    private static ?string $forcedOutcome = null;

    private static string $forcedCode = '2001';

    private static string $forcedMessage = 'Comprobante rechazado en simulación SUNAT.';

    private static bool $forceConnectionFailure = false;

    public static function simulateTransientOutage(string $message = 'Servicio PSE/SUNAT temporalmente no disponible (timeout simulado).'): void
    {
        self::$forcedOutcome = 'transient';
        self::$forcedCode = '503';
        self::$forcedMessage = $message;
    }

    public static function simulateRejection(string $code = '2022', string $message = 'El documento fue rechazado por validación SUNAT.'): void
    {
        self::$forcedOutcome = 'rejected';
        self::$forcedCode = $code;
        self::$forcedMessage = $message;
    }

    public static function simulateConnectionFailure(bool $fail = true): void
    {
        self::$forceConnectionFailure = $fail;
    }

    public static function resetSimulation(): void
    {
        self::$forcedOutcome = null;
        self::$forcedCode = '2001';
        self::$forcedMessage = 'Comprobante rechazado en simulación SUNAT.';
        self::$forceConnectionFailure = false;
    }

    public function name(): string
    {
        return 'fake';
    }

    public function sendDocument(
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult {
        if (self::$forcedOutcome === 'transient') {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Pending,
                responseCode: self::$forcedCode,
                responseDescription: self::$forcedMessage,
                isTransientFailure: true,
                httpStatus: 503,
            );
        }

        if (self::$forcedOutcome === 'rejected') {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Rejected,
                responseCode: self::$forcedCode,
                responseDescription: self::$forcedMessage,
                xmlContent: $this->buildSyntheticUblXml($invoice, $company),
                isTransientFailure: false,
                httpStatus: 422,
            );
        }

        $xml = $this->buildSyntheticUblXml($invoice, $company);
        $digestHash = base64_encode(hash('sha256', $xml, true));
        $cdr = $this->buildSyntheticCdrXml($invoice->full_number, '0', "El Comprobante {$invoice->full_number} ha sido aceptado.");

        return new ElectronicDispatchResult(
            status: InvoiceElectronicStatus::Accepted,
            responseCode: '0',
            responseDescription: "El Comprobante {$invoice->full_number} ha sido aceptado (simulador {$settings->environment->value}).",
            ticket: $invoice->document_type->value === 'boleta' && $settings->boleta_dispatch_mode->value === 'daily_summary'
                ? 'RC-TICKET-'.$invoice->id
                : null,
            digestHash: $digestHash,
            xmlContent: $xml,
            cdrContent: $cdr,
            notes: [],
            isTransientFailure: false,
            httpStatus: 200,
        );
    }

    public function sendVoidCommunication(
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult {
        return $this->simulateVoid($voidRequest, $invoice, $company, 'Comunicación de Baja (RA)');
    }

    public function sendDailySummaryVoid(
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult {
        return $this->simulateVoid($voidRequest, $invoice, $company, 'Resumen Diario de Bajas (RC)');
    }

    public function testConnection(
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ConnectionTestResult {
        if (self::$forceConnectionFailure) {
            return new ConnectionTestResult(
                ok: false,
                provider: $this->name(),
                environment: $settings->environment->value,
                message: 'Fallo simulado de conectividad con el emisor electrónico.',
                httpStatus: 503,
            );
        }

        return new ConnectionTestResult(
            ok: true,
            provider: $this->name(),
            environment: $settings->environment->value,
            message: "Conexión verificada en simulador ({$settings->environment->value}) para RUC {$company->ruc}.",
            httpStatus: 200,
        );
    }

    private function simulateVoid(
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        string $channelLabel,
    ): ElectronicDispatchResult {
        if (self::$forcedOutcome === 'transient') {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Pending,
                responseCode: self::$forcedCode,
                responseDescription: self::$forcedMessage,
                isTransientFailure: true,
                httpStatus: 503,
            );
        }

        if (self::$forcedOutcome === 'rejected') {
            return new ElectronicDispatchResult(
                status: InvoiceElectronicStatus::Rejected,
                responseCode: self::$forcedCode,
                responseDescription: self::$forcedMessage,
                isTransientFailure: false,
                httpStatus: 422,
            );
        }

        $xml = sprintf(
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<VoidedDocument batch=\"%s\" ruc=\"%s\" document=\"%s\" type=\"%s\"><Reason>%s</Reason></VoidedDocument>",
            htmlspecialchars($voidRequest->batch_code, ENT_XML1),
            htmlspecialchars($company->ruc, ENT_XML1),
            htmlspecialchars($invoice->full_number, ENT_XML1),
            htmlspecialchars($voidRequest->void_type->value, ENT_XML1),
            htmlspecialchars($voidRequest->reason, ENT_XML1),
        );
        $cdr = $this->buildSyntheticCdrXml(
            $voidRequest->batch_code,
            '0',
            "{$channelLabel} {$voidRequest->batch_code} aceptado por SUNAT para {$invoice->full_number}.",
        );

        return new ElectronicDispatchResult(
            status: InvoiceElectronicStatus::Voided,
            responseCode: '0',
            responseDescription: "{$channelLabel} {$voidRequest->batch_code} aceptado por SUNAT.",
            ticket: 'TKT-'.$voidRequest->batch_code,
            xmlContent: $xml,
            cdrContent: $cdr,
            isTransientFailure: false,
            httpStatus: 200,
        );
    }

    private function buildSyntheticUblXml(Invoice $invoice, CompanySetting $company): string
    {
        return sprintf(
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<Invoice xmlns=\"urn:oasis:names:specification:ubl:schema:xsd:Invoice-2\"><ID>%s</ID><DocumentTypeCode>%s</DocumentTypeCode><IssuerRUC>%s</IssuerRUC><CustomerDocType>%s</CustomerDocType><CustomerDocNumber>%s</CustomerDocNumber><CustomerName>%s</CustomerName><Currency>%s</Currency><TaxAmount>%s</TaxAmount><PayableAmount>%s</PayableAmount></Invoice>",
            htmlspecialchars($invoice->full_number, ENT_XML1),
            htmlspecialchars($invoice->document_type->sunatCode() ?? '00', ENT_XML1),
            htmlspecialchars($company->ruc, ENT_XML1),
            htmlspecialchars($invoice->client_document_type->sunatCode(), ENT_XML1),
            htmlspecialchars($invoice->client_document_number, ENT_XML1),
            htmlspecialchars($invoice->client_name, ENT_XML1),
            htmlspecialchars($invoice->currency_code->value, ENT_XML1),
            htmlspecialchars($invoice->tax_amount, ENT_XML1),
            htmlspecialchars($invoice->total, ENT_XML1),
        );
    }

    private function buildSyntheticCdrXml(string $referenceId, string $code, string $description): string
    {
        return sprintf(
            "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<ApplicationResponse><ReferenceID>%s</ReferenceID><ResponseCode>%s</ResponseCode><Description>%s</Description></ApplicationResponse>",
            htmlspecialchars($referenceId, ENT_XML1),
            htmlspecialchars($code, ENT_XML1),
            htmlspecialchars($description, ENT_XML1),
        );
    }
}
