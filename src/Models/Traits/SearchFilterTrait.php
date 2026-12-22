<?php

namespace Ragnos\Models\Traits;

use Ragnos\Models\Fields\RSearchField;

trait SearchFilterTrait
{
    private function setWhereForSearchInMultipleFields($textForSearch, $onlyfield = '')
    {
        if ($onlyfield !== null && $onlyfield !== '' && !in_array($onlyfield, $this->tablefields, true)) {
            throw new \InvalidArgumentException(lang('Ragnos.Ragnos_search_field_not_allowed'));
        }

        $campos     = $onlyfield ? [$onlyfield] : $this->tablefields;
        $conditions = array_map(function ($k) use ($textForSearch) {
            return $this->buildConditionForField($k, $textForSearch);
        }, $campos);
        $conditions = array_filter($conditions);
        // Si ningún campo produce condición (p. ej. se busca en un dropdown y el
        // texto no coincide con ninguna opción) no hay resultados; sin esto se
        // generaba "WHERE ()", que es SQL inválido.
        $where = $conditions ? implode(' OR ', $conditions) : '1 = 0';
        $this->builder()->where('(' . $where . ')', NULL, FALSE);
    }

    private function buildConditionForField($fieldName, $textForSearch)
    {
        $field = $this->ofieldlist[$fieldName];
        if ($field->getType() == 'dropdown') {
            return $this->buildDropdownCondition($field, $textForSearch);
        } elseif ($this->cannotContain($field, (string) $textForSearch)) {
            return '';
        } else {
            return $this->buildTextCondition($field, $textForSearch);
        }
    }

    /**
     * ¿Es un campo calculado numérico y el texto buscado lleva letras? Un
     * número nunca contiene "garcía": se omite, para que el motor no calcule
     * la expresión (a menudo una subconsulta) en cada fila de la tabla.
     */
    private function cannotContain($field, string $textForSearch): bool
    {
        return $field->getQuery() != ''
            && preg_match('/(^|\|)(money|decimal|numeric|integer)(\||\[|$)/', (string) $field->getRules()) === 1
            // La "e" sola puede ser un exponente (1.5e+20).
            && preg_match('/[^\P{L}eE]/u', $textForSearch) === 1;
    }

    private function buildDropdownCondition($field, $textForSearch)
    {
        // Sin distinguir mayúsculas ni acentos, como la búsqueda de texto.
        $needle  = \Ragnos\Database\PortableSql::fold((string) $textForSearch);
        $options = array_filter($field->getOptions(), function ($v) use ($needle) {
            return str_contains(\Ragnos\Database\PortableSql::fold((string) $v), $needle);
        });
        if (empty($options)) {
            return '';
        }

        $column = $this->qi($this->table . '.' . $this->realField($field->getFieldName()));
        $keys   = array_map('strval', array_keys($options));
        $parts  = [];

        // La opción de clave vacía ("Nadie", "Sin asignar"...) representa un
        // valor nulo. PostgreSQL rechaza '' en columnas numéricas o de fecha
        // ("invalid input syntax for type integer"), así que ahí solo se busca
        // con IS NULL; en columnas de texto y en MySQL/SQLite se busca también ''.
        if (in_array('', $keys, true)) {
            $keys    = array_values(array_filter($keys, static fn ($k) => $k !== ''));
            $parts[] = $column . ' IS NULL';
            if ($this->emptyStringFitsColumn($this->realField($field->getFieldName()))) {
                $keys[] = '';
            }
        }

        if ($keys) {
            $parts[] = $column . ' IN (' . implode(',', array_map(fn ($k) => $this->db->escape($k), $keys)) . ')';
        }

        return '(' . implode(' OR ', $parts) . ')';
    }

    /**
     * ¿Se puede comparar la columna con ''? Siempre fuera de PostgreSQL; en
     * PostgreSQL solo si es de texto (o si no se pudo leer el tipo).
     */
    private function emptyStringFitsColumn(string $column): bool
    {
        if ($this->isOracle()) {
            // En Oracle '' es NULL: compararlo con '' nunca es verdadero.
            return false;
        }
        if (!$this->isPostgres() && !$this->isFirebird() && !$this->isSqlsrv()) {
            return true;
        }
        try {
            return $this->textColumnsOfTable()[$column] ?? true;
        } catch (\Throwable) {
            return true;
        }
    }

