<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\CompanySetting;
use App\Models\ElectronicInvoicingSetting;
use App\Models\ElectronicVoidRequest;
use App\Models\Invoice;
use App\Services\ElectronicInvoicing\Data\ConnectionTestResult;
use App\Services\ElectronicInvoicing\Data\ElectronicDispatchResult;

interface ElectronicInvoicingProvider
{
    public function name(): string;

    public function sendDocument(
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult;

    public function sendVoidCommunication(
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult;

    public function sendDailySummaryVoid(
        ElectronicVoidRequest $voidRequest,
        Invoice $invoice,
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ElectronicDispatchResult;

    public function testConnection(
        CompanySetting $company,
        ElectronicInvoicingSetting $settings,
    ): ConnectionTestResult;
}
