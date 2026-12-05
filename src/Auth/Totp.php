<?php

declare(strict_types=1);

namespace Ragnos\Auth;

/**
 * Códigos de un solo uso basados en tiempo (TOTP, RFC 6238) con HMAC-SHA1,
 * 6 dígitos y pasos de 30 segundos: lo que usan Google Authenticator,
 * Microsoft Authenticator, Authy, 1Password, etc. Sin dependencias.
 */
final class Totp
{
    public const DIGITS = 6;
    public const PERIOD = 30;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secreto nuevo en Base32 (160 bits, lo que recomienda el RFC 4226). */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /** Paso de tiempo (contador) de un instante. */
    public static function timeStep(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /** Código de un paso de tiempo. */
    public static function code(string $secret, int $step, int $digits = self::DIGITS): string
    {
        $key  = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);

        $offset = ord($hash[19]) & 0x0F;
        $value  = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Comprueba un código aceptando $window pasos antes y después (relojes
     * desfasados). Devuelve el paso que coincidió, o null. Un paso igual o
     * anterior a $lastUsedStep se rechaza: así un código no se puede usar dos veces.
     */
    public static function verify(string $secret, string $code, ?int $lastUsedStep = null, int $window = 1, ?int $time = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{' . self::DIGITS . '}$/', $code) !== 1) {
            return null;
        }

        $current = self::timeStep($time);
        for ($step = $current - $window; $step <= $current + $window; $step++) {
            if ($lastUsedStep !== null && $step <= $lastUsedStep) {
                continue;
            }
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * URI otpauth:// que leen las apps autenticadoras (el contenido del QR).
     */
    public static function provisioningUri(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);

        return 'otpauth://totp/' . $label . '?' . http_build_query([
            'secret'    => $secret,
            'issuer'    => $issuer,
            'algorithm' => 'SHA1',
            'digits'    => self::DIGITS,
            'period'    => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $result = '';
        foreach (str_split($bits, 5) as $chunk) {
            $result .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }

        return $result;
    }

    public static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[\s=-]+/', '', $secret) ?? '');
        $bits   = '';
        foreach (str_split($secret) as $char) {
            $value = strpos(self::BASE32, $char);
            if ($value === false) {
                throw new \InvalidArgumentException('Secreto TOTP con caracteres que no son Base32.');
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }

        $result = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $result .= chr(bindec($byte));
            }
        }

        return $result;
    }
}
