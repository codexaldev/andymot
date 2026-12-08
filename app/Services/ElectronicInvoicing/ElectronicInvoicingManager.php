<?php

declare(strict_types=1);

namespace App\Services\ElectronicInvoicing;

use App\Contracts\ElectronicInvoicingProvider;
use App\Enums\ElectronicProviderType;
use App\Exceptions\ElectronicInvoicingException;
use App\Models\ElectronicInvoicingSetting;
use App\Services\ElectronicInvoicing\Providers\FakeElectronicInvoicingProvider;
use App\Services\ElectronicInvoicing\Providers\HttpPseElectronicInvoicingProvider;

final readonly class ElectronicInvoicingManager
{
    public function __construct(
        private FakeElectronicInvoicingProvider $fakeProvider,
        private HttpPseElectronicInvoicingProvider $httpPseProvider,
    ) {}

    public function resolve(ElectronicInvoicingSetting $settings): ElectronicInvoicingProvider
    {
        return match ($settings->provider) {
            ElectronicProviderType::Fake => $this->fakeProvider,
            ElectronicProviderType::PseHttp => $this->httpPseProvider,
            ElectronicProviderType::Greenter => throw ElectronicInvoicingException::providerNotConfigured(
                'greenter (requiere instalar greenter/greenter y habilitar ext-soap en PHP)',
            ),
        };
    }
}
