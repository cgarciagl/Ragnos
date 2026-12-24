<?php

namespace Tests\Ragnos\Ai;

use CodeIgniter\Test\CIUnitTestCase;
use Ragnos\Controllers\RDashboardController;
use Ragnos\Controllers\RDatasetController;
use Ragnos\Controllers\RProcessController;
use Ragnos\Controllers\RQueryController;

/**
 * La guía para asistentes de IA (ai/ragnos-guide.md) es lo que leen Cursor,
 * Copilot y Claude en cada proyecto. Si nombra un método que no existe, el
 * código que generen falla en silencio: RDataset::__call() devuelve null para
 * métodos desconocidos. Estas pruebas mantienen la guía al día con la API.
 */
final class AiGuideTest extends CIUnitTestCase
{
    private const GUIDE = ROOTPATH . 'ai/ragnos-guide.md';

    private static function guide(): string
    {
        return (string) file_get_contents(self::GUIDE);
    }

    /** @return list<string> */
    private static function phpBlocks(): array
    {
        preg_match_all('/```php\n(.*?)```/s', self::guide(), $m);

        return $m[1];
    }

    public function testGuideAndAssistantFilesExist(): void
    {
        foreach (['ai/ragnos-guide.md', 'AGENTS.md', 'CLAUDE.md', '.cursor/rules/ragnos.mdc', '.github/copilot-instructions.md'] as $file) {
            $this->assertFileExists(ROOTPATH . $file);
        }
        foreach (['AGENTS.md', 'CLAUDE.md', '.cursor/rules/ragnos.mdc', '.github/copilot-instructions.md'] as $file) {
            $this->assertStringContainsString('ai/ragnos-guide.md', (string) file_get_contents(ROOTPATH . $file), $file);
        }
    }

    public function testCompletePhpFilesInTheGuideAreValidSyntax(): void
    {
        $files = array_filter(self::phpBlocks(), static fn ($b) => str_starts_with($b, '<?php'));
        $this->assertNotEmpty($files);

        foreach ($files as $code) {
            $tmp = tempnam(sys_get_temp_dir(), 'guide') . '.php';
            file_put_contents($tmp, $code);
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
            unlink($tmp);
            $this->assertSame(0, $status, implode("\n", $out));
        }
    }

    public function testEveryControllerMethodTheGuideUsesExists(): void
    {
        $classes = [RDashboardController::class, RDatasetController::class, RQueryController::class, RProcessController::class];

        // $this->metodo( en los ejemplos y `metodo(` en las tablas de la guía
        preg_match_all('/\$this->(\w+)\(/', implode("\n", self::phpBlocks()), $calls);
        preg_match_all('/^\| `(\w+)\(/m', self::guide(), $tableRows);
        preg_match_all('/`(set\w+|add\w+|check\w+|remove\w+)\(/', self::guide(), $inline);

        $methods = array_unique(array_merge($calls[1], $tableRows[1], $inline[1]));
        $this->assertContains('addField', $methods);

        helper(['ragnos', 'utiles', 'process']);

        foreach ($methods as $method) {
            if (function_exists($method)) {
                continue; // helper global (setInputOverride, ...), no método
            }
            $found = false;
            foreach ($classes as $class) {
                $found = $found || method_exists($class, $method);
            }
            $this->assertTrue($found, "La guía usa {$method}() y ningún controlador de Ragnos lo define");
        }
    }

    public function testHelperFunctionsTheGuideMentionsExist(): void
    {
        helper(['ragnos', 'utiles', 'process']);

        foreach (['newValue', 'oldValue', 'fieldHasChanged', 'raise', 'setInputOverride', 'getInputValue', 'portableSql', 'processStart', 'setProgressOf', 'setProgressText', 'endProcess'] as $fn) {
            $this->assertStringContainsString($fn . '(', self::guide());
            $this->assertTrue(function_exists($fn), "Falta la función {$fn}()");
        }
    }

    public function testSparkCommandsTheGuideMentionsExist(): void
    {
        preg_match_all('/php spark (ragnos:[\w:-]+)/', self::guide(), $m);
        $commands = service('commands')->getCommands();

        foreach (array_unique($m[1]) as $command) {
            $this->assertArrayHasKey($command, $commands, "La guía menciona {$command}, que no existe");
        }
    }

    public function testFieldTypesInTheGuideMatchTheEnum(): void
    {
        foreach (['textarea', 'htmltextarea', 'date', 'datetime', 'multiselect', 'switch', 'pillbox', 'hidden'] as $type) {
            $this->assertNotNull(\Ragnos\Models\Fields\RFieldType::tryFrom($type), $type);
            $this->assertStringContainsString("`{$type}`", self::guide());
        }
    }
}
