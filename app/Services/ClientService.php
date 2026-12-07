<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DocumentType;
use App\Models\Client;
use App\Models\User;
use App\Rules\ValidPeruvianWhatsapp;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ClientService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Client>
     */
    public function paginate(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $query = Client::query()
            ->withCount('ownedVehicles')
            ->orderBy('is_anonymized')
            ->orderByDesc('id');

        $documentType = $filters['document_type'] ?? null;
        if (is_string($documentType) && in_array($documentType, DocumentType::values(), true)) {
            $query->where('document_type', $documentType);
        }

        if (! (bool) ($filters['include_anonymized'] ?? false)) {
            $query->where('is_anonymized', false);
        }

        $search = $filters['search'] ?? null;
        if (is_string($search) && trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($searchQuery) use ($term): void {
                $searchQuery->where('full_name', 'like', $term)
                    ->orWhere('document_number', 'like', $term)
                    ->orWhere('phone_whatsapp', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Client
    {
        $operationalConsent = (bool) ($data['whatsapp_operational_consent'] ?? false);
        $marketingConsent = (bool) ($data['whatsapp_marketing_consent'] ?? false);

        return DB::transaction(function () use ($data, $operationalConsent, $marketingConsent): Client {
            return Client::query()->create([
                'document_type' => DocumentType::from((string) $data['document_type']),
                'document_number' => strtoupper(trim((string) $data['document_number'])),
                'full_name' => trim((string) $data['full_name']),
                'phone_whatsapp' => ValidPeruvianWhatsapp::normalize($this->nullableTrim($data['phone_whatsapp'] ?? null)),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'email' => $this->nullableTrim($data['email'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'whatsapp_operational_consent' => $operationalConsent,
                'whatsapp_marketing_consent' => $marketingConsent,
                'consent_recorded_at' => ($operationalConsent || $marketingConsent) ? now() : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'is_anonymized' => false,
                'anonymized_at' => null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Client $client, array $data): Client
    {
        if ($client->is_anonymized) {
            throw ValidationException::withMessages([
                'client' => 'No se puede modificar un cliente previamente anonimizado.',
            ]);
        }

        $operationalConsent = (bool) ($data['whatsapp_operational_consent'] ?? $client->whatsapp_operational_consent);
        $marketingConsent = (bool) ($data['whatsapp_marketing_consent'] ?? $client->whatsapp_marketing_consent);
        $consentChanged = $operationalConsent !== $client->whatsapp_operational_consent
            || $marketingConsent !== $client->whatsapp_marketing_consent;

        return DB::transaction(function () use ($client, $data, $operationalConsent, $marketingConsent, $consentChanged): Client {
            $client->fill([
                'document_type' => DocumentType::from((string) $data['document_type']),
                'document_number' => strtoupper(trim((string) $data['document_number'])),
                'full_name' => trim((string) $data['full_name']),
                'phone_whatsapp' => ValidPeruvianWhatsapp::normalize($this->nullableTrim($data['phone_whatsapp'] ?? null)),
                'address' => $this->nullableTrim($data['address'] ?? null),
                'email' => $this->nullableTrim($data['email'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'whatsapp_operational_consent' => $operationalConsent,
                'whatsapp_marketing_consent' => $marketingConsent,
                'consent_recorded_at' => $consentChanged ? now() : $client->consent_recorded_at,
                'is_active' => (bool) ($data['is_active'] ?? $client->is_active),
            ]);

            $client->save();

            return $client->refresh();
        });
    }

    /**
     * Audited PII anonymization preserving client ID and historical/fiscal relations (CA-03-04).
     */
    public function anonymize(User $actor, Client $client, string $reason): Client
    {
        if ($client->is_anonymized) {
            throw ValidationException::withMessages([
                'reason' => 'Este cliente ya fue anonimizado anteriormente.',
            ]);
        }

        return DB::transaction(function () use ($actor, $client, $reason): Client {
            $locked = Client::query()->whereKey($client->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_anonymized) {
                throw ValidationException::withMessages([
                    'reason' => 'Este cliente ya fue anonimizado anteriormente.',
                ]);
            }

            // Disable automatic model diff logging so wiped PII is never copied into activity_log.
            $locked->disableLogging();

            $locked->forceFill([
                'document_number' => 'ANON-'.$locked->id,
                'full_name' => 'Cliente Anonimizado #'.$locked->id,
                'phone_whatsapp' => null,
                'address' => null,
                'email' => null,
                'notes' => null,
                'whatsapp_operational_consent' => false,
                'whatsapp_marketing_consent' => false,
                'is_active' => false,
                'is_anonymized' => true,
                'anonymized_at' => now(),
            ])->save();

            $locked->enableLogging();

            $this->auditLogger->log(
                logName: 'clients',
                event: 'client_anonymized',
                description: "PII del cliente #{$locked->id} anonimizada conservando integridad histórica.",
                subject: $locked,
                causer: $actor,
                properties: [
                    'client_id' => $locked->id,
                    'reason' => trim($reason),
                ],
            );

            return $locked->refresh();
        });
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