    private function buildTextCondition($field, $textForSearch)
    {
        // 1. Obtener la conexión a la base de datos de CodeIgniter 4
        $db = \Config\Database::connect();

        // 2. Escapar el valor de búsqueda para evitar inyección SQL.
        // escapeLikeString() escapa el contenido con la función del driver y,
        // además, neutraliza los comodines % y _ que escriba el usuario, para
        // que buscar "50%" encuentre literalmente "50%". La cláusula ESCAPE
        // le indica al motor qué carácter se usó para escaparlos.
        // En SQL Server el patrón va como literal Unicode (N'...') para no
        // perder lo que no cabe en la página de códigos de la base.
        $unicode      = $this->isSqlsrv() ? 'N' : '';
        $escapedText  = $unicode . "'%" . $db->escapeLikeString((string) $textForSearch) . "%'";
        $escapeClause = sprintf($db->likeEscapeStr, $db->likeEscapeChar);

        // 3. Determinar la columna/expresión a buscar (igual que antes)
        $sqlExpression = $field->getQuery() ?: ($field instanceof RSearchField ? $field->getSqlForSearch() : '');

        if (empty($sqlExpression)) {
            $table         = $field instanceof RSearchField ? $field->tablesearch : $this->table;
            $fieldName     = $this->realField($field->getFieldName());
            $sqlExpression = $this->qi("$table.$fieldName");
        }

        // 4. Construir la condición. Se busca sin distinguir mayúsculas ni
        // acentos en los tres motores, como hacen las collations _ci de MySQL
        // ("jose" encuentra "José"): en PostgreSQL con lower() + translate()
        // y en SQLite con la función RAGNOS_FOLD (su LIKE solo ignora
        // mayúsculas en ASCII). La cláusula ESCAPE va después del patrón.
        if ($this->foldsSearchInSql()) {
            if ($this->isSqlite()) {
                \Ragnos\Database\PortableSql::prepareSqlite($db);
            }
            $pattern = $unicode . "'%" . $db->escapeLikeString(\Ragnos\Database\PortableSql::fold((string) $textForSearch)) . "%'";
            return \Ragnos\Database\PortableSql::foldExpression($sqlExpression, $db) . " LIKE {$pattern}{$escapeClause}";
        }

        // El texto escapado ya incluye las comillas simples
        return "($sqlExpression) LIKE $escapedText$escapeClause";
    }

    function isPostgres()
    {
        $db = $this->db ?? db_connect();
        return $db->getPlatform() === 'Postgre';
    }

    function isSqlite(): bool
    {
        $db = $this->db ?? db_connect();
        return $db->getPlatform() === 'SQLite3';
    }

    function isOracle(): bool
    {
        $db = $this->db ?? db_connect();
        return $db->getPlatform() === 'OCI8';
    }

    function isFirebird(): bool
    {
        $db = $this->db ?? db_connect();
        return $db->getPlatform() === 'Firebird';
    }

    function isSqlsrv(): bool
    {
        $db = $this->db ?? db_connect();
        return $db->getPlatform() === 'SQLSRV';
    }

    /**
     * Motores cuyo LIKE distingue mayúsculas o acentos: la búsqueda pasa
     * columna y texto por PortableSql::fold() (en MySQL lo hace la collation).
     */
    function foldsSearchInSql(): bool
    {
        return $this->isPostgres() || $this->isSqlite() || $this->isOracle() || $this->isFirebird() || $this->isSqlsrv();
    }

    /**
     * Cita un identificador (o "tabla.campo") con el carácter del driver,
     * sin agregar DBPrefix. Necesario en PostgreSQL, que pasa a minúsculas
     * los identificadores sin comillas (customerName -> customername).
     */
    public function qi(string $identifier): string
    {
        $db = $this->db ?? db_connect();
        return $db->escapeIdentifiers($identifier);
    }

    /**
     * Nombre de la CTE "WITH tabla AS (...)" citado igual que el FROM que
     * genera el Query Builder (con DBPrefix), para que ambos coincidan.
     */
    public function cteName(): string
    {
        $db = $this->db ?? db_connect();
        return $db->protectIdentifiers($this->table, true);
    }

