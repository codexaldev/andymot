<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use App\Enums\DocumentSeriesType;
use App\Enums\DocumentType;
use App\Enums\TaxAffectation;
use App\Models\Client;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Rules\ValidDocumentNumber;
use App\Support\Math\DecimalCalculator;
use App\Support\Validation\PeruvianRucValidator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative SUNAT Peru tax calculation & buyer eligibility validator (R-TAX-01..05 / R-FIN-01..02 / CA-09-01).
 *
 * All calculations execute strictly via brick/math (HALF_UP) with 6-decimal unit_base, 4-decimal unit_price,
 * and 2-decimal totals guaranteeing zero rounding drift between line totals and document totals.
 */
final readonly class TaxDocumentCalculator
{
    public const string BOLETA_IDENTIFICATION_THRESHOLD = '700.00';

    public const string GENERIC_CLIENT_DOC_NUMBER = '00000000';

    public const string GENERIC_CLIENT_NAME = 'CLIENTES VARIOS';

    public function __construct(
        private DecimalCalculator $calculator,
    ) {}

    /**
     * Validates regime eligibility, Factura RUC rules, and Boleta > S/ 700.00 identification rules (CA-09-01).
     *
     * @return array{
     *     client_id: ?int,
     *     client_document_type: DocumentType,
     *     client_document_number: string,
     *     client_name: string,
     *     client_address: ?string
     * }
     */
    public function validateAndResolveBuyer(
        CompanySetting $company,
        DocumentSeriesType $documentType,
        ?Client $client,
        string $totalPen,
        bool $allowGenericBoleta = false,
    ): array {
        if ($documentType->requiresFacturaEligibility() && ! $company->tax_regime->allowsFacturas()) {
            throw ValidationException::withMessages([
                'document_type' => 'El régimen tributario NRUS no permite emitir Facturas electrónicas ni notas asociadas.',
            ]);
        }

        if ($documentType === DocumentSeriesType::Factura) {
            if (! $client instanceof Client || ! $client->is_active || $client->is_anonymized) {
                throw ValidationException::withMessages([
                    'client_id' => 'La Factura electrónica exige seleccionar un cliente activo con RUC válido y razón social.',
                ]);
            }

            if ($client->document_type !== DocumentType::Ruc || ! PeruvianRucValidator::isValid($client->document_number)) {
                throw ValidationException::withMessages([
                    'client_id' => 'La Factura electrónica exige un cliente con RUC peruano válido de 11 dígitos.',
                ]);
            }

            if (mb_strlen(trim($client->full_name)) < 3) {
                throw ValidationException::withMessages([
                    'client_id' => 'La Factura electrónica exige razón social completa del adquirente.',
                ]);
            }

            return $this->snapshotFromClient($client);
        }

        if ($documentType === DocumentSeriesType::Boleta) {
            $exceedsThreshold = $this->calculator->isGreaterThan($totalPen, self::BOLETA_IDENTIFICATION_THRESHOLD);

            if ($client === null || $allowGenericBoleta) {
                if ($exceedsThreshold) {
                    throw ValidationException::withMessages([
                        'client_id' => 'Boletas mayores a S/ 700.00 exigen nombres y apellidos completos y documento de identidad SUNAT válido.',
                    ]);
                }

                return [
                    'client_id' => null,
                    'client_document_type' => DocumentType::None,
                    'client_document_number' => self::GENERIC_CLIENT_DOC_NUMBER,
                    'client_name' => self::GENERIC_CLIENT_NAME,
                    'client_address' => null,
                ];
            }

            if (! $client->is_active || $client->is_anonymized) {
                throw ValidationException::withMessages([
                    'client_id' => 'El cliente seleccionado está inactivo o anonimizado.',
                ]);
            }

            if ($exceedsThreshold) {
                $this->assertIdentifiedBuyerForSunat($client);
            }

            return $this->snapshotFromClient($client);
        }

        // Internal Sale Note, Quote, Credit Note, Debit Note
        if ($client instanceof Client) {
            return $this->snapshotFromClient($client);
        }

        if ($documentType === DocumentSeriesType::CreditNoteBoleta || $documentType === DocumentSeriesType::DebitNoteBoleta) {
            return [
                'client_id' => null,
                'client_document_type' => DocumentType::None,
                'client_document_number' => self::GENERIC_CLIENT_DOC_NUMBER,
                'client_name' => self::GENERIC_CLIENT_NAME,
                'client_address' => null,
            ];
        }

        throw ValidationException::withMessages([
            'client_id' => 'Debes seleccionar un cliente activo para emitir este documento.',
        ]);
    }

    /**
     * Computes exact SUNAT UBL 2.1 line breakdown (6-decimal unit_base, 2-decimal line_subtotal/line_tax/line_total).
     *
     * @return array{
     *     unit_base: string,
     *     line_subtotal: string,
     *     line_tax: string,
     *     line_total: string,
     *     sunat_affectation_code: string,
     *     sunat_tribute_code: string
     * }
     */
    public function calculateLineBreakdown(
        string $effectiveUnitPrice,
        string $lineTotal,
        TaxAffectation $taxAffectation,
        bool $discriminatesIgv,
        string $igvRatePercent,
    ): array {
        $roundedTotal = $this->calculator->roundTotal($lineTotal);

        if ($discriminatesIgv && $taxAffectation === TaxAffectation::Taxed && $this->calculator->isPositive($roundedTotal)) {
            $split = $this->calculator->extractTaxFromGross($roundedTotal, $igvRatePercent);
            $unitBase = $this->calculator->unitBaseFromGross($effectiveUnitPrice, $igvRatePercent);

            return [
                'unit_base' => $unitBase,
                'line_subtotal' => $split['base'],
                'line_tax' => $split['tax'],
                'line_total' => $split['total'],
                'sunat_affectation_code' => '10',
                'sunat_tribute_code' => '1000',
            ];
        }

        return [
            'unit_base' => $this->calculator->roundTaxBase($effectiveUnitPrice),
            'line_subtotal' => $roundedTotal,
            'line_tax' => '0.00',
            'line_total' => $roundedTotal,
            'sunat_affectation_code' => $taxAffectation === TaxAffectation::Exempt ? '20' : '30',
            'sunat_tribute_code' => $taxAffectation === TaxAffectation::Exempt ? '9997' : '9998',
        ];
    }

    /**
     * Builds the official SUNAT pipe-delimited QR string for legal PDFs (A4 & 80 mm).
     */
    public function buildSunatQrPayload(
        CompanySetting $company,
        Invoice $invoice,
        ?string $digestHash = null,
    ): string {
        $sunatDocType = $invoice->document_type->sunatCode() ?? '00';
        $correlative = str_pad((string) $invoice->correlative, 8, '0', STR_PAD_LEFT);
        $issueDate = $invoice->issued_at->copy()->timezone((string) config('app.timezone', 'America/Lima'))->format('Y-m-d');
        $buyerDocCode = $invoice->client_document_type->sunatCode();
        $buyerDocNumber = $invoice->client_document_number;
        $hash = $digestHash ?? '';

        return implode('|', [
            $company->ruc,
            $sunatDocType,
            $invoice->series,
            $correlative,
            $this->calculator->roundTotal($invoice->tax_amount),
            $this->calculator->roundTotal($invoice->total),
            $issueDate,
            $buyerDocCode,
            $buyerDocNumber,
            $hash,
            '',
        ]);
    }

    private function assertIdentifiedBuyerForSunat(Client $client): void
    {
        $words = preg_split('/\s+/', trim($client->full_name)) ?: [];
        $meaningfulWords = array_values(array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 2));

        if (count($meaningfulWords) < 2) {
            throw ValidationException::withMessages([
                'client_id' => 'Para Boletas mayores a S/ 700.00 el cliente debe registrar nombres y apellidos completos (mínimo 2 palabras).',
            ]);
        }

        if ($client->document_type === DocumentType::None) {
            throw ValidationException::withMessages([
                'client_id' => 'Para Boletas mayores a S/ 700.00 se requiere un tipo y número de documento SUNAT válido.',
            ]);
        }

        $validator = Validator::make([
            'document_number' => $client->document_number,
        ], [
            'document_number' => ['required', 'string', new ValidDocumentNumber($client->document_type->value)],
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages([
                'client_id' => 'Para Boletas mayores a S/ 700.00 el número de documento SUNAT del cliente debe ser válido: '.$validator->errors()->first('document_number'),
            ]);
        }
    }

    /**
     * @return array{
     *     client_id: int,
     *     client_document_type: DocumentType,
     *     client_document_number: string,
     *     client_name: string,
     *     client_address: ?string
     * }
     */
    private function snapshotFromClient(Client $client): array
    {
        return [
            'client_id' => $client->id,
            'client_document_type' => $client->document_type,
            'client_document_number' => $client->document_number,
            'client_name' => $client->full_name,
            'client_address' => $client->address,
        ];
    }
}
