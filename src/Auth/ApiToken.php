<?php

declare(strict_types=1);

namespace Ragnos\Auth;

use Config\Database;

/**
 * Token de la API del driver nativo (gen_usuarios.usu_token).
 *
 * La base de datos guarda solo la huella SHA-256 del token: quien lea la
 * tabla o un respaldo no obtiene un token que sirva. Basta un hash rápido
 * porque el token es azar de 256 bits, no una contraseña que se pueda adivinar.
 *
 * El token lleva dentro su fecha de emisión ("<azar>.<hora en hexadecimal>").
 * El cliente no puede alterarla: la huella cubre el token completo. Por eso la
 * caducidad no necesita otra columna, y al cambiar RagnosConfig::$apiTokenLifetime
 * el nuevo plazo vale también para los tokens ya emitidos.
 */
final class ApiToken
{
    /** 30 días, si RagnosConfig no dice otra cosa (0 = sin caducidad). */
    public const DEFAULT_LIFETIME = 2592000;

    /**
     * Emite un token nuevo para el usuario y anula el que tenía. Es la única
     * vez que se conoce el token completo: después solo queda su huella.
     */
    public static function issue(int $userId): string
    {
        $token = self::generate();
        Database::connect()->table('gen_usuarios')->update(['usu_token' => self::fingerprint($token)], ['usu_id' => $userId]);

        return $token;
    }

    public static function generate(?int $issuedAt = null): string
    {
        return bin2hex(random_bytes(32)) . '.' . dechex($issuedAt ?? time());
    }

    /** Lo que se guarda en usu_token y con lo que se busca al usuario. */
    public static function fingerprint(string $token): string
    {
        return hash('sha256', $token);
    }

    /** ¿Ya caducó? Un token sin fecha de emisión se da por caducado si hay plazo. */
    public static function isExpired(string $token): bool
    {
        if (self::lifetime() === 0) {
            return false;
        }
        $expiresAt = self::expiresAt($token);

        return $expiresAt === null || $expiresAt <= time();
    }

    /** Hora Unix en que caduca, o null si no caduca o no trae fecha. */
    public static function expiresAt(string $token): ?int
    {
        $lifetime = self::lifetime();
        if ($lifetime === 0 || preg_match('/\.([0-9a-f]{8,10})$/', $token, $matches) !== 1) {
            return null;
        }

        return (int) hexdec($matches[1]) + $lifetime;
    }

    private static function lifetime(): int
    {
        // Las aplicaciones actualizadas pueden no tener aún la propiedad.
        return max(0, (int) (config('RagnosConfig')->apiTokenLifetime ?? self::DEFAULT_LIFETIME));
    }
}
