<?php

declare(strict_types=1);

namespace Ragnos\Import;

use RuntimeException;
use SimpleXMLElement;

/**
 * Lector mínimo de XLSX: primera hoja, valores de las celdas como texto.
 * Descomprime el ZIP con zlib (sin la extensión zip). Los números con formato
 * de fecha se entregan como fecha ISO (AAAA-MM-DD o AAAA-MM-DD HH:MM:SS).
 */
final class XlsxReader
{
    /** @var array<string, string> ruta dentro del ZIP => contenido */
    private array $entries;

    /** Máximo que puede ocupar el XLSX ya descomprimido (todas sus partes). */
    public const MAX_UNCOMPRESSED = 200 * 1024 * 1024;

    /** Formatos de número integrados de Excel que son fechas u horas. */
    private const BUILTIN_DATE_FORMATS = [14, 15, 16, 17, 18, 19, 20, 21, 22, 45, 46, 47];

    /** @param int $maxUncompressed bytes que puede ocupar descomprimido (pruebas) */
    public function __construct(string $path, int $maxUncompressed = self::MAX_UNCOMPRESSED)
    {
        $this->entries = self::unzip((string) file_get_contents($path), $maxUncompressed);
    }

    /** @return list<list<string>> */
    public function firstSheet(): array
    {
        $shared    = $this->sharedStrings();
        $dateStyle = $this->dateStyles();
        $sheet     = $this->xml($this->firstSheetPath());
        $rows      = [];

        foreach ($sheet->sheetData->row ?? [] as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $column         = self::columnIndex((string) $cell['r']);
                $cells[$column] = $this->cellValue($cell, $shared, $dateStyle);
            }
            if ($cells === []) {
                $rows[] = [];
                continue;
            }
            $line = array_fill(0, max(array_keys($cells)) + 1, '');
            foreach ($cells as $i => $value) {
                $line[$i] = $value;
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /** @param list<string> $shared @param array<int, bool> $dateStyle */
    private function cellValue(SimpleXMLElement $cell, array $shared, array $dateStyle): string
    {
        $type = (string) $cell['t'];

        return match ($type) {
            's'         => $shared[(int) $cell->v] ?? '',
            'inlineStr' => self::richText($cell->is),
            'b'         => (string) $cell->v === '1' ? '1' : '0',
            'str', 'e'  => (string) $cell->v,
            default     => $this->numberValue((string) $cell->v, isset($dateStyle[(int) $cell['s']])),
        };
    }

    private function numberValue(string $raw, bool $isDate): string
    {
        if ($raw === '' || ! is_numeric($raw)) {
            return $raw;
        }
        if ($isDate) {
            // Serie de Excel: días desde 1899-12-30 (con el error de 1900 incluido).
            $seconds = (int) round(((float) $raw - 25569) * 86400);
            $date    = gmdate('Y-m-d H:i:s', $seconds);

            return str_ends_with($date, ' 00:00:00') ? substr($date, 0, 10) : $date;
        }
        // 0.1 + 0.2 guardado como 0.30000000000000004: se redondea a 15 cifras.
        if (str_contains($raw, '.') || stripos($raw, 'e') !== false) {
            return (string) (0 + sprintf('%.15g', (float) $raw));
        }

        return $raw;
    }

    /** @return list<string> */
    private function sharedStrings(): array
    {
        if (! isset($this->entries['xl/sharedStrings.xml'])) {
            return [];
        }
        $strings = [];
        foreach ($this->xml('xl/sharedStrings.xml')->si as $si) {
            $strings[] = self::richText($si);
        }

        return $strings;
    }

    /** Índices de estilo (atributo s) cuyo formato de número es fecha. @return array<int, bool> */
    private function dateStyles(): array
    {
        if (! isset($this->entries['xl/styles.xml'])) {
            return [];
        }
        $styles  = $this->xml('xl/styles.xml');
        $custom  = [];
        foreach ($styles->numFmts->numFmt ?? [] as $fmt) {
            // Quita texto entre comillas y colores antes de buscar d/m/y/h.
            $code = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string) $fmt['formatCode']);
            if (preg_match('/[dmyh]/i', (string) $code)) {
                $custom[(int) $fmt['numFmtId']] = true;
            }
        }

        $result = [];
        $index  = 0;
        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            if (in_array($id, self::BUILTIN_DATE_FORMATS, true) || isset($custom[$id])) {
                $result[$index] = true;
            }
            $index++;
        }

