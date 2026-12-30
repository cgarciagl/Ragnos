# ⚡ JavaScript Functions and `Ragnos` Namespace

This document describes the utility functions `getValue` and `getObject`, as well as the unified `window.Ragnos` namespace architecture used in the project for asynchronous requests, table manipulation, and UI components.

!!! info "Global `Ragnos.*` Namespace"

    All client utility functions and JavaScript components are cleanly organized under the unified `window.Ragnos` namespace:

    - `Ragnos.Http`: AJAX requests and redirects (`getValue`, `getObject`, `postFormData`, `fixUrl`, etc.).
    - `Ragnos.UI`: Toast notifications, Modals, and visual feedback (`showToast`, `showModal`, `cierraModal`, `mostrarCargando`, etc.).
    - `Ragnos.Table`: DataTables and table export/totals (`destroyDataTable`, `ponTablaPaginada`, `exportToExcel`, etc.).
    - `Ragnos.DOM`: DOM manipulation and helpers (`onReady`, `getElement`, `debounce`, `moneyFormat`, etc.).
    - `Ragnos.Search`, `Ragnos.Editor`, `Ragnos.Utils`, `Ragnos.Stack`: Core `ragnos.js` components.

    For 100% backward compatibility, all functions and classes remain available as direct global aliases (`getValue`, `showToast`, `RagnosSearch`, etc.).

## `getValue(url, params, callback)`

Performs a `POST` HTTP request to a specified URL and returns the response as plain text.

### Parameters

- **`url`** (string): The URL to request. Internally processed with `fixUrl`, so it can be a relative path.
- **`params`** (object, optional): An object with parameters sent in the request body (encoded as `application/x-www-form-urlencoded`).
  - In addition to data, this object accepts special configurations:
    - `timeout` (number): Max wait time in milliseconds (default: 12000).
    - `retryAttempts` (number): Number of attempts in case of failure (default: 1).
    - `retryDelay` (number): Delay between attempts in milliseconds (default: 1000).
- **`callback`** (function, optional): A function executed upon request completion. Receives two arguments: `(response, error)`.

### Return

- If `callback` is provided, the function returns nothing and result is handled in the callback.
- If **no** `callback` is provided, returns a `Promise` that resolves with the response text or rejects with an error.

### Reference Examples

!!! tip "Modernize your code"

    Although callbacks are supported, we strongly recommend using `async/await` syntax for cleaner and more readable code, avoiding "callback hell".

**Basic Usage with Promises (Async/Await):**

```javascript
try {
  const responseText = await getValue("controller/method", { id: 123 });
  console.log("Server response:", responseText);
} catch (error) {
  console.error("An error occurred:", error);
}
```

**Usage with Callback:**

```javascript
getValue("controller/method", { user: "juan" }, function (response, error) {
  if (error) {
    console.error("Error:", error);
  } else {
    console.log("Response:", response);
  }
});
```

**Timeout and Retry Configuration:**

```javascript
const params = {
  data: "value",
  timeout: 5000, // Wait max 5 seconds
  retryAttempts: 3, // Retry up to 3 times if it fails
};

try {
  const res = await getValue("api/data", params);
} catch (e) {
  console.error("Failed after 3 attempts");
}
```

---

## `getObject(purl, pparameters, callbackfunction)`

A wrapper function for `getValue`. Performs the request and automatically tries to parse the response as a JSON object.

### Parameters

- **`purl`** (string): The URL to request.
- **`pparameters`** (object): Object with parameters to send.
- **`callbackfunction`** (function, optional): Callback function receiving `(object, error)`.
  - `object`: The parsed JSON result if successful (or `null` if error).
  - `error`: Error object if request failed or JSON is invalid (or `null` if successful).

### Return

- If `callbackfunction` is used, returns nothing explicit.
- If **no** `callbackfunction` is used, returns a `Promise` resolving with the parsed JavaScript object or rejects with error.

### Reference Examples

**Basic usage to get JSON data:**

```javascript
// Suppose server returns: {"name": "Ragnos", "version": 1.0}
try {
  const data = await getObject("api/config", { module: "admin" });
  console.log("System Name:", data.name);
} catch (error) {
  console.error("Error getting config:", error);
}
```

