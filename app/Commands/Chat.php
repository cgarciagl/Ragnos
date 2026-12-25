<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Auth\Drivers\ShieldAuthDriver;
use Ragnos\Chat\ChatAccess;
use Ragnos\Chat\ChatConfig;
use Ragnos\Chat\ChatException;
use Ragnos\Chat\ChatLog;
use Ragnos\Chat\ChatRunner;
use Ragnos\Mcp\McpAuth;
use Ragnos\Mcp\ShieldMcpAuth;

/**
 * Revisa y prueba el chat integrado sin abrir el navegador:
 *
 *   php spark ragnos:chat                                    configuración y uso del mes
 *   php spark ragnos:chat --user=admin "¿Cuántos clientes hay?"   una pregunta de verdad
 *
 * La pregunta se hace con los permisos de ese usuario, cuenta en sus límites y
 * muestra las consultas y los tokens que gastó. Funciona aunque $chatEnabled
 * siga en false: así se prueba antes de encenderlo.
 */
class Chat extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:chat';
    protected $description = 'Revisa y prueba el chat con IA integrado / Checks and tests the built-in AI chat.';
    protected $usage       = 'ragnos:chat [--user=<login> "<pregunta>"]';
    protected $arguments   = ['pregunta' => 'Pregunta que se le hace al chat (requiere --user).'];
    protected $options     = ['--user' => 'Usuario con cuyos permisos se pregunta.'];

    public function run(array $params)
    {
        $config   = new ChatConfig();
        $entries  = ChatAccess::registered();
        $problems = $config->problems($entries);

        CLI::write(lang('Chat.cli_provider', [$config->provider(), $config->model() ?: '-', $config->baseUrl()]));
        CLI::write(lang('Chat.cli_enabled', [lang($config->enabled() ? 'Chat.cli_on' : 'Chat.cli_off')]));
        CLI::write(lang('Chat.cli_datasets', [implode(', ', array_map(ChatConfig::entryId(...), $config->datasets($entries))) ?: '-']));
        foreach ($problems as $problem) {
            CLI::error(lang("Chat.problem_{$problem}"));
        }

        $log = new ChatLog($config);
        try {
            $usage = $log->monthUsage();
            CLI::write(lang('Chat.cli_usage', [$usage['questions'], $usage['users'], number_format($usage['in']), number_format($usage['out'])]));
        } catch (\Throwable) {
            CLI::error(lang('Chat.problem_table'));

            return EXIT_ERROR;
        }
        if ($problems !== []) {
            return EXIT_ERROR;
        }

        [$login, $question] = $this->input($params);
        if ($question === '') {
            return EXIT_SUCCESS;
        }
        if ($login === '') {
            CLI::error(lang('Chat.cli_no_user'));

            return EXIT_ERROR;
        }

        return $this->ask($config, $entries, $log, $login, $question);
    }

    /** @param list<array<string, mixed>> $entries */
    private function ask(ChatConfig $config, array $entries, ChatLog $log, string $login, string $question): int
    {
        helper(['Ragnos\Helpers\utiles_helper', 'Ragnos\Helpers\ragnos_helper']);
        $user = ShieldAuthDriver::isActive() ? ShieldMcpAuth::forLogin($login) : McpAuth::forLogin($login);
        if ($user === null) {
            CLI::error(lang('Chat.cli_bad_user', [$login]));

            return EXIT_ERROR;
        }

        $start = microtime(true);
        try {
            $answer = (new ChatRunner($config, $entries, $user, null, $log))->run($question, [], static function (string $title): void {
                CLI::write(lang('Chat.step', [$title]), 'dark_gray');
            });
        } catch (ChatException $e) {
            CLI::error(lang("Chat.error_{$e->reason}"));
            CLI::write($e->getMessage(), 'dark_gray');

            return EXIT_ERROR;
        }

        CLI::newLine();
        CLI::write($answer->text);
        CLI::newLine();
        if ($answer->sources === []) {
            CLI::write(lang('Chat.unsourced'), 'yellow');
        }
        foreach ($answer->queries as $query) {
            CLI::write(($query['error'] ? '✗ ' : '· ') . $query['tool'] . ' ' . json_encode($query['args'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'dark_gray');
        }
        CLI::write(lang('Chat.cli_cost', [number_format($answer->tokensIn), number_format($answer->tokensOut), $answer->calls, number_format(microtime(true) - $start, 1)]), 'dark_gray');

        return EXIT_SUCCESS;
    }

    /**
     * Spark no junta las palabras de un argumento con comillas ni entiende
     * --user=valor en todas las versiones: se leen de la línea de comandos.
     *
     * @param array<int|string, string|null> $params
     *
     * @return array{0: string, 1: string} login y pregunta
     */
    private function input(array $params): array
    {
        $login = is_string($params['user'] ?? null) ? $params['user'] : '';
        $words = [];
        $skip  = false;
        foreach (array_slice($_SERVER['argv'] ?? [], 2) as $arg) {
            if (preg_match('/^--?user=(.*)$/su', (string) $arg, $m) === 1) {
                $login = $m[1];
            } elseif (preg_match('/^--?user$/', (string) $arg) === 1) {
                $skip = true;
            } elseif ($skip) {
                $login = (string) $arg;
                $skip  = false;
            } elseif (!str_starts_with((string) $arg, '--')) {
                $words[] = (string) $arg;
            }
        }

        return [trim($login), trim(implode(' ', $words))];
    }
}
