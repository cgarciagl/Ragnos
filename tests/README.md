# Pruebas de Ragnos / Ragnos tests

La suite usa **PHPUnit 10.5 u 11** (lo instala `composer install`, sin `--no-dev`) y corre sobre **SQLite en memoria**: no necesitas MySQL/MariaDB ni configurar una base de pruebas.

The suite uses **PHPUnit 10.5 or 11** (installed by `composer install`, without `--no-dev`) and runs on an **in-memory SQLite** database: no MySQL/MariaDB or test database setup is needed.

## Ejecutar / Run

```bash
composer test                                   # suite completa / full suite
vendor/bin/phpunit --no-coverage                # igual, sin cobertura / same, no coverage
vendor/bin/phpunit tests/Ragnos/Regression      # una carpeta / one folder
vendor/bin/phpunit --filter testNombreDelTest   # una prueba / one test
```

En Windows usa `vendor\bin\phpunit`. / On Windows use `vendor\bin\phpunit`.

Requisitos: PHP 8.2+ con `intl`, `mbstring` y `sqlite3`. Para la cobertura (`--coverage-html`) hace falta Xdebug o PCOV.

Requirements: PHP 8.2+ with `intl`, `mbstring` and `sqlite3`. Coverage (`--coverage-html`) needs Xdebug or PCOV.

## Estructura / Layout

| Carpeta / Folder | Contenido / Contents |
| :-- | :-- |
| `Ragnos/` | Pruebas del framework: modelos, campos, controladores, helpers, autenticación, OpenAPI, rutas, vistas, integración y regresión. / Framework tests. |
| `app/` | Pruebas de los comandos y controladores de `app/`. / Tests for `app/` commands and controllers. |
| `_support/` | `RagnosTestCase`, `CrudTestSetup`, `RequestSimulator` y controladores/modelos de prueba. / Test base classes and fixtures. |
| `unit/`, `database/`, `session/` | Ejemplos de CodeIgniter. / CodeIgniter examples. |

Para escribir pruebas nuevas, extiende `Tests\Ragnos\RagnosTestCase` y, para CRUD, usa el trait `Tests\Support\CrudTestSetup`. Más detalles en el capítulo de pruebas del libro y en la [documentación](https://ragnos.build/docs/).

To write new tests, extend `Tests\Ragnos\RagnosTestCase` and, for CRUD, use the `Tests\Support\CrudTestSetup` trait.
