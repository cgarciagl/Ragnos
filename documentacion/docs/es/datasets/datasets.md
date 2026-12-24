# 💾 Datasets en Ragnos

## ¿Qué es un Dataset?

Un dataset (`RDatasetController`) es el concepto central de Ragnos para el desarrollo **declarativo**. En lugar de escribir controladores, modelos y vistas para cada módulo CRUD, un dataset permite definir la **estructura y comportamiento** de una entidad mediante metadatos en el constructor.

El framework utiliza esta definición para generar automáticamente:

- Interfaces de usuario (Formularios y Grillas/Listados).
- Validaciones de entrada (Backend y Frontend).
- Consultas SQL y persistencia en base de datos.
- Respuestas para APIs.

## Ventajas de los Datasets

- **Centralización**: Todo (validación, display, persistencia) se define en un solo lugar.
- **Productividad**: Elimina la necesidad de escribir HTML repetitivo o consultas CRUD básicas.
- **Consistencia**: Todos los módulos se comportan y lucen igual.
- **Flexibilidad**: Extensiones mediante Hooks y campos virtuales.

## Crear un dataset

Un dataset es un controlador que extiende `RDatasetController`. Toda la configuración se realiza en el constructor.

!!! warning "Una sola mayúscula en el nombre"

    `app/Controllers/Tienda/Clientes.php` se abre en `/tienda/clientes`. El Auto Routing solo pone en mayúscula la primera letra de cada parte de la URL, así que un detalle se llama `Ordenesdetalles` y no `OrdenesDetalles`: con la segunda mayúscula, la URL en minúsculas funciona en Windows y macOS, pero da 404 en un servidor Linux.

    Tampoco pongas a un controlador el nombre de una carpeta: si existen `Ventas.php` y `Ventas/Clientes.php`, el Auto Routing encuentra primero `Ventas.php` y `/ventas/clientes` da 404. `ragnos:make` te avisa en los dos casos.

### Ejemplo mínimo

```php
namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Clientes extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        // Seguridad y contexto
        $this->checkLogin();
        $this->setTitle('Clientes');

        // Persistencia
        $this->setTableName('customers');
        $this->setIdField('customerNumber');
        $this->setAutoIncrement(false);

        // Campos
        $this->addField('customerName', [
            'label' => 'Nombre',
            'rules' => 'required'
        ]);

        // Campo calculado
        $this->addField('Contacto', [
            'label' => 'Contacto',
            'rules' => 'readonly',
            'query' => "concat(contactLastName, ', ', contactFirstName)",
            'type'  => 'hidden'
        ]);

        // Relaciones
        $this->addSearch('salesRepEmployeeNumber', 'Tienda\\Empleados');

        // Grilla
        $this->setTableFields([
            'customerName',
            'Contacto',
            'salesRepEmployeeNumber'
        ]);
    }
}
```

## Seguridad y contexto

- `checkLogin()` para requerir sesión activa.
- `setTitle()` para título del módulo y breadcrumbs.

!!! tip "Seguridad por defecto"

    Siempre llama a `checkLogin()` al principio del constructor si tu módulo debe ser privado. Si olvidas esta línea, el módulo será accesible públicamente.

## Tabla y clave primaria

- `setTableName('table')` define la tabla principal.
  !!! warning "Coherencia con la BD"

      El valor de `setTableName` debe coincidir exactamente con el nombre de la tabla física en tu base de datos. Ragnos no crea la tabla por ti; asume que ya existe.

- `setIdField('id')` establece la clave primaria.
- `setAutoIncrement(true|false)` controla si la PK es autoincremental.

## Timestamps Automáticos

Si tu tabla utiliza campos de auditoría para rastrear cuándo se crearon o actualizaron los registros, puedes habilitar el manejo automático de timestamps directamente en el controlador. Esto configurará el modelo subyacente de CodeIgniter 4 para que gestione estas fechas por ti.

- `setUseTimeStamps(true|false)`: Habilita o deshabilita el uso de timestamps.
- `setCreatedField('campo')`: Define el nombre de la columna para la fecha de creación (por defecto `created_at`).
- `setUpdatedField('campo')`: Define el nombre de la columna para la fecha de última actualización (por defecto `updated_at`).

### Ejemplo de configuración

```php
public function __construct()
{
    parent::__construct();

    // ... otras configuraciones

    // Habilitar timestamps automáticos
    $this->setUseTimeStamps(true);

    // Opcional: Personalizar nombres de campos si no son los estándar
    $this->setCreatedField('fecha_creacion');
    $this->setUpdatedField('fecha_modificacion');
}
```

