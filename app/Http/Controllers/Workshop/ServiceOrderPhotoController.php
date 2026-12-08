<?php

declare(strict_types=1);

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workshop\StoreServiceOrderPhotoRequest;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderInspectionPhoto;
use App\Models\User;
use App\Services\Workshop\ServiceOrderPhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class ServiceOrderPhotoController extends Controller
{
    public function __construct(
        private readonly ServiceOrderPhotoService $photoService,
    ) {}

    public function show(
        Request $request,
        ServiceOrder $serviceOrder,
        ServiceOrderInspectionPhoto $photo,
    ): HttpResponse {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('view', $serviceOrder)) {
            abort(403, 'No tienes permisos para ver fotografías de órdenes de otra sucursal.');
        }

        if ($photo->branch_id !== $serviceOrder->branch_id) {
            abort(403, 'Acceso denegado: la fotografía pertenece a otra sucursal.');
        }

        if ($photo->service_order_id !== $serviceOrder->id) {
            abort(404, 'La fotografía no pertenece a la orden solicitada.');
        }

        $disk = Storage::disk($photo->disk);

        if (! $disk->exists($photo->path)) {
            abort(404, 'El archivo fotográfico no se encuentra disponible.');
        }

        $bytes = $disk->get($photo->path);

        if (! is_string($bytes)) {
            abort(404, 'No se pudo leer el archivo fotográfico.');
        }

        return response($bytes, 200, [
            'Content-Type' => $photo->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function store(StoreServiceOrderPhotoRequest $request, ServiceOrder $serviceOrder): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $file = $request->file('photo');
        if (! $file instanceof UploadedFile) {
            abort(422, 'Debes adjuntar un archivo fotográfico válido.');
        }

        $caption = $request->filled('caption') ? $request->string('caption')->toString() : null;

        $this->photoService->addPhoto(
            actor: $actor,
            serviceOrder: $serviceOrder,
            file: $file,
            expectedLockVersion: $request->integer('lock_version'),
            caption: $caption,
        );

        return redirect()
            ->route('service-orders.show', $serviceOrder)
            ->with('success', 'Fotografía validada, re-codificada y almacenada en disco privado.');
    }

    public function destroy(
        Request $request,
        ServiceOrder $serviceOrder,
        ServiceOrderInspectionPhoto $photo,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        if (! $actor->can('update', $serviceOrder)) {
            abort(403, 'No tienes permisos para eliminar fotografías de esta orden.');
        }

        if ($photo->branch_id !== $serviceOrder->branch_id) {
            abort(403, 'Acceso denegado: la fotografía pertenece a otra sucursal.');
        }

        if ($photo->service_order_id !== $serviceOrder->id) {
            abort(404, 'La fotografía no pertenece a esta orden.');
        }

        $validated = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
        ]);

        $this->photoService->deletePhoto(
            actor: $actor,
            serviceOrder: $serviceOrder,
            photo: $photo,
            expectedLockVersion: (int) $validated['lock_version'],
        );

        return redirect()
            ->route('service-orders.show', $serviceOrder)
            ->with('success', 'Fotografía eliminada del expediente de inspección.');
    }
}
