# 📑 Relación Maestro-Detalle en Ragnos

Esta guía explica cómo crear una pantalla donde tienes un registro principal (como una **Orden de compra**) y una lista de elementos relacionados (los **Detalles** o productos de esa orden).

## Arquitectura de la Relación

```mermaid
graph TD
    User["Usuario"] -->|Abre Pantalla| Master["Controlador Maestro<br/>(Ordenes)"]
    Master -->|Renderiza| View["Vista Principal"]
    View -->|Contiene| Form["Formulario Maestro"]

    subgraph Vinculacion ["Lógica de Vinculación"]
        direction TB
        Form -->|"ID Orden"| Logic{"¿Existe Orden?"}
        Logic -- NO --> Info("Solo muestra Formulario")
        Logic -- "SI (ID=100)" --> LoadDetails["Carga Controlador Detalle"]
    end

    LoadDetails -->|"Inyecta ID=100 como $this->master"| Detail["Controlador Detalle<br/>(Ordenesdetalles)"]

    subgraph Detalle ["Zona del Detalle"]
        direction TB
        Detail -->|Aplica Filtro| Filter["WHERE orderNumber = 100"]
        Filter -->|Muestra| Grid["Grilla de Productos"]
        Grid -->|Nuevo Registro| NewLine["Formulario Detalle"]
        NewLine -->|Campo Oculto| Hidden["orderNumber = 100"]
    end

    %% Estilos Profesionales
    classDef mainNode fill:#f9f,stroke:#333,stroke-width:2px;
    classDef detailNode fill:#bbf,stroke:#333,stroke-width:2px;
    classDef logicNode fill:#fff9c4,stroke:#fbc02d,stroke-width:2px;

    style Master fill:#e1bee7,stroke:#4a148c,stroke-width:2px
    style Detail fill:#bbdefb,stroke:#0d47a1,stroke-width:2px
    style Hidden fill:#c8e6c9,stroke:#2e7d32,stroke-dasharray: 5 5
```

La idea básica es tener dos controladores:

1. **El Maestro (Ordenes):** Controla la información general (fecha, cliente, total).
2. **El Detalle (Ordenesdetalles):** Controla la lista de productos dentro de esa orden.

---

## 1. Configurando el Maestro (Controlador `Ordenes`)

Este es el "padre" de la relación. Aquí definimos la cabecera de la factura.

