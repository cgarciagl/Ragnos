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