# Audit Log

The Ragnos framework includes a native, automatic system that logs changes made to entity data. It lets you track who performed an action, when, from which IP address, and exactly which data was modified, providing complete traceability of every operation.

## Configuration

### Usage in Datasets (RDatasetController)

!!! success "Enabled by default"

    All classes extending `RDatasetController` have audit logging **automatically enabled**.

If you want to **disable** auditing for a specific dataset (e.g. temporary tables or bulk operations that do not need traceability), call the `setEnableAudit(false)` method inside the constructor.

**Example:**

```php
class Temporarylogs extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        $this->setTableName('temp_logs');
        $this->setIdField('id');

        // ❌ Disable audit for this controller
        $this->setEnableAudit(false);

        // ... rest of config
    }
}
```

### What is not recorded

The audit log is written by the dataset's save operation: the form, the API, the import, bulk actions and the MCP server. Anything you write another way **is not recorded**:

- Your own CodeIgniter model (`$model->insert()`, `update()`, `delete()`).
- The Query Builder or raw SQL (`db_connect()->table(...)->update(...)`), also inside a hook.
- Changes made outside the application, for example with a database client.

If a change must appear in the log, make it through the dataset.

## Internal Functioning

The system works through `Ragnos\Models\Traits\CrudOperationsTrait`. When a write operation runs, the system transparently performs these steps:

### 1. Insertion (INSERT)

- It runs after the record has been saved successfully.
- It saves all of the new record's data in the log under the `new` key.

### 2. Update (UPDATE)

- Before saving, the system compares the current database values with the new values that were sent.
- The log entry is saved only if there are real differences.
- **Optimization**: It logs a JSON object containing only the changed fields, with their old (`old`) and new (`new`) values.

  _Example saved JSON:_

  ```json
  {
    "status": {
      "old": "pending",
      "new": "active"
    },
    "credit_limit": {
      "old": "1000.00",
      "new": "2500.00"
    }
  }
  ```

### 3. Deletion (DELETE)

