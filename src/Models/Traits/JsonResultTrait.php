<?php

namespace Ragnos\Models\Traits;

use Ragnos\Database\SqliteOnce;

trait JsonResultTrait
{
    function getTableAjax()
    {
        if (!$this->table) {
            return NULL;
        }
        [$rows, $count] = $this->pageWithTotal();

        return $this->jsonFromRows($rows, $count);
    }

    function getTableAjaxBySQL($sql)
    {
        if (!$this->table) {
            return NULL;
        }
        [$rows, $count] = $this->pageWithTotal((string) $sql);

        return $this->jsonFromRows($rows, $count);
    }

    function getTableForAPI()
    {
        if ($this->table) {
            [$datos, $count] = $this->pageWithTotal((string) ($this->baseQuerySQL ?? ''));

            $processedData = [];
            foreach ($datos as $aRow) {
                $aRow         = $this->portableRow($aRow);
                $processedRow = [];
                foreach ([...$this->tablefields, ...$this->extraColumns] as $f) {
                    $processedRow[$f] = $this->textForTable($aRow, $f, false);
                }
                // Asegurar que el ID esté presente
                $processedRow[$this->primaryKey] = $aRow[$this->primaryKey] ?? null;
                $processedData[]                 = $processedRow;
            }

            return ['data' => $processedData, 'countAll' => $count];
        } else {
            return null;
        }
    }

