<?php

declare(strict_types=1);

namespace Ragnos\Auth;

use CodeIgniter\Database\ConnectionInterface;

/**
 * Verificación en dos pasos (TOTP) de las cuentas de gen_usuarios.
 *
 * Columnas (migración AddTwoFactorColumns y scripts base):
 * - usu_totp_secret   secreto Base32; NULL = sin verificación en dos pasos.
 * - usu_totp_last     último paso de tiempo aceptado (un código no se reusa).
 * - usu_totp_recovery códigos de respaldo, JSON con sus hashes; cada uno sirve una vez.
 */
final class TwoFactor
{
    public const RECOVERY_CODES = 10;

    /** Códigos equivocados seguidos que se toleran antes de bloquear la cuenta. */
    public const MAX_FAILURES = 5;

    /** Segundos que dura el bloqueo (y la ventana en que se cuentan los fallos). */
    public const LOCK_SECONDS = 900;

    private ConnectionInterface $db;

    private ?bool $available = null;

    public function __construct(?ConnectionInterface $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /**
     * ¿Se puede usar? Solo con la autenticación nativa y con las columnas ya
     * creadas (antes de "php spark migrate" no). Con Shield, las cuentas viven
     * en las tablas de Shield y su login no pasa por admin/login: el segundo
     * factor se configura en Shield (acción Email2FA).
     */
    public function isAvailable(): bool
    {
        if (self::shieldActive()) {
            return false;
        }
        if ($this->available === null) {
            // getFieldData() y no fieldExists(): este último guarda la lista de
            // columnas en caché y no ve las que agrega una migración después.
            try {
                $names           = array_map(static fn ($f) => $f->name, $this->db->getFieldData('gen_usuarios'));
                $this->available = in_array('usu_totp_secret', $names, true);
            } catch (\Throwable) {
                $this->available = false;
            }
        }

        return $this->available;
    }

    /** ¿La aplicación usa CodeIgniter Shield (authDriver = 'shield')? */
    public static function shieldActive(): bool
    {
        return \Ragnos\Auth\Drivers\ShieldAuthDriver::isActive();
    }

    public function isEnabled(int $userId): bool
    {
        return trim((string) ($this->row($userId)['usu_totp_secret'] ?? '')) !== '';
    }

    /**
     * ¿Algún grupo de la configuración la exige a este grupo?
     * (RagnosConfig::$twoFactorRequiredGroups)
     */
    public static function isRequiredForGroup(?string $group): bool
    {
        if ($group === null || trim($group) === '') {
            return false;
        }
        foreach ((array) (config('RagnosConfig')->twoFactorRequiredGroups ?? []) as $required) {
            if (mb_strtolower(trim((string) $required)) === mb_strtolower(trim($group))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Activa la verificación con un secreto ya confirmado por el usuario (el
     * código que escribió) y devuelve los códigos de respaldo en claro, que
     * solo se muestran esta vez.
     *
     * @return list<string>|null null si el código no corresponde al secreto.
     */
    public function enable(int $userId, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code);
        if ($step === null) {
            return null;
        }

        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw     = strtoupper(bin2hex(random_bytes(4)));
            $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
        }

        $this->db->table('gen_usuarios')->where('usu_id', $userId)->update([
            'usu_totp_secret'   => $secret,
            'usu_totp_last'     => $step,
            'usu_totp_recovery' => json_encode(array_map(static fn (string $c) => password_hash($c, PASSWORD_DEFAULT), $codes)),
        ]);

        return $codes;
    }

    /**
     * Comprueba el código de la app o un código de respaldo (que se consume).
     */
    public function verify(int $userId, string $code): bool
    {
        // De uno en uno por cuenta: dos peticiones a la vez podían usar el mismo
        // código, y sus fallos simultáneos se contaban como uno solo.
        $handle = @fopen(WRITEPATH . 'cache/ragnos_tfa_' . $userId . '.lock', 'c');
        if ($handle !== false) {
            flock($handle, LOCK_EX);
        }
        try {
            return $this->verifyOnce($userId, $code);
        } finally {
            if ($handle !== false) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }

    private function verifyOnce(int $userId, string $code): bool
    {
        // Seis dígitos se adivinan a fuerza de intentos si no hay límite (cada
        // login con la contraseña correcta daba intentos nuevos, y la API no
        // tenía tope): tras MAX_FAILURES códigos malos, la cuenta no acepta
        // ninguno durante LOCK_SECONDS, ni siquiera el correcto.
        if ($this->isLocked($userId)) {
            return false;
        }

        $row = $this->row($userId);
        $secret = trim((string) ($row['usu_totp_secret'] ?? ''));
        if ($secret === '') {
            return false;
        }

        $last = isset($row['usu_totp_last']) && $row['usu_totp_last'] !== null ? (int) $row['usu_totp_last'] : null;
        $step = Totp::verify($secret, $code, $last);
        if ($step !== null) {
            $this->db->table('gen_usuarios')->where('usu_id', $userId)->update(['usu_totp_last' => $step]);
            $this->clearFailures($userId);

            return true;
        }

        if ($this->useRecoveryCode($userId, $code, $row)) {
            $this->clearFailures($userId);

            return true;
        }

        $this->registerFailure($userId);

        return false;
    }

    /** ¿La cuenta está bloqueada por demasiados códigos equivocados? */
    public function isLocked(int $userId): bool
    {
        return (int) (cache($this->failureKey($userId)) ?? 0) >= self::MAX_FAILURES;
    }

    private function registerFailure(int $userId): void
    {
        $key = $this->failureKey($userId);
        cache()->save($key, (int) (cache($key) ?? 0) + 1, self::LOCK_SECONDS);
    }

    private function clearFailures(int $userId): void
    {
        cache()->delete($this->failureKey($userId));
    }

    private function failureKey(int $userId): string
    {
        return 'ragnos_tfa_fail_' . $userId;
    }

    /** Códigos de respaldo que le quedan al usuario. */
    public function remainingRecoveryCodes(int $userId): int
    {
        return count($this->recoveryHashes($this->row($userId)));
    }

    public function disable(int $userId): void
    {
        $this->db->table('gen_usuarios')->where('usu_id', $userId)->update([
            'usu_totp_secret'   => null,
            'usu_totp_last'     => null,
            'usu_totp_recovery' => null,
        ]);
    }

    private function useRecoveryCode(int $userId, string $code, array $row): bool
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        if (strlen($code) !== 8) {
            return false;
        }
        $code   = substr($code, 0, 4) . '-' . substr($code, 4, 4);
        $hashes = $this->recoveryHashes($row);

        foreach ($hashes as $i => $hash) {
            if (password_verify($code, (string) $hash)) {
                unset($hashes[$i]);
                $this->db->table('gen_usuarios')->where('usu_id', $userId)
                    ->update(['usu_totp_recovery' => json_encode(array_values($hashes))]);

                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function recoveryHashes(array $row): array
    {
        $hashes = json_decode((string) ($row['usu_totp_recovery'] ?? ''), true);

        return is_array($hashes) ? array_values($hashes) : [];
    }

    private function row(int $userId): array
    {
        if (! $this->isAvailable()) {
            return [];
        }

        return $this->db->table('gen_usuarios')
            ->select('usu_totp_secret, usu_totp_last, usu_totp_recovery')
            ->where('usu_id', $userId)
            ->get()->getRowArray() ?? [];
    }
}
