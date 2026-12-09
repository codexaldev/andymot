import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { getAuthorizedBlocks } from '@/config/navigation';
import { AppLayout } from '@/layouts/app-layout';
import type { SharedPageProps } from '@/types';

type BlockShowProps = {
    slug: string;
};

export default function BlockShow({ slug }: BlockShowProps) {
    const { auth } = usePage<SharedPageProps>().props;
    const authorizedBlocks = getAuthorizedBlocks(auth.can);
    const block = authorizedBlocks.find((item) => item.slug === slug);

    if (!block) {
        return (
            <AppLayout
                title="Bloque no disponible"
                subtitle="El bloque solicitado no está disponible para tu usuario"
            >
                <div className="rounded-lg border bg-card p-6 text-center">
                    <p className="text-sm text-muted-foreground">
                        No tienes módulos disponibles en este bloque.
                    </p>
                    <Button asChild className="mt-4 min-h-[44px]">
                        <Link href="/blocks">
                            <ArrowLeft className="size-4" />
                            Volver a bloques
                        </Link>
                    </Button>
                </div>
            </AppLayout>
        );
    }

    const BlockIcon = block.icon;

    return (
        <AppLayout title={block.title} subtitle={block.description}>
            {/* Breadcrumbs + Back to blocks */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <nav
                    aria-label="Ruta de navegación"
                    className="flex items-center gap-1.5 text-sm text-muted-foreground"
                >
                    <Link
                        href="/blocks"
                        className="inline-flex min-h-[44px] items-center hover:text-foreground hover:underline"
                    >
                        Bloques
                    </Link>
                    <ChevronRight className="size-4" aria-hidden="true" />
                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                        <BlockIcon className="size-4 text-primary" />
                        {block.title}
                    </span>
                </nav>

                <Button variant="outline" asChild className="min-h-[44px]">
                    <Link href="/blocks">
                        <ArrowLeft className="size-4" />
                        Volver a bloques
                    </Link>
                </Button>
            </div>

            {/* Authorized modules inside this block */}
            <section
                aria-label={`Módulos de ${block.title}`}
                className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                {block.modules.map((mod) => {
                    const ModIcon = mod.icon;

                    return (
                        <Link
                            key={mod.id}
                            href={mod.href}
                            aria-label={`Abrir módulo ${mod.title}`}
                            className="group block min-h-[44px] rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <Card className="flex h-full flex-col justify-between border transition-colors group-hover:border-primary/60 group-hover:bg-accent/30">
                                <CardHeader className="space-y-3">
                                    <div className="flex size-11 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <ModIcon
                                            className="size-5"
                                            aria-hidden="true"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <CardTitle className="text-base leading-snug">
                                            {mod.title}
                                        </CardTitle>
                                        <CardDescription className="text-xs leading-relaxed">
                                            {mod.description}
                                        </CardDescription>
                                    </div>
                                </CardHeader>
                                <CardContent className="pt-0">
                                    <span className="inline-flex min-h-[44px] items-center gap-1.5 text-xs font-medium text-primary">
                                        Abrir módulo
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
        </AppLayout>
    );
}
