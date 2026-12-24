<?php

namespace Ragnos\Controllers;

use Ragnos\Controllers\RController;

class RProcessController extends RController
{
    public $requireConfirmation = false;
    public $confirmationMessage = null;

    public function __construct()
    {
        helper(['Ragnos\Helpers\process_helper']);
    }

    /**
     * start() responde a un EventSource, que siempre es GET y no puede llevar
     * token CSRF. Para que un enlace o una imagen en otro sitio no lance el
     * proceso con la sesión del usuario, se rechaza lo que el navegador marca
     * como venido de fuera (Sec-Fetch-Site; solo lo envía por HTTPS o localhost).
     */
    public function initController(
        \CodeIgniter\HTTP\RequestInterface $request,
        \CodeIgniter\HTTP\ResponseInterface $response,
        \Psr\Log\LoggerInterface $logger
    ) {
        parent::initController($request, $response, $logger);

        $method = $this->routedMethod();
        if ($method !== null && strcasecmp($method, 'showProgress') !== 0
            && in_array(strtolower($request->getHeaderLine('Sec-Fetch-Site')), ['cross-site', 'same-site'], true)) {
            $this->denyForbidden();
        }
    }

    public function start()
    {

    }

    public function showProgress()
    {
        $nombre = get_class($this);
        $nombre = str_replace('App\Controllers\\', '', $nombre);
        // Procesos en subcarpetas (App\Controllers\Tienda\Proceso) → Tienda/Proceso.
        // Con el nombre exacto de la clase: en minúsculas, en Linux no se
        // encontraría una clase con dos mayúsculas y la barra se quedaría en 0 %.
        $nombre = str_replace('\\', '/', $nombre);
        $url    = $nombre . '/start';

        $confirmMsg = $this->confirmationMessage ?? lang('Ragnos.Ragnos_confirm_process_msg');

        return view('Ragnos\Views\process\progress', [
            'url'                 => $url,
            'requireConfirmation' => $this->requireConfirmation,
            'confirmationMessage' => $confirmMsg
        ]);
    }
}