<?php

declare(strict_types=1);

namespace App\Services\DocumentLookup;

use App\Contracts\DocumentLookupProvider;
use App\Enums\DocumentType;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Configurable HTTP adapter for Peruvian DNI/RUC lookup APIs with caching
 * and immediate manual fallback on failure (R-CONT-01 / CA-03-02).
 */
final class HttpDocumentLookupProvider implements DocumentLookupProvider
{
    public function lookup(DocumentType $documentType, string $documentNumber): DocumentLookupResult
    {
        if (! $documentType->supportsExternalLookup()) {
            return DocumentLookupResult::fallback(
                'La consulta automática solo aplica para DNI o RUC. Ingresa los datos manualmente.',
            );
        }

        $cleanNumber = trim($documentNumber);
        $cacheKey = "codexal:document_lookup:{$documentType->value}:{$cleanNumber}";

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && is_string($cached['full_name'] ?? null) && $cached['full_name'] !== '') {
            return DocumentLookupResult::found(
                fullName: $cached['full_name'],
                address: is_string($cached['address'] ?? null) ? $cached['address'] : null,
                status: is_string($cached['status'] ?? null) ? $cached['status'] : null,
                source: 'cache',
            );
        }

        $baseUrl = rtrim((string) config('services.document_lookup.base_url', ''), '/');
        $token = (string) config('services.document_lookup.token', '');
        $timeout = max(1, (int) config('services.document_lookup.timeout', 4));
        $cacheMinutes = max(1, (int) config('services.document_lookup.cache_minutes', 1440));

        if ($baseUrl === '' || $token === '') {
            return DocumentLookupResult::fallback(
                'La API externa de consulta DNI/RUC no está configurada. Continúa con el ingreso manual.',
            );
        }

        $pathTemplate = $documentType === DocumentType::Dni
            ? (string) config('services.document_lookup.dni_path', '/v2/reniec/dni?numero={number}')
            : (string) config('services.document_lookup.ruc_path', '/v2/sunat/ruc?numero={number}');

        $endpoint = $baseUrl.'/'.ltrim(str_replace('{number}', urlencode($cleanNumber), $pathTemplate), '/');

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout($timeout)
                ->get($endpoint);

            if (! $response->successful()) {
                Log::warning('External DNI/RUC lookup failed with HTTP status.', [
                    'document_type' => $documentType->value,
                    'status' => $response->status(),
                ]);

                return DocumentLookupResult::fallback(
                    'No se pudo obtener respuesta del servicio externo. Ingresa los datos manualmente.',
                );
            }

            /** @var mixed $payload */
            $payload = $response->json();

            if (! is_array($payload)) {
                return DocumentLookupResult::fallback(
                    'El servicio externo devolvió un formato no reconocido. Ingresa los datos manualmente.',
                );
            }

            $parsed = $this->extractFields($documentType, $payload);

            if ($parsed['full_name'] === null) {
                return DocumentLookupResult::fallback(
                    'No se encontraron coincidencias para el documento consultado. Ingresa los datos manualmente.',
                );
            }

            Cache::put($cacheKey, $parsed, now()->addMinutes($cacheMinutes));

            return DocumentLookupResult::found(
                fullName: $parsed['full_name'],
                address: $parsed['address'],
                status: $parsed['status'],
                source: 'provider',
            );
        } catch (Throwable $exception) {
            Log::warning('External DNI/RUC lookup threw an exception.', [
                'document_type' => $documentType->value,
                'error' => $exception->getMessage(),
            ]);

            return DocumentLookupResult::fallback(
                'El servicio de consulta DNI/RUC no respondió a tiempo. Continúa con el ingreso manual.',
            );
        }
    }

    /**
     * Normalizes common Peruvian RENIEC/SUNAT provider JSON payloads.
     *
     * @param  array<mixed, mixed>  $payload
     * @return array{full_name: ?string, address: ?string, status: ?string}
     */
    private function extractFields(DocumentType $documentType, array $payload): array
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        $fullName = $this->firstNonEmptyString($data, [
            'full_name',
            'nombreCompleto',
            'nombre_completo',
            'razonSocial',
            'razon_social',
            'nombre',
        ]);

        if ($fullName === null && $documentType === DocumentType::Dni) {
            $parts = array_filter([
                $this->firstNonEmptyString($data, ['nombres', 'first_name']),
                $this->firstNonEmptyString($data, ['apellidoPaterno', 'apellido_paterno', 'first_last_name']),
                $this->firstNonEmptyString($data, ['apellidoMaterno', 'apellido_materno', 'second_last_name']),
            ]);

            if ($parts !== []) {
                $fullName = implode(' ', $parts);
            }
        }

        $address = $this->firstNonEmptyString($data, [
            'direccion',
            'direccion_completa',
            'address',
        ]);

        $status = $this->firstNonEmptyString($data, [
            'estado',
            'condicion',
            'status',
        ]);

        return [
            'full_name' => $fullName,
            'address' => $address,
            'status' => $status,
        ];
    }

    /**
     * @param  array<mixed, mixed>  $data
     * @param  list<string>  $keys
     */
    private function firstNonEmptyString(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $candidate = $data[$key] ?? null;

            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }

        return null;
    }
}
