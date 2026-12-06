<?php

declare(strict_types=1);

namespace Tests\Ragnos\Auth;

use App\Database\Migrations\AddTwoFactorColumns;
use Ragnos\Auth\Totp;
use Ragnos\Auth\TwoFactor;
use Tests\Ragnos\RagnosTestCase;

/**
 * Verificación en dos pasos: TOTP (vectores del RFC 6238), la migración
 * idempotente y el ciclo activar / verificar / respaldo / desactivar en los
 * tres motores.
 */
final class TwoFactorTest extends RagnosTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->dropTable();
        $this->db->query('CREATE TABLE gen_usuarios (' . self::autoIncrementPk('usu_id') . ', usu_login VARCHAR(50) NOT NULL, usu_pword VARCHAR(255) NOT NULL)');
        $this->db->table('gen_usuarios')->insert(['usu_login' => 'ANA', 'usu_pword' => 'x']);
        cache()->delete('ragnos_tfa_fail_' . $this->userId());
    }

    protected function tearDown(): void
    {
        $this->dropTable();
        parent::tearDown();
    }

    private function dropTable(): void
    {
        $this->db->query('DROP TABLE IF EXISTS ' . $this->db->escapeIdentifiers('gen_usuarios'));
    }

    private function migrate(): void
    {
        // Los archivos de migración llevan la fecha en el nombre: no hay autoload.
        require_once APPPATH . 'Database/Migrations/2026-12-05-000000_AddTwoFactorColumns.php';
        (new AddTwoFactorColumns(\Config\Database::forge($this->db)))->up();
    }

    private function userId(): int
    {
        return (int) $this->db->table('gen_usuarios')->get()->getRowArray()['usu_id'];
    }

    public function testRfc6238Vectors(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);

        foreach ([59 => '94287082', 1111111109 => '07081804', 1234567890 => '89005924', 2000000000 => '69279037', 20000000000 => '65353130'] as $time => $expected) {
            $this->assertSame($expected, Totp::code($secret, Totp::timeStep($time), 8), "t={$time}");
        }
        $this->assertSame('12345678901234567890', Totp::base32Decode(strtolower($secret)));
    }

    public function testVerifyAcceptsClockSkewAndRejectsReplay(): void
    {
        $secret = Totp::generateSecret();
        $now    = 1_800_000_000;
        $step   = Totp::timeStep($now);

        $this->assertSame($step - 1, Totp::verify($secret, Totp::code($secret, $step - 1), null, 1, $now));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step - 2), null, 1, $now), 'Fuera de la ventana');
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $step), $step, 1, $now), 'Un código ya usado no vale otra vez');
        $this->assertNull(Totp::verify($secret, 'abc123', null, 1, $now));

        $uri = Totp::provisioningUri($secret, 'ana', 'Mi Empresa');
        $this->assertStringStartsWith('otpauth://totp/Mi%20Empresa:ana?secret=' . $secret, $uri);
        $this->assertStringContainsString('issuer=Mi%20Empresa', $uri);
    }

    public function testMigrationIsIdempotentAndEnablesTheFeature(): void
    {
        $twoFactor = new TwoFactor($this->db);
        $this->assertFalse($twoFactor->isAvailable(), 'Sin migrar no hay columnas');
        $this->assertFalse($twoFactor->isEnabled($this->userId()));

        $this->migrate();
        $this->migrate(); // los scripts base ya traen las columnas: no debe fallar
        $this->assertTrue((new TwoFactor($this->db))->isAvailable());
    }

    public function testEnableVerifyRecoveryAndDisable(): void
    {
        $this->migrate();
        $id        = $this->userId();
        $twoFactor = new TwoFactor($this->db);
        $secret    = Totp::generateSecret();

        $this->assertNull($twoFactor->enable($id, $secret, '000000') === null ? null : 'x', 'Un código equivocado no activa');
        $this->assertFalse($twoFactor->isEnabled($id));

        $step  = Totp::timeStep();
        $codes = $twoFactor->enable($id, $secret, Totp::code($secret, $step));
        $this->assertCount(TwoFactor::RECOVERY_CODES, $codes);
        $this->assertMatchesRegularExpression('/^[0-9A-F]{4}-[0-9A-F]{4}$/', $codes[0]);
        $this->assertTrue($twoFactor->isEnabled($id));

        // El código con el que se activó ya no sirve; el siguiente sí.
        $this->assertFalse($twoFactor->verify($id, Totp::code($secret, $step)));
        $this->assertTrue($twoFactor->verify($id, Totp::code($secret, $step + 1)));

        // Código de respaldo: sin guion y en minúsculas también; una sola vez.
        $this->assertTrue($twoFactor->verify($id, strtolower(str_replace('-', '', $codes[3]))));
        $this->assertFalse($twoFactor->verify($id, $codes[3]));
        $this->assertSame(TwoFactor::RECOVERY_CODES - 1, $twoFactor->remainingRecoveryCodes($id));

        $stored = $this->db->table('gen_usuarios')->get()->getRowArray();
        $this->assertStringNotContainsString($codes[0], (string) $stored['usu_totp_recovery'], 'Los códigos se guardan como hash');

        $twoFactor->disable($id);
        $this->assertFalse($twoFactor->isEnabled($id));
        $this->assertFalse($twoFactor->verify($id, $codes[0]));
    }

    public function testTooManyWrongCodesLockTheAccount(): void
    {
        $this->migrate();
        $id        = $this->userId();
        $twoFactor = new TwoFactor($this->db);
        $secret    = Totp::generateSecret();
        $step      = Totp::timeStep();
        $codes     = $twoFactor->enable($id, $secret, Totp::code($secret, $step - 1));
        cache()->delete('ragnos_tfa_fail_' . $id);

        for ($i = 0; $i < TwoFactor::MAX_FAILURES; $i++) {
            $this->assertFalse($twoFactor->isLocked($id));
            $this->assertFalse($twoFactor->verify($id, '000000'));
        }
        $this->assertTrue($twoFactor->isLocked($id));
        $this->assertFalse($twoFactor->verify($id, Totp::code($secret, $step)), 'Bloqueada, ni el código correcto entra');
        $this->assertFalse($twoFactor->verify($id, $codes[0]));
        $this->assertSame(TwoFactor::RECOVERY_CODES, $twoFactor->remainingRecoveryCodes($id), 'El bloqueo no gasta códigos de respaldo');

        cache()->delete('ragnos_tfa_fail_' . $id);
        $this->assertTrue($twoFactor->verify($id, Totp::code($secret, $step)));
    }

    public function testRequiredGroupsComeFromConfig(): void
    {
        $config                          = config('RagnosConfig');
        $before                          = $config->twoFactorRequiredGroups;
        $config->twoFactorRequiredGroups = ['Administrador'];

        try {
            $this->assertTrue(TwoFactor::isRequiredForGroup('ADMINISTRADOR'));
            $this->assertFalse(TwoFactor::isRequiredForGroup('Ventas'));
            $this->assertFalse(TwoFactor::isRequiredForGroup(null));
        } finally {
            $config->twoFactorRequiredGroups = $before;
        }
    }
}
