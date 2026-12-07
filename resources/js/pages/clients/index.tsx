import { Link, router, useForm, useHttp, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    ContactRound,
    FilterX,
    Loader2,
    Pencil,
    Plus,
    Search,
    ShieldAlert,
    UserRoundSearch,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { ACTIVE_STATUS_LABELS, DOCUMENT_TYPE_LABELS } from '@/lib/labels';
import {
    anonymize as clientsAnonymize,
    index as clientsIndex,
    lookupDocument as clientsLookupDocument,
    store as clientsStore,
    update as clientsUpdate,
} from '@/routes/clients';
import type {
    ClientItem,
    DocumentLookupResponse,
    DocumentTypeCode,
    PaginatedResponse,
    SharedPageProps,
} from '@/types';

type ClientsPageProps = {
    clients: PaginatedResponse<ClientItem>;
    canCreate: boolean;
    canUpdate: boolean;
    canAnonymize: boolean;
    filters: {
        document_type: string;
        search: string;
        include_anonymized: boolean;
    };
};

type ClientFormState = {
    document_type: DocumentTypeCode;
    document_number: string;
    full_name: string;
    phone_whatsapp: string;
    address: string;
    email: string;
    notes: string;
    whatsapp_operational_consent: boolean;
    whatsapp_marketing_consent: boolean;
    is_active: boolean;
};

type LookupFeedback = {
    variant: 'success' | 'warning';
    message: string;
};

const DOCUMENT_TYPES: DocumentTypeCode[] = ['dni', 'ruc', 'ce', 'passport'];

export default function ClientsIndex({
    clients,
    canCreate,
    canUpdate,
    canAnonymize,
    filters,
}: ClientsPageProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [documentTypeFilter, setDocumentTypeFilter] = useState(
        filters.document_type || 'all',
    );
    const [includeAnonymized, setIncludeAnonymized] = useState(
        filters.include_anonymized,
    );
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingClient, setEditingClient] = useState<ClientItem | null>(null);
    const [lookupFeedback, setLookupFeedback] = useState<LookupFeedback | null>(
        null,
    );
    const [anonymizingClient, setAnonymizingClient] =
        useState<ClientItem | null>(null);

    const form = useForm<ClientFormState>({
        document_type: 'dni',
        document_number: '',
        full_name: '',
        phone_whatsapp: '',
        address: '',
        email: '',
        notes: '',
        whatsapp_operational_consent: true,
        whatsapp_marketing_consent: false,
        is_active: true,
    });

    const anonymizeForm = useForm({
        reason: '',
    });

    const lookupHttp = useHttp<
        { document_type: DocumentTypeCode; document_number: string },
        DocumentLookupResponse
    >({
        document_type: 'dni',
        document_number: '',
    });

    const supportsLookup =
        form.data.document_type === 'dni' || form.data.document_type === 'ruc';

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            clientsIndex.url(),
            {
                search: search || undefined,
                document_type:
                    documentTypeFilter !== 'all'
                        ? documentTypeFilter
                        : undefined,
                include_anonymized: includeAnonymized ? '1' : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        setDocumentTypeFilter('all');
        setIncludeAnonymized(false);
        router.get(clientsIndex.url(), {}, { replace: true });
    }

    function openCreate(): void {
        setEditingClient(null);
        setLookupFeedback(null);
        form.setData({
            document_type: 'dni',
            document_number: '',
            full_name: '',
            phone_whatsapp: '',
            address: '',
            email: '',
            notes: '',
            whatsapp_operational_consent: true,
            whatsapp_marketing_consent: false,
            is_active: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(client: ClientItem): void {
        setEditingClient(client);
        setLookupFeedback(null);
        form.setData({
            document_type: client.document_type,
            document_number: client.document_number,
            full_name: client.full_name,
            phone_whatsapp: client.phone_whatsapp,
            address: client.address,
            email: client.email,
            notes: client.notes,
            whatsapp_operational_consent: client.whatsapp_operational_consent,
            whatsapp_marketing_consent: client.whatsapp_marketing_consent,
            is_active: client.is_active,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleLookup(): void {
        setLookupFeedback(null);
        form.clearErrors('document_number', 'document_type');

        lookupHttp.transform(() => ({
            document_type: form.data.document_type,
            document_number: form.data.document_number.trim(),
        }));

        void lookupHttp
            .post(clientsLookupDocument.url(), {
                onSuccess: (response) => {
                    if (response.found && response.full_name) {
                        form.setData('full_name', response.full_name);
                        if (response.address) {
                            form.setData('address', response.address);
                        }
                        setLookupFeedback({
                            variant: 'success',
                            message: `${response.message ?? 'Datos encontrados.'} (${response.source === 'cache' ? 'Caché local' : 'Proveedor SUNAT/RENIEC'})`,
                        });

                        return;
                    }

                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            response.message ??
                            'No fue posible obtener datos externos. Continúa con el ingreso manual sin detener la atención.',
                    });
                },
                onError: (errors) => {
                    const firstError =
                        errors.document_number ??
                        errors.document_type ??
                        'Verifica el número de documento e intenta nuevamente o ingrésalo de forma manual.';

                    setLookupFeedback({
                        variant: 'warning',
                        message: firstError,
                    });
                },
                onHttpException: () => {
                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            'La consulta DNI/RUC no respondió a tiempo. Continúa con el registro manual inmediato.',
                    });
                },
                onNetworkError: () => {
                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            'Sin conexión con el proveedor de DNI/RUC. Continúa con el registro manual inmediato.',
                    });
                },
            })
            .catch(() => {
                // Handled gracefully through callbacks with immediate manual fallback.
            });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (editingClient) {
            form.put(clientsUpdate.url(editingClient.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(clientsStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    function openAnonymize(client: ClientItem): void {
        setAnonymizingClient(client);
        anonymizeForm.setData('reason', '');
        anonymizeForm.clearErrors();
    }

    function handleAnonymizeSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (!anonymizingClient) {
            return;
        }

        anonymizeForm.post(clientsAnonymize.url(anonymizingClient.id), {
            preserveScroll: true,
            onSuccess: () => {
                anonymizeForm.reset();
                setAnonymizingClient(null);
            },
        });
    }

    return (
        <AppLayout
            title="Clientes"
            subtitle="Catálogo compartido entre sucursales con validación DNI/RUC, consulta externa con respaldo manual y protección de datos personales"
        >
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <ContactRound className="size-5 text-primary" />
                            <span>Clientes registrados ({clients.total})</span>
                            <Badge variant="outline">
                                Compartido entre sucursales
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            Los clientes pueden atenderse en cualquier sucursal
                            conservando su historial de mototaxis y
                            consentimientos de WhatsApp (+51).
                        </CardDescription>
                    </div>
                    {auth.can.create_clients && (
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={!canCreate}
                            title={
                                !canCreate
                                    ? 'Selecciona una sucursal activa para registrar clientes.'
                                    : undefined
                            }
                        >
                            <Plus className="size-4" />
                            Nuevo cliente
                        </Button>
                    )}
                </CardHeader>

                <CardContent className="space-y-5">
                    <search>
                        <form
                            onSubmit={handleFilter}
                            className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="client_search">Buscar</Label>
                                <Input
                                    id="client_search"
                                    type="search"
                                    placeholder="Nombre, DNI/RUC o WhatsApp..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="client_doc_type_filter">
                                    Tipo de documento
                                </Label>
                                <Select
                                    value={documentTypeFilter}
                                    onValueChange={setDocumentTypeFilter}
                                >
                                    <SelectTrigger id="client_doc_type_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos
                                        </SelectItem>
                                        {DOCUMENT_TYPES.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {DOCUMENT_TYPE_LABELS[type]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="flex items-end pb-1">
                                <div className="flex items-center gap-2">
                                    <Switch
                                        id="client_include_anonymized"
                                        checked={includeAnonymized}
                                        onCheckedChange={setIncludeAnonymized}
                                    />
                                    <Label htmlFor="client_include_anonymized">
                                        Incluir anonimizados
                                    </Label>
                                </div>
                            </div>

                            <div className="flex items-end gap-2">
                                <Button type="submit" size="sm">
                                    <Search className="size-4" />
                                    Filtrar
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={handleResetFilters}
                                >
                                    <FilterX className="size-4" />
                                    Limpiar
                                </Button>
                            </div>
                        </form>
                    </search>

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">Documento</th>
                                    <th className="px-4 py-3">
                                        Nombre / Razón social
                                    </th>
                                    <th className="px-4 py-3">Contacto</th>
                                    <th className="px-4 py-3">
                                        WhatsApp / Consentimiento
                                    </th>
                                    <th className="px-4 py-3">Mototaxis</th>
                                    <th className="px-4 py-3">Estado</th>
                                    {(canUpdate || canAnonymize) && (
                                        <th className="px-4 py-3 text-right">
                                            Acciones
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {clients.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={
                                                6 +
                                                (canUpdate || canAnonymize
                                                    ? 1
                                                    : 0)
                                            }
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay clientes que coincidan con
                                            los filtros seleccionados.
                                        </td>
                                    </tr>
                                ) : (
                                    clients.data.map((client) => (
                                        <tr key={client.id}>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                <span className="text-muted-foreground">
                                                    {
                                                        DOCUMENT_TYPE_LABELS[
                                                            client.document_type
                                                        ]
                                                    }
                                                    :{' '}
                                                </span>
                                                <span className="font-semibold">
                                                    {client.document_number}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium">
                                                        {client.full_name}
                                                    </span>
                                                    {client.is_anonymized && (
                                                        <Badge variant="warning">
                                                            PII anonimizado
                                                        </Badge>
                                                    )}
                                                </div>
                                                {client.address && (
                                                    <p className="max-w-xs truncate text-xs text-muted-foreground">
                                                        {client.address}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-mono">
                                                    {client.phone_whatsapp ||
                                                        '—'}
                                                </p>
                                                {client.email && (
                                                    <p className="text-muted-foreground">
                                                        {client.email}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <div className="flex flex-wrap gap-1">
                                                    <Badge
                                                        variant={
                                                            client.whatsapp_operational_consent
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {client.whatsapp_operational_consent
                                                            ? 'Operativo: Sí'
                                                            : 'Operativo: No'}
                                                    </Badge>
                                                    {client.whatsapp_marketing_consent && (
                                                        <Badge variant="outline">
                                                            Comercial: Sí
                                                        </Badge>
                                                    )}
                                                </div>
                                                {client.consent_recorded_at && (
                                                    <p className="mt-1 text-[11px] text-muted-foreground">
                                                        Reg.:{' '}
                                                        {
                                                            client.consent_recorded_at
                                                        }
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs">
                                                {client.owned_vehicles_count}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        client.is_anonymized
                                                            ? 'secondary'
                                                            : client.is_active
                                                              ? 'success'
                                                              : 'secondary'
                                                    }
                                                >
                                                    {client.is_anonymized
                                                        ? 'Anonimizado'
                                                        : client.is_active
                                                          ? ACTIVE_STATUS_LABELS.active
                                                          : ACTIVE_STATUS_LABELS.inactive}
                                                </Badge>
                                            </td>
                                            {(canUpdate || canAnonymize) && (
                                                <td className="px-4 py-3 text-right">
                                                    <div className="flex justify-end gap-2">
                                                        {canUpdate &&
                                                            !client.is_anonymized && (
                                                                <Button
                                                                    type="button"
                                                                    variant="outline"
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        openEdit(
                                                                            client,
                                                                        )
                                                                    }
                                                                >
                                                                    <Pencil className="size-3.5" />
                                                                    Editar
                                                                </Button>
                                                            )}
                                                        {canAnonymize &&
                                                            !client.is_anonymized && (
                                                                <Button
                                                                    type="button"
                                                                    variant="destructive"
                                                                    size="sm"
                                                                    onClick={() =>
                                                                        openAnonymize(
                                                                            client,
                                                                        )
                                                                    }
                                                                >
                                                                    <ShieldAlert className="size-3.5" />
                                                                    Anonimizar
                                                                </Button>
                                                            )}
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {clients.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                Mostrando {clients.from ?? 0}–{clients.to ?? 0}{' '}
                                de {clients.total} clientes
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {clients.links.map((link, index) =>
                                    link.url ? (
                                        <Button
                                            key={`${link.label}-${index}`}
                                            size="sm"
                                            variant={
                                                link.active
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            asChild
                                        >
                                            <Link href={link.url}>
                                                {link.label
                                                    .replace('&laquo;', '«')
                                                    .replace('&raquo;', '»')}
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button
                                            key={`${link.label}-${index}`}
                                            size="sm"
                                            variant="ghost"
                                            disabled
                                        >
                                            {link.label
                                                .replace('&laquo;', '«')
                                                .replace('&raquo;', '»')}
                                        </Button>
                                    ),
                                )}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Create / Edit Client Dialog */}
            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingClient
                                ? 'Editar cliente'
                                : 'Registrar cliente'}
                        </DialogTitle>
                        <DialogDescription>
                            Valida DNI (8 dígitos) o RUC (11 dígitos SUNAT). Si
                            la consulta externa no responde, puedes ingresar los
                            datos manualmente de inmediato.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="client_document_type">
                                    Tipo de documento{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.document_type}
                                    onValueChange={(value) => {
                                        form.setData(
                                            'document_type',
                                            value as DocumentTypeCode,
                                        );
                                        setLookupFeedback(null);
                                    }}
                                >
                                    <SelectTrigger id="client_document_type">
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
                                    message={form.errors.document_type}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="client_document_number">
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
                                        id="client_document_number"
                                        name="document_number"
                                        type="text"
                                        inputMode={
                                            supportsLookup ? 'numeric' : 'text'
                                        }
                                        maxLength={
                                            form.data.document_type === 'dni'
                                                ? 8
                                                : form.data.document_type ===
                                                    'ruc'
                                                  ? 11
                                                  : 25
                                        }
                                        value={form.data.document_number}
                                        onChange={(e) =>
                                            form.setData(
                                                'document_number',
                                                e.target.value.toUpperCase(),
                                            )
                                        }
                                        placeholder={
                                            form.data.document_type === 'dni'
                                                ? '42851920'
                                                : form.data.document_type ===
                                                    'ruc'
                                                  ? '20601234567'
                                                  : 'CE0012345'
                                        }
                                        required
                                        aria-invalid={Boolean(
                                            form.errors.document_number,
                                        )}
                                    />
                                    {supportsLookup && (
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            onClick={handleLookup}
                                            disabled={
                                                lookupHttp.processing ||
                                                form.data.document_number.trim() ===
                                                    ''
                                            }
                                            title="Consultar en RENIEC / SUNAT"
                                        >
                                            {lookupHttp.processing ? (
                                                <Loader2 className="size-4 animate-spin" />
                                            ) : (
                                                <UserRoundSearch className="size-4" />
                                            )}
                                            <span className="hidden sm:inline">
                                                Consultar
                                            </span>
                                        </Button>
                                    )}
                                </div>
                                <InputError
                                    message={form.errors.document_number}
                                />
                            </div>
                        </div>

                        {lookupFeedback && (
                            <Alert
                                variant={lookupFeedback.variant}
                                role="status"
                            >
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
                            <Label htmlFor="client_full_name">
                                Nombres y apellidos o Razón social{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="client_full_name"
                                name="full_name"
                                autoComplete="name"
                                value={form.data.full_name}
                                onChange={(e) =>
                                    form.setData('full_name', e.target.value)
                                }
                                placeholder="Juan Pérez Mamani / Transportes del Sur E.I.R.L."
                                required
                                aria-invalid={Boolean(form.errors.full_name)}
                            />
                            <InputError message={form.errors.full_name} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="client_phone_whatsapp">
                                    WhatsApp Perú (+51)
                                </Label>
                                <Input
                                    id="client_phone_whatsapp"
                                    name="phone_whatsapp"
                                    type="tel"
                                    inputMode="tel"
                                    autoComplete="tel"
                                    value={form.data.phone_whatsapp}
                                    onChange={(e) =>
                                        form.setData(
                                            'phone_whatsapp',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="+51987654321"
                                    aria-invalid={Boolean(
                                        form.errors.phone_whatsapp,
                                    )}
                                />
                                <InputError
                                    message={form.errors.phone_whatsapp}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="client_email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="client_email"
                                    name="email"
                                    type="email"
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    placeholder="cliente@ejemplo.pe"
                                    aria-invalid={Boolean(form.errors.email)}
                                />
                                <InputError message={form.errors.email} />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="client_address">Dirección</Label>
                            <Input
                                id="client_address"
                                name="address"
                                autoComplete="street-address"
                                value={form.data.address}
                                onChange={(e) =>
                                    form.setData('address', e.target.value)
                                }
                                placeholder="Av. Túpac Amaru 1250, Comas, Lima"
                                aria-invalid={Boolean(form.errors.address)}
                            />
                            <InputError message={form.errors.address} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="client_notes">Notas</Label>
                            <Textarea
                                id="client_notes"
                                name="notes"
                                rows={2}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                                placeholder="Observaciones relevantes para recepción o facturación..."
                                aria-invalid={Boolean(form.errors.notes)}
                            />
                            <InputError message={form.errors.notes} />
                        </div>

                        <div className="space-y-3 rounded-lg border p-3">
                            <p className="text-xs font-semibold text-foreground">
                                Consentimientos WhatsApp y estado
                            </p>
                            <div className="flex items-center justify-between gap-3">
                                <Label
                                    htmlFor="client_operational_consent"
                                    className="font-normal"
                                >
                                    Avisos operativos (estado de orden,
                                    presupuesto y entrega)
                                </Label>
                                <Switch
                                    id="client_operational_consent"
                                    checked={
                                        form.data.whatsapp_operational_consent
                                    }
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'whatsapp_operational_consent',
                                            checked,
                                        )
                                    }
                                />
                            </div>

                            <div className="flex items-center justify-between gap-3">
                                <Label
                                    htmlFor="client_marketing_consent"
                                    className="font-normal"
                                >
                                    Promociones y recordatorios comerciales
                                </Label>
                                <Switch
                                    id="client_marketing_consent"
                                    checked={
                                        form.data.whatsapp_marketing_consent
                                    }
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'whatsapp_marketing_consent',
                                            checked,
                                        )
                                    }
                                />
                            </div>

                            <div className="flex items-center justify-between gap-3">
                                <Label htmlFor="client_is_active">
                                    Cliente activo
                                </Label>
                                <Switch
                                    id="client_is_active"
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) =>
                                        form.setData('is_active', checked)
                                    }
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Guardando...'
                                    : 'Guardar cliente'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Anonymize Client PII Dialog */}
            <Dialog
                open={anonymizingClient !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setAnonymizingClient(null);
                    }
                }}
            >
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-destructive">
                            <ShieldAlert className="size-5" />
                            Anonimizar datos personales (PII)
                        </DialogTitle>
                        <DialogDescription>
                            Acción irreversible y auditada. Se limpiarán
                            WhatsApp, dirección, correo, notas y se
                            seudonimizará el nombre y documento de{' '}
                            <strong className="text-foreground">
                                {anonymizingClient?.full_name}
                            </strong>{' '}
                            conservando su ID, historial de propiedad y
                            registros fiscales.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleAnonymizeSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="anonymize_reason">
                                Motivo de anonimización{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Textarea
                                id="anonymize_reason"
                                name="reason"
                                rows={3}
                                value={anonymizeForm.data.reason}
                                onChange={(e) =>
                                    anonymizeForm.setData(
                                        'reason',
                                        e.target.value,
                                    )
                                }
                                placeholder="Solicitud expresa del titular según Ley N.º 29733 de Protección de Datos Personales..."
                                required
                                aria-invalid={Boolean(
                                    anonymizeForm.errors.reason,
                                )}
                            />
                            <InputError message={anonymizeForm.errors.reason} />
                        </div>

                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={anonymizeForm.processing}
                            >
                                {anonymizeForm.processing
                                    ? 'Anonimizando...'
                                    : 'Confirmar anonimización'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
