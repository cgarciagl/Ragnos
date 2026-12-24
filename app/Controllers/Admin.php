<?php

namespace App\Controllers;

use App\Libraries\Passwords;
use Ragnos\Auth\ApiToken;
use Ragnos\Auth\Drivers\NativeAuthDriver;
use Ragnos\Auth\Drivers\ShieldAuthDriver;
use Ragnos\Auth\LoginThrottle;
use Ragnos\Auth\PermissionStore;
use Ragnos\Auth\Totp;
use Ragnos\Auth\TwoFactor;
use Ragnos\Controllers\BaseController;


class Admin extends BaseController
{

    function __construct()
    {
        helper(['form', 'Ragnos\Helpers\ragnos_helper']);
    }

    public function index()
    {
        //cargar el helper utiles
        helper('Ragnos\Helpers\ragnos_helper');
        $this->checkLogin();

        // Sin la demo Classicmodels, el panel de la tienda no tiene datos que
        // mostrar: se presenta el panel de inicio genérico del sistema.
        if (! \App\Libraries\DemoData::isInstalled()) {
            $auth        = service('Admin_aut');
            $adminGroups = $auth instanceof ShieldAuthDriver ? PermissionStore::shieldAdminGroups() : ['administrador'];
            $resumen = new \App\Models\SystemSummary();

            return view('admin/inicio', [
                'contadores'      => $resumen->counters(),
                'actividad'       => $resumen->recentActivity(),
                'esAdministrador' => array_filter($adminGroups, static fn ($g) => $auth->isUserInGroup($g)) !== [],
                'aviso'           => session()->getFlashdata('warning'),
            ]);
        }

        $model                                            = new \App\Models\Dashboard();
        $data['ventasultimos12meses']                     = $model->ventasultimos12meses();
        $data['estadosDeCuenta']                          = $model->estadosDeCuenta();
        $data['ventasporlinea']                           = $model->ventasporlinea();
        $data['empleadosConMasVentasEnElUltimoTrimestre'] = $model->empleadosConMasVentasEnElUltimoTrimestre();
        $data['productosConMenorRotacion']                = $model->productosConMenorRotacion();
        $data['margenDeGananciaPorLinea']                 = $model->margenDeGananciaPorLinea();
        $data['datosinfobox']                             = $model->datosAtomicosDashboard();
        return view('admin/dashboard', $data);
    }

    public function ventasPorPais()
    {
        $this->checkLogin();
        $model               = new \App\Models\Dashboard();
        $data['mapa_ventas'] = $model->ventasPorPais();
        return view('admin/ventas_por_pais', $data);
    }

    public function perfil()
    {
        $this->checkLogin();

        $auth = service('Admin_aut');
        $id   = (int) $auth->id();
        $db   = db_connect();

        // Con Shield la cuenta no está en gen_usuarios: el mismo id sería otra persona.
        $usuario = $auth instanceof ShieldAuthDriver
            ? $auth->profile()
            : $db->table('gen_usuarios u')
                ->select('u.usu_id, u.usu_login, u.usu_nombre, u.usu_activo, u.usu_avatar, g.gru_nombre')
                ->join('gen_gruposdeusuarios g', 'g.gru_id = u.usu_grupo', 'left')
                ->where('u.usu_id', $id)
                ->get()->getFirstRow('array') ?? [];

        $actividad = $db->table('gen_audit_logs')
            ->where('user_id', $id)
            ->orderBy('id', 'DESC')
            ->limit(10)
            ->get()->getResultArray();

        $estadisticas = [
            'total'   => $db->table('gen_audit_logs')->where('user_id', $id)->countAllResults(),
            'mes'     => $db->table('gen_audit_logs')->where('user_id', $id)
                ->where('created_at >=', date('Y-m-d H:i:s', strtotime('-30 days')))->countAllResults(),
            'ultimo'  => $actividad[0]['created_at'] ?? null,
        ];

        $twoFactor = new TwoFactor($db);

        return view('admin/perfil', [
            'usuario'      => $usuario,
            'actividad'    => $actividad,
            'estadisticas' => $estadisticas,
            'tfa'          => [
                'available' => $twoFactor->isAvailable(),
                'enabled'   => $twoFactor->isEnabled($id),
                'required'  => TwoFactor::isRequiredForGroup((string) ($usuario['gru_nombre'] ?? '')),
                'recovery'  => $twoFactor->isEnabled($id) ? $twoFactor->remainingRecoveryCodes($id) : 0,
            ],
        ]);
    }

