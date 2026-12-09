import { router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Power, Search, ShieldCheck, Users } from 'lucide-react';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { AppLayout } from '@/layouts/app-layout';
import { roundTotal } from '@/lib/decimal';
import {
    ACTIVE_STATUS_LABELS,
    USER_ROLE_DESCRIPTIONS,
    USER_ROLE_LABELS,
} from '@/lib/labels';
import {
    index as usersIndex,
    store as userStore,
    toggleStatus as userToggleStatus,
    update as userUpdate,
} from '@/routes/settings/users';
import type {
    BranchSummary,
    ManagedUserItem,
    SharedPageProps,
    UserRoleCode,
} from '@/types';

type UsersPageProps = {
    users: ManagedUserItem[];
    branches: BranchSummary[];
    assignableRoles: UserRoleCode[];
    discountLimits: Record<UserRoleCode, string>;
    filters: {
        branch_id: string;
        role: string;
        search: string;
    };
};

export default function UsersSettings({
    users,
    branches,
    assignableRoles,
    discountLimits,
    filters,
}: UsersPageProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const isGeneralAdmin = auth.user?.role === 'general_admin';

    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingUser, setEditingUser] = useState<ManagedUserItem | null>(
        null,
    );
    const [searchText, setSearchText] = useState(filters.search);
    const [roleFilter, setRoleFilter] = useState(filters.role || 'all');
    const [branchFilter, setBranchFilter] = useState(
        filters.branch_id || 'all',
    );
    const [togglingId, setTogglingId] = useState<number | null>(null);

    const defaultBranchId =
        !isGeneralAdmin && auth.user?.branch_id
            ? String(auth.user.branch_id)
            : branches[0]
              ? String(branches[0].id)
              : '';

    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role: (assignableRoles[0] ?? 'operator') as UserRoleCode,
        branch_id: defaultBranchId,
        is_active: true,
        must_change_password: true,
    });

    function openCreate(): void {
        setEditingUser(null);
        const initialRole = (assignableRoles[0] ?? 'operator') as UserRoleCode;
        form.setData({
            name: '',
            email: '',
            password: '',
            password_confirmation: '',
            role: initialRole,
            branch_id: initialRole === 'general_admin' ? '' : defaultBranchId,
            is_active: true,
            must_change_password: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(item: ManagedUserItem): void {
        setEditingUser(item);
        form.setData({
            name: item.name,
            email: item.email,
            password: '',
            password_confirmation: '',
            role: item.role,
            branch_id: item.branch_id ? String(item.branch_id) : '',
            is_active: item.is_active,
            must_change_password: item.must_change_password,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleRoleChange(nextRole: string): void {
        const role = nextRole as UserRoleCode;
        form.setData((prev) => ({
            ...prev,
            role,
            branch_id:
                role === 'general_admin'
                    ? ''
                    : prev.branch_id || defaultBranchId,
        }));
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        const payloadBranchId =
            form.data.role === 'general_admin' || form.data.branch_id === ''
                ? null
                : Number.parseInt(form.data.branch_id, 10);

        form.transform((data) => ({
            ...data,
            branch_id: payloadBranchId,
        }));

        if (editingUser) {
            form.put(userUpdate.url(editingUser.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(userStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    function handleToggleStatus(item: ManagedUserItem): void {
        setTogglingId(item.id);
        router.patch(
            userToggleStatus.url(item.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setTogglingId(null),
            },
        );
    }

    function handleApplyFilters(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            usersIndex.url(),
            {
                search: searchText || undefined,
                role: roleFilter !== 'all' ? roleFilter : undefined,
                branch_id: branchFilter !== 'all' ? branchFilter : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    return (
        <AppLayout
            title="Usuarios y roles"
            subtitle="Control de acceso basado en roles (RBAC), topes de descuento y aislamiento por sucursal"
        >
            <Card>
                <CardHeader className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2">
                            <Users className="size-5 text-primary" />
                            Cuentas registradas ({users.length})
                        </CardTitle>
                        <CardDescription>
                            {isGeneralAdmin
                                ? 'Administración global de cuentas con protección del último Administrador General.'
                                : 'Solo puedes crear y administrar operadores o contadores asignados a tu propia sucursal.'}
                        </CardDescription>
                    </div>
                    <Button type="button" onClick={openCreate}>
                        <Plus className="size-4" />
                        Nuevo usuario
                    </Button>
                </CardHeader>

                <CardContent className="space-y-4">
                    <search>
                        <form
                            onSubmit={handleApplyFilters}
                            className="grid gap-3 sm:grid-cols-4"
                        >
                            <Input
                                type="search"
                                aria-label="Buscar por nombre o correo"
                                placeholder="Buscar nombre o correo..."
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                            />

                            <Select
                                value={roleFilter}
                                onValueChange={setRoleFilter}
                            >
                                <SelectTrigger aria-label="Filtrar por rol">
                                    <SelectValue placeholder="Todos los roles" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Todos los roles
                                    </SelectItem>
                                    {(
                                        [
                                            'general_admin',
                                            'seller',
                                            'mechanic',
                                            'cashier',
                                            'accountant',
                                        ] as UserRoleCode[]
                                    ).map((role) => (
                                        <SelectItem key={role} value={role}>
                                            {USER_ROLE_LABELS[role]}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            {isGeneralAdmin && (
                                <Select
                                    value={branchFilter}
                                    onValueChange={setBranchFilter}
                                >
                                    <SelectTrigger aria-label="Filtrar por sucursal">
                                        <SelectValue placeholder="Todas las sucursales" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas las sucursales
                                        </SelectItem>
                                        <SelectItem value="global">
                                            Alcance global (sin sucursal)
                                        </SelectItem>
                                        {branches.map((branch) => (
                                            <SelectItem
                                                key={branch.id}
                                                value={String(branch.id)}
                                            >
                                                {branch.code} — {branch.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}

                            <Button type="submit" variant="secondary">
                                <Search className="size-4" />
                                Filtrar
                            </Button>
                        </form>
                    </search>

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">Usuario</th>
                                    <th className="px-4 py-3">Rol</th>
                                    <th className="px-4 py-3">Sucursal</th>
                                    <th className="px-4 py-3">Tope desc.</th>
                                    <th className="px-4 py-3">Seguridad</th>
                                    <th className="px-4 py-3">Estado</th>
                                    <th className="px-4 py-3 text-right">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {users.map((item) => (
                                    <tr key={item.id}>
                                        <td className="px-4 py-3">
                                            <p className="font-medium">
                                                {item.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.email}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant="outline">
                                                {USER_ROLE_LABELS[item.role]}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                            {item.branch_name ??
                                                'Alcance global'}
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs">
                                            {roundTotal(
                                                item.max_discount_percent,
                                            )}
                                            %
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap gap-1.5">
                                                {item.two_factor_enabled && (
                                                    <Badge variant="success">
                                                        <ShieldCheck className="size-3" />
                                                        2FA
                                                    </Badge>
                                                )}
                                                {item.must_change_password && (
                                                    <Badge variant="warning">
                                                        Cambio clave
                                                    </Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    item.is_active
                                                        ? 'success'
                                                        : 'secondary'
                                                }
                                            >
                                                {item.is_active
                                                    ? ACTIVE_STATUS_LABELS.active
                                                    : ACTIVE_STATUS_LABELS.inactive}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex justify-end gap-2">
                                                {item.can_edit && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            openEdit(item)
                                                        }
                                                    >
                                                        <Pencil className="size-3.5" />
                                                        Editar
                                                    </Button>
                                                )}
                                                {item.can_toggle_status && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={
                                                            togglingId ===
                                                            item.id
                                                        }
                                                        onClick={() =>
                                                            handleToggleStatus(
                                                                item,
                                                            )
                                                        }
                                                    >
                                                        <Power className="size-3.5" />
                                                        {item.is_active
                                                            ? 'Desactivar'
                                                            : 'Activar'}
                                                    </Button>
                                                )}
                                            </div>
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
                            {editingUser ? 'Editar usuario' : 'Nuevo usuario'}
                        </DialogTitle>
                        <DialogDescription>
                            Asigna rol, sucursal y credenciales. Las cuentas
                            nuevas solicitan cambio de contraseña en su primer
                            ingreso.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="user_name">
                                    Nombre completo{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="user_name"
                                    name="name"
                                    autoComplete="name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                    aria-invalid={Boolean(form.errors.name)}
                                />
                                <InputError message={form.errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="user_email">
                                    Correo electrónico{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="user_email"
                                    name="email"
                                    type="email"
                                    autoComplete="email"
                                    autoCorrect="off"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    required
                                    aria-invalid={Boolean(form.errors.email)}
                                />
                                <InputError message={form.errors.email} />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="user_role">
                                    Rol{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.role}
                                    onValueChange={handleRoleChange}
                                >
                                    <SelectTrigger id="user_role">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {assignableRoles.map((role) => (
                                            <SelectItem key={role} value={role}>
                                                {USER_ROLE_LABELS[role]} (desc.
                                                máx.{' '}
                                                {roundTotal(
                                                    discountLimits[role] ?? '0',
                                                )}
                                                %)
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <p className="text-xs text-muted-foreground">
                                    {USER_ROLE_DESCRIPTIONS[form.data.role]}
                                </p>
                                <InputError message={form.errors.role} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="user_branch">Sucursal</Label>
                                <Select
                                    disabled={
                                        form.data.role === 'general_admin' ||
                                        !isGeneralAdmin
                                    }
                                    value={
                                        form.data.role === 'general_admin'
                                            ? 'global'
                                            : form.data.branch_id || 'global'
                                    }
                                    onValueChange={(val) =>
                                        form.setData(
                                            'branch_id',
                                            val === 'global' ? '' : val,
                                        )
                                    }
                                >
                                    <SelectTrigger id="user_branch">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {(form.data.role === 'general_admin' ||
                                            (isGeneralAdmin &&
                                                form.data.role ===
                                                    'accountant')) && (
                                            <SelectItem value="global">
                                                Alcance global (sin sucursal
                                                fija)
                                            </SelectItem>
                                        )}
                                        {branches.map((branch) => (
                                            <SelectItem
                                                key={branch.id}
                                                value={String(branch.id)}
                                            >
                                                {branch.code} — {branch.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.branch_id} />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="user_password">
                                    {editingUser
                                        ? 'Nueva contraseña (opcional)'
                                        : 'Contraseña inicial *'}
                                </Label>
                                <Input
                                    id="user_password"
                                    name="password"
                                    type="password"
                                    autoComplete="new-password"
                                    value={form.data.password}
                                    onChange={(e) =>
                                        form.setData('password', e.target.value)
                                    }
                                    required={!editingUser}
                                    aria-invalid={Boolean(form.errors.password)}
                                />
                                <InputError message={form.errors.password} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="user_password_confirmation">
                                    Confirmar contraseña
                                </Label>
                                <Input
                                    id="user_password_confirmation"
                                    name="password_confirmation"
                                    type="password"
                                    autoComplete="new-password"
                                    value={form.data.password_confirmation}
                                    onChange={(e) =>
                                        form.setData(
                                            'password_confirmation',
                                            e.target.value,
                                        )
                                    }
                                    required={!editingUser}
                                />
                            </div>
                        </div>

                        <div className="flex flex-col gap-3 rounded-lg border p-3">
                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="user_must_change_password">
                                    Exigir cambio de contraseña al iniciar
                                    sesión
                                </Label>
                                <Switch
                                    id="user_must_change_password"
                                    checked={form.data.must_change_password}
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'must_change_password',
                                            checked,
                                        )
                                    }
                                />
                            </div>

                            <div className="flex items-center justify-between gap-2">
                                <Label htmlFor="user_is_active">
                                    Cuenta activa
                                </Label>
                                <Switch
                                    id="user_is_active"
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
                                    : 'Guardar usuario'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
