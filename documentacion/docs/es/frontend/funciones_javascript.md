# ⚡ Funciones JavaScript y Espacio de Nombres `Ragnos`

Este documento describe las funciones utilitarias `getValue` y `getObject`, así como la arquitectura del espacio de nombres unificado `window.Ragnos` utilizado en el proyecto para realizar peticiones asíncronas, manipulación de tablas y componentes de UI.

!!! info "Espacio de Nombres Global `Ragnos.*`"

    Todas las funciones utilitarias y componentes de JavaScript del cliente están organizados limpiamente dentro del espacio de nombres `window.Ragnos`:

    - `Ragnos.Http`: Peticiones AJAX y redirecciones (`getValue`, `getObject`, `postFormData`, `fixUrl`, etc.).
    - `Ragnos.UI`: Notificaciones Toast, Modales y feedback visual (`showToast`, `showModal`, `cierraModal`, `mostrarCargando`, etc.).
    - `Ragnos.Table`: DataTables y exportación/totales en tablas (`destroyDataTable`, `ponTablaPaginada`, `exportToExcel`, etc.).
    - `Ragnos.DOM`: Manipulación DOM y helpers (`onReady`, `getElement`, `debounce`, `moneyFormat`, etc.).
    - `Ragnos.Search`, `Ragnos.Editor`, `Ragnos.Utils`, `Ragnos.Stack`: Componentes de `ragnos.js`.

    Para mantener 100% de retrocompatibilidad, todas las funciones y clases continúan estando disponibles como alias globales directos (`getValue`, `showToast`, `RagnosSearch`, etc.).

## `getValue(url, params, callback)`

Realiza una petición HTTP `POST` a una URL especificada y devuelve la respuesta como texto plano.

### Parámetros

- **`url`** (string): La URL a la que se realizará la petición. Se procesa internamente con `fixUrl`, por lo que puede ser una ruta relativa.
- **`params`** (object, opcional): Un objeto con los parámetros que se enviarán en el cuerpo de la petición (codificados como `application/x-www-form-urlencoded`).
  - Además de los datos a enviar, este objeto acepta configuraciones especiales:
    - `timeout` (number): Tiempo máximo de espera en milisegundos (por defecto: 12000).
    - `retryAttempts` (number): Número de intentos en caso de fallo (por defecto: 1).
    - `retryDelay` (number): Retardo entre intentos en milisegundos (por defecto: 1000).
- **`callback`** (function, opcional): Una función que se ejecutará al completar la petición. Recibe dos argumentos: `(response, error)`.

### Retorno

- Si se proporciona un `callback`, la función no retorna nada y el resultado se maneja en el callback.
- Si **no** se proporciona un `callback`, devuelve una `Promise` que resuelve con el texto de la respuesta o rechaza con un error.

### Ejemplos de uso

!!! tip "Moderniza tu código"

    Aunque soportan callbacks, recomendamos fuertemente usar la sintaxis `async/await` para un código más limpio y legible, evitando el "callback hell".

**Uso básico con Promesas (Async/Await):**

```javascript
try {
  const respuestaTexto = await getValue("controller/metodo", { id: 123 });
  console.log("Respuesta del servidor:", respuestaTexto);
} catch (error) {
  console.error("Hubo un error:", error);
}
```

**Uso con Callback:**

```javascript
getValue("controller/metodo", { usuario: "juan" }, function (response, error) {
  if (error) {
    console.error("Error:", error);
  } else {
    console.log("Respuesta:", response);
  }
});
```

**Configuración de timeout y reintentos:**

```javascript
const params = {
  dato: "valor",
  timeout: 5000, // Esperar máximo 5 segundos
  retryAttempts: 3, // Reintentar hasta 3 veces si falla
};

try {
  const res = await getValue("api/data", params);
} catch (e) {
  console.error("Falló tras 3 intentos");
}
```

---

## `getObject(purl, pparameters, callbackfunction)`

Es una función envolvente (wrapper) de `getValue`. Realiza la petición y automáticamente intenta parsear la respuesta como un objeto JSON.

### Parámetros

