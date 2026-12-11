<?php

namespace Ragnos\Models\Traits;

trait JsonResultTrait
{
    function getTableAjax()
    {
        if ($this->table) {
            // Contar sin reiniciar el Query Builder: los filtros previos
            // también deben limitar las filas, no solo el conteo.
            $count = $this->getCountForSearch(false);
            $this->setLimitForJsonResult();
            $this->setOrderByForJsonResult();
            $query = $this->builder()->get();
            return $this->generateJsonResult($query, $count);
        } else
            return NULL;
    }

    function getTableAjaxBySQL($sql)
    {
        if ($this->table) {
            $count = $this->getCountForSearchSQL($sql, false);
            $this->setLimitForJsonResult();
            $this->setOrderByForJsonResult();
            $sqlCompiled = $this->builder()->getCompiledSelect();
            $sqlCompiled = " WITH {$this->cteName()} AS ({$sql})  " . $sqlCompiled;
            $db          = db_connect();
            $query       = $db->query($sqlCompiled);
            return $this->generateJsonResult($query, $count);
        } else
            return NULL;
    }

    function getTableForAPI()
    {
        if ($this->table) {
            if (!empty($this->baseQuerySQL)) {
                $count = $this->getCountForSearchSQL($this->baseQuerySQL, false);
                $this->setLimitForJsonResult();
                $this->setOrderByForJsonResult();
                $sqlCompiled = $this->builder()->getCompiledSelect();
                $sqlCompiled = " WITH {$this->cteName()} AS ({$this->baseQuerySQL})  " . $sqlCompiled;
                $db          = db_connect();
                $query       = $db->query($sqlCompiled);
            } else {
                $count = $this->getCountForSearch(false);
                $this->setLimitForJsonResult();
                $this->setOrderByForJsonResult();
                $query = $this->builder()->get();
            }
            $datos = $query ? $query->getResultArray() : [];

            $processedData = [];
            foreach ($datos as $aRow) {
                $aRow         = $this->portableRow($aRow);
                $processedRow = [];
                foreach ($this->tablefields as $f) {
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
        $request = request();

        $datos = $query->getResultArray();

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

    private function setOrderByForJsonResult()
    {
        $orderColumn = getInputValue('order[0][column]');
        $orderDir    = getInputValue('order[0][dir]', 'asc');
        $orderName   = getInputValue('order[0][name]');
        $orderDir    = in_array(strtolower((string) $orderDir), ['asc', 'desc'], true)
            ? strtolower((string) $orderDir)
            : 'asc';

        $column = null;
        if ($orderName !== null && in_array($orderName, $this->tablefields, true)) {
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
        if ($column !== $this->primaryKey) {
            $this->builder()->orderBy($this->qi($this->table . '.' . $this->primaryKey), 'asc', false);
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
            $expression .= ' COLLATE NOCASE';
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

    private function setLimitForJsonResult()
    {
        $limit = (int) getInputValue('length', 10);
        if ($limit < 1) {
            $limit = 10;
        }
        $maxPageSize = 100;
        $limit       = min($limit, $maxPageSize);
        $offset      = max(0, (int) getInputValue('start', 0));
        $this->builder()->limit($limit, $offset);
    }
}