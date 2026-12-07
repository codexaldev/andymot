import { Link, router } from '@inertiajs/react';
import { Eye, FilterX, ScrollText, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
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
    DialogContent,
    DialogDescription,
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
import { AppLayout } from '@/layouts/app-layout';
import {
    AUDIT_LOG_CATEGORY_LABELS,
    getAuditCategoryLabel,
    getAuditEventLabel,
} from '@/lib/labels';
import { index as auditLogIndex } from '@/routes/settings/audit-log';
import type { AuditLogItem, BranchSummary, PaginatedResponse } from '@/types';

type AuditLogPageProps = {
    logs: PaginatedResponse<AuditLogItem>;
    filters: {
        log_name: string;
        event: string;
        causer_id: string;
        branch_id: string;
        date_from: string;
        date_to: string;
        search: string;
    };
    users: Array<{ id: number; name: string; email: string }>;
    branches: BranchSummary[];
};

const CATEGORIES = Object.keys(AUDIT_LOG_CATEGORY_LABELS);

export default function AuditLogSettings({
    logs,
    filters,
    users,
    branches,
}: AuditLogPageProps) {
    const [logName, setLogName] = useState(filters.log_name || 'all');
    const [causerId, setCauserId] = useState(filters.causer_id || 'all');
    const [branchId, setBranchId] = useState(filters.branch_id || 'all');
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);
    const [search, setSearch] = useState(filters.search);
    const [selectedLog, setSelectedLog] = useState<AuditLogItem | null>(null);

    function handleFilter(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            auditLogIndex.url(),
            {
                log_name: logName !== 'all' ? logName : undefined,
                causer_id: causerId !== 'all' ? causerId : undefined,
                branch_id: branchId !== 'all' ? branchId : undefined,
                date_from: dateFrom || undefined,
                date_to: dateTo || undefined,
                search: search || undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    function handleResetFilters(): void {
        setLogName('all');
        setCauserId('all');
        setBranchId('all');
        setDateFrom('');
        setDateTo('');
        setSearch('');
        router.get(auditLogIndex.url(), {}, { replace: true });
    }

    return (
        <AppLayout
            title="Bitácora de auditoría"
            subtitle="Registro inmutable de seguridad, accesos, roles, sucursales y cambios críticos (sin secretos)"
        >
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <ScrollText className="size-5 text-primary" />
                        Eventos registrados ({logs.total})
                    </CardTitle>
                    <CardDescription>
                        Acceso exclusivo para Administrador General. Las
                        contraseñas, tokens y claves 2FA nunca se almacenan en
                        auditoría.
                    </CardDescription>
                </CardHeader>

                <CardContent className="space-y-5">
                    <search>
                        <form
                            onSubmit={handleFilter}
                            className="grid gap-3 rounded-lg border bg-muted/30 p-4 sm:grid-cols-2 lg:grid-cols-6"
                        >
                            <div className="space-y-1">
                                <Label htmlFor="audit_search">Buscar</Label>
                                <Input
                                    id="audit_search"
                                    type="search"
                                    placeholder="Descripción o evento..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="audit_category">
                                    Categoría
                                </Label>
                                <Select
                                    value={logName}
                                    onValueChange={setLogName}
                                >
                                    <SelectTrigger id="audit_category">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas
                                        </SelectItem>
                                        {CATEGORIES.map((category) => (
                                            <SelectItem
                                                key={category}
                                                value={category}
                                            >
                                                {getAuditCategoryLabel(
                                                    category,
                                                )}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="audit_user">Usuario</Label>
                                <Select
                                    value={causerId}
                                    onValueChange={setCauserId}
                                >
                                    <SelectTrigger id="audit_user">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todos
                                        </SelectItem>
                                        {users.map((user) => (
                                            <SelectItem
                                                key={user.id}
                                                value={String(user.id)}
                                            >
                                                {user.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="audit_branch">Sucursal</Label>
                                <Select
                                    value={branchId}
                                    onValueChange={setBranchId}
                                >
                                    <SelectTrigger id="audit_branch">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Todas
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
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="audit_date_from">Desde</Label>
                                <Input
                                    id="audit_date_from"
                                    type="date"
                                    value={dateFrom}
                                    onChange={(e) =>
                                        setDateFrom(e.target.value)
                                    }
                                />
                            </div>

                            <div className="space-y-1">
                                <Label htmlFor="audit_date_to">Hasta</Label>
                                <Input
                                    id="audit_date_to"
                                    type="date"
                                    value={dateTo}
                                    onChange={(e) => setDateTo(e.target.value)}
                                />
                            </div>

                            <div className="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-6">
                                <Button type="submit" size="sm">
                                    <Search className="size-4" />
                                    Aplicar filtros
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
                                    <th className="px-4 py-3">Fecha y hora</th>
                                    <th className="px-4 py-3">Categoría</th>
                                    <th className="px-4 py-3">Evento</th>
                                    <th className="px-4 py-3">Descripción</th>
                                    <th className="px-4 py-3">Responsable</th>
                                    <th className="px-4 py-3">Sucursal</th>
                                    <th className="px-4 py-3 text-right">
                                        Detalle
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {logs.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            No hay eventos que coincidan con los
                                            filtros seleccionados.
                                        </td>
                                    </tr>
                                ) : (
                                    logs.data.map((entry) => (
                                        <tr key={entry.id}>
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap text-muted-foreground">
                                                {entry.created_at}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge variant="secondary">
                                                    {getAuditCategoryLabel(
                                                        entry.log_name,
                                                    )}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3 text-xs font-medium">
                                                {getAuditEventLabel(
                                                    entry.event,
                                                )}
                                            </td>
                                            <td className="max-w-sm px-4 py-3 text-xs">
                                                {entry.description}
                                            </td>
                                            <td className="px-4 py-3 text-xs">
                                                <p className="font-medium">
                                                    {entry.causer_name}
                                                </p>
                                                {entry.causer_email && (
                                                    <p className="text-muted-foreground">
                                                        {entry.causer_email}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {entry.branch_name ?? 'Global'}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setSelectedLog(entry)
                                                    }
                                                >
                                                    <Eye className="size-4" />
                                                    Ver
                                                </Button>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {logs.last_page > 1 && (
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                Mostrando {logs.from ?? 0}–{logs.to ?? 0} de{' '}
                                {logs.total} eventos
                            </span>
                            <div className="flex flex-wrap gap-1">
                                {logs.links.map((link, index) =>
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

            <Dialog
                open={selectedLog !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSelectedLog(null);
                    }
                }}
            >
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>
                            Detalle de evento #{selectedLog?.id}
                        </DialogTitle>
                        <DialogDescription>
                            {selectedLog?.created_at} ·{' '}
                            {selectedLog
                                ? getAuditCategoryLabel(selectedLog.log_name)
                                : ''}
                        </DialogDescription>
                    </DialogHeader>
                    {selectedLog && (
                        <div className="space-y-3 text-sm">
                            <p className="font-medium">
                                {selectedLog.description}
                            </p>
                            <div className="grid gap-2 text-xs sm:grid-cols-2">
                                <div>
                                    <span className="text-muted-foreground">
                                        Responsable:{' '}
                                    </span>
                                    <span className="font-medium">
                                        {selectedLog.causer_name}
                                    </span>
                                </div>
                                <div>
                                    <span className="text-muted-foreground">
                                        Entidad:{' '}
                                    </span>
                                    <span className="font-mono">
                                        {selectedLog.subject_type
                                            ? `${selectedLog.subject_type}#${selectedLog.subject_id ?? ''}`
                                            : '—'}
                                    </span>
                                </div>
                            </div>
                            <div className="space-y-1">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Propiedades registradas (sin secretos)
                                </p>
                                <pre className="max-h-72 overflow-auto rounded-lg border bg-muted/40 p-3 font-mono text-xs">
                                    {JSON.stringify(
                                        selectedLog.properties,
                                        null,
                                        2,
                                    )}
                                </pre>
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
