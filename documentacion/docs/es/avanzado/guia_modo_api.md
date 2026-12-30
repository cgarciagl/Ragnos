# Guía de Uso: Ragnos API Mode

**Ragnos Framework** soporta controladores híbridos. Esto significa que el mismo controlador que sirve tu panel administrativo (HTML) puede funcionar como una **API RESTful** (JSON) sin escribir código adicional.

---

## 📋 Requisitos Previos

1. **Token de acceso:** se pide con el usuario y la contraseña, como se explica abajo.
2. **Endpoint:** La URL es la misma que usas en el navegador (ej. `https://tu-sitio.com/tienda/productos`).

---

## Autenticar con el Modo API y obtener el token

Para usar el Modo API, primero debes autenticarte y obtener un token. Puedes hacerlo enviando una solicitud POST al endpoint de login con tus credenciales.
**Request:**

```http
POST /admin/login
Headers:
  Content-Type: application/json
  Accept: application/json
Body (JSON):
{
    "usuario": "admin",
    "pword": "tu_contraseña"
}
```

**Respuesta (200 OK):**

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

Así obtendrás un token que deberás usar en las cabeceras de tus futuras solicitudes API.

Tras 5 contraseñas equivocadas, el login responde **429** durante 15 minutos, con los segundos de espera en la cabecera `Retry-After` ([detalle](autenticacion_integrada.md#limite-de-intentos-de-contrasena)). Guarda el token y reúsalo: no inicies sesión en cada petición.

### Caducidad del token

El token vale **30 días** desde que se emite; `expires_at` dice hasta cuándo (`null` si no caduca). También deja de valer si el usuario vuelve a iniciar sesión (también en la web), cierra sesión, cambia su contraseña o se desactiva su cuenta. En todos los casos la API responde **401**: el cliente debe iniciar sesión otra vez y repetir la petición.

El plazo se cambia en `app/Config/RagnosConfig.php` y vale también para los tokens ya emitidos:

```php
public int $apiTokenLifetime = 7776000; // 90 días, en segundos (0 = no caduca)
```

La base guarda solo la huella SHA-256 del token, así que no se puede volver a consultar: si el cliente lo pierde, pide otro. Para emitirlo desde el servidor, por ejemplo en un comando propio, usa `\Ragnos\Auth\ApiToken::issue($usuarioId)`, que lo devuelve una sola vez y anula el anterior. Con Shield los tokens son de Shield ([detalle](autenticacion_integrada.md)).

## 🔐 Autenticación y Cabeceras

Para activar el "Modo API", el cliente **debe** enviar las siguientes cabeceras HTTP. Si no se envían, Ragnos responderá con HTML (redirecciones y vistas).

| Header             | Valor                  | Descripción                                                       |
| :----------------- | :--------------------- | :---------------------------------------------------------------- |
| `Accept`           | `application/json`     | **Obligatorio.** Le dice a Ragnos que no quieres HTML, sino JSON. |
| `Authorization`    | `Bearer TU_TOKEN_AQUI` | **Obligatorio.** Tu token de seguridad.                           |
| `Content-Type`     | `application/json`     | Necesario cuando envías datos (POST/PUT).                         |
| `X-Requested-With` | `XMLHttpRequest`       | Identifica la petición como AJAX/Fetch.                           |

---

## 🛠️ Implementación de Referencia (Fetch API)

Para facilitar el consumo de la API, se recomienda usar un "wrapper" de fetch como el que se encuentra en el ejemplo `apitest/app.js`:

```javascript
async function apiCall(endpoint, options = {}) {
  const { method = "GET", body = null, token = null, params = {} } = options;
  let url = `${API_BASE}/${endpoint}`;

  // Parámetros de consulta (Query Params)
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

## 📡 Endpoints y Operaciones

Supongamos que tu controlador es `Tienda/Productos`.

### 1. Listar Registros (GET)

Obtiene la lista de datos aplicando los filtros de la grilla.

**Request:**

```http
GET /tienda/productos
Headers:
  Accept: application/json
  Authorization: Bearer xyz123
```

**Respuesta (200 OK):**

```json
{
  "status": 200,
  "data": [
    { "id": 1, "nombre": "Laptop", "precio": "$1,500.00" },
    { "id": 2, "nombre": "Mouse", "precio": "$20.00" }
  ],
  "count": 2,
  "total": 122
}
```

Cada fila trae las columnas de `setTableFields()` más la llave primaria, con los valores formateados como en la grilla (moneda, fechas, el texto de las relaciones), pero sin recortar los textos largos. Para los valores originales de un registro usa `getRecordByAjax`, que devuelve solo los campos declarados y la llave primaria (nunca otras columnas de la tabla ni los campos `password`).

#### Parámetros de Paginación, Búsqueda y Ordenamiento

Ragnos utiliza internamente el formato de parámetros de **DataTables** para manejar la grilla desde la API. Esto permite una integración fluida con componentes de frontend. Al hacer peticiones `GET` para listar registros, puedes enviar los siguientes parámetros en la _Query String_ de la URL:

- **Paginación:**
  - `start`: El índice de desplazamiento (Offset). Indica desde qué registro empezar (ej. `0` para la página 1, `10` para la página 2 si el límite es 10).
  - `length`: El número de registros a traer (Límite). Por defecto es 10.
- **Búsqueda:**
  - `search[value]`: Cadena de texto para realizar una búsqueda global en todos los campos habilitados del controlador. Los caracteres `%` y `_` se buscan de forma literal (no actúan como comodines SQL).
- **Ordenamiento:**
  - `order[0][name]`: (Recomendado) El nombre de la columna por la cual deseas ordenar (ej. `fecha`, `nombre`, `id`).
  - `order[0][dir]`: La dirección del ordenamiento, ya sea `asc` (ascendente) o `desc` (descendente).

##### Ejemplo de implementación en JavaScript (Fetch)

Inspirado en el ejemplo `apitest`, así podrías construir los parámetros dinámicamente:

```javascript
const ITEMS_PER_PAGE = 10;
const currentPage = 1;
const searchTerm = "Laptop";
const sortField = "precio";
const sortDir = "desc";

const params = {
  start: (currentPage - 1) * ITEMS_PER_PAGE,
  length: ITEMS_PER_PAGE,
  "search[value]": searchTerm,
  "order[0][name]": sortField,
  "order[0][dir]": sortDir,
};

// Convertir objeto a Query String
const queryString = new URLSearchParams(params).toString();
const url = `/tienda/productos?${queryString}`;

const response = await fetch(url, {
  headers: {
    Accept: "application/json",
    Authorization: `Bearer ${token}`,
    "X-Requested-With": "XMLHttpRequest",
  },
});
const result = await response.json();
console.log("Datos:", result.data); // Registros
console.log("Total:", result.total); // Total filtrado para paginación
```

---

### 2. Crear un Registro (POST)

**Request:**

```http
POST /tienda/productos/save
Headers:
  Content-Type: application/json
  Accept: application/json
  Authorization: Bearer xyz123

Body (JSON):
{
    "nombre": "Teclado Mecánico",
    "precio": 85.50,
    "stock": 10
}
```

**Respuesta (201 Created):**

```json
{
  "status": 201,
  "message": "Registro creado exitosamente.",
  "data": {
    "id": 15
  }
}
```

---

### 3. Actualizar un Registro (POST/PUT)

En Ragnos, la actualización se maneja en el mismo endpoint `save`. La diferencia es que **debes incluir el ID** (clave primaria): si el registro existe, se actualiza. Sólo se modifican los campos que envías; los demás conservan su valor.

**Request:**

```http
POST /tienda/productos/save
Headers: ... (mismos de arriba)

Body (JSON):
{
    "id": 15,
    "precio": 90.00
}
```

**Respuesta (200 OK):**

```json
{
  "status": 200,
  "message": "Registro actualizado exitosamente.",
  "data": { "id": 15 }
}
```

#### Campos Relacionales (SearchFields)

Si tu controlador utiliza `addSearch()` para campos relacionados (por ejemplo, `customerNumber` que abre un buscador de Clientes), en el **Modo API** puedes enviar simplemente el ID crudo de la relación en el campo correspondiente.

Ragnos procesará automáticamente el valor sin necesidad de los prefijos internos que utiliza la interfaz web.

El ID debe ser un registro que el usuario del token puede ver en el dataset relacionado (permiso de lectura y `_filters()`); si no, la respuesta es un error de validación en ese campo. Reenviar sin cambios la llave que el registro ya tenía siempre se acepta. Ver [La llave se comprueba al guardar](../datasets/datasets.md#la-llave-se-comprueba-al-guardar).

**Ejemplo de Pago con Relación:**

```json
{
  "customerNumber": 103,
  "checkNumber": "ABC-123",
  "paymentDate": "2024-03-24",
  "amount": 500.0
}
```

---

### 4. Eliminar un Registro (POST/DELETE)

Puedes enviar el ID en la URL o en el cuerpo del JSON.

**Opción A (URL):** `POST /tienda/productos/delete/15`

**Opción B (JSON Body):**

**Request:**

```http
POST /tienda/productos/delete
Headers: ...

Body (JSON):
{
    "id": 15
}
```

**Respuesta (200 OK):**

```json
{
  "status": 200,
  "message": "Registro eliminado correctamente"
}
```

---

### 5. Importar registros (POST multipart)

Si el dataset tiene `setCanImport(true)`, acepta un archivo CSV o XLSX en `POST /<dataset>/import`, como `multipart/form-data`:

| Campo | Valor |
|---|---|
| `archivo` | El archivo `.csv` o `.xlsx` (máximo 10 MB; primera fila = encabezados). |
| `Ragnos_import_mode` | `preview` (por defecto), `validate` o `import`. |
| `Ragnos_import_map` | Opcional. JSON `{"campo": índiceDeColumna}` empezando en 0. Sin él, Ragnos usa la relación sugerida por encabezados. |
| `Ragnos_import_type` | Opcional. Modo: `append` (por defecto), `update`, `append_update`, `append_without_update`, `delete` o `copy`. `delete` y `copy` solo si el dataset los activa con `setImportModes()`. Cada uno pide su permiso (ver [Modos de importación](../datasets/datasets.md#modos-de-importacion)). |
| `Ragnos_import_keys` | Opcional. Campos clave para encontrar cada registro, en JSON (`["productCode"]`) o separados por coma. Sin él, la llave primaria si viene en el archivo o un campo `is_unique`. |

```bash
curl -X POST https://tu-dominio.com/tienda/productos/import \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -F archivo=@productos.csv -F Ragnos_import_mode=import
```

Actualizar precios por código y agregar los productos nuevos:

```bash
curl -X POST https://tu-dominio.com/tienda/productos/import \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -F archivo=@precios.xlsx -F Ragnos_import_mode=import \
  -F Ragnos_import_type=append_update -F Ragnos_import_keys=productCode
```

- `preview` devuelve `headers`, las primeras 5 filas (`preview`), `total`, los campos importables (`fields`, con `keyOnly` para la llave autonumérica y `unique`), la relación sugerida (`mapping`), los modos que el usuario puede usar (`types`) y las claves sugeridas (`keys`).
- `validate` revisa todas las filas sin guardar. `import` valida y, si todo es correcto, guarda todo en una sola transacción.
- Ambos responden `{"result": "ok", "total": 120, "imported": 120, "inserted": 100, "updated": 20, "deleted": 0, "skipped": 0, "errors": []}`. En `validate`, los conteos dicen lo que *pasaría* (`imported` es 0); en `import`, lo que se hizo (`imported` = agregados + actualizados). Con errores responden **422** y `errors` trae `{row, field, message}` por cada problema (`row` es el número de fila del archivo, contando el encabezado como fila 1); no se guarda nada.
- Si el dataset no permite importar, la respuesta es **403**; sin archivo o con un archivo ilegible, **400**.

---

### 6. Acciones masivas (POST)

Si el dataset tiene `setBulkActions()` o `addBulkAction()`, acepta `POST /<dataset>/bulk`:

| Campo | Valor |
|---|---|
| `Ragnos_bulk_action` | `delete`, `export` o el nombre de una acción propia. |
| `ids` | Lista de llaves primarias (arreglo JSON, o `ids[]` en un formulario). Máximo 1000. |

```bash
curl -X POST https://tu-dominio.com/tienda/ordenes/bulk \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"Ragnos_bulk_action": "marcarEnviadas", "ids": [10420, 10421]}'
```

Cada registro se procesa en su propia transacción. La respuesta es **200** con el resumen:

```json
{ "result": "error", "action": "marcarEnviadas", "total": 2, "done": 1,
  "errors": [{ "id": "10421", "message": "Está cancelada; no se puede enviar." }] }
```

`result` es `ok` cuando no hubo errores. Con `export`, la respuesta trae las filas en `data`, con las columnas de la grilla. Una acción que el dataset no tiene responde **400** (o **403** si no tiene acciones masivas); sin `ids`, **400**.

---

## ⚠️ Manejo de Errores

Si algo sale mal (validación o servidor), Ragnos devolverá un código de estado HTTP apropiado y un JSON de error.

Ejemplo: Error de Validación (400 Bad Request)

```json
{
  "status": 400,
  "error": 400,
  "messages": {
    "precio": "El campo Precio es obligatorio.",
    "stock": "El campo Stock debe ser numérico."
  }
}
```

Ejemplo: Token Inválido (401 Unauthorized)

```json
{
  "error": "Unauthorized"
}
```

### Conflictos (409)

Una actualización por API guarda lo que envía, aunque otra persona haya cambiado ese campo un momento antes. Si tu cliente muestra un formulario, envía también el valor que tenía el campo al leerlo, con el prefijo `Ragnos_value_ant_` (en un campo `addSearch`, `Ragnos_id_<campo>` y `Ragnos_value_ant_Ragnos_id_<campo>`):

```json
{ "customerNumber": 112, "phone": "702 555 2222", "Ragnos_value_ant_phone": "702 555 1838" }
```

Si en la base ya hay otro valor, Ragnos no guarda nada y responde **409 Conflict**:

```json
{
  "status": 409,
  "error": 409,
  "messages": { "general_error": "Otra persona cambió este registro mientras lo editabas: Teléfono. No se guardó nada." },
  "conflicts": [
    { "field": "phone", "label": "Teléfono", "current": "702 555 1111", "currentText": "702 555 1111", "yoursText": "702 555 2222" }
  ]
}
```

Para guardar de todos modos, repite la petición con `Ragnos_value_ant_phone` igual a `current`.

---

## 💻 Ejemplos de Cliente

### JavaScript (Fetch)

```javascript
const token = "TU_API_TOKEN";

// Ejemplo: Guardar producto
fetch("https://tusitio.com/tienda/productos/save", {
  method: "POST",
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
    Authorization: `Bearer ${token}`,
  },
  body: JSON.stringify({
    nombre: "Monitor 4K",
    precio: 300,
  }),
})
  .then((response) => response.json())
  .then((data) => console.log(data))
  .catch((error) => console.error("Error:", error));
```

### cURL (Terminal)

```bash
curl -X GET https://tusitio.com/tienda/productos   -H "Accept: application/json"   -H "Authorization: Bearer TU_API_TOKEN"
```

## CORS: frontends en otro dominio

Si tu cliente corre en otro origen (por ejemplo, Vue en `http://localhost:5173`), el navegador envía antes una petición `OPTIONS` (*preflight*) y bloquea la llamada si Ragnos no responde con cabeceras CORS. Ragnos trae el filtro `cors` de CodeIgniter listo pero apagado. Para activarlo:

```php
// app/Config/Cors.php
public array $default = [
    'allowedOrigins'         => ['http://localhost:5173', 'https://app.miempresa.com'],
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

El preflight recibe `204` con `Access-Control-Allow-Origin`, y las respuestas normales llevan la misma cabecera. No uses `'*'` en una API con datos privados y deja `supportsCredentials` en `false`: la API se autentica con el token, no con cookies. Las peticiones con `Authorization: Bearer` no necesitan token CSRF (ver [Configuración](../fundamentos/configuracion.md#seguridad-csrf-y-cabeceras-seguras)).

## Documentación OpenAPI

Ragnos genera una especificación OpenAPI 3.1 desde los controladores registrados en `RagnosConfig`:

- JSON: `GET /api/openapi.json`
- YAML: `GET /api/openapi.yaml`
- Swagger UI local: `GET /api/docs`

La [extensión para Chrome](../herramientas/devtools.md) muestra esa misma información, módulos y campos, dentro de las herramientas de desarrollo.

En desarrollo la documentación es pública por defecto. En producción requiere una sesión del grupo administrador, salvo que `Ragnos_openapi_public` se habilite explícitamente. Los endpoints de negocio continúan requiriendo `Authorization: Bearer TU_API_TOKEN`.

Para incluir un controlador, añádelo a `Ragnos_openapi_controllers` con su clase, ruta y etiqueta. Los campos, reglas, tipos, operaciones CRUD y parámetros de paginación se infieren automáticamente. Las excepciones pueden añadirse desde el controlador:

```php
public function getOpenApiDefinition(): array
{
    return [
        'paths' => [
            '/tienda/productos' => [
                'get' => [
                    'description' => 'Listado de productos disponibles.',
                ],
            ],
        ],
    ];
}
```

También puedes validar o exportar la especificación desde CLI:

```bash
php spark ragnos:openapi --format json --output writable/openapi.json
php spark ragnos:openapi --format yaml --output writable/openapi.yaml
```

## Cliente de pruebas incluido (`apitest/`)

El repositorio incluye en la carpeta `apitest/` una pequeña aplicación web (HTML + JavaScript, sin dependencias de compilación) para probar el modo API sin instalar Postman ni escribir código. No viene en el ZIP ni en la instalación con Composer: descarga la carpeta de [GitHub](https://github.com/cgarciagl/Ragnos/tree/main/apitest) y cópiala en la raíz de tu proyecto. La herramienta:

- Inicia sesión y obtiene el token Bearer.
- Lee la especificación OpenAPI y descubre automáticamente los datasets publicados.
- Permite listar con paginación y búsqueda, crear, editar, eliminar y consultar el historial (`history/{id}`) de los registros.
- Guarda las últimas peticiones realizadas para revisarlas.

Ábrela desde el navegador en `http://localhost/tu-proyecto/apitest/`. Por defecto apunta a `../public/index.php`; si tu API vive en otra URL, edita `apitest/config.js` o define `window.RAGNOS_API_BASE` antes de cargarlo:

```html
<script>window.RAGNOS_API_BASE = 'https://api.mi-dominio.com';</script>
```

!!! warning "Producción"
    `apitest/` es una herramienta de desarrollo. No la publiques en servidores de producción.