    /**
     * Las filas de la página pedida y el total de registros que cumplen los
     * filtros (búsqueda, condiciones y los que ya traiga el Query Builder:
     * _filters(), maestro-detalle, borrado lógico).
     *
     * El total no se consulta cuando la propia página lo dice: si trae menos
     * filas que el límite, es la última. Una búsqueda con pocos resultados
     * recorre así la tabla una vez y no dos.
     *
     * @param string $baseSql consulta base de un RQueryController ('' = tabla)
     *
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function pageWithTotal(string $baseSql = ''): array
    {
        $this->completeFieldList();
        $this->checkRelations();
        $base = clone $this->builder(); // sin lo que buscó el usuario
        $this->performSearchForJson();

        $counter          = clone $this->builder(); // sin ORDER BY ni LIMIT
        $this->dropIdleJoins($counter);
        [$limit, $offset] = $this->setLimitForJsonResult();
        $orderColumn      = $this->setOrderByForJsonResult();

        $rows = $baseSql === '' ? $this->rowsByKey($counter, $base, $orderColumn) : null;
        if ($rows === null) {
            $page  = clone $this->builder();
            $query = $baseSql === ''
                ? $this->pageQuery($page)
                : $this->db->query(" WITH {$this->cteName()} AS ({$baseSql})  " . $page->getCompiledSelect(false));
            $rows  = $query ? $query->getResultArray() : [];
        }

        $found = count($rows);
        if ($found < $limit && ($found > 0 || $offset === 0)) {
            $count = $offset + $found;
        } else {
            $count = $baseSql === '' ? $this->countRows($counter) : $this->countWithCte($counter, $baseSql);
        }
        $this->discardBuilder();

        return [$rows, $count];
    }

    /**
     * La página en dos pasos: primero solo las llaves, ya ordenadas y
     * recortadas; después, las columnas completas de esas pocas filas.
     *
     * En un solo paso, el motor calcula los campos calculados y los textos de
     * las relaciones de TODA la tabla antes de ordenar y recortar: con un
     * millón de órdenes y un total por subconsulta, la última página o un
     * cambio de orden tardaban más de diez segundos.
     *
     * Devuelve null cuando no conviene o no se puede garantizar el mismo
     * resultado; el llamador usa entonces la consulta de un solo paso.
     *
     * @param \CodeIgniter\Database\BaseBuilder $filtered la consulta sin el orden de la grilla
     * @param \CodeIgniter\Database\BaseBuilder $base     lo mismo, sin la búsqueda del usuario
     *
     * @return list<array<string, mixed>>|null
     */
    private function rowsByKey($filtered, $base, ?string $orderColumn): ?array
    {
        $pk    = (string) $this->primaryKey;
        $pkCol = $this->table . '.' . $pk;
        $order = $orderColumn ?? $pk;
        // Lo que se conserva del SELECT: la llave y la columna de orden, que
        // en una relación o un campo calculado es un alias.
        $plain = [$pkCol, $this->table . '.' . $order];
        $alias = ' as ' . $this->qi($order);

        // Las partes de la consulta son protegidas en el Query Builder.
        $usable = (function (): bool {
            return $this->QBOrderBy === [] && $this->QBGroupBy === [] && $this->QBHaving === []
                && $this->QBUnion === [] && !$this->QBDistinct;
        })->call($filtered);
        if ($pk === '' || !$usable) {
            return null;
        }

        $ownColumns = $this->idIsNotClustered($orderColumn) ? '/^[`"]?' . preg_quote($this->table, '/') . '[`"]?\.[^(]+$/' : null;
        $keys       = clone $this->builder();
        $sqlite     = $this->isSqlite();
        $narrow     = (function () use ($plain, $alias, $pkCol, $order, $pk, $ownColumns, $sqlite): bool {
            $select   = [];
            $noEscape = [];
            $heavy    = $this->QBJoin !== [];
            $dropped  = false; // subconsultas que el primer paso se ahorra
            $byQuery  = false; // el orden es, él mismo, una subconsulta
            $hasOrder = $order === $pk;
            foreach ($this->QBSelect as $i => $column) {
                $column = (string) $column;
                $heavy   = $heavy || str_contains($column, '(');
                $query   = preg_match('/\(\s*select\b/i', $column) === 1;
                if ($ownColumns !== null && $column !== $pkCol && preg_match($ownColumns, $column) === 1) {
                    $select[]   = $this->QBSelect[$i];
                    $noEscape[] = $this->QBNoEscape[$i] ?? null;
                    continue;
                }
                if (!in_array($column, $plain, true) && !str_ends_with($column, $alias)) {
                    $dropped = $dropped || $query;
                    continue;
                }
                $byQuery    = $byQuery || $query;
                $hasOrder   = $hasOrder || $column !== $pkCol;
                $select[]   = $this->QBSelect[$i];
                $noEscape[] = $this->QBNoEscape[$i] ?? null;
            }
            if (!in_array($pkCol, $select, true)) {
                $select[]   = $pkCol;
                $noEscape[] = null;
            }
            $this->QBSelect   = $select;
            $this->QBNoEscape = $noEscape;

            // Sin relaciones ni campos calculados no hay nada que ahorrar.
            // Tampoco al ordenar por la única subconsulta: el motor tiene que
            // calcularla en toda la tabla de cualquier modo. En SQLite siempre
            // conviene: ordenar solo las llaves evita que PHP ejecute dos veces
            // la consulta (ver SqliteOnce).
            return $sqlite ? $hasOrder : $heavy && $hasOrder && (!$byQuery || $dropped);
        })->call($keys);
        if (!$narrow) {
            return null;
        }

        $this->dropIdleJoins($keys, true);
        $list = $this->isSqlite() ? SqliteOnce::column($this->db, $keys->getCompiledSelect(false), $pk) : null;
        if ($list !== null) {
            $query = true;
            $found = array_map(static fn ($key): array => [$pk => $key], $list);
        } else {
            $query = $this->pageQuery($keys);
            $found = $query ? $query->getResultArray() : [];
        }
        if ($found === []) {
            return $query ? [] : null;
        }
        $position = [];
        foreach ($found as $i => $row) {
            if (!isset($row[$pk])) {
                return null;
            }
            $position[(string) $row[$pk]] = $i;
        }
        if (count($position) !== count($found)) {
            return null; // la llave se repite: una relación multiplicó filas
        }

        // Las llaves ya cumplen la búsqueda: no se vuelve a evaluar.
        $query = (clone $base)
            ->whereIn($pkCol, array_map('strval', array_keys($position)))
            ->get(null, 0, false);
        $rows  = [];
        foreach ($query ? $query->getResultArray() : [] as $row) {
            $i = $position[(string) ($row[$pk] ?? '')] ?? null;
            if ($i === null || isset($rows[$i])) {
                return null;
            }
            $rows[$i] = $row;
        }
        if (count($rows) !== count($found)) {
            return null; // otra persona cambió la tabla entre las dos consultas
        }
        ksort($rows);

        return array_values($rows);
    }

