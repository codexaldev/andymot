import { Link, router, useForm, useHttp, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    FilterX,
    Loader2,
    Pencil,
    Plus,
    Search,
    Truck,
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
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { AppLayout } from '@/layouts/app-layout';
import { ACTIVE_STATUS_LABELS } from '@/lib/labels';
import { lookupDocument as clientsLookupDocument } from '@/routes/clients';
import {
    index as suppliersIndex,
    store as suppliersStore,
    update as suppliersUpdate,
} from '@/routes/suppliers';
import type {
    DocumentLookupResponse,
    PaginatedResponse,
    SharedPageProps,
    SupplierItem,
} from '@/types';

type SuppliersPageProps = {
    suppliers: PaginatedResponse<SupplierItem>;
    canManage: boolean;
    filters: {
        search: string;
    };
};

type LookupFeedback = {
    variant: 'success' | 'warning';
    message: string;
};

export default function SuppliersIndex({
    suppliers,
    canManage,
    filters,
}: SuppliersPageProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingSupplier, setEditingSupplier] = useState<SupplierItem | null>(
        null,
    );
    const [lookupFeedback, setLookupFeedback] = useState<LookupFeedback | null>(
        null,
    );

    const form = useForm({
        ruc: '',
        business_name: '',
        trade_name: '',
        contact_name: '',
        phone: '',
        email: '',
        address: '',
        notes: '',
        is_active: true,
    });

    const lookupHttp = useHttp<
        { document_type: 'ruc'; document_number: string },
        DocumentLookupResponse
    >({
        document_type: 'ruc',
        document_number: '',
    });

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            suppliersIndex.url(),
            { search: search || undefined },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        router.get(suppliersIndex.url(), {}, { replace: true });
    }

    function openCreate(): void {
        setEditingSupplier(null);
        setLookupFeedback(null);
        form.setData({
            ruc: '',
            business_name: '',
            trade_name: '',
            contact_name: '',
            phone: '',
            email: '',
            address: '',
            notes: '',
            is_active: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(supplier: SupplierItem): void {
        setEditingSupplier(supplier);
        setLookupFeedback(null);
        form.setData({
            ruc: supplier.ruc,
            business_name: supplier.business_name,
            trade_name: supplier.trade_name,
            contact_name: supplier.contact_name,
            phone: supplier.phone,
            email: supplier.email,
            address: supplier.address,
            notes: supplier.notes,
            is_active: supplier.is_active,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleRucLookup(): void {
        setLookupFeedback(null);
        form.clearErrors('ruc');

        lookupHttp.transform(() => ({
            document_type: 'ruc',
            document_number: form.data.ruc.trim(),
        }));

        void lookupHttp
            .post(clientsLookupDocument.url(), {
                onSuccess: (response) => {
                    if (response.found && response.full_name) {
                        form.setData('business_name', response.full_name);
                        if (response.address) {
                            form.setData('address', response.address);
                        }
                        setLookupFeedback({
                            variant: 'success',
                            message:
                                response.message ??
                                'Razón social consultada en SUNAT.',
                        });

                        return;
                    }

                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            response.message ??
                            'No se pudo consultar SUNAT. Ingresa los datos manualmente.',
                    });
                },
                onError: (errors) => {
                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            errors.document_number ??
                            'Verifica el RUC de 11 dígitos o ingresa los datos manualmente.',
                    });
                },
                onHttpException: () => {
                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            'La consulta SUNAT no respondió. Continúa con el ingreso manual.',
                    });
                },
                onNetworkError: () => {
                    setLookupFeedback({
                        variant: 'warning',
                        message:
                            'Sin conexión con el servicio externo. Continúa con el ingreso manual.',
                    });
                },
            })
            .catch(() => {
                // Handled through callbacks with manual fallback.
            });
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (editingSupplier) {
            form.put(suppliersUpdate.url(editingSupplier.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(suppliersStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    return (
        <AppLayout
            title="Proveedores"
            subtitle="Catálogo compartido de importadores y distribuidores con RUC SUNAT validado"
        >
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex flex-wrap items-center gap-2">
                            <Truck className="size-5 text-primary" />
                            <span>
                                Proveedores registrados ({suppliers.total})
                            </span>
                            <Badge variant="outline">
                                Compartido entre sucursales
                            </Badge>
                        </CardTitle>
                        <CardDescription>
                            Proveedores de repuestos originales Bajaj,
                            alternativos y lubricantes validados con dígito
                            verificador SUNAT.
                        </CardDescription>
                    </div>
                    {auth.can.manage_suppliers && (
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={!canManage}
                        >
                            <Plus className="size-4" />
                            Nuevo proveedor
                        </Button>
                    )}
                </CardHeader>

                <CardContent className="space-y-5">
                    <search>
                        <form
                            onSubmit={handleFilter}
                            className="flex flex-wrap items-end gap-3 rounded-lg border bg-muted/30 p-4"
                        >
                            <div className="min-w-60 flex-1 space-y-1">
                                <Label htmlFor="supplier_search">Buscar</Label>
                                <Input
                                    id="supplier_search"
                                    type="search"
                                    placeholder="RUC, razón social, nombre comercial o contacto..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>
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
                        </form>
                    </search>

                    <div
                        tabIndex={0}
                        role="region"
                        aria-labelledby="suppliers-table-caption"
                        className="overflow-x-auto rounded-lg border"
                    >
                        <table className="w-full text-left text-sm">
                            <caption
                                id="suppliers-table-caption"
                                className="sr-only"
                            >
                                Directorio compartido de proveedores
                            </caption>
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th scope="col" className="px-4 py-3">
                                        RUC
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Razón social
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Contacto
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Correo / Dirección
                                    </th>
                                    <th scope="col" className="px-4 py-3">
                                        Estado
                                    </th>
                                    {canManage && (
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right"
                                        >
                                            Acciones
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {suppliers.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5 + (canManage ? 1 : 0)}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay proveedores registrados para
                                            la búsqueda actual.
                                        </td>
                                    </tr>
                                ) : (
                                    suppliers.data.map((supplier) => (
                                        <tr key={supplier.id}>
                                            <td className="px-4 py-3 font-mono text-xs font-semibold whitespace-nowrap">
                                                {supplier.ruc}
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium">
                                                    {supplier.business_name}
                                                </p>
                                                {supplier.trade_name && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {supplier.trade_name}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-medium">
                                                    {supplier.contact_name ||
                                                        '—'}
                                                </p>
                                                {supplier.phone && (
                                                    <p className="font-mono text-muted-foreground">
                                                        {supplier.phone}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="max-w-xs px-4 py-3 text-xs text-muted-foreground">
                                                {supplier.email && (
                                                    <p className="truncate text-foreground">
                                                        {supplier.email}
                                                    </p>
                                                )}
                                                <p className="truncate">
                                                    {supplier.address || '—'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        supplier.is_active
                                                            ? 'success'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {supplier.is_active
                                                        ? ACTIVE_STATUS_LABELS.active
                                                        : ACTIVE_STATUS_LABELS.inactive}
                                                </Badge>
                                            </td>
                                            {canManage && (
                                                <td className="px-4 py-3 text-right">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openEdit(supplier)
                                                        }
                                                    >
                                                        <Pencil className="size-3.5" />
                                                        Editar
                                                    </Button>
                                                </td>
                                            )}
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {suppliers.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                Mostrando {suppliers.from ?? 0}–
                                {suppliers.to ?? 0} de {suppliers.total}{' '}
                                proveedores
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {suppliers.links.map((link, index) =>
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

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingSupplier
                                ? 'Editar proveedor'
                                : 'Registrar proveedor'}
                        </DialogTitle>
                        <DialogDescription>
                            Valida RUC peruano de 11 dígitos con algoritmo
                            SUNAT.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="sup_ruc">
                                RUC (11 dígitos){' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <div className="flex gap-2">
                                <Input
                                    id="sup_ruc"
                                    name="ruc"
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={11}
                                    value={form.data.ruc}
                                    onChange={(e) =>
                                        form.setData(
                                            'ruc',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    placeholder="20604512892"
                                    required
                                    aria-invalid={Boolean(form.errors.ruc)}
                                />
                                <Button
                                    type="button"
                                    variant="secondary"
                                    onClick={handleRucLookup}
                                    disabled={
                                        lookupHttp.processing ||
                                        form.data.ruc.length !== 11
                                    }
                                >
                                    {lookupHttp.processing ? (
                                        <Loader2 className="size-4 animate-spin" />
                                    ) : (
                                        <UserRoundSearch className="size-4" />
                                    )}
                                    <span className="hidden sm:inline">
                                        Consultar SUNAT
                                    </span>
                                </Button>
                            </div>
                            <InputError message={form.errors.ruc} />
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

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="sup_business_name">
                                    Razón social{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="sup_business_name"
                                    name="business_name"
                                    value={form.data.business_name}
                                    onChange={(e) =>
                                        form.setData(
                                            'business_name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.business_name,
                                    )}
                                />
                                <InputError
                                    message={form.errors.business_name}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup_trade_name">
                                    Nombre comercial
                                </Label>
                                <Input
                                    id="sup_trade_name"
                                    name="trade_name"
                                    value={form.data.trade_name}
                                    onChange={(e) =>
                                        form.setData(
                                            'trade_name',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="sup_contact_name">
                                    Persona de contacto
                                </Label>
                                <Input
                                    id="sup_contact_name"
                                    name="contact_name"
                                    value={form.data.contact_name}
                                    onChange={(e) =>
                                        form.setData(
                                            'contact_name',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup_phone">Teléfono</Label>
                                <Input
                                    id="sup_phone"
                                    name="phone"
                                    type="tel"
                                    autoComplete="tel"
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                    placeholder="+51981223344"
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="sup_email">
                                    Correo electrónico
                                </Label>
                                <Input
                                    id="sup_email"
                                    name="email"
                                    type="email"
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    aria-invalid={Boolean(form.errors.email)}
                                />
                                <InputError message={form.errors.email} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup_address">Dirección</Label>
                                <Input
                                    id="sup_address"
                                    name="address"
                                    autoComplete="street-address"
                                    value={form.data.address}
                                    onChange={(e) =>
                                        form.setData('address', e.target.value)
                                    }
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="sup_notes">Notas comerciales</Label>
                            <Textarea
                                id="sup_notes"
                                name="notes"
                                rows={2}
                                value={form.data.notes}
                                onChange={(e) =>
                                    form.setData('notes', e.target.value)
                                }
                            />
                        </div>

                        <div className="flex items-center justify-between gap-2 rounded-lg border p-3">
                            <Label htmlFor="sup_is_active">
                                Proveedor activo
                            </Label>
                            <Switch
                                id="sup_is_active"
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked)
                                }
                            />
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
                                    : 'Guardar proveedor'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
