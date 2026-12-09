import { Link, router } from '@inertiajs/react';
import { ScrollText, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { AppLayout } from '@/layouts/app-layout';
import { index as auditLogIndex } from '@/routes/settings/audit-log';

type OperationalAuditRow = {
    id: number;
    user_name: string;
    user_email: string;
    action: string;
    document_number: string;
    description: string;
    occurred_at: string;
};

type OperationalAuditPageProps = {
    operationalLogs: {
        data: OperationalAuditRow[];
        current_page: number;
        last_page: number;
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: {
        search: string;
    };
};

export default function AuditLogSettings({
    operationalLogs,
    filters,
}: OperationalAuditPageProps) {
    const [searchText, setSearchText] = useState(filters.search ?? '');

    function handleSearch(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        router.get(
            auditLogIndex.url(),
            searchText.trim() !== '' ? { search: searchText.trim() } : {},
            { preserveState: true, replace: true },
        );
    }

    return (
        <AppLayout
            title="Auditoría operativa"
            subtitle="Registro directo de movimientos y boletas emitidas por usuario responsable"
        >
            <Card>
                <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <ScrollText className="size-5 text-primary" />
                            Movimientos registrados ({operationalLogs.total})
                        </CardTitle>
                        <CardDescription>
                            Usuario responsable, acción con número de boleta y
                            fecha/hora exacta.
                        </CardDescription>
                    </div>
                    <form
                        onSubmit={handleSearch}
                        className="flex w-full gap-2 sm:w-80"
                    >
                        <Input
                            type="search"
                            placeholder="Buscar usuario o N° boleta..."
                            value={searchText}
                            onChange={(e) => setSearchText(e.target.value)}
                        />
                        <Button type="submit" variant="secondary" size="sm">
                            <Search className="size-4" />
                        </Button>
                    </form>
                </CardHeader>

                <CardContent className="space-y-4">
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b bg-muted/50 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3">
                                        Usuario responsable
                                    </th>
                                    <th className="px-4 py-3">
                                        Acción y N° de boleta
                                    </th>
                                    <th className="px-4 py-3">
                                        Fecha y hora exacta
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {operationalLogs.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={3}
                                            className="px-4 py-8 text-center text-muted-foreground"
                                        >
                                            Aún no se registran movimientos en
                                            la auditoría operativa.
                                        </td>
                                    </tr>
                                ) : (
                                    operationalLogs.data.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="hover:bg-muted/20"
                                        >
                                            <td className="px-4 py-3">
                                                <p className="font-medium text-foreground">
                                                    {row.user_name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {row.user_email}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 font-medium text-foreground">
                                                {row.description}
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                                {row.occurred_at}
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>

                    {operationalLogs.last_page > 1 && (
                        <div className="flex items-center justify-between pt-2">
                            <p className="text-xs text-muted-foreground">
                                Página {operationalLogs.current_page} de{' '}
                                {operationalLogs.last_page}
                            </p>
                            <div className="flex gap-2">
                                {operationalLogs.prev_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={operationalLogs.prev_page_url}
                                        >
                                            Anterior
                                        </Link>
                                    </Button>
                                )}
                                {operationalLogs.next_page_url && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link
                                            href={operationalLogs.next_page_url}
                                        >
                                            Siguiente
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    )}
                </CardContent>
            </Card>
        </AppLayout>
    );
}