    /**
     * Totales de los registros que cumplen los filtros (los mismos que vería
     * la grilla: _filters(), maestro-detalle, borrado lógico, búsqueda y
     * condiciones), agrupados o no.
     *
     * Quien llama responde de que el usuario pueda leer los campos, igual que
     * en setCodeConditions(), y de que las sumas sean de campos numéricos.
     *
     * La consulta va en dos niveles (los valores por registro adentro, los
     * totales afuera): SQL Server y Oracle no agrupan ni suman una subconsulta,
     * y así un campo calculado o el texto de un addSearch() valen igual.
     *
     * @param list<array{field: string, period?: ?string}> $groups  period: 'year' o 'month' (fechas)
     * @param list<array{fn: string, field?: ?string}>     $metrics fn: count, count_distinct, sum, avg, min o max
     * @param array{0: int, 1: string}|null                $sort    métrica por la que se ordena y 'asc' o 'desc'; null = por grupo
     *
     * @return list<array<string, mixed>> g0, g1... (k0, k1... con la llave de un addSearch()) y m0, m1...
     */
    public function aggregateRows(array $groups, array $metrics, int $limit, ?array $sort = null): array
    {
        $this->completeFieldList();
        $this->checkRelations();
        $this->performSearchForJson();

        $inner = [];
        $outer = [];
        $by    = [];
        foreach ($groups as $i => $group) {
            $field        = $this->ofieldlist[$group['field']];
            [$expression] = $this->conditionExpression($field);
            $expression   = match ($group['period'] ?? null) {
                'year'  => \Ragnos\Database\PortableSql::year($expression, $this->db),
                'month' => \Ragnos\Database\PortableSql::yearMonth($expression, $this->db),
                default => $expression,
            };
            $inner["g{$i}"] = $expression;
            if ($field instanceof \Ragnos\Models\Fields\RSearchField && $field->getQuery() == '') {
                // Dos clientes con el mismo nombre son dos grupos.
                $inner["k{$i}"] = $this->qi($this->table . '.' . $field->getFieldName());
            }
        }
        foreach (array_keys($inner) as $alias) {
            $by[]    = $this->qi($alias);
            $outer[] = $this->qi($alias);
        }
        foreach ($metrics as $i => $metric) {
            $value = '*';
            if ($metric['fn'] !== 'count') {
                $field         = $this->ofieldlist[(string) $metric['field']];
                $inner["v{$i}"] = $metric['fn'] === 'count_distinct' && $field instanceof \Ragnos\Models\Fields\RSearchField && $field->getQuery() == ''
                    ? $this->qi($this->table . '.' . $field->getFieldName())
                    : $this->conditionExpression($field)[0];
                $value = $this->qi("v{$i}");
            }
            $call = match ($metric['fn']) {
                'count'          => 'COUNT(*)',
                'count_distinct' => "COUNT(DISTINCT {$value})",
                'sum'            => "SUM({$value})",
                // SQL Server promedia enteros sin decimales.
                'avg'            => "AVG({$value} * 1.0)",
                'min'            => "MIN({$value})",
                'max'            => "MAX({$value})",
                default          => throw new \InvalidArgumentException("Total no válido: {$metric['fn']}"),
            };
            $outer[] = "{$call} AS " . $this->qi("m{$i}");
        }

        $rows = clone $this->builder();
        (function (): void {
            $this->QBSelect = $this->QBNoEscape = $this->QBOrderBy = [];
            $this->QBLimit  = $this->QBOffset = false;
        })->call($rows);
        foreach ($inner === [] ? ['n0' => '1'] : $inner as $alias => $expression) {
            $rows->select("{$expression} AS " . $this->qi($alias), false);
        }
        $from = '(' . $rows->getCompiledSelect(false) . ') ' . $this->qi('ragnos_q');
        $this->discardBuilder();

        $totals = $this->db->table($this->table);
        (function () use ($from): void {
            $this->QBFrom = [$from];
        })->call($totals);
        $totals->select(implode(', ', $outer), false);
        foreach ($by as $column) {
            $totals->groupBy($column, false);
        }
        if ($by !== []) {
            if ($sort !== null) {
                $totals->orderBy($this->qi("m{$sort[0]}") . ($sort[1] === 'asc' ? ' ASC' : ' DESC'), '', false);
            }
            foreach ($by as $column) {
                $totals->orderBy("{$column} ASC", '', false);
            }
            $totals->limit(max(1, $limit));
        }
        $sql = $totals->getCompiledSelect();
        if (!empty($this->baseQuerySQL)) {
            $sql = " WITH {$this->cteName()} AS ({$this->baseQuerySQL}) {$sql}";
        }
        $query = $this->db->query($sql);

        return $query ? $query->getResultArray() : [];
    }

