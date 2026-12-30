# Hooks and Lifecycle in Ragnos

In Ragnos, **hooks** let you run custom logic at different points in a dataset's lifecycle.
They are the main mechanism for **extending behavior** without breaking the declarative model.

Hooks are defined as public methods inside the controller that extends `RDatasetController`, just as in the base class. If you declare them `protected`, PHP stops the application with a fatal error, because an inherited method cannot be less visible than the original.

!!! info "Key Concept"

    The controller **does not implement CRUD** by hand. Ragnos takes care of the database operation, and you simply "hook" into key points to inject your business logic.

---

## Visual Lifecycle

Understanding the execution flow is essential to know where to place your logic.

```mermaid
graph TD
    A["User Request"] --> B{"Field Validation"}
    B -- Failure --> Z["Show Error"]
    B -- Success --> C{"Does a _before* hook exist?"}
    C -- Yes --> D["Run _before*( )"]
    D -- "raise( )" --> Z
    C -- No --> E["Database Operation"]
    D -- Success --> E
    E --> F{"Was the operation successful?"}
    F -- No --> Z
    F -- Yes --> G{"Does an _after* hook exist?"}
    G -- Yes --> H["Run _after*( )"]
    G -- No --> J["COMMIT"]
    H -- Success --> J
    H -- "raise( ) or error" --> R["ROLLBACK everything"]
    R --> Z
    J --> I["Success Response"]
```

---

## Available Hooks

Ragnos exposes the following hooks, all of them optional:

| Hook              | When it runs              |
| ----------------- | ------------------------- |
| `_beforeInsert()` | Before inserting a record |
| `_afterInsert()`  | After inserting a record  |
| `_beforeUpdate()` | Before updating a record  |
| `_afterUpdate()`  | After updating a record   |
| `_beforeDelete()` | Before deleting a record  |
| `_afterDelete()`  | After deleting a record   |
| `_afterRestore($record)` | After restoring a deleted record |

!!! warning "Hooks run inside the transaction"

    Ragnos opens a transaction, runs `_before*`, writes the record and its audit entry, runs `_after*`, and only then commits. Therefore:

    - Whatever you write to the database inside a hook is rolled back if something fails later: no half-saved data is left behind.
    - A `raise()` (or an exception, or a failing query) in `_after*` also rolls back the record that was just written.
    - Whatever leaves the database (emails, calls to other APIs, files) is **not** rolled back. Do it at the end of `_after*`, once all your writes have succeeded, or put it in a queue.

    If a query fails, Ragnos shows a clear message instead of the technical error, the same in MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird, and SQL Server: foreign key ("No se puede eliminar: hay otros registros que dependen de este." / "Uno de los valores relacionados no existe en su catálogo."), duplicate value, `NOT NULL`, text too long, number out of range, or invalid format. The details go to `writable/logs/`.

---

## Fundamental Tools and Concepts

Before writing specific functions, it is important to know the tools Ragnos provides inside hooks to work with the data and the application flow.

### 1. Basic Structure

The `_before*` hooks (Insert and Update) receive the `$data` array by reference, so you can modify values before they reach the database. If you do not need to modify any data, in some cases you can omit the argument or simply not use it.

```php
// Hook that manipulates data (by reference)
public function _beforeInsert(&$data)
{
    $data['creado_el'] = date('Y-m-d');
}
```

### 2. Accessing Values: `newValue()` and `oldValue()`

To make business logic easier, Ragnos provides helper functions to inspect the state of the data:

- **`newValue('field')`**: The value being saved (the request payload). In an `addSearch` field it is the key, not the text shown in the form.
- **`oldValue('field')`**: The original value already stored in the database (before the change). In `_beforeUpdate()` and `_afterUpdate()` it is read from the stored record, not from the request, so you can base a business rule on it. In an `addSearch` field it is the key. Computed fields (`query`) are not in the table: query them again if a rule depends on them.

| Helper       | Insert | Update | Delete |
| :----------- | :----: | :----: | :----: |
| `newValue()` |   ✅   |   ✅   |   ❌   |
| `oldValue()` |   ❌   |   ✅   |   ✅   |

