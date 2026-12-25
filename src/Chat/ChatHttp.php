<?php

declare(strict_types=1);

namespace Ragnos\Chat;

/**
 * POST de JSON al proveedor. Mientras espera llama a $keepGoing, para avisar al
 * navegador que sigue viva la pregunta y cortar si la persona cerró la página.
 */
class ChatHttp
{
    private const MAX_BYTES   = 4_000_000;
    private const RETRY       = [408, 429, 500, 502, 503, 504, 529];
    private const MAX_RETRIES = 2;
    private const MAX_WAIT    = 60.0;

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $payload
     * @param (callable(): bool)|null $keepGoing
     *
     * @return string el JSON de la respuesta, ya comprobado
     */
    public function post(string $url, array $headers, array $payload, float $deadline, ?callable $keepGoing = null): string
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);

        for ($attempt = 0; ; $attempt++) {
            $left = $deadline - microtime(true);
            if ($left <= 1) {
                throw new ChatException('timeout');
            }
            [$status, $text, $error, $wait] = $this->request($url, $headers, $body, $left, $keepGoing);

            if ($status >= 200 && $status < 300) {
                if (!is_array(json_decode($text, true))) {
                    throw new ChatException('unavailable', 'Respuesta que no es JSON: ' . mb_substr($text, 0, 300));
                }

                return $text;
            }
            if ($error === 'cancelled') {
                throw new ChatException('cancelled');
            }
            if ($error === 'timeout') {
                throw new ChatException('timeout', "Sin respuesta de {$url} a tiempo");
            }

            // Saturado o caído un momento: se intenta de nuevo si todavía hay tiempo.
            // Google dice cuánto esperar en el cuerpo, no en Retry-After.
            if ($wait === 0.0 && preg_match('/"retryDelay":\s*"(\d+(?:\.\d+)?)s"/', $text, $m) === 1) {
                $wait = ceil((float) $m[1]);
            }
            $wait = max(1.0 + 2 * $attempt, $wait);
            // Cuota del día o saldo agotados: insistir no sirve.
            $spent = $status === 429 && preg_match('/PerDay|insufficient_quota/i', $text) === 1;
            if (!$spent && $wait <= self::MAX_WAIT && $attempt < self::MAX_RETRIES && ($status === 0 || in_array($status, self::RETRY, true)) && microtime(true) + $wait + 5 < $deadline) {
                $this->pause($wait, $keepGoing);
                continue;
            }

            $detail = "HTTP {$status} de {$url}: " . ($error !== '' ? $error : mb_substr($text, 0, 500));
            throw new ChatException(match (true) {
                $spent => 'quota',
                $status === 401, $status === 403 => 'credentials',
                // Google contesta 400, y no 401, a una clave equivocada o vencida.
                $status === 400 && preg_match('/API_KEY_INVALID|valid (?:api|auth) key|api key (?:not valid|expired)/i', $text) === 1 => 'credentials',
                $status === 429, $status === 529 => 'busy',
                $status === 400, $status === 404, $status === 413, $status === 422 => 'rejected',
                default => 'unavailable',
            }, $detail);
        }
    }

    /**
     * @param array<string, string>   $headers
     * @param (callable(): bool)|null $keepGoing
     *
     * @return array{0: int, 1: string, 2: string, 3: float} estado, cuerpo, error ('' | 'cancelled' | 'timeout' | detalle) y espera que pide el servidor
     */
    protected function request(string $url, array $headers, string $body, float $timeout, ?callable $keepGoing): array
    {
        $lines = ['Content-Type: application/json', 'Accept: application/json', 'Expect:'];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        $text      = '';
        $wait      = 0.0;
        $cancelled = false;
        $curl      = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST            => true,
            CURLOPT_POSTFIELDS      => $body,
            CURLOPT_HTTPHEADER      => $lines,
            CURLOPT_CONNECTTIMEOUT  => 10,
            CURLOPT_TIMEOUT_MS      => (int) ($timeout * 1000),
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            // Una redirección llevaría la clave y los datos a otra dirección.
            CURLOPT_FOLLOWLOCATION  => false,
            CURLOPT_USERAGENT       => 'Ragnos-Chat',
            CURLOPT_NOSIGNAL        => true,
            CURLOPT_HEADERFUNCTION  => static function ($curl, string $line) use (&$wait): int {
                if (preg_match('/^retry-after:\s*(\d+)/i', $line, $m) === 1) {
                    $wait = (float) $m[1];
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION   => static function ($curl, string $chunk) use (&$text): int {
                $text .= $chunk;

                return strlen($text) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
            CURLOPT_NOPROGRESS       => false,
            CURLOPT_XFERINFOFUNCTION => static function () use ($keepGoing, &$cancelled): int {
                if ($keepGoing !== null && !$keepGoing()) {
                    $cancelled = true;

                    return 1;
                }

                return 0;
            },
        ]);
        curl_exec($curl);
        $code   = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error  = match (true) {
            $cancelled                          => 'cancelled',
            $code === CURLE_OPERATION_TIMEDOUT  => 'timeout',
            $code !== 0                         => curl_error($curl),
            default                             => '',
        };

        return [$code === 0 ? $status : 0, $text, $error, $wait];
    }

    /** @param (callable(): bool)|null $keepGoing */
    protected function pause(float $seconds, ?callable $keepGoing): void
    {
        $until = microtime(true) + $seconds;
        while (microtime(true) < $until) {
            if ($keepGoing !== null && !$keepGoing()) {
                throw new ChatException('cancelled');
            }
            usleep(200_000);
        }
    }
}
