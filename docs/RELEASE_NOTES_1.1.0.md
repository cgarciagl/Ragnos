# Ragnos v1.1.0

Maintenance release with the fixes from the December 2026 general review. It includes important security fixes: **upgrading is recommended**.

### 🔒 Security

- **SQL injection in the advanced report:** filters on calculated fields did not escape the value.
- **Executable file uploads:** file fields reject extensions such as `.php`, `.phtml`, `.phar` or `.htaccess`.
- **`_filters()` (row-level security) is now applied everywhere:** reads by ID (`getFormData`, `getRecordByAjax`), `history`, updates, deletes and the advanced report. Before, it only filtered the grid.
- **Logout revokes the API token** (`native` driver), and an account whose `usu_activo` is not `S` can no longer use its web session.
- **The browser no longer receives internal data:**
  - `admin/sess` does not return `usu_token`.
  - `getRecordByAjax` returns only the declared fields and the primary key, with no `password` fields.
  - The edit form no longer includes the password hash.
- **Deletes:** in `_beforeDelete`, `oldValue()` takes the values from the database, not the `Ragnos_value_ant_` values sent by the client. Before, a handcrafted request could bypass checks such as "Cannot delete the superuser".

### 🐛 Fixes

- **API:**
  - `POST /save` with the primary key of an existing record now updates it (it used to insert).
  - Partial updates no longer clear or require the fields that are not sent.
  - The listing no longer truncates text to 30 characters.
  - An optional file that is not sent no longer makes validation fail.
- **Master-detail:**
  - Each table sends its own `Ragnos_master`, so editing and deleting details works even with several tables on the page.
  - Through the API, calls to a detail must include `Ragnos_master`.
- **Advanced report:** groups by the full text, not by the truncated text.
- **Audit:**
  - Saving a record with no changes no longer writes an empty row.
  - `setEnableAudit()` no longer fails.
- **Searches:** a search with no applicable fields no longer generates invalid SQL (`WHERE ()`).
- **Grid:** empty dates and amounts no longer show garbage.
- **Processes (SSE):** they work when the app lives in a subfolder.
- **Demo:**
  - `/home` no longer returns a 500 error (it redirects to the dashboard).
  - When editing a user, leaving the password empty keeps it.
  - A partial update through the API no longer erases the password.
- **File fields:** the `accept` option is now respected.
- **Forms:** uppercase conversion is no longer applied to password fields.

### ⚠️ Breaking changes and migration

1. **PHP 8.2 or later.** CodeIgniter 4.7 already required it; now `composer.json` declares it too.
2. **`_filters()` now also restricts reads by ID, updates, deletes and the report.** If you used `_filters()` only for the grid and expected to edit records outside the filter, review those controllers.
3. **`POST /save` through the API with the primary key of an existing record updates instead of inserting.** It now matches what the documentation and the book say.
4. **`getRecordByAjax` no longer returns undeclared columns** or `password` fields. If your JavaScript read other columns, declare them with `addField()`.
5. **`admin/sess` no longer includes `usu_token`.**
6. **Password hooks:** in `_beforeUpdate`, use `isset($data['field'])` instead of `fieldHasChanged('field')`. An empty `password` field no longer arrives in `$data`, and `fieldHasChanged()` gave a false positive on partial API updates.
7. **In `_beforeDelete`, `oldValue()` returns the value stored in the database.** Before, it returned what the client sent.
8. **If your database comes from an earlier version, run `php spark migrate`.** It widens the password column.

### Installation

- **Composer:** `composer create-project --no-dev cgarciagl/ragnos my-project`
- **Standalone ZIP:** `ragnos.zip`, attached to this release.

Documentation: https://ragnos.build/docs/en/
