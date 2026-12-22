<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RProcessController;

class Proceso extends RProcessController
{
    public $requireConfirmation = true;
    public $confirmationMessage = '';

    public function __construct()
    {
        parent::__construct();
        $this->confirmationMessage = lang('Demo.process_confirm');
        // Los procesos modifican datos: solo usuarios con sesión iniciada.
        $this->checkLogin();
    }

    public function start()
    {
        processStart(lang('Demo.process_title'));
        $numberOfItems = 100;
        for ($i = 1; $i <= $numberOfItems; $i++) {
            setProgressOf($i, $numberOfItems);
            setProgressText(lang('Demo.process_progress', [$i, $numberOfItems]));
            usleep(150000);
        }

        endProcess([
            'message'        => lang('Demo.process_done'),
            'itemsProcessed' => $numberOfItems
        ]);
    }
}