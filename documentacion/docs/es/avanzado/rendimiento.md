# Rendimiento con muchos datos y muchos usuarios

Esta página dice qué esperar de Ragnos con tablas de un millón de registros y con [muchas personas al mismo tiempo](#muchas-personas-al-mismo-tiempo), qué hace por ti y qué te toca decidir a ti.

## Cuánto tarda

Mediciones con la demo Classicmodels ampliada a un millón de clientes, un millón de órdenes, un millón de pagos y dos millones de renglones, en una máquina de 4 núcleos y 15 GB de memoria. Es el tiempo completo de la petición, sin agregar ningún índice a los que trae la demo. En los ordenamientos y las búsquedas, MariaDB trabajó con 2 GB de memoria para datos (mira [Memoria de la base de datos](#memoria-de-la-base-de-datos)). Tómalas como orden de magnitud: tu servidor y tus datos darán otras.

| Operación | MariaDB 10.11 | PostgreSQL 16 |
|---|---|---|
| Primera página de un listado | 0.3 a 0.7 s | 0.1 a 0.2 s |
| Última página (registro 1 000 000) | 0.5 a 0.8 s | 0.2 a 1.3 s |
| Filtrar por estado o por fecha | 0.5 a 0.7 s | 0.2 s |
| Ordenar por el texto de una relación (`addSearch`) | 1 a 4 s | 0.3 a 1 s |
| Buscar un texto en clientes, en todas las columnas | 2 s | 0.3 a 0.5 s |
| Buscar un número en órdenes, con un total calculado | 2 a 4 s | 2 s |
| El mismo número, solo en su columna | 0.5 s | 0.7 s |

Las dos búsquedas generales de PostgreSQL se midieron después, en PostgreSQL 18 y con los mismos datos; en tablas muy grandes, los [índices de trigramas](postgresql.md#10-rendimiento-e-indices) las aceleran todavía más. SQLite también se midió después, en otra máquina: sus tiempos están en [¿Cuántos datos aguanta?](sqlite.md#cuantos-datos-aguanta).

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
- El motor es MySQL, MariaDB, PostgreSQL, SQLite, Oracle o SQL Server.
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

## Muchas personas al mismo tiempo

Medido con 100, y luego 200, personas simuladas que abren listados, buscan, cambian de página, editan clientes y piden reportes, cada una con su sesión y una acción cada 3 segundos (una persona real suele ir más despacio). La base tenía 100 000 clientes, 100 000 órdenes y 200 000 renglones. Nginx, PHP-FPM con 20 procesos y MariaDB compartían una máquina de 4 núcleos. Cada celda es el tiempo normal (la mitad de las peticiones tarda menos) y, entre paréntesis, el que no rebasa el 95 % de ellas.

| Operación | 50 personas | 100 personas | 200 personas |
|---|---|---|---|
| Página de un listado | 0.04 s (0.05) | 0.04 s (0.2) | 0.06 s (1.0) |
| Buscar en todas las columnas | 0.08 s (0.15) | 0.09 s (0.4) | 0.14 s (1.4) |
| Abrir una ficha | 0.02 s (0.02) | 0.01 s (0.1) | 0.02 s (1.1) |
| Guardar | 0.02 s (0.02) | 0.02 s (0.06) | 0.02 s (0.8) |
| Reporte avanzado de unas 2 800 filas | 0.14 s (0.2) | 0.16 s (0.7) | 0.18 s (1.6) |

Con 200 personas a ese ritmo la máquina ya está en su límite: responde, pero a veces hay que esperar turno.

Firebird también atiende bien a 100 personas, con cuatro ajustes: mira [sus medidas y cómo hacerlos](firebird.md#13-muchas-personas-al-mismo-tiempo).

### Qué hace Ragnos por ti

- **Números consecutivos.** Si `_beforeInsert()` calcula "el siguiente número" con `MAX + 1` y otra persona lo tomó un instante antes, la llave única rechaza el alta. Ragnos deshace el intento, vuelve a llamar al hook y guarda con el número nuevo. La columna debe ser llave primaria o tener índice único: sin él, nadie detecta el repetido. Dentro de una importación no se reintenta.
- **Renglones de un mismo maestro, de uno en uno.** Dos personas que agregan renglones a la misma orden no reciben el mismo número de renglón, y un hook que actualiza el total de la orden no provoca un interbloqueo (*deadlock*). Las órdenes distintas no se esperan entre sí. En MySQL, MariaDB, PostgreSQL y Firebird se bloquea la fila del maestro; en SQLite las escrituras ya van de una en una. En Oracle y SQL Server no hay este bloqueo.
- **Un reporte lento no detiene al usuario.** PHP atiende de una en una las peticiones de una misma sesión. La grilla, el reporte avanzado, los tableros y la exportación a Excel sueltan la sesión antes de consultar, así que se puede seguir trabajando en otra pestaña.
- **La caché se calcula una vez.** Cuando vence un resultado de `getCachedData()` o de un widget con `cache`, una petición lo calcula y las demás lo esperan, en lugar de repetir todas la misma consulta.
- **Un choque se explica.** Si el motor cancela un guardado porque otra persona escribía lo mismo, el usuario lee que no se guardó nada y que lo intente de nuevo.

### Qué te toca a ti

- **Usa un servidor web de verdad.** `php spark serve` atiende una petición a la vez: es para desarrollar.
- **Ajusta `pm.max_children` de PHP-FPM.** Es cuántas peticiones se atienden a la vez; las demás hacen fila. Cada proceso puede usar hasta `memory_limit`, y `max_connections` de la base debe ser mayor que la suma de procesos.
- **Pon `cache` a los widgets pesados de un tablero** (`'cache' => 60`). En la prueba con 200 personas, el tablero de la demo bajó de 8 s a 0.2 s, y todo lo demás se aceleró porque la base dejó de repetir las mismas sumas.
- **En tus propios reportes lentos llama a [`releaseSession()`](helpers.md#releasesession)** después de `checkLogin()`.
- **Con varios servidores web**, guarda sesiones y caché en un lugar común, como Redis: los archivos de cada servidor no se comparten.
