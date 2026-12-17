<?php

/*
 * Bootstrap de PHPUnit para Ragnos.
 *
 * El bootstrap de CodeIgniter supone que la carpeta pública se llama
 * "public". Aquí se define FCPATH con la ruta configurada en
 * Config\Paths::$publicDirectory ("public" por defecto) antes de cargarlo.
 *
 * Se lee el valor del archivo en lugar de instanciar Config\Paths porque el
 * bootstrap de CodeIgniter declara esa clase más adelante.
 */

$ragnosConfigDir = __DIR__ . '/../app/Config';
$ragnosPublicDir = $ragnosConfigDir . '/../../public';

if (preg_match('/\$publicDirectory\s*=\s*__DIR__\s*\.\s*\'([^\']+)\'/', (string) file_get_contents($ragnosConfigDir . '/Paths.php'), $match)) {
    $ragnosPublicDir = $ragnosConfigDir . $match[1];
}

defined('FCPATH') || define('FCPATH', rtrim((string) realpath($ragnosPublicDir), '\\/ ') . DIRECTORY_SEPARATOR);
unset($ragnosConfigDir, $ragnosPublicDir, $match);

// Las pruebas esperan el idioma y el formato por defecto (español, es_MX y USD) aunque el
// .env del desarrollador use otro (por ejemplo pt + pt_BR + BRL). DotEnv no sobrescribe
// variables que ya existen, así que fijarlas aquí deja la suite independiente del .env.
foreach ([
    'app.defaultLocale'     => 'es',
    'ragnosconfig.locale'   => 'es_MX',
    'ragnosconfig.currency' => 'USD',
] as $ragnosEnvName => $ragnosEnvValue) {
    putenv($ragnosEnvName . '=' . $ragnosEnvValue);
    $_ENV[$ragnosEnvName]    = $ragnosEnvValue;
    $_SERVER[$ragnosEnvName] = $ragnosEnvValue;
}
unset($ragnosEnvName, $ragnosEnvValue);

require __DIR__ . '/../vendor/codeigniter4/framework/system/Test/bootstrap.php';