Al activar `setUseTimeStamps(true)`, Ragnos se encargará de insertar la fecha actual al crear un registro y de actualizarla automáticamente cada vez que se realice una modificación, utilizando el formato de fecha configurado en la base de datos (habitualmente `datetime`).

## Borrado Lógico (Soft Deletes)

En muchos sistemas no conviene eliminar físicamente un registro: puede tener historial contable, estar referenciado por otras tablas o simplemente necesitar recuperarse después. El **borrado lógico** resuelve esto marcando la fila como eliminada (con la fecha en una columna) en lugar de ejecutar un `DELETE`.

- `setUseSoftDeletes(true|false)`: Activa o desactiva el borrado lógico.
- `setDeletedField('campo')`: Define la columna que guarda la fecha de eliminación (por defecto `deleted_at`).

```php
public function __construct()
{
    parent::__construct();

    $this->setUseSoftDeletes(true);
    $this->setDeletedField('deleted_at'); // Opcional si usas el nombre estándar
}
```

La columna debe existir en la tabla y aceptar `NULL`:

```sql
ALTER TABLE products
  ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL;
```

Con el borrado lógico activo:

- Al eliminar desde la interfaz o la API, Ragnos llena `deleted_at` en lugar de borrar la fila.
- La grilla y el listado de la API **ocultan automáticamente** los registros con `deleted_at` distinto de `NULL`.
- El [Audit Log](../avanzado/auditlog.md) sigue registrando la operación como `DELETE`, con la copia completa del registro.

!!! note "Búsquedas y reportes"
    El filtro automático se aplica a la grilla, al listado de la API, a las operaciones por ID (leer, editar, borrar, historial) y al reporte avanzado. Si un dataset con borrado lógico se usa como origen de un `addSearch` o en consultas propias, añade la condición `deleted_at IS NULL` en `_filters()` o en tu SQL.

## Quitar campos heredados (`removeField`)

`removeField('campo')` elimina un campo de la definición del dataset. Es útil cuando un controlador **hereda** de otro (por ejemplo, una versión simplificada de un catálogo para cierto rol) y no debe mostrar o editar alguna columna:

```php
class ProductosVentas extends Productos
{
    public function __construct()
    {
        parent::__construct();

        // Los vendedores no deben ver el costo de compra
        $this->removeField('buyPrice');
        $this->setTableFields(['productName', 'productLine', 'MSRP']);
    }
}
```

Si el campo también aparece en `setTableFields()`, vuelve a definir la lista de columnas sin él, como en el ejemplo.

## Control de Operaciones

Es posible restringir qué operaciones CRUD están permitidas en el dataset mediante los siguientes métodos:

- `setCanInsert(bool)`: Habilita o deshabilita la creación de nuevos registros.
- `setCanUpdate(bool)`: Habilita o deshabilita la edición de registros existentes.
- `setCanDelete(bool)`: Habilita o deshabilita la eliminación de registros.

Esto es útil para tablas de solo lectura, catálogos históricos o datos sensibles que no deben modificarse ni borrarse.

### Ejemplo de uso

```php
// Deshabilitar la eliminación de registros
$this->setCanDelete(false);

// Dataset de solo lectura (solo visualización)
$this->setCanInsert(false);
$this->setCanUpdate(false);
$this->setCanDelete(false);
```

## Dos personas en el mismo registro

Ana y Luis abren la ficha del mismo cliente. Ana corrige el teléfono y guarda; un minuto después Luis guarda otro teléfono. Ragnos lo detecta: no guarda nada y le muestra a Luis los dos valores para que decida.

![Aviso con el valor guardado y el valor del usuario, y tres botones](img/conflicto_aviso.jpg)

| Botón | Qué pasa |
|---|---|
| **Guardar mi valor** | Se guarda todo el formulario de Luis, también los campos del aviso. |
| **Dejar el guardado** | Los campos del aviso se quedan como los dejó Ana; los demás cambios de Luis sí se guardan. |
| **Seguir editando** | Se cierra el aviso y no se guarda nada. |

El aviso está activo en todos los datasets y no necesita columnas nuevas: el formulario ya envía el valor que tenía cada campo al abrirse (`Ragnos_value_ant_<campo>`) y Ragnos lo compara con el que hay en la base.

- **Solo compara los campos que el usuario cambió.** Si Ana cambia el teléfono y Luis la ciudad, se guardan los dos cambios sin preguntar.
- Si los dos escribieron lo mismo, tampoco hay aviso.
- Los hooks no se ejecutan hasta que el conflicto está resuelto.
- La auditoría registra como valor anterior el que se reemplazó de verdad.
- Los campos `password` no se comparan: el formulario nunca recibe su valor.
- Si otra persona **borró** el registro, al guardar aparece un error.