    public function login()
    {
        // Con CodeIgniter Shield, las cuentas y el inicio de sesión son los suyos.
        $auth = service('Admin_aut');
        if ($auth instanceof ShieldAuthDriver) {
            if (isApiCall()) {
                return $this->response->setStatusCode(400)->setJSON([
                    'status'  => 'error',
                    'message' => lang('Admin.shield_api_login'),
                ]);
            }

            return redirect()->to($auth->loginUrl());
        }

        $validation = \Config\Services::validation();
        $token      = '';

        if (!$this->request->is('post') && !isApiCall()) {
            return view('admin/login', [
                'errors' => [],
            ]);
        }

        $needsCode = false;
        $token     = '';
        $throttle  = new LoginThrottle();
        $validation->setRule('usuario', lang('Admin.username_label'), 'required');
        $validation->setRule(
            'pword',
            lang('Admin.password_label'),
            [
                'required',
                function ($value, $data, &$error, $field) use (&$needsCode, &$token, $throttle) {
                    $request  = request();
                    $session  = session();
                    $usuario  = strtoupper((string) getInputValue('usuario'));
                    $password = (string) getInputValue('pword');
                    $db       = db_connect();
                    $query    = $db->table('gen_usuarios')
                        ->select('usu_id, usu_nombre, usu_pword, gru_nombre')
                        ->join('gen_gruposdeusuarios', 'usu_grupo=gru_id', 'inner')
                        // UPPER(): en MySQL la comparación ya ignora mayúsculas, pero en
                        // PostgreSQL y SQLite no, y un login guardado como "ana" no
                        // coincidía nunca con "ANA".
                        ->where('UPPER(usu_login) = ' . $db->escape($usuario), null, false)
                        ->where('usu_activo', 'S')
                        ->get();
                    $cuenta = $query->getFirstRow('array');

                    // Freno a los intentos masivos. Se cuenta por el id de la cuenta y no por
                    // lo escrito: MySQL encuentra a "admin" también como "ádmin" o "admin ",
                    // y cada variante daría intentos nuevos. Un usuario que no existe se
                    // cuenta igual, para no revelar cuáles existen.
                    $ip    = $request->getIPAddress();
                    $quien = $cuenta === null ? $usuario : '#' . $cuenta['usu_id'];
                    if (! $throttle->attempt($quien, $ip)) {
                        $error = lang('Admin.login_locked', [$throttle->retryMinutes()]);
                        return false;
                    }

                    if ($cuenta === null) {
                        // Tarda lo mismo que con un usuario que sí existe.
                        Passwords::verify($password, Passwords::UNUSABLE);
                    }
                    if ($cuenta === null || ! Passwords::verify($password, (string) $cuenta['usu_pword'])) {
                        $error = lang('Admin.login_invalid');
                        return false;
                    }
                    $throttle->succeeded($quien, $ip);

                    // Migra en silencio los hashes antiguos (md5) a password_hash().
                    if (Passwords::needsRehash((string) $cuenta['usu_pword']) && Passwords::storageSupportsModernHashes()) {
                        $db->table('gen_usuarios')->update(['usu_pword' => Passwords::hash($password)], ['usu_id' => $cuenta['usu_id']]);
                    }

                    // Verificación en dos pasos: la contraseña sola no basta.
                    $twoFactor = new TwoFactor($db);
                    if ($twoFactor->isEnabled((int) $cuenta['usu_id'])) {
                        if (isApiCall()) {
                            // La API pide el código en el mismo login (campo "codigo").
                            $codigo = (string) (getInputValue('codigo') ?? '');
                            if ($codigo === '' || ! $twoFactor->verify((int) $cuenta['usu_id'], $codigo)) {
                                $error = lang($twoFactor->isLocked((int) $cuenta['usu_id']) ? 'Admin.tfa_locked' : 'Admin.tfa_code_required');
                                return false;
                            }
                        } else {
                            $session->regenerate();
                            $session->remove(['usu_id', 'usu_nombre', 'gru_nombre', 'usu_token']);
                            $session->set('tfa_pending', ['id' => (int) $cuenta['usu_id'], 'at' => time(), 'tries' => 0]);
                            $needsCode = true;
                            return true;
                        }
                    }

                    // Grupo que exige la verificación en dos pasos y el usuario aún no
                    // la activa: en la web solo puede entrar a su perfil a activarla
                    // (tfa_enroll); por la API no hay perfil, así que no hay token.
                    if (isApiCall() && $twoFactor->isAvailable() && TwoFactor::isRequiredForGroup((string) $cuenta['gru_nombre'])
                        && ! $twoFactor->isEnabled((int) $cuenta['usu_id'])) {
                        $error = lang('Admin.tfa_api_enroll_required');
                        return false;
                    }

                    $token = $this->completeLogin($cuenta);

                    return true;
                },
            ]
        );

        if (!$validation->withRequest($this->request)->run()) {

            if ($throttle->retryAfter() > 0) {
                $this->response->setStatusCode(429)->setHeader('Retry-After', (string) $throttle->retryAfter());
            }

            if (isApiCall()) {
                return $this->response->setStatusCode($throttle->retryAfter() > 0 ? 429 : 400)->setJSON([
                    'status'  => 'error',
                    'message' => 'Validation failed',
                    'errors'  => $validation->getErrors(),
                ]);
            }

            return view('admin/login', [
                'errors' => $validation->getErrors(),
            ]);
        } else {
            if (isApiCall()) {
                $expiresAt = ApiToken::expiresAt($token);

                return $this->response->setStatusCode(200)->setJSON([
                    'status'     => 'success',
                    'message'    => 'Login successful',
                    'token'      => $token,
                    'expires_at' => $expiresAt === null ? null : date(DATE_ATOM, $expiresAt),
                    'user_id'    => sessionValue('usu_id'),
                    'user_name'  => sessionValue('usu_nombre'),
                    'user_group' => sessionValue('gru_nombre'),
                ]);
            }

            if ($needsCode) {
                return redirect()->to('admin/verificar');
            }

            return $this->redirectAfterLogin();
        }
    }