    /** ¿Se puede sumar? Una columna numérica, o un campo calculado con regla numérica. */
    public function isNumericField(string $name): bool
    {
        $field = $this->ofieldlist[$name];
        if ($field instanceof \Ragnos\Models\Fields\RSearchField || $field->getOptions() !== []
            || in_array($field->getType(), ['date', 'datetime', 'time', 'switch'], true) || $name === $this->primaryKey) {
            return false;
        }
        if (preg_match('/(^|\|)(money|decimal|numeric|integer|is_natural)/', (string) $field->getRules()) === 1) {
            return $field->getQuery() != '' || !$this->isTextColumn($name);
        }
        if ($field->getQuery() != '' || !empty($this->baseQuerySQL)) {
            return false;
        }
        try {
            foreach ($this->db->getFieldData($this->table) as $column) {
                if ($column->name === $name) {
                    return preg_match('/int|dec|num|float|double|real|money/i', (string) $column->type) === 1;
                }
            }
        } catch (\Throwable) {
            // Una vista que el motor no describe: no se suma.
        }

        return false;
    }

    /** COUNT(*) de la consulta; en SQLite, en una sola pasada (ver SqliteOnce). */
    private function countRows($builder): int
    {
        if ($this->isSqlite()) {
            $copy  = clone $builder;
            $sql   = $copy->testMode()->countAllResults(false);
            $count = SqliteOnce::value($this->db, (string) $sql, $copy->getBinds());
            if ($count !== null) {
                return (int) $count;
            }
        }

        return (int) $builder->countAllResults(false);
    }

    /**
     * En Firebird y SQLite, quita los LEFT JOIN de los campos addSearch() que
     * no cambian el resultado: si ninguna condición lo menciona, contar los
     * clientes no necesita leer al vendedor de cada uno. MySQL y PostgreSQL ya
     * lo hacen solos. Firebird busca el registro relacionado fila por fila, y
     * con varias personas a la vez todas esperan por las mismas páginas. SQLite
     * no lo lee, pero elige recorrer la tabla por el índice de la relación, en
     * desorden: la primera página de un millón de órdenes tardaba veinte veces más.
     *
     * Solo si todos los JOIN son de campos addSearch() y la llave de la otra
     * tabla es única (si no, el JOIN repite filas).
     *
     * @param \CodeIgniter\Database\BaseBuilder $builder
     * @param bool $checkSelect además, el SELECT solo puede traer columnas propias
     */
    private function dropIdleJoins($builder, bool $checkSelect = false): void
    {
        if (!in_array($this->db->getPlatform(), ['Firebird', 'SQLite3'], true)) {
            return;
        }
        $own  = $checkSelect ? '/^[`"]?' . preg_quote($this->table, '/') . '[`"]?\.[^(\s]+$/' : null;
        $where = (fn (): array => array_column($this->QBWhere, 'condition'))->call($builder);
        foreach ($where as $condition) {
            if (!$this->mentionsOnlyOwnColumns((string) $condition)) {
                return;
            }
        }
        $idle = (function () use ($own): int {
            $plain = $this->QBGroupBy === [] && $this->QBHaving === []
                && $this->QBUnion === [] && !$this->QBDistinct;
            foreach ($own === null ? [] : $this->QBSelect as $column) {
                $plain = $plain && preg_match($own, (string) $column) === 1;
            }

            return $plain ? count($this->QBJoin) : 0;
        })->call($builder);

        $joined = [];
        foreach ($this->ofieldlist as $field) {
            if ($field instanceof \Ragnos\Models\Fields\RSearchField && $field->joined !== null && $field->getQuery() == '') {
                $joined[] = $field->joined;
            }
        }
        if ($idle === 0 || $idle !== count($joined)) {
            return;
        }
        foreach ($joined as [$table, $key]) {
            if (!$this->isUniqueKey($table, $key)) {
                return;
            }
        }
        (function (): void {
            $this->QBJoin = [];
        })->call($builder);
    }

