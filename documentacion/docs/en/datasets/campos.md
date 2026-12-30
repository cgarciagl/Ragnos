# Supported Field Types in Ragnos

In Ragnos, dataset fields are defined using the `addField()` method. This method is a fundamental part of the configuration of an [`RDatasetController`](datasets.md).
Each field is a **declarative description** of how a domain attribute:

- Is validated
- Is displayed in forms
- Is displayed in grids
- Is persisted (or not) in the database

Ragnos uses this metadata to automatically generate forms, validations, listings, and CRUD behavior.

---

## 1. General Structure of `addField()`

```php
$this->addField('fieldName', [
    'label' => 'Visible label',
    'rules' => 'validation|rules',
    'type'  => 'type',
    'query' => 'SQL expression'
]);
```

### Common Parameters

| Parameter | Description                          |
| --------- | ------------------------------------ |
| `label`   | Text visible in forms and grids      |
| `rules`   | Validation rules (CI4 + Ragnos)      |
| `type`    | Field type (optional)                |
| `query`   | SQL expression for calculated fields |
| `tab`     | Tab name (optional)                  |
| `report`  | `false` removes it from the [advanced report](../avanzado/reportes_automaticos.md#which-fields-appear-as-filters); `true` includes a `hidden` field (optional) |

!!! tip "Using the `RFieldType` Enum (PHP 8.1+)"

    In addition to string type names (e.g. `'type' => 'dropdown'`), Ragnos supports the backed Enum `Ragnos\Models\Fields\RFieldType` for type assignments with full IDE autocompletion:

    ```php
    use Ragnos\Models\Fields\RFieldType;

    $this->addField('status', [
        'label'   => 'Status',
        'type'    => RFieldType::SELECT,
        'options' => ['A' => 'Active', 'I' => 'Inactive']
    ]);
    ```

    Some Enum cases keep a name that differs from the equivalent string type; Ragnos converts them for you:

    | Enum                         | Equivalent to                             |
    | :--------------------------- | :---------------------------------------- |
    | `RFieldType::SELECT`         | `'dropdown'`                              |
    | `RFieldType::CHECKBOX`       | `'switch'`                                |
    | `RFieldType::FILE`           | `'fileupload'`                            |
    | `RFieldType::IMAGE`          | `'imageupload'`                           |
    | `RFieldType::MONEY`          | `'text'` plus the `money` rule            |
    | The rest (`TEXT`, `DATE`…)   | The same name in lowercase                |

!!! tip "Validation Rules"

    Ragnos adopts the powerful CodeIgniter 4 validation engine. You can use rules such as `required`, `is_unique`, `min_length`, `valid_email`, etc.

    [Consult all available rules in the official CodeIgniter 4 documentation](https://codeigniter.com/user_guide/libraries/validation.html#available-rules)

!!! note "Simplified `is_unique` Validation"

    Unlike CodeIgniter 4, where `is_unique` usually requires parameters like `is_unique[table.field]`, Ragnos simplifies its usage: **you only need to specify the keyword `is_unique`**.

    The framework automatically detects which table and field are being operated on (using the definitions in `setTableName` and the field name in `addField`) to build the verification query. Additionally, it correctly handles exceptions when editing a record (auto-detecting the primary key defined with `setIdField` to ignore the current record).

    **Common Use Cases:**
    It is ideal for fields that must be unique across the system, such as:

    - **Email addresses** in a user registry.
    - **Usernames** or aliases.
    - **Product codes** (SKU) or barcodes.
    - **National ID** numbers.

### Tabbed Organization

Ragnos allows you to organize form fields into tabs to improve usability in extensive forms.
Simply add the `tab` key to the field configuration array with the desired tab name.

```php
$this->addField('basic_info', [ ... , 'tab' => 'General' ]);
$this->addField('technical_details', [ ... , 'tab' => 'Details' ]);
$this->addField('pricing', [ ... , 'tab' => 'Finance' ]);
```

- Fields without a defined tab will automatically be placed in a tab labeled **"General"**, the first one. Hidden fields (and the primary key) don't count: they don't create an empty "General" tab.
- If no field has a tab defined, the form will be displayed without tabs (classic behavior).
- If a validation error occurs in a field hidden by a tab, Ragnos marks every tab with errors with a red icon and opens the tab of the first error.

### Field Groups (`setFieldGroups`)

With many fields, it's clearer to declare the groups in one place, after the `addField()` calls:

```php
// app/Controllers/Tienda/Clientes.php
$this->setFieldGroups([
    'Datos generales' => ['customerName', 'contactFirstName', 'contactLastName', 'phone'],
    'Dirección'       => ['addressLine1', 'addressLine2', 'city', 'state', 'postalCode', 'country'],
    'Crédito'         => ['salesRepEmployeeNumber', 'creditLimit'],
]);
```

![Customers form in three tabs, above the Resumen, Órdenes and Pagos tabs](img/grupos_pestanas.jpg)

- The tabs follow the array order; it's the declarative form of the `tab` option.
- In a master with details, the field tabs live inside the form and the [Summary and detail tabs](maestro-detalle.md#the-footer-as-the-first-tab) below it; the form stays short.
- A field that doesn't exist throws an error naming it, so nothing fails silently.

With `'sections'` as the second argument, the groups are stacked as titled sections, all visible:

```php
// app/Controllers/Tienda/Productos.php
$this->setFieldGroups([
    'Producto'             => ['productName', 'productCode', 'productLine', 'productScale', 'productVendor', 'productDescription'],
    'Inventario y precios' => ['quantityInStock', 'buyPrice', 'MSRP'],
], 'sections');
```

![Products form in two sections](img/grupos_secciones.jpg)

Use tabs when the groups are looked at separately, and sections when the user fills in everything in one go and only needs visual order. When a field in another tab has an error, it looks like this:

![Dirección tab marked with the Ciudad error](img/grupos_error.jpg)

---

## 2. Text Field (string)

```php
$this->addField('customerName', [
    'label' => 'Name',
    'rules' => 'required'
]);
```

- Persistent
- Editable
- Free text

---

## 3. Multiline Text Field (`textarea`)

For long texts like descriptions or comments.

```php
$this->addField('productDescription', [
    'label' => 'Description',
    'type'  => 'textarea',
    'rules' => 'required'
]);
```

- **HTML Variant:** Use `type => 'htmltextarea'` to enable the native rich text editor. It includes paragraph styles, lists, alignment, indentation, tables, links, source view, and fullscreen mode. Content is cleaned twice: in the editor and, on save, on the server. That way, what arrives through the API, the import or MCP, which don't go through the editor, is cleaned too.
    - **Kept:** formatting such as paragraphs, headings, lists, tables, links, images and text styles (color, size, alignment, margins).
    - **Removed:** anything that can run code or cover the page: `<script>`, `<iframe>`, `<svg>`, video and audio, forms (their text stays), `on...` attributes, `javascript:` links and styles such as `position`.
    - **Content already stored doesn't change** until someone edits that field. To show old content in a view of your own, clean it as you print it: `<?= \Ragnos\Models\Fields\HtmlCleaner::clean($html) ?>`.
    - What a hook writes to `$data` is not cleaned: that is your code's decision.

---

## 4. Date and Time Field

Ragnos automatically handles date selection through native browser controls, without plugins or additional dependencies.

```php
$this->addField('orderDate', [
    'label' => 'Order Date',
    'type'  => 'datetime', // or 'date'
    'rules' => 'required'
]);
```

- Uses the browser's date picker.

---

## 5. Numeric Field

```php
$this->addField('postalCode', [
    'label' => 'Postal code',
    'rules' => 'required|numeric'
]);
```

- Persistent
- Editable
- Numeric

---

## 6. Monetary Field (`money`)

```php
$this->addField('creditLimit', [
    'label' => 'Credit limit',
    'rules' => 'required|money'
]);
```

- Custom validator
- Automatic normalization
- Financial use

---

## 7. Readonly Field

```php
$this->addField('Contacto', [
    'label' => 'Contacto',
    'rules' => 'readonly'
]);
```

- Visible
- Not editable

**How does it work?** Ragnos translates `readonly` into the internal rule `readonly_Ragnos[field]`, defined in the `RagnosRules` class. On save, it compares the received value with the record's original value (`fieldHasChanged()`); if someone altered it (for example, by tampering with the form or sending it through the API), validation fails with the message *"The field can not be modified."*. So `readonly` is not just visual: it is also enforced on the server.

Before writing, Ragnos checks again against the stored record, not against what the browser sends, and does the same for `disabled` fields:

| Operation | What happens to a `readonly` or `disabled` field |
| :-- | :-- |
| Update, same value or not sent | Nothing: the stored value stays |
| Update, another value | The save is rejected with the message above |
| Insert, the field has a `default` | The `default` is saved, even if the request brings another value |
| Insert, no `default` | Any value sent is rejected |

Your hooks can still change it with `$data['field'] = ...`.

!!! warning "Fields enabled by JavaScript"

    Don't use `disabled` on a field your JavaScript enables later: the server will reject what is typed. Declare a normal field and disable the control from your JavaScript.

---

## 8. Hidden Field

```php
$this->addField('Contacto', [
    'label' => 'Contacto',
    'rules' => 'readonly',
    'type'  => 'hidden'
]);
```

- Not visible in forms
- Useful for logic or UX

---

## 9. Calculated Field (`query`)

```php
$this->addField('Contacto', [
    'label' => 'Contacto',
    'rules' => 'readonly',
    'query' => "concat(contactLastName, ', ', contactFirstName)",
    'type'  => 'hidden'
]);
```

- Non-persistent (not a real column in the table)
- Dynamic SQL expression
- Read-only

---

## 10. Related Field (`addSearch`)

Links a field to another controller for selection (Foreign Key).

```php
$this->addSearch('salesRepEmployeeNumber', 'Tienda\\Empleados');
```

- Logical foreign key
- Opens in the same side drawer (Offcanvas) with navigation stack as detail forms (across forms, details, and reports).
- If the search returns a **single matching record**, it is selected automatically without requiring an extra click.
- If the user has `insert` or `update` permission on the related catalog, the search footer shows an **Edit** button to manage the catalog (for example, to create a missing record) and return to the search with the table refreshed.
- Dynamic selector (modal or autocomplete)
- On save, the key must be a record the user can see in the other dataset ([details](datasets.md#the-key-is-checked-on-save))
- Automatic JOIN handling

> **[See detailed explanation on Contextual Search and Reports in the Datasets Guide](datasets.md#relationships-between-datasets-addsearch)**

---

## 11. Primary Key Field

```php
$this->setIdField('customerNumber');
// Disable auto-increment if needed (e.g., for alphanumeric codes)
$this->setAutoIncrement(false);
```

- Dataset identity
- Mandatory
- Defaults to auto-increment

---

## 12. Dropdown Field (Enum)

- **Brief description:** A dropdown (enum) presents a closed set of options (key => label). The selected key is stored in the database; the label is used only for the interface.

- **Typical configuration:**
  - `type`: "dropdown"
  - `options`: associative array [value => label]
  - `default`: default key
  - `rules`: validate with CI4 rules (e.g. required, in_list)
  - Recommended for short and stable lists; for large volumes use `addSearch` (related selector).

- **Static Example:**

```php
$this->addField('status', [
    'label'   => 'Status',
    'type'    => 'dropdown',
    'options' => [
        'shipped'   => 'Shipped',
        'pending'   => 'Pending',
        'cancelled' => 'Cancelled'
    ],
    'default' => 'pending',
    'rules'   => 'required|in_list[shipped,pending,cancelled]'
]);
```

- **Dynamic Example (load from DB):**

```php
$rows = $this->db->table('categories')->select('id, name')->get()->getResultArray();
$options = array_column($rows, 'name', 'id');

$this->addField('categoryId', [
    'label'   => 'Category',
    'type'    => 'dropdown',
    'options' => $options,
    'rules'   => 'required|in_list[' . implode(',', array_keys($options)) . ']'
]);
```

- **Placeholder / empty option:** Add an entry with an empty key to force selection: `options => ['' => '(Select)'] + $options`.

- **Validation and Security:**
  - Use `in_list` to avoid disallowed values.
  - If options are dynamic, regenerate the list on each form load so `in_list` matches.

- **UX and Performance:**
  - Dropdown for <~20-30 options.
  - For relations with many rows, use `addSearch` or an autocomplete component.
  - If you need to select multiple values, prefer a multiselect component (or a relation type field); do not use a simple dropdown.

- **Internationalization:** Store stable keys and translate labels when generating options to facilitate language changes.

- **Persistence:** The stored value is the key; if you need to save the label, consider a calculated field or a view.

---

## 13. Switch Field (Boolean)

Renders a modern toggle switch. Ideal for boolean or status fields (active/inactive).

```php
$this->addField('isActive', [
    'label'   => 'Published',
    'type'    => 'switch',
    'default' => 1,          // Default value (checked)
    // Optional: Customize values (defaults are 1 and 0)
    'onValue' => 'Y',
    'offValue'=> 'N'
]);
```

- Handles `1/0` values (or custom).
- Modern UI (Bootstrap switch).

---

## 14. Pillbox Field (Tags)

Lets you manage a list of simple tags. It is stored in the database as a JSON array.

```php
$this->addField('tags', [
    'label' => 'Tags',
    'type'  => 'pillbox'
]);
```

- **Interface:** Text input that converts entries into "pills" upon pressing Enter or Comma.
- **Storage:** JSON Array (e.g., `["Red", "Sale"]`). Requires a `JSON` or `TEXT` field in DB.
- **Usage:** Simple categorization, keywords.

---

## 15. Multiselect Field (several options from a fixed list)

Like `dropdown`, but the user picks **one or more** options (with a search box and an "x" to remove each one).

```php
$this->addField('channels', [
    'label'   => 'Service channels',
    'type'    => 'multiselect', // or RFieldType::MULTISELECT
    'options' => [
        'WEB' => 'Online store',
        'TEL' => 'Phone',
        'WHO' => 'Wholesale',
    ],
]);
```

- The **keys** are stored separated by commas (`WEB,TEL`) in a text column (`VARCHAR`/`TEXT`).
- The grid and reports show the **labels** (`Online store, Phone`).
- If you need to query or count per option with SQL, or relate the options to another table, use a join table with [master-detail](maestro-detalle.md).

## 16. File Upload (`fileupload`)

Lets you upload general files to the server.

- **Persistence:** Saves the **relative path** of the file in the database (e.g., `assets/uploads/document.pdf`).
- **Smart Validation:** Automatically detects insert vs. update scenarios.
  - When editing, if the user does not upload a new file, the **previous file is preserved**.
  - If the field has file-specific rules (e.g., `max_size`, `ext_in`), they are automatically ignored if no new file is uploaded during an update, preventing validation errors.
- **Automatic Folder Creation:** If the destination path does not exist, the system attempts to create it recursively.

```php
$this->addField('attached_document', [
    'label'      => 'PDF Document',
    'type'       => 'fileupload',
    'uploadPath' => 'assets/docs/contracts',  // Destination folder (relative to public/)
    'rules'      => 'uploaded[attached_document]|ext_in[attached_document,pdf,docx]|max_size[attached_document,4096]'
]);
```

### Specific Parameters

| Parameter    | Description                                                                                      |
| ------------ | ------------------------------------------------------------------------------------------------ |
| `uploadPath` | Path relative to the public folder where files will be saved. Default: `assets/uploads`.         |
| `rules`      | Standard CodeIgniter 4 file validation rules (`uploaded`, `max_size`, `ext_in`, `mime_in`, etc). |
| `accept`     | (Optional) HTML `accept` attribute of the file picker, e.g. `'.pdf,.docx'`. It only filters the browser dialog; real validation comes from `ext_in` or `mime_in`. For `imageupload` it defaults to `image/*`. |
| `downloadExtensions` | (Optional) List of extensions that are normally blocked but that **this** field accepts, always serving them as a **download** (never opened in the browser). Useful for formats that are data, such as the XML of a CFDI invoice. See [Upload security](#upload-security). |
| `private` | (Optional) `true` stores the file **outside** `public/` and serves it only through a Ragnos route that checks login and record-level permissions. For sensitive data (invoices, IDs, contracts). Default `false`. See [Private files](#private-files). |

!!! warning "Important on `uploaded`"

    Although Ragnos handles optionality during editing, if you want the file to be **mandatory upon creation**, you must include the `uploaded[field]` rule. Ragnos will automatically remove it only when it is safe to do so (editing while keeping the previous file).

### Upload security

Uploaded files are stored inside the public folder (`public/`) and served by the web server **directly**, without going through CodeIgniter's filters. That is why Ragnos protects uploads automatically, with no configuration on your part:

- **Code the server would execute** (`.php`, `.phtml`, `.phar`, `.cgi`, `.pl`, `.py`, `.sh`, `.asp`, `.aspx`, `.jsp`, `.htaccess`…) is **always rejected**. There is no way to enable it.
- **Files the browser interprets as a page** (`.html`, `.htm`, `.xhtml`, `.svg`, `.xml`, `.xsl`, `.mhtml`…) are rejected **by default**, because a `.svg` or `.html` containing a script, opened by its URL, would run code in your application's origin (stored XSS).
- The check is not based on the file name's extension alone: Ragnos inspects the client extension, the one it derives from the **real content** (finfo) and the MIME type, so renaming a malicious file does not help.

When the data itself is one of those renderable formats (for example, the **XML of a CFDI invoice**), you can allow it on a specific field with `downloadExtensions`:

```php
$this->addField('cfdi', [
    'label'              => 'Invoice XML (CFDI)',
    'type'               => 'fileupload',
    'uploadPath'         => 'assets/docs/cfdi',
    'downloadExtensions' => ['xml'],   // default: nothing allowed
]);
```

When enabled:

- The file is accepted **only if all** of its detected extensions are on the allow list (renaming a `.php` to `.xml` still does not get through).
- Server executables (`.php`, `.htaccess`…) are **never** allowed, even if you list them; they are dropped and a warning is logged.
- Ragnos drops a `.htaccess` file in the upload folder that forces those types to be **downloaded** instead of opened (`Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`) and turns the PHP engine off. The file therefore never executes, not even when opened by its direct URL.

!!! danger "Nginx does not read `.htaccess`"

    The `.htaccess` Ragnos generates **only protects Apache**. Nginx serves `public/` directly and ignores `.htaccess` files, so **without an equivalent rule the file is NOT delivered as a download** and would open in the browser again. If you use Nginx and enable `downloadExtensions`, add a rule like this by hand in the site's `server` block:

    ```nginx
    # Serve as a download the files the browser would interpret.
    location ~* ^/assets/.*\.(xml|xsl|xslt|svg|svgz|html?|xht|xhtml|shtml|mht|mhtml|hta|swf)$ {
        types { }
        default_type application/octet-stream;
        add_header Content-Disposition "attachment" always;
        add_header X-Content-Type-Options "nosniff" always;
    }
    ```

    Adjust the path (`/assets/...`) to match your `uploadPath`. Images and PDFs are not affected.

### Private files

The blocking above stops an uploaded file from *executing* code. But there is another risk: a file stored in `public/` is served by the web server **to anyone who has the URL**, without logging in, even if the record it belongs to is protected. For sensitive data (invoices, IDs, contracts) that is not enough.

Mark the field as `private` to store it **outside** `public/` (in `writable/uploads/`) and serve it only through a Ragnos route that checks login and permissions:

```php
$this->addField('id_document', [
    'label'   => 'Official ID',
    'type'    => 'fileupload',
    'private' => true,
]);
```

With a private field:

- The file is stored in `writable/uploads/<uploadPath>`, which the web server does not expose. **There is no direct URL.**
- The only way in is the route `<dataset>/file/<id>?f=<field>`, which before serving anything checks that the user is **logged in** (`checkLogin()`) and that the **record is visible** to them (`_isRecordVisible()`, which applies `_filters()`). If not, it returns 404 without revealing whether the file exists.
- The stored path is resolved with `realpath()` inside the field's folder, so a tampered value like `../../.env` cannot escape it.
- Documents are served as a **download** (`attachment` + `nosniff`); images inline with their real type so they can be previewed in the form.
- No Nginx rule is needed: since the file is never served raw, the web-server concern disappears for private fields.

!!! tip "Making an existing field private"

    Switching a field to `private` does not move files already in `public/`. To move them to the private folder use:

    ```bash
    php spark ragnos:uploads-migrate Tienda/Facturas id_document --dry-run
    php spark ragnos:uploads-migrate Tienda/Facturas id_document
    ```

    `ragnos:doctor` warns if the private folder ends up inside the public root due to misconfiguration.

---

## 17. Image Upload (`imageupload`)

A specialization of `fileupload` optimized for images.

- **Preview:** Shows an immediate preview of the selected image before saving.
- **Visualization:** Displays the currently stored image if it exists.
- **Validation:** Identical to `fileupload`, compatible with `is_image`, `max_dims`, etc.

```php
$this->addField('profile_photo', [
    'label'      => 'Avatar',
    'type'       => 'imageupload',
    'uploadPath' => 'assets/img/users',
    'rules'      => 'is_image[profile_photo]|max_size[profile_photo,2048]',
    'accept'     => 'image/*' // HTML attribute for input file
]);
```

!!! tip "Making the image optional"

    If you want the image to be optional even when creating the record, simply **omit** the `uploaded` rule.

    ```php
    'rules' => 'is_image[profile_photo]' // Optional, but if something is uploaded, it must be an image
    ```

---

## 18. Custom Validation Rules

Ragnos inherits CodeIgniter 4's ability to define custom validation rules. If you need a validation that doesn't exist by default (for example, validating a specific ID format or checking against an external service), follow these steps:

### 1. Create the rule class

Create a file in the `app/Validation/MyCustomRules.php` directory (you will need to create the folder if it doesn't exist):

```php
namespace App\Validation;

class MyCustomRules
{
    public function even_number(string $str, string &$error = null): bool
    {
        if ((int)$str % 2 !== 0) {
            $error = "The {field} field must be an even number.";
            return false;
        }
        return true;
    }
}
```

### 2. Register the rule

Edit `app/Config/Validation.php` to include your new class in the `$ruleSets` array:

```php
public array $ruleSets = [
    // ... existing CodeIgniter rules
    \Ragnos\Controllers\RagnosRules::class, // Keep it: implements 'readonly'
    \App\Validation\MyCustomRules::class,
];
```

### 3. Use the rule in the Dataset

Now you can use your custom rule in the `addField()` method of your controller:

```php
$this->addField('quantity', [
    'label' => 'Even Quantity',
    'rules' => 'required|even_number'
]);
```

---

**In Ragnos, fields are domain declarations, not simple inputs.**

---

## 19. Summary

| Type             | Persistent | Editable |
| ---------------- | ---------- | -------- |
| Text             | Yes        | Yes      |
| Multiline Text   | Yes        | Yes      |
| Date / Time      | Yes        | Yes      |
| Numeric          | Yes        | Yes      |
| Money            | Yes        | Yes      |
| Switch (Boolean) | Yes        | Yes      |
| Pillbox (Tags)   | Yes (JSON) | Yes      |
| Multiselect      | Yes (keys) | Yes      |
| File Upload      | Yes (Path) | Yes      |
| Image Upload     | Yes (Path) | Yes      |
| Readonly         | Depends    | No       |
| Hidden           | Depends    | No       |
| Calculated       | No         | No       |
| Relation         | Yes        | Yes      |
| Dropdown         | Yes        | Yes      |
| PK Key           | Yes        | Yes      |
