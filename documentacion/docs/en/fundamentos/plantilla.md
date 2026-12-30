# Ragnos CLI Generator

The **Ragnos CLI Generator** is a command-line tool integrated into Spark (CodeIgniter 4) that allows creating [`RDatasetController`](../datasets/datasets.md) skeletons in seconds.

You can see this generator in action in the [Getting Started](primeros_pasos.md) guide.

---

## 📋 Table of Contents

1. [Installation](#installation)
2. [Command Syntax](#command-syntax)
3. [Usage Examples](#usage-examples)
4. [Intelligent Type Mapping](#intelligent-type-mapping)
5. [Benefits](#benefits)

---

## Installation {#installation}

The Ragnos CLI Generator comes pre-installed with the Ragnos package. Just make sure you have Ragnos correctly installed in your CodeIgniter 4 project.

1. Verify command availability by running:

```bash
php spark list
```

You should see the `Ragnos` group and the commands `ragnos:make` and `ragnos:make:query`.

---

## Command Syntax {#command-syntax}

### 1. Generate from Table (RDatasetController)

```bash
php spark ragnos:make [ControllerName] [Options]
```

#### Arguments (ragnos:make)

| Argument         | Description                                                  |
| :--------------- | :----------------------------------------------------------- |
| `ControllerName` | The path and name of the class (e.g., `Inventory/Products`). |

#### Options (ragnos:make)

| Option   | Description                    |
| :------- | :----------------------------- |
| `-table` | Exact name of the table in DB. |
| `-menu`  | Adds the dataset to the menu ([`app/Config/RagnosMenu.php`](../frontend/personalizacion_ui.md#declarative-menu-ragnosmenu)). With a value (`--menu="Catalogs"`) it goes inside that dropdown; without one, on the bar. |
| `-from-spec` | Generates the dataset from a JSON spec instead of reading the table (see example 4). |
| `-dry-run` | With `--from-spec`: validates the spec and prints the PHP without writing anything. |

---

### 2. Generate from Query (RQueryController)

```bash
php spark ragnos:make:query [ControllerName] [Options]
```

#### Arguments (ragnos:make:query)

| Argument         | Description                                               |
| :--------------- | :-------------------------------------------------------- |
| `ControllerName` | The path and name of the class (e.g., `Dashboard/Sales`). |

#### Options (ragnos:make:query)

| Option   | Description              |
| :------- | :----------------------- |
| `-query` | The SQL query in quotes. |

---

## Usage Examples {#usage-examples}

### 1. Basic Usage (Auto-detection)

If your controller is `Products` and table `products`:

```bash
php spark ragnos:make Store/Products
```

### 2. Usage with Specific Table

```bash
php spark ragnos:make Admin/Users -table app_users_tbl
```

### 3. With Relations and a Menu Entry

```bash
php spark ragnos:make School/Students --table students --menu="School"
```

If `students.group_id` is a foreign key to `groups` and you already have a dataset with `setTableName('groups')` (for example, `School/Groups`), the generator writes the relation:

```php
$this->addField('group_id', [
    'label' => 'Group id',
    'rules' => 'required',
]);
$this->addSearch('group_id', 'School\\Groups');
```

If that dataset doesn't exist yet, it leaves the relation commented out with the command to create it:

```php
// TODO: crea el dataset de la tabla 'groups' y descomenta la búsqueda:
//   php spark ragnos:make School/Groups --table groups
// $this->addSearch('group_id', 'School\\Groups');
```

!!! tip "Generate the catalogs first"

    Create datasets following the relations: first the catalogs (`groups`), then the tables that use them (`students`). That way every `addSearch()` comes out ready. Foreign keys are read the same way on MySQL/MariaDB (InnoDB), PostgreSQL, SQLite, Oracle, Firebird and SQL Server; multi-column keys are skipped.

### 4. From a JSON spec (`--from-spec`)

A tool can describe the dataset in a JSON file (the *dataset spec*) and let Ragnos write the controller. The code then always follows the conventions of your Ragnos version, and no database connection is needed.

!!! tip "With PyroStudio you do not write the spec by hand"

    [PyroStudio](../herramientas/pyrostudio.md#6-generate-your-datasets-from-pyrostudio), the database client by the author of Ragnos, generates the spec with a right click on the table: it fills it from the schema, lets you adjust it in a dialog, validates it against Ragnos' JSON Schema and can even run the command for you.

```bash
php spark ragnos:make --from-spec=products.json --dry-run   # validates and prints the PHP
php spark ragnos:make --from-spec=products.json             # creates the controller and, if the spec has "menu", the menu entry
php spark ragnos:make Catalog/Products --from-spec=products.json   # another path for the controller
```

```json
{
  "ragnosSpec": 1,
  "controller": "School/Students",
  "table": "students",
  "primaryKey": { "name": "id", "autoIncrement": true },
  "fields": [
    { "name": "name", "label": "Name", "rules": "required|max_length[80]" },
    { "name": "group_id", "label": "Group", "rules": "required", "search": { "table": "groups", "controller": "School/Groups" } },
    { "name": "active", "label": "Active", "type": "switch" }
  ],
  "grid": ["name", "group_id"],
  "access": { "groups": ["Administrador"], "canImport": true },
  "menu": { "title": "Students", "icon": "bi-people", "parent": "School" }
}
```

If the spec has errors, the command prints one per line with its path (`fields[2].type: valor "combo" no válido`) and writes nothing. It never overwrites an existing controller. The full format reference, for anyone generating specs from their own tool, lives in the repository: [spec guide](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/dataset-spec.md), [JSON Schema](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/ragnos-dataset-spec-1.schema.json) and [example](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/ejemplos/productos.json).

---

## Intelligent Type Mapping {#intelligent-type-mapping}

Ragnos chooses the component according to your DB:

| DB Type      | Ragnos Type | Auto-generated Rules        |
| :----------- | :---------- | :-------------------------- |
| `INT`        | `number`    | `required \| integer`       |
| `INT` with a foreign key | `addSearch()` to the other table's dataset | `required` |
| `DECIMAL`    | `money`     | `required \| decimal`       |
| `DATE`       | `date`      | `required`                  |
| `TEXT`       | `textarea`  | `required`                  |
| `TINYINT(1)` / `BOOLEAN` | `switch` | `permit_empty`     |
| `ENUM('a','b')` | `dropdown` with its options | `required \| in_list[a,b]` |
| `VARCHAR`    | `text`      | `required \| max_length[n]` |
| Name containing `image` or `foto` | `imageupload` | `permit_empty` |

It works the same with MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server: each engine's type names (`character varying`, `int4`, `VARCHAR(50)`, `REAL`, `NUMBER(10,2)`, `VARCHAR2`, `BLOB SUB_TYPE TEXT`, `NVARCHAR`, `BIT`, `DATETIME2`...) are translated to this table. On SQLite, the length comes from the declared type (`VARCHAR(50)` → `max_length[50]`).

---

## Benefits {#benefits}

1. **Speed:** Create a CRUD in 10 seconds.
2. **Standardization:** Avoids copy-paste errors and namespace issues.
3. **Cleanliness:** Generates readable labels ("Start Date" instead of "start_date").

## Official New Dataset Template

If you want to create a new Dataset from scratch, without using the command line, use this template as a guide to define the recommended structure and conventions.

```php
<?php

namespace App\Controllers\Store;

use Ragnos\Controllers\RDatasetController;

class Exampledataset extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();
        $this->setTitle('Example');
        $this->setTableName('example_table');
        $this->setIdField('id');
        $this->setAutoIncrement(true);

        $this->addField('name', [
            'label' => 'Name',
            'rules' => 'required'
        ]);

        $this->setTableFields(['name']);
    }
}
```

## Using the template

1. **Copy** the code into `app/Controllers/Folder/Name.php`. Use a single capital letter per name (`Mymodule`, not `MyModule`): with two, the lowercase URL answers 404 on Linux.
2. **Adjust** the namespace, class, table, primary key and fields. The table must already exist: Ragnos does not create it.
3. **Open it** at `/folder/name`. There is nowhere to register it: with CodeIgniter's automatic routes, the screen and the [API](../avanzado/guia_modo_api.md) answer at that same address. If you use explicit routes, see [Configuration](configuracion.md).
4. **Add it to the menu** in [`app/Config/RagnosMenu.php`](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu).
5. **Protect it**: `checkLogin()` only asks for a session. To decide who reads, edits or deletes, declare `setPermissions()` ([Authentication and permissions](../avanzado/autenticacion_integrada.md)).

The types and options of each field are in [Field types](../datasets/campos.md), and relationships (`addSearch`, master-detail) in [Datasets](../datasets/datasets.md). Validations are written once, in `rules`, and checked on the server.
