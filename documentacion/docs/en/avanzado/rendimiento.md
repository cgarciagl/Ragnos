# Performance with Large Tables

This page tells you what to expect from Ragnos on tables with a million records, what it does for you and what is up to you.

## How long it takes

Measured on the Classicmodels demo grown to one million customers, one million orders, one million payments and two million order lines, on a machine with 4 cores and 15 GB of memory. Times cover the whole request, with no indexes added to the ones the demo ships with. For sorting and searching, MariaDB had 2 GB of memory for data (see [Database memory](#database-memory)). Take them as an order of magnitude: your server and your data will give others.

| Operation | MariaDB 10.11 | PostgreSQL 16 |
|---|---|---|
| First page of a list | 0.3 to 0.7 s | 0.1 to 0.2 s |
| Last page (record 1,000,000) | 0.5 to 0.8 s | 0.2 to 1.3 s |
| Filter by status or date | 0.5 to 0.7 s | 0.2 s |
| Sort by the text of a relation (`addSearch`) | 1 to 4 s | 0.3 to 1 s |
| Search a text in customers, all columns | 2 s | 4 to 5 s |
| Search a number in orders, with a computed total | 2 to 4 s | 7 s |
| The same number, only in its column | 0.5 s | 0.7 s |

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
- The engine is MySQL, MariaDB or PostgreSQL.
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
