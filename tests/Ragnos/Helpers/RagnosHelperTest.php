<?php

namespace Tests\Ragnos\Helpers;

use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\RequestSimulator;

/**
 * Pruebas funcionales para src/Helpers/ragnos_helper.php
 * y src/Helpers/utiles_helper.php (startsWith/endsWith viven ahí).
 *
 * Las funciones son globales (sin namespace), por eso se invocan con prefijo `\`
 * para no resolverse en el namespace del test cuando se ejecuta en aislamiento.
 */
class RagnosHelperTest extends CIUnitTestCase
{
    use RequestSimulator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadRagnosHelpers();
        $this->resetRequest();
    }

    protected function tearDown(): void
    {
        $this->resetRequest();
        parent::tearDown();
    }

    public function testStartsWithDetectsPrefix(): void
    {
        $this->assertTrue(\startsWith('Hello World', 'Hello'));
        $this->assertTrue(\startsWith('Hello', 'H'));
    }

    public function testStartsWithReturnsFalseForNonPrefix(): void
    {
        $this->assertFalse(\startsWith('Hello World', 'World'));
        $this->assertFalse(\startsWith('Hello', 'X'));
    }

    public function testStartsWithEmptyNeedleAlwaysTrue(): void
    {
        $this->assertTrue(\startsWith('cualquier cosa', ''));
    }

    public function testEndsWithDetectsSuffix(): void
    {
        $this->assertTrue(\endsWith('Hello World', 'World'));
        $this->assertTrue(\endsWith('file.php', '.php'));
    }

    public function testEndsWithReturnsFalseForNonSuffix(): void
    {
        $this->assertFalse(\endsWith('Hello World', 'Hello'));
        $this->assertFalse(\endsWith('file.php', '.txt'));
    }

    public function testEndsWithEmptyNeedleAlwaysTrue(): void
    {
        $this->assertTrue(\endsWith('cualquier cosa', ''));
    }

    public function testMoneyFormatProducesCurrencyString(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('intl extension is not loaded');
        }
        $result = \moneyFormat(1234.5);
        $this->assertIsString($result);
        $this->assertStringContainsString('$', $result);
        // Dos decimales presentes en el resultado
        $this->assertMatchesRegularExpression('/[0-9][\.,]?[0-9]{0,3}[\.,]\d{2}/', $result);
    }

    public function testMoneyFormatZero(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('intl extension is not loaded');
        }
        $result = \moneyFormat(0);
        $this->assertIsString($result);
        $this->assertNotEmpty($result);
    }

    public function testMoneyToNumberStripsCurrencyAndCommas(): void
    {
        $this->assertSame(1234.56, \moneyToNumber('$ 1,234.56'));
        $this->assertSame(1000.50, \moneyToNumber('1,000.50'));
        $this->assertSame(100.0, \moneyToNumber('$100'));
    }

    public function testMoneyToNumberPreservesNegativeSign(): void
    {
        $this->assertSame(-500.0, \moneyToNumber('-500'));
        $this->assertSame(-1234.56, \moneyToNumber('-$1,234.56'));
    }

    public function testMoneyToNumberHandlesEmptyAndJunk(): void
    {
        $this->assertSame(0.0, \moneyToNumber('abc'));
        $this->assertSame(0.0, \moneyToNumber(''));
    }

    public function testMoneyFormatSupportsOtherLocalesCurrenciesAndDecimals(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('intl extension is not loaded');
        }

        $eur = \moneyFormat(1234.5, 'EUR', 'es_ES');
        $this->assertStringContainsString('€', $eur);
        $this->assertStringContainsString(',50', $eur);

        $jpy = \moneyFormat(1234.5, 'JPY', 'ja_JP');
        $this->assertMatchesRegularExpression('/[¥￥]/u', $jpy);
        $this->assertStringNotContainsString('.', $jpy);

        $fourDecimals = \moneyFormat(12.3456, 'USD', 'en_US', 4);
        $this->assertStringContainsString('12.3456', $fourDecimals);
    }

    public function testMoneyToNumberSupportsInternationalFormats(): void
    {
        $this->assertSame(1234.56, \moneyToNumber('1.234,56 €'));
        $this->assertSame(1234567.89, \moneyToNumber('1.234.567,89 €'));
        $this->assertSame(-1234.56, \moneyToNumber('-1.234,56 €'));
        $this->assertSame(1234.56, \moneyToNumber('R$ 1.234,56'));
        $this->assertSame(1234.56, \moneyToNumber("1\u{00A0}234,56 €"));
        $this->assertSame(1234.56, \moneyToNumber("1'234.56 CHF"));
        $this->assertSame(12.5, \moneyToNumber('12,5'));
        $this->assertSame(1234.0, \moneyToNumber('1,234', 'es_MX'));
        $this->assertSame(-1234.56, \moneyToNumber('($1,234.56)'));
    }

    public function testMoneyToNumberUsesLocaleForAmbiguousSeparators(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('intl extension is not loaded');
        }

        // pt_BR: punto de miles, coma decimal
        $this->assertSame(1500.0, \moneyToNumber('1.500', 'pt_BR'));
        $this->assertSame(1000.0, \moneyToNumber('R$ 1.000', 'pt_BR'));
        $this->assertSame(1500000.0, \moneyToNumber('1.500.000', 'pt_BR'));
        $this->assertSame(1.5, \moneyToNumber('1,500', 'pt_BR'));
        $this->assertSame(1.5, \moneyToNumber('1.5', 'pt_BR'));
        $this->assertSame(1500.5, \moneyToNumber('1500.50', 'pt_BR'));
        $this->assertSame(1234.56, \moneyToNumber('R$ 1.234,56', 'pt_BR'));

        // es_MX: coma de miles, punto decimal (comportamiento de siempre)
        $this->assertSame(1.5, \moneyToNumber('1.500', 'es_MX'));
        $this->assertSame(1500.0, \moneyToNumber('1,500', 'es_MX'));
        $this->assertSame(1234.56, \moneyToNumber('$1,234.56', 'es_MX'));
    }

    public function testMoneyToNumberDefaultsToRagnosConfigLocale(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('intl extension is not loaded');
        }

        $config         = config('RagnosConfig');
        $previousLocale = $config->locale;
        try {
            $config->locale = 'pt_BR';
            $this->assertSame(1500.0, \moneyToNumber('1.500'));
            $config->locale = 'es_MX';
            $this->assertSame(1.5, \moneyToNumber('1.500'));
        } finally {
            $config->locale = $previousLocale;
        }
    }

    public function testDecimalAndPercentFormatFollowLocale(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('intl extension is not loaded');
        }

        $this->assertSame('1.234,50', \decimalFormat(1234.5, 2, 'pt_BR'));
        $this->assertSame('1,234.50', \decimalFormat(1234.5, 2, 'es_MX'));
        $this->assertSame('39,23 %', \percentFormat(39.234, 2, 'pt_BR'));
        $this->assertSame('92.9 %', \percentFormat(92.94, 1, 'es_MX'));
    }

    public function testCurrencyUsesRagnosConfigCurrency(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('intl extension is not loaded');
        }

        $brl = \currency(1234.5, true, 'pt_BR', 'BRL');
        $this->assertStringContainsString('R$', $brl);
        $this->assertStringContainsString('1.234,50', $brl);
        $this->assertStringNotContainsString('¤', $brl);
        $this->assertSame('1.234,50', \currency(1234.5, false, 'pt_BR', 'BRL'));
        $this->assertSame('$1,234.50', \currency(1234.5, true, 'es_MX', 'USD'));
    }

    public function testRaiseLanzaExcepcionConMensaje(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('mensaje de error de prueba');
        \raise('mensaje de error de prueba');
    }

    public function testRaiseUsaCodigoYExcepcionAnterior(): void
    {
        $previous = new \RuntimeException('previa');
        try {
            \raise('nueva', 42, $previous);
            $this->fail('raise() debió lanzar excepción');
        } catch (\Exception $e) {
            $this->assertSame('nueva', $e->getMessage());
            $this->assertSame(42, $e->getCode());
            $this->assertSame($previous, $e->getPrevious());
        }
    }

    public function testMapClassToURLConvierteFQCNAPath(): void
    {
        $this->assertSame('Tienda/Clientes', \mapClassToURL('App\\Controllers\\Tienda\\Clientes'));
        $this->assertSame('Usuarios', \mapClassToURL('App\\Controllers\\Usuarios'));
    }

    public function testControllerNameToURLConstruyeRutaCorrecta(): void
    {
        $this->assertSame('Tienda/Productos', \controllerNameToURL('Tienda\\Productos'));
        $this->assertSame('Usuarios', \controllerNameToURL('Usuarios'));
    }

    public function testSetOldRecordCacheAlmacenaYRecupera(): void
    {
        $record = ['id' => 5, 'nombre' => 'Ana'];
        \setOldRecordCache($record);
        $this->assertSame($record, \_oldRecordCache());
    }

    public function testSetOldRecordCacheNullNoResetea(): void
    {
        \setOldRecordCache(['id' => 1]);
        \setOldRecordCache(null);
        $this->assertSame(['id' => 1], \_oldRecordCache(), 'Pasar null al setter NO debe limpiar la caché (sólo lo hace pasar array)');
    }

    public function testOldValueUsaCacheCuandoNoHayInput(): void
    {
        \setOldRecordCache(['estado' => 'ACTIVO', 'precio' => 100]);
        $this->assertSame('ACTIVO', \oldValue('estado'));
        $this->assertSame(100, \oldValue('precio'));
    }

    public function testOldValueRetornaNullSiCacheVaciaYSinInput(): void
    {
        $this->assertNull(\oldValue('campo_inexistente'));
    }

    public function testFieldHasChangedRetornaFalseCuandoIgualEnCache(): void
    {
        // Simular que el input nuevo (newValue) y el cache (oldValue) coinciden
        \setOldRecordCache(['estado' => null]);
        // newValue('estado') retorna null si no hay input; oldValue retorna null del cache
        $this->assertFalse(\fieldHasChanged('estado'));
    }

    public function testSetInputOverrideTienePrioridadSobreLaPeticion(): void
    {
        \setInputOverride('id_override_test', 99);
        $this->assertSame(99, \getInputValue('id_override_test'));

        \setInputOverride(null, null, true);
        $this->assertNull(\getInputValue('id_override_test'));
    }

    public function testGuardadoNoEscribeEnSuperglobalPost(): void
    {
        $this->assertArrayNotHasKey('id_override_test', $_POST);
    }
}
