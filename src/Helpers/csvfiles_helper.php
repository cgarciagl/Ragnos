<?php

if (!function_exists('csvSafeCell')) {
    /**
     * Neutraliza un texto que Excel o LibreOffice leerían como fórmula al abrir
     * el CSV. Un CSV no distingue texto de fórmula: "=HYPERLINK(...)" guardado
     * por un usuario en un campo de texto se ejecutaría en la computadora de
     * quien abre la exportación. Se antepone un apóstrofo a lo que empieza con
     * = + - @ (también en su forma de ancho completo), al inicio de la celda o
     * después de un separador que Excel podría usar según su configuración
     * regional. Los números, importes y teléfonos con signo no cambian.
     *
     * @param mixed  $value     Valor de la celda (solo cambian los textos)
     * @param string $delimiter Separador del archivo
     */
    function csvSafeCell(mixed $value, string $delimiter = ','): mixed
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }

        // El separador del propio archivo no preocupa: fputcsv entrecomilla la celda.
        $separators = $delimiter === ',' ? ';\t\r\n' : ',;\t\r\n';

        // Sin el modificador u, para que un texto con UTF-8 inválido no se escape de la revisión.
        return preg_replace_callback(
            '/(^\s*|[' . $separators . '])((?:[=+\-@]|\xEF\xBC[\x8B\x8D\x9D\xA0])[^' . $separators . ']*)/',
            static fn (array $m): string => preg_match('/^[+\-](?:[\d\s.,()\/%$]|€)*$/', $m[2])
                ? $m[0]
                : $m[1] . "'" . $m[2],
            $value
        ) ?? "'" . $value;
    }
}

if (!function_exists('arrayToCSVFile')) {
    /**
     * Converts an array to a CSV file and optionally downloads it
     * 
     * @param array  $results  Array of data to convert to CSV
     * @param string $fileName Name of the output file
     * @param bool   $download Whether to download the file (true) or save locally (false)
     * @param string $delimiter CSV delimiter character (default: comma)
     * @param string $enclosure CSV enclosure character (default: double quote)
     * @param string $escape    CSV escape character (default: none, as in RFC 4180; with a backslash,
     *                          a value containing \" could close its cell and inject others)
     * @param bool   $escapeFormulas Prefix an apostrophe to texts a spreadsheet would run as a
     *                          formula (see csvSafeCell()). Use false only for files read by a program.
     * @return bool True on success, false on failure
     */
    function arrayToCSVFile(array $results, $fileName = 'temp.csv', $download = true, $delimiter = ',', $enclosure = '"', $escape = '', bool $escapeFormulas = true)
    {
        if (empty($results)) {
            return false;
        }

        try {
            if ($download) {
                header("Cache-Control: must-revalidate, post-check=0, pre-check=0");
                header('Content-Description: File Transfer');
                header("Content-Type: text/csv; charset=utf-8");
                header("Content-Disposition: attachment; filename=\"{$fileName}\"");
                header("Expires: 0");
                header("Pragma: public");

                $fh = fopen('php://output', 'w');
            } else {
                $directory = dirname($fileName);
                if (!empty($directory) && $directory != '.' && !is_dir($directory)) {
                    mkdir($directory, 0755, true);
                }
                $fh = fopen($fileName, 'w');
            }

            if ($fh === false) {
                return false;
            }

            // Add BOM for UTF-8 Excel compatibility
            fwrite($fh, "\xEF\xBB\xBF");

            $safe = static fn (array $row): array => $escapeFormulas
                ? array_map(static fn ($cell) => csvSafeCell($cell, $delimiter), $row)
                : $row;

            $headerDisplayed = false;
            foreach ($results as $data) {
                if (!$headerDisplayed) {
                    fputcsv($fh, $safe(array_keys($data)), $delimiter, $enclosure, $escape);
                    $headerDisplayed = true;
                }
                fputcsv($fh, $safe($data), $delimiter, $enclosure, $escape);
            }
            fclose($fh);

            return true;
        } catch (Exception $e) {
            if (isset($fh) && is_resource($fh)) {
                fclose($fh);
            }
            return false;
        }
    }
}