**Usage with Callback:**

```javascript
getObject("customers/search", { q: "Company X" }, function (customers, error) {
  if (error) {
    alert("Search error");
    return;
  }

  // 'customers' is already a JS array or object
  customers.forEach((c) => console.log(c.name));
});
```

---

## `Ragnos.Http.csrfHeaders(headers)`

CSRF protection is active: every browser `POST`, `PUT`, `PATCH`, or `DELETE` must carry the token (otherwise it gets 403). `getValue()`, `getObject()`, `exportToExcel()`, and `redirectByPost()` send it on their own. In your own `fetch()` calls, add the header with `csrfHeaders()`, which takes your headers and adds the token's:

```javascript
await fetch(base_url + "process/tasks/archive", {
  method: "POST",
  headers: Ragnos.Http.csrfHeaders({ "Content-Type": "application/json" }),
  body: JSON.stringify({ ids: [12, 15] }),
});
```

The token is in `Ragnos_csrf_token` (`{ name, header, hash }`), published by the Ragnos template.

## `RagnosSearch` and Related Classes

The `RagnosSearch` class and its helper methods provide a standardized interface for performing searches on inputs, integrating GUI (buttons) and result handling.

### `RagnosSearch.setupSimpleSearch(element, route, params, callback)`

Static method to configure simple search on an existing input. Transforms input by adding or reusing search and clear buttons within an `.input-group`, ensuring idempotency via the `Ragnosffied` class marker.

#### Parameters

- **`element`** (string | DOM Element): CSS selector or input DOM element where search will be enabled.
- **`route`** (string): Server URL (Controller/Method) to process search.
- **`params`** (object): Additional configuration.
  - `canSetToNull` (boolean): Defines if "X" button is shown to clear field (Default: `true`).
- **`callback`** (function, optional): Function executed after a search or field clear. Receives input DOM element as argument `e`.

#### Return

- Returns configured `HTMLInputElement` (or `null` if element is invalid). Returns early if control was already marked with `Ragnosffied`.

#### Key Features

- **Idempotency (`Ragnosffied`)**: Prevents duplicate event listeners and buttons if invoked multiple times on the same input.
- **Search via Button and `Enter` Key**: Clicking the search icon or pressing `Enter` executes search with current value (`input.value`) and prevents unintended form submissions.
- **State & Hidden Fields Synchronization**: Clearing input or clicking "X" button resets `input.ragnosSearchData = null` and wipes associated hidden input fields.
- **Convention Hook Support**: Automatically looks up and triggers global `_{id}OnSearch(control)` or `_{name}OnSearch(control)` functions in `custom.js` when search or clear actions complete.

#### Usage Example

```javascript
RagnosSearch.setupSimpleSearch(
  document.querySelector("#myInput"),
  "admin/users/search",
  {},
  function (e) {
    // Result data is attached to the DOM element
    const result = e.ragnosSearchData;

    if (result) {
      console.log("Selected ID:", result.id);
      console.log("Name:", result.name);
      // Assign value to visible input
      e.value = result.name;
    }
  },
);
```

---

### `new RagnosSearch(element, params)`

Native class for complex searches, typically linked to a standard system controller (`RagnosController`) implementing `searchByAjax` and supporting structured filters.

#### Parameters (`params`)

Configuration object with:

- **`controller`** (string): Name of controller managing search (e.g. `'users'`, `'products'`). System searches `controller/searchByAjax`.
- **`filter`** (string): Base64 string containing JSON array of filters.
  - Structure: `Base64( JSON_String([ {field, op, value}, ... ]) )`.
- **`callback`** (function): Function to execute on result selection.
- **`canSetToNull`** (boolean): (Optional) Allows clearing the field.

#### Usage Example

```javascript
new RagnosSearch(document.querySelector("#advancedSearchInput"), {
  controller: "users", // Searches in: users/searchByAjax

  // Filter: Active users (usu_activo = 'S') and group 2
  filter: btoa(
    JSON.stringify([
      { field: "usu_activo", op: "=", value: "S" },
      { field: "usu_grupo", op: "=", value: 2 },
    ]),
  ),

  callback: function (e) {
    const data = e.ragnosSearchData;
    console.log("Received data:", data);

    if (data && data.id) {
      // Custom logic
    }
  },
});
```

