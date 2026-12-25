<?php

declare(strict_types=1);

namespace Ragnos\Chat;

use RuntimeException;

/**
 * El modelo no respondió o no se pudo usar. $reason es la clave del mensaje
 * para quien pregunta (Chat.error_*); el mensaje de la excepción es el detalle
 * técnico, que va solo a la bitácora.
 */
final class ChatException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $detail = '')
    {
        parent::__construct($detail !== '' ? $detail : $reason);
    }
}