!!! tip "Newly inserted ID in `_afterInsert()`"

    After an insert, `newValue('<primary key>')` returns the generated ID. Ragnos exposes it through the `setInputOverride()` helper instead of writing to `$_POST`. If your own hooks need to share a computed value with the rest of the save, use `setInputOverride('field', $value)`; values are cleared at the start of every save.

### 3. Detecting Changes: `fieldHasChanged()`

This is especially useful in updates, to run an action only when a specific field has actually been modified.

```php
if (fieldHasChanged('status')) {
    // Send a status change notification
}
```

The API and the MCP server let you send **only the fields that change**. A field the request doesn't mention did not change, so `fieldHasChanged()` answers `false`:

| The request brings | `fieldHasChanged('status')` |
| :----------------- | :-------------------------: |
| `status` with another value (or empty) | `true` |
| `status` with the same value | `false` |
| Other fields, without `status` | `false` |
| A new file, or the order to delete it (file fields) | `true` |

!!! warning "Don't compare `newValue()` with `oldValue()` by hand"

    `newValue('status')` returns `null` when the field is not in the request. `newValue('status') !== oldValue('status')` works in the form, which sends every field, but in a partial API update it sees a change that doesn't exist. `fieldHasChanged()` already tells the two cases apart.

### 4. Safe Interruption: `raise()`

If you need to stop an operation because of a business rule, use `raise()`. It stops the process and shows an error message to the user, preventing the CRUD operation from continuing.

```php
if (oldValue('locked') == 1) {
    raise('A locked record cannot be modified.');
}
```

!!! tip "Design Note"

    `raise()` is preferable to `throw new Exception` for logical validation errors ("soft errors") that the user must correct.

!!! note "Refactoring and Organization"

    Although Ragnos **does not force** you to create external classes for hook logic (you can write it directly in the controller), when **business rules become complex enough**, it is advisable to refactor them into dedicated **Models**, **Libraries**, or **Services**. This keeps your code organized, reusable, and easier to maintain.

---

## Insertion Hooks

These hooks run while new records are being created.

### `_beforeInsert(&$data)`

Runs **before** the INSERT. It receives `$data` by reference.

**Common uses:**

- Initializing automatic values (dates, UUIDs).
- Normalizing data (uppercase, formats).
- Custom validations on the payload.

```php
public function _beforeInsert(&$data)
{
    // Set the creation date manually
    $data['created_at'] = date('Y-m-d H:i:s');

    // Force the RFC (tax ID) to uppercase
    if (isset($data['rfc'])) {
        $data['rfc'] = strtoupper($data['rfc']);
    }
}
```

!!! tip "The next number"

    With a column that is the primary key or has a unique index, the hook can work out the next number with `MAX + 1`. If someone else takes that number a moment earlier, Ragnos undoes the attempt and calls `_beforeInsert()` again. So this hook can run more than once in a single save: leave emails and external calls for `_afterInsert()`.

### `_afterInsert()`

Runs **after** a successful INSERT, still inside the transaction.

**Common uses:**

- Writing related records (with the newly generated ID).
- Sending welcome notifications (at the end of the hook: they cannot be undone).

```php
public function _afterInsert()
{
    // newValue() with the primary key returns the newly generated ID
    log_message('info', 'New user registered with ID ' . newValue('usu_id'));
}
```

---

## Update Hooks

These hooks handle changes to existing records. This is where most complex business logic lives.

### `_beforeUpdate(&$data)`

Runs **before** the UPDATE. It receives `$data` with the fields to update.

**Common uses:**

- Validating state transitions.
- Recording edit metadata (`updated_by`).
- Protecting critical fields.

```php
public function _beforeUpdate(&$data)
{
    // Record who modified the record
    $data['updated_by'] = session('user_id');

    // Business rule: completed tasks cannot be reopened
    if (oldValue('status') === 'completed' && newValue('status') === 'pending') {
        raise('A completed task cannot be reopened.');
    }
}
```

### `_afterUpdate()`

Runs **after** a successful UPDATE, still inside the transaction.

**Common uses:**

- Invalidating caches.
- Recalculating dependent data in other tables.

```php
public function _afterUpdate()
{
    // If the credit limit changed, invalidate the account statements cache
    if (fieldHasChanged('creditLimit')) {
        \Config\Services::cache()->delete('estadosdecuenta');
    }
}
```

---

## Deletion Hooks

These hooks handle the removal of information.