        return $result;
    }

    private function firstSheetPath(): string
    {
        $workbook = $this->xml('xl/workbook.xml');
        $sheet    = $workbook->sheets->sheet[0] ?? null;
        if ($sheet === null) {
            throw new RuntimeException(lang('Ragnos.Ragnos_import_bad_format'));
        }
        $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

        if (isset($this->entries['xl/_rels/workbook.xml.rels'])) {
            foreach ($this->xml('xl/_rels/workbook.xml.rels')->Relationship as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = ltrim((string) $rel['Target'], '/');

                    return str_starts_with($target, 'xl/') ? $target : 'xl/' . $target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private function xml(string $entry): SimpleXMLElement
    {
        if (! isset($this->entries[$entry])) {
            throw new RuntimeException(lang('Ragnos.Ragnos_import_bad_format'));
        }
        $xml = simplexml_load_string($this->entries[$entry], SimpleXMLElement::class, LIBXML_NONET);
        if ($xml === false) {
            throw new RuntimeException(lang('Ragnos.Ragnos_import_bad_format'));
        }

        return $xml;
    }

    private static function richText(?SimpleXMLElement $node): string
    {
        if ($node === null) {
            return '';
        }
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $text = '';
        foreach ($node->r ?? [] as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /** "C7" → 2 (base 0). */
    private static function columnIndex(string $reference): int
    {
        preg_match('/^[A-Z]+/i', $reference, $m);
        $index = 0;
        foreach (str_split(strtoupper($m[0] ?? 'A')) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }

        return $index - 1;
    }

    /**
     * Lee las entradas de un ZIP desde el directorio central (stored y deflate).
     *
     * @return array<string, string>
     */
    private static function unzip(string $data, int $maxUncompressed): array
    {
        $eocd = strrpos($data, "PK\x05\x06");
        if ($eocd === false) {
            throw new RuntimeException(lang('Ragnos.Ragnos_import_bad_format'));
        }
        $info    = unpack('vdisk/vcdDisk/ventriesDisk/ventries/Vsize/Voffset', substr($data, $eocd + 4, 16));
        $pointer = $info['offset'];
        $entries  = [];
        $total    = 0;
        $inflated = 0;

        for ($i = 0; $i < $info['entries']; $i++) {
            if (substr($data, $pointer, 4) !== "PK\x01\x02") {
                break;
            }
            $h       = unpack('vmadeBy/vversion/vflags/vmethod/vtime/vdate/Vcrc/Vcompressed/Vsize/vnameLen/vextraLen/vcommentLen/vdisk/vinternal/Vexternal/Vlocal', substr($data, $pointer + 4, 42));
            $name    = substr($data, $pointer + 46, $h['nameLen']);
            $pointer += 46 + $h['nameLen'] + $h['extraLen'] + $h['commentLen'];

            // Un XLSX de 10 MB no se infla a cientos de MB (archivo malicioso).
            $total += $h['size'];
            if ($total > $maxUncompressed) {
                throw new RuntimeException(lang('Ragnos.Ragnos_import_bad_format'));
            }

            $local  = unpack('vnameLen/vextraLen', substr($data, $h['local'] + 26, 4));
            $start  = $h['local'] + 30 + $local['nameLen'] + $local['extraLen'];
            $packed = substr($data, $start, $h['compressed']);

            // El tamaño que declara el directorio central lo escribe quien arma
            // el archivo: un ZIP puede decir 1 KB y descomprimirse a gigas. Se
            // limita lo que se infla de verdad a lo que queda del presupuesto.
            $budget  = $maxUncompressed - $inflated;
            $content = match ($h['method']) {
                0       => $packed,
                8       => $budget > 0 ? @gzinflate($packed, $budget) : false,
                default => false,
            };
            if ($content === false || strlen($content) > $budget) {
                throw new RuntimeException(lang('Ragnos.Ragnos_import_bad_format'));
            }
            $inflated      += strlen($content);
            $entries[$name] = $content;
        }

        return $entries;
    }
}
