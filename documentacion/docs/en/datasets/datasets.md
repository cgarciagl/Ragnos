# 💾 Datasets in Ragnos

## What is a Dataset?

A dataset (`RDatasetController`) is the core concept of Ragnos for **declarative** development. Instead of writing controllers, models, and views for every CRUD module, a dataset allows defining the **structure and behavior** of an entity through metadata in the constructor.

The framework uses this definition to automatically generate:

- User Interfaces (Forms and Grids/Lists).
- Input Validations (Backend and Frontend).
- SQL Queries and Database Persistence.
- API Responses.

## Advantages of Datasets

- **Centralization**: Everything (validation, display, persistence) is defined in one place.
- **Productivity**: Eliminates the need to write repetitive HTML or basic CRUD queries.
- **Consistency**: All modules behave and look the same.
- **Flexibility**: Extensions through Hooks and virtual fields.

## Create a Dataset

A dataset is a controller that extends `RDatasetController`. All configuration is done in the constructor.

!!! warning "A single capital letter in the name"

    `app/Controllers/Tienda/Clientes.php` opens at `/tienda/clientes`. Auto Routing only capitalizes the first letter of each part of the URL, so a detail is called `Ordenesdetalles`, not `OrdenesDetalles`: with the second capital letter, the lowercase URL works on Windows and macOS but answers 404 on a Linux server.

    Don't give a controller the name of a folder either: if both `Ventas.php` and `Ventas/Clientes.php` exist, Auto Routing finds `Ventas.php` first and `/ventas/clientes` answers 404. `ragnos:make` warns you in both cases.

### Minimal Example

```php
namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Clientes extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        // Security and context
        $this->checkLogin();
        $this->setTitle('Customers');

        // Persistence
        $this->setTableName('customers');
        $this->setIdField('customerNumber');
        $this->setAutoIncrement(false);

        // Fields
        $this->addField('customerName', [
            'label' => 'Name',
            'rules' => 'required'
        ]);

        // Calculated field
        $this->addField('Contacto', [
            'label' => 'Contact',
            'rules' => 'readonly',
            'query' => "concat(contactLastName, ', ', contactFirstName)",
            'type'  => 'hidden'
        ]);

        // Relationships
        $this->addSearch('salesRepEmployeeNumber', 'Tienda\\Empleados');

        // Grid
        $this->setTableFields([
            'customerName',
            'Contacto',
            'salesRepEmployeeNumber'
        ]);
    }
}
```

## Security and Context

- `checkLogin()` to require active session.
- `setTitle()` for module title and breadcrumbs.

!!! tip "Security by Default"

    Always call `checkLogin()` at the beginning of the constructor if your module should be private. If you forget this line, the module will be publicly accessible.

## Table and Primary Key

- `setTableName('table')` defines the main table.
  !!! warning "Consistency with DB"

      The value of `setTableName` must exactly match the name of the physical table in your database. Ragnos does not create the table for you; it assumes it already exists.

- `setIdField('id')` establishes the primary key.
- `setAutoIncrement(true|false)` controls if the PK is auto-incrementing.

## Automatic Timestamps

If your table uses audit fields to track when records were created or updated, you can enable automatic timestamp handling directly in the controller. This will configure the underlying CodeIgniter 4 model to manage these dates for you.

- `setUseTimeStamps(true|false)`: Enables or disables the use of timestamps.
- `setCreatedField('field')`: Defines the column name for the creation date (defaults to `created_at`).
- `setUpdatedField('field')`: Defines the column name for the last update date (defaults to `updated_at`).

### Configuration Example

```php
public function __construct()
{
    parent::__construct();

    // ... other configurations

    // Enable automatic timestamps
    $this->setUseTimeStamps(true);

    // Optional: Customize field names if they are not the standard ones
    $this->setCreatedField('created_at_dt');
    $this->setUpdatedField('updated_at_dt');
}
```

By enabling `setUseTimeStamps(true)`, Ragnos will take care of inserting the current date when creating a record and automatically updating it whenever a modification is made, using the date format configured in the database (usually `datetime`).

## Soft Deletes

In many systems you should not physically delete a record: it may carry accounting history, be referenced by other tables, or simply need to be restored later. **Soft deletes** solve this by marking the row as deleted (storing the date in a column) instead of running a `DELETE`.