- **`purl`** (string): La URL a la que se realizará la petición.
- **`pparameters`** (object): Objeto con los parámetros a enviar.
- **`callbackfunction`** (function, opcional): Función de callback que recibe `(objeto, error)`.
  - `objeto`: El resultado parseado como JSON si todo salió bien (o `null` si hubo error).
  - `error`: Objeto de error si la petición falló o el JSON no es válido (o `null` si todo salió bien).

### Retorno

- Si se usa `callbackfunction`, no retorna nada explícito.
- Si **no** se usa `callbackfunction`, devuelve una `Promise` que resuelve con el objeto JavaScript parseado o rechaza con el error.

### Ejemplos de uso

**Uso básico para obtener datos JSON:**

```javascript
// Supongamos que el servidor devuelve: {"nombre": "Ragnos", "version": 1.0}
try {
  const data = await getObject("api/config", { modulo: "admin" });
  console.log("Nombre del sistema:", data.nombre);
} catch (error) {
  console.error("Error obteniendo configuración:", error);
}
```

**Uso con Callback:**

```javascript
getObject("clientes/buscar", { q: "Empresa X" }, function (clientes, error) {
  if (error) {
    alert("Error en la búsqueda");
    return;
  }

  // 'clientes' ya es un array u objeto JS
  clientes.forEach((c) => console.log(c.nombre));
});
```

---

## `Ragnos.Http.csrfHeaders(headers)`

La protección CSRF está activa: todo `POST`, `PUT`, `PATCH` o `DELETE` del navegador debe llevar el token (si no, responde 403). `getValue()`, `getObject()`, `exportToExcel()` y `redirectByPost()` lo envían solas. En tus propios `fetch()`, agrega la cabecera con `csrfHeaders()`, que recibe tus cabeceras y les suma la del token:

```javascript
await fetch(base_url + "proceso/tareas/archivar", {
  method: "POST",
  headers: Ragnos.Http.csrfHeaders({ "Content-Type": "application/json" }),
  body: JSON.stringify({ ids: [12, 15] }),
});
```

El token está en `Ragnos_csrf_token` (`{ name, header, hash }`), que publica la plantilla de Ragnos.

## `RagnosSearch` y Clases relacionadas

La clase `RagnosSearch` y sus métodos auxiliares proporcionan una interfaz estandarizada para realizar búsquedas en inputs, integrando interfaz gráfica (botones) y manejo de resultados.

### `RagnosSearch.setupSimpleSearch(elemento, ruta, params, callback)`

Método estático para configurar una búsqueda sencilla en un input existente. Transforma el input agregando o reutilizando botones de búsqueda y limpieza en un grupo de entrada (`.input-group`), protegiendo la idempotencia mediante la marca `Ragnosffied`.

#### Parámetros

- **`elemento`** (string | DOM Element): El selector CSS o elemento DOM input donde se habilitará la búsqueda.
- **`ruta`** (string): La URL del servidor (Controlador/Método) que procesará la búsqueda.
- **`params`** (object): Configuración adicional.
  - `canSetToNull` (boolean): Define si se muestra el botón "X" para limpiar el campo (Default: `true`).
- **`callback`** (function, opcional): Función a ejecutar tras una búsqueda o limpieza exitosa. Recibe el elemento DOM del input como argumento `e`.

#### Retorno

- Devuelve el elemento `HTMLInputElement` configurado (o `null` si el elemento no es válido). Retorna tempranamente si el control ya fue marcado con `Ragnosffied`.

#### Características Destacadas

- **Idempotencia (`Ragnosffied`)**: Evita la duplicación de listeners y botones si la función se invoca múltiples veces sobre el mismo control.
- **Búsqueda por Botón y Tecla `Enter`**: Al hacer clic en la lupa o presionar `Enter`, ejecuta la búsqueda enviando el valor actual del input (`input.value`) y previene el envío accidental del formulario.
- **Sincronización de Estado y Campos Ocultos**: Al vaciar el input o pulsar el botón de limpieza "X", resetea `input.ragnosSearchData = null` y limpia cualquier campo `hidden` asociado.
- **Soporte para Hooks por Convención**: Al completar una búsqueda o limpiar el campo, busca y ejecuta automáticamente la función global `_{id}OnSearch(control)` o `_{name}OnSearch(control)` si está definida en `custom.js`.

