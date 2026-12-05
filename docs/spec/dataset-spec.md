# Spec de dataset de Ragnos (versión 1)

| | |
|---|---|
| **Estado** | Formato v1 estable (2026-12-05). `ragnos:make --from-spec` y `--dry-run` disponibles en main (plan v2, tarea 10.2) |
| **Esquema** | [`ragnos-dataset-spec-1.schema.json`](ragnos-dataset-spec-1.schema.json) (JSON Schema 2020-12) |
| **Ejemplo** | [`ejemplos/productos.json`](ejemplos/productos.json) (dataset `Tienda/Productos` de la demo) |
| **Quién la produce** | PyroStudio 2.0 ("Generar dataset Ragnos" sobre una tabla), o cualquier herramienta |
| **Quién la consume** | `php spark ragnos:make --from-spec=archivo.json` |

Un archivo JSON que describe un `RDatasetController`: tabla, clave, campos con su
tipo y reglas, relaciones, grilla, permisos y entrada de menú. La herramienta que
lo genera **no escribe PHP**: Ragnos convierte la spec en el controlador, así que
el código generado sigue siempre las convenciones de la versión de Ragnos instalada.

```
  PyroStudio                        proyecto Ragnos
  ──────────                        ───────────────
  tabla ──► spec JSON ──(archivo)──► php spark ragnos:make --from-spec=x.json
                                         │
                                         ├─► app/Controllers/Tienda/Productos.php
                                         └─► entrada en app/Config/RagnosMenu.php
```

## Reglas generales

- `ragnosSpec` es obligatorio y vale `1`. Ragnos rechaza una versión que no conoce.
  Un cambio incompatible sube el número; agregar propiedades opcionales no.
- Propiedades desconocidas: error, salvo las que empiezan con `x-` (extensiones de
  la herramienta, Ragnos las ignora). Ej. `"x-pyrostudio": {"connection": "dev"}`.
- Codificación UTF-8. Las etiquetas pueden llevar acentos.
- Los nombres (`table`, `fields[].name`, `primaryKey.name`) son los nombres físicos
  exactos, con sus mayúsculas.
- Lo que se omite toma el mismo valor que pondría `ragnos:make` leyendo la tabla.

## Propiedades

| Propiedad | Obligatoria | Qué genera |
|---|---|---|
| `controller` | sí | Clase y archivo. `Tienda/Productos` → `App\Controllers\Tienda\Productos`, URL `tienda/productos`. Cada segmento empieza con mayúscula. |
| `title` | no | `setTitle()`. Por defecto, el nombre de la clase. |
| `table` | sí | `setTableName()` |
| `primaryKey.name` | sí | `setIdField()` |
| `primaryKey.autoIncrement` | no (`true`) | `setAutoIncrement()`. Con `false` la clave debe venir en `fields` (el usuario la escribe). Con `true` la clave no va en `fields`. |
| `fields[]` | sí | Un `addField()` por elemento, en ese orden (orden del formulario). |
| `grid` | no | `setTableFields()`. La primera columna es la descripción del registro. Por defecto, los primeros 5 campos. |
| `sorting` | no | `setSortingField(field, direction)` |
| `access.groups` | no | `checkUserInGroup([...])`; sin grupos, `checkLogin()`. |
| `access.canInsert/canUpdate/canDelete` | no (`true`) | `setCanInsert/Update/Delete(false)` solo cuando es `false`. |
| `access.canImport` | no (`false`) | `setCanImport(true)` |
| `menu` | no | Entrada en `app/Config/RagnosMenu.php` (`title`, `icon` Bootstrap Icons `bi-*`, `parent` = desplegable). |
| `generator` | no | Comentario en el controlador: "Generado desde una spec de PyroStudio 2.0.0". |

### Campos (`fields[]`)

| Propiedad | Qué es |
|---|---|
| `name` | Columna física (obligatoria). |
| `label` | Texto visible. Por defecto, el nombre con `_` cambiado por espacios y la primera letra en mayúscula. |
| `type` | `text` (defecto), `number`, `money`, `textarea`, `htmltextarea`, `date`, `datetime`, `dropdown`, `multiselect`, `switch`, `pillbox`, `fileupload`, `imageupload`, `hidden`. |
| `rules` | Reglas de CodeIgniter 4 más las de Ragnos (`money`, `readonly`, `disabled`, `is_unique` sin argumentos). |
| `default` | Valor por defecto. |
| `options` | `{clave: etiqueta}` para `dropdown` y `multiselect`. |
| `onValue`, `offValue` | Para `switch` (por defecto `1` / `0`). |
| `tab` | Pestaña del formulario. |
| `uploadPath`, `accept` | Para `fileupload` / `imageupload`. |
| `search` | Relación: `{"table": "productlines", "controller": "Tienda/Lineas"}` → `addSearch('productLine', 'App\Controllers\Tienda\Lineas')`. Con `search` se ignora `type` y no lleva la regla `integer`. Si `controller` falta o no existe en el proyecto, Ragnos busca un dataset de esa tabla; si no hay ninguno, deja el `addSearch` comentado con el comando para crearlo. |

## Cómo traducir una columna (guía para generadores)

Para que una spec generada por otra herramienta dé el mismo resultado que
`ragnos:make` leyendo la tabla, conviene seguir estas equivalencias (las mismas de
`Ragnos\Generators\ControllerGenerator::mapDatasetField`):

| Columna | `type` | `rules` |
|---|---|---|
| NOT NULL | | empieza con `required` |
| NULL | | empieza con `permit_empty` |
| `varchar(n)`, `char(n)` | `text` | `…\|max_length[n]` |
| `int`, `smallint`, `bigint`, `mediumint` | `number` | `…\|integer` |
| `decimal`, `numeric`, `float`, `double` | `money` | `…\|decimal` |
| `tinyint(1)`, `boolean` | `switch` | `permit_empty` |
| `enum('a','b')` | `dropdown` + `options` | `…\|in_list[a,b]` |
| `date` | `date` | |
| `datetime`, `timestamp` | `datetime` | |
| `text`, `mediumtext`, `longtext` | `textarea` | |
| nombre con `image` o `foto` | `imageupload` | `permit_empty` |
| llave foránea | (sin `type`) + `search` | la de su nulabilidad, sin `integer` |
| clave autoincremental | no va en `fields` | |

Una herramienta puede ir más allá (etiquetas a partir de comentarios de columna,
`grid` elegido por el usuario, `menu`): para eso existe la spec.

## Uso

```bash
php spark ragnos:make --from-spec=productos.json             # crea el controlador (y el menú si la spec trae "menu")
php spark ragnos:make --from-spec=productos.json --dry-run   # valida y muestra el PHP sin escribir nada
php spark ragnos:make Catalogo/Productos --from-spec=productos.json   # cambia la ruta del controlador
```

- No sobrescribe un controlador que ya existe (error, como `ragnos:make`).
- No necesita conexión a la base de datos: todo sale de la spec. Si hay conexión y
  la tabla no existe, avisa.
- Una ruta relativa en `--from-spec` se busca desde la carpeta donde se escribió el
  comando y, si no está ahí, desde la raíz del proyecto.
- `--dry-run` sale con código 1 si el controlador ya existe (no se podría crear).
- Errores de la spec: un mensaje por problema con su ruta JSON (`fields[3].type: valor
  'combo' no válido`) y código de salida distinto de 0.

## Versiones

| Versión | Ragnos | Cambios |
|---|---|---|
| 1 | 2.0 | Primera versión. |
