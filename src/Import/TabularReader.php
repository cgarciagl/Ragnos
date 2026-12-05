<?php

declare(strict_types=1);

namespace Ragnos\Import;

use RuntimeException;

/**
 * Lee un archivo CSV o XLSX como tabla: encabezados (primera fila) y filas.
 * Sin dependencias: el XLSX se descomprime con zlib (ver XlsxReader), igual
 * que el exportador de Ragnos lo arma sin ZipArchive.
 */
final class TabularReader
{
    /**
     * @param string $path         Archivo en disco (p. ej. el temporal de la subida).
     * @param string $originalName Nombre original, para saber el formato.
     * @param int    $maxRows      Máximo de filas de datos; más lanza una excepción.
     *
     * @return array{headers: list<string>, rows: list<list<string>>}
     */
    public static function read(string $path, string $originalName, int $maxRows = 5000): array
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        $table = match ($extension) {
            'csv', 'txt' => self::readCsv((string) file_get_contents($path)),
            'xlsx'       => (new XlsxReader($path))->firstSheet(),
            default      => throw new RuntimeException(lang('Ragnos.Ragnos_import_bad_format')),
        };

        // Fuera filas totalmente vacías (Excel suele dejar algunas al final).
        $table = array_values(array_filter($table, static fn (array $row) => implode('', array_map('trim', $row)) !== ''));
        if ($table === []) {
            throw new RuntimeException(lang('Ragnos.Ragnos_import_empty'));
        }

        $headers = array_map(static fn ($h) => trim((string) $h), array_shift($table));
        $width   = count($headers);
        $rows    = [];
        foreach ($table as $row) {
            $row    = array_map(static fn ($v) => trim((string) $v), $row);
            $rows[] = array_slice(array_pad($row, $width, ''), 0, $width);
        }

        if (count($rows) > $maxRows) {
            throw new RuntimeException(lang('Ragnos.Ragnos_import_too_many', [count($rows), $maxRows]));
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * CSV con delimitador detectado (coma, punto y coma o tabulador: Excel en
     * español guarda con punto y coma) y codificación UTF-8 o Windows-1252.
     *
     * @return list<list<string>>
     */
    public static function readCsv(string $content): array
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $delimiter = self::detectDelimiter($content);
        $stream    = fopen('php://temp', 'r+b');
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            if ($row === [null]) {
                continue; // línea vacía
            }
            $rows[] = array_map(static fn ($v) => (string) $v, $row);
        }
        fclose($stream);

        return $rows;
    }

    private static function detectDelimiter(string $content): string
    {
        $firstLine = strtok($content, "\r\n") ?: '';
        $best      = ',';
        $bestCount = 0;
        foreach ([',', ';', "\t", '|'] as $candidate) {
            $count = substr_count($firstLine, $candidate);
            if ($count > $bestCount) {
                $best      = $candidate;
                $bestCount = $count;
            }
        }

        return $best;
    }
}
