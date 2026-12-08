import { useForm } from '@inertiajs/react';
import {
    Building,
    CalendarClock,
    Pencil,
    Plus,
    Smartphone,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { InputError } from '@/components/input-error';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { AppLayout } from '@/layouts/app-layout';
import {
    ACTIVE_STATUS_LABELS,
    CURRENCY_LABELS,
    YAPE_PROVIDER_LABELS,
} from '@/lib/labels';
import {
    store as banksStore,
    update as banksUpdate,
} from '@/routes/settings/payment-catalogs/banks';
import {
    store as termsStore,
    update as termsUpdate,
} from '@/routes/settings/payment-catalogs/terms';
import {
    store as yapeStore,
    update as yapeUpdate,
} from '@/routes/settings/payment-catalogs/yape';
import type {
    BankItem,
    CurrencyCodeValue,
    PaymentTermItem,
    YapeAccountItem,
    YapeAccountProviderCode,
} from '@/types';

type PaymentCatalogsPageProps = {
    banks: BankItem[];
    yapeAccounts: YapeAccountItem[];
    paymentTerms: PaymentTermItem[];
    canManage: boolean;
};

export default function PaymentCatalogsIndex({
    banks,
    yapeAccounts,
    paymentTerms,
    canManage,
}: PaymentCatalogsPageProps) {
    // Bank modal
    const [bankOpen, setBankOpen] = useState(false);
    const [editingBank, setEditingBank] = useState<BankItem | null>(null);
    const bankForm = useForm({
        code: '',
        name: '',
        short_name: '',
        account_number: '',
        cci: '',
        account_holder: '',
        currency_code: 'PEN' as CurrencyCodeValue,
        is_active: true,
    });

    // Yape / Plin modal
    const [yapeOpen, setYapeOpen] = useState(false);
    const [editingYape, setEditingYape] = useState<YapeAccountItem | null>(
        null,
    );
    const yapeForm = useForm({
        provider: 'yape' as YapeAccountProviderCode,
        alias: '',
        phone_number: '',
        holder_name: '',
        is_active: true,
    });

    // Payment term modal
    const [termOpen, setTermOpen] = useState(false);
    const [editingTerm, setEditingTerm] = useState<PaymentTermItem | null>(
        null,
    );
    const termForm = useForm({
        code: '',
        name: '',
        days: '0',
        is_default: false,
        is_active: true,
    });

    function openBankModal(bank?: BankItem): void {
        setEditingBank(bank ?? null);
        bankForm.setData({
            code: bank?.code ?? '',
            name: bank?.name ?? '',
            short_name: bank?.short_name ?? '',
            account_number: bank?.account_number ?? '',
            cci: bank?.cci ?? '',
            account_holder: bank?.account_holder ?? '',
            currency_code: bank?.currency_code ?? 'PEN',
            is_active: bank?.is_active ?? true,
        });
        bankForm.clearErrors();
        setBankOpen(true);
    }

    function submitBank(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (editingBank) {
            bankForm.put(banksUpdate.url(editingBank.id), {
                preserveScroll: true,
                onSuccess: () => setBankOpen(false),
            });
        } else {
            bankForm.post(banksStore.url(), {
                preserveScroll: true,
                onSuccess: () => setBankOpen(false),
            });
        }
    }

    function openYapeModal(account?: YapeAccountItem): void {
        setEditingYape(account ?? null);
        yapeForm.setData({
            provider: account?.provider ?? 'yape',
            alias: account?.alias ?? '',
            phone_number: account?.phone_number ?? '',
            holder_name: account?.holder_name ?? '',
            is_active: account?.is_active ?? true,
        });
        yapeForm.clearErrors();
        setYapeOpen(true);
    }

    function submitYape(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        if (editingYape) {
            yapeForm.put(yapeUpdate.url(editingYape.id), {
                preserveScroll: true,
                onSuccess: () => setYapeOpen(false),
            });
        } else {
            yapeForm.post(yapeStore.url(), {
                preserveScroll: true,
                onSuccess: () => setYapeOpen(false),
            });
        }
    }

    function openTermModal(term?: PaymentTermItem): void {
        setEditingTerm(term ?? null);
        termForm.setData({
            code: term?.code ?? '',
            name: term?.name ?? '',
            days: String(term?.days ?? 0),
            is_default: term?.is_default ?? false,
            is_active: term?.is_active ?? true,
        });
        termForm.clearErrors();
        setTermOpen(true);
    }

    function submitTerm(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        termForm.transform((data) => ({
            ...data,
            days: Number(data.days || 0),
        }));

        if (editingTerm) {
            termForm.put(termsUpdate.url(editingTerm.id), {
                preserveScroll: true,
                onSuccess: () => setTermOpen(false),
            });
        } else {
            termForm.post(termsStore.url(), {
                preserveScroll: true,
                onSuccess: () => setTermOpen(false),
            });
        }
    }

    return (
        <AppLayout
            title="Catálogos de medios de pago"
            subtitle="Cuentas bancarias, billeteras Yape/Plin y condiciones de pago (contado y crédito)"
        >
            <Tabs defaultValue="banks">
                <TabsList className="w-full justify-start overflow-x-auto">
                    <TabsTrigger value="banks">
                        <Building className="size-4" />
                        Bancos ({banks.length})
                    </TabsTrigger>
                    <TabsTrigger value="yape">
                        <Smartphone className="size-4" />
                        Yape / Plin ({yapeAccounts.length})
                    </TabsTrigger>
                    <TabsTrigger value="terms">
                        <CalendarClock className="size-4" />
                        Condiciones de pago ({paymentTerms.length})
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="banks">
                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
                            <div>
                                <CardTitle className="text-base">
                                    Cuentas bancarias
                                </CardTitle>
                                <CardDescription>
                                    Bancos disponibles para transferencias en
                                    POS, cobros de taller y pagos a proveedores.
                                </CardDescription>
                            </div>
                            {canManage && (
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => openBankModal()}
                                >
                                    <Plus className="size-4" />
                                    Nuevo banco
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Tabla de cuentas bancarias"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Código / Banco
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Cuenta / CCI
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Moneda
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Estado
                                            </th>
                                            {canManage && (
                                                <th
                                                    scope="col"
                                                    className="px-3 py-2.5 text-right"
                                                >
                                                    Acciones
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {banks.map((bank) => (
                                            <tr key={bank.id}>
                                                <td className="px-3 py-2.5">
                                                    <p className="font-mono font-bold">
                                                        {bank.code}
                                                    </p>
                                                    <p className="text-foreground">
                                                        {bank.name} (
                                                        {bank.short_name})
                                                    </p>
                                                </td>
                                                <td className="px-3 py-2.5 font-mono">
                                                    <p>
                                                        {bank.account_number ||
                                                            '—'}
                                                    </p>
                                                    {bank.cci && (
                                                        <p className="text-[11px] text-muted-foreground">
                                                            CCI: {bank.cci}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5 font-mono">
                                                    {bank.currency_code}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <Badge
                                                        variant={
                                                            bank.is_active
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {bank.is_active
                                                            ? ACTIVE_STATUS_LABELS.active
                                                            : ACTIVE_STATUS_LABELS.inactive}
                                                    </Badge>
                                                </td>
                                                {canManage && (
                                                    <td className="px-3 py-2.5 text-right">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                openBankModal(
                                                                    bank,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-3.5" />
                                                            Editar
                                                        </Button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="yape">
                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
                            <div>
                                <CardTitle className="text-base">
                                    Cuentas Yape y Plin
                                </CardTitle>
                                <CardDescription>
                                    Billeteras digitales peruanas habilitadas
                                    para cobros rápidos.
                                </CardDescription>
                            </div>
                            {canManage && (
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => openYapeModal()}
                                >
                                    <Plus className="size-4" />
                                    Nueva cuenta Yape / Plin
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Tabla de cuentas Yape y Plin"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Billetera / Alias
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Celular
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Titular
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Estado
                                            </th>
                                            {canManage && (
                                                <th
                                                    scope="col"
                                                    className="px-3 py-2.5 text-right"
                                                >
                                                    Acciones
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {yapeAccounts.map((acc) => (
                                            <tr key={acc.id}>
                                                <td className="px-3 py-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <Badge variant="outline">
                                                            {
                                                                YAPE_PROVIDER_LABELS[
                                                                    acc.provider
                                                                ]
                                                            }
                                                        </Badge>
                                                        <span className="font-medium">
                                                            {acc.alias}
                                                        </span>
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5 font-mono">
                                                    {acc.phone_number}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    {acc.holder_name}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <Badge
                                                        variant={
                                                            acc.is_active
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {acc.is_active
                                                            ? ACTIVE_STATUS_LABELS.active
                                                            : ACTIVE_STATUS_LABELS.inactive}
                                                    </Badge>
                                                </td>
                                                {canManage && (
                                                    <td className="px-3 py-2.5 text-right">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                openYapeModal(
                                                                    acc,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-3.5" />
                                                            Editar
                                                        </Button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="terms">
                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
                            <div>
                                <CardTitle className="text-base">
                                    Condiciones y plazos de pago
                                </CardTitle>
                                <CardDescription>
                                    Define plazos de vencimiento para ventas a
                                    crédito y seguimiento de CxC.
                                </CardDescription>
                            </div>
                            {canManage && (
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => openTermModal()}
                                >
                                    <Plus className="size-4" />
                                    Nueva condición
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <div
                                tabIndex={0}
                                role="region"
                                aria-label="Tabla de condiciones de pago"
                                className="overflow-x-auto rounded-lg border"
                            >
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b bg-muted/50 text-muted-foreground uppercase">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Código
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Nombre
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5 text-right"
                                            >
                                                Días
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-3 py-2.5"
                                            >
                                                Estado
                                            </th>
                                            {canManage && (
                                                <th
                                                    scope="col"
                                                    className="px-3 py-2.5 text-right"
                                                >
                                                    Acciones
                                                </th>
                                            )}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {paymentTerms.map((term) => (
                                            <tr key={term.id}>
                                                <td className="px-3 py-2.5 font-mono font-bold">
                                                    {term.code}
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <span>{term.name}</span>
                                                        {term.is_default && (
                                                            <Badge variant="outline">
                                                                Predeterminada
                                                            </Badge>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5 text-right font-mono">
                                                    {term.days} días
                                                </td>
                                                <td className="px-3 py-2.5">
                                                    <Badge
                                                        variant={
                                                            term.is_active
                                                                ? 'success'
                                                                : 'secondary'
                                                        }
                                                    >
                                                        {term.is_active
                                                            ? ACTIVE_STATUS_LABELS.active
                                                            : ACTIVE_STATUS_LABELS.inactive}
                                                    </Badge>
                                                </td>
                                                {canManage && (
                                                    <td className="px-3 py-2.5 text-right">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                openTermModal(
                                                                    term,
                                                                )
                                                            }
                                                        >
                                                            <Pencil className="size-3.5" />
                                                            Editar
                                                        </Button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>

            {/* Bank dialog */}
            <Dialog open={bankOpen} onOpenChange={setBankOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            {editingBank
                                ? `Editar banco ${editingBank.code}`
                                : 'Nueva cuenta bancaria'}
                        </DialogTitle>
                    </DialogHeader>
                    <form
                        onSubmit={submitBank}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="bank_code">Código *</Label>
                                <Input
                                    id="bank_code"
                                    value={bankForm.data.code}
                                    onChange={(e) =>
                                        bankForm.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="BCP-PEN"
                                />
                                <InputError message={bankForm.errors.code} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="bank_short">
                                    Nombre corto *
                                </Label>
                                <Input
                                    id="bank_short"
                                    value={bankForm.data.short_name}
                                    onChange={(e) =>
                                        bankForm.setData(
                                            'short_name',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="BCP"
                                />
                                <InputError
                                    message={bankForm.errors.short_name}
                                />
                            </div>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="bank_name">
                                Nombre del banco *
                            </Label>
                            <Input
                                id="bank_name"
                                value={bankForm.data.name}
                                onChange={(e) =>
                                    bankForm.setData('name', e.target.value)
                                }
                                placeholder="Banco de Crédito del Perú"
                            />
                            <InputError message={bankForm.errors.name} />
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="bank_acc">N° de cuenta</Label>
                                <Input
                                    id="bank_acc"
                                    value={bankForm.data.account_number}
                                    onChange={(e) =>
                                        bankForm.setData(
                                            'account_number',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="bank_cci">CCI</Label>
                                <Input
                                    id="bank_cci"
                                    value={bankForm.data.cci}
                                    onChange={(e) =>
                                        bankForm.setData('cci', e.target.value)
                                    }
                                />
                            </div>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="bank_holder">Titular</Label>
                                <Input
                                    id="bank_holder"
                                    value={bankForm.data.account_holder}
                                    onChange={(e) =>
                                        bankForm.setData(
                                            'account_holder',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="bank_currency">Moneda</Label>
                                <Select
                                    value={bankForm.data.currency_code}
                                    onValueChange={(v) =>
                                        bankForm.setData(
                                            'currency_code',
                                            v as CurrencyCodeValue,
                                        )
                                    }
                                >
                                    <SelectTrigger id="bank_currency">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="PEN">
                                            {CURRENCY_LABELS.PEN}
                                        </SelectItem>
                                        <SelectItem value="USD">
                                            {CURRENCY_LABELS.USD}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                            <Label htmlFor="bank_active">Cuenta activa</Label>
                            <Switch
                                id="bank_active"
                                checked={bankForm.data.is_active}
                                onCheckedChange={(c) =>
                                    bankForm.setData('is_active', c)
                                }
                            />
                        </div>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={bankForm.processing}
                            >
                                Guardar
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Yape/Plin dialog */}
            <Dialog open={yapeOpen} onOpenChange={setYapeOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {editingYape
                                ? 'Editar cuenta Yape / Plin'
                                : 'Nueva cuenta Yape / Plin'}
                        </DialogTitle>
                    </DialogHeader>
                    <form
                        onSubmit={submitYape}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="yape_provider">
                                    Billetera *
                                </Label>
                                <Select
                                    value={yapeForm.data.provider}
                                    onValueChange={(v) =>
                                        yapeForm.setData(
                                            'provider',
                                            v as YapeAccountProviderCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="yape_provider">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="yape">
                                            Yape
                                        </SelectItem>
                                        <SelectItem value="plin">
                                            Plin
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="yape_phone">Celular *</Label>
                                <Input
                                    id="yape_phone"
                                    value={yapeForm.data.phone_number}
                                    onChange={(e) =>
                                        yapeForm.setData(
                                            'phone_number',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="987654321"
                                />
                                <InputError
                                    message={yapeForm.errors.phone_number}
                                />
                            </div>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="yape_alias">Alias *</Label>
                            <Input
                                id="yape_alias"
                                value={yapeForm.data.alias}
                                onChange={(e) =>
                                    yapeForm.setData('alias', e.target.value)
                                }
                                placeholder="Yape Caja Principal"
                            />
                            <InputError message={yapeForm.errors.alias} />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="yape_holder">Titular *</Label>
                            <Input
                                id="yape_holder"
                                value={yapeForm.data.holder_name}
                                onChange={(e) =>
                                    yapeForm.setData(
                                        'holder_name',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={yapeForm.errors.holder_name} />
                        </div>
                        <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                            <Label htmlFor="yape_active">Cuenta activa</Label>
                            <Switch
                                id="yape_active"
                                checked={yapeForm.data.is_active}
                                onCheckedChange={(c) =>
                                    yapeForm.setData('is_active', c)
                                }
                            />
                        </div>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={yapeForm.processing}
                            >
                                Guardar
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Payment term dialog */}
            <Dialog open={termOpen} onOpenChange={setTermOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {editingTerm
                                ? `Editar condición ${editingTerm.code}`
                                : 'Nueva condición de pago'}
                        </DialogTitle>
                    </DialogHeader>
                    <form
                        onSubmit={submitTerm}
                        className="space-y-3"
                        noValidate
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1">
                                <Label htmlFor="term_code">Código *</Label>
                                <Input
                                    id="term_code"
                                    value={termForm.data.code}
                                    onChange={(e) =>
                                        termForm.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    placeholder="CREDITO-15"
                                />
                                <InputError message={termForm.errors.code} />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="term_days">Días *</Label>
                                <Input
                                    id="term_days"
                                    type="number"
                                    min={0}
                                    max={365}
                                    value={termForm.data.days}
                                    onChange={(e) =>
                                        termForm.setData('days', e.target.value)
                                    }
                                />
                                <InputError message={termForm.errors.days} />
                            </div>
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor="term_name">Nombre *</Label>
                            <Input
                                id="term_name"
                                value={termForm.data.name}
                                onChange={(e) =>
                                    termForm.setData('name', e.target.value)
                                }
                                placeholder="Crédito 15 días"
                            />
                            <InputError message={termForm.errors.name} />
                        </div>
                        <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                            <Label htmlFor="term_default">
                                Condición predeterminada
                            </Label>
                            <Switch
                                id="term_default"
                                checked={termForm.data.is_default}
                                onCheckedChange={(c) =>
                                    termForm.setData('is_default', c)
                                }
                            />
                        </div>
                        <div className="flex items-center justify-between rounded-lg border px-3 py-2">
                            <Label htmlFor="term_active">Activa</Label>
                            <Switch
                                id="term_active"
                                checked={termForm.data.is_active}
                                onCheckedChange={(c) =>
                                    termForm.setData('is_active', c)
                                }
                            />
                        </div>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                type="submit"
                                disabled={termForm.processing}
                            >
                                Guardar
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
