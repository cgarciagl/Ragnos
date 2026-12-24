<?php

declare(strict_types=1);

namespace Ragnos\Auth\Drivers;

use Ragnos\Auth\ApiToken;
use Ragnos\Auth\RagnosAuthInterface;
use CodeIgniter\Session\Session;

/**
 * Class NativeAuthDriver
 *
 * Driver de autenticación nativo para Ragnos Framework.
 * Encapsula el manejo clásico de sesiones PHP, las tablas gen_usuarios y
 * gen_gruposdeusuarios, y la validación de Bearer Tokens para APIs REST.
 */
class NativeAuthDriver implements RagnosAuthInterface
{
    /** Dato de la sesión con la huella de la contraseña: ver passwordSeal(). */
    public const SESSION_SEAL = 'usu_sello';

    /**
     * Instancia del gestor de sesiones de CodeIgniter.
     */
    protected ?Session $session = null;

    /**
     * Caché en memoria del registro completo del usuario autenticado.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $userRecord = null;

    /**
     * Usuario autenticado mediante token API durante el ciclo de vida de la petición.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $apiUser = null;

    /**
     * Nombre del campo identificador primario del usuario en sesión.
     */
    protected string $campoId = 'usu_id';

    public function __construct()
    {
        helper(['url', 'Ragnos\Helpers\utiles_helper']);
        try {
            $this->session = session();
        } catch (\Throwable) {
            $this->session = null;
        }
    }

    /**
     * {@inheritDoc}
     */
    public function checkLogin(): bool
    {
        if ($this->getUserId() === null) {
            return false;
        }

        // Una sesión abierta deja de valer si la cuenta se desactivó después.
        return $this->isActiveAccount();
    }

    /**
     * Comprueba en la base de datos que la cuenta del usuario siga activa.
     * Si la consulta falla (p. ej. sin base de datos) no se bloquea la sesión.
     */
    protected function isActiveAccount(): bool
    {
        if ($this->apiUser !== null) {
            return true; // checkApiToken() ya exige usu_activo = 'S'
        }

        try {
            $active = \Config\Database::connect()->table('gen_usuarios')
                ->where('usu_id', $this->getUserId())
                ->get()
                ->getRowArray();
        } catch (\Throwable) {
            return true;
        }

        if ($active === null || ($active['usu_activo'] ?? 'S') !== 'S') {
            return false;
        }

        // La contraseña cambió después de abrir esta sesión: ya no vale. Una
        // sesión sin huella (de antes de actualizar) se acepta.
        $seal = $this->session?->get(self::SESSION_SEAL);

        return ! is_string($seal) || ! isset($active['usu_pword']) || hash_equals($seal, self::passwordSeal((string) $active['usu_pword']));
    }

    /**
     * Huella de la contraseña guardada, para la sesión: si la contraseña
     * cambia, las demás sesiones de la cuenta se cierran.
     */
    public static function passwordSeal(string $storedHash): string
    {
        return hash('sha256', 'ragnos-sesion|' . $storedHash);
    }

    /**
     * {@inheritDoc}
     */
    public function isUserInGroup(string $group): bool
    {
        $currentGroup = (string) $this->getField('gru_nombre');
        if (trim($currentGroup) === '') {
            return false;
        }

        return mb_strtolower(trim($currentGroup)) === mb_strtolower(trim($group));
    }

    /**
     * {@inheritDoc}
     */
    public function getUserId(): ?int
    {
        // 1. Identidad establecida por Token API en la petición actual
        if ($this->apiUser !== null && isset($this->apiUser['usu_id'])) {
            return (int) $this->apiUser['usu_id'];
        }

        // 2. Identidad establecida en la Sesión Web de PHP
        if ($this->session !== null) {
            try {
                $sessionId = $this->session->get($this->campoId);
                if ($sessionId !== null && $sessionId !== '') {
                    return (int) $sessionId;
                }
            } catch (\Throwable) {
                // Continuar a fallback de $_SESSION
            }
        }

        if (isset($_SESSION[$this->campoId]) && $_SESSION[$this->campoId] !== '') {
            return (int) $_SESSION[$this->campoId];
        }

        // 3. Fallback: Si es llamada API y aún no se ha validado el token explícitamente
        if (function_exists('isApiCall') && isApiCall()) {
            $token = $this->extractBearerToken();
            if ($token !== '' && $this->checkApiToken($token)) {
                return (int) $this->apiUser['usu_id'];
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function getUserName(): ?string
    {
        if ($this->apiUser !== null && !empty($this->apiUser['usu_nombre'])) {
            return (string) $this->apiUser['usu_nombre'];
        }

        if ($this->session !== null) {
            try {
                $sessionName = $this->session->get('usu_nombre');
                if ($sessionName !== null && $sessionName !== '') {
                    return (string) $sessionName;
                }
            } catch (\Throwable) {
                // Continuar a fallback
            }
        }

        if (!empty($_SESSION['usu_nombre'])) {
            return (string) $_SESSION['usu_nombre'];
        }

        $fieldName = (string) $this->getField('usu_nombre');
        return $fieldName !== '' ? $fieldName : null;
    }

    /**
     * {@inheritDoc}
     */
    public function getUserEmail(): ?string
    {
        $email = (string) $this->getField('usu_email');
        if ($email !== '') {
            return $email;
        }

        $login = (string) $this->getField('usu_login');
        if ($login !== '' && filter_var($login, FILTER_VALIDATE_EMAIL) !== false) {
            return $login;
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function logout(): void
    {
        // Revoca el token API: tras cerrar sesión ya no debe abrir la API.
        $userId = $this->getUserId();
        if ($userId !== null) {
            try {
                \Config\Database::connect()->table('gen_usuarios')
                    ->where('usu_id', $userId)
                    ->update(['usu_token' => null]);
            } catch (\Throwable) {
            }
        }

        if ($this->session !== null) {
            try {
                $this->session->remove([$this->campoId, 'usu_nombre', 'gru_nombre', 'usu_token', self::SESSION_SEAL]);
                $this->session->destroy();
            } catch (\Throwable) {
            }
        }
        unset($_SESSION[$this->campoId], $_SESSION['usu_nombre'], $_SESSION['gru_nombre'], $_SESSION['usu_token']);
        $this->userRecord = null;
        $this->apiUser    = null;
    }

    /**
     * {@inheritDoc}
     */
    public function checkApiToken(string $token): bool
    {
        if (trim($token) === '' || ApiToken::isExpired($token)) {
            return false;
        }

        try {
            $db   = \Config\Database::connect();
            $user = $db->table('gen_usuarios u')
                ->select('u.*, g.gru_nombre')
                ->join('gen_gruposdeusuarios g', 'g.gru_id = u.usu_grupo', 'inner')
                ->where('u.usu_token', ApiToken::fingerprint($token))
                ->where('u.usu_activo', 'S')
                ->get()
                ->getRowArray();

            if ($user !== null) {
                $this->apiUser    = $user;
                $this->userRecord = $user;
                return true;
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // Métodos de Retrocompatibilidad (Legacy API)
    // -------------------------------------------------------------------------

    /**
     * {@inheritDoc}
     */
    public function isLoggedIn(): bool
    {
        return $this->checkLogin();
    }

    /**
     * {@inheritDoc}
     */
    public function id(): ?int
    {
        return $this->getUserId();
    }

    /**
     * {@inheritDoc}
     */
    public function name(): ?string
    {
        return $this->getUserName();
    }

    /**
     * {@inheritDoc}
     */
    public function getField(string $field): mixed
    {
        $id = $this->getUserId();
        if ($id === null) {
            return '';
        }

        if ($this->userRecord === null) {
            try {
                $db               = \Config\Database::connect();
                $this->userRecord = $db->table('gen_usuarios u')
                    ->select('u.*, g.gru_nombre')
                    ->join('gen_gruposdeusuarios g', 'g.gru_id = u.usu_grupo', 'left')
                    ->where('u.usu_id', $id)
                    ->get()
                    ->getRowArray() ?: [];
            } catch (\Throwable) {
                $this->userRecord = [];
            }
        }

        return $this->userRecord[$field] ?? '';
    }

    /**
     * {@inheritDoc}
     */
    public function checkUserInGroup(string|array $grupos): void
    {
        if (!$this->checkLogin()) {
            if ($this->session !== null) {
                try {
                    $this->session->set('bef_uri', current_url());
                } catch (\Throwable) {
                }
            }
            redirectAndDie('admin/login', 302);
        }

        $groupName    = mb_strtolower(trim((string) $this->getField('gru_nombre')));
        $targetGroups = array_map(
            static fn($g) => mb_strtolower(trim((string) $g)),
            (array) $grupos
        );

        if (!in_array($groupName, $targetGroups, true)) {
            redirectAndDie('admin/index', 403);
        }
    }

    /**
     * Extrae el token Bearer del header Authorization del request entrante.
     */
    protected function extractBearerToken(): string
    {
        $header = trim(request()->getHeaderLine('Authorization'));
        if (preg_match('/^Bearer\s+(\S+)$/i', $header, $matches)) {
            return $matches[1];
        }

        return $header;
    }
}
