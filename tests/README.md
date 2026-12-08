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

## PostgreSQL

La misma suite puede correr contra un servidor PostgreSQL real. Cada prueba borra y vuelve a crear el esquema `public` de esa base, así que usa una base **solo para pruebas**.

The same suite can run against a real PostgreSQL server. Each test drops and recreates the `public` schema of that database, so use a **test-only** database.

```bash
RAGNOS_TEST_DB=postgre \
RAGNOS_PG_HOST=127.0.0.1 RAGNOS_PG_PORT=5432 \
RAGNOS_PG_DATABASE=ragnos_tests RAGNOS_PG_USER=ragnos RAGNOS_PG_PASSWORD=ragnos \
vendor/bin/phpunit --no-coverage
```

Los valores mostrados son los predeterminados. Requiere la extensión `pgsql`. En GitHub Actions corre en el job `phpunit-postgres`. Plan y avances: `docs/plans/postgresql.md`.

The values shown are the defaults. Requires the `pgsql` extension. In GitHub Actions it runs in the `phpunit-postgres` job. Plan and progress: `docs/plans/postgresql.md`.

## MySQL / MariaDB

También puede correr contra MySQL o MariaDB. La base debe existir y ser **solo para pruebas**: cada prueba borra todas sus tablas.

It can also run against MySQL or MariaDB. The database must exist and be **test-only**: each test drops all of its tables.

```bash
RAGNOS_TEST_DB=mysql \
RAGNOS_MYSQL_HOST=127.0.0.1 RAGNOS_MYSQL_PORT=3306 \
RAGNOS_MYSQL_DATABASE=ragnos_tests RAGNOS_MYSQL_USER=root RAGNOS_MYSQL_PASSWORD=root \
vendor/bin/phpunit --no-coverage
```

Los valores mostrados son los predeterminados. Requiere la extensión `mysqli`. En GitHub Actions corre en el job `phpunit-mariadb`.

The values shown are the defaults. Requires the `mysqli` extension. In GitHub Actions it runs in the `phpunit-mariadb` job.

## Oracle

También puede correr contra Oracle Database 19c o posterior (en CI, Oracle Database Free 23). El usuario debe ser **solo para pruebas**: cada prueba borra todas sus tablas y secuencias. La conexión de pruebas (`tests/Ragnos/Support/OracleTest`) traduce a Oracle el DDL que escriben las pruebas (`TEXT`, `DATETIME`, autonuméricos).

It can also run against Oracle Database 19c or later (in CI, Oracle Database Free 23). The user must be **test-only**: each test drops all of its tables and sequences. The test connection (`tests/Ragnos/Support/OracleTest`) translates the tests' DDL to Oracle.

```bash
docker run -d -p 1521:1521 -e ORACLE_PASSWORD=ragnos -e APP_USER=ragnos -e APP_USER_PASSWORD=ragnos gvenzl/oracle-free:23-slim-faststart

RAGNOS_TEST_DB=oracle \
RAGNOS_ORACLE_HOST=127.0.0.1 RAGNOS_ORACLE_PORT=1521 RAGNOS_ORACLE_SERVICE=FREEPDB1 \
RAGNOS_ORACLE_USER=ragnos RAGNOS_ORACLE_PASSWORD=ragnos \
vendor/bin/phpunit --no-coverage
```

Los valores mostrados son los predeterminados. Requiere la extensión `oci8` con Oracle Instant Client. En GitHub Actions corre en el job `phpunit-oracle`. Plan y avances: `docs/plans/oracle.md`.

The values shown are the defaults. Requires the `oci8` extension with Oracle Instant Client. In GitHub Actions it runs in the `phpunit-oracle` job. Plan and progress: `docs/plans/oracle.md`.

Con `RAGNOS_ORACLE_SYSTEM_PASSWORD` (la clave de `system`), `OracleSchemaTest` también prueba una tabla de otro esquema, como en Banner: crea y borra el usuario `ragnos_saturn`. Sin esa variable, esa prueba se salta.

With `RAGNOS_ORACLE_SYSTEM_PASSWORD` (the `system` password), `OracleSchemaTest` also tests a table owned by another schema, as in Banner: it creates and drops the user `ragnos_saturn`. Without it, that test is skipped.

## Estructura / Layout

| Carpeta / Folder | Contenido / Contents |
| :-- | :-- |
| `Ragnos/` | Pruebas del framework: modelos, campos, controladores, helpers, autenticación, OpenAPI, rutas, vistas, integración y regresión. / Framework tests. |
| `app/` | Pruebas de los comandos y controladores de `app/`. / Tests for `app/` commands and controllers. |
| `_support/` | `RagnosTestCase`, `CrudTestSetup`, `RequestSimulator` y controladores/modelos de prueba. / Test base classes and fixtures. |
| `unit/`, `database/`, `session/` | Ejemplos de CodeIgniter. / CodeIgniter examples. |

Para escribir pruebas nuevas, extiende `Tests\Ragnos\RagnosTestCase` y, para CRUD, usa el trait `Tests\Support\CrudTestSetup`. Más detalles en el capítulo de pruebas del libro y en la [documentación](https://ragnos.build/docs/).

To write new tests, extend `Tests\Ragnos\RagnosTestCase` and, for CRUD, use the `Tests\Support\CrudTestSetup` trait.
