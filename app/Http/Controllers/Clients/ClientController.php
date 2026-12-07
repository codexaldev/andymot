<?php

declare(strict_types=1);

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\AnonymizeClientRequest;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Models\Client;
use App\Models\User;
use App\Services\ClientService;
use App\Support\Branch\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ClientController extends Controller
{
    public function __construct(
        private readonly ClientService $clientService,
        private readonly BranchContext $branchContext,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('viewAny', Client::class)) {
            abort(403, 'No tienes permisos para consultar clientes.');
        }

        $filters = [
            'document_type' => $request->query('document_type'),
            'search' => $request->query('search'),
            'include_anonymized' => $request->query('include_anonymized') === '1',
        ];

        $timezone = (string) config('app.timezone', 'America/Lima');

        $paginator = $this->clientService->paginate($filters)->through(static fn (Client $client): array => [
            'id' => $client->id,
            'document_type' => $client->document_type->value,
            'document_number' => $client->document_number,
            'full_name' => $client->full_name,
            'phone_whatsapp' => $client->phone_whatsapp ?? '',
            'address' => $client->address ?? '',
            'email' => $client->email ?? '',
            'notes' => $client->notes ?? '',
            'whatsapp_operational_consent' => $client->whatsapp_operational_consent,
            'whatsapp_marketing_consent' => $client->whatsapp_marketing_consent,
            'consent_recorded_at' => $client->consent_recorded_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'is_active' => $client->is_active,
            'is_anonymized' => $client->is_anonymized,
            'anonymized_at' => $client->anonymized_at?->copy()->timezone($timezone)->format('d/m/Y H:i'),
            'owned_vehicles_count' => (int) ($client->owned_vehicles_count ?? 0),
        ]);

        return Inertia::render('clients/index', [
            'clients' => $paginator,
            'canCreate' => $actor->can('create', Client::class) && $this->branchContext->isBranchScoped(),
            'canUpdate' => $actor->can('clients.update') && $this->branchContext->isBranchScoped(),
            'canAnonymize' => $actor->can('clients.anonymize'),
            'filters' => [
                'document_type' => is_string($filters['document_type']) ? $filters['document_type'] : '',
                'search' => is_string($filters['search']) ? $filters['search'] : '',
                'include_anonymized' => (bool) $filters['include_anonymized'],
            ],
        ]);
    }

    public function store(StoreClientRequest $request): RedirectResponse
    {
        $this->clientService->create($request->validated());

        return redirect()
            ->route('clients.index')
            ->with('success', 'Cliente registrado correctamente.');
    }

    public function update(UpdateClientRequest $request, Client $client): RedirectResponse
    {
        $this->clientService->update($client, $request->validated());

        return redirect()
            ->route('clients.index')
            ->with('success', 'Datos del cliente actualizados.');
    }

    public function anonymize(AnonymizeClientRequest $request, Client $client): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $this->clientService->anonymize($actor, $client, $request->string('reason')->toString());

        return redirect()
            ->route('clients.index')
            ->with('success', 'Datos personales del cliente anonimizados de forma auditada.');
    }
}
