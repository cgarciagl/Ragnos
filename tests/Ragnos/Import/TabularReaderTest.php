<?php

namespace Tests\Ragnos\Import;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Import\TabularReader;

/**
 * Lectura de CSV y XLSX para la importación.
 */
final class TabularReaderTest extends CIUnitTestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function file(string $content, string $ext): string
    {
        $path          = tempnam(sys_get_temp_dir(), 'imp') . '.' . $ext;
        $this->files[] = $path;
        file_put_contents($path, $content);

        return $path;
    }

    public function testCsvWithSemicolonBomAndWindows1252(): void
    {
        // Excel en español: punto y coma y Windows-1252
        $csv   = mb_convert_encoding("Nombre;Ciudad\r\nJosé;\"Mérida; Yuc.\"\r\n\r\nAna;Xalapa\r\n;\r\n", 'Windows-1252', 'UTF-8');
        $table = TabularReader::read($this->file($csv, 'csv'), 'datos.csv');

        $this->assertSame(['Nombre', 'Ciudad'], $table['headers']);
        $this->assertSame([['José', 'Mérida; Yuc.'], ['Ana', 'Xalapa']], $table['rows']);
    }

    public function testCsvUtf8BomCommaAndShortRows(): void
    {
        $table = TabularReader::read($this->file("\xEF\xBB\xBFa,b,c\n1,2\n4,5,6,7\n", 'csv'), 'x.CSV');

        $this->assertSame(['a', 'b', 'c'], $table['headers']);
        $this->assertSame([['1', '2', ''], ['4', '5', '6']], $table['rows']);
    }

    public function testRowLimitAndBadFormat(): void
    {
        $this->expectException(\RuntimeException::class);
        TabularReader::read($this->file("a\n1\n2\n3\n", 'csv'), 'x.csv', 2);
    }

    public function testUnsupportedExtension(): void
    {
        $this->expectException(\RuntimeException::class);
        TabularReader::read($this->file('x', 'xls'), 'viejo.xls');
    }

    public function testXlsxRoundTripWithRagnosExporter(): void
    {
        helper('xlsxfiles');
        $path          = tempnam(sys_get_temp_dir(), 'imp') . '.xlsx';
        $this->files[] = $path;
        arrayToXLSXFile([
            ['Producto' => 'Café de Coatepec', 'Precio' => 125.5, 'Existencia' => 30],
            ['Producto' => 'Vainilla <Papantla> & más', 'Precio' => 0.1 + 0.2, 'Existencia' => 0],
        ], $path, false);

        $table = TabularReader::read($path, 'productos.xlsx');

        $this->assertSame(['Producto', 'Precio', 'Existencia'], $table['headers']);
        $this->assertSame('Café de Coatepec', $table['rows'][0][0]);
        $this->assertSame('125.5', $table['rows'][0][1]);
        $this->assertSame('Vainilla <Papantla> & más', $table['rows'][1][0]);
        $this->assertSame('0.3', $table['rows'][1][1]);
        $this->assertSame('0', $table['rows'][1][2]);
    }

    public function testXlsxWrittenByExcelWithSharedStringsDatesAndGaps(): void
    {
        $path          = $this->file(self::excelLikeXlsx(), 'xlsx');
        $table         = TabularReader::read($path, 'excel.xlsx');

        $this->assertSame(['Nombre', 'Alta', 'Activo'], $table['headers']);
        // B2 es la serie 45306 con formato de fecha (2024-01-15); C2 vacía; A3 sin B3
        $this->assertSame([['Lucía', '2024-01-15', ''], ['Pedro', '', '1']], $table['rows']);
    }

    /** XLSX mínimo como lo guarda Excel: deflate, sharedStrings, estilos con fecha y celdas salteadas. */
    private static function excelLikeXlsx(): string
    {
        $files = [
            '[Content_Types].xml'        => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            'xl/workbook.xml'            => '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Hoja1" sheetId="1" r:id="rId3"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId3" Type="worksheet" Target="worksheets/hoja.xml"/></Relationships>',
            'xl/sharedStrings.xml'       => '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Nombre</t></si><si><t>Alta</t></si><si><r><t>Act</t></r><r><t>ivo</t></r></si><si><t>Lucía</t></si><si><t>Pedro</t></si></sst>',
            'xl/styles.xml'              => '<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy;@"/></numFmts><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="164"/></cellXfs></styleSheet>',
            'xl/worksheets/hoja.xml'     => '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
                . '<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
                . '<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" s="1"><v>45306</v></c></row>'
                . '<row r="3"><c r="A3" t="s"><v>4</v></c><c r="C3" t="b"><v>1</v></c></row>'
                . '</sheetData></worksheet>',
        ];

        $zip = $central = '';
        foreach ($files as $name => $content) {
            $deflated = gzdeflate($content);
            $offset   = strlen($zip);
            $header   = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, 0, crc32($content), strlen($deflated), strlen($content), strlen($name), 0);
            $zip     .= $header . $name . $deflated;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, 0, 0, crc32($content), strlen($deflated), strlen($content), strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        }

        return $zip . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), strlen($zip), 0);
    }
}
