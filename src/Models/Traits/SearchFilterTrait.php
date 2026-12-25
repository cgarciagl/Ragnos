<?php

namespace Ragnos\Models\Traits;

use Ragnos\Database\SqliteOnce;
use Ragnos\Models\Fields\RSearchField;

trait SearchFilterTrait
{
    use WholeTableSearchTrait;

    /** @var list<array{field: string, op: string, value: string, orKey?: bool}> ver setCodeConditions() */
    private array $codeConditions = [];

    /** @var list<string> campos fuera de la grilla que se agregan a las filas (ver setCodeConditions()) */
    private array $extraColumns = [];

    /** @var array{0: string, 1: string}|null campo y 'asc' o 'desc' (ver setCodeSort()) */
    private ?array $codeSort = null;

    /**
     * Condiciones que pone el código, no la petición (hoy, el servidor MCP):
     * se suman a la búsqueda y aceptan campos que no están en la grilla. Quien
     * llama responde de que el usuario pueda leer esos campos; por eso no
     * pasan por sConditions, que solo admite los de setTableFields().
     *
     * Con 'orKey' => true, = y != sobre un addSearch() comparan el texto que
     * se ve o la llave guardada.
     *
     * @param list<array{field: string, op: string, value: string, orKey?: bool}> $conditions
     */
    public function setCodeConditions(array $conditions): void
    {
        $this->codeConditions = $conditions;
        $this->addCodeColumns(array_column($conditions, 'field'));
    }

    /**
     * Agrega a las filas campos que no están en la grilla. Igual que en
     * setCodeConditions(), quien llama responde de que el usuario los pueda leer.
     *
     * @param list<string> $fields
     */
    public function addCodeColumns(array $fields): void
    {
        $this->extraColumns = array_values(array_unique(array_diff([...$this->extraColumns, ...$fields], $this->tablefields)));
    }

    /** Orden que pide el código, por cualquier campo que el usuario pueda leer. */
    public function setCodeSort(string $field, string $dir): void
    {
        $this->codeSort = [$field, strtolower($dir) === 'desc' ? 'desc' : 'asc'];
    }

    /** @param bool $alone la búsqueda es la única condición que pidió el usuario */
    private function setWhereForSearchInMultipleFields($textForSearch, $onlyfield = '', bool $alone = false)
    {
        if ($onlyfield !== null && $onlyfield !== '' && !in_array($onlyfield, $this->tablefields, true)) {
            throw new \InvalidArgumentException(lang('Ragnos.Ragnos_search_field_not_allowed'));
        }

        $campos     = $onlyfield ? [$onlyfield] : $this->tablefields;
        $large      = $alone && $this->isSelective((string) $textForSearch) && $this->scansLargeTable();
        $keyQueries = [];
        $conditions = [];
        $oneByOne   = []; // las mismas, sin relatedKeys()

        $this->largeSearch = $large;
        foreach ($campos as $k) {
            $condition = $plain = $this->buildConditionForField($k, $textForSearch);
            if ($condition !== '' && $large) {
                $field    = $this->ofieldlist[$k];
                $contains = fn (string $expression): string => $this->containsCondition($expression, $textForSearch);
                if ($field->getType() !== 'dropdown') {
                    $keys = $this->groupedKeys($field, $contains);
                    if ($keys !== null) {
                        $keyQueries[] = $keys;
                        continue;
                    }
                    $condition = $this->relatedKeys($field, $contains) ?? $condition;
                }
            }
            if ($condition !== '') {
                $conditions[] = $condition;
                $oneByOne[]   = $plain;
            }
        }
        if ($keyQueries !== [] && $this->isSqlsrv()) {
            // Con un total agrupado, SQL Server cuenta en la mitad del tiempo si
            // la relación queda en el JOIN y no en otra lista de llaves.
            $conditions = $oneByOne;
        }
        // Si ningún campo produce condición (p. ej. se busca en un dropdown y el
        // texto no coincide con ninguna opción) no hay resultados; sin esto se
        // generaba "WHERE ()", que es SQL inválido.
        $where = $conditions || $keyQueries ? $this->anyOf($conditions, $keyQueries) : '1 = 0';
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
        $sqlExpression = $field->getQuery() ?: ($field instanceof RSearchField ? $field->getSqlForSearch() : '');

        if (empty($sqlExpression)) {
            $table         = $field instanceof RSearchField ? $field->tablesearch : $this->table;
            $fieldName     = $this->realField($field->getFieldName());
            $sqlExpression = $this->qi("$table.$fieldName");
        }

        return $this->containsCondition($sqlExpression, $textForSearch);
    }

