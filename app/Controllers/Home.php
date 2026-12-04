<?php

namespace App\Controllers;

use CodeIgniter\HTTP\RedirectResponse;

class Home extends BaseController
{
    /**
     * La vista de bienvenida de CodeIgniter no existe en Ragnos:
     * /home redirige al panel principal.
     */
    public function index(): RedirectResponse
    {
        return redirect()->to(site_url('admin/index'));
    }
}
