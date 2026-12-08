export type CompressedPhotoResult = {
    file: File;
    previewUrl: string;
    originalBytes: number;
    compressedBytes: number;
    width: number;
    height: number;
};

const ALLOWED_INPUT_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp']);

function canvasToJpegBlob(
    canvas: HTMLCanvasElement,
    quality: number,
): Promise<Blob> {
    return new Promise((resolve, reject) => {
        canvas.toBlob(
            (blob) => {
                if (blob) {
                    resolve(blob);
                } else {
                    reject(
                        new Error(
                            'No se pudo generar la imagen JPEG comprimida.',
                        ),
                    );
                }
            },
            'image/jpeg',
            quality,
        );
    });
}

function loadHtmlImage(file: File): Promise<{
    source: CanvasImageSource;
    width: number;
    height: number;
    cleanup: () => void;
}> {
    return new Promise((resolve, reject) => {
        const objectUrl = URL.createObjectURL(file);
        const img = new Image();

        img.onload = () => {
            resolve({
                source: img,
                width: img.naturalWidth,
                height: img.naturalHeight,
                cleanup: () => URL.revokeObjectURL(objectUrl),
            });
        };

        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(
                new Error(
                    'El archivo seleccionado no es una imagen válida o está dañado.',
                ),
            );
        };

        img.src = objectUrl;
    });
}

/**
 * Compresses an inspection photo in the browser using Canvas so every upload stays strictly under 300 KB (R-TECH-02).
 */
export async function compressInspectionPhoto(
    file: File,
    maxKb = 300,
    maxDimension = 1280,
): Promise<CompressedPhotoResult> {
    if (file.type !== '' && !ALLOWED_INPUT_TYPES.has(file.type)) {
        throw new Error(
            'Formato no permitido. Usa fotografías JPEG, PNG o WebP.',
        );
    }

    const maxBytes = maxKb * 1024 - 2048; // Keep safe headroom below server 300 KB cap.
    const loaded = await loadHtmlImage(file);

    try {
        const dimensionSteps = [maxDimension, 1024, 800, 640];
        const qualitySteps = [0.82, 0.72, 0.62, 0.5, 0.4];

        let finalBlob: Blob | null = null;
        let finalWidth = loaded.width;
        let finalHeight = loaded.height;

        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');

        if (!ctx) {
            throw new Error(
                'El navegador no soporta procesamiento gráfico Canvas.',
            );
        }

        for (const dimCap of dimensionSteps) {
            let targetWidth = loaded.width;
            let targetHeight = loaded.height;

            if (targetWidth > dimCap || targetHeight > dimCap) {
                if (targetWidth >= targetHeight) {
                    targetWidth = dimCap;
                    targetHeight = Math.max(
                        1,
                        Math.round((loaded.height * dimCap) / loaded.width),
                    );
                } else {
                    targetHeight = dimCap;
                    targetWidth = Math.max(
                        1,
                        Math.round((loaded.width * dimCap) / loaded.height),
                    );
                }
            }

            canvas.width = targetWidth;
            canvas.height = targetHeight;
            ctx.fillStyle = '#FFFFFF';
            ctx.fillRect(0, 0, targetWidth, targetHeight);
            ctx.drawImage(loaded.source, 0, 0, targetWidth, targetHeight);

            for (const quality of qualitySteps) {
                const candidate = await canvasToJpegBlob(canvas, quality);
                finalBlob = candidate;
                finalWidth = targetWidth;
                finalHeight = targetHeight;

                if (candidate.size <= maxBytes) {
                    break;
                }
            }

            if (finalBlob && finalBlob.size <= maxBytes) {
                break;
            }
        }

        if (!finalBlob || finalBlob.size > maxKb * 1024) {
            throw new Error(
                `No se pudo comprimir la fotografía por debajo de ${maxKb} KB. Intenta tomar una foto más ligera.`,
            );
        }

        const safeBaseName = file.name
            .replace(/\.[^/.]+$/, '')
            .replace(/[^a-zA-Z0-9-_]/g, '-')
            .slice(0, 40);

        const compressedFile = new File(
            [finalBlob],
            `${safeBaseName || 'inspeccion'}.jpg`,
            {
                type: 'image/jpeg',
                lastModified: Date.now(),
            },
        );

        return {
            file: compressedFile,
            previewUrl: URL.createObjectURL(compressedFile),
            originalBytes: file.size,
            compressedBytes: compressedFile.size,
            width: finalWidth,
            height: finalHeight,
        };
    } finally {
        loaded.cleanup();
    }
}

export function formatKilobytes(bytes: number): string {
    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