---

## System Hooks and Functions in `custom.js`

The `custom.js` file is the designated place for application-specific logic, including "hooks" (handlers) the system automatically invokes based on naming conventions. This allows extending search and table functionality without modifying core.

### Hook Naming Convention

System automatically detects global functions with specific naming patterns to execute actions after events.

#### 1. Search Hooks (`_FieldNameOnSearch`)

It runs automatically after a `RagnosSearch` control completes a selection.

- **Pattern:** `_{input_id}OnSearch`
- **Parameter:** Receives the control's DOM element (input).
- **Usage:** Ideal for filling other form fields based on search result.

**System Example (`_productCodeOnSearch`):**
When a product is selected in `productCode` input, this function finds `priceEach` input in order detail and assigns MSRP.

```javascript
// Activated when selecting something in <input id="productCode" ...>
function _productCodeOnSearch(control) {
  // 'control' is product code input
  // Access data returned by the search
  const data = control.ragnosSearchData;

  // Update another field (Unit Price) with product MSRP
  const price = control.closest("form")?.querySelector('input[name="priceEach"]');
  if (price && data) price.value = data.MSRP;
}
```

#### 2. Table Change Hooks (`_ControllerNameOnChange`)

It runs when a managed table changes (e.g. when rows are added or edited in a detail table).

- **Pattern:** `_{Controller}OnChange`, with the class name of the detail and its exact letter case.
- **Parameter:** Receives the DataTables object, not the `<table>` element: `table.page.info().recordsTotal` gives the number of records. It is called when the grid reload is requested; if you need the reloaded data, wait for the redraw with `table.one("draw", ...)`.
- **Usage:** Total recalculations, cross-validations.

**System Example (`_OrdenesdetallesOnChange`):**
Every time something changes in the order details (`Ordenesdetalles`), the complete order total is recalculated by calling server.

```javascript
// Runs when a record of the Tienda\Ordenesdetalles detail changes
function _OrdenesdetallesOnChange(table) {
  // Get current order ID
  const order = document.querySelector("input[name='orderNumber']")?.value;
  if (!order) return;

  // Call server to recalculate total
  getObject("tienda/ordenes/calculatotal", { orden: order }, function (data) {
    // Update visual Total field (if the response arrived)
    const total = document.querySelector('input[name="total"]');
    if (total && data) total.value = data.total;
  });
}
```

### Custom Utility Functions

Normal functions can also be defined for explicit callbacks in search configs.

**Example (`pruebaBusquedaOffice`):**
Simple function designed to be passed as `callback` parameter in `RagnosSearch`.

```javascript
function pruebaBusquedaOffice(e) {
  const data = e.ragnosSearchData;
  console.log("Office search data:", data);
}

// Usage:
// new RagnosSearch('#office', { ..., callback: pruebaBusquedaOffice });
```

---

## `RagnosUtils.showControllerTableIn(selector, controller, master, ancestors)`

Asynchronously loads a table generated by a controller into a specific DOM element. This function is essential when handling "Detail" relationships or when you want to dynamically embed a table view.

### Parameters

- **`selector`** (string | DOM Element): CSS selector (e.g. `'#my_detail_table'`) or element where the HTML content will be injected.
- **`controller`** (string): Controller name (or URL path) that will respond to the request. Internally calls the `tableByAjax` method of the controller.
- **`master`** (string, optional): The ID of the master record. If provided, it is associated with the global security object `Ragnos_csrf` to filter results by this parent ID.
- **`ancestors`** (string, optional): Comma-separated list of the controllers already open in the master-detail chain (`Ragnos_ancestors`). Ragnos uses it to avoid repeating a detail that is already an ancestor; you normally don't need to pass it.

### Usage Example

```javascript
// Load detail table for a specific order
const orderId = "10123";
RagnosUtils.showControllerTableIn(
  "#detail-container",
  "sales/details",
  orderId,
);
```

---

## `RagnosUtils.showControllerReportIn(selector, controller)`

