<?php

declare(strict_types=1);

namespace Ragnos\Exceptions;

use CodeIgniter\HTTP\ResponsableInterface;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

/**
 * Termina la petición con una respuesta ya lista (por ejemplo, un archivo)
 * desde un método cuyo resultado se inserta en una vista. CodeIgniter la
 * atrapa y envía la respuesta, igual que hace con RedirectException.
 */
class ResponseException extends RuntimeException implements ResponsableInterface
{
    public function __construct(private readonly ResponseInterface $response)
    {
        parent::__construct('La petición terminó con una respuesta directa.');
    }

    public function getResponse(): ResponseInterface
    {
        return $this->response;
    }
}
