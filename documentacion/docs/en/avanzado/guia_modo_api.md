# Usage Guide: Ragnos API Mode

**Ragnos Framework** supports hybrid controllers. This means same controller serving admin panel (HTML) can work as **RESTful API** (JSON) without extra code.

---

## 📋 Prerequisites

1. **Access token:** request it with the user name and password, as explained below.
2. **Endpoint:** URL is same as used in browser (e.g. `https://your-site.com/tienda/productos`).

---

## Authenticate with API Mode and get token

To use API Mode, first authenticate and obtain token. Send POST request to login endpoint with credentials.
**Request:**

```http
POST /admin/login
Headers:
  Content-Type: application/json
  Accept: application/json
Body (JSON):
{
    "usuario": "admin",
    "pword": "your_password"
}
```

**Response (200 OK):**

```json
{
  "status": "success",
  "message": "Login successful",
  "token": "4984656be2ff893362b3b023d0b55df74494fb87552916031143e6431e8d9a7c.6a5c1e80",
  "expires_at": "2026-08-18T00:46:56+00:00",
  "user_id": "1",
  "user_name": "Administrador",
  "user_group": "Administrador"
}
```

You get a token to use in headers for future API requests.

After 5 wrong passwords the login answers **429** for 15 minutes, with the seconds to wait in the `Retry-After` header ([details](autenticacion_integrada.md#password-attempt-limit)). Store the token and reuse it: don't sign in on every request.

### Token Expiration

The token is valid for **30 days** from the moment it is issued; `expires_at` tells until when (`null` if it doesn't expire). It also stops working if the user signs in again (on the web too), signs out, changes the password, or the account is deactivated. In every case the API answers **401**: the client must sign in again and repeat the request.

Change the lifetime in `app/Config/RagnosConfig.php`; it also applies to tokens already issued:

```php
public int $apiTokenLifetime = 7776000; // 90 days, in seconds (0 = never expires)
```

The database only stores the token's SHA-256 fingerprint, so it can't be looked up again: a client that loses it requests another. To issue one from the server, for example in a command of yours, use `\Ragnos\Auth\ApiToken::issue($userId)`, which returns it only once and revokes the previous one. With Shield, tokens belong to Shield ([details](autenticacion_integrada.md)).

## 🔐 Authentication and Headers

To activate "API Mode", client **must** send following HTTP headers. If not sent, Ragnos responds with HTML.

| Header             | Value               | Description                                          |
| :----------------- | :------------------ | :--------------------------------------------------- |
| `Accept`           | `application/json`  | **Mandatory.** Tells Ragnos you want JSON, not HTML. |
| `Authorization`    | `Bearer YOUR_TOKEN` | **Mandatory.** Your security token.                  |
| `Content-Type`     | `application/json`  | Necessary when sending data (POST/PUT).              |
| `X-Requested-With` | `XMLHttpRequest`    | Identifies the request as AJAX/Fetch.                |

---

## 🛠️ Reference Implementation (Fetch API)

To make it easier to consume the API, we recommend using a "wrapper" around fetch, as seen in the `apitest/app.js` example:

```javascript
async function apiCall(endpoint, options = {}) {
  const { method = "GET", body = null, token = null, params = {} } = options;
  let url = `${API_BASE}/${endpoint}`;

  // Query Parameters
  const searchParams = new URLSearchParams();
  for (const [key, val] of Object.entries(params)) {
    if (val) searchParams.set(key, val);
  }
  if (searchParams.toString()) url += "?" + searchParams.toString();

  const headers = {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  };

  if (token) headers["Authorization"] = `Bearer ${token}`;

  const fetchOptions = { method, headers };

  if (body && (method === "POST" || method === "PUT")) {
    headers["Content-Type"] = "application/json";
    fetchOptions.body = JSON.stringify(body);
  }

  const response = await fetch(url, fetchOptions);
  return await response.json();
}
```

---

## 📡 Endpoints and Operations

Assume your controller is `Tienda/Productos` (the demo store's products controller).

### 1. List Records (GET)

Gets list of data applying grid filters.

**Request:**

```http
GET /tienda/productos
Headers:
  Accept: application/json
  Authorization: Bearer xyz123
```

**Response (200 OK):**

```json
{
  "status": 200,
  "data": [
    { "id": 1, "name": "Laptop", "price": "$1,500.00" },
    { "id": 2, "name": "Mouse", "price": "$20.00" }
  ],
  "count": 2,
  "total": 122
}
```

Each row holds the `setTableFields()` columns plus the primary key, with values formatted as in the grid (money, dates, the text of relations), but long texts are not cut. To get a record's original values, use `getRecordByAjax`, which returns only the declared fields and the primary key (never other table columns or `password` fields).

#### Pagination, Search, and Sorting Parameters

Ragnos internally uses the **DataTables** parameter format to handle grid data querying from the API. This allows for smooth integration with frontend components. When making `GET` requests to list records, you can pass the following parameters in the URL Query String:

- **Pagination:**
  - `start`: The starting offset index to fetch records from (e.g., `0` for page 1, `10` for page 2 if the limit is 10).
  - `length`: The number of records to fetch per page (Limit). The default is 10.
- **Search:**
  - `search[value]`: A text string to search for matches across all enabled fields in the controller. The `%` and `_` characters are matched literally (they do not act as SQL wildcards).
- **Sorting:**
  - `order[0][name]`: (Recommended) The name of the database column to sort by (e.g., `date`, `name`, `id`).
  - `order[0][dir]`: The sorting direction, either `asc` (ascending) or `desc` (descending).

##### JavaScript Implementation Example (Fetch)

Inspired by the `apitest` example, here's how you can dynamically build the parameters:

```javascript
const ITEMS_PER_PAGE = 10;
const currentPage = 1;
const searchTerm = 'Laptop';
const sortField = 'price';
const sortDir = 'desc';

const params = {
    start: (currentPage - 1) * ITEMS_PER_PAGE,
    length: ITEMS_PER_PAGE,
    'search[value]': searchTerm,
    'order[0][name]': sortField,
    'order[0][dir]': sortDir
};

// Convert object to Query String
const queryString = new URLSearchParams(params).toString();
const url = `/tienda/productos?${queryString}`;

const response = await fetch(url, {
    headers: {
        'Accept': 'application/json',
        'Authorization': `Bearer ${token}`,
        'X-Requested-With': 'XMLHttpRequest'
    }
});
const result = await response.json();
console.log('Data:', result.data); // Records
console.log('Total:', result.total); // Total filtered for pagination
```

---

### 2. Create Record (POST)

**Request:**

```http
POST /tienda/productos/save
Headers:
  Content-Type: application/json
  Accept: application/json
  Authorization: Bearer xyz123

Body (JSON):
{
    "name": "Mechanical Keyboard",
    "price": 85.50,
    "stock": 10
}
```

**Response (201 Created):**

```json
{
  "status": 201,
  "message": "Record created successfully.",
  "data": {
    "id": 15
  }
}
```

---

### 3. Update Record (POST/PUT)

In Ragnos, updates are handled by the same `save` endpoint. The difference is that you **must include the ID** (primary key): if the record exists, it is updated. Only the fields you send are changed; the rest keep their values.

**Request:**

```http
POST /tienda/productos/save
Headers: ...

Body (JSON):
{
    "id": 15,
    "price": 90.00
}
```

**Response (200 OK):**

```json
{
  "status": 200,
  "message": "Record updated successfully.",
  "data": { "id": 15 }
}
```

#### Relational Fields (SearchFields)

If your controller uses `addSearch()` for related fields (e.g., `customerNumber` which opens a Customer lookup), in **API Mode** you can simply send the raw ID of the relationship in the corresponding field.

Ragnos will automatically process the value without the internal prefixes used by the web interface.

The ID must be a record the token's user can see in the related dataset (read permission and `_filters()`); otherwise the response is a validation error on that field. Resending the key the record already had, unchanged, is always accepted. See [The Key Is Checked on Save](../datasets/datasets.md#the-key-is-checked-on-save).

**Payment Example with Relation:**

```json
{
  "customerNumber": 103,
  "checkNumber": "ABC-123",
  "paymentDate": "2024-03-24",
  "amount": 500.0
}
```

---

### 4. Delete Record (POST/DELETE)

Can send ID in URL or JSON body.

**Option A (URL):** `POST /tienda/productos/delete/15`

**Option B (JSON Body):**

**Request:**

```http
POST /tienda/productos/delete
Headers: ...

Body (JSON):
{
    "id": 15
}
```

**Response (200 OK):**

```json
{
  "status": 200,
  "message": "Record deleted successfully"
}
```

---

### 5. Import Records (POST multipart)

If the dataset has `setCanImport(true)`, it accepts a CSV or XLSX file at `POST /<dataset>/import`, as `multipart/form-data`:

| Field | Value |
|---|---|
| `archivo` | The `.csv` or `.xlsx` file (10 MB max; first row = headers). |
| `Ragnos_import_mode` | `preview` (default), `validate` or `import`. |
| `Ragnos_import_map` | Optional. JSON `{"field": columnIndex}` starting at 0. Without it, Ragnos uses the mapping suggested from the headers. |
| `Ragnos_import_type` | Optional. Mode: `append` (default), `update`, `append_update`, `append_without_update`, `delete` or `copy`. `delete` and `copy` only if the dataset turns them on with `setImportModes()`. Each needs its permission (see [Import modes](../datasets/datasets.md#import-modes)). |
| `Ragnos_import_keys` | Optional. Key fields to find each record, as JSON (`["productCode"]`) or comma-separated. Without it, the primary key if the file has it, or an `is_unique` field. |

```bash
curl -X POST https://your-domain.com/tienda/productos/import \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -F archivo=@productos.csv -F Ragnos_import_mode=import
```

Update prices by code and add the new products:

```bash
curl -X POST https://your-domain.com/tienda/productos/import \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -F archivo=@precios.xlsx -F Ragnos_import_mode=import \
  -F Ragnos_import_type=append_update -F Ragnos_import_keys=productCode
```

- `preview` returns `headers`, the first 5 rows (`preview`), `total`, the importable fields (`fields`, with `keyOnly` for the auto-increment key and `unique`), the suggested mapping (`mapping`), the modes the user can use (`types`) and the suggested keys (`keys`).
- `validate` checks every row without saving. `import` validates and, if everything is valid, saves it all in a single transaction.
- Both answer `{"result": "ok", "total": 120, "imported": 120, "inserted": 100, "updated": 20, "deleted": 0, "skipped": 0, "errors": []}`. In `validate`, the counts say what *would* happen (`imported` is 0); in `import`, what was done (`imported` = inserted + updated). On errors they answer **422** and `errors` holds `{row, field, message}` for each problem (`row` is the file's row number, counting the header as row 1); nothing is saved.
- If the dataset does not allow import the answer is **403**; with no file or an unreadable file, **400**.

---

### 6. Bulk Actions (POST)

If the dataset has `setBulkActions()` or `addBulkAction()`, it accepts `POST /<dataset>/bulk`:

| Field | Value |
|---|---|
| `Ragnos_bulk_action` | `delete`, `export` or the name of a custom action. |
| `ids` | List of primary keys (JSON array, or `ids[]` in a form). 1000 max. |

```bash
curl -X POST https://your-domain.com/tienda/ordenes/bulk \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"Ragnos_bulk_action": "marcarEnviadas", "ids": [10420, 10421]}'
```

Each record is processed in its own transaction. The answer is **200** with the summary:

```json
{ "result": "error", "action": "marcarEnviadas", "total": 2, "done": 1,
  "errors": [{ "id": "10421", "message": "Está cancelada; no se puede enviar." }] }
```

`result` is `ok` when there were no errors. With `export`, the answer has the rows in `data`, with the grid columns. An action the dataset does not have answers **400** (or **403** if it has no bulk actions); with no `ids`, **400**.

---

## ⚠️ Error Handling

If something fails (validation or server), Ragnos returns appropriate HTTP status and error JSON.

Example: Validation Error (400 Bad Request)

```json
{
  "status": 400,
  "error": 400,
  "messages": {
    "price": "Price field is required.",
    "stock": "Stock field must be numeric."
  }
}
```

Example: Invalid Token (401 Unauthorized)

```json
{
  "error": "Unauthorized"
}
```

### Conflicts (409)

An API update saves what it sends, even if someone else changed that field a moment earlier. If your client shows a form, also send the value the field had when you read it, with the `Ragnos_value_ant_` prefix (for an `addSearch` field, `Ragnos_id_<field>` and `Ragnos_value_ant_Ragnos_id_<field>`):

```json
{ "customerNumber": 112, "phone": "702 555 2222", "Ragnos_value_ant_phone": "702 555 1838" }
```

If the database already holds another value, Ragnos saves nothing and answers **409 Conflict**:

```json
{
  "status": 409,
  "error": 409,
  "messages": { "general_error": "Someone else changed this record while you were editing it: Phone. Nothing was saved." },
  "conflicts": [
    { "field": "phone", "label": "Phone", "current": "702 555 1111", "currentText": "702 555 1111", "yoursText": "702 555 2222" }
  ]
}
```

To save anyway, repeat the request with `Ragnos_value_ant_phone` equal to `current`.

---

## 💻 Client Examples

### JavaScript (Fetch)

```javascript
const token = "YOUR_API_TOKEN";

// Example: Save product
fetch("https://yoursite.com/tienda/productos/save", {
  method: "POST",
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
    Authorization: `Bearer ${token}`,
  },
  body: JSON.stringify({
    name: "4K Monitor",
    price: 300,
  }),
})
  .then((response) => response.json())
  .then((data) => console.log(data))
  .catch((error) => console.error("Error:", error));
```

### cURL (Terminal)

```bash
curl -X GET https://yoursite.com/tienda/productos   -H "Accept: application/json"   -H "Authorization: Bearer YOUR_API_TOKEN"
```

## CORS: Frontends on Another Domain

If your client runs on another origin (for example, Vue at `http://localhost:5173`), the browser first sends an `OPTIONS` (*preflight*) request and blocks the call if Ragnos does not answer with CORS headers. Ragnos ships CodeIgniter's `cors` filter ready but switched off. To enable it:

```php
// app/Config/Cors.php
public array $default = [
    'allowedOrigins'         => ['http://localhost:5173', 'https://app.mycompany.com'],
    'allowedOriginsPatterns' => [],
    'supportsCredentials'    => false,
    'allowedHeaders'         => ['Authorization', 'Content-Type', 'Accept'],
    'exposedHeaders'         => [],
    'allowedMethods'         => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
    'maxAge'                 => 7200,
];

// app/Config/Filters.php
public array $globals = [
    'before' => ['cors', 'csrf' => ['except' => ['admin/login']]],
    'after'  => ['secureheaders', 'cors'],
];
```

The preflight gets `204` with `Access-Control-Allow-Origin`, and normal responses carry the same header. Don't use `'*'` for an API with private data, and keep `supportsCredentials` set to `false`: the API authenticates with the token, not cookies. Requests with `Authorization: Bearer` don't need a CSRF token (see [Configuration](../fundamentos/configuracion.md#security-csrf-and-secure-headers)).

## OpenAPI documentation

Ragnos generates an OpenAPI 3.1 specification from the controllers registered in `RagnosConfig`:

- JSON: `GET /api/openapi.json`
- YAML: `GET /api/openapi.yaml`
- Local Swagger UI: `GET /api/docs`

The [Chrome extension](../herramientas/devtools.md) shows that same information, modules and fields, inside the developer tools.

The documentation is public by default in development. In production it requires an administrator session unless `Ragnos_openapi_public` is explicitly enabled. Business endpoints continue to require `Authorization: Bearer YOUR_API_TOKEN`.

To include a controller, add its class, path and tag to `Ragnos_openapi_controllers`. Fields, rules, types, CRUD operations and pagination parameters are inferred automatically. Exceptions can be added from the controller:

```php
public function getOpenApiDefinition(): array
{
    return [
        'paths' => [
            '/tienda/productos' => [
                'get' => [
                    'description' => 'List of available products.',
                ],
            ],
        ],
    ];
}
```

You can also validate or export the specification from the CLI:

```bash
php spark ragnos:openapi --format json --output writable/openapi.json
php spark ragnos:openapi --format yaml --output writable/openapi.yaml
```

## Bundled Test Client (`apitest/`)

The repository includes, in the `apitest/` folder, a small web app (HTML + JavaScript, no build step) for testing API mode without installing Postman or writing code. It is not in the ZIP or in the Composer installation: download the folder from [GitHub](https://github.com/cgarciagl/Ragnos/tree/main/apitest) and copy it to the root of your project. The tool:

- Logs in and obtains the Bearer token.
- Reads the OpenAPI specification and automatically discovers the published datasets.
- Lets you list with pagination and search, create, edit, delete and query the history (`history/{id}`) of records.
- Keeps the latest requests so you can review them.

Open it in the browser at `http://localhost/your-project/apitest/`. By default it points to `../public/index.php`; if your API lives at another URL, edit `apitest/config.js` or define `window.RAGNOS_API_BASE` before loading it:

```html
<script>window.RAGNOS_API_BASE = 'https://api.my-domain.com';</script>
```

!!! warning "Production"
    `apitest/` is a development tool. Do not deploy it to production servers.
