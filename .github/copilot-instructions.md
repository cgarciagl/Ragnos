# Copilot instructions

This repository is a **Ragnos** application (declarative CRUD framework on top of
CodeIgniter 4, PHP 8.2+). Follow `AGENTS.md` and the full guide in
`ai/ragnos-guide.md`.

- A module extends `Ragnos\Controllers\RDatasetController` and configures itself in
  `__construct()`: `setTableName`, `setIdField`, `addField($name, ['label', 'rules', 'type', ...])`,
  `addSearch($field, 'Namespace\Dataset')`, `setTableFields([...])`.
- Do not generate models, CRUD actions, HTML forms, grid views or API controllers
  for a dataset: Ragnos creates them.
- Call `$this->checkLogin()` right after `parent::__construct()`.
- Business rules go in hooks (`_beforeInsert(&$data)`, `_afterUpdate()`, ...).
  Use `newValue()`, `oldValue()`, `fieldHasChanged()` and stop with `raise('message')`.
- SQL must run on MySQL/MariaDB, PostgreSQL and SQLite; prefer the Query Builder.