### `_beforeDelete()`

Runs **before** the DELETE.

**Common uses:**

- Validating dependencies (manual referential integrity).
- Preventing system records from being deleted.

```php
public function _beforeDelete()
{
    // Protect the Administrator user (ID 1)
    if (oldValue('usu_id') == 1) {
        raise('The main administrator user cannot be deleted.');
    }

    // Check relationships manually (for example, orders entered by the user)
    $orders = db_connect()->table('orders_log')
        ->where('user_id', oldValue('usu_id'))
        ->countAllResults();

    if ($orders > 0) {
        raise('This record cannot be deleted because it has associated data.');
    }
}
```

### `_afterDelete()`

Runs **after** the DELETE, still inside the transaction.

**Common uses:**

- Cleaning up attachments (images, documents), at the end of the hook: a deleted file does not come back if the transaction fails.
- Activity logs.

```php
public function _afterDelete()
{
    log_message('info', 'Record deleted successfully.');
}
```

### `_afterRestore($record)`

Runs when an administrator [restores a deleted record](auditlog.md#restore-a-deleted-record) from the audit screen, inside the transaction. `$record` is the row that went back to the table. The insert hooks do **not** run, so the record doesn't get another number or get counted twice: redo here whatever your `_afterDelete()` undid. `raise()` cancels the restore.

```php
public function _afterRestore(array $record)
{
    $this->updateTotal($record['orderNumber']);
}
```

---

## Case Study: Password Hashing

This real example shows how to combine hooks to manage user passwords securely.

```php
// On create, the password is ALWAYS hashed
public function _beforeInsert(&$userData)
{
    $userData['usu_pword'] = \App\Libraries\Passwords::hash($userData['usu_pword']);
}

// On edit, it is hashed ONLY if the user typed a new password
public function _beforeUpdate(&$userData)
{
    if (isset($userData['usu_pword'])) {
        $userData['usu_pword'] = \App\Libraries\Passwords::hash($userData['usu_pword']);
    }
}
```

**Explanation:**

1. In `_beforeInsert`, the password always arrives as plain text, so it is hashed unconditionally.
2. In `_beforeUpdate`, the password only reaches `$userData` when the user typed a new one: a `password` field never sends the hash to the form, and if it is left empty it is not touched. That is why `isset()` is enough; `fieldHasChanged()` does not fit here: if the request brings an empty password, it compares it with the stored hash, reports a change, and you would hash an empty password.
3. `Passwords::hash()` uses PHP's `password_hash()` (bcrypt). Accounts created with earlier versions of Ragnos (md5) keep working, and their hash is upgraded automatically on their next login.

---

## UI Hooks

Ragnos also lets you step into the generated user interface.

### `_customFormDataFooter($id)`

Inserts HTML or scripts at the bottom of the edit form. It receives the identifier of the record being edited.

```php
protected function _customFormDataFooter($id)
{
    // Return a partial view
    return view('tienda/detalle_pedidos', ['orderId' => $id]);
}
```

For a new record `$id` is `'new'`; return `''` if there's nothing to show yet.

**In a master with details**, the footer isn't stacked below the tabs: it becomes the first tab, **Summary**, before the details (see [Master-detail](../datasets/maestro-detalle.md#the-footer-as-the-first-tab)). To change the label or go back to the previous behavior:

```php
$this->setFooterTab('Statistics'); // another label
$this->setFooterTab(false);        // below the form, as without details
```

---

## Best Practices

!!! success "Recommended"

    **Keep hooks small:** Complex logic belongs in Services or Libraries.

    **Document side effects:** If a hook changes another table, leave a clear comment.

    **Use `raise()`** for validation errors instead of hard exceptions.

!!! fail "To Avoid"

    **Do not replace the controller:** Hooks are meant to _extend_ the CRUD flow, not to rewrite it.

    **Be careful with manual SQL:** Use models whenever possible.

---

## Philosophy

Hooks in Ragnos let you **extend without breaking**:

- **Decoupling:** They keep hard business logic out of the generic CRUD mechanism.
- **Declarative:** They preserve the configuration-over-programming approach.
- **Maintainability:** They clearly separate "what to save" from "what to do when saving".

!!! quote "Ragnos Philosophy"

    **In Ragnos, hooks don't control the flow: they react to the domain.**
