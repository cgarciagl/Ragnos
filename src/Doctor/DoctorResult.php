<?php

declare(strict_types=1);

namespace Ragnos\Doctor;

/**
 * Resultado de una revisión de `ragnos:doctor`.
 */
final class DoctorResult
{
    public const OK   = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    private function __construct(
        public readonly string $status,
        public readonly string $check,
        public readonly string $message,
        public readonly ?string $hint = null,
    ) {
    }

    public static function ok(string $check, string $message): self
    {
        return new self(self::OK, $check, $message);
    }

    public static function warn(string $check, string $message, ?string $hint = null): self
    {
        return new self(self::WARN, $check, $message, $hint);
    }

    public static function fail(string $check, string $message, ?string $hint = null): self
    {
        return new self(self::FAIL, $check, $message, $hint);
    }

    /** @return array{status: string, check: string, message: string, hint: string|null} */
    public function toArray(): array
    {
        return ['status' => $this->status, 'check' => $this->check, 'message' => $this->message, 'hint' => $this->hint];
    }
}
