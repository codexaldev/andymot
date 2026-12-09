import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, UserCircle2 } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';
import { ACCOUNT_MODULES, getAuthorizedBlocks } from '@/config/navigation';
import { AppLayout } from '@/layouts/app-layout';
import type { SharedPageProps } from '@/types';

export default function BlocksIndex() {
    const { auth } = usePage<SharedPageProps>().props;
    const authorizedBlocks = getAuthorizedBlocks(auth.can);

    return (
        <AppLayout
            title="Bloques del sistema"
            subtitle="Selecciona un área de trabajo para acceder a sus módulos autorizados"
        >
            <section
                aria-label="Bloques operativos y administrativos"
                className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                {authorizedBlocks.map((block) => {
                    const Icon = block.icon;
                    const singleModule =
                        block.modules.length === 1 ? block.modules[0] : null;
                    const targetHref =
                        singleModule !== null
                            ? singleModule.href
                            : `/blocks/${block.slug}`;

                    return (
                        <Link
                            key={block.slug}
                            href={targetHref}
                            aria-label={`Abrir bloque ${block.title}`}
                            className="group block min-h-[44px] rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <Card className="flex h-full flex-col justify-between border transition-colors group-hover:border-primary/60 group-hover:bg-accent/30">
                                <CardHeader className="space-y-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                            <Icon
                                                className="size-5"
                                                aria-hidden="true"
                                            />
                                        </div>
                                        <Badge
                                            variant="secondary"
                                            className="text-[11px]"
                                        >
                                            {block.modules.length}{' '}
                                            {block.modules.length === 1
                                                ? 'módulo'
                                                : 'módulos'}
                                        </Badge>
                                    </div>
                                    <div className="space-y-1">
                                        <CardTitle className="text-base leading-snug">
                                            {block.title}
                                        </CardTitle>
                                        <CardDescription className="text-xs leading-relaxed">
                                            {block.description}
                                        </CardDescription>
                                    </div>
                                </CardHeader>
                                <CardContent className="pt-0">
                                    <span className="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium text-primary">
                                        {singleModule !== null
                                            ? `Ir a ${singleModule.title}`
                                            : 'Ver módulos'}
                                        <ArrowRight
                                            className="size-3.5"
                                            aria-hidden="true"
                                        />
                                    </span>
                                </CardContent>
                            </Card>
                        </Link>
                    );
                })}
            </section>

            <Separator className="my-2" />

            {/* Secondary "Mi cuenta" section accessible to every authenticated user */}
            <section aria-label="Mi cuenta" className="space-y-3">
                <div className="flex items-center gap-2">
                    <UserCircle2
                        className="size-4 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <h2 className="text-sm font-semibold text-foreground">
                        Mi cuenta
                    </h2>
                    <span className="text-xs text-muted-foreground">
                        Seguridad personal y sesiones de tu usuario
                    </span>
                </div>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {ACCOUNT_MODULES.map((mod) => {
                        const Icon = mod.icon;

                        return (
                            <Link
                                key={mod.id}
                                href={mod.href}
                                aria-label={mod.title}
                                className="flex min-h-[44px] items-center gap-3 rounded-lg border bg-card px-4 py-3 text-left transition-colors hover:border-primary/50 hover:bg-accent/30 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <Icon
                                    className="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium text-foreground">
                                        {mod.title}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {mod.description}
                                    </p>
                                </div>
                            </Link>
                        );
                    })}
                </div>
            </section>
        </AppLayout>
    );
}