#### Ejemplo de uso

```javascript
RagnosSearch.setupSimpleSearch(
  document.querySelector("#miInput"),
  "admin/usuarios/buscar",
  {},
  function (e) {
    // Los datos del resultado se adjuntan al elemento DOM
    const resultado = e.ragnosSearchData;

    if (resultado) {
      console.log("ID seleccionado:", resultado.id);
      console.log("Nombre:", resultado.nombre);
      // Asignar valor al input visible
      e.value = resultado.nombre;
    }
  },
);
```

---

### `new RagnosSearch(elemento, params)`

Clase nativa para búsquedas más complejas, típicamente vinculadas a un controlador estándar del sistema (`RagnosController`) que implementa `searchByAjax` y soporta filtros estructurados.

#### Parámetros (`params`)

Objeto de configuración con:

- **`controller`** (string): Nombre del controlador que gestiona la búsqueda (ej. `'usuarios'`, `'productos'`). El sistema buscará en `controller/searchByAjax`.
- **`filter`** (string): Cadena en Base64 que contiene un array JSON de filtros.
  - Estructura: `Base64( JSON_String([ {field, op, value}, ... ]) )`.
- **`callback`** (function): Función a ejecutar al seleccionar un resultado.
- **`canSetToNull`** (boolean): (Opcional) Permite limpiar el campo.

#### Ejemplo de uso

```javascript
new RagnosSearch(document.querySelector("#inputBusquedaAvanzada"), {
  controller: "usuarios", // Busca en: usuarios/searchByAjax

  // Filtro: Usuarios activos (usu_activo = 'S') y del grupo 2
  filter: btoa(
    JSON.stringify([
      { field: "usu_activo", op: "=", value: "S" },
      { field: "usu_grupo", op: "=", value: 2 },
    ]),
  ),

  callback: function (e) {
    const datos = e.ragnosSearchData;
    console.log("Datos recibidos:", datos);

    if (datos && datos.id) {
      // Lógica personalizada
    }
  },
});
```

---

## Hooks de Sistema y Funciones en `custom.js`

El archivo `custom.js` es el lugar designado para lógica específica de la aplicación, incluyendo "hooks" (ganchos) que el sistema invoca automáticamente basándose en convenciones de nombres. Esto permite extender la funcionalidad de búsquedas y tablas sin modificar el núcleo.

### Convención de Nombres para Hooks

El sistema detecta automáticamente funciones globales con patrones específicos de nombre para ejecutar acciones tras ciertos eventos.

#### 1. Hooks de Búsqueda (`_NombreCampoOnSearch`)

Se ejecutan automáticamente después de que un control `RagnosSearch` completa una selección.

- **Patrón:** `_{id_del_input}OnSearch`
- **Parámetro:** Recibe el elemento DOM del control (input).
- **Uso:** Ideal para rellenar otros campos del formulario basándose en el resultado de la búsqueda.

**Ejemplo del sistema (`_productCodeOnSearch`):**
Cuando se selecciona un producto en el input `productCode`, esta función busca el input `priceEach` en el detalle de la orden y le asigna el precio sugerido (MSRP).

```javascript
// Se activa al seleccionar algo en <input id="productCode" ...>
function _productCodeOnSearch(control) {
  // 'control' es el input del código de producto
  // Accedemos a los datos devueltos por la búsqueda
  const datos = control.ragnosSearchData;

  // Actualizamos otro campo (Precio Unitario) con el valor MSRP del producto
  const precio = control.closest("form")?.querySelector('input[name="priceEach"]');
  if (precio && datos) precio.value = datos.MSRP;
}
```

#### 2. Hooks de Cambio en Tabla (`_NombreDelControladorOnChange`)

Se ejecutan cuando ocurre un cambio en una tabla gestionada (por ejemplo, al agregar o editar filas en una tabla detalle).