Similar to `showControllerTableIn`, but for inserting a read-only summary. It calls the controller's `reportByAjax` method and places the HTML it returns in the element.

!!! warning "You write `reportByAjax`"
    Datasets do not include that method. Declare a `public function reportByAjax()` in your controller that returns the HTML; if it does not exist, the request answers 404 and the element stays as it was.

### Parameters

- **`selector`** (string | DOM Element): CSS selector or element where the report will be injected.
- **`controller`** (string): Controller path, without parameters. To send parameters, use `getValue("path/reportByAjax", {...})` and `setHtml()`.

### Usage Example

```javascript
// Load a statistical summary in a side div
RagnosUtils.showControllerReportIn("#sidebar-report", "statistics/sales_chart");
```

---

## `Ragnos.DOM.moneyFormat(amt, currency, locale)` / `moneyToNumber(amt, locale)`

They format a number as money and turn what the user typed into a number. They are also available as the global functions `moneyFormat()` and `moneyToNumber()`.

- **`moneyFormat(amt, currency, locale)`**: returns the amount with the locale's symbol and separators. Without `currency` or `locale`, it uses `$currency` and `$locale` from `RagnosConfig`.
- **`moneyToNumber(amt, locale)`**: strips symbols and spaces and returns a number (`0` for empty text). If the text has both a dot and a comma, the last one is the decimal. If it has only one kind of separator, the locale's decimal separator decides: in `pt_BR` or `es_ES`, `"1.500"` is one thousand five hundred; in `es_MX`, one and a half. Without `locale`, it uses the one in `RagnosConfig`.

```javascript
Ragnos.DOM.moneyFormat(1234.5, "BRL", "pt-BR"); // "R$ 1.234,50"
Ragnos.DOM.moneyToNumber("R$ 1.234,56"); // 1234.56 in any locale
Ragnos.DOM.moneyToNumber("1.500", "pt-BR"); // 1500
Ragnos.DOM.moneyToNumber("1.500", "es-MX"); // 1.5
```

The equivalent PHP helpers are covered in [Helpers](../avanzado/helpers.md).

---

## `Ragnos.Table.exportToExcel(fileName, htmlContent)` / `exportToExcel()`

Exports HTML tables and full reports directly into native Microsoft Excel (**`.xlsx`**) format without compatibility warnings, while preserving the report's visual structure (titles, filters, subtotals, grand totals, and cell styles).

Internally, it sends the processed HTML asynchronously (`fetch` POST) to the native `ragnos/export-xlsx` endpoint, which uses `htmlToXLSXFile()` on the backend to produce and stream a genuine OpenXML spreadsheet package.

### Parameters

- **`fileName`** (string): Base file name for the downloaded spreadsheet (e.g. `'sales_report'`). If `.xlsx` is omitted, it is appended automatically.
- **`htmlContent`** (string): HTML content to convert into Excel (typically `document.getElementById('imprimible').innerHTML` or table HTML).

### Return Value

- Returns a `Promise<boolean>` resolving to `true` on successful download initiation or `false` if an error occurs (displaying a user toast alert).

### Usage Example

```javascript
// Export current report container
const fileName = 'employee_report_' + Date.now();
const html = document.getElementById('imprimible').innerHTML;

await Ragnos.Table.exportToExcel(fileName, html);

// Or using direct global alias:
exportToExcel('my_table', document.querySelector('table').outerHTML);
```

---

## `Ragnos.UI.printElement(target, title)` / `printElement()`

Cleanly and in isolation prints any container or DOM element (such as `#imprimible`), cloning the content into an off-screen iframe, preserving CSS styles and themes, and eliminating interference from animations or navigation elements.

### Parameters

- **`target`** (string | HTMLElement): CSS selector (e.g. `'#imprimible'`) or direct reference to the DOM node to be printed.
- **`title`** (string, optional): Title for the print preview and document header (defaults to `document.title`).

### Return Value

- Returns `true` if the target element was found and print preview was initiated, or `false` if the element does not exist.

### Usage Example

```javascript
// Print the current report
printElement('#imprimible', 'Sales by Month Report');

// Or using the namespace:
Ragnos.UI.printElement(document.getElementById('imprimible'), 'Account Statement');
```


