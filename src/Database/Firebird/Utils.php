<?php

namespace Ragnos\Database\Firebird;

use CodeIgniter\Database\BaseUtils;
use CodeIgniter\Database\Exceptions\DatabaseException;

/** Utilidades de base de datos para Firebird (sin respaldo: use gbak). */
class Utils extends BaseUtils
{
    protected $listDatabases = false;

    protected $optimizeTable = false;

    public function _backup(?array $prefs = null)
    {
        throw new DatabaseException('Firebird: use gbak para respaldar la base.');
    }
}
