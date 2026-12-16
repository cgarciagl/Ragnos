<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Ragnos\Doctor\Doctor as RagnosDoctor;
use Ragnos\Doctor\DoctorResult;

/**
 * Revisa la instalación (PHP, .env, base de datos, permisos, seguridad) y
 * explica cada problema con una sugerencia. Sale con código 1 si hay errores,
 * útil en CI y en scripts de despliegue.
 */
class Doctor extends BaseCommand
{
    protected $group       = 'Ragnos';
    protected $name        = 'ragnos:doctor';
    protected $description = 'Revisa que la instalación de Ragnos esté lista / Checks that the Ragnos installation is ready.';
    protected $usage       = 'ragnos:doctor [options]';
    protected $options     = [
        '--lang' => 'Idioma de los mensajes: es, en o pt (por omisión, el de app/Config/App.php)',
        '--json' => 'Salida en JSON (para CI) / JSON output',
    ];

    public function run(array $params)
    {
        $lang = CLI::getOption('lang');
        // CodeIgniter lee "--lang en"; aceptamos también "--lang=en".
        foreach ($_SERVER['argv'] ?? [] as $arg) {
            if (preg_match('/^--lang=(\w+)$/', (string) $arg, $m)) {
                $lang = $m[1];
            }
        }
        if (is_string($lang) && in_array($lang, ['es', 'en', 'pt'], true)) {
            service('language')->setLocale($lang);
        }

        $results = (new RagnosDoctor())->run();
        $counts  = [DoctorResult::OK => 0, DoctorResult::WARN => 0, DoctorResult::FAIL => 0];
        foreach ($results as $result) {
            $counts[$result->status]++;
        }

        if (CLI::getOption('json') !== null) {
            CLI::write(json_encode([
                'ok'      => $counts[DoctorResult::FAIL] === 0,
                'results' => array_map(static fn (DoctorResult $r) => $r->toArray(), $results),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $counts[DoctorResult::FAIL] === 0 ? EXIT_SUCCESS : EXIT_ERROR;
        }

        CLI::write(lang('Doctor.title'), 'light_cyan');
        CLI::newLine();

        $icons = [
            DoctorResult::OK   => ['✔', 'green'],
            DoctorResult::WARN => ['⚠', 'yellow'],
            DoctorResult::FAIL => ['✘', 'red'],
        ];
        foreach ($results as $result) {
            [$icon, $color] = $icons[$result->status];
            CLI::write(CLI::color(" {$icon} ", $color) . $result->message);
            if ($result->hint !== null) {
                CLI::write('     → ' . $result->hint, 'light_gray');
            }
        }

        CLI::newLine();
        CLI::write(lang('Doctor.summary', [$counts[DoctorResult::OK], $counts[DoctorResult::WARN], $counts[DoctorResult::FAIL]]));
        if ($counts[DoctorResult::FAIL] === 0) {
            CLI::write(lang('Doctor.allGood'), 'green');

            return EXIT_SUCCESS;
        }

        CLI::write(lang('Doctor.hasErrors'), 'red');

        return EXIT_ERROR;
    }
}