    /**
     * Abre la sesión de un usuario ya autenticado (contraseña y, si la
     * tiene, código de verificación).
     *
     * @param array{usu_id: int|string, usu_nombre: string, gru_nombre: string} $cuenta
     *
     * @return string token de la API recién emitido
     */
    private function completeLogin(array $cuenta): string
    {
        $session = session();
        $db      = db_connect();

        // Nuevo identificador de sesión al autenticarse (evita la fijación de sesión).
        $session->regenerate();
        $session->remove(['tfa_pending', 'usu_token']);
        $session->set('usu_id', $cuenta['usu_id']);
        $session->set('usu_nombre', $cuenta['usu_nombre']);
        $session->set('gru_nombre', $cuenta['gru_nombre']);
        // Cada inicio de sesión renueva el token de la API. No se deja en la
        // sesión: solo lo recibe el cliente de la API, en la respuesta del login.
        $token = ApiToken::issue((int) $cuenta['usu_id']);

        // Si la contraseña cambia, esta sesión deja de valer.
        $stored = $db->table('gen_usuarios')->select('usu_pword')->where('usu_id', $cuenta['usu_id'])->get()->getFirstRow('array');
        $session->set(NativeAuthDriver::SESSION_SEAL, NativeAuthDriver::passwordSeal((string) ($stored['usu_pword'] ?? '')));

        // Grupo que exige verificación en dos pasos y el usuario aún no la activa:
        // BaseController::checkLogin() lo manda a su perfil hasta que lo haga.
        $twoFactor = new TwoFactor($db);
        if ($twoFactor->isAvailable() && TwoFactor::isRequiredForGroup((string) $cuenta['gru_nombre'])
            && ! $twoFactor->isEnabled((int) $cuenta['usu_id'])) {
            $session->set('tfa_enroll', true);
        } else {
            $session->remove('tfa_enroll');
        }

        return $token;
    }

    private function redirectAfterLogin()
    {
        if (session()->get('tfa_enroll')) {
            return redirect()->to('admin/perfil');
        }

        $defaultRoute     = 'admin/index';
        $sessionBeforeUri = sessionValue('bef_uri', $defaultRoute);
        $restrictedPaths  = ['getFormData', 'getAjaxGridData'];

        foreach ($restrictedPaths as $path) {
            if (strpos($sessionBeforeUri, $path) !== false) {
                $sessionBeforeUri = $defaultRoute;
                break;
            }
        }

        return redirect()->to($sessionBeforeUri);
    }

    public function busqueda()
    {
        checkAjaxRequest();
        $this->checkLogin();

        $valorabuscar = getInputValue('valorabuscar');
        $ruta         = getInputValue('ruta');
        $params       = getInputValue('params');
        $pparams      = [
            'valorabuscar' => $valorabuscar,
            'ruta'         => $ruta,
            'params'       => $params,
        ];
        return view('admin/busqueda', $pparams);
    }