- **Patrón:** `_{Controlador}OnChange`, con el nombre de la clase del detalle y sus mayúsculas.
- **Parámetro:** Recibe el objeto de DataTables, no el elemento `<table>`: `tabla.page.info().recordsTotal` da el número de registros. Se llama al pedir la recarga de la grilla; si necesitas los datos ya recargados, espera al redibujado con `tabla.one("draw", ...)`.
- **Uso:** Recálculos de totales, validaciones cruzadas.

**Ejemplo del sistema (`_OrdenesdetallesOnChange`):**
Cada vez que cambia algo en la tabla de detalles de órdenes (`Ordenesdetalles`), se recalcula el total de la orden completa llamando al servidor.

```javascript
// Se activa al cambiar un registro del detalle Tienda\Ordenesdetalles
function _OrdenesdetallesOnChange(tabla) {
  // Obtenemos el ID de la orden actual
  const orden = document.querySelector("input[name='orderNumber']")?.value;
  if (!orden) return;

  // Llamamos al servidor para recalcular el total
  getObject("tienda/ordenes/calculatotal", { orden: orden }, function (data) {
    // Actualizamos el campo visual de Total (si la respuesta llegó)
    const total = document.querySelector('input[name="total"]');
    if (total && data) total.value = data.total;
  });
}
```

### Funciones Utilitarias Personalizadas

También se pueden definir funciones normales para ser usadas como callbacks explícitos en configuraciones de búsqueda.

**Ejemplo (`pruebaBusquedaOffice`):**
Una función simple diseñada para ser pasada como parámetro `callback` en `RagnosSearch`.

```javascript
function pruebaBusquedaOffice(e) {
  const datos = e.ragnosSearchData;
  console.log("Los datos de la busqueda por oficina", datos);
}

// Uso:
// new RagnosSearch('#oficina', { ..., callback: pruebaBusquedaOffice });
```

---

## `RagnosUtils.showControllerTableIn(selector, controller, master, ancestors)`

Carga de forma asíncrona la tabla generada por un controlador en un elemento específico del DOM. Esta función es fundamental cuando se manejan relaciones de "Detalle" o cuando se quiere incrustar una vista de tabla de forma dinámica.

### Parámetros

- **`selector`** (string | DOM Element): Selector CSS (ej. `'#mi_tabla_detalle'`) o elemento donde se inyectará el contenido HTML.
- **`controller`** (string): Nombre del controlador (o ruta URL) que responderá la petición. Internamente llama al método `tableByAjax` del controlador.
- **`master`** (string, opcional): El ID del registro maestro. Si se proporciona, se asocia al objeto global de seguridad `Ragnos_csrf` para filtrar los resultados por este ID padre.
- **`ancestors`** (string, opcional): Lista separada por comas de los controladores ya abiertos en la cadena maestro-detalle (`Ragnos_ancestors`). Ragnos la usa para no repetir un detalle que ya es ancestro; normalmente no hace falta pasarla.

### Ejemplo de uso

```javascript
// Cargar la tabla de detalles de una orden específica
const idOrden = "10123";
RagnosUtils.showControllerTableIn(
  "#contenedor-detalles",
  "ventas/detalles",
  idOrden,
);
```

---

## `RagnosUtils.showControllerReportIn(selector, controller)`

Similar a `showControllerTableIn`, pero para insertar un resumen de solo lectura. Llama al método `reportByAjax` del controlador y pone en el elemento el HTML que devuelve.

!!! warning "`reportByAjax` lo escribes tú"
    Los datasets no traen ese método. Declara en tu controlador un `public function reportByAjax()` que devuelva el HTML; si no existe, la petición responde 404 y el elemento queda como estaba.

### Parámetros

- **`selector`** (string | DOM Element): Selector CSS o elemento donde se inyectará el reporte.
- **`controller`** (string): Ruta del controlador, sin parámetros. Para enviar parámetros, usa `getValue("ruta/reportByAjax", {...})` y `setHtml()`.

### Ejemplo de uso

```javascript
// Cargar un resumen estadístico en un div lateral
RagnosUtils.showControllerReportIn(
  "#sidebar-report",
  "estadisticas/grafico_ventas",
);
```

