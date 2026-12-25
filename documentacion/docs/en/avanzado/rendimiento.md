# Performance with Large Tables and Many Users

This page tells you what to expect from Ragnos on tables with a million records and with [many people at the same time](#many-people-at-the-same-time), what it does for you and what is up to you.

## How long it takes

Measured on the Classicmodels demo grown to one million customers, one million orders, one million payments and two million order lines, on a machine with 4 cores and 15 GB of memory. Times cover the whole request, with no indexes added to the ones the demo ships with. For sorting and searching, MariaDB had 2 GB of memory for data (see [Database memory](#database-memory)). Take them as an order of magnitude: your server and your data will give others.

| Operation | MariaDB 10.11 | PostgreSQL 16 |
|---|---|---|
| First page of a list | 0.3 to 0.7 s | 0.1 to 0.2 s |
| Last page (record 1,000,000) | 0.5 to 0.8 s | 0.2 to 1.3 s |
| Filter by status or date | 0.5 to 0.7 s | 0.2 s |
| Sort by the text of a relation (`addSearch`) | 1 to 4 s | 0.3 to 1 s |
| Search a text in customers, all columns | 2 s | 0.3 to 0.5 s |
| Search a number in orders, with a computed total | 2 to 4 s | 2 s |
| The same number, only in its column | 0.5 s | 0.7 s |

The two general searches on PostgreSQL were measured later, on PostgreSQL 18 with the same data; on very large tables, [trigram indexes](postgresql.md#10-performance-and-indexes) speed them up even more. SQLite was also measured later, on another machine: its times are in [How much data can it take?](sqlite.md#how-much-data-can-it-take).

The advanced report and imports were measured on MariaDB:

| Operation | Time |
|---|---|
| Advanced report with 19,484 rows | 2.6 s |
| Sending that report to Excel | 2.2 s |
| Validating a file with 5,000 rows | 5 s |
| Importing those 5,000 rows | 11 s |

## What Ragnos does for you

- **It only fetches the page on screen.** When the grid has relations or computed fields, it first asks for the keys of the page, already sorted, and then completes those few rows. A total from a subquery is computed for 10 rows, not for the whole table.
- **It counts once, or not at all.** If the page has fewer rows than the limit, the total is already known and is not queried.
- **It doesn't look for letters in numbers.** When you search for "garcía", it skips computed fields with a `money`, `decimal`, `numeric` or `integer` rule.
- **It works out the totals and relations you search for all at once.** On a table with more than 20,000 records it doesn't add up the lines order by order: it asks, in a single pass, which orders add up to what you are looking for (see [Computed fields](#computed-fields-that-are-searched-filtered-or-sorted)).
- **It limits the advanced report**, so a report without filters can't exhaust the server's memory.

## What is up to you

### Indexes

Add an index to the columns people often filter by and to every foreign key:

```sql
CREATE INDEX orders_orderDate ON orders (orderDate);
```

The grid search looks for the text anywhere in the value ("contains"), and a regular index is no use for that: the engine reads the whole table. With very large tables, teach your users to search a single column or to use the **Filters** button.

### Computed fields that are searched, filtered or sorted

A field with a `query` can't be indexed. Showing it in the grid is cheap, but **searching, filtering or sorting by it means computing it for every row**. In the test, filtering the orders with a total above 10,000 took 3 s on MariaDB and 4 s on PostgreSQL.

Those times depend on Ragnos recognizing the query, so it can compute every total in a single pass. It does when the query looks like this:

```sql
select sum(od.`quantityOrdered` * od.`priceEach`) from orderdetails od where od.`orderNumber` = orders.`orderNumber`
```

- It is a single `SUM`, `AVG`, `MIN` or `MAX` over one table, with no condition other than the one linking the line to the record.
- The condition uses the dataset's ID field, and it is an integer in both tables.
- The engine is MySQL, MariaDB, PostgreSQL, SQLite, Oracle or SQL Server.
- The search has three characters or more and there is no other condition: no other filter, no `_filters()`, no master. Another condition leaves fewer rows, and then going one by one is better.

With any other query (`COUNT`, `COALESCE(SUM(...), 0)`, several tables) the result is just as correct, but it is computed record by record: two to five times slower in the test.

If people ask this every day, store the value in an indexed column and update it from the detail, in the hooks. In the test, the queries for the same filter dropped to 0.5 s:

```php
// In the order lines dataset; orders.total is a real, indexed column
function _afterInsert() { $this->updateTotal(); }
function _afterUpdate() { $this->updateTotal(); }
function _afterDelete() { $this->updateTotal(); }

private function updateTotal(): void
{
    $this->db->table('orders')
        ->set('total', portableSql('(SELECT COALESCE(SUM(od.`quantityOrdered` * od.`priceEach`), 0)
                                     FROM orderdetails od
                                     WHERE od.`orderNumber` = orders.`orderNumber`)'), false)
        ->where('orderNumber', $this->master)
        ->update();
}
```

Hooks run inside the save's transaction: the line and the total change together, or neither does.

### Database memory

MariaDB and MySQL set aside 128 MB to keep data at hand unless told otherwise. When the tables don't fit there, every large query reads the disk again: in the test, the same query went from 4 to over 20 s. On a server dedicated to the database, `innodb_buffer_pool_size` usually gets between half and three quarters of the memory:

```ini
[mysqld]
innodb_buffer_pool_size = 2G
```

### Advanced report limit

The report is built whole in memory and drawn on a single page. If the filters leave more than **20,000 rows**, a notice with the number of rows appears instead and asks for narrower filters. Change the limit per dataset:

```php
$this->setReportLimit(50000); // 0 = no limit
```

If you raise it, raise `memory_limit` too. In the test, 114,000 rows with four columns fit in 128 MB and took 7 s; a million did not fit. The Excel button sends the report to the server, so `post_max_size` must be large enough: allow about 4 MB for every 20,000 rows with four columns.

### Large imports

Time grows in proportion to the rows: 400 to 500 per second in the test, because each one goes through validation, hooks and audit. If you raise the limit with `setImportLimit()`, check `max_execution_time`, `upload_max_filesize` and your web server's timeout.

- In the modes that look records up (update, delete), the **key fields need an index**: without it, the engine reads the whole table for every row.
- For an initial load of hundreds of thousands of records, use your database's own tool (`LOAD DATA`, `COPY`) or a `php spark` command. It is much faster, but runs no validation, hooks or audit.

## Many people at the same time

Measured with 100, then 200, simulated people opening lists, searching, changing pages, editing customers and running reports, each with their own session and one action every 3 seconds (a real person is usually slower). The database had 100,000 customers, 100,000 orders and 200,000 order lines. Nginx, PHP-FPM with 20 processes and MariaDB shared a 4-core machine. Each cell is the usual time (half of the requests take less) and, in parentheses, the one 95% of them stay under.

| Operation | 50 people | 100 people | 200 people |
|---|---|---|---|
| A page of a list | 0.04 s (0.05) | 0.04 s (0.2) | 0.06 s (1.0) |
| Search in every column | 0.08 s (0.15) | 0.09 s (0.4) | 0.14 s (1.4) |
| Open a record | 0.02 s (0.02) | 0.01 s (0.1) | 0.02 s (1.1) |
| Save | 0.02 s (0.02) | 0.02 s (0.06) | 0.02 s (0.8) |
| Advanced report with about 2,800 rows | 0.14 s (0.2) | 0.16 s (0.7) | 0.18 s (1.6) |

With 200 people at that pace the machine is at its limit: it answers, but sometimes you wait your turn.

Firebird also handles 100 people well, with four settings: see [its measurements and how to apply them](firebird.md#13-many-people-at-the-same-time).

### What Ragnos does for you

- **Consecutive numbers.** If `_beforeInsert()` works out "the next number" with `MAX + 1` and someone else took it a moment earlier, the unique key rejects the insert. Ragnos undoes the attempt, calls the hook again and saves with the new number. The column must be the primary key or have a unique index: without one, nobody notices the duplicate. It does not retry inside an import.
- **Lines of the same master, one at a time.** Two people adding lines to the same order don't get the same line number, and a hook that updates the order's total doesn't cause a deadlock. Different orders don't wait for each other. MySQL, MariaDB, PostgreSQL and Firebird lock the master's row; in SQLite writes already go one at a time. Oracle and SQL Server don't have this lock.
- **A slow report doesn't stop the user.** PHP serves the requests of one session one by one. The grid, the advanced report, dashboards and the Excel export release the session before querying, so the user can keep working in another tab.
- **The cache is computed once.** When a `getCachedData()` result or a widget with `cache` expires, one request computes it and the rest wait for it, instead of all repeating the same query.
- **A clash is explained.** If the engine cancels a save because someone else was writing the same data, the user reads that nothing was saved and to try again.

### What is up to you

- **Use a real web server.** `php spark serve` handles one request at a time: it is for development.
- **Set PHP-FPM's `pm.max_children`.** It is how many requests are handled at once; the rest queue. Each process can use up to `memory_limit`, and the database's `max_connections` must be higher than the total number of processes.
- **Give a dashboard's heavy widgets a `cache`** (`'cache' => 60`). In the test with 200 people, the demo's dashboard went from 8 s to 0.2 s, and everything else got faster because the database stopped repeating the same sums.
- **In your own slow reports call [`releaseSession()`](helpers.md#releasesession)** after `checkLogin()`.
- **With several web servers**, keep sessions and cache in a shared place such as Redis: each server's files are not shared.
