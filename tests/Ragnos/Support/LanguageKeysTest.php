<?php

declare(strict_types=1);

namespace Tests\Ragnos\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Ragnos\RagnosTestCase;

/**
 * Todo texto que piden src/ y app/ con lang() existe en los tres idiomas.
 * Si falta una clave, la pantalla muestra "Ragnos.Ragnos_..." al usuario.
 */
final class LanguageKeysTest extends RagnosTestCase
{
    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return ['es' => ['es'], 'en' => ['en'], 'pt' => ['pt']];
    }

    #[DataProvider('locales')]
    public function testEveryUsedKeyExists(string $locale): void
    {
        $missing = [];

        foreach (self::usedKeys() as $file => $keys) {
            $texts = [];
            foreach ([ROOTPATH . 'src/Language/', APPPATH . 'Language/'] as $dir) {
                $path = $dir . $locale . '/' . $file . '.php';
                if (is_file($path)) {
                    $texts = array_merge($texts, require $path);
                }
            }
            foreach (array_keys(array_diff_key($keys, $texts)) as $key) {
                $missing[] = $file . '.' . $key;
            }
        }

        $this->assertSame([], $missing);
    }

    /**
     * Solo claves escritas completas: las que se arman con una variable no se pueden revisar así.
     *
     * @return array<string, array<string, true>>
     */
    private static function usedKeys(): array
    {
        $used = [];
        foreach ([ROOTPATH . 'src', rtrim(APPPATH, '/\\')] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all(
                    '/\blang\(\s*[\'"](Ragnos|Admin|Demo|Doctor)\.(\w+)[\'"]\s*[,)]/',
                    (string) file_get_contents($file->getPathname()),
                    $matches,
                    PREG_SET_ORDER,
                );
                foreach ($matches as $match) {
                    $used[$match[1]][$match[2]] = true;
                }
            }
        }

        return $used;
    }
}
