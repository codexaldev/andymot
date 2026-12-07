import { router, useForm, usePage } from '@inertiajs/react';
import {
    FilterX,
    Link2,
    Pencil,
    Plus,
    Search,
    UserRoundX,
    Wrench,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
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
import { formatMoney, roundTotal } from '@/lib/decimal';
import {
    ACTIVE_STATUS_LABELS,
    COMMISSION_TYPE_LABELS,
    DOCUMENT_TYPE_LABELS,
    MECHANIC_SPECIALTY_LABELS,
} from '@/lib/labels';
import {
    index as employeesIndex,
    store as employeesStore,
    update as employeesUpdate,
} from '@/routes/employees';
import type {
    AvailableUserOption,
    CommissionTypeCode,
    DocumentTypeCode,
    EmployeeItem,
    MechanicSpecialtyCode,
    SharedPageProps,
} from '@/types';

type EmployeesPageProps = {
    employees: EmployeeItem[];
    availableUsers: AvailableUserOption[];
    canManage: boolean;
    canViewCompensation: boolean;
    filters: {
        specialty: string;
        search: string;
    };
};

type EmployeeFormState = {
    user_id: string;
    document_type: DocumentTypeCode;
    document_number: string;
    full_name: string;
    phone: string;
    specialty: MechanicSpecialtyCode;
    commission_type: CommissionTypeCode;
    commission_value: string;
    is_active: boolean;
};

const DOCUMENT_TYPES: DocumentTypeCode[] = ['dni', 'ruc', 'ce', 'passport'];
const SPECIALTIES: MechanicSpecialtyCode[] = [
    'engine',
    'electrical',
    'bodywork',
    'general',
];
const COMMISSION_TYPES: CommissionTypeCode[] = [
    'percentage_labor',
    'fixed_per_service',
    'none',
];

export default function EmployeesIndex({
    employees,
    availableUsers,
    canManage,
    canViewCompensation,
    filters,
}: EmployeesPageProps) {
    const { auth, company, branchContext } = usePage<SharedPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [specialtyFilter, setSpecialtyFilter] = useState(
        filters.specialty || 'all',
    );
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editingEmployee, setEditingEmployee] = useState<EmployeeItem | null>(
        null,
    );

    const form = useForm<EmployeeFormState>({
        user_id: '',
        document_type: 'dni',
        document_number: '',
        full_name: '',
        phone: '',
        specialty: 'general',
        commission_type: 'percentage_labor',
        commission_value: '10.0000',
        is_active: true,
    });

    const selectableUsers = useMemo((): AvailableUserOption[] => {
        if (
            editingEmployee &&
            editingEmployee.user_id !== null &&
            editingEmployee.user_name !== null
        ) {
            const exists = availableUsers.some(
                (user) => user.id === editingEmployee.user_id,
            );

            if (!exists) {
                return [
                    {
                        id: editingEmployee.user_id,
                        name: editingEmployee.user_name,
                        email: editingEmployee.user_email ?? '',
                    },
                    ...availableUsers,
                ];
            }
        }

        return availableUsers;
    }, [availableUsers, editingEmployee]);

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            employeesIndex.url(),
            {
                search: search || undefined,
                specialty:
                    specialtyFilter !== 'all' ? specialtyFilter : undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setSearch('');
        setSpecialtyFilter('all');
        router.get(employeesIndex.url(), {}, { replace: true });
    }

    function openCreate(): void {
        setEditingEmployee(null);
        form.setData({
            user_id: '',
            document_type: 'dni',
            document_number: '',
            full_name: '',
            phone: '',
            specialty: 'general',
            commission_type: 'percentage_labor',
            commission_value: '10.0000',
            is_active: true,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function openEdit(employee: EmployeeItem): void {
        setEditingEmployee(employee);
        form.setData({
            user_id: employee.user_id !== null ? String(employee.user_id) : '',
            document_type: employee.document_type,
            document_number: employee.document_number,
            full_name: employee.full_name,
            phone: employee.phone,
            specialty: employee.specialty,
            commission_type: employee.commission_type ?? 'none',
            commission_value: employee.commission_value ?? '0.0000',
            is_active: employee.is_active,
        });
        form.clearErrors();
        setDialogOpen(true);
    }

    function handleSubmit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            user_id: data.user_id === '' ? null : Number(data.user_id),
            commission_value:
                data.commission_type === 'none'
                    ? '0.0000'
                    : data.commission_value,
        }));

        if (editingEmployee) {
            form.put(employeesUpdate.url(editingEmployee.id), {
                preserveScroll: true,
                onSuccess: () => setDialogOpen(false),
            });

            return;
        }

        form.post(employeesStore.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setDialogOpen(false);
            },
        });
    }

    function formatCommissionDisplay(employee: EmployeeItem): string {
        if (
            !employee.commission_type ||
            employee.commission_type === 'none' ||
            employee.commission_value === null
        ) {
            return 'Sin comisión';
        }

        if (employee.commission_type === 'percentage_labor') {
            return `${roundTotal(employee.commission_value)} % mano de obra`;
        }

        return `${formatMoney(employee.commission_value, company.currency_symbol)} / servicio`;
    }

    return (
        <AppLayout
            title="Empleados y mecánicos"
            subtitle="Personal técnico aislado por sucursal con especialidad, reglas de comisión y vinculación opcional a usuario"
        >
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <CardTitle className="flex items-center gap-2">
                            <Wrench className="size-5 text-primary" />
                            Personal registrado ({employees.length})
                        </CardTitle>
                        <CardDescription>
                            Cada mecánico pertenece a una sucursal y puede
                            operar sin cuenta de acceso al sistema o vincularse
                            opcionalmente a un usuario activo de su misma sede.
                        </CardDescription>
                    </div>
                    {auth.can.manage_employees && (
                        <Button
                            type="button"
                            onClick={openCreate}
                            disabled={!canManage}
                            title={
                                !canManage
                                    ? 'Selecciona una sucursal activa para registrar empleados.'
                                    : undefined
                            }
                        >
                            <Plus className="size-4" />
                            Nuevo mecánico
                        </Button>
                    )}
                </CardHeader>

                <CardContent className="space-y-5">
                    <search>
                        <form
                            onSubmit={handleFilter}
                            className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-3"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="employee_search">Buscar</Label>
                                <Input
                                    id="employee_search"
                                    type="search"
                                    placeholder="Nombre o documento..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="employee_specialty_filter">
                                    Especialidad
                                </Label>
                                <Select
                                    value={specialtyFilter}
                                    onValueChange={setSpecialtyFilter}
                                >
                                    <SelectTrigger id="employee_specialty_filter">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas las especialidades
                                        </SelectItem>
                                        {SPECIALTIES.map((specialty) => (
                                            <SelectItem
                                                key={specialty}
                                                value={specialty}
                                            >
                                                {
                                                    MECHANIC_SPECIALTY_LABELS[
                                                        specialty
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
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
                                        Nombre y teléfono
                                    </th>
                                    <th className="px-4 py-3">Especialidad</th>
                                    {branchContext?.is_global && (
                                        <th className="px-4 py-3">Sucursal</th>
                                    )}
                                    <th className="px-4 py-3">
                                        Usuario vinculado
                                    </th>
                                    {canViewCompensation && (
                                        <th className="px-4 py-3">Comisión</th>
                                    )}
                                    <th className="px-4 py-3">Estado</th>
                                    {canManage && (
                                        <th className="px-4 py-3 text-right">
                                            Acciones
                                        </th>
                                    )}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {employees.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={
                                                5 +
                                                (branchContext?.is_global
                                                    ? 1
                                                    : 0) +
                                                (canViewCompensation ? 1 : 0) +
                                                (canManage ? 1 : 0)
                                            }
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay empleados o mecánicos
                                            registrados para los filtros
                                            actuales.
                                        </td>
                                    </tr>
                                ) : (
                                    employees.map((employee) => (
                                        <tr key={employee.id}>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                <span className="text-muted-foreground">
                                                    {
                                                        DOCUMENT_TYPE_LABELS[
                                                            employee
                                                                .document_type
                                                        ]
                                                    }
                                                    :{' '}
                                                </span>
                                                <span className="font-semibold">
                                                    {employee.document_number}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-medium">
                                                    {employee.full_name}
                                                </p>
                                                {employee.phone && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {employee.phone}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant="outline">
                                                    {
                                                        MECHANIC_SPECIALTY_LABELS[
                                                            employee.specialty
                                                        ]
                                                    }
                                                </Badge>
                                            </td>
                                            {branchContext?.is_global && (
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    {employee.branch_name}
                                                </td>
                                            )}
                                            <td className="px-4 py-3 text-xs">
                                                {employee.user_id !== null ? (
                                                    <div className="space-y-0.5">
                                                        <Badge
                                                            variant="secondary"
                                                            className="gap-1"
                                                        >
                                                            <Link2 className="size-3" />
                                                            {employee.user_name}
                                                        </Badge>
                                                        {employee.user_email && (
                                                            <p className="text-muted-foreground">
                                                                {
                                                                    employee.user_email
                                                                }
                                                            </p>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 text-muted-foreground">
                                                        <UserRoundX className="size-3.5" />
                                                        Sin cuenta de usuario
                                                    </span>
                                                )}
                                            </td>
                                            {canViewCompensation && (
                                                <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                    {formatCommissionDisplay(
                                                        employee,
                                                    )}
                                                </td>
                                            )}
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        employee.is_active
                                                            ? 'success'
                                                            : 'secondary'
                                                    }
                                                >
                                                    {employee.is_active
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
                                                            openEdit(employee)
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
                </CardContent>
            </Card>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            {editingEmployee
                                ? 'Editar empleado / mecánico'
                                : 'Registrar empleado / mecánico'}
                        </DialogTitle>
                        <DialogDescription>
                            El mecánico quedará asignado a la sucursal activa.
                            La vinculación con una cuenta de usuario es
                            totalmente opcional.
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={handleSubmit}
                        className="space-y-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="employee_document_type">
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
                                    onValueChange={(value) =>
                                        form.setData(
                                            'document_type',
                                            value as DocumentTypeCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="employee_document_type">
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
                                <Label htmlFor="employee_document_number">
                                    Número de documento{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="employee_document_number"
                                    name="document_number"
                                    type="text"
                                    inputMode={
                                        form.data.document_type === 'dni' ||
                                        form.data.document_type === 'ruc'
                                            ? 'numeric'
                                            : 'text'
                                    }
                                    maxLength={
                                        form.data.document_type === 'dni'
                                            ? 8
                                            : form.data.document_type === 'ruc'
                                              ? 11
                                              : 20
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
                                            ? '45821034'
                                            : '20601234567'
                                    }
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.document_number,
                                    )}
                                />
                                <InputError
                                    message={form.errors.document_number}
                                />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="employee_full_name">
                                    Nombre completo{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Input
                                    id="employee_full_name"
                                    name="full_name"
                                    autoComplete="name"
                                    value={form.data.full_name}
                                    onChange={(e) =>
                                        form.setData(
                                            'full_name',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Carlos Quispe Huamán"
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.full_name,
                                    )}
                                />
                                <InputError message={form.errors.full_name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="employee_phone">Teléfono</Label>
                                <Input
                                    id="employee_phone"
                                    name="phone"
                                    type="tel"
                                    autoComplete="tel"
                                    value={form.data.phone}
                                    onChange={(e) =>
                                        form.setData('phone', e.target.value)
                                    }
                                    placeholder="+51987654321"
                                    aria-invalid={Boolean(form.errors.phone)}
                                />
                                <InputError message={form.errors.phone} />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="employee_specialty">
                                    Especialidad{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.specialty}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'specialty',
                                            value as MechanicSpecialtyCode,
                                        )
                                    }
                                >
                                    <SelectTrigger id="employee_specialty">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {SPECIALTIES.map((specialty) => (
                                            <SelectItem
                                                key={specialty}
                                                value={specialty}
                                            >
                                                {
                                                    MECHANIC_SPECIALTY_LABELS[
                                                        specialty
                                                    ]
                                                }
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.specialty} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="employee_user_id">
                                    Usuario del sistema (opcional)
                                </Label>
                                <Select
                                    value={form.data.user_id || 'none'}
                                    onValueChange={(value) =>
                                        form.setData(
                                            'user_id',
                                            value === 'none' ? '' : value,
                                        )
                                    }
                                >
                                    <SelectTrigger id="employee_user_id">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Sin cuenta de usuario
                                        </SelectItem>
                                        {selectableUsers.map((user) => (
                                            <SelectItem
                                                key={user.id}
                                                value={String(user.id)}
                                            >
                                                {user.name} ({user.email})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={form.errors.user_id} />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="employee_commission_type">
                                    Regla de comisión{' '}
                                    <span
                                        aria-hidden="true"
                                        className="text-destructive"
                                    >
                                        *
                                    </span>
                                </Label>
                                <Select
                                    value={form.data.commission_type}
                                    onValueChange={(value) => {
                                        const nextType =
                                            value as CommissionTypeCode;
                                        form.setData(
                                            'commission_type',
                                            nextType,
                                        );
                                        if (nextType === 'none') {
                                            form.setData(
                                                'commission_value',
                                                '0.0000',
                                            );
                                        }
                                    }}
                                >
                                    <SelectTrigger id="employee_commission_type">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {COMMISSION_TYPES.map((type) => (
                                            <SelectItem key={type} value={type}>
                                                {COMMISSION_TYPE_LABELS[type]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={form.errors.commission_type}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="employee_commission_value">
                                    {form.data.commission_type ===
                                    'percentage_labor'
                                        ? 'Porcentaje (%)'
                                        : `Monto fijo (${company.currency_symbol})`}
                                </Label>
                                <Input
                                    id="employee_commission_value"
                                    name="commission_value"
                                    type="text"
                                    inputMode="decimal"
                                    disabled={
                                        form.data.commission_type === 'none'
                                    }
                                    value={form.data.commission_value}
                                    onChange={(e) =>
                                        form.setData(
                                            'commission_value',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="15.00"
                                    aria-invalid={Boolean(
                                        form.errors.commission_value,
                                    )}
                                />
                                {form.data.commission_type !== 'none' && (
                                    <p className="text-xs text-muted-foreground">
                                        Vista previa:{' '}
                                        {form.data.commission_type ===
                                        'percentage_labor'
                                            ? `${roundTotal(form.data.commission_value)} % sobre mano de obra`
                                            : `${formatMoney(form.data.commission_value, company.currency_symbol)} por servicio`}
                                    </p>
                                )}
                                <InputError
                                    message={form.errors.commission_value}
                                />
                            </div>
                        </div>

                        <div className="flex items-center justify-between gap-2 rounded-lg border p-3">
                            <Label htmlFor="employee_is_active">
                                Empleado activo
                            </Label>
                            <Switch
                                id="employee_is_active"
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
                                    : 'Guardar mecánico'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
