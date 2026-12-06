<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Mcp\DatasetGateway;
use Ragnos\Mcp\McpAuth;
use Ragnos\Mcp\McpRuntime;
use Ragnos\Mcp\McpServer;
use Ragnos\Mcp\ShieldMcpAuth;

/**
 * Servidor MCP por stdio para asistentes de IA (Claude, Cursor, Copilot...):
 *
 *   php spark ragnos:mcp --no-header --user=admin [--write] [--dev]
 *
 * Expone los datasets registrados para OpenAPI con los permisos del usuario.
 * Solo lectura salvo --write. --no-header es necesario: stdout es el canal
 * del protocolo y no debe llevar el encabezado de spark.
 */
class Mcp extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:mcp';
    protected $description = 'Servidor MCP (stdio) para asistentes de IA / MCP server (stdio) for AI assistants.';
    protected $usage       = 'ragnos:mcp --no-header --user=<login> [--write] [--dev]';
    protected $options     = [
        '--user'      => 'Usuario con el que se ejecuta (sus permisos y filtros): login nativo, o username/correo de Shield. También RAGNOS_MCP_USER.',
        '--write'     => 'Permite guardar y borrar registros (por omisión, solo lectura).',
        '--dev'       => 'Agrega herramientas de desarrollo: tablas, columnas y propuesta de dataset.',
        '--no-header' => 'Obligatoria: sin el encabezado de spark en stdout.',
    ];

    public function run(array $params)
    {
        // stdout es del protocolo: errores y avisos de PHP, a stderr.
        ini_set('display_errors', 'stderr');

        $login = $this->optionValue('user') ?? (getenv('RAGNOS_MCP_USER') ?: null);
        if ($login === null) {
            return $this->fail('Falta --user=<login>: el servidor corre con los permisos de un usuario de Ragnos.');
        }
        // El mismo driver que la web (Services::Admin_aut): Shield si está
        // configurado e instalado; si no, la autenticación nativa.
        $driver = \Ragnos\Auth\Drivers\ShieldAuthDriver::isActive() ? 'shield' : 'native';
        if ($driver === 'native' && (config('RagnosConfig')->authDriver ?? 'native') === 'shield') {
            fwrite(STDERR, "[ragnos:mcp] authDriver = shield, pero CodeIgniter Shield no está instalado: uso la autenticación nativa, como la web.\n");
        }

        helper(['Ragnos\Helpers\utiles_helper', 'Ragnos\Helpers\ragnos_helper']);
        try {
            $auth = $driver === 'shield' ? ShieldMcpAuth::forLogin($login) : McpAuth::forLogin($login);
        } catch (\Throwable $e) {
            return $this->fail('No pude conectar con la base de datos: ' . $e->getMessage());
        }
        if ($auth === null) {
            return $this->fail($driver === 'shield'
                ? "El usuario '{$login}' no existe en Shield, está suspendido o no ha activado su cuenta."
                : "El usuario '{$login}' no existe o está inactivo.");
        }

        $entries = \App\Libraries\DemoData::filterOpenApiEntries(config('RagnosConfig')->Ragnos_openapi_controllers ?? []);
        $write   = $this->hasFlag('write');
        $dev     = $this->hasFlag('dev');
        $server  = new McpServer(new DatasetGateway($entries, $auth), $write, $dev);

        fwrite(STDERR, sprintf(
            "[ragnos:mcp] usuario %s (%s), %s%s, %d datasets\n",
            $auth->login(),
            $auth->group(),
            $write ? 'lectura y escritura' : 'solo lectura',
            $dev ? ', herramientas de desarrollo' : '',
            count($entries),
        ));

        McpRuntime::activate();
        try {
            $server->serve(STDIN, STDOUT);
        } finally {
            McpRuntime::activate(false);
        }

        return EXIT_SUCCESS;
    }

    private function fail(string $message): int
    {
        fwrite(STDERR, "[ragnos:mcp] {$message}\n");

        return EXIT_ERROR;
    }

    private function optionValue(string $name): ?string
    {
        foreach ($_SERVER['argv'] ?? [] as $arg) {
            if (preg_match('/^--?' . preg_quote($name, '/') . '=(.*)$/u', (string) $arg, $m)) {
                return trim($m[1], " \"'");
            }
        }
        $value = CLI::getOption($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function hasFlag(string $name): bool
    {
        return array_key_exists($name, CLI::getOptions()) || in_array('--' . $name, $_SERVER['argv'] ?? [], true);
    }
}