    /**
     * ¿La condición usa solo columnas de la tabla del dataset? Ante cualquier
     * palabra que no se reconozca (una subconsulta, una función propia) la
     * respuesta es no.
     */
    private function mentionsOnlyOwnColumns(string $condition): bool
    {
        try {
            $columns = array_map('strtolower', array_map('strval', array_keys($this->textColumnsOfTable())));
        } catch (\Throwable) {
            return false;
        }
        $known = [...$columns, strtolower($this->table), 'and', 'or', 'not', 'null', 'is', 'in', 'like', 'similar', 'to', 'escape',
            'between', 'case', 'when', 'then', 'else', 'end', 'cast', 'as', 'blob', 'sub_type', 'text', 'varchar', 'character', 'set',
            'utf8', 'collate', 'unicode_ci_ai', 'coalesce', 'upper', 'lower', 'trim',
            'ragnos_fold', 'typeof', 'glob'];
        $code  = (string) preg_replace("/'(?:[^']|'')*'/", ' ', $condition);
        // "otra_tabla"."id" también es una columna propia por su nombre: se revisa el dueño.
        preg_match_all('/["`]?(\w+)["`]?\s*\.\s*["`]?\w+["`]?/', $code, $owners);
        foreach ($owners[1] as $owner) {
            if (!is_numeric($owner) && strcasecmp($owner, $this->table) !== 0) {
                return false;
            }
        }
        preg_match_all('/[^\W\d]\w*/u', $code, $words);

        return array_diff(array_map('strtolower', $words[0]), $known) === [];
    }

    private function isUniqueKey(string $table, string $key): bool
    {
        try {
            foreach ($this->db->getIndexData($table) as $index) {
                if (in_array($index->type, ['PRIMARY', 'UNIQUE'], true) && $index->fields === [$key]) {
                    return true;
                }
            }
        } catch (\Throwable) {
            // Una vista, por ejemplo: se queda el JOIN.
        }

        return false;
    }

    /**
     * ¿Se ordena por una relación en MySQL/MariaDB y el campo ID no es la llave
     * primaria de la tabla? InnoDB guarda las filas en el orden de la llave
     * primaria. Si el primer paso pide solo el ID, recorre el índice del ID y
     * salta al azar por la otra tabla: los pagos ordenados por cliente tardaban
     * el doble que en un solo paso. Con las columnas propias recorre la tabla.
     */
    private function idIsNotClustered(?string $orderColumn): bool
    {
        if ($orderColumn === null || $this->db->getPlatform() !== 'MySQLi') {
            return false;
        }
        $relation = false;
        foreach ($this->ofieldlist as $field) {
            $relation = $relation || ($field instanceof \Ragnos\Models\Fields\RSearchField && $field->getFieldToShow() === $orderColumn);
        }
        if (!$relation) {
            return false;
        }
        try {
            $primary = $this->db->getIndexData($this->table)['PRIMARY'] ?? null;
        } catch (\Throwable) {
            return false;
        }

        return $primary !== null && $primary->fields !== [$this->primaryKey];
    }

