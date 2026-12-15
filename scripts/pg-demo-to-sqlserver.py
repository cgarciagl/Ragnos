#!/usr/bin/env python3
# Genera sampledatabase/sqlserver/demo_classicmodels.sql desde la demo de PostgreSQL.
# Uso: python3 scripts/pg-demo-to-sqlserver.py sampledatabase/postgresql/demo_classicmodels.sql sampledatabase/sqlserver/demo_classicmodels.sql
import re
import sys

src = open(sys.argv[1], encoding='utf-8').read()


def split_statements(sql):
    out, buf, i, n, q = [], [], 0, len(sql), False
    while i < n:
        c = sql[i]
        if q:
            buf.append(c)
            if c == "'":
                if i + 1 < n and sql[i + 1] == "'":
                    buf.append("'")
                    i += 2
                    continue
                q = False
        else:
            if c == "'":
                q = True
                buf.append(c)
            elif c == '-' and sql[i:i + 2] == '--':
                j = sql.find('\n', i)
                j = n if j < 0 else j
                i = j
                continue
            elif c == ';':
                out.append(''.join(buf).strip())
                buf = []
            else:
                buf.append(c)
        i += 1
    if ''.join(buf).strip():
        out.append(''.join(buf).strip())
    return [s for s in out if s]


def split_tuples(values):
    tuples, depth, start, i, n, q = [], 0, None, 0, len(values), False
    while i < n:
        c = values[i]
        if q:
            if c == "'":
                if i + 1 < n and values[i + 1] == "'":
                    i += 2
                    continue
                q = False
        elif c == "'":
            q = True
        elif c == '(':
            if depth == 0:
                start = i
            depth += 1
        elif c == ')':
            depth -= 1
            if depth == 0:
                tuples.append(values[start:i + 1])
        i += 1
    return tuples


def prefix_unicode_strings(tuple_sql):
    """Convierte '...' en N'...' para conservar Unicode en columnas NVARCHAR."""
    out, i, n = [], 0, len(tuple_sql)
    while i < n:
        c = tuple_sql[i]
        if c == "'":
            out.append("N'")
            i += 1
            while i < n:
                out.append(tuple_sql[i])
                if tuple_sql[i] == "'":
                    if i + 1 < n and tuple_sql[i + 1] == "'":
                        out.append("'")
                        i += 2
                        continue
                    i += 1
                    break
                i += 1
        else:
            out.append(c)
            i += 1
    return ''.join(out)


def extract_columns(create_stmt):
    """Extrae los nombres de columna en orden de un CREATE TABLE."""
    m = re.search(r'\((.*)\)', create_stmt, re.S)
    if not m:
        return []
    cols = []
    for line in m.group(1).splitlines():
        line = line.strip().rstrip(',')
        if not line:
            continue
        up = line.upper()
        if up.startswith(('PRIMARY ', 'FOREIGN ', 'UNIQUE ', 'CONSTRAINT ', 'CHECK ')):
            continue
        cm = re.match(r'^"?([A-Za-z_][A-Za-z0-9_]*)"?\s+', line)
        if cm:
            cols.append(cm.group(1))
    return cols


def ddl(stmt):
    # SQL Server: nombres tal cual sin comillas (D3).
    s = re.sub(r'"([^"]+)"', r'\1', stmt)
    reps = [
        (r'\bSERIAL\s+NOT\s+NULL\s+UNIQUE', 'INT IDENTITY(1,1) NOT NULL UNIQUE'),
        (r'\bSERIAL\b', 'INT IDENTITY(1,1)'),
        (r'\bVARCHAR\b', 'NVARCHAR'),
        (r'\bTEXT\b', 'NVARCHAR(MAX)'),
        (r'\bBYTEA\b', 'VARBINARY(MAX)'),
    ]
    for a, b in reps:
        s = re.sub(a, b, s, flags=re.IGNORECASE)
    return s


out = []
out.append("""-- =============================================================================
--  Ragnos Framework · Demo "Classicmodels" (Microsoft SQL Server)
-- -----------------------------------------------------------------------------
--  Equivalente de sampledatabase/demo_classicmodels.sql para SQL Server 2017+.
--  Generado desde sampledatabase/postgresql/demo_classicmodels.sql con
--  scripts/pg-demo-to-sqlserver.py. Generated from the PostgreSQL demo.
--
--  Nombres en camelCase sin comillas (las collations *_CI_* de SQL Server no
--  distinguen mayúsculas) y texto Unicode con NVARCHAR / NVARCHAR(MAX).
--
--  Requiere / Requires: sampledatabase/sqlserver/ragnos_base.sql
--  Uso / Usage:
--      php spark ragnos:sqlserver --demo
-- =============================================================================

DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS orderdetails;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS productlines;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS offices;
GO
""")

table_columns = {}
identity_tables = set()

for stmt in split_statements(src):
    up = stmt.upper()
    if up.startswith('SET ') or up.startswith('DROP TABLE') or up.startswith('SELECT SETVAL'):
        continue
    if up.startswith('CREATE TABLE'):
        tm = re.match(r'CREATE\s+TABLE\s+"?(\w+)"?', stmt, re.I)
        translated = ddl(stmt)
        if tm:
            tname = tm.group(1)
            table_columns[tname] = extract_columns(translated)
            if 'IDENTITY(' in translated.upper():
                identity_tables.add(tname)
        out.append(translated + ';\nGO\n')
        continue
    if up.startswith('CREATE') or up.startswith('ALTER'):
        out.append(ddl(stmt) + ';\nGO\n')
        continue
    m = re.match(r'INSERT INTO\s+"?(\w+)"?\s+VALUES\s*(.*)$', stmt, re.S)
    if m:
        table, values = m.group(1), m.group(2)
        tuples = [prefix_unicode_strings(t) for t in split_tuples(values)]
        has_id = table in identity_tables
        col_list = ' (' + ', '.join(table_columns[table]) + ')' if has_id and table in table_columns else ''
        if has_id:
            out.append(f'SET IDENTITY_INSERT {table} ON;')
        # SQL Server acepta hasta 1000 filas por INSERT ... VALUES; usamos lotes de 200.
        for start in range(0, len(tuples), 200):
            chunk = tuples[start:start + 200]
            out.append(f'INSERT INTO {table}{col_list} VALUES\n' + ',\n'.join(chunk) + ';')
        if has_id:
            out.append(f'SET IDENTITY_INSERT {table} OFF;')
        out.append('GO\n')
        continue
    raise SystemExit('Sentencia no reconocida: ' + stmt[:80])

open(sys.argv[2], 'w', encoding='utf-8').write('\n'.join(out) + '\n')