---

## `Ragnos.DOM.moneyFormat(amt, currency, locale)` / `moneyToNumber(amt, locale)`

Dan formato de moneda a un número y convierten a número lo que escribió el usuario. También existen como funciones globales `moneyFormat()` y `moneyToNumber()`.

- **`moneyFormat(amt, currency, locale)`**: devuelve el importe con el símbolo y los separadores del locale. Si no pasas `currency` ni `locale`, usa `$currency` y `$locale` de `RagnosConfig`.
- **`moneyToNumber(amt, locale)`**: limpia símbolos y espacios y devuelve un número (`0` si el texto está vacío). Si el texto trae punto y coma, el último es el decimal. Si trae un solo tipo de separador, decide con el separador decimal del locale: en `pt_BR` o `es_ES`, `"1.500"` es mil quinientos; en `es_MX`, uno y medio. Sin `locale`, usa el de `RagnosConfig`.

```javascript
Ragnos.DOM.moneyFormat(1234.5, "BRL", "pt-BR"); // "R$ 1.234,50"
Ragnos.DOM.moneyToNumber("R$ 1.234,56"); // 1234.56 en cualquier locale
Ragnos.DOM.moneyToNumber("1.500", "pt-BR"); // 1500
Ragnos.DOM.moneyToNumber("1.500", "es-MX"); // 1.5
```

Del lado de PHP están los helpers equivalentes; los explica [Helpers](../avanzado/helpers.md).

---

## `Ragnos.Table.exportToExcel(fileName, htmlContent)` / `exportToExcel()`

Exporta tablas HTML y reportes completos directamente a formato Microsoft Excel nativo (**`.xlsx`**), sin advertencias de compatibilidad y preservando la jerarquía visual del reporte (títulos, filtros, subtotales, totales y estilos de celda).

Internamente, envía de forma asíncrona (`fetch` POST) el HTML procesado al endpoint nativo `ragnos/export-xlsx`, el cual utiliza `htmlToXLSXFile()` en el backend para generar y descargar un paquete OpenXML legítimo.

### Parámetros

- **`fileName`** (string): Nombre base del archivo descargado (ej. `'reporte_ventas'`). Si no termina en `.xlsx`, la extensión se añade automáticamente.
- **`htmlContent`** (string): Contenido HTML que se convertirá a Excel (usualmente `document.getElementById('imprimible').innerHTML` o el HTML de una tabla).

### Retorno

- Devuelve una `Promise<boolean>` que resuelve a `true` si la descarga se inició exitosamente o `false` si ocurrió algún error (mostrando un toast de notificación).

### Ejemplo de uso

```javascript
// Exportar el contenedor de reporte actual
const nombreArchivo = 'reporte_empleados_' + Date.now();
const html = document.getElementById('imprimible').innerHTML;

await Ragnos.Table.exportToExcel(nombreArchivo, html);

// O mediante el alias global directo:
exportToExcel('mi_tabla', document.querySelector('table').outerHTML);
```

---

## `Ragnos.UI.printElement(target, title)` / `printElement()`

Imprime de forma limpia y aislada cualquier contenedor o elemento del DOM (como `#imprimible`), clonando el contenido en un iframe fuera de pantalla, preservando los estilos CSS y temas, y evitando interferencias de animaciones o elementos de navegación.

### Parámetros

- **`target`** (string | HTMLElement): Selector CSS (ej. `'#imprimible'`) o referencia directa al nodo DOM a imprimir.
- **`title`** (string, opcional): Título para la vista previa de impresión y encabezado del documento (por defecto `document.title`).

### Retorno

- Devuelve `true` si el elemento objetivo fue encontrado y el flujo de impresión se preparó, o `false` si el elemento no existe.

### Ejemplo de uso

```javascript
// Imprimir el reporte actual
printElement('#imprimible', 'Reporte de Ventas por Mes');

// O mediante el espacio de nombres:
Ragnos.UI.printElement(document.getElementById('imprimible'), 'Estado de Cuenta');
```