    /**
     * Filas de los registros indicados, con las columnas de la grilla y los
     * mismos textos que muestra (descripciones de búsquedas, montos...), para
     * exportarlas. El llamador ya aplicó los filtros del dataset.
     *
     * @param list<string|int> $ids
     *
     * @return list<array<string, mixed>> [etiqueta de columna => valor]
     */
    public function rowsForExport(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $this->completeFieldList();
        $this->checkRelations();
        $this->builder()->whereIn($this->table . '.' . $this->primaryKey, $ids);
        $this->setOrderByForJsonResult();

        if (!empty($this->baseQuerySQL)) {
            $sql   = " WITH {$this->cteName()} AS ({$this->baseQuerySQL}) " . $this->builder()->getCompiledSelect();
            $query = $this->db->query($sql);
        } else {
            $query = $this->builder()->get();
        }

        $rows = [];
        foreach (($query ? $query->getResultArray() : []) as $aRow) {
            $aRow = $this->portableRow($aRow);
            $row  = [];
            foreach ($this->tablefields as $f) {
                $row[(string) $this->ofieldlist[$f]->getLabel()] = $this->textForTable($aRow, $f, false);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    public function generateJsonResult($query, $count)
    {
        return $this->jsonFromRows($query->getResultArray(), $count);
    }

    /** @param list<array<string, mixed>> $datos */
    private function jsonFromRows(array $datos, $count)
    {
        $responseData['draw']            = intval(getInputValue('draw'));
        $responseData['recordsTotal']    = $count;
        $responseData['recordsFiltered'] = $count;
        $responseData['sSearch']         = getInputValue('search');
        $responseData['data']            = [];

        $i = 0;
        foreach ($datos as $aRow) {
            $aRow = $this->portableRow($aRow);
            foreach ($this->tablefields as $f) {
                $responseData['data'][$i][] = $this->textForTable($aRow, $f);
            }
            $responseData['data'][$i][] = $aRow[$this->primaryKey] ?? null;
            $i++;
        }
        return json_encode($responseData);
    }

    /** @return string|null columna (o alias) de orden; null = solo la llave primaria */
    private function setOrderByForJsonResult(): ?string
    {
        $orderColumn = getInputValue('order[0][column]');
        $orderDir    = getInputValue('order[0][dir]', 'asc');
        $orderName   = getInputValue('order[0][name]');
        $orderDir    = in_array(strtolower((string) $orderDir), ['asc', 'desc'], true)
            ? strtolower((string) $orderDir)
            : 'asc';

        $column = null;
        if ($this->codeSort !== null) {
            $column   = $this->realField($this->codeSort[0]);
            $orderDir = $this->codeSort[1];
        } elseif ($orderName !== null && in_array($orderName, $this->tablefields, true)) {
            $column = $this->realField($orderName);
        } elseif ($orderColumn !== null) {
            $orderColumn = (int) $orderColumn;
            if ($orderColumn >= 0 && $orderColumn < count($this->tablefields)) {
                $column = $this->realField($this->tablefields[$orderColumn]);
            }
        } elseif (!empty($this->defaultSortingField)) {
            $column   = $this->realField($this->defaultSortingField);
            $orderDir = strtolower((string) $this->defaultSortingDir) === 'desc' ? 'desc' : 'asc';
        }

        if ($column !== null) {
            $this->addPortableOrderBy($column, $orderDir);
        }

        // Desempate por la clave primaria: con valores repetidos en la
        // columna de orden, cada motor (y cada página de LIMIT/OFFSET) podía
        // devolverlos en otro orden, y al paginar una fila salía dos veces y
        // otra ninguna.
        if ($column !== $this->primaryKey && ($column === null || !$this->firebirdIndexGivesOrder($column, $orderDir))) {
            $this->builder()->orderBy($this->qi($this->table . '.' . $this->primaryKey), 'asc', false);
        }

        return $column;
    }

    /**
     * ¿Hay en Firebird un índice que ya da este orden? Sin él, cada página
     * ordena la tabla completa. Con el desempate por la llave primaria, Firebird
     * no puede usarlo, y tampoco hace falta: en un índice, los valores repetidos
     * van siempre en el mismo orden. Solo sin condiciones: al buscar conviene
     * recorrer la tabla.
     *
     * El índice de un texto es por LOWER(), y uno ascendente no sirve para el
     * orden descendente:
     *     CREATE INDEX clientes_nombre ON clientes COMPUTED BY (LOWER(nombre));
     */
    private function firebirdIndexGivesOrder(string $column, string $orderDir): bool
    {
        if (!$this->db instanceof \Ragnos\Database\Firebird\Connection || !empty($this->baseQuerySQL)
            || (fn (): bool => $this->QBWhere !== [])->call($this->builder())) {
            return false;
        }
        try {
            $text = $this->textColumnsOfTable()[$column] ?? null;

            return $text !== null && $this->db->hasOrderIndex($this->table, $column, $text, $orderDir === 'desc');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Orden del reporte avanzado: el orden por defecto del dataset
     * (setSortingField()) y, para desempatar, la clave primaria.
     */
    public function applyReportOrder(): void
    {
        $column = null;
        if (!empty($this->defaultSortingField) && isset($this->ofieldlist[$this->defaultSortingField])) {
            $column = $this->realField($this->defaultSortingField);
            $this->addPortableOrderBy($column, strtolower((string) $this->defaultSortingDir) === 'desc' ? 'desc' : 'asc');
        }
        if ($column !== $this->primaryKey) {
            $this->builder()->orderBy($this->qi($this->table . '.' . $this->primaryKey), 'asc', false);
        }
    }

    /**
     * ORDER BY que da el mismo orden que MySQL en PostgreSQL y SQLite.
     *
     * - NULL: PostgreSQL los pone al final en orden ascendente y al principio
     *   en descendente; MySQL y SQLite, al revés. Se pide el orden de MySQL.
     * - Texto: las collations _ci de MySQL ordenan sin distinguir mayúsculas;
     *   SQLite (BINARY) ponía "Zeta" antes que "alfa", y PostgreSQL también
     *   con una base en locale C. SQLite ordena con COLLATE NOCASE y
     *   PostgreSQL por LOWER() en las columnas que se sabe que son texto.
     */
    private function addPortableOrderBy(string $column, string $orderDir): void
    {
        if (!$this->isPostgres() && !$this->isSqlite() && !$this->isOracle() && !$this->isFirebird()) {
            $this->builder()->orderBy($column, $orderDir);
            return;
        }

        $expression = $this->qi($column);
        if ($this->isSqlite()) {
            // NOCASE solo afecta a valores de texto: los números siguen
            // ordenando como números, así que sirve para cualquier columna.
            // Se omite en las que no son de texto (fechas, números): ahí no
            // cambia nada y SQLite no podría usar su índice.
            if (!$this->isPlainSqliteColumn($column)) {
                $expression .= ' COLLATE NOCASE';
            }
        } elseif (($textExpression = $this->textExpressionForOrder($column)) !== null) {
            // En PostgreSQL un alias del SELECT no se puede usar dentro de una
            // expresión del ORDER BY: se usa la columna de origen.
            $expression = "LOWER({$textExpression})";
        }
        $direction = strtoupper($orderDir);
        if ($this->isPostgres() || $this->isOracle()) {
            $direction .= $orderDir === 'asc' ? ' NULLS FIRST' : ' NULLS LAST';
        }
        $this->builder()->orderBy("{$expression} {$direction}", '', false);
    }

    /** ¿Es una columna de la tabla, declarada con un tipo que no es de texto? */
    private function isPlainSqliteColumn(string $column): bool
    {
        if (!empty($this->baseQuerySQL)) {
            return false;
        }
        try {
            return ($this->textColumnsOfTable()[$column] ?? null) === false;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Expresión de texto por la cual ordenar, o null si no se sabe que la
     * columna sea texto. Columnas de texto de la tabla y el texto de una
     * relación cuando es una columna de texto de la otra tabla. Un campo
     * calculado ('query') no: su tipo no se conoce y LOWER() de un número
     * falla en PostgreSQL.
     */
    private function textExpressionForOrder(string $column): ?string
    {
        foreach ($this->ofieldlist as $field) {
            if ($field->getFieldToShow() !== $column) {
                continue;
            }
            if ($field instanceof \Ragnos\Models\Fields\RSearchField) {
                return $field->displayIsText ? $field->getSQLforSearch() : null;
            }
            if ($field->getQuery() != '') {
                return null;
            }
        }
        return $this->isTextColumn($column) ? $this->qi($this->table . '.' . $column) : null;
    }

    /**
     * ¿Es una columna de texto de la tabla del dataset?
     */
    public function isTextColumn(string $column): bool
    {
        if (!empty($this->baseQuerySQL)) {
            return false;
        }
        try {
            return ($this->textColumnsOfTable()[$column] ?? false) === true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{0: int, 1: int} límite y desplazamiento */
    private function setLimitForJsonResult(): array
    {
        $limit = (int) getInputValue('length', 10);
        if ($limit < 1) {
            $limit = 10;
        }
        $maxPageSize = 100;
        $limit       = min($limit, $maxPageSize);
        $offset      = max(0, (int) getInputValue('start', 0));
        $this->builder()->limit($limit, $offset);

        return [$limit, $offset];
    }
}