- Before deleting the physical record, the system reads its current data.
- It saves a full copy of the deleted record under the `deleted_data` key, so it can be consulted later or [restored](#restore-a-deleted-record). Next to it, `dataset` records the class that deleted it.

### Passwords, tokens and secrets

The log records that these fields changed, never their value: it stores `••••••`. This applies to fields of type `password` and to columns whose name contains `pword`, `passw`, `contrase`, `senha`, `token`, `secret`, `segredo`, `totp`, `recovery` or `api_key`, including the full copy of a deleted record. If you restore a deleted user by hand, give them a new password.

To clean values that were already stored:

```bash
php spark ragnos:audit-redact --dry-run           # only counts the affected entries
php spark ragnos:audit-redact --fields code,pin   # --fields: other fields of yours to hide
```

It doesn't delete entries, it only replaces those values. It can't be undone: back up the table first.

## Logged Information

For each event, `AuditLogModel` (the `gen_audit_logs` table) stores:

| Field        | Description                                                                                                         |
| ------------ | ------------------------------------------------------------------------------------------------------------------- |
| `user_id`    | ID of user performing action. System resolves identity automatically by active session (Web) or Bearer Token (API). |
| `table_name` | Name of database table where change occurred.                                                                       |
| `record_id`  | ID (Primary Key) of affected record.                                                                                |
| `action`     | Operation type: `INSERT`, `UPDATE` or `DELETE`.                                                                     |
| `changes`    | Payload in JSON format with change details (see above). Stored with Unicode support for special characters.         |
| `ip_address` | IP address originating request.                                                                                     |
| `user_agent` | Browser or HTTP client info used.                                                                                   |

## User Detection (Web and API)

The audit mechanism does not depend on where the request comes from. The `getCurrentUserId()` method resolves the user's identity as follows:

1. **Web Session:** It checks whether there is an active CodeIgniter session (`session()->get('usu_id')`).
2. **API Token:** For API calls, it inspects the `Authorization` header, extracts the Bearer token, and looks up the user in `gen_usuarios`.
3. **Fallback:** If the user cannot be identified, it logs ID `0` (System/Anonymous).

## Audit Explorer

Administrators get a screen to read the log without writing SQL: **Administration > Audit** (`/auditoria`).

![Audit explorer filtered to one customer, with the before/after details open](img/auditoria_explorador.jpg)

- **Filters:** catalog, record, user, action (insert, update, delete) and date range. The catalog and user lists only show those with changes.
- **Server-side paging:** 25 changes per page, newest first. It works the same with ten rows or a million.
- **Details:** the *Detalle* button shows each field with its **before** and **after** value, plus the IP address and browser. Fields holding passwords, tokens or secrets are shown as `••••••`.
- **Readable names:** the catalog and fields appear with your dataset's title and labels (*Customers*, *Credit limit*), with the technical name next to them. Ragnos gets them by reading `setTableName()`, `setTitle()` and the `addField()` labels in `app/Controllers`; a title or label written as `lang('File.key')` is shown translated into the interface language, and anything else that isn't a plain text shows the column name.
- **Links:** each row's user, catalog and record are links that filter by that value.

### Restore a deleted record

Every deletion has a **Restore** button. The record goes back to its table with the same key and the data it had when it was deleted, and the log adds an insert marked *Restored*.

![Confirmation before restoring a deleted record](img/auditoria_restaurar.jpg)

- **Who can:** the administrators who open the explorer, if the dataset lets them insert or delete and the record is visible through its `_filters()`: as with editing and deleting, nobody restores what the grid hides from them. In a detail dataset the filters are not checked, because they depend on the open master.
- **It overwrites nothing:** if a record with that key already exists, nothing changes and the screen says so. The button disappears once the record is back.
- **Only the latest deletion:** if a record was deleted, came back and was deleted again, the last copy counts; the earlier ones hold old data.
- **Unique values:** if another record took an `is_unique` value in the meantime, the record does not come back and the screen says which field is repeated. A user does not come back either if another account already uses that login, even with different capitals.
- **User groups:** a group comes back with the permissions you had set for it, not with the ones in the code.
- **Passwords and tokens:** the log doesn't store them, so they come back empty, or with a value nobody can sign in with if the column is required. The screen says which ones must be entered again. The same goes for binary values (an image stored in the table).
- **Only that record:** rows the database deleted in cascade didn't go through the dataset and aren't in the log. If you deleted a master and its details, restore the master first.
- **Related records that no longer exist:** if the database has foreign keys, it won't let the record back in and the screen says the related value is missing; restore the other record first. Without foreign keys, the record comes back and the screen says which `addSearch` fields to check.
- **Soft delete:** the row is still in the table; restoring only removes the mark and keeps all its values.
- **Files:** the stored path comes back; if your code deleted the file, the file doesn't.
- **Hooks:** `_beforeInsert()` and `_afterInsert()` don't run; use [`_afterRestore()`](hooks.md#_afterrestorerecord).

It doesn't replace backups: it only recovers what was deleted through a dataset with auditing on.

### The History Icon in Every Record

In each record's form, administrators see a small grey clock in the bottom-right corner. Its tooltip reads *Historial de cambios de este registro* (*Change history of this record* in English) and it opens the explorer in another tab, already filtered to that record.

![History icon in the corner of the form](img/auditoria_icono.jpg)

- Only administrators see it; it doesn't appear on new records or in datasets with `setEnableAudit(false)`.
- It's just a link: drawing it doesn't query the database.

### Who Can Use It

| Authentication | Administrators |
|---|---|
| Native | The *Administrador* group (the same one that sees the Administration menu) |
| CodeIgniter Shield | The groups in `RagnosConfig::$shieldAdminGroups` (by default `superadmin`, `admin`, `administrador`) |

With Shield, the *User* column shows the `username` from Shield's users table. Any other user opening `/auditoria` is sent back to the home page.

## Querying a Record's History (API)

Every dataset based on `RDatasetController` automatically exposes the `history/{id}` endpoint, which returns a record's audit entries from newest to oldest. It is the ideal foundation for a "Change history" tab in your UI or in an external app.

```bash
curl -X GET "https://your-domain.com/tienda/productos/history/S10_1678" \
     -H "Accept: application/json" \
     -H "Authorization: Bearer YOUR_API_TOKEN"
```

Sample response:

```json
{
  "data": [
    {
      "id": "152",
      "user_id": "3",
      "table_name": "products",
      "record_id": "S10_1678",
      "action": "UPDATE",
      "changes": "{\"buyPrice\":{\"old\":\"48.81\",\"new\":\"52.00\"}}",
      "ip_address": "192.168.1.20",
      "user_agent": "Mozilla/5.0 ...",
      "created_at": "2026-10-28 11:42:07"
    }
  ]
}
```

- It is an **API-mode-only** endpoint: if `Accept: application/json` is not sent, it responds `400` with `{"error": "API call required"}`.
- It requires the same credentials as the rest of the API.
- It is automatically documented in the OpenAPI specification (`GET {route}/history/{id}`).
- `user_id`, `ip_address` and `user_agent` only reach administrators (the same users who can open the explorer); everyone else sees what changed and when, not who or from where.
- `changes` only carries the fields declared in the dataset plus its primary key (a delete stores the whole table row, but the history does not show columns the dataset hides), and values of passwords, tokens and secrets come as `••••••`.
- The `changes` field is JSON stored as text; decode it on the client (`JSON.parse`) to show the before and after.