    /** Condición "la expresión contiene el texto", sin distinguir mayúsculas ni acentos. */
    private function containsCondition(string $sqlExpression, $textForSearch): string
    {
        // 1. Obtener la conexión a la base de datos de CodeIgniter 4
        $db = \Config\Database::connect();

        // 2. Escapar el valor de búsqueda para evitar inyección SQL.
        // escapeLikeString() escapa el contenido con la función del driver y,
        // además, neutraliza los comodines % y _ que escriba el usuario, para
        // que buscar "50%" encuentre literalmente "50%". La cláusula ESCAPE
        // le indica al motor qué carácter se usó para escaparlos.
        $escapedText  = "'%" . $db->escapeLikeString((string) $textForSearch) . "%'";
        $escapeClause = sprintf($db->likeEscapeStr, $db->likeEscapeChar);

        // 3. Construir la condición. Se busca sin distinguir mayúsculas ni
        // acentos en los tres motores, como hacen las collations _ci de MySQL
        // ("jose" encuentra "José"): en PostgreSQL con lower() + translate()
        // y en SQLite con la función RAGNOS_FOLD (su LIKE solo ignora
        // mayúsculas en ASCII). La cláusula ESCAPE va después del patrón.
        if ($this->foldsSearchInSql()) {
            if ($this->isSqlite()) {
                \Ragnos\Database\PortableSql::prepareSqlite($db);
            }

            return \Ragnos\Database\PortableSql::foldContains($sqlExpression, (string) $textForSearch, $db);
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

        // ¿Hay una sola condición? Si hay varias, cada una reduce las filas de las demás.
        $alone = count(array_filter([$searchValue, getInputValue('sConditions'), getInputValue('sFilter'), $this->codeConditions])) === 1;

        if ($searchValue) {
            $field = getInputValue('sOnlyField');
            $this->setWhereForSearchInMultipleFields($searchValue, $field, $alone);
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
            $this->applyGridConditions(\Ragnos\Grid\SavedFilters::normalizeConditions($conditions, $this->tablefields), $alone);
        }

        if ($this->codeConditions !== []) {
            $this->applyGridConditions($this->codeConditions, $alone);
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
     * @param list<array{field: string, op: string, value: string, orKey?: bool}> $conditions ya validadas
     * @param bool $alone no hay además un texto de búsqueda ni otro filtro
     */
    public function applyGridConditions(array $conditions, bool $alone = false): void
    {
        $db    = $this->db ?? db_connect();
        $large = $alone && count($conditions) === 1 && $this->scansLargeTable();
        $this->largeSearch = $this->largeSearch || $large;
        foreach ($conditions as $condition) {
            $field = $this->ofieldlist[$condition['field']];
            $op    = $condition['op'];
            $value = $condition['value'];

            if ($op === 'contains') {
                if ($field->getType() === 'dropdown') {
                    $sql = $this->buildDropdownCondition($field, $value);
                } else {
                    $contains = fn (string $expression): string => $this->containsCondition($expression, $value);
                    $keys     = $large ? $this->groupedKeys($field, $contains) : null;
                    $sql      = $keys !== null
                        ? $this->anyOf([], [$keys])
                        : (($large && $this->isSelective($value) ? $this->relatedKeys($field, $contains) : null) ?? $this->buildTextCondition($field, $value));
                }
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
            $keys    = $large ? $this->groupedKeys($field, static fn (string $total): string => "{$total} {$op} {$literal}") : null;
            if ($keys !== null) {
                $this->builder()->where($this->anyOf([], [$keys]), null, false);
                continue;
            }
            $sql     = "{$expression} {$op} {$literal}";
            if (($condition['orKey'] ?? false) && in_array($op, ['=', '!='], true) && preg_match('/\p{L}/u', $value) === 1
                && in_array($field->getType(), ['text', 'hidden'], true) && !$this->isNumericField($field->getFieldName())) {
                // Lo escribió un asistente: «france» es «France» en los seis motores, no solo en MySQL.
                if ($this->isSqlite()) {
                    \Ragnos\Database\PortableSql::prepareSqlite($db);
                }
                $sql = \Ragnos\Database\PortableSql::foldEquals($expression, $value, $db);
                $sql = $op === '=' ? $sql : "NOT ({$sql})";
            }
            $key     = ($condition['orKey'] ?? false) && !$isColumn ? $this->relationKeyCondition($field, $op, $value) : null;
            if ($key !== null) {
                // Sin registro relacionado el texto es nulo: ahí decide la llave.
                $sql = $op === '=' ? "({$sql} OR {$key})" : "(({$expression} IS NULL OR {$sql}) AND {$key})";
            }
            $this->builder()->where($sql, null, false);
        }
    }

    /**
     * Compara la llave guardada de un addSearch(), o null si el valor no puede
     * serlo: PostgreSQL falla al comparar una columna numérica con texto, y
     * MySQL convierte ese texto en 0.
     */
    private function relationKeyCondition($field, string $op, string $value): ?string
    {
        if (!$field instanceof RSearchField || $field->getQuery()) {
            return null;
        }
        $column = $field->getFieldName(); // realField() sería el alias del texto
        try {
            $textual = $this->textColumnsOfTable()[$column] ?? true;
        } catch (\Throwable) {
            $textual = true;
        }
        if (!$textual && preg_match('/^-?\d{1,18}$/', $value) !== 1) {
            return null;
        }

        return $this->qi($this->table . '.' . $column) . " {$op} " . ($textual ? ($this->db ?? db_connect())->escape($value) : (string) (int) $value);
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
        $sql   = " WITH {$this->cteName()} AS ({$baseSql})  {$sql}";
        $count = SqliteOnce::value($this->db, $sql, $builder->getBinds());
        if ($count !== null) {
            return (int) $count;
        }
        $query = $this->db->query($sql, $builder->getBinds(), false);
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