    public function logout()
    {
        service('Admin_aut')->logout();
        return redirect()->to('admin/login');
    }


    /**
     * Datos de la sesión actual para Ragnos.Http.getSession() (utiles.js).
     * Requiere una sesión iniciada.
     */
    public function sess()
    {
        checkAjaxRequest();
        $this->checkLogin();

        // El token de la API no se expone al JavaScript del navegador.
        $datos = session()->get();
        unset($datos['usu_token'], $datos[NativeAuthDriver::SESSION_SEAL]);

        return $this->response->setStatusCode(200)->setJSON($datos);
    }

    /**
     * Cambio de la contraseña propia. Exige la contraseña actual; aplica
     * también al superusuario (id 1), que no puede editarse desde Usuarios.
     */
    public function cambiar_password()
    {
        checkAjaxRequest();
        $this->checkLogin();

        $id     = service('Admin_aut')->id();
        $actual = (string) getInputValue('actual');
        $nueva  = (string) getInputValue('password');

        if (mb_strlen($nueva) < 8) {
            returnAsJSON(['result' => 'error', 'errors' => ['password' => lang('Admin.pw_min_length')]]);
        }

        $auth = service('Admin_aut');
        if ($auth instanceof ShieldAuthDriver) {
            $errors = $auth->changePassword($actual, $nueva);
            returnAsJSON($errors === [] ? ['result' => 'ok'] : ['result' => 'error', 'errors' => $errors]);
        }

        $db     = db_connect();
        $cuenta = $db->table('gen_usuarios')->select('usu_pword')->where('usu_id', $id)->get()->getFirstRow('array');

        $this->checkCurrentPassword((int) $id, $actual, $cuenta['usu_pword'] ?? null, lang('Admin.pw_wrong_current'));

        if (! Passwords::storageSupportsModernHashes()) {
            returnAsJSON(['result' => 'error', 'errors' => ['password' => lang('Admin.pw_migrate')]]);
        }

        // Se cierran las demás sesiones de la cuenta y se anula el token de la API;
        // esta sesión sigue.
        $hash = Passwords::hash($nueva);
        $db->table('gen_usuarios')
            ->where('usu_id', $id)
            ->update(['usu_pword' => $hash, 'usu_token' => null]);
        session()->remove('usu_token');
        session()->set(NativeAuthDriver::SESSION_SEAL, NativeAuthDriver::passwordSeal($hash));

        returnAsJSON(['result' => 'ok']);
    }

    /**
     * Contraseña actual de quien ya tiene la sesión abierta, con el mismo freno
     * del login: una sesión ajena abierta no debe servir para adivinarla.
     * Termina la petición con el error si no es correcta.
     */
    private function checkCurrentPassword(int $id, string $plain, ?string $stored, string $wrongMessage): void
    {
        $throttle = new LoginThrottle();
        $account  = "sesion #{$id}"; // aparte del login: equivocarse aquí no bloquea la entrada
        $ip       = $this->request->getIPAddress();

        if (! $throttle->attempt($account, $ip)) {
            returnAsJSON(['result' => 'error', 'errors' => ['actual' => lang('Admin.login_locked', [$throttle->retryMinutes()])]]);
        }
        if ($stored === null || ! Passwords::verify($plain, $stored)) {
            returnAsJSON(['result' => 'error', 'errors' => ['actual' => $wrongMessage]]);
        }
        $throttle->succeeded($account, $ip);
    }

    // ── Verificación en dos pasos ───────────────────────────────────────

    /**
     * Segundo paso del login web: el código de la app autenticadora o un
     * código de respaldo. La contraseña ya se comprobó (session tfa_pending).
     */
    public function verificar()
    {
        $session = session();
        $pending = $session->get('tfa_pending');
        if (! is_array($pending) || time() - (int) $pending['at'] > 300) {
            $session->remove('tfa_pending');

            return redirect()->to('admin/login');
        }

        if (! $this->request->is('post')) {
            return view('admin/verificar', ['error' => null]);
        }

        $pending['tries'] = (int) $pending['tries'] + 1;
        $session->set('tfa_pending', $pending);
        if ($pending['tries'] > 5) {
            $session->remove('tfa_pending');

            return redirect()->to('admin/login');
        }

        $twoFactor = new TwoFactor();
        if (! $twoFactor->verify((int) $pending['id'], (string) getInputValue('codigo'))) {
            return view('admin/verificar', ['error' => lang($twoFactor->isLocked((int) $pending['id']) ? 'Admin.tfa_locked' : 'Admin.tfa_code_invalid')]);
        }

        $cuenta = db_connect()->table('gen_usuarios')
            ->select('usu_id, usu_nombre, gru_nombre')
            ->join('gen_gruposdeusuarios', 'usu_grupo=gru_id', 'inner')
            ->where('usu_id', (int) $pending['id'])
            ->where('usu_activo', 'S')
            ->get()->getFirstRow('array');
        if ($cuenta === null) {
            $session->remove('tfa_pending');

            return redirect()->to('admin/login');
        }

        $this->completeLogin($cuenta);

        return $this->redirectAfterLogin();
    }

