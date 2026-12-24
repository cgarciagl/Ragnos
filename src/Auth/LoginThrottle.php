<?php

declare(strict_types=1);

namespace Ragnos\Auth;

use CodeIgniter\Cache\CacheInterface;

/**
 * Freno a los intentos masivos de contraseña en el login nativo (web y API).
 *
 * Lleva tres contadores en la caché, cada uno con su límite en RagnosConfig:
 *
 * - usuario + dirección IP ($loginMaxFailures, 5): quien prueba contraseñas de
 *   una cuenta queda bloqueado, pero su dueño sigue entrando desde otra red.
 *   Con un bloqueo solo por cuenta, cualquiera dejaría fuera al administrador
 *   equivocándose a propósito.
 * - dirección IP ($loginMaxFailuresPerIp, 100): una misma contraseña probada
 *   en muchas cuentas. Es alto porque una oficina entera sale por una sola IP.
 * - cuenta ($loginMaxFailuresPerAccount, 100): un ataque repartido entre
 *   muchas direcciones.
 *
 * 0 desactiva un límite. El intento se cuenta ANTES de revisar la contraseña y
 * se devuelve si era correcta: así, muchas peticiones simultáneas no alcanzan
 * a probar de más mientras se calcula el hash.
 */
final class LoginThrottle
{
    public const MAX_FAILURES             = 5;
    public const MAX_FAILURES_PER_IP      = 100;
    public const MAX_FAILURES_PER_ACCOUNT = 100;
    public const LOCK_SECONDS             = 900;

    private CacheInterface $cache;

    /** Segundos que faltan para poder intentar de nuevo (tras un attempt() negado). */
    private int $retryAfter = 0;

    public function __construct(?CacheInterface $cache = null)
    {
        $this->cache = $cache ?? service('cache');
    }

    /**
     * Cuenta un intento. false = bloqueado: no revises la contraseña, ni
     * siquiera si fuera la correcta.
     */
    public function attempt(string $login, string $ip): bool
    {
        return $this->locked(function () use ($login, $ip): bool {
            $now              = time();
            $this->retryAfter = 0;
            $counters         = [];
            foreach ($this->limits($login, $ip) as $key => $max) {
                $counter = $this->read($key, $now);
                if ($counter['n'] >= $max) {
                    $this->retryAfter = max($this->retryAfter, $counter['until'] - $now);
                }
                $counters[$key] = [$counter, $max];
            }
            if ($this->retryAfter > 0) {
                return false; // un intento bloqueado no alarga el bloqueo
            }

            foreach ($counters as $key => [$counter, $max]) {
                $counter['n']++;
                if ($counter['n'] >= $max) {
                    $counter['until'] = $now + $this->lockSeconds();
                    log_message('warning', 'Ragnos: demasiados intentos de contraseña (usuario {login}, IP {ip}).', [
                        // json_encode: un usuario con saltos de línea no debe inventar renglones en el registro.
                        'login' => (string) json_encode(mb_substr($login, 0, 100), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                        'ip'    => $ip,
                    ]);
                }
                $this->cache->save($key, $counter, max(1, $counter['until'] - $now));
            }

            return true;
        });
    }

    /**
     * La contraseña era correcta: borra los fallos de esa cuenta desde esa IP y
     * devuelve el intento a los otros dos contadores (sin borrarlos: si no,
     * quien tiene una cuenta propia los reiniciaría entrando con ella).
     */
    public function succeeded(string $login, string $ip): void
    {
        $this->locked(function () use ($login, $ip): bool {
            $now  = time();
            $pair = $this->pairKey($login, $ip);
            foreach (array_keys($this->limits($login, $ip)) as $key) {
                $counter = $this->read($key, $now);
                if ($key === $pair || $counter['n'] <= 1) {
                    $this->cache->delete($key);
                } else {
                    $counter['n']--;
                    $this->cache->save($key, $counter, max(1, $counter['until'] - $now));
                }
            }

            return true;
        });
    }

    public function retryAfter(): int
    {
        return $this->retryAfter;
    }

    /** Minutos de espera, para el mensaje al usuario. */
    public function retryMinutes(): int
    {
        return max(1, (int) ceil($this->retryAfter / 60));
    }

    /** @return array<string, int> clave del contador => límite */
    private function limits(string $login, string $ip): array
    {
        $limits = [
            $this->pairKey($login, $ip)                              => $this->setting('loginMaxFailures', self::MAX_FAILURES),
            $this->key('ip', $this->network($ip))                    => $this->setting('loginMaxFailuresPerIp', self::MAX_FAILURES_PER_IP),
            $this->key('user', $this->normalize($login))             => $this->setting('loginMaxFailuresPerAccount', self::MAX_FAILURES_PER_ACCOUNT),
        ];

        return array_filter($limits, static fn (int $max): bool => $max > 0);
    }

    private function pairKey(string $login, string $ip): string
    {
        return $this->key('pair', $this->normalize($login) . '|' . $this->network($ip));
    }

    private function normalize(string $login): string
    {
        return mb_strtoupper(trim($login), 'UTF-8');
    }

    /** En IPv6 un solo cliente recibe un /64 completo: se cuenta la red, no la dirección. */
    private function network(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }
        // IPv4 escrita como IPv6 (::ffff:1.2.3.4): cada una es un cliente distinto.
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return bin2hex(substr($packed, 0, 8)) . '/64';
    }

    /** Resumen: la caché reserva caracteres que un usuario sí puede escribir. */
    private function key(string $kind, string $value): string
    {
        return "ragnos_login_{$kind}_" . hash('sha256', $value);
    }

    /** @return array{n: int, until: int} */
    private function read(string $key, int $now): array
    {
        $counter = $this->cache->get($key);
        if (! is_array($counter) || (int) ($counter['until'] ?? 0) <= $now) {
            return ['n' => 0, 'until' => $now + $this->lockSeconds()];
        }

        return ['n' => (int) ($counter['n'] ?? 0), 'until' => (int) $counter['until']];
    }

    private function lockSeconds(): int
    {
        return max(1, $this->setting('loginLockSeconds', self::LOCK_SECONDS));
    }

    /** Un RagnosConfig anterior no trae estas propiedades: valen los de fábrica. */
    private function setting(string $name, int $default): int
    {
        return (int) (config('RagnosConfig')->{$name} ?? $default);
    }

    /**
     * Leer y guardar un contador son dos pasos: el candado evita que peticiones
     * simultáneas lean el mismo número. Vale para un servidor; con varios, cada
     * uno tiene su candado y a lo sumo se cuela un intento por servidor.
     *
     * @param callable(): bool $work
     */
    private function locked(callable $work): bool
    {
        $handle = @fopen(WRITEPATH . 'cache/ragnos_login.lock', 'c');
        if ($handle !== false) {
            flock($handle, LOCK_EX);
        }
        try {
            return $work();
        } finally {
            if ($handle !== false) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }
    }
}