- **Configuración básica:** Le decimos a Ragnos que use la tabla `orders` y que la clave principal es `orderNumber`.
- **Campos:** Definimos los campos normales como fecha (`orderDate`), estado (`status`) y cliente (`customerNumber`).
- **Campo Total (Calculado):** Para mostrar el total de la orden sin guardarlo manualmente, usamos una pequeña consulta SQL dentro de la configuración del campo. Esta consulta suma `cantidad * precio` de la tabla de detalles.
- **Activar el modo detalle:**
  Hay una línea clave que debes agregar en tu controlador maestro para avisar que tendrá "hijos". Puedes pasar un solo controlador o un arreglo con múltiples controladores para crear pestañas automáticamente:

  **Para un solo detalle:**

  ```php
  $this->setDetailsController('Tienda\Ordenesdetalles');
  ```

  Esto le dice a Ragnos que el controlador `Ordenesdetalles` manejará los detalles relacionados con cada orden.

  **Para múltiples detalles (Pestañas):**
  Si tu registro principal tiene varios tipos de detalles, pasa un arreglo de controladores. Ragnos genera una pestaña por detalle, con el título (`setTitle()`) de cada uno. En la demo, *Clientes* muestra sus órdenes y sus pagos:

  ```php
  $this->setDetailsController(['Tienda\ClientesOrdenes', 'Tienda\ClientesPagos']);
  ```

  ![Cliente con las pestañas Órdenes y Pagos](img/detalles_pestanas.jpg)

  Cada detalle es un dataset completo, con sus propios permisos: si el usuario no puede leer uno (en la demo, el grupo Invitado no lee `ClientesPagos`), su pestaña no aparece. Cada pestaña recibe la llave del maestro en `$this->master`, y sus acciones masivas, su importación y el [servidor MCP](../herramientas/mcp.md#maestro-detalle) trabajan con ella.

### El footer como primera pestaña

Si el maestro también tiene un [`_customFormDataFooter()`](../avanzado/hooks.md#_customformdatafooterid), por ejemplo con estadísticas del registro, ese contenido se muestra como la primera pestaña, **Resumen**, y los detalles le siguen. La pantalla queda más corta y el resumen es lo primero que se ve al abrir el registro:

![Cliente con las pestañas Resumen, Órdenes y Pagos](img/footer_pestana.jpg)

- `$this->setFooterTab('Estadísticas')` cambia la etiqueta; `$this->setFooterTab(false)` deja el footer debajo del formulario.
- Si el usuario no puede ver ningún detalle, el resumen se muestra solo, como una sección con su título.
- En un registro nuevo no hay resumen ni detalles: aparecen al guardar.
- Sin detalles, el footer sigue debajo del formulario, como siempre.

### Detalles anidados y protección contra ciclos

Un controlador de detalle también puede declarar su propio `setDetailsController()`. En la demo, `Tienda\ClientesOrdenes` muestra `Tienda\Ordenesdetalles`, así que al abrir una orden desde la pestaña del cliente se consultan también sus renglones de producto.

- **Sin referencias circulares:** Ragnos propaga la cadena de controladores abiertos (`Ragnos_ancestors`) y omite automáticamente cualquier detalle que ya aparezca como ancestro, cortando cualquier ciclo (`A → B → A`).
- **Profundidad máxima:** por defecto se permiten hasta `3` niveles de detalle anidados; puedes ajustarlo con `$this->setMaxDetailDepth(2)`.
- **Panel lateral (Offcanvas) con pila de navegación:** al abrir o crear un detalle, su formulario se abre en un panel lateral (`RagnosDetailDrawer`) con breadcrumb contextual del maestro, botón `← Volver` en niveles anidados y confirmación si intentas cerrar con cambios sin guardar. Los botones **Aceptar / Cancelar** del maestro permanecen justo debajo de sus propios campos, arriba de las pestañas de detalle.

  La relación se basa en que el campo `orderNumber` en estos controladores es el mismo, y este es la llave primaria en el maestro.

## 2. Configurando el Detalle (Controlador `Ordenesdetalles`)

Este es el "hijo". Controla cada línea de producto.

- **El truco del campo oculto:**
  Necesitamos que cada producto sepa a qué orden pertenece. Para eso, en el campo `orderNumber` del detalle hacemos dos cosas:
  1. Lo ponemos como `hidden` (oculto) para que el usuario no lo toque.
  2. Le asignamos el valor por defecto `$this->master`.
     _¿Qué hace esto?_ Cuando creas un detalle desde la orden #100, Ragnos automáticamente rellena este campo con el número 100.
- **Filtrar los datos:**
  No queremos ver _todos_ los productos de _todas_ las órdenes. En el método `_filters()`, agregamos una regla para que solo se carguen los productos que coincidan con el ID del maestro actual (`$this->master`).

  ```php
  function _filters()
  {
      $this->modelo->builder()->where('orderNumber', $this->master);
  }
  ```

  En este fragmento, `$this->modelo->builder()` permite interactuar directamente con la consulta SQL que generará la grilla. La variable `$this->master` es inyectada automáticamente por el framework cuando detecta que este controlador se está ejecutando como "hijo", y contiene el ID del registro que se está visualizando en el maestro (en este caso, el número de orden).

  Como `_filters()` también se aplica al leer, editar o borrar un registro por ID, desde la API debes enviar el maestro en el parámetro `Ragnos_master` (por ejemplo, `"Ragnos_master": 10424` en el JSON de `save`, o `?Ragnos_master=10424` al listar). Sin él, el detalle responde como inexistente. La interfaz web lo envía sola.

  **El maestro también se comprueba.** `Ragnos_master` lo manda el cliente, así que Ragnos no lo da por bueno: el detalle solo responde si el usuario puede ver ese registro en alguno de los maestros que lo declaran con `setDetailsController()` (permiso de lectura y `_filters()` del maestro). Si no, la grilla sale vacía y no se puede leer, guardar ni borrar nada. Además, lo que se agrega o edita en el detalle debe seguir perteneciendo a ese maestro: un renglón cuya llave foránea oculta apunte a otro maestro se rechaza y se deshace. Ragnos sabe qué maestros declara cada detalle leyendo el código de `app/Controllers`, sin crear los controladores.

  En un tercer nivel (el maestro es a su vez detalle de otro), Ragnos no puede aplicar los filtros del maestro sin conocer el registro de su propio maestro; ahí comprueba que el usuario pueda leer ese dataset y que el registro exista. Si necesitas una regla distinta, redefine `_isMasterVisible()` en el detalle.

- **Actualizar cambios:**
  Usamos funciones especiales (llamadas _hooks_) como `_afterInsert` o `_afterUpdate` para limpiar la memoria caché. Esto asegura que si agregas un producto, el total de la orden principal se recalcule correctamente.
  👉 **[Ver Guía de Hooks](../avanzado/hooks.md)**

## Hooks de javascript personalizados (Opcional)

En el archivo custom.js se ha agregado la siguiente función:

```javascript
// con cada cambio en la tabla de detalles de ordenes
// recalcula el total de la orden
function _OrdenesdetallesOnChange(tabla) {
  const orden = document.querySelector("input[name='orderNumber']")?.value;
  if (!orden) return;
  getObject("tienda/ordenes/calculatotal", { orden: orden }, function (data) {
    const total = document.querySelector('input[name="total"]');
    if (total && data) total.value = data.total;
  });
}
```

Esta función se ejecuta cada vez que hay un cambio en la tabla de detalles de órdenes. Lo que hace es:

1. Obtiene el número de orden actual desde el campo oculto.
2. Llama a un endpoint (`tienda/ordenes/calculatotal`) para recalcular el total de la orden.
3. Actualiza el campo `total` en la pantalla con el nuevo valor.

De este modo, el total siempre estará actualizado, cada que se agregue, modifique o elimine un producto en la orden.

Esta función se enlaza automáticamente gracias a la convención de nombres: `_NombreDelControladorOnChange`, donde el nombre del controlador es el nombre corto de la clase PHP, respetando mayúsculas y minúsculas.

## Resumen del flujo de trabajo

1. **Abres una Orden:** Ves los datos generales (Maestro).
2. **El sistema verifica:** ¿Esta orden ya existe?
   - **Sí:** Carga automáticamente la tabla de productos relacionados al final de la pantalla.
   - **No:** Oculta la sección de productos hasta que guardes la orden por primera vez.
3. **Agregas un producto:** Al crear una línea en la tabla de detalles, el sistema le pega invisiblemente el número de la orden padre.
4. **Guardas:** Al guardar el detalle, el sistema actualiza los totales y todo se mantiene sincronizado.

¡Y listo! Con estos pasos logras que dos tablas funcionen como una sola pantalla integrada.
