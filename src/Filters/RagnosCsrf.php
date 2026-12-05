<?php

declare(strict_types=1);

namespace Ragnos\Filters;

use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Protección CSRF de Ragnos.
 *
 * Es el filtro CSRF de CodeIgniter 4 con una sola diferencia: las peticiones
 * del modo API que traen "Authorization: Bearer <token>" no se revisan.
 *
 * Por qué es seguro: el CSRF aprovecha que el navegador manda la cookie de
 * sesión sola. Una petición con Bearer se autentica con el token, no con la
 * cookie, y un sitio ajeno no puede añadir la cabecera Authorization sin pasar
 * por CORS (es una cabecera que exige preflight). Además, cuando llega un
 * Bearer, checkLogin() valida el token y no la sesión.
 *
 * Las pantallas de Ragnos (grilla, formularios, búsquedas, reportes) envían el
 * token CSRF solas: está en Ragnos_csrf y en la cabecera X-CSRF-TOKEN.
 */
class RagnosCsrf extends CSRF
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (self::hasBearerToken($request)) {
            return null;
        }

        return parent::before($request, $arguments);
    }

    public static function hasBearerToken(RequestInterface $request): bool
    {
        $header = trim($request->getHeaderLine('Authorization'));

        return preg_match('/^Bearer\s+\S+/i', $header) === 1;
    }
}
