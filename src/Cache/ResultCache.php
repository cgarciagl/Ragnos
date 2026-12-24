<?php

declare(strict_types=1);

namespace Ragnos\Cache;

/**
 * Caché de resultados caros (getCachedData(), widgets de un tablero) con
 * muchos usuarios a la vez:
 *
 * - Al vencer una entrada, una sola petición calcula y las demás esperan su
 *   resultado. Sin esto, cada usuario que abría el tablero en ese momento
 *   repetía la misma consulta pesada.
 * - Si alguien guardó mientras se calculaba, el resultado puede ser anterior a
 *   ese guardado, y el hook ya borró la entrada: guardarlo por un día dejaba
 *   el reporte viejo todo el día. Se guarda solo por STALE_TTL segundos.
 */
final class ResultCache
{
    /** Vida, en segundos, de un resultado calculado mientras otro guardaba. */
    public const STALE_TTL = 60;

    /** Segundos que una petición espera a que otra termine de calcular. */
    private const MAX_WAIT = 30;

    private const WRITE_MARK = 'ragnos_last_write';

    /** Esta petición ya tiene un candado: no pide otro, para no esperarse a sí misma. */
    private static bool $locked = false;

    /** @param callable(): mixed $compute */
    public static function remember(string $key, int $ttl, callable $compute): mixed
    {
        $cached = cache($key);
        if ($cached !== null) {
            return $cached;
        }

        $path   = WRITEPATH . 'cache/ragnos_calc_' . md5($key) . '.lock';
        $handle = self::$locked ? false : self::acquire($path);
        try {
            if ($handle !== false) {
                self::$locked = true;
                $cached       = cache($key);
                if ($cached !== null) {
                    return $cached; // lo calculó otra petición mientras esta esperaba
                }
            }

            $mark   = cache(self::WRITE_MARK);
            $result = $compute();
            if (cache(self::WRITE_MARK) !== $mark) {
                $ttl = $ttl > 0 ? min($ttl, self::STALE_TTL) : self::STALE_TTL;
            }
            cache()->save($key, $result, $ttl);

            return $result;
        } finally {
            if ($handle !== false) {
                self::$locked = false;
                @unlink($path);
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }

    /** Un guardado, borrado o importación de Ragnos quedó confirmado en la base. */
    public static function noteWrite(): void
    {
        try {
            cache()->save(self::WRITE_MARK, uniqid('', true), 86400);
        } catch (\Throwable $e) {
            // Los datos ya están guardados: una caché que falla no debe decir lo contrario.
            log_message('warning', '[ResultCache::noteWrite] ' . $e->getMessage());
        }
    }

    /** @return resource|false false = sin candado: se calcula sin esperar */
    private static function acquire(string $path)
    {
        $handle = @fopen($path, 'c');
        if ($handle === false) {
            return false;
        }
        $limit = microtime(true) + self::MAX_WAIT;
        while (! flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $limit) {
                fclose($handle);

                return false;
            }
            usleep(20_000);
        }

        return $handle;
    }
}