!!! warning "Los cálculos que dependen de varios campos"
    El aviso compara campo por campo. Si Ana cambia el precio y Luis la cantidad, no hay choque, pero el formulario de Luis todavía tiene el precio anterior. En un hook que calcula un total, lee de la base los campos que no cambiaron en lugar de usar `newValue()`.

Para apagarlo en un dataset (gana el último que guarda, sin aviso):

```php
$this->setConflictCheck(false);
```

La [API](../avanzado/guia_modo_api.md#conflictos-409) también puede usarlo.

## Permisos por grupo y acción

`setPermissions()` define qué puede hacer cada grupo de usuarios en el dataset. Exige sesión (o token en el modo API) igual que `checkLogin()`, así que reemplaza esa línea:

```php
$this->setPermissions([
    'Administrador' => 'all',
    'Ventas'        => 'read,insert,update,export',
    'Consulta'      => 'read',
]);
```

| Acción | Qué permite |
|---|---|
| `read` | Ver la grilla, el formulario, el historial y el listado de la API. Sin `read` en ninguno de sus grupos, el usuario recibe 403. |
| `insert`, `update`, `delete` | Alta, edición y borrado (formulario, API y borrar seleccionados). |
| `export` | Reporte avanzado y exportar seleccionados. |
| `import` | Importar desde CSV o Excel (además de `setCanImport(true)`). |
| `bulk` | Acciones masivas propias (`addBulkAction`). |

- `all` da todas las acciones. La clave `'*'` aplica a cualquier usuario autenticado.
- Un usuario en varios grupos suma los permisos de todos.
- Se combina con `setCanInsert/Update/Delete()` y `setCanImport()`, en cualquier orden: una acción queda permitida solo si las dos cosas la permiten. Así, `setCanDelete(false)` sigue impidiendo borrar aunque el grupo tenga `delete`.
- Los botones que no aplican no se muestran, y el servidor rechaza la operación aunque alguien llame a la URL directamente.
- `isAllowed('export')` te dice en tu propio código si el usuario actual tiene una acción.
- Para ocultar la entrada del menú a quien no tiene acceso, usa `groups` en `app/Config/RagnosMenu.php` (ver [menú declarativo](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu)).

### Ajustar los permisos desde la administración

Un administrador puede cambiar la matriz sin tocar el código: en **Administración > Grupos de usuarios**, abre un grupo y pulsa **Permisos por dataset**. La pantalla lista los datasets de `app/Controllers` que llaman a `setPermissions()` y, para cada uno, deja elegir entre *Lo que dice el código* o permisos *Personalizados* con una casilla por acción.

![Permisos del grupo CAPTURISTA](img/permisos_grupo.jpg)

- Lo personalizado **reemplaza** lo que el código dice para ese grupo, o se lo da si el código no lo mencionaba. Personalizado sin ninguna casilla quita el acceso a ese grupo.
- *Lo que dice el código* borra el ajuste y vuelve a la matriz de `setPermissions()`.
- El grupo de administradores (id 1) no se edita: siempre usa lo del código, para que nadie se quede fuera.
- Los ajustes viven en la tabla `gen_permisos`, con el dataset nombrado por su clase sin `App\Controllers\` (por ejemplo, `Tienda\Productos`). Los scripts de instalación la traen; en una base anterior, `php spark migrate` la crea. Sin la tabla, todo funciona como antes. Con Shield, ver [más abajo](#con-codeigniter-shield).
- Los cambios aplican desde la siguiente petición de cada usuario, también en la API y en el [servidor MCP](../herramientas/mcp.md).

#### Cómo decide Ragnos

Cada petición (pantalla, API o servidor MCP) sigue el mismo camino:

![Cómo se combinan setPermissions(), gen_permisos y setCan*()](img/permisos_flujo.jpg)

1. Se toma la matriz de `setPermissions()` del código.
2. Si en `gen_permisos` hay una fila para el grupo del usuario y ese dataset, esa fila **reemplaza** la entrada del grupo. Si no hay fila, queda la del código. Con fila, la entrada `'*'` del código tampoco cuenta para ese grupo: la fila es todo lo que tiene. El grupo 1 nunca consulta la tabla.
3. Sobre el resultado, `setCan*()` pone el límite final: si el código dice `setCanDelete(false)`, ninguna fila devuelve el borrado.
4. Lo que no queda permitido responde 403 y su botón no aparece.

#### Qué guarda `gen_permisos`

Una fila por grupo y dataset (la pareja `per_grupo` + `per_dataset` es única):

| Columna | Contenido |
|---|---|
| `per_id` | Clave autoincremental. |
| `per_grupo` | Id del grupo (`gen_gruposdeusuarios.gru_id`). |
| `per_dataset` | Clase del dataset sin `App\Controllers\`, por ejemplo `Tienda\Productos`. |
| `per_acciones` | Acciones separadas por comas (`read`, `insert`, `update`, `delete`, `export`, `import`, `bulk`). Vacía = sin acceso. |

Con la demo, si el código de *Productos* da a CAPTURISTA `read,insert,update,import,export`, estas filas significan:

| per_grupo | per_dataset | per_acciones | Efecto |
|---|---|---|---|
| 2 (CAPTURISTA) | `Tienda\Productos` | `read,export` | Solo ve y exporta productos. |
| 3 (INVITADO) | `Tienda\Clientes` | *(vacía)* | Ya no entra a clientes: 403. |
| 2 (CAPTURISTA) | `Tienda\Clientes` | *(sin fila)* | Usa lo que dice el código. |

Lo normal es editarla desde la pantalla, pero son filas comunes: puedes cargarlas con un seeder al desplegar. Usa el Query Builder, que sirve igual en los seis motores (en SQL escrito a mano, MySQL trata la `\` como escape y habría que duplicarla):

```php
db_connect()->table('gen_permisos')->insert([
    'per_grupo'    => 2,
    'per_dataset'  => 'Tienda\Productos',
    'per_acciones' => 'read,export',
]);
```

#### En los seis motores

La pantalla y la lectura de permisos usan el Query Builder de CodeIgniter, sin SQL propio de ningún motor, así que funcionan igual en **MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server**. Los scripts de instalación de los seis motores (`sampledatabase/ragnos_base.sql`, `sampledatabase/postgresql/`, `sampledatabase/sqlite/`, `sampledatabase/oracle/`, `sampledatabase/firebird/` y `sampledatabase/sqlserver/`) crean la tabla, y la migración `AddPermissionsTable` la agrega a una base anterior en cualquiera de ellos. `php spark ragnos:doctor` avisa si falta.

#### Con CodeIgniter Shield

Con `authDriver = 'shield'` los grupos son los de Shield, así que la pantalla vive en **Administración > Permisos por dataset** (`/permisos`) y lista los grupos de `app/Config/AuthGroups.php`. Funciona igual que la nativa, pero los ajustes son permisos de Shield con este formato:

| Permiso de Shield | Significa |
|---|---|
| `ragnos.tienda.productos.export` | El grupo puede exportar en `Tienda\Productos` (dataset en minúsculas, con puntos). |
| `ragnos.tienda.productos.*` | Todas las acciones en ese dataset. |
| `ragnos.tienda.*` o `ragnos.*` | Todas las acciones en esos datasets. |
| `ragnos.tienda.productos.none` | Ajuste sin acciones: el grupo no entra (403). |

![Permisos del grupo capturista con Shield](img/permisos_shield.jpg)

Hay dos lugares para escribirlos, y la pantalla gana:

1. **La pantalla** guarda en la tabla `settings` de Shield (clave `RagnosConfig.shieldPermissions`). *Lo que dice el código* quita ese ajuste.
2. **`$matrix` en `AuthGroups.php`**, en el código y con control de versiones:

    ```php
    public array $matrix = [
        'capturista' => ['ragnos.tienda.productos.read', 'ragnos.tienda.productos.export'],
    ];
    ```

Las mismas reglas: un grupo con ajuste deja de usar lo del código (y el `'*'`) en ese dataset, `setCan*()` pone el límite final y los grupos de `RagnosConfig::$shieldAdminGroups` (`superadmin`, `admin`, `administrador` por omisión) abren la pantalla y no se ajustan. Además, un permiso `ragnos.*` asignado a una persona con `$user->addPermission()` se suma a lo de sus grupos (Shield pide declararlo antes en `AuthGroups::$permissions`). Recuerda que Shield exige `csrfProtection = 'session'` en `app/Config/Security.php`.

`checkUserInGroup()` sigue funcionando igual: es la forma corta de dar todo a unos grupos y nada a los demás.

## Importar desde CSV o Excel

Un dataset puede cargar datos desde un archivo `.csv` o `.xlsx`: dar de alta, actualizar o borrar registros en masa. Se activa con una línea:

```php
$this->setCanImport(true);
$this->setImportLimit(2000);    // opcional, 5000 filas por defecto
$this->setImportModes(['append', 'append_update', 'delete']); // opcional: elegir los modos
```

Con eso aparece el botón **Importar** junto a **Agregar** en la grilla. El asistente tiene tres pasos:

1. **Elegir archivo.** CSV (se detecta el separador `,` `;` tabulador o `|`, y archivos en UTF-8 o Windows-1252) o Excel `.xlsx` (primera hoja). La primera fila son los encabezados. Tamaño máximo 10 MB.
2. **Elegir el modo y relacionar columnas.** Eliges el modo de importación (ver abajo). Ragnos propone la relación comparando cada encabezado con el nombre y la etiqueta de cada campo (sin importar acentos ni mayúsculas); puedes cambiarla o ignorar columnas. En los modos que buscan registros, marcas los **campos clave**.
3. **Validar e importar.** Primero se revisan *todas* las filas con las mismas reglas del formulario; si alguna falla verás la lista de errores por fila y campo, y podrás descargarla como CSV. Si todo está bien, verás cuántas filas se agregarán, actualizarán, borrarán u omitirán. **Importar** hace todo en una sola transacción: o se aplica todo o nada.

### Modos de importación

Son los mismos de PyroStudio:

| Modo (`Ragnos_import_type`) | Fila que ya existe | Fila que no existe | Permiso que pide |
|---|---|---|---|
| **Agregar** (`append`, por defecto) | Se da de alta otra vez (ver abajo) | Se da de alta | `insert` |
| **Actualizar** (`update`) | Se actualiza | Se omite | `update` |
| **Agregar o actualizar** (`append_update`) | Se actualiza | Se da de alta | `insert` y `update` |
| **Agregar sin actualizar** (`append_without_update`) | Se omite, sin cambios | Se da de alta | `insert` |
| **Borrar** (`delete`) | Se borra | Se omite | `delete` |
| **Copiar** (`copy`) | Primero se borra todo lo que el usuario ve; luego cada fila se da de alta | | `delete` e `insert` |

- **Campos clave.** Los modos que buscan (todos menos Agregar y Copiar) encuentran el registro de cada fila por sus campos clave. Por defecto, la llave primaria si el archivo la trae (aunque sea autonumérica); si no, un campo con `is_unique` que venga en el archivo. Se pueden marcar varios (clave compuesta) y pueden ser campos `addSearch` escritos por su texto: primero se resuelve el texto a su clave y luego se busca.
- **Solo lo que el usuario ve.** La búsqueda respeta `_filters()`, el maestro activo y el borrado lógico, igual que la grilla. En un detalle, **Copiar** reemplaza solo los renglones del maestro activo.
- **Al actualizar solo cambian las columnas del archivo.** Las demás conservan su valor (no toman el `default`), y las reglas se aplican como al editar: `is_unique` no cuenta al propio registro.
- **Errores por fila:** clave vacía, clave repetida dentro del archivo o clave que coincide con varios registros.
- Cada fila pasa por el mismo camino que el formulario: `_beforeInsert`/`_afterInsert`, `_beforeUpdate`/`_afterUpdate` o `_beforeDelete`/`_afterDelete`, y la auditoría. La interfaz pide confirmación antes de **Borrar** y **Copiar**.
- **Borrar y Copiar vienen apagados.** Sin `setImportModes()`, el dataset ofrece Agregar, Actualizar, Agregar o actualizar y Agregar sin actualizar. Borrar y Copiar, que quitan registros, solo aparecen si los incluyes en `setImportModes()`. De los modos del dataset, cada usuario ve los que permita su permiso.

Detalles de conversión:

| Tipo de campo | Qué acepta la celda |
|---|---|
| `addSearch` (relación) | La clave del registro relacionado o su texto descriptivo (primer campo de `setTableFields` del dataset relacionado). Si el texto coincide con más de un registro, la fila se marca como ambigua. |
| `switch` | `1/0`, `sí/no`, `si/no`, `yes/no`, `true/false`, `verdadero/falso`. |
| `dropdown` / `multiselect` | La clave de la opción o su etiqueta. |
| `date` | `AAAA-MM-DD`, `DD/MM/AAAA` o una fecha de Excel. |
| `money` | Números con o sin símbolo y separadores de miles (`$1,234.50` o `1.234,50`). |

Al dar de alta, una celda vacía o una columna sin relacionar usa el valor por defecto del campo. No se importan campos de archivo ni campos calculados; la clave autonumérica solo sirve como campo clave.

Qué esperar en tres casos frecuentes:

- **Quién puede importar.** Se necesita `setCanImport(true)` y, con `setPermissions()`, la acción `import` (en el código, en *Grupos de usuarios* o, con Shield, `ragnos.<dataset>.import`) más el permiso de cada modo (tabla de arriba). Sin `setPermissions()`, puede importar cualquiera que pueda entrar al dataset, con los modos que permitan `setCanInsert/Update/Delete()`. Si no queda ningún modo, no hay botón y `POST <dataset>/import` responde 403.
- **Columnas de varias tablas.** Solo se escribe en la tabla del dataset. Una columna de otra tabla sirve si corresponde a un `addSearch` (se busca la clave o la descripción; si no existe o hay varias, es error de esa fila). Las columnas sin campo se ignoran. Nunca se crean registros relacionados: importa primero los catálogos. La búsqueda ve lo mismo que la ventana de búsqueda del formulario: se necesita permiso de lectura en el otro dataset y solo cuentan los registros que dejan ver sus `_filters()`; uno oculto se reporta como inexistente.
- **Filas que ya existen.** Elige el modo: *Agregar o actualizar*, *Actualizar* o *Agregar sin actualizar*. En el modo *Agregar*, una fila repetida se trata como un alta: si el campo que identifica al registro tiene `is_unique`, la revisión la marca y no se guarda nada; si solo lo impide la llave primaria o un índice único de la base, falla al guardar y se deshace todo; si nada lo impide, se crea un duplicado.

La importación también está disponible por API: ver [Importar registros](../avanzado/guia_modo_api.md#5-importar-registros-post-multipart).

## Acciones masivas

Con acciones masivas, la grilla muestra una casilla en cada fila (y una en el encabezado para seleccionar toda la página) y el botón **Seleccionados** con las acciones disponibles. La selección se conserva al cambiar de página.

```php
$this->setBulkActions();   // Borrar seleccionados (si setCanDelete sigue en true) y Exportar seleccionados (Excel)
```

También puedes declarar acciones propias. Cada una se ejecuta **una vez por fila seleccionada**, dentro de su propia transacción:

```php
$this->addBulkAction('marcarEnviadas', 'Marcar como enviadas', 'marcarEnviada', ['icon' => 'bi-truck']);

protected function marcarEnviada($id, array $orden)
{
    if ($orden['status'] === 'Cancelled') {
        return 'Está cancelada; no se puede enviar.';   // esta fila queda con error
    }
    $this->db->table('orders')->where('orderNumber', $id)
        ->update(['status' => 'Shipped', 'shippedDate' => date('Y-m-d')]);
}
```

- El tercer parámetro es el nombre de un método del dataset o cualquier *callable*. Recibe la llave primaria y el registro completo. Declara el método `protected`: solo lo llama la acción masiva. Si es `public`, Ragnos tampoco lo deja responder por URL, porque ahí se saltaría el token, los permisos y los filtros.
- Devolver un texto o `false`, o llamar a `raise()`, marca esa fila con error y deshace lo que se hizo en ella. Las demás filas siguen.
- `addBulkAction()` activa por sí sola las acciones masivas. Opciones: `icon` (Bootstrap Icons) y `confirm` (texto de confirmación; `{0}` es el número de registros).
- Solo se procesan registros visibles con los filtros del dataset (`_filters()`, maestro-detalle, borrado lógico).
- **Borrar seleccionados** pasa por `_beforeDelete` y `_afterDelete` en cada fila, como el botón de borrar; si un hook rechaza una fila, las demás se borran igual.
- Al terminar se muestra el resumen ("8 de 10 registros procesados") y la lista de filas que no se procesaron con su motivo. Esas filas siguen seleccionadas.
- Máximo 1000 registros por operación.

La misma acción está disponible por API: ver [Acciones masivas](../avanzado/guia_modo_api.md#6-acciones-masivas-post).

## Definición de campos

Use `addField(name, options)` para describir validación, presentación y persistencia.
Para una referencia completa de todas las opciones y tipos de campo, consulta la [Guía de Campos](campos.md).

Opciones habituales:

- `label`: texto visible.
- `rules`: reglas de validación (CI4 + validadores Ragnos como `money`, `readonly`).
- `type`: `text`, `hidden`, etc.
- `query`: expresión SQL para campos virtuales.

Ejemplos:

- Campo simple: required, texto.
- Campo numérico: `numeric`.
- Monetario: `rules => 'required|money'`.
- Readonly / Hidden: visible en grilla, no editable.
- Calculado: `query => "concat(...)"` (no se persiste).

## Relaciones entre datasets (`addSearch`)

- Para relaciones más complejas tipo cabecera-lineas, consulta la guía de [Maestro-Detalle](maestro-detalle.md).

La función `addSearch(campoLocal, 'Namespace\Del\DatasetRelacionado')` es una herramienta poderosa que conecta dos datasets.

### Búsqueda Contextual Inteligente

Al vincular un campo con otro dataset, Ragnos habilita automáticamente **búsquedas contextuales**. Esto significa que el criterio de búsqueda no se limita solo al ID o al campo principal, sino que se extiende a **todos los campos visibles** definidos en el `setTableFields()` del dataset relacionado.

**Ejemplo:**
Imagina que estás en el módulo de **Pagos** (`Tienda/Pagos`) y necesitas seleccionar un **Cliente**.
Si en el dataset de **Clientes** (`Tienda/Clientes`) definiste:

```php
$this->setTableFields([
    'customerName',
    'Contacto', // Campo calculado: concat(contactLastName, ', ', contactFirstName)
    'salesRepEmployeeNumber' // Empleado a cargo
]);
```

Cuando busques un cliente desde el formulario de Pagos, podrás escribir:

- Una parte del **Nombre de la empresa** (`customerName`).
- El **Nombre del contacto** (`Contacto`).
- O incluso el **Nombre del empleado** a cargo.

Ragnos buscará coincidencias en cualquiera de esos campos definidos en el dataset destino, ofreciendo una experiencia de usuario mucho más flexible y potente sin escribir SQL adicional.

### La llave se comprueba al guardar

La ventana de búsqueda solo ofrece los registros que el usuario puede ver en el dataset relacionado: necesita su permiso de lectura y se aplican sus `_filters()` y su borrado lógico. Al guardar, Ragnos comprueba lo mismo con la llave que llega, venga del formulario, de la API o de MCP. Si el registro no existe o el usuario no puede verlo, no se guarda nada y el campo muestra el error *"El registro elegido en "Cliente" no existe o no tiene acceso a él"* (el mismo mensaje en los dos casos, para no revelar si existe).

| Caso | Qué pasa |
|---|---|
| Alta o cambio a un registro visible | Se guarda. |
| Alta o cambio a un registro oculto o inexistente | Se rechaza con un error en ese campo. |
| Se edita un registro que ya apuntaba a uno oculto, sin cambiar esa llave | Se guarda. Se compara con lo que hay en la base, no con lo que diga la petición. |
| Llave vacía | Se guarda como `NULL` (usa `required` si debe ser obligatoria). |
| La llave es el `default` declarado en el campo, en un alta | Se acepta: la decidió tu código. |
| La llave la pone un hook (`_beforeInsert`, `_beforeUpdate`) en `$data` | No se revisa: es código del servidor. |

El tercer parámetro de `addSearch()` (el filtro de la búsqueda) solo acota lo que ofrece la ventana; no se comprueba al guardar. Si es una regla de negocio, valídala en un hook con `raise()`.

Para usar otra regla, redefine `_isSearchKeyVisible()` en el dataset que tiene el `addSearch`:

```php
public function _isSearchKeyVisible(string $fieldName, $key): bool
{
    // Cualquier usuario puede asignar cualquier vendedor, aunque no lo vea en su catálogo
    return $fieldName === 'salesRepEmployeeNumber' || parent::_isSearchKeyVisible($fieldName, $key);
}
```

### Agrupación Automática en Reportes

Otra ventaja clave es que los campos asociados mediante `addSearch` se convierten automáticamente en **criterios de agrupación** disponibles en el generador de reportes. Esto permite agrupar métricas (como ventas totales) por cualquiera de los criterios de búsqueda (ej. Ventas por "Empleado a cargo" del cliente) sin configuración extra.

### Ventajas de `addSearch`

- **Reutilización**: Define la lógica de "cómo buscar un cliente" una sola vez en el dataset de Clientes, y úsalo en Pagos, Órdenes, etc.
- **Sin Joins Manuales**: El framework gestiona las consultas subyacentes.
- **UX Superior**: Selectores intuitivos que buscan por múltiples atributos relevantes.

### Prevención de Referencias Circulares

Al utilizar la función `addSearch()` para relacionar datasets, es de vital importancia asegurar que no se introduzcan referencias circulares, ya sean de manera directa o indirecta. Una referencia circular directa ocurre cuando un dataset **A** define una búsqueda hacia un dataset **B**, y a su vez, el dataset **B** define una búsqueda de vuelta hacia el dataset **A**. Esto genera un bucle infinito que puede saturar los recursos del servidor y provocar que el sistema falle inesperadamente al intentar resolver la dependencia mutua.

El problema tiende a ser aún más difícil de detectar cuando se trata de referencias circulares indirectas. Por ejemplo, el dataset **A** se relaciona con **B**, el dataset **B** con **C**, y finalmente **C** establece una relación mediante `addSearch()` que apunta de regreso al dataset **A**. Esta cadena de dependencias ocultas no solo afecta los tiempos de carga, sino que rompe completamente las consultas SQL automatizadas y procesos de agrupación que el framework intenta resolver en segundo plano.

Para evitar este inconveniente que compromete la estabilidad de la aplicación, se recomienda planificar proactivamente la arquitectura de los datos antes de implementar las relaciones. Es fundamental revisar el diseño de los módulos y mantener una jerarquía estricta (por ejemplo, de catálogos maestros hacia transacciones u operaciones dependientes), asegurando que el flujo de dependencias avance en una sola dirección y nunca retorne a un punto de origen ya evaluado.

## Configuración de la grilla

- `setTableFields([...])` define columnas visibles en el listado (DataTable).

!!! info "Importancia del primer campo"

    El **primer campo** que se agrega en `setTableFields()` es muy relevante, pues es el campo que se usará como **"descripción" del registro**. Este es el texto que aparece al seleccionar el registro en los controles de búsqueda, o en los dropdowns asociados con este catálogo. Por ello es importante seleccionarlo muy bien, y de hecho puede ser un campo calculado que combine dos o más campos, como en el caso del catálogo de "empleados" donde se ha usado el `nombreCompleto` como primer campo.

- Puede incluir campos virtuales y etiquetas.
- `setSortingField('campo', 'desc')` define el ordenamiento inicial.

### Filtros de la grilla

Toda grilla trae un botón **Filtros** (el embudo). No hay que programar nada: trabaja sobre las columnas de `setTableFields()`.

![Condiciones Estado es igual a En espera y Fecha de orden mayor o igual a 2005](img/filtros_condiciones.jpg)

- **Condiciones…** abre una ventana para combinar condiciones (todas deben cumplirse). El campo decide el control: una lista muestra sus opciones, una fecha un calendario, un número una caja numérica.
- Operadores: *contiene*, *es igual a*, *es distinto de*, *menor / mayor (o igual)*, *está vacío* y *tiene valor*. *Contiene* busca como el cuadro de búsqueda (sin mayúsculas ni acentos, sobre el texto que se ve); las comparaciones usan la clave en una lista y el texto visible en un buscador (`addSearch`) o un campo calculado.
- **Guardar filtro actual…** guarda, con un nombre, la búsqueda, el campo elegido en *En*, el orden y las condiciones. Los filtros son **personales** (de cada usuario y de cada catálogo) y se aplican con un clic desde el mismo menú; el botón de basura los borra. Guardar con un nombre que ya existe lo reemplaza.

![Menú Filtros con un filtro guardado y la grilla filtrada](img/filtros_menu.jpg)

Los filtros guardados viven en la tabla `gen_filtros` (la crean los scripts base y `php spark migrate`; `php spark ragnos:doctor` avisa si falta). Funcionan en MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server, con la autenticación nativa y con Shield. Las condiciones viajan en el parámetro `sConditions` de la grilla, se validan contra las columnas de la grilla y los valores numéricos o de fecha se revisan antes de llegar a la base de datos.

## Ciclo de vida (Hooks)

Puedes intervenir en el ciclo de vida de los datos y de la interfaz mediante hooks: métodos públicos como `_beforeInsert()`, `_afterUpdate()` o `_filters()` que defines en tu dataset. Las condiciones de `_filters()` limitan la grilla y el listado de la API, y también las operaciones por ID (leer, editar, borrar e historial) y el reporte avanzado: un registro que no pasa el filtro responde como inexistente.

👉 **[Ver la Guía Completa de Hooks y Eventos](../avanzado/hooks.md)**

## Tipos de campo soportados (resumen)

- Texto, Numérico, Money (validador `money`), Readonly, Hidden, Calculado (`query`), Relación (vía `addSearch`), Clave primaria.
- Campos con `query` o sin columna física no se insertan ni actualizan; solo se calculan en lectura.

## Qué NO se escribe en Ragnos

Con `RDatasetController` no necesitas:

- Modelos CRUD manuales.
- Controladores con SQL explícito.
- Formularios y validaciones duplicadas.

Todo se genera desde la metadata del dataset.

## Buenas Prácticas y Recomendaciones

- **Diseño First**: Diseña primero la base de datos de manera sólida.
- **Un dataset = una tabla**: Cada dataset debe gestionar una tabla principal. Si necesitas vistas complejas, crea un `RQueryController`.
- **Campos Virtuales**: Usa `query` en `addField` para conciliar columnas (ej. nombre completo) en buscar/listar sin desnormalizar la BD.
- **Centralización**: Si una validación es regla de negocio, ponla en `rules` del dataset, no en el cliente.
- **Desacoplamiento**: Usa los hooks para limpiar caché o registrar eventos, pero evita poner lógica de negocio pesada directamente en el controlador; llama a servicios o librerías reutilizables.

## Próximos pasos

- Crear nuevos datasets siguiendo este patrón.
- Extender validadores y tipos.
- Integrar reportes y optimizar caché por eventos.
- Mantener la metadata consistente para escalabilidad.
