# 📑 Master-Detail Relationship in Ragnos

This guide explains how to create a screen where you have a main record (like a **Purchase Order**) and a list of related items (the **Details** or products of that order).

## Relationship Architecture

```mermaid
graph TD
    User["User"] -->|Opens Screen| Master["Master Controller<br/>(Ordenes)"]
    Master -->|Renders| View["Main View"]
    View -->|Contains| Form["Master Form"]

    subgraph Linkage ["Linkage Logic"]
        direction TB
        Form -->|"Order ID"| Logic{"Order Exists?"}
        Logic -- NO --> Info("Only shows Form")
        Logic -- "YES (ID=100)" --> LoadDetails["Load Detail Controller"]
    end

    LoadDetails -->|"Injects ID=100 as $this->master"| Detail["Detail Controller<br/>(Ordenesdetalles)"]

    subgraph DetailZone ["Detail Zone"]
        direction TB
        Detail -->|Apply Filter| Filter["WHERE orderNumber = 100"]
        Filter -->|Shows| Grid["Product Grid"]
        Grid -->|New Record| NewLine["Detail Form"]
        NewLine -->|Hidden Field| Hidden["orderNumber = 100"]
    end

    %% Professional Styles
    classDef mainNode fill:#f9f,stroke:#333,stroke-width:2px;
    classDef detailNode fill:#bbf,stroke:#333,stroke-width:2px;
    classDef logicNode fill:#fff9c4,stroke:#fbc02d,stroke-width:2px;

    style Master fill:#e1bee7,stroke:#4a148c,stroke-width:2px
    style Detail fill:#bbdefb,stroke:#0d47a1,stroke-width:2px
    style Hidden fill:#c8e6c9,stroke:#2e7d32,stroke-dasharray: 5 5
```

The basic idea is to have two controllers:

1. **The Master (Ordenes):** Controls general information (date, customer, total).
2. **The Detail (Ordenesdetalles):** Controls the list of products within that order.

The demo store controllers keep their original Spanish names in the code (`Tienda\Ordenes`, `Tienda\Ordenesdetalles`), so this guide uses those exact names.

---

## 1. Configuring the Master (`Ordenes` Controller)

This is the "parent" of the relationship. Here we define the invoice header.