    private function performSearchForJson()
    {
        $request     = request();
        $searchValue = htmlspecialchars_decode((string) getInputValue('search[value]'));

        if ($searchValue) {
            $field = getInputValue('sOnlyField');
            $this->setWhereForSearchInMultipleFields($searchValue, $field);
        }

        // Condiciones de la grilla (botón Filtros): campo, operador y valor.
        $conditionsJson = getInputValue('sConditions');
        if (is_string($conditionsJson) && $conditionsJson !== '') {
            if (strlen($conditionsJson) > 8192) {
                throw new \InvalidArgumentException(lang('Ragnos.filters_bad_condition'));
            }
            $conditions = json_decode($conditionsJson, true);
            if (!is_array($conditions)) {
                throw new \InvalidArgumentException(lang('Ragnos.filters_bad_condition'));
            }
            $this->applyGridConditions(\Ragnos\Grid\SavedFilters::normalizeConditions($conditions, $this->tablefields));
        }

        $filterJson = getInputValue('sFilter');
        if ($filterJson) {
            $maxFilterPayloadBytes = 16384;
            if (strlen($filterJson) > $maxFilterPayloadBytes) {
                throw new \InvalidArgumentException(lang('Ragnos.Ragnos_filter_too_large'));
            }

            $decodedFilter = base64_decode($filterJson, true);
            if ($decodedFilter === false) {
                throw new \InvalidArgumentException(lang('Ragnos.Ragnos_filter_bad_base64'));
            }

            $filters = json_decode($decodedFilter, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($filters)) {
                throw new \InvalidArgumentException(lang('Ragnos.Ragnos_filter_bad_json'));
            }

            $maxStructuredFilters = 50;
            if (count($filters) > $maxStructuredFilters) {
                throw new \InvalidArgumentException(lang('Ragnos.Ragnos_filter_too_many'));
            }

            $this->parseStructuredFilters($filters);
        }
    }

    /**
     * Aplica las condiciones del botón Filtros (todas deben cumplirse).
     *
     * - "contiene" busca como el cuadro de búsqueda: sin distinguir mayúsculas
     *   ni acentos, sobre el texto que se ve (la descripción de un buscador,
     *   la etiqueta de una lista, el resultado de un campo calculado).
     * - =, !=, <, <=, >, >= comparan la columna (en una lista, su clave); en un
     *   buscador o un campo calculado, el texto que se ve.
     * - "vacío" / "con valor": nulo o cadena vacía (en PostgreSQL, solo nulo en
     *   columnas que no son de texto).
     *
     * @param list<array{field: string, op: string, value: string}> $conditions ya validadas
     */
    public function applyGridConditions(array $conditions): void
    {
        $db = $this->db ?? db_connect();
        foreach ($conditions as $condition) {
            $field = $this->ofieldlist[$condition['field']];
            $op    = $condition['op'];
            $value = $condition['value'];

            if ($op === 'contains') {
                $sql = $field->getType() === 'dropdown'
                    ? $this->buildDropdownCondition($field, $value)
                    : $this->buildTextCondition($field, $value);
                $this->builder()->where($sql !== '' ? '(' . $sql . ')' : '1 = 0', null, false);
                continue;
            }

            [$expression, $isColumn] = $this->conditionExpression($field);

            if ($op === 'empty' || $op === 'notempty') {
                $textual = $this->isOracle()
                    ? false
                    : (!($this->isPostgres() || $this->isFirebird() || $this->isSqlsrv()) || ($isColumn && $this->emptyStringFitsColumn($this->realField($field->getFieldName()))));
                $sql     = $textual ? "({$expression} IS NULL OR {$expression} = '')" : "({$expression} IS NULL)";
                $this->builder()->where($op === 'empty' ? $sql : "NOT {$sql}", null, false);
                continue;
            }

            $this->assertComparableValue($field, $value);
            // En SQLite una expresión (campo calculado) no tiene afinidad de
            // columna: comparada con '400' (texto) siempre sale menor. Ahí el
            // número va sin comillas; una columna convierte el literal sola.
            $literal = (!$isColumn && is_numeric($value) && $this->isSqlite()) ? (string) (0 + $value) : $db->escape($value);
            $this->builder()->where("{$expression} {$op} {$literal}", null, false);
        }
    }

    /** @return array{0: string, 1: bool} expresión SQL y si es una columna de la tabla */
    private function conditionExpression($field): array
    {
        if ($field->getQuery()) {
            return ['(' . $field->getQuery() . ')', false];
        }
        if ($field instanceof RSearchField && $field->getType() !== 'dropdown') {
            return ['(' . $field->getSqlForSearch() . ')', false];
        }

        return [$this->qi($this->table . '.' . $this->realField($field->getFieldName())), true];
    }