- `setUseSoftDeletes(true|false)`: Enables or disables soft deletes.
- `setDeletedField('field')`: Sets the column that stores the deletion date (default `deleted_at`).

```php
public function __construct()
{
    parent::__construct();

    $this->setUseSoftDeletes(true);
    $this->setDeletedField('deleted_at'); // Optional if you use the standard name
}
```

The column must exist in the table and accept `NULL`:

```sql
ALTER TABLE products
  ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL;
```

With soft deletes enabled:

- Deleting from the UI or the API fills `deleted_at` instead of removing the row.
- The grid and the API listing **automatically hide** records whose `deleted_at` is not `NULL`.
- The [Audit Log](../avanzado/auditlog.md) still records the operation as `DELETE`, with a full copy of the record.

!!! note "Searches and reports"
    The automatic filter applies to the grid, the API listing, operations by ID (read, edit, delete, history), and the advanced report. If a soft-deleted dataset is used as the source of an `addSearch` or in your own queries, add the `deleted_at IS NULL` condition in `_filters()` or in your SQL.

## Removing Inherited Fields (`removeField`)

`removeField('field')` removes a field from the dataset definition. It is useful when a controller **inherits** from another one (for example, a simplified version of a catalog for a certain role) and must not show or edit some column:

```php
class ProductosVentas extends Productos
{
    public function __construct()
    {
        parent::__construct();

        // Sales staff must not see the purchase cost
        $this->removeField('buyPrice');
        $this->setTableFields(['productName', 'productLine', 'MSRP']);
    }
}
```

If the field also appears in `setTableFields()`, redefine the column list without it, as in the example.

## Operation Control

It is possible to restrict which CRUD operations are allowed in the dataset using the following methods:

- `setCanInsert(bool)`: Enables or disables the creation of new records.
- `setCanUpdate(bool)`: Enables or disables the editing of existing records.
- `setCanDelete(bool)`: Enables or disables the deletion of records.

This is useful for read-only tables, historical catalogs, or sensitive data that should not be modified or deleted.

### Usage Example

```php
// Disable record deletion
$this->setCanDelete(false);

// Read-only dataset (view only)
$this->setCanInsert(false);
$this->setCanUpdate(false);
$this->setCanDelete(false);
```

## Two People on the Same Record

Ana and Luis open the same customer. Ana corrects the phone number and saves; a minute later Luis saves a different one. Ragnos detects it: nothing is saved, and Luis sees both values and decides.