- **Basic Configuration:** We tell Ragnos to use the `orders` table and that the primary key is `orderNumber`.
- **Fields:** We define normal fields like date (`orderDate`), status (`status`), and customer (`customerNumber`).
- **Total Field (Calculated):** To show the order total without saving it manually, we use a small SQL query within the field configuration. This query sums `quantity * price` from the details table.
- **Activate Detail Mode:**
  There is a key line you must add to your master controller to warn that it will have "children". You can pass a single controller or an array of multiple controllers to automatically create tabs:

  **For a single detail:**

  ```php
  $this->setDetailsController('Tienda\Ordenesdetalles');
  ```

  This tells Ragnos that the `Ordenesdetalles` controller will handle the details related to each order.

  **For multiple details (Tabs):**
  If your main record has several kinds of details, pass an array of controllers. Ragnos creates one tab per detail, titled with each one's `setTitle()`. In the demo, *Customers* shows its orders and its payments:

  ```php
  $this->setDetailsController(['Tienda\Clientesordenes', 'Tienda\Clientespagos']);
  ```

  ![Customer with the Órdenes and Pagos tabs](img/detalles_pestanas.jpg)

  Each detail is a full dataset with its own permissions: if the user can't read one (in the demo, the Invitado group can't read `Clientespagos`), its tab doesn't appear. Each tab gets the master's key in `$this->master`, and its bulk actions, import and the [MCP server](../herramientas/mcp.md#master-detail) work with it.

### The Footer as the First Tab

If the master also has a [`_customFormDataFooter()`](../avanzado/hooks.md#_customformdatafooterid), for example with statistics about the record, that content is shown as the first tab, **Summary**, followed by the details. The screen is shorter and the summary is the first thing you see when opening the record:

![Customer with the Resumen, Órdenes and Pagos tabs](img/footer_pestana.jpg)

- `$this->setFooterTab('Statistics')` changes the label; `$this->setFooterTab(false)` keeps the footer below the form.
- If the user can't see any detail, the summary is shown alone, as a section with its title.
- A new record has neither summary nor details: they appear once it's saved.
- Without details, the footer stays below the form, as always.

### Nested Details and Cycle Protection

A detail controller can also declare its own `setDetailsController()`. In the demo, `Tienda\Clientesordenes` declares `Tienda\Ordenesdetalles`, so opening an order from a customer's tab also displays its product lines.

- **No circular references:** Ragnos propagates the chain of open controllers (`Ragnos_ancestors`) and automatically omits any detail that already appears as an ancestor, cutting off any cycle (`A → B → A`).
- **Maximum depth:** up to `3` nested detail levels are allowed by default; you can adjust this with `$this->setMaxDetailDepth(2)`.
- **Side drawer (Offcanvas) with navigation stack:** opening or creating a detail opens its form in a side panel (`RagnosDetailDrawer`) with a master breadcrumb, a `← Back` button for nested levels, and a confirmation prompt if you try to close with unsaved changes. The master's **Accept / Cancel** buttons stay right below its own fields, above the detail tabs.

  The relationship is based on the `orderNumber` field in these controllers being the same, and this is the primary key in the master.

## 2. Configuring the Detail (`Ordenesdetalles` Controller)

This is the "child". It controls each product line.

- **The Hidden Field Trick:**
  We need each product to know which order it belongs to. For that, in the `orderNumber` field of the detail, we do two things:
  1. We set it as `hidden` so the user doesn't touch it.
  2. We assign the default value `$this->master`.
     _What does this do?_ When you create a detail from order #100, Ragnos automatically fills this field with the number 100.
- **Filter Data:**
  We don't want to see _all_ products from _all_ orders. In the `_filters()` method, we add a rule so that only products matching the current master ID (`$this->master`) are loaded.

  ```php
  function _filters()
  {
      $this->modelo->builder()->where('orderNumber', $this->master);
  }
  ```

  In this snippet, `$this->modelo->builder()` allows you to interact directly with the SQL query that the grid will generate. The `$this->master` variable is automatically injected by the framework when it detects that this controller is running as a "child", and contains the ID of the record being viewed in the master (in this case, the order number).

  Because `_filters()` also applies when reading, editing, or deleting a record by ID, API clients must send the master in the `Ragnos_master` parameter (for example, `"Ragnos_master": 10424` in the `save` JSON, or `?Ragnos_master=10424` when listing). Without it, the detail is treated as nonexistent. The web interface sends it automatically.

  **The master is checked too.** The client sends `Ragnos_master`, so Ragnos doesn't take it at face value: the detail only answers if the user can see that record in one of the masters that declare it with `setDetailsController()` (read permission and the master's `_filters()`). Otherwise the grid is empty and nothing can be read, saved or deleted. Also, what is added or edited in the detail must still belong to that master: a row whose hidden foreign key points to another master is rejected and rolled back. Ragnos knows which masters declare each detail by reading the code in `app/Controllers`, without creating the controllers.

  At a third level (the master is itself a detail of another), Ragnos can't apply the master's filters without knowing its own master's record; there it checks that the user can read that dataset and that the record exists. If you need a different rule, override `_isMasterVisible()` in the detail.

- **Update Changes:**
  We use special functions (called _hooks_) like `_afterInsert` or `_afterUpdate` to clear the cache. This ensures that if you add a product, the main order total is recalculated correctly.
  👉 **[See Hooks Guide](../avanzado/hooks.md)**

## Custom JavaScript Hooks (Optional)

The following function has been added to the custom.js file:

```javascript
// with every change in the order details table
// recalculate the order total
function _OrdenesdetallesOnChange(table) {
  const order = document.querySelector("input[name='orderNumber']")?.value;
  if (!order) return;
  getObject("tienda/ordenes/calculatotal", { orden: order }, function (data) {
    const total = document.querySelector('input[name="total"]');
    if (total && data) total.value = data.total;
  });
}
```

This function runs every time there is a change in the order details table. What it does is:

1. Gets the current order number from the hidden field.
2. Calls an endpoint (`tienda/ordenes/calculatotal`) to recalculate the order total.
3. Updates the `total` field on screen with the new value.

This way, the total is always up to date every time a product is added, modified, or deleted in the order.

This function is linked automatically thanks to the naming convention: `_ControllerNameOnChange`, where the controller name is the short name of the PHP class, respecting upper and lower case.

## Workflow Summary

1. **You open an Order:** You see the general data (Master).
2. **The system checks:** Does this order already exist?
   - **Yes:** It automatically loads the table of related products at the bottom of the screen.
   - **No:** It hides the products section until you save the order for the first time.
3. **You add a product:** When creating a line in the details table, the system invisibly attaches the parent order number.
4. **You save:** When the detail is saved, the system updates the totals and everything stays in sync.

And that's it! With these steps, two tables work as a single integrated screen.
