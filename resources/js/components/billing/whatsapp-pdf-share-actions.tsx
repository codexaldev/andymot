import { router } from '@inertiajs/react';
import {
    Ban,
    Check,
    Copy,
    ExternalLink,
    Link2,
    MessageCircle,
} from 'lucide-react';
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
    revoke as pdfLinksRevoke,
    store as pdfLinksStore,
} from '@/routes/pdf-links';
import type { PdfShareLinkItem, WhatsappLinkData } from '@/types';

type WhatsappPdfShareActionsProps = {
    targetType: 'invoice' | 'service_order';
    targetId: number;
    defaultFormat?: 'a4' | '80mm';
    whatsappLink: WhatsappLinkData;
    pdfShareLinks: PdfShareLinkItem[];
    canManagePdfLinks: boolean;
};

export function WhatsappPdfShareActions({
    targetType,
    targetId,
    defaultFormat = 'a4',
    whatsappLink,
    pdfShareLinks,
    canManagePdfLinks,
}: WhatsappPdfShareActionsProps) {
    const [copiedId, setCopiedId] = useState<number | null>(null);
    const [creating, setCreating] = useState(false);

    function handleCreateLink(format: 'a4' | '80mm'): void {
        setCreating(true);
        router.post(
            pdfLinksStore.url(),
            {
                target_type: targetType,
                target_id: targetId,
                format,
            },
            {
                preserveScroll: true,
                onFinish: () => setCreating(false),
            },
        );
    }

    function handleRevoke(linkId: number): void {
        router.post(
            pdfLinksRevoke.url({ pdfShareLink: linkId }),
            {},
            { preserveScroll: true },
        );
    }

    async function handleCopy(link: PdfShareLinkItem): Promise<void> {
        try {
            await navigator.clipboard.writeText(link.signed_url);
            setCopiedId(link.id);
            window.setTimeout(() => setCopiedId(null), 2000);
        } catch {
            // Clipboard API may be unavailable in insecure contexts
        }
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <MessageCircle className="size-4 text-emerald-600" />
                    WhatsApp seguro y enlaces temporales PDF
                </CardTitle>
                <CardDescription>
                    Envío en 1 clic respetando consentimiento del cliente y
                    descarga auditada mediante enlace firmado temporal (UUID).
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                <div className="flex flex-wrap items-center gap-2">
                    {whatsappLink.allowed && whatsappLink.url ? (
                        <Button
                            asChild
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                        >
                            <a
                                href={whatsappLink.url}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <MessageCircle className="size-4" />
                                Enviar por WhatsApp (+{whatsappLink.phone})
                                <ExternalLink className="size-3.5" />
                            </a>
                        </Button>
                    ) : (
                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="button" variant="outline" disabled>
                                <MessageCircle className="size-4" />
                                WhatsApp no disponible
                            </Button>
                            {whatsappLink.reason && (
                                <span className="text-xs text-muted-foreground">
                                    {whatsappLink.reason}
                                </span>
                            )}
                        </div>
                    )}

                    {canManagePdfLinks && (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={creating}
                                onClick={() => handleCreateLink(defaultFormat)}
                            >
                                <Link2 className="size-4" />
                                Generar enlace PDF (
                                {defaultFormat.toUpperCase()})
                            </Button>
                            {targetType === 'invoice' && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={creating}
                                    onClick={() =>
                                        handleCreateLink(
                                            defaultFormat === 'a4'
                                                ? '80mm'
                                                : 'a4',
                                        )
                                    }
                                >
                                    <Link2 className="size-4" />
                                    Enlace PDF (
                                    {defaultFormat === 'a4' ? '80MM' : 'A4'})
                                </Button>
                            )}
                        </>
                    )}
                </div>

                {pdfShareLinks.length > 0 && (
                    <div className="space-y-2">
                        <p className="text-xs font-medium text-muted-foreground">
                            Enlaces temporales emitidos
                        </p>
                        <div className="space-y-2">
                            {pdfShareLinks.map((link) => (
                                <div
                                    key={link.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-md border p-2.5 text-xs"
                                >
                                    <div className="space-y-0.5">
                                        <div className="flex items-center gap-2">
                                            <Badge variant="outline">
                                                {link.format.toUpperCase()}
                                            </Badge>
                                            <Badge
                                                variant={
                                                    link.is_accessible
                                                        ? 'success'
                                                        : 'secondary'
                                                }
                                            >
                                                {link.is_revoked
                                                    ? 'Revocado'
                                                    : link.is_accessible
                                                      ? 'Activo'
                                                      : 'Expirado'}
                                            </Badge>
                                            <span className="text-muted-foreground">
                                                Vence: {link.expires_at}
                                            </span>
                                            <span className="text-muted-foreground">
                                                Descargas: {link.download_count}
                                            </span>
                                        </div>
                                        <p className="font-mono text-[11px] text-muted-foreground">
                                            UUID: {link.uuid}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        {link.is_accessible && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    void handleCopy(link)
                                                }
                                            >
                                                {copiedId === link.id ? (
                                                    <Check className="size-3.5 text-emerald-600" />
                                                ) : (
                                                    <Copy className="size-3.5" />
                                                )}
                                                {copiedId === link.id
                                                    ? 'Copiado'
                                                    : 'Copiar enlace'}
                                            </Button>
                                        )}
                                        {canManagePdfLinks &&
                                            link.is_accessible && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-destructive hover:text-destructive"
                                                    onClick={() =>
                                                        handleRevoke(link.id)
                                                    }
                                                >
                                                    <Ban className="size-3.5" />
                                                    Revocar
                                                </Button>
                                            )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
