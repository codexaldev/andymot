import { useHttp } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Loader2,
    UserRoundSearch,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { DOCUMENT_TYPE_LABELS } from '@/lib/labels';
import { lookupDocument as clientsLookupDocument } from '@/routes/clients';
import { quickClient as serviceOrdersQuickClient } from '@/routes/service-orders';
import type {
    DocumentLookupResponse,
    DocumentTypeCode,
    QuickClientOption,
} from '@/types';

type QuickClientModalProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCreated: (client: QuickClientOption) => void;
};

type QuickClientPayload = {
    document_type: DocumentTypeCode;
    document_number: string;
    full_name: string;
    phone_whatsapp: string;
    address: string;
    whatsapp_operational_consent: boolean;
    whatsapp_marketing_consent: boolean;
    is_active: boolean;
};

type QuickClientResponse = {
    client: QuickClientOption;
};

const DOCUMENT_TYPES: DocumentTypeCode[] = ['dni', 'ruc', 'ce', 'passport'];

export function QuickClientModal({
    open,
    onOpenChange,
    onCreated,
}: QuickClientModalProps) {
    const [lookupFeedback, setLookupFeedback] = useState<{
        variant: 'success' | 'warning';
        message: string;
    } | null>(null);

    const createHttp = useHttp<QuickClientPayload, QuickClientResponse>({
        document_type: 'dni',
        document_number: '',
        full_name: '',
        phone_whatsapp: '',
        address: '',
        whatsapp_operational_consent: true,
        whatsapp_marketing_consent: false,
        is_active: true,
    });

    const lookupHttp = useHttp<
        { document_type: DocumentTypeCode; document_number: string },
        DocumentLookupResponse
    >({
        document_type: 'dni',
        document_number: '',
    });

    const supportsLookup =
        createHttp.data.document_type === 'dni' ||
        createHttp.data.document_type === 'ruc';

    function handleLookup(): void {
        setLookupFeedback(null);
        createHttp.clearErrors('document_number', 'document_type');

        lookupHttp.transform(() => ({
            document_type: createHttp.data.document_type,
            document_number: createHttp.data.document_number.trim(),
        }));

        void lookupHttp
            .post(clientsLookupDocument.url(), {
                onSuccess: (response) => {
                    if (response.found && response.full_name) {
                        createHttp.setData('full_name', response.full_name);
                        if (response.address) {
                            createHttp.setData('address', response.address);
                        }
                        setLookupFeedback({
                            variant: 'success',
                            message:
                                response.message ??
                                'Datos consultados correctamente.',
                        });
                    } else {
                        setLookupFeedback({
                            variant: 'warning',
                            message:
                                response.message ??
                                'Sin resultados automáticos. Continúa con el ingreso manual.',
                        });
                    }
                },
                onError: () => {
                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            'No se pudo consultar el servicio externo de DNI/RUC. Puedes ingresar los datos manualmente sin detener la recepción.',
                    });
                },
            })
            .catch(() => {
                setLookupFeedback({
                    variant: 'warning',
                    message:
                        'Servicio externo DNI/RUC no disponible. Continúa con el ingreso manual.',
                });
            });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        void createHttp
            .post(serviceOrdersQuickClient.url(), {
                onSuccess: (response) => {
                    onCreated(response.client);
                    createHttp.reset();
                    createHttp.clearErrors();
                    setLookupFeedback(null);
                    onOpenChange(false);
                },
            })
            .catch(() => {
                // Validation errors are bound automatically to createHttp.errors.
            });
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Alta rápida de cliente</DialogTitle>
                    <DialogDescription>
                        Registra al propietario o cliente sin salir de la
                        recepción. Si falla la consulta DNI/RUC, ingresa los
                        datos manualmente.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="quick_client_doc_type">
                                Tipo de documento{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Select
                                value={createHttp.data.document_type}
                                onValueChange={(value) => {
                                    createHttp.setData(
                                        'document_type',
                                        value as DocumentTypeCode,
                                    );
                                    setLookupFeedback(null);
                                }}
                            >
                                <SelectTrigger
                                    id="quick_client_doc_type"
                                    className="min-h-11 sm:min-h-9"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {DOCUMENT_TYPES.map((type) => (
                                        <SelectItem key={type} value={type}>
                                            {DOCUMENT_TYPE_LABELS[type]}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError
                                message={createHttp.errors.document_type}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="quick_client_doc_number">
                                Número de documento{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <div className="flex gap-2">
                                <Input
                                    id="quick_client_doc_number"
                                    name="document_number"
                                    inputMode={
                                        supportsLookup ? 'numeric' : 'text'
                                    }
                                    autoCorrect="off"
                                    autoCapitalize="characters"
                                    spellCheck={false}
                                    value={createHttp.data.document_number}
                                    onChange={(e) =>
                                        createHttp.setData(
                                            'document_number',
                                            e.target.value,
                                        )
                                    }
                                    placeholder={
                                        createHttp.data.document_type === 'ruc'
                                            ? '20601234565'
                                            : '43219876'
                                    }
                                    className="min-h-11 font-mono text-base sm:min-h-9 sm:text-sm"
                                    aria-invalid={Boolean(
                                        createHttp.errors.document_number,
                                    )}
                                    required
                                />
                                {supportsLookup && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="min-h-11 shrink-0 sm:min-h-9"
                                        onClick={handleLookup}
                                        disabled={
                                            lookupHttp.processing ||
                                            createHttp.data.document_number.trim() ===
                                                ''
                                        }
                                        aria-label="Consultar DNI o RUC"
                                    >
                                        {lookupHttp.processing ? (
                                            <Loader2 className="size-4 animate-spin" />
                                        ) : (
                                            <UserRoundSearch className="size-4" />
                                        )}
                                        <span className="hidden sm:inline">
                                            Buscar
                                        </span>
                                    </Button>
                                )}
                            </div>
                            <InputError
                                message={createHttp.errors.document_number}
                            />
                        </div>
                    </div>

                    {lookupFeedback && (
                        <Alert variant={lookupFeedback.variant} role="status">
                            {lookupFeedback.variant === 'success' ? (
                                <CheckCircle2 />
                            ) : (
                                <AlertTriangle />
                            )}
                            <AlertDescription>
                                {lookupFeedback.message}
                            </AlertDescription>
                        </Alert>
                    )}

                    <div className="space-y-1.5">
                        <Label htmlFor="quick_client_full_name">
                            Nombres completos o razón social{' '}
                            <span
                                aria-hidden="true"
                                className="text-destructive"
                            >
                                *
                            </span>
                        </Label>
                        <Input
                            id="quick_client_full_name"
                            name="full_name"
                            autoComplete="name"
                            value={createHttp.data.full_name}
                            onChange={(e) =>
                                createHttp.setData('full_name', e.target.value)
                            }
                            placeholder="Ej.: Juan Carlos Mamani Condori"
                            className="min-h-11 text-base sm:min-h-9 sm:text-sm"
                            aria-invalid={Boolean(createHttp.errors.full_name)}
                            required
                        />
                        <InputError message={createHttp.errors.full_name} />
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="quick_client_whatsapp">
                                WhatsApp (Perú +51)
                            </Label>
                            <Input
                                id="quick_client_whatsapp"
                                name="phone_whatsapp"
                                type="tel"
                                autoComplete="tel"
                                inputMode="tel"
                                value={createHttp.data.phone_whatsapp}
                                onChange={(e) =>
                                    createHttp.setData(
                                        'phone_whatsapp',
                                        e.target.value,
                                    )
                                }
                                placeholder="987654321 o +51987654321"
                                className="min-h-11 font-mono text-base sm:min-h-9 sm:text-sm"
                                aria-invalid={Boolean(
                                    createHttp.errors.phone_whatsapp,
                                )}
                            />
                            <InputError
                                message={createHttp.errors.phone_whatsapp}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="quick_client_address">
                                Dirección
                            </Label>
                            <Input
                                id="quick_client_address"
                                name="address"
                                autoComplete="street-address"
                                value={createHttp.data.address}
                                onChange={(e) =>
                                    createHttp.setData(
                                        'address',
                                        e.target.value,
                                    )
                                }
                                placeholder="Av. / Jr. y distrito"
                                className="min-h-11 text-base sm:min-h-9 sm:text-sm"
                                aria-invalid={Boolean(
                                    createHttp.errors.address,
                                )}
                            />
                            <InputError message={createHttp.errors.address} />
                        </div>
                    </div>

                    <div className="flex items-center justify-between rounded-lg border bg-muted/30 px-3 py-2.5">
                        <Label
                            htmlFor="quick_client_wa_consent"
                            className="cursor-pointer text-xs font-normal"
                        >
                            Autoriza avisos operativos por WhatsApp (estado de
                            orden y entrega)
                        </Label>
                        <Switch
                            id="quick_client_wa_consent"
                            checked={
                                createHttp.data.whatsapp_operational_consent
                            }
                            onCheckedChange={(checked) =>
                                createHttp.setData(
                                    'whatsapp_operational_consent',
                                    checked,
                                )
                            }
                        />
                    </div>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button
                                type="button"
                                variant="outline"
                                className="min-h-11 sm:min-h-9"
                            >
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            type="submit"
                            className="min-h-11 sm:min-h-9"
                            disabled={createHttp.processing}
                        >
                            {createHttp.processing
                                ? 'Registrando...'
                                : 'Guardar y seleccionar cliente'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