    /** Paso 1 de la activación: secreto nuevo (en la sesión) y su URI otpauth. */
    public function tfa_iniciar()
    {
        checkAjaxRequest();
        $this->checkLogin();

        $twoFactor = new TwoFactor();
        if (! $twoFactor->isAvailable()) {
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang(TwoFactor::shieldActive() ? 'Admin.tfa_shield' : 'Admin.tfa_migrate')]]);
        }
        // Ya activa: cambiar el secreto exigiría primero desactivarla (contraseña
        // y código). Si no, quien tuviera la sesión abierta la reemplazaría por
        // la de su propio teléfono sin saber ni la contraseña ni un código.
        if ($twoFactor->isEnabled((int) service('Admin_aut')->id())) {
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang('Admin.tfa_already_enabled')]]);
        }

        $secret = Totp::generateSecret();
        session()->set('tfa_setup', $secret);
        $issuer  = (string) (config('RagnosConfig')->Ragnos_application_title ?? 'Ragnos');
        $account = strtolower((string) (db_connect()->table('gen_usuarios')->select('usu_login')
            ->where('usu_id', (int) service('Admin_aut')->id())->get()->getRowArray()['usu_login'] ?? 'usuario'));

        returnAsJSON(['result' => 'ok', 'secret' => $secret, 'uri' => Totp::provisioningUri($secret, $account, $issuer)]);
    }

    /** Paso 2: el usuario confirma con un código; se guardan secreto y códigos de respaldo. */
    public function tfa_confirmar()
    {
        checkAjaxRequest();
        $this->checkLogin();

        $secret = (string) session()->get('tfa_setup');
        if ($secret === '') {
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang('Admin.tfa_setup_expired')]]);
        }

        $twoFactor = new TwoFactor();
        if ($twoFactor->isEnabled((int) service('Admin_aut')->id())) {
            session()->remove('tfa_setup');
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang('Admin.tfa_already_enabled')]]);
        }

        $codes = $twoFactor->enable((int) service('Admin_aut')->id(), $secret, (string) getInputValue('codigo'));
        if ($codes === null) {
            returnAsJSON(['result' => 'error', 'errors' => ['codigo' => lang('Admin.tfa_code_invalid')]]);
        }

        session()->remove(['tfa_setup', 'tfa_enroll']);
        returnAsJSON(['result' => 'ok', 'recovery' => $codes]);
    }

    /** Desactivar: exige la contraseña y un código vigente. No aplica si el grupo la exige. */
    public function tfa_desactivar()
    {
        checkAjaxRequest();
        $this->checkLogin();

        if (! (new TwoFactor())->isAvailable()) {
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang(TwoFactor::shieldActive() ? 'Admin.tfa_shield' : 'Admin.tfa_migrate')]]);
        }

        $id = (int) service('Admin_aut')->id();
        if (TwoFactor::isRequiredForGroup((string) session()->get('gru_nombre'))) {
            returnAsJSON(['result' => 'error', 'errors' => ['general_error' => lang('Admin.tfa_required_by_group')]]);
        }

        $cuenta = db_connect()->table('gen_usuarios')->select('usu_pword')->where('usu_id', $id)->get()->getFirstRow('array');
        $this->checkCurrentPassword($id, (string) getInputValue('actual'), $cuenta['usu_pword'] ?? null, lang('Admin.tfa_wrong_password'));

        $twoFactor = new TwoFactor();
        if (! $twoFactor->verify($id, (string) getInputValue('codigo'))) {
            returnAsJSON(['result' => 'error', 'errors' => ['codigo' => lang('Admin.tfa_code_invalid')]]);
        }

        $twoFactor->disable($id);
        returnAsJSON(['result' => 'ok']);
    }

}
