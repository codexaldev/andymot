<?php

declare(strict_types=1);

namespace App\Services\Imports;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Strict UTF-8 CSV parser with BOM stripping, comma/semicolon auto-detection, and row limits.
 */
final readonly class CsvParser
{
    private const int MAX_ROWS = 2000;

    /**
     * @return array{
     *     headers: list<string>,
     *     rows: list<array{row_number: int, data: array<string, string>}>
     * }
     */
    public function parse(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                'file' => 'No se pudo leer el archivo CSV cargado.',
            ]);
        }

        $rawContent = file_get_contents($realPath);
        if ($rawContent === false || trim($rawContent) === '') {
            throw ValidationException::withMessages([
                'file' => 'El archivo CSV está vacío.',
            ]);
        }

        // Strip UTF-8 BOM if present (common in Excel CSV exports).
        if (str_starts_with($rawContent, "\xEF\xBB\xBF")) {
            $rawContent = substr($rawContent, 3);
        }

        if (! mb_check_encoding($rawContent, 'UTF-8')) {
            $converted = @mb_convert_encoding($rawContent, 'UTF-8', 'Windows-1252,ISO-8859-1');
            if (is_string($converted) && $converted !== '') {
                $rawContent = $converted;
            }
        }

        $firstNewlinePos = strpos($rawContent, "\n");
        $firstLine = $firstNewlinePos === false ? $rawContent : substr($rawContent, 0, $firstNewlinePos);
        $delimiter = $this->detectDelimiter($firstLine);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw ValidationException::withMessages([
                'file' => 'No se pudo inicializar el lector temporal de CSV.',
            ]);
        }

        try {
            fwrite($stream, $rawContent);
            rewind($stream);

            $rawHeaders = fgetcsv($stream, 0, $delimiter, '"', '\\');
            if (! is_array($rawHeaders)) {
                throw ValidationException::withMessages([
                    'file' => 'El archivo CSV no contiene una fila de encabezados válida.',
                ]);
            }

            $headers = [];
            foreach ($rawHeaders as $header) {
                $normalized = strtolower(trim((string) $header));
                $normalized = preg_replace('/[\s\-]+/', '_', $normalized) ?? $normalized;
                $headers[] = $normalized;
            }

            $nonEmptyHeaders = array_values(array_filter($headers, static fn (string $h): bool => $h !== ''));
            if ($nonEmptyHeaders === []) {
                throw ValidationException::withMessages([
                    'file' => 'Los encabezados del archivo CSV están vacíos.',
                ]);
            }

            if (count(array_unique($nonEmptyHeaders)) !== count($nonEmptyHeaders)) {
                throw ValidationException::withMessages([
                    'file' => 'El archivo CSV contiene columnas de encabezado duplicadas.',
                ]);
            }

            $rows = [];
            $lineNumber = 1;

            while (($values = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
                $lineNumber++;

                $allEmpty = true;
                foreach ($values as $value) {
                    if (trim((string) $value) !== '') {
                        $allEmpty = false;
                        break;
                    }
                }

                if ($allEmpty) {
                    continue;
                }

                if (count($rows) >= self::MAX_ROWS) {
                    throw ValidationException::withMessages([
                        'file' => 'El archivo supera el límite máximo de '.self::MAX_ROWS.' filas por lote.',
                    ]);
                }

                $assoc = [];
                foreach ($headers as $index => $columnName) {
                    if ($columnName === '') {
                        continue;
                    }

                    $assoc[$columnName] = isset($values[$index]) ? trim((string) $values[$index]) : '';
                }

                $rows[] = [
                    'row_number' => $lineNumber,
                    'data' => $assoc,
                ];
            }

            if ($rows === []) {
                throw ValidationException::withMessages([
                    'file' => 'El archivo CSV solo contiene encabezados y no tiene filas de datos para importar.',
                ]);
            }

            return [
                'headers' => $nonEmptyHeaders,
                'rows' => $rows,
            ];
        } finally {
            fclose($stream);
        }
    }

    private function detectDelimiter(string $headerLine): string
    {
        $commaCount = substr_count($headerLine, ',');
        $semicolonCount = substr_count($headerLine, ';');

        return $semicolonCount > $commaCount ? ';' : ',';
    }
}
