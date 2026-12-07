import { useForm } from '@inertiajs/react';
import { GitBranch, Pencil, Plus } from 'lucide-react';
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
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { AppLayout } from '@/layouts/app-layout';
import { ACTIVE_STATUS_LABELS } from '@/lib/labels';
import {
    store as branchStore,
    update as branchUpdate,
} from '@/routes/settings/branches';
import type { BranchItem } from '@/types';

type BranchesPageProps = {
    branches: BranchItem[];
};

export default function BranchesSettings({ branches }: BranchesPageProps) {
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingBranch, setEditingBranch] = useState<BranchItem | null>(null);

    const form = useForm({
        code: '',
        name: '',
        address: '',
        fiscal_address: '',
        ubigeo: '',
        sunat_establishment_code: '0000',
        phone: '',
        is_main: false,
        is_active: true,
    });

    function openCreate(): void {
        setEditingBranch(null);
        form.setData({
            code: '',
            name: '',
            address: '',
            fiscal_address: '',
            ubigeo: '',
            sunat_establishment_code: '0000',
            phone: '',
            is_main: false,
            is_active: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(branch: BranchItem): void {
        setEditingBranch(branch);
        form.setData({
            code: branch.code,
            name: branch.name,
            address: branch.address,
            fiscal_address: branch.fiscal_address,
            ubigeo: branch.ubigeo,
            sunat_establishment_code: branch.sunat_establishment_code,
            phone: branch.phone,
            is_main: branch.is_main,
            is_active: branch.is_active,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        if (editingBranch) {
            form.put(branchUpdate.url(editingBranch.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(branchStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    return (
        <AppLayout
            title="Sucursales"
            subtitle="Administración global de sedes y establecimientos anexos SUNAT"
        >
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2">
                            <GitBranch className="size-5 text-primary" />
                            Sucursales registradas ({branches.length})
                        </CardTitle>
                        <CardDescription>
                            Cada sucursal define su dirección fiscal, UBIGEO de
                            6 dígitos y código de establecimiento SUNAT (0000
                            para domicilio fiscal principal).
                        </CardDescription>
                    </div>
                    <Button type="button" onClick={openCreate}>
                        <Plus className="size-4" />
                        Nueva sucursal
                    </Button>
                </CardHeader>

                <CardContent>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">Código</th>
                                    <th className="px-4 py-3">Sucursal</th>
                                    <th className="px-4 py-3">
                                        SUNAT / UBIGEO
                                    </th>
                                    <th className="px-4 py-3">Dirección</th>
                                    <th className="px-4 py-3">Usuarios</th>
                                    <th className="px-4 py-3">Estado</th>
                                    <th className="px-4 py-3 text-right">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {branches.map((branch) => (
                                    <tr key={branch.id}>
                                        <td className="px-4 py-3 font-mono text-xs font-semibold">
                                            {branch.code}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-medium">
                                                    {branch.name}
                                                </span>
                                                {branch.is_main && (
                                                    <Badge variant="default">
                                                        Principal
                                                    </Badge>
                                                )}
                                            </div>
                                            {branch.phone && (
                                                <p className="text-xs text-muted-foreground">
                                                    {branch.phone}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs">
                                            <div>
                                                Estab.:{' '}
                                                {
                                                    branch.sunat_establishment_code
                                                }
                                            </div>
                                            <div className="text-muted-foreground">
                                                UBIGEO: {branch.ubigeo || '—'}
                                            </div>
                                        </td>
                                        <td className="max-w-xs px-4 py-3 text-xs text-muted-foreground">
                                            <p className="truncate text-foreground">
                                                {branch.address}
                                            </p>
                                            {branch.fiscal_address && (
                                                <p className="truncate">
                                                    Fiscal:{' '}
                                                    {branch.fiscal_address}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs">
                                            {branch.users_count}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    branch.is_active
                                                        ? 'success'
                                                        : 'secondary'
                                                }
                                            >
                                                {branch.is_active
                                                    ? ACTIVE_STATUS_LABELS.active
                                                    : ACTIVE_STATUS_LABELS.inactive}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => openEdit(branch)}
                                            >
                                                <Pencil className="size-3.5" />
                                                Editar
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingBranch
                                ? 'Editar sucursal'
                                : 'Nueva sucursal'}
                        </DialogTitle>
                        <DialogDescription>
                            Completa los datos operativos y los códigos de
                            establecimiento SUNAT de la sede.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="branch_code">
                                    Código{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="branch_code"
                                    name="code"
                                    value={form.data.code}
                                    onChange={(e) =>
                                        form.setData(
                                            'code',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    autoCorrect="off"
                                    spellCheck={false}
                                    placeholder="SUC-02"
                                    required
                                    aria-invalid={Boolean(form.errors.code)}
                                />
                                <InputError message={form.errors.code} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="branch_name">
                                    Nombre de sucursal{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="branch_name"
                                    name="name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    placeholder="Sede Norte"
                                    required
                                    aria-invalid={Boolean(form.errors.name)}
                                />
                                <InputError message={form.errors.name} />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="branch_address">
                                Dirección comercial{' '}
                                <span
                                    aria-hidden="true"
                                    className="text-destructive"
                                >
                                    *
                                </span>
                            </Label>
                            <Input
                                id="branch_address"
                                name="address"
                                autoComplete="street-address"
                                value={form.data.address}
                                onChange={(e) =>
                                    form.setData('address', e.target.value)
                                }
                                required
                                aria-invalid={Boolean(form.errors.address)}
                            />
                            <InputError message={form.errors.address} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="branch_fiscal_address">
                                Dirección fiscal SUNAT
                            </Label>
                            <Input
                                id="branch_fiscal_address"
                                name="fiscal_address"
                                value={form.data.fiscal_address}
                                onChange={(e) =>
                                    form.setData(
                                        'fiscal_address',
                                        e.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    form.errors.fiscal_address,
                                )}
                            />
                            <InputError message={form.errors.fiscal_address} />
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="branch_ubigeo">
                                    UBIGEO (6 dígitos)
                                </Label>
                                <Input
                                    id="branch_ubigeo"
                                    name="ubigeo"
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={6}
                                    value={form.data.ubigeo}
                                    onChange={(e) =>
                                        form.setData(
                                            'ubigeo',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    placeholder="150101"
                                    aria-invalid={Boolean(form.errors.ubigeo)}
                                />
                                <InputError message={form.errors.ubigeo} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="branch_sunat_code">
                                    Estab. SUNAT{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="branch_sunat_code"
                                    name="sunat_establishment_code"
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={4}
                                    value={form.data.sunat_establishment_code}
                                    onChange={(e) =>
                                        form.setData(
                                            'sunat_establishment_code',
                                            e.target.value.replace(/\D/g, ''),
                                        )
                                    }
                                    placeholder="0000"
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.sunat_establishment_code,
                                    )}
                                />
                                <InputError
                                    message={
                                        form.errors.sunat_establishment_code
                                    }
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="branch_phone">Teléfono</Label>
                                <Input
                                    id="branch_phone"
                                    name="phone"
                                    type="tel"
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                />
                                <InputError message={form.errors.phone} />
                            </div>
                        </div>

                        <div className="flex flex-col gap-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="branch_is_main">
                                    Sucursal principal
                                </Label>
                                <Switch
                                    id="branch_is_main"
                                    checked={form.data.is_main}
                                    onCheckedChange={(checked) =>
                                        form.setData('is_main', checked)
                                    }
                                />
                            </div>
                            <InputError message={form.errors.is_main} />

                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="branch_is_active">
                                    Sucursal activa
                                </Label>
                                <Switch
                                    id="branch_is_active"
                                    checked={form.data.is_active}
                                    onCheckedChange={(checked) =>
                                        form.setData('is_active', checked)
                                    }
                                />
                            </div>
                            <InputError message={form.errors.is_active} />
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
                                    : 'Guardar sucursal'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