![Warning with the saved value, the user's value and three buttons](img/conflicto_aviso.jpg)

| Button | What happens |
|---|---|
| **Save my value** | Luis's whole form is saved, including the fields in the warning. |
| **Keep the saved one** | The fields in the warning stay as Ana left them; Luis's other changes are saved. |
| **Keep editing** | The warning closes and nothing is saved. |

The warning is on in every dataset and needs no new columns: the form already sends the value each field had when it was opened (`Ragnos_value_ant_<field>`), and Ragnos compares it with the one in the database.

- **Only the fields the user changed are compared.** If Ana changes the phone and Luis the city, both changes are saved without asking.
- If both typed the same value, there is no warning either.
- Hooks don't run until the conflict is resolved.
- The audit log records as the previous value the one that was really replaced.
- `password` fields are not compared: the form never receives their value.
- If someone else **deleted** the record, saving shows an error.

!!! warning "Calculations that depend on several fields"
    The warning compares field by field. If Ana changes the price and Luis the quantity, there is no conflict, but Luis's form still holds the old price. In a hook that computes a total, read the fields that didn't change from the database instead of using `newValue()`.

To turn it off in a dataset (the last one to save wins, with no warning):

```php
$this->setConflictCheck(false);
```

The [API](../avanzado/guia_modo_api.md#conflicts-409) can use it too.

## Permissions by Group and Action

`setPermissions()` defines what each user group can do in the dataset. It requires a session (or a token in API mode) just like `checkLogin()`, so it replaces that line:

```php
$this->setPermissions([
    'Administrador' => 'all',
    'Ventas'        => 'read,insert,update,export',
    'Consulta'      => 'read',
]);
```

| Action | What it allows |
|---|---|
| `read` | See the grid, the form, the history and the API list. Without `read` in any of their groups, the user gets 403. |
| `insert`, `update`, `delete` | Insert, edit and delete (form, API and delete selected). |
| `export` | Advanced report and export selected. |
| `import` | Import from CSV or Excel (on top of `setCanImport(true)`). |
| `bulk` | Custom bulk actions (`addBulkAction`). |

- `all` grants every action. The `'*'` key applies to any authenticated user.
- A user in several groups gets the sum of their permissions.
- It combines with `setCanInsert/Update/Delete()` and `setCanImport()`, in any order: an action is allowed only if both allow it. So `setCanDelete(false)` still prevents deleting even if the group has `delete`.
- Buttons that do not apply are hidden, and the server rejects the operation even if someone calls the URL directly.
- `isAllowed('export')` tells your own code whether the current user has an action.
- To hide the menu entry from users without access, use `groups` in `app/Config/RagnosMenu.php` (see [declarative menu](../frontend/personalizacion_ui.md#declarative-menu-ragnosmenu)).

### Adjusting Permissions from the Admin Screens

An administrator can change the matrix without touching the code: in **Administration > User Groups**, open a group and click **Permissions by dataset**. The screen lists the datasets in `app/Controllers` that call `setPermissions()` and, for each one, lets you choose between *What the code says* or *Custom* permissions with a checkbox per action.

![Permissions of the CAPTURISTA group](img/permisos_grupo.jpg)

- Custom permissions **replace** what the code says for that group, or grant it if the code didn't mention it. Custom with no boxes checked takes away that group's access.
- *What the code says* deletes the adjustment and goes back to the `setPermissions()` matrix.
- The administrators group (id 1) can't be edited: it always uses the code's permissions, so nobody gets locked out.
- Adjustments live in the `gen_permisos` table, with the dataset named by its class without `App\Controllers\` (for example, `Tienda\Productos`). The install scripts include it; on an older database, `php spark migrate` creates it. Without the table, everything works as before. With Shield, see [below](#with-codeigniter-shield).
- Changes apply from each user's next request, in the API and the [MCP server](../herramientas/mcp.md) too.

#### How Ragnos Decides

Every request (screen, API or MCP server) follows the same path:

![How setPermissions(), gen_permisos and setCan*() combine](img/permisos_flujo.jpg)

1. It takes the `setPermissions()` matrix from the code.
2. If `gen_permisos` has a row for the user's group and that dataset, the row **replaces** the group's entry. With no row, the code's entry stays. With a row, the code's `'*'` entry doesn't count for that group either: the row is all it has. Group 1 never reads the table.
3. On top of the result, `setCan*()` sets the final limit: if the code says `setCanDelete(false)`, no row brings deleting back.
4. Whatever isn't allowed answers 403 and its button doesn't appear.

#### What `gen_permisos` Stores

One row per group and dataset (the `per_grupo` + `per_dataset` pair is unique):

| Column | Content |
|---|---|
| `per_id` | Auto-increment key. |
| `per_grupo` | Group id (`gen_gruposdeusuarios.gru_id`). |
| `per_dataset` | Dataset class without `App\Controllers\`, for example `Tienda\Productos`. |
| `per_acciones` | Comma-separated actions (`read`, `insert`, `update`, `delete`, `export`, `import`, `bulk`). Empty = no access. |

In the demo, where the *Products* code gives CAPTURISTA `read,insert,update,import,export`, these rows mean:

| per_grupo | per_dataset | per_acciones | Effect |
|---|---|---|---|
| 2 (CAPTURISTA) | `Tienda\Productos` | `read,export` | Can only view and export products. |
| 3 (INVITADO) | `Tienda\Clientes` | *(empty)* | No longer gets into customers: 403. |
| 2 (CAPTURISTA) | `Tienda\Clientes` | *(no row)* | Uses what the code says. |

You'd normally edit it from the screen, but they're ordinary rows: you can load them with a seeder at deploy time. Use the Query Builder, which works the same on all six engines (in hand-written SQL, MySQL treats `\` as an escape and you'd have to double it):

```php
db_connect()->table('gen_permisos')->insert([
    'per_grupo'    => 2,
    'per_dataset'  => 'Tienda\Productos',
    'per_acciones' => 'read,export',
]);
```

#### On All Six Engines

The screen and the permission lookup use CodeIgniter's Query Builder, with no engine-specific SQL, so they work the same on **MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server**. The install scripts of all six engines (`sampledatabase/ragnos_base.sql`, `sampledatabase/postgresql/`, `sampledatabase/sqlite/`, `sampledatabase/oracle/`, `sampledatabase/firebird/` and `sampledatabase/sqlserver/`) create the table, and the `AddPermissionsTable` migration adds it to an older database on any of them. `php spark ragnos:doctor` warns if it's missing.

#### With CodeIgniter Shield

With `authDriver = 'shield'` the groups are Shield's, so the screen lives in **Administration > Permissions by dataset** (`/permisos`) and lists the groups in `app/Config/AuthGroups.php`. It works like the native one, but adjustments are Shield permissions in this format:

| Shield permission | Meaning |
|---|---|
| `ragnos.tienda.productos.export` | The group can export in `Tienda\Productos` (dataset in lowercase, with dots). |
| `ragnos.tienda.productos.*` | Every action in that dataset. |
| `ragnos.tienda.*` or `ragnos.*` | Every action in those datasets. |
| `ragnos.tienda.productos.none` | Adjustment with no actions: the group can't get in (403). |

![Permissions of the capturista group with Shield](img/permisos_shield.jpg)

There are two places to write them, and the screen wins:

1. **The screen** saves to Shield's `settings` table (key `RagnosConfig.shieldPermissions`). *What the code says* removes that adjustment.
2. **`$matrix` in `AuthGroups.php`**, in the code and under version control:

    ```php
    public array $matrix = [
        'capturista' => ['ragnos.tienda.productos.read', 'ragnos.tienda.productos.export'],
    ];
    ```

Same rules: a group with an adjustment stops using the code's entry (and `'*'`) in that dataset, `setCan*()` sets the final limit, and the groups in `RagnosConfig::$shieldAdminGroups` (`superadmin`, `admin`, `administrador` by default) open the screen and can't be adjusted. Also, a `ragnos.*` permission given to one person with `$user->addPermission()` adds to what their groups have (Shield requires declaring it first in `AuthGroups::$permissions`). Remember that Shield requires `csrfProtection = 'session'` in `app/Config/Security.php`.

`checkUserInGroup()` works as before: it is the short way to grant everything to some groups and nothing to the rest.

## Importing from CSV or Excel

A dataset can load data from a `.csv` or `.xlsx` file: insert, update or delete records in bulk. Turn it on with one line:

```php
$this->setCanImport(true);
$this->setImportLimit(2000);    // optional, 5000 rows by default
$this->setImportModes(['append', 'append_update', 'delete']); // optional: choose the modes
```

An **Import** button then appears next to **Add** in the grid. The wizard has three steps:

1. **Choose a file.** CSV (the separator `,` `;` tab or `|` is detected, and files in UTF-8 or Windows-1252 are accepted) or Excel `.xlsx` (first sheet). The first row holds the headers. Maximum size 10 MB.
2. **Choose the mode and map columns.** You pick the import mode (see below). Ragnos suggests a mapping by comparing each header with each field's name and label (ignoring accents and case); you can change it or ignore columns. In the modes that look records up, you mark the **key fields**.
3. **Validate and import.** First *every* row is reviewed with the same rules as the form; if any fails you get the list of errors by row and field, and can download it as CSV. When everything is fine, you see how many rows will be added, updated, deleted or skipped. **Import** does it all in a single transaction: all of it or nothing.

### Import modes

They are the same as in PyroStudio:

| Mode (`Ragnos_import_type`) | Row that already exists | Row that doesn't exist | Permission it needs |
|---|---|---|---|
| **Append** (`append`, default) | Inserted again (see below) | Inserted | `insert` |
| **Update** (`update`) | Updated | Skipped | `update` |
| **Append or update** (`append_update`) | Updated | Inserted | `insert` and `update` |
| **Append without update** (`append_without_update`) | Skipped, unchanged | Inserted | `insert` |
| **Delete** (`delete`) | Deleted | Skipped | `delete` |
| **Copy** (`copy`) | First everything the user sees is deleted; then every row is inserted | | `delete` and `insert` |

- **Key fields.** The modes that look records up (all but Append and Copy) find each row's record by its key fields. By default, the primary key if the file has it (even if it's auto-increment); otherwise an `is_unique` field present in the file. You can mark several (composite key) and they can be `addSearch` fields written by their text: the text is resolved to its key first, then looked up.
- **Only what the user sees.** The lookup honors `_filters()`, the active master and soft deletes, just like the grid. In a detail, **Copy** replaces only the active master's lines.
- **Updating only changes the file's columns.** The others keep their value (they don't take the `default`), and rules apply as when editing: `is_unique` doesn't count the record itself.
- **Row errors:** empty key, key repeated inside the file, or key that matches several records.
- Each row follows the same path as the form: `_beforeInsert`/`_afterInsert`, `_beforeUpdate`/`_afterUpdate` or `_beforeDelete`/`_afterDelete`, and the audit log. The interface asks for confirmation before **Delete** and **Copy**.
- **Delete and Copy are off by default.** Without `setImportModes()`, the dataset offers Append, Update, Append or update and Append without update. Delete and Copy, which remove records, only appear if you include them in `setImportModes()`. Of the dataset's modes, each user sees the ones their permissions allow.

Conversion details:

| Field type | What the cell accepts |
|---|---|
| `addSearch` (relation) | The related record's key or its description text (first field of the related dataset's `setTableFields`). If the text matches more than one record, the row is flagged as ambiguous. |
| `switch` | `1/0`, `sí/no`, `si/no`, `yes/no`, `true/false`, `verdadero/falso`. |
| `dropdown` / `multiselect` | The option key or its label. |
| `date` | `YYYY-MM-DD`, `DD/MM/YYYY` or an Excel date. |
| `money` | Numbers with or without a symbol and thousands separators (`$1,234.50` or `1.234,50`). |

When inserting, an empty cell or an unmapped column uses the field's default value. File fields and computed fields are not imported; the auto-increment key only works as a key field.

What to expect in three common cases:

- **Who can import.** You need `setCanImport(true)` and, with `setPermissions()`, the `import` action (in the code, in *User groups* or, with Shield, `ragnos.<dataset>.import`) plus each mode's permission (table above). Without `setPermissions()`, anyone who can open the dataset can import, with the modes that `setCanInsert/Update/Delete()` allow. If no mode is left, there is no button and `POST <dataset>/import` answers 403.
- **Columns from several tables.** Only the dataset's table is written. A column from another table works if it matches an `addSearch` (the key or the description is looked up; if it doesn't exist or several match, that row has an error). Columns without a field are ignored. Related records are never created: import the catalogs first. The lookup sees what the form's search window sees: it needs read permission on the other dataset and only counts the records its `_filters()` let through; a hidden one is reported as nonexistent.
- **Rows that already exist.** Pick the mode: *Append or update*, *Update* or *Append without update*. In *Append* mode, a repeated row is treated as an insert: if the field that identifies the record has `is_unique`, the review flags it and nothing is saved; if only the primary key or a unique index in the database stops it, saving fails and everything is rolled back; if nothing stops it, a duplicate is created.

Import is also available through the API: see [Import records](../avanzado/guia_modo_api.md#5-import-records-post-multipart).

## Bulk Actions

With bulk actions, the grid shows a checkbox on each row (plus one in the header to select the whole page) and a **Selected** button with the available actions. The selection is kept when changing pages.

```php
$this->setBulkActions();   // Delete selected (while setCanDelete stays true) and Export selected (Excel)
```

You can also declare your own actions. Each one runs **once per selected row**, inside its own transaction:

```php
$this->addBulkAction('markShipped', 'Mark as shipped', 'markOneShipped', ['icon' => 'bi-truck']);

protected function markOneShipped($id, array $order)
{
    if ($order['status'] === 'Cancelled') {
        return 'It is cancelled; it cannot be shipped.';   // this row is flagged
    }
    $this->db->table('orders')->where('orderNumber', $id)
        ->update(['status' => 'Shipped', 'shippedDate' => date('Y-m-d')]);
}
```

- The third parameter is the name of a method of the dataset or any *callable*. It receives the primary key and the full record. Declare the method `protected`: only the bulk action calls it. If it is `public`, Ragnos still won't let it answer by URL, because there it would skip the token, the permissions and the filters.
- Returning a string or `false`, or calling `raise()`, flags that row with an error and rolls back what was done to it. The other rows go on.
- `addBulkAction()` turns bulk actions on by itself. Options: `icon` (Bootstrap Icons) and `confirm` (confirmation text; `{0}` is the number of records).
- Only records visible with the dataset filters are processed (`_filters()`, master-detail, soft delete).
- **Delete selected** runs `_beforeDelete` and `_afterDelete` on each row, like the delete button; if a hook rejects a row, the others are still deleted.
- When it finishes it shows the summary ("8 of 10 records processed") and the list of rows that were not processed, with the reason. Those rows stay selected.
- At most 1000 records per operation.

The same action is available through the API: see [Bulk actions](../avanzado/guia_modo_api.md#6-bulk-actions-post).

## Field Definition

Use `addField(name, options)` to describe validation, presentation, and persistence.
For a complete reference of all options and field types, consult the [Field Guide](campos.md).

Common options:

- `label`: visible text.
- `rules`: validation rules (CI4 + Ragnos validators such as `money`, `readonly`).
- `type`: `text`, `hidden`, etc.
- `query`: SQL expression for virtual fields.

Examples:

- Simple field: required, text.
- Numeric field: `numeric`.
- Money: `rules => 'required|money'`.
- Readonly / Hidden: visible in the grid, not editable.
- Calculated: `query => "concat(...)"` (not persisted).

## Relationships between Datasets (`addSearch`)

- For complex header-lines relationships, see [Master-Detail](maestro-detalle.md).

The `addSearch(localField, 'Namespace\Of\RelatedDataset')` function is a powerful tool connecting two datasets.

### Intelligent Contextual Search

By linking a field to another dataset, Ragnos automatically enables **contextual searches**. This means the search criteria is not limited to just the ID or the main field, but extends to **all visible fields** defined in the `setTableFields()` of the related dataset.

**Example:**
Imagine you are in the **Payments** module (`Tienda/Pagos`) and need to select a **Customer**.
If in the **Customers** dataset (`Tienda/Clientes`) you defined:

```php
$this->setTableFields([
    'customerName',
    'Contacto', // Calculated field: concat(contactLastName, ', ', contactFirstName)
    'salesRepEmployeeNumber' // Sales Rep
]);
```

When searching for a customer from the Payments form, you can type:

- Part of the **Company Name** (`customerName`).
- The **Contact Name** (`Contacto`).
- Or even the **Sales Rep Name**.

Ragnos will search for matches in any of those fields defined in the target dataset, offering a much more flexible and powerful user experience without writing additional SQL.

### The Key Is Checked on Save

The lookup window only offers the records the user can see in the related dataset: it needs that dataset's read permission, and its `_filters()` and soft delete apply. On save, Ragnos checks the same thing for the key it receives, whether it comes from the form, the API or MCP. If the record doesn't exist or the user can't see it, nothing is saved and the field shows the error *"The record chosen in "Customer" does not exist or you do not have access to it"* (the same message in both cases, so it doesn't reveal whether the record exists).

| Case | What happens |
|---|---|
| Insert with, or change to, a visible record | It is saved. |
| Insert with, or change to, a hidden or missing record | It is rejected with an error on that field. |
| Editing a record that already pointed to a hidden one, without changing that key | It is saved. The comparison uses what is in the database, not what the request says. |
| Empty key | It is saved as `NULL` (use `required` if it must be filled in). |
| The key is the field's declared `default`, on insert | It is accepted: your code chose it. |
| A hook (`_beforeInsert`, `_beforeUpdate`) sets the key in `$data` | It isn't checked: it's server code. |

The third parameter of `addSearch()` (the lookup filter) only narrows what the window offers; it isn't checked on save. If it is a business rule, validate it in a hook with `raise()`.

To use another rule, override `_isSearchKeyVisible()` in the dataset that has the `addSearch`:

```php
public function _isSearchKeyVisible(string $fieldName, $key): bool
{
    // Any user can assign any sales rep, even one they can't see in their catalog
    return $fieldName === 'salesRepEmployeeNumber' || parent::_isSearchKeyVisible($fieldName, $key);
}
```

### Automatic Grouping in Reports

Another key advantage is that fields associated via `addSearch` automatically become **grouping criteria** available in the report generator. This allows grouping metrics (like total sales) by any of the search criteria (e.g., Sales by Customer's "Sales Rep") with no extra configuration.

### Advantages of `addSearch`

- **Reusability**: Define the logic of "how to search for a customer" once in the Customers dataset, and reuse it in Payments, Orders, etc.
- **No Manual Joins**: The framework manages the underlying queries.
- **Superior UX**: Intuitive selectors searching by multiple relevant attributes.

### Preventing Circular References

When using the `addSearch()` function to relate datasets, it is critically important to ensure that no circular references are introduced, whether directly or indirectly. A direct circular reference occurs when dataset **A** defines a search towards dataset **B**, and in turn, dataset **B** defines a search back towards dataset **A**. This creates an infinite loop that can deplete server resources and cause the system to fail unexpectedly when trying to resolve the mutual dependency.

The problem tends to be even harder to detect when dealing with indirect circular references. For instance, dataset **A** relates to **B**, dataset **B** relates to **C**, and finally, **C** establishes a relationship via `addSearch()` pointing back to dataset **A**. This chain of hidden dependencies not only affects load times but completely breaks the automated SQL queries and grouping processes that the framework attempts to resolve in the background.

To avoid this issue that compromises the application's stability, it is strongly recommended to proactively plan the data architecture before implementing relationships. It is essential to review the module design and maintain a strict hierarchy (for example, from master catalogs down to dependent transactions or operations), ensuring that the flow of dependencies always moves in a single direction and never returns to a previously evaluated origin point.

## Grid Configuration

- `setTableFields([...])` defines visible columns in the list (DataTable).

!!! info "Importance of the first field"

    The **first field** added in `setTableFields()` is very relevant, as it is the field that will be used as the **"description" of the record**. This is the text that appears when selecting the record in search controls, or in dropdowns associated with this catalog. Therefore, it is important to select it very well. It can be a calculated field that combines two or more fields, as in the case of the "employees" catalog where `nombreCompleto` (full name) is used as the first field.

- Can include virtual fields and labels.
- `setSortingField('field', 'desc')` sets the initial sorting.

### Grid Filters

Every grid has a **Filters** button (the funnel). There's nothing to code: it works on the `setTableFields()` columns.

![Conditions Estado equals En espera and Fecha de orden greater than or equal to 2005](img/filtros_condiciones.jpg)

- **Conditions…** opens a window to combine conditions (all must match). The field decides the input: a list shows its options, a date a calendar, a number a numeric box.
- Operators: *contains*, *equals*, *is not*, *less / greater than (or equal)*, *is empty* and *has a value*. *Contains* searches like the search box (ignoring case and accents, on the visible text); comparisons use the key of a list and the visible text of a lookup (`addSearch`) or computed field.
- **Save current filter…** saves, under a name, the search text, the field chosen in *In*, the sort order and the conditions. Filters are **personal** (per user and per catalog) and are applied with one click from the same menu; the trash button deletes them. Saving under an existing name replaces it.

![Filters menu with a saved filter and the filtered grid](img/filtros_menu.jpg)

Saved filters live in the `gen_filtros` table (created by the base scripts and `php spark migrate`; `php spark ragnos:doctor` warns if it's missing). They work on MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server, with native authentication and with Shield. Conditions travel in the grid's `sConditions` parameter, are validated against the grid columns, and numeric or date values are checked before they reach the database.

## Lifecycle (Hooks)

You can step into the data and interface lifecycle through hooks: public methods such as `_beforeInsert()`, `_afterUpdate()`, or `_filters()` that you define in your dataset. The conditions in `_filters()` limit the grid and the API listing, and also operations by ID (read, edit, delete, and history) and the advanced report: a record that does not pass the filter is treated as nonexistent.

👉 **[See the Complete Hooks and Events Guide](../avanzado/hooks.md)**

## Supported Field Types (Summary)

- Text, Numeric, Money (`money` validator), Readonly, Hidden, Calculated (`query`), Relationship (via `addSearch`), Primary key.
- Fields with `query` or without a physical column are not inserted or updated; they are only calculated when reading.

## What You Do NOT Write in Ragnos

With `RDatasetController` you do not need:

- Manual CRUD models.
- Controllers with explicit SQL.
- Duplicated forms and validations.

Everything is generated from the dataset metadata.

## Best Practices and Recommendations

- **Design First**: Design the database solidly first.
- **One dataset = one table**: Each dataset should manage one main table. If you need complex views, create an `RQueryController`.
- **Virtual Fields**: Use `query` in `addField` to combine columns (e.g. full name) for searching/listing without denormalizing the database.
- **Centralization**: If a validation is a business rule, put it in the dataset's `rules`, not on the client.
- **Decoupling**: Use hooks to clear caches or log events, but avoid putting heavy business logic directly in the controller; call reusable services or libraries.

## Next Steps

- Create new datasets following this pattern.
- Extend validators and types.
- Integrate reports and optimize caching by events.
- Keep metadata consistent for scalability.
