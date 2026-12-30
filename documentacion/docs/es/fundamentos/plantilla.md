# Ragnos CLI Generator

El **Generador CLI de Ragnos** es una herramienta de línea de comandos integrada en Spark (CodeIgniter 4) que permite crear esqueletos de [`RDatasetController`](../datasets/datasets.md) en segundos.

Puedes ver este generador en acción en la guía de [Primeros Pasos](primeros_pasos.md).

---

## 📋 Tabla de Contenidos

1. [Instalación](#instalacion)
2. [Sintaxis del Comando](#sintaxis-del-comando)
3. [Ejemplos de Uso](#ejemplos-de-uso)
4. [Mapeo Inteligente de Tipos](#mapeo-inteligente-de-tipos)
5. [Beneficios](#beneficios)

---

## Instalación {#instalacion}

El Generador CLI de Ragnos viene preinstalado con el paquete Ragnos. Solo asegúrate de tener Ragnos correctamente instalado en tu proyecto CodeIgniter 4.

1. Verifica que la disponibilidad del comando ejecutando:

```bash
php spark list
```

Deberías ver el grupo `Ragnos` y los comandos `ragnos:make` y `ragnos:make:query`.

---

## Sintaxis del Comando {#sintaxis-del-comando}

### 1. Generar desde Tabla (RDatasetController)

```bash
php spark ragnos:make [NombreControlador] [Opciones]
```

#### Argumentos (ragnos:make)

| Argumento           | Descripción                                                |
| :------------------ | :--------------------------------------------------------- |
| `NombreControlador` | La ruta y nombre de la clase (ej. `Inventario/Productos`). |

#### Opciones (ragnos:make)

| Opción   | Descripción                      |
| :------- | :------------------------------- |
| `-table` | Nombre exacto de la tabla en BD. |
| `-menu`  | Agrega el dataset al menú ([`app/Config/RagnosMenu.php`](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu)). Con un valor (`--menu="Catálogos"`) lo pone dentro de ese desplegable; sin valor, en la barra. |
| `-from-spec` | Genera el dataset desde una spec JSON en lugar de leer la tabla (ver el ejemplo 4). |
| `-dry-run` | Con `--from-spec`: valida la spec y muestra el PHP sin escribir nada. |

---

### 2. Generar desde Consulta (RQueryController)

```bash
php spark ragnos:make:query [NombreControlador] [Opciones]
```

#### Argumentos (ragnos:make:query)

| Argumento           | Descripción                                            |
| :------------------ | :----------------------------------------------------- |
| `NombreControlador` | La ruta y nombre de la clase (ej. `Dashboard/Ventas`). |

#### Opciones (ragnos:make:query)

| Opción   | Descripción                     |
| :------- | :------------------------------ |
| `-query` | La consulta SQL entre comillas. |

---

## Ejemplos de Uso {#ejemplos-de-uso}

### 1. Uso Básico (Tabla)

Si tu controlador es `Productos` y tabla `productos`:

```bash
php spark ragnos:make Tienda/Productos
```

### 2. Uso con Tabla Específica

```bash
php spark ragnos:make Admin/Usuarios -table app_users_tbl
```

### 3. Con relaciones y entrada en el menú

```bash
php spark ragnos:make Escuela/Alumnos --table alumnos --menu="Escuela"
```

Si `alumnos.grupo_id` es una llave foránea hacia `grupos` y ya tienes un dataset con `setTableName('grupos')` (por ejemplo, `Escuela/Grupos`), el generador escribe la relación:

```php
$this->addField('grupo_id', [
    'label' => 'Grupo id',
    'rules' => 'required',
]);
$this->addSearch('grupo_id', 'Escuela\\Grupos');
```

Si todavía no existe ese dataset, la deja comentada con el comando para crearlo:

```php
// TODO: crea el dataset de la tabla 'grupos' y descomenta la búsqueda:
//   php spark ragnos:make Escuela/Grupos --table grupos
// $this->addSearch('grupo_id', 'Escuela\\Grupos');
```

!!! tip "Genera primero los catálogos"

    Crea los datasets en el orden de las relaciones: primero los catálogos (`grupos`), después las tablas que los usan (`alumnos`). Así cada `addSearch()` sale listo. Las llaves foráneas se leen igual en MySQL/MariaDB (InnoDB), PostgreSQL, SQLite, Oracle, Firebird y SQL Server; las de varias columnas se omiten.

### 4. Desde una spec JSON (`--from-spec`)

Una herramienta puede describir el dataset en un archivo JSON (la *spec de dataset*) y dejar que Ragnos escriba el controlador. Así el código siempre sigue las convenciones de tu versión de Ragnos, y no hace falta conexión a la base de datos.

!!! tip "Con PyroStudio no escribes la spec a mano"

    [PyroStudio](../herramientas/pyrostudio.md#6-genera-tus-datasets-desde-pyrostudio), el cliente de bases de datos del mismo autor de Ragnos, genera la spec con un clic derecho sobre la tabla: la llena desde el esquema, te deja ajustarla en un diálogo, la valida contra el JSON Schema de Ragnos y hasta puede ejecutar el comando por ti.

```bash
php spark ragnos:make --from-spec=productos.json --dry-run   # valida y muestra el PHP
php spark ragnos:make --from-spec=productos.json             # crea el controlador y, si la spec trae "menu", la entrada del menú
php spark ragnos:make Catalogo/Productos --from-spec=productos.json   # otra ruta para el controlador
```

```json
{
  "ragnosSpec": 1,
  "controller": "Escuela/Alumnos",
  "table": "alumnos",
  "primaryKey": { "name": "id", "autoIncrement": true },
  "fields": [
    { "name": "nombre", "label": "Nombre", "rules": "required|max_length[80]" },
    { "name": "grupo_id", "label": "Grupo", "rules": "required", "search": { "table": "grupos", "controller": "Escuela/Grupos" } },
    { "name": "activo", "label": "Activo", "type": "switch" }
  ],
  "grid": ["nombre", "grupo_id"],
  "access": { "groups": ["Administrador"], "canImport": true },
  "menu": { "title": "Alumnos", "icon": "bi-people", "parent": "Escuela" }
}
```

Si la spec tiene errores, el comando muestra uno por línea con su ruta (`fields[2].type: valor "combo" no válido`) y no escribe nada. Nunca sobrescribe un controlador existente. La referencia completa del formato, para quien quiera generar specs desde su herramienta, está en el repositorio: [guía de la spec](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/dataset-spec.md), [JSON Schema](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/ragnos-dataset-spec-1.schema.json) y [ejemplo](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/ejemplos/productos.json).

---

## Mapeo Inteligente de Tipos {#mapeo-inteligente-de-tipos}

Ragnos elige el componente según tu BD:

| Tipo BD      | Tipo Ragnos | Reglas Auto-generadas       |
| :----------- | :---------- | :-------------------------- |
| `INT`        | `number`    | `required \| integer`       |
| `INT` con llave foránea | `addSearch()` hacia el dataset de la otra tabla | `required` |
| `DECIMAL`    | `money`     | `required \| decimal`       |
| `DATE`       | `date`      | `required`                  |
| `TEXT`       | `textarea`  | `required`                  |
| `TINYINT(1)` / `BOOLEAN` | `switch` | `permit_empty`     |
| `ENUM('a','b')` | `dropdown` con sus opciones | `required \| in_list[a,b]` |
| `VARCHAR`    | `text`      | `required \| max_length[n]` |
| Nombre con `image` o `foto` | `imageupload` | `permit_empty` |

Funciona igual con MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server: los nombres de tipo de cada motor (`character varying`, `int4`, `VARCHAR(50)`, `REAL`, `NUMBER(10,2)`, `VARCHAR2`, `BLOB SUB_TYPE TEXT`, `NVARCHAR`, `BIT`, `DATETIME2`...) se traducen a esta tabla. En SQLite, la longitud sale del tipo declarado (`VARCHAR(50)` → `max_length[50]`).

---

## Beneficios {#beneficios}

1. **Velocidad:** Crea un CRUD en 10 segundos.
2. **Estandarización:** Evita errores de copy-paste y namespaces.
3. **Limpieza:** Genera etiquetas legibles ("Fecha Alta" en lugar de "fecha_alta").

## Plantilla oficial de nuevo Dataset

Si quieres crear un nuevo Dataset desde cero, sin utilizar la línea de comandos, utiliza esta plantilla como guía para definir la estructura y convenciones recomendadas.

```php
<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Ejemplodataset extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();
        $this->setTitle('Ejemplo');
        $this->setTableName('example_table');
        $this->setIdField('id');
        $this->setAutoIncrement(true);

        $this->addField('name', [
            'label' => 'Nombre',
            'rules' => 'required'
        ]);

        $this->setTableFields(['name']);
    }
}
```

## Usar la plantilla

1. **Copia** el código en `app/Controllers/Carpeta/Nombre.php`. Usa una sola mayúscula por nombre (`Mimodulo`, no `MiModulo`): con dos, la URL en minúsculas responde 404 en Linux.
2. **Ajusta** el espacio de nombres, la clase, la tabla, la llave primaria y los campos. La tabla ya debe existir: Ragnos no la crea.
3. **Ábrelo** en `/carpeta/nombre`. No hay que registrarlo en ningún lado: con las rutas automáticas de CodeIgniter, la pantalla y la [API](../avanzado/guia_modo_api.md) responden en esa misma dirección. Si usas rutas explícitas, revisa [Configuración](configuracion.md).
4. **Agrégalo al menú** en [`app/Config/RagnosMenu.php`](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu).
5. **Protégelo**: `checkLogin()` solo pide una sesión. Para decidir quién lee, edita o borra, declara `setPermissions()` ([Autenticación y permisos](../avanzado/autenticacion_integrada.md)).

Los tipos y opciones de cada campo están en [Tipos de campo](../datasets/campos.md), y las relaciones (`addSearch`, maestro-detalle) en [Datasets](../datasets/datasets.md). Las validaciones se escriben una sola vez, en `rules`, y se comprueban en el servidor.