    /** Números y fechas se validan antes de llegar al motor (PostgreSQL los rechaza con error). */
    private function assertComparableValue($field, string $value): void
    {
        $rules = (string) $field->getRules();
        if (preg_match('/\b(numeric|integer|decimal|money|is_natural|is_natural_no_zero|greater_than|less_than)\b/', $rules) && !is_numeric($value)) {
            throw new \InvalidArgumentException(lang('Ragnos.filters_bad_number', [$field->getLabel()]));
        }
        if (in_array($field->getType(), ['date', 'datetime'], true) && !preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $value)) {
            throw new \InvalidArgumentException(lang('Ragnos.filters_bad_date', [$field->getLabel()]));
        }
    }

    private function parseStructuredFilters(array $filters)
    {
        $allowedFields    = $this->tablefields; // Lista blanca de campos permitidos
        $allowedOperators = ['=', '!=', '<', '<=', '>', '>=', 'like']; // Operadores soportados

        foreach ($filters as $filter) {
            if (
                isset($filter['field'], $filter['op'], $filter['value']) &&
                in_array($filter['field'], $allowedFields, true) &&
                in_array($filter['op'], $allowedOperators, true)
            ) {
                if ($filter['op'] === 'like' && $this->foldsSearchInSql()) {
                    // Igual que en MySQL (collation _ci): sin distinguir
                    // mayúsculas ni acentos. El patrón (% y _) es del filtro.
                    $db = $this->db ?? db_connect();
                    if ($this->isSqlite()) {
                        \Ragnos\Database\PortableSql::prepareSqlite($db);
                    }
                    $this->builder()->where(
                        \Ragnos\Database\PortableSql::foldExpression($this->qi($filter['field']), $db)
                            . ' LIKE ' . $db->escape(\Ragnos\Database\PortableSql::fold((string) $filter['value'])),
                        null,
                        false
                    );
                    continue;
                }
                $this->builder()->where(
                    $filter['field'] . ' ' . $filter['op'],
                    $filter['value']
                );
            } else {
                throw new \InvalidArgumentException(lang('Ragnos.Ragnos_filter_invalid', [(string) json_encode($filter)]));
            }
        }
    }

    /**
     * Prepara la consulta (relaciones y búsqueda) y cuenta los registros.
     * Con $reset = false el Query Builder conserva su estado, de modo que la
     * consulta de datos que sigue respeta los filtros previos (_filters(),
     * maestro-detalle, borrado lógico) y no hace falta prepararla de nuevo.
     */
    function getCountForSearch(bool $reset = true)
    {
        $this->completeFieldList();
        $this->checkRelations();
        $this->performSearchForJson();
        return $this->builder()->countAllResults($reset);
    }


    function getCountForSearchSQL($sql, bool $reset = true)
    {
        $this->completeFieldList();
        $this->checkRelations();
        $this->performSearchForJson();
        $count = $this->countWithCte(clone $this->builder(), (string) $sql);
        if ($reset) {
            $this->discardBuilder();
        }

        return $count;
    }

    /**
     * Cuenta los registros de una consulta con CTE (RQueryController). Lo hace
     * el motor: antes se traían todas las filas a PHP solo para contarlas.
     *
     * @param \CodeIgniter\Database\BaseBuilder $builder una copia: queda inservible
     */
    private function countWithCte($builder, string $baseSql): int
    {
        $sql   = $builder->testMode()->countAllResults(false);
        $query = $this->db->query(" WITH {$this->cteName()} AS ({$baseSql})  {$sql}", $builder->getBinds(), false);
        $row   = $query ? $query->getRowArray() : null;

        return $row ? (int) reset($row) : 0;
    }

    /**
     * Desecha la consulta en curso; la siguiente empieza de cero.
     * resetQuery() y countAllResults() conservan los valores enlazados de las
     * consultas anteriores: en un ciclo (una importación, una acción masiva)
     * cada vuelta los volvía a escapar todos y se hacía más lenta.
     */
    public function discardBuilder(): void
    {
        $this->builder()->resetQuery();
        $this->builder = null;
    }

    public function checkRelations()
    {
        foreach ($this->ofieldlist as $k => $f) {
            if ($f->getQuery() != '') {
                $sql   = $f->getQuery();
                $campo = $f->getFieldToShow();
                $this->builder()->select("( $sql ) as " . $this->qi($campo), FALSE);
            } else if ($f instanceof RSearchField) {
                $f->checkRelation($this, $this->table);
            } else {
                $this->builder()->select($this->table . '.' . $this->realField($k));
            }
        }
    }

    private function evaluaSelect($campos, $tablename)
    {
        foreach ($campos as $campo) {
            $fieldItem = $this->fieldByName($campo);
            if ($fieldItem->getQuery() == '') {
                $this->builder()->select($tablename . '.' . $campo);
            }
        }
    }
}