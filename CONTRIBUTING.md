# Contributing to Ragnos

> 🇪🇸 [Leer en español](CONTRIBUTING.es.md)

Thanks for helping improve **Ragnos**, the declarative CRUD framework built on CodeIgniter 4. This guide explains how to report problems, set up the project and send changes that pass review and CI.

---

## 💬 Questions, bugs and ideas

- **Questions and discussion:** join the [Discord community](https://discord.gg/4z7tCxA4Fp).
- **Bugs:** open an issue at <https://github.com/cgarciagl/Ragnos/issues> and include:
  - Ragnos version, PHP version and operating system.
  - Database engine and version (MySQL/MariaDB, PostgreSQL, SQLite, Oracle or Firebird).
  - Steps to reproduce, what you expected and what happened.
  - The output of `php spark ragnos:doctor --lang en` (remove passwords and hostnames first).
- **Feature ideas:** open an issue describing the use case. For large changes (a new engine, a change to the dataset API) it helps to discuss the approach before writing code. Big features in this repo are planned in `docs/plans/`.

Never paste your `.env`, passwords or API keys in an issue.

---

## 🛠️ Local setup

Requirements: **PHP 8.2+** with `intl`, `mbstring` and `sqlite3`, plus **Composer**. CI runs the suite on PHP 8.3 and 8.4.

```bash
git clone https://github.com/YOUR_USER/Ragnos.git
cd Ragnos
composer install                 # includes dev tools: PHPUnit and PHPStan
cp .env.example .env             # Windows: copy .env.example .env
php spark ragnos:sqlite --demo   # quickest database: SQLite with the demo
php spark serve                  # http://localhost:8080/  (admin / admin)
```

In `.env`, leave only one database block active and set `app.baseURL`. For other engines, follow the [installation guide](https://ragnos.build/docs/en/fundamentos/instalacion/). **Never commit `.env`.**

### Repository layout

| Folder | What it holds |
| :-- | :-- |
| `src/` | The framework itself (namespace `Ragnos\`). |
| `app/` | The demo application that ships with the framework. |
| `documentacion/` | Published documentation (MkDocs), in `docs/es/`, `docs/en/` and `docs/pt/`. |
| `docs/` | Internal working documents (plans, decisions, release notes). Not published. |
| `ai/ragnos-guide.md` | The guide that AI assistants read in every Ragnos project. |
| `tests/` | PHPUnit suite (`tests/Ragnos/`) and browser walkthroughs (`tests/e2e/`). |
| `sampledatabase/` | SQL scripts for the base tables and the demo. |
| `web/` | Landing page published at ragnos.build. |

---

## 📏 Project rules

These come from [`AGENTS.md`](AGENTS.md) and from what CI checks. A pull request that breaks them will be asked for changes.

### 1. SQL must run on all six engines

The same code runs on **MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server**.

- Prefer CodeIgniter's Query Builder.
- Pass hand-written SQL through `portableSql()`.
- Don't add anything that only works on one engine. CI runs the suite and the demo on each of them.

### 2. Documentation is in three languages

Every change in `documentacion/` must be made in `documentacion/docs/es/`, `documentacion/docs/en/` and `documentacion/docs/pt/` (Brazilian Portuguese), with the same structure, the same code snippets and the same meaning. Check that no file was left out in any language.

### 3. Keep the AI guide in sync

If you change the framework's public API (datasets, fields, hooks, helpers, commands), update [`ai/ragnos-guide.md`](ai/ragnos-guide.md) too. It is published as <https://ragnos.build/llms-full.txt> and it is what AI assistants read in every Ragnos project.

### 4. Code style

- Follow the style of the surrounding code. There is no automatic formatter configured.
- New framework classes go under `src/` with PSR-4 namespaces (`Ragnos\...`).
- SQL is written in the project's *Structured Compact SQL* format.
- Modules extend `Ragnos\Controllers\RDatasetController` and declare themselves in `__construct()`. Don't hand-write models, CRUD actions, forms or API endpoints that Ragnos already generates (see `ai/ragnos-guide.md`).

### 5. Release notes (maintainers)

Each release text lives in `docs/RELEASE_NOTES_X.Y.Z.md`, written **in English**, using `docs/RELEASE_NOTES_1.1.0.md` as the template. Preview it with `php scripts/release-notes.php vX.Y.Z`.

---

## 🧪 Tests and static analysis

The suite runs on an **in-memory SQLite** database, so you don't need a database server:

```bash
composer test                                   # full suite
vendor/bin/phpunit --no-coverage                # same, without coverage
vendor/bin/phpunit tests/Ragnos/Regression      # one folder
vendor/bin/phpunit --filter testName            # one test
vendor/bin/phpstan analyse --level=0 app src tests
```

On Windows use `vendor\bin\phpunit` and `vendor\bin\phpstan`.

- **Other engines:** the same suite runs against PostgreSQL, MySQL/MariaDB, Oracle and Firebird with `RAGNOS_TEST_DB` and connection variables. Use a **test-only** database: each test drops its tables. Details in [`tests/README.md`](tests/README.md).
- **Browser walkthroughs:** with the demo running, `node tests/e2e/demo-smoke.cjs` and `node tests/e2e/demo-full.cjs` (they need Playwright and `RAGNOS_BASE_URL=http://localhost:8080/`).
- **Bug fixes:** add a test that fails without your fix. `tests/Ragnos/Regression/` is a good place for it.

### What CI checks on every pull request

The `PHP Tests` workflow (`.github/workflows/tests.yml`) runs on pull requests to `main`:

- `composer validate --strict`
- PHPStan, level 0, on `app`, `src` and `tests`
- PHPUnit on PHP 8.3 and 8.4 (SQLite)
- PHPUnit against PostgreSQL 15 and 18, MariaDB 11, Oracle Free 23 and Firebird 5
- The demo walkthrough in a browser on PostgreSQL, MariaDB, SQLite, Oracle and Firebird

---

## 🔄 Pull request workflow

1. Fork the repository and create a branch from `main`:
   ```bash
   git checkout -b feature/short-description   # or fix/short-description
   ```
2. Make your change, with tests and documentation in the three languages if it applies.
3. Run PHPUnit and PHPStan locally.
4. Write commits in the [Conventional Commits](https://www.conventionalcommits.org/) style the history uses, with a scope when it helps:
   ```text
   feat(firebird): complete the Ragnos\Database\Firebird driver
   fix(i18n): translate audit explorer titles written with lang()
   docs(oracle): ES/EN guide for Oracle
   ```
5. Push your branch and open a pull request against `main`. In the description, explain what changes and why, which engines you tested on, and link the issue if there is one (`Fixes #123`).

Keep each pull request focused on one change. Small pull requests are easier to review.

---

## 📄 License

Ragnos is distributed under the MIT License. See [`LICENSE`](LICENSE).
