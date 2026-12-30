<?php

declare(strict_types=1);

namespace Ragnos\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\Events\Events;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;
use Ragnos\OpenApi\OpenApiDiscovery;

/**
 * Class BaseController
 *
 * BaseController provides a convenient place for loading components
 * and performing functions that are needed by all your controllers.
 * Extend this class in any new controllers:
 *     class Home extends BaseController
 */
abstract class BaseController extends Controller
{
    /**
     * Instance of the main Request object.
     *
     * @var CLIRequest|IncomingRequest
     */
    protected $request;

    /**
     * An array of helpers to be loaded automatically upon
     * class instantiation. These helpers will be available
     * to all other controllers that extend BaseController.
     *
     * @var array
     */
    protected $helpers = [];

    protected $session;

    /** @var object|null Database connection assigned during controller initialization. */
    protected $db;

    /**
     * @return void
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger)
    {
        parent::initController($request, $response, $logger);

        helper('Ragnos\Helpers\utiles_helper');

        $this->session = \Config\Services::session();
        $this->db      = db_connect();
    }

    /**
     * Método de este controlador que pidió la URL, o null si la petición no
     * va dirigida a él (otro controlador lo construyó para consultarlo).
     */
    protected function routedMethod(): ?string
    {
        $router = service('router');
        $class  = $router->controllerName();
        if (! is_string($class) || strcasecmp(ltrim($class, '\\'), static::class) !== 0) {
            return null;
        }

        return $router->methodName();
    }

    /**
     * Verifica la autenticación del usuario. Si no está autenticado,
     * deniega el acceso con 401 (API) o redirige al login (Web).
     */
    public function checkLogin(): void
    {
        if (OpenApiDiscovery::isActive()) {
            return;
        }

        $auth = service('Admin_aut');

        if (isApiCall()) {
            $token = $this->getAuthorizationToken();
            if (!$auth->checkApiToken($token)) {
                $this->denyApiAccess(401, 'Unauthorized');
            }
            return;
        }

        if (!$auth->checkLogin()) {
            $session = $this->session ?? \Config\Services::session();
            $session->set('bef_uri', current_url());
            redirectAndDie('admin/login', 302);
        }

        $this->requireTwoFactorEnrollment();
    }

    /**
     * Un usuario de un grupo que exige verificación en dos pasos y aún no la
     * activa (RagnosConfig::$twoFactorRequiredGroups) solo puede usar su
     * perfil para activarla.
     */
    protected function requireTwoFactorEnrollment(): void
    {
        $session = $this->session ?? \Config\Services::session();
        if (!$session->get('tfa_enroll')) {
            return;
        }

        // Ruta exacta: buscar el texto en cualquier parte de la URL dejaba pasar
        // direcciones como tienda/clientes/index/admin/perfil.
        $path = strtolower(trim((string) service('request')->getPath(), '/'));
        if (preg_match('#^admin/(perfil|logout|sess|tfa_[a-z]+)(/|$)#', $path) === 1) {
            return;
        }
        redirectAndDie('admin/perfil', 302);
    }

    /**
     * Valida un token API utilizando el servicio de autenticación desacoplado.
     */
    public function validarToken(string $token): bool
    {
        return service('Admin_aut')->checkApiToken($token);
    }

    /**
     * Valida si un token API pertenece a un usuario dentro de los grupos especificados.
     */
    public function validarTokenEnGrupos(string $token, string|array $grupos): bool
    {
        $auth = service('Admin_aut');
        if (!$auth->checkApiToken($token)) {
            return false;
        }

        foreach ((array) $grupos as $group) {
            if ($auth->isUserInGroup((string) $group)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Verifica que el usuario pertenezca a uno de los grupos especificados.
     * Si no cumple la condición, deniega acceso con 403 (o 401 si no está autenticado).
     */
    public function checkUserInGroup(string|array $grupos): void
    {
        if (OpenApiDiscovery::isActive()) {
            return;
        }

        $auth = service('Admin_aut');

        if (isApiCall()) {
            $token = $this->getAuthorizationToken();
            if (!$auth->checkApiToken($token)) {
                $this->denyApiAccess(401, 'Unauthorized');
            }

            $allowed = false;
            foreach ((array) $grupos as $group) {
                if ($auth->isUserInGroup((string) $group)) {
                    $allowed = true;
                    break;
                }
            }

            if (!$allowed) {
                $this->announceGroupDenied($grupos);
                $this->denyApiAccess(403, 'Forbidden');
            }

            return;
        }

        if (!$auth->checkLogin()) {
            ($this->session ?? \Config\Services::session())->set('bef_uri', current_url());
            redirectAndDie('admin/login', 302);
        }
        $this->requireTwoFactorEnrollment();

        $allowed = false;
        foreach ((array) $grupos as $group) {
            if ($auth->isUserInGroup((string) $group)) {
                $allowed = true;
                break;
            }
        }

        if (!$allowed) {
            $this->announceGroupDenied($grupos);
            redirectAndDie('admin/index', 403);
        }
    }

    /**
     * Avisa, solo dentro del servidor, qué grupos pedía la página que se negó.
     * No cambia la decisión ni escribe nada en la respuesta o en los registros:
     * lo recibe quien lo pida con Events::on('ragnos_group_denied', …).
     */
    private function announceGroupDenied(string|array $grupos): void
    {
        Events::trigger('ragnos_group_denied', array_map('strval', array_values((array) $grupos)));
    }

    /**
     * Niega el acceso a un usuario autenticado: 403 en el modo API; en la
     * web, de vuelta al inicio con 403 (igual que checkUserInGroup()).
     */
    protected function denyForbidden(): never
    {
        if (isApiCall()) {
            $this->denyApiAccess(403, 'Forbidden');
        }
        redirectAndDie('admin/index', 403);
        exit; // redirectAndDie() ya termina (o lanza RedirectException en pruebas).
    }

    private function getAuthorizationToken(): string
    {
        $authorization = trim(request()->getHeaderLine('Authorization'));
        if (preg_match('/^Bearer\s+(\S+)$/i', $authorization, $matches)) {
            return $matches[1];
        }

        return $authorization;
    }

    private function normalizeGroups(string|array $groups): array
    {
        return array_values(array_unique(array_map([$this, 'normalizeGroup'], (array) $groups)));
    }

    private function normalizeGroup(string $group): string
    {
        return mb_strtolower(trim($group));
    }

    private function denyApiAccess(int $statusCode, string $message): never
    {
        \Ragnos\Mcp\McpRuntime::haltIfActive($statusCode, ['error' => $message]);

        service('response')
            ->setStatusCode($statusCode)
            ->setJSON(['error' => $message])
            ->send();

        exit;
    }
}
