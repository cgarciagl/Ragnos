# Rendimiento con muchos datos

Esta página dice qué esperar de Ragnos con tablas de un millón de registros, qué hace por ti y qué te toca decidir a ti.

## Cuánto tarda

Mediciones con la demo Classicmodels ampliada a un millón de clientes, un millón de órdenes, un millón de pagos y dos millones de renglones, en una máquina de 4 núcleos y 15 GB de memoria. Es el tiempo completo de la petición, sin agregar ningún índice a los que trae la demo. En los ordenamientos y las búsquedas, MariaDB trabajó con 2 GB de memoria para datos (mira [Memoria de la base de datos](#memoria-de-la-base-de-datos)). Tómalas como orden de magnitud: tu servidor y tus datos darán otras.

| Operación | MariaDB 10.11 | PostgreSQL 16 |
|---|---|---|
| Primera página de un listado | 0.3 a 0.7 s | 0.1 a 0.2 s |
| Última página (registro 1 000 000) | 0.5 a 0.8 s | 0.2 a 1.3 s |
| Filtrar por estado o por fecha | 0.5 a 0.7 s | 0.2 s |
| Ordenar por el texto de una relación (`addSearch`) | 1 a 4 s | 0.3 a 1 s |
| Buscar un texto en clientes, en todas las columnas | 2 s | 4 a 5 s |
| Buscar un número en órdenes, con un total calculado | 2 a 4 s | 7 s |
| El mismo número, solo en su columna | 0.5 s | 0.7 s |

El reporte avanzado y las importaciones se midieron en MariaDB:

| Operación | Tiempo |
|---|---|
| Reporte avanzado de 19 484 filas | 2.6 s |
| Pasar ese reporte a Excel | 2.2 s |
| Validar un archivo de 5 000 filas | 5 s |
| Importar esas 5 000 filas | 11 s |

## Qué hace Ragnos por ti

- **Solo trae la página que se ve.** Cuando la grilla tiene relaciones o campos calculados, primero pide las llaves de la página, ya ordenadas, y después completa esas pocas filas. Así un total por subconsulta se calcula para 10 filas y no para toda la tabla.
- **Cuenta una vez, o ninguna.** Si la página trae menos filas que el límite, el total ya se sabe y no se consulta.
- **No busca letras en números.** Al buscar "garcía", omite los campos calculados con regla `money`, `decimal`, `numeric` o `integer`.
- **Resuelve de una vez los totales y las relaciones que buscas.** En una tabla de más de 20 000 registros no suma los renglones orden por orden: pide en un solo recorrido qué órdenes suman lo que buscas (mira [Campos calculados](#campos-calculados-que-se-buscan-filtran-u-ordenan)).
- **Pone un tope al reporte avanzado**, para que un reporte sin filtros no agote la memoria del servidor.

## Qué te toca a ti

### Índices

Agrega un índice a las columnas por las que se filtra a menudo y a todas las llaves foráneas:

```sql
CREATE INDEX orders_orderDate ON orders (orderDate);
```

La búsqueda de la grilla busca el texto en cualquier parte del valor ("contiene"), y un índice normal no sirve para eso: el motor recorre la tabla. Con tablas muy grandes, enseña a tus usuarios a buscar en una sola columna o a usar el botón **Filtros**.

### Campos calculados que se buscan, filtran u ordenan

Un campo con `query` no se puede indexar. Mostrarlo en la grilla sale barato, pero **buscar, filtrar u ordenar por él obliga a calcularlo en cada fila**. En la prueba, filtrar las órdenes con total mayor que 10 000 tardó 3 s en MariaDB y 4 s en PostgreSQL.

Esos tiempos dependen de que Ragnos reconozca la consulta y pueda calcular todos los totales en un solo recorrido. Lo hace cuando tiene esta forma:

```sql
select sum(od.`quantityOrdered` * od.`priceEach`) from orderdetails od where od.`orderNumber` = orders.`orderNumber`
```

- Es un solo `SUM`, `AVG`, `MIN` o `MAX` sobre una tabla, sin más condiciones que la que une el renglón con el registro.
- La condición usa el campo ID del dataset, y es un número entero en las dos tablas.
- El motor es MySQL, MariaDB o PostgreSQL.
- La búsqueda es de tres caracteres o más y no hay otra condición: ni otro filtro, ni `_filters()`, ni un maestro. Con otra condición quedan menos filas y conviene ir una por una.

Con cualquier otra consulta (`COUNT`, `COALESCE(SUM(...), 0)`, varias tablas) el resultado es igual de correcto, pero se calcula registro por registro: en la prueba, de dos a cinco veces más lento.

Si la pregunta es diaria, guarda el valor en una columna con índice y actualízalo desde el detalle, en los hooks. En la prueba, las consultas del mismo filtro bajaron a 0.5 s:

```php
// En el dataset de renglones; orders.total es una columna real con índice
function _afterInsert() { $this->actualizarTotal(); }
function _afterUpdate() { $this->actualizarTotal(); }
function _afterDelete() { $this->actualizarTotal(); }

private function actualizarTotal(): void
{
    $this->db->table('orders')
        ->set('total', portableSql('(SELECT COALESCE(SUM(od.`quantityOrdered` * od.`priceEach`), 0)
                                     FROM orderdetails od
                                     WHERE od.`orderNumber` = orders.`orderNumber`)'), false)
        ->where('orderNumber', $this->master)
        ->update();
}
```

Los hooks corren dentro de la transacción del guardado: el renglón y el total cambian juntos o no cambia ninguno.

### Memoria de la base de datos

MariaDB y MySQL reservan 128 MB para tener datos a mano si no se les dice otra cosa. Cuando las tablas no caben ahí, cada consulta grande vuelve a leer el disco: en la prueba, una misma consulta pasó de 4 a más de 20 s. En un servidor dedicado a la base, se suele dar a `innodb_buffer_pool_size` entre la mitad y tres cuartas partes de la memoria:

```ini
[mysqld]
innodb_buffer_pool_size = 2G
```

### Tope del reporte avanzado

El reporte se arma completo en memoria y se dibuja en una sola página. Si los filtros dejan más de **20 000 filas**, en su lugar aparece un aviso con el número de filas que pide acotar los filtros. El tope se cambia por dataset:

```php
$this->setReportLimit(50000); // 0 = sin tope
```

Al subirlo, sube también `memory_limit`. En la prueba, 114 000 filas de cuatro columnas cupieron en 128 MB y tardaron 7 s; un millón no cupo. El botón de Excel envía el reporte al servidor, así que `post_max_size` debe alcanzar: calcula unos 4 MB por cada 20 000 filas de cuatro columnas.

### Importaciones grandes

El tiempo crece en proporción a las filas: entre 400 y 500 por segundo en la prueba, porque cada una pasa por las validaciones, los hooks y la auditoría. Si subes el tope con `setImportLimit()`, revisa `max_execution_time`, `upload_max_filesize` y el tiempo límite de tu servidor web.

- En los modos que buscan registros (actualizar, borrar), los **campos clave deben tener índice**: sin él, el motor recorre la tabla en cada fila.
- Para una carga inicial de cientos de miles de registros, usa la herramienta de tu base de datos (`LOAD DATA`, `COPY`) o un comando de `php spark`. Es mucho más rápida, pero no ejecuta validaciones, hooks ni auditoría.
