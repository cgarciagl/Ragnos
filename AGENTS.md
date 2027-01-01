# AGENTS.md

Instructions for AI coding assistants (Claude Code, Cursor, GitHub Copilot, Codex, ...).

## Building an application with Ragnos

This project is a **Ragnos** application: a declarative CRUD framework on top of
CodeIgniter 4. Before writing code, read **[ai/ragnos-guide.md](ai/ragnos-guide.md)**:
it explains how to declare datasets, fields, relations and hooks, and what you must
NOT write by hand (models, CRUD actions, forms, API endpoints).

Short version:

- A module is a class in `app/Controllers` that extends
  `Ragnos\Controllers\RDatasetController` and configures itself in `__construct()`
  with `setTableName`, `setIdField`, `addField`, `addSearch`, `setTableFields`.
- Call `$this->checkLogin()` right after `parent::__construct()`.
- Business rules go in hooks (`_beforeInsert(&$data)`, `_afterUpdate()`, ...); stop
  an operation with `raise('message')`.
- Generate a starting point with `php spark ragnos:make Ns/Name --table table_name`.
- SQL must work on MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server (use `portableSql()` for hand-written SQL).
- Tests: `vendor/bin/phpunit --no-coverage`.

## Working on the Ragnos framework itself

These rules apply only in the framework repository (the one that has the
`documentacion/` folder) when you change the framework, its docs or its demo.

### Documentation workflow

Whenever you add or modify content in the `documentacion/` directory, you MUST follow these rules:

1. **Three Languages Requirement**: Every change or addition MUST be applied to the Spanish (`documentacion/docs/es/`), English (`documentacion/docs/en/`) and Brazilian Portuguese (`documentacion/docs/pt/`) versions of the documentation. The same goes for the website (`web/index.html`, `data-lang="es|en|pt"`). In Portuguese, screen labels come from `app/Language/pt` and `src/Language/pt`, and heading anchors differ from the Spanish ones.
2. **Consistency**: Ensure that the structure, code snippets, and meanings are consistent across both versions.
3. **Detailed Explanation**: Always provide a detailed explanation of the changes made, why they were made, and how they affect the documentation set.
4. **Verification**: Before completing the task, double-check that no file was left out and that the three languages are equally updated.

When the framework's API changes, update `ai/ragnos-guide.md` too: it is what AI
assistants read in every Ragnos project (and it is published as
`https://ragnos.build/llms-full.txt`).

### Release notes

The text of each GitHub release comes from `docs/RELEASE_NOTES_X.Y.Z.md`
(see `docs/README.md`). Write every release notes file **in English**, using
`docs/RELEASE_NOTES_1.1.0.md` as the template. Add it before pushing the tag.

### Technical standards

- Framework: Ragnos (CodeIgniter 4 based).
- Database: MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server (the same code runs on all six).
- Formatting: Structured Compact SQL.
