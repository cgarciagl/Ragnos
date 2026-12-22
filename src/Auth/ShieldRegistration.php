<?php

declare(strict_types=1);

namespace Ragnos\Auth;

/**
 * Cierra el registro público de CodeIgniter Shield en app/Config/Auth.php.
 *
 * Shield publica Auth.php con $allowRegistration = true: cualquiera se crea una
 * cuenta desde /register y entra a los módulos que solo piden checkLogin().
 * ragnos:shield lo deja en false; quien necesite registro público lo abre a
 * propósito.
 */
final class ShieldRegistration
{
    public const CLOSED    = 'closed';
    public const ALREADY   = 'already';
    public const NOT_FOUND = 'not_found';

    private const PATTERN = '/^(\s*public\s+bool\s+\$allowRegistration\s*=\s*)(true|false)(\s*;)/mi';

    /**
     * @return array{0: string, 1: string} [contenido nuevo, CLOSED | ALREADY | NOT_FOUND]
     */
    public static function close(string $content): array
    {
        if (preg_match(self::PATTERN, $content, $match) !== 1) {
            return [$content, self::NOT_FOUND];
        }
        if (strtolower($match[2]) === 'false') {
            return [$content, self::ALREADY];
        }

        $closed = (string) preg_replace(self::PATTERN, '${1}false${3}', $content, 1);

        return [$closed, self::CLOSED];
    }

    /** Cierra el registro en el archivo indicado (app/Config/Auth.php). */
    public static function closeFile(string $file): string
    {
        if (!is_file($file)) {
            return self::NOT_FOUND;
        }

        [$content, $status] = self::close((string) file_get_contents($file));
        if ($status === self::CLOSED && file_put_contents($file, $content) === false) {
            throw new \RuntimeException("No se pudo escribir {$file}");
        }

        return $status;
    }
}
