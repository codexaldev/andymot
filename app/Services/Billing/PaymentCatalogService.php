<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\CurrencyCode;
use App\Enums\YapeAccountProvider;
use App\Models\Bank;
use App\Models\PaymentTerm;
use App\Models\User;
use App\Models\YapeAccount;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Manages shared Peruvian payment catalogs: banks, Yape/Plin accounts, and payment terms.
 */
final readonly class PaymentCatalogService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createBank(User $actor, array $data): Bank
    {
        return DB::transaction(function () use ($actor, $data): Bank {
            $bank = Bank::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'short_name' => trim((string) $data['short_name']),
                'account_number' => $this->nullableTrim($data['account_number'] ?? null),
                'cci' => $this->nullableTrim($data['cci'] ?? null),
                'account_holder' => $this->nullableTrim($data['account_holder'] ?? null),
                'currency_code' => CurrencyCode::from((string) ($data['currency_code'] ?? CurrencyCode::Pen->value)),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->auditLogger->log(
                logName: 'payment_catalogs',
                event: 'bank_created',
                description: "Banco {$bank->code} ({$bank->short_name}) registrado.",
                subject: $bank,
                causer: $actor,
                properties: ['code' => $bank->code, 'currency_code' => $bank->currency_code->value],
            );

            return $bank;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateBank(User $actor, Bank $bank, array $data): Bank
    {
        return DB::transaction(function () use ($actor, $bank, $data): Bank {
            $bank->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'short_name' => trim((string) $data['short_name']),
                'account_number' => $this->nullableTrim($data['account_number'] ?? null),
                'cci' => $this->nullableTrim($data['cci'] ?? null),
                'account_holder' => $this->nullableTrim($data['account_holder'] ?? null),
                'currency_code' => CurrencyCode::from((string) ($data['currency_code'] ?? $bank->currency_code->value)),
                'is_active' => (bool) ($data['is_active'] ?? $bank->is_active),
            ]);
            $bank->save();

            $this->auditLogger->log(
                logName: 'payment_catalogs',
                event: 'bank_updated',
                description: "Banco {$bank->code} actualizado.",
                subject: $bank,
                causer: $actor,
                properties: ['code' => $bank->code, 'is_active' => $bank->is_active],
            );

            return $bank->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createYapeAccount(User $actor, array $data): YapeAccount
    {
        return DB::transaction(function () use ($actor, $data): YapeAccount {
            $account = YapeAccount::query()->create([
                'provider' => YapeAccountProvider::from((string) ($data['provider'] ?? YapeAccountProvider::Yape->value)),
                'alias' => trim((string) $data['alias']),
                'phone_number' => trim((string) $data['phone_number']),
                'holder_name' => trim((string) $data['holder_name']),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->auditLogger->log(
                logName: 'payment_catalogs',
                event: 'yape_account_created',
                description: "Cuenta {$account->provider->value} '{$account->alias}' registrada.",
                subject: $account,
                causer: $actor,
                properties: ['provider' => $account->provider->value, 'alias' => $account->alias],
            );

            return $account;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateYapeAccount(User $actor, YapeAccount $account, array $data): YapeAccount
    {
        return DB::transaction(function () use ($actor, $account, $data): YapeAccount {
            $account->fill([
                'provider' => YapeAccountProvider::from((string) ($data['provider'] ?? $account->provider->value)),
                'alias' => trim((string) $data['alias']),
                'phone_number' => trim((string) $data['phone_number']),
                'holder_name' => trim((string) $data['holder_name']),
                'is_active' => (bool) ($data['is_active'] ?? $account->is_active),
            ]);
            $account->save();

            $this->auditLogger->log(
                logName: 'payment_catalogs',
                event: 'yape_account_updated',
                description: "Cuenta {$account->provider->value} '{$account->alias}' actualizada.",
                subject: $account,
                causer: $actor,
                properties: ['provider' => $account->provider->value, 'is_active' => $account->is_active],
            );

            return $account->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createPaymentTerm(User $actor, array $data): PaymentTerm
    {
        return DB::transaction(function () use ($actor, $data): PaymentTerm {
            $isDefault = (bool) ($data['is_default'] ?? false);
            if ($isDefault) {
                PaymentTerm::query()->where('is_default', true)->update(['is_default' => false]);
            }

            $term = PaymentTerm::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'days' => max(0, (int) ($data['days'] ?? 0)),
                'is_default' => $isDefault,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->auditLogger->log(
                logName: 'payment_catalogs',
                event: 'payment_term_created',
                description: "Condición de pago {$term->code} ({$term->name}) registrada.",
                subject: $term,
                causer: $actor,
                properties: ['code' => $term->code, 'days' => $term->days],
            );

            return $term;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePaymentTerm(User $actor, PaymentTerm $term, array $data): PaymentTerm
    {
        return DB::transaction(function () use ($actor, $term, $data): PaymentTerm {
            $isDefault = (bool) ($data['is_default'] ?? $term->is_default);
            if ($isDefault) {
                PaymentTerm::query()
                    ->where('id', '!=', $term->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $term->fill([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'days' => max(0, (int) ($data['days'] ?? $term->days)),
                'is_default' => $isDefault,
                'is_active' => (bool) ($data['is_active'] ?? $term->is_active),
            ]);
            $term->save();

            $this->auditLogger->log(
                logName: 'payment_catalogs',
                event: 'payment_term_updated',
                description: "Condición de pago {$term->code} actualizada.",
                subject: $term,
                causer: $actor,
                properties: ['code' => $term->code, 'days' => $term->days, 'is_active' => $term->is_active],
            );

            return $term->refresh();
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
