<?php

/**
 * Imprime las notas de una release a partir del tag (vX.Y.Z).
 *
 * Uso: php scripts/release-notes.php v1.2.0
 *
 * Busca, en este orden:
 *   1. docs/RELEASE_NOTES_X.Y.Z.md
 *   2. docs/RELEASE_NOTES_X.Y.md   (solo si la versión es X.Y.0)
 *   3. La sección "## [X.Y.Z]" de CHANGELOG.md (formato Keep a Changelog)
 *   4. Nada: no imprime nada, y el workflow usa las notas que genera GitHub.
 *
 * Del archivo de notas se quita el título "# …" inicial (la release ya
 * tiene su propio nombre). Siempre termina con código 0: que no haya
 * notas no es un error.
 *
 * Lo usa .github/workflows/package-release.yml. Está en PHP y no en Node
 * porque Ragnos es un proyecto PHP y el workflow ya instala PHP.
 */

$root = dirname(__DIR__);
$tag  = trim($argv[1] ?? '');

if (! preg_match('/^v?((\d+)\.(\d+)\.(\d+)(?:[-+][0-9A-Za-z.\-+]+)?)$/', $tag, $m)) {
    fwrite(STDERR, "release-notes: '{$tag}' no es un tag vX.Y.Z; sin notas.\n");

    exit(0);
}

[, $version, $major, $minor, $patch] = $m;
$isStable = $version === "{$major}.{$minor}.{$patch}";

$candidates = ["docs/RELEASE_NOTES_{$version}.md"];
if ($isStable && $patch === '0') {
    $candidates[] = "docs/RELEASE_NOTES_{$major}.{$minor}.md";
}

foreach ($candidates as $relative) {
    $path = "{$root}/{$relative}";
    if (is_file($path)) {
        $notes = stripTitle(file_get_contents($path));
        if ($notes !== '') {
            fwrite(STDERR, "release-notes: usando {$relative}\n");
            echo $notes, "\n";

            exit(0);
        }
    }
}

$changelog = "{$root}/CHANGELOG.md";
if (is_file($changelog)) {
    $notes = changelogSection(file_get_contents($changelog), $version);
    if ($notes !== '') {
        fwrite(STDERR, "release-notes: usando la sección [{$version}] de CHANGELOG.md\n");
        echo $notes, "\n";

        exit(0);
    }
}

fwrite(STDERR, "release-notes: no hay notas para {$version}; se usarán las de GitHub.\n");

exit(0);

/** Quita el primer título "# …" si es lo primero del archivo. */
function stripTitle(string $text): string
{
    $text = str_replace("\r\n", "\n", $text);
    $text = preg_replace('/^\s*#[ \t]+[^\n]*\n?/', '', $text, 1);

    return trim($text);
}

/** Devuelve el cuerpo de "## [X.Y.Z]" (con o sin corchetes, con o sin "v") hasta el siguiente "## ". */
function changelogSection(string $text, string $version): string
{
    $lines   = explode("\n", str_replace("\r\n", "\n", $text));
    $heading = '/^##[ \t]+\[?v?' . preg_quote($version, '/') . '\]?(?=[\s]|$)/';
    $body    = null;

    foreach ($lines as $line) {
        if ($body === null) {
            if (preg_match($heading, $line)) {
                $body = [];
            }

            continue;
        }
        // Termina en la siguiente versión o en las referencias de enlaces del final.
        if (preg_match('/^##[ \t]/', $line) || preg_match('/^\[[^\]]+\]:\s*\S/', $line)) {
            break;
        }
        $body[] = $line;
    }

    return $body === null ? '' : trim(implode("\n", $body));
}
