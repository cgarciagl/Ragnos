<?php

namespace Ragnos\Models\Traits;

use Ragnos\Models\Fields\RSearchField;

/**
 * Buscar en tablas grandes sin ir registro por registro.
 *
 * Buscar un texto en la grilla de órdenes calculaba, por cada una, el total de
 * sus renglones y el nombre de su cliente: con un millón de órdenes, dos
 * millones de consultas pequeñas dentro del motor. Aquí se pide al revés: qué
 * órdenes suman eso y qué clientes se llaman así, cada cosa en un solo
 * recorrido. El resultado es el mismo.
 *
 * Solo se usa cuando de todos modos hay que recorrer la tabla (no hay otra
 * condición que la reduzca) y la tabla es grande. Medido en los seis motores;
 * en Firebird, solo las relaciones.
 */
trait WholeTableSearchTrait
{
    /** Con menos filas, ir una por una es igual de rápido y no se cambia nada. */
    public int $wholeTableFrom = 20000;

    /** Relaciones que caben en la lista de llaves de relatedKeyList(); Firebird 4 acepta 1 500 valores. */
    private const RELATED_KEYS = 1000;

    /** La búsqueda de esta petición recorre una tabla grande (ver pageQuery()). */
    private bool $largeSearch = false;

    /**
     * Ejecuta la consulta de una página. SQL Server, al ver que solo se piden
     * diez filas, supone que las encontrará pronto y lee la tabla en desorden,
     * fila por fila, siguiendo el índice del orden. Si la búsqueda tiene pocas
     * coincidencias la recorre toda así: en la prueba, seis veces más lento
     * que leerla de corrido y ordenar lo encontrado.
     *
     * @param \CodeIgniter\Database\BaseBuilder $builder
     */
    private function pageQuery($builder)
    {
        if ($this->largeSearch && $this->isSqlsrv()) {
            return $this->db->query($builder->getCompiledSelect(false) . " OPTION (USE HINT('DISABLE_OPTIMIZER_ROWGOAL'))");
        }

        return $builder->get(null, 0, false);
    }

    /** ¿La búsqueda va a recorrer toda la tabla, y la tabla es grande? */
    private function scansLargeTable(): bool
    {
        if (!in_array($this->db->getPlatform(), ['MySQLi', 'Postgre', 'SQLite3', 'Firebird', 'OCI8', 'SQLSRV'], true) || !empty($this->baseQuerySQL)) {
            return false;
        }
        // Con filtros del dataset o de un maestro quedan pocas filas, y ahí
        // conviene ir una por una. El borrado lógico no reduce la tabla.
        $softDelete = $this->usesSoftDeletes() ? $this->getDeletedField() . ' IS NULL' : null;
        $where      = (fn (): array => array_column($this->QBWhere, 'condition'))->call($this->builder());
        foreach ($where as $condition) {
            if ($softDelete === null || !str_ends_with((string) $condition, $softDelete)) {
                return false;
            }
        }

        try {
            $query = $this->db->table($this->table)->select($this->primaryKey)->limit(1, $this->wholeTableFrom)->get();
        } catch (\Throwable) {
            return false;
        }

        return $query && $query->getRowArray() !== null;
    }

    /**
     * Con uno o dos caracteres coincide casi todo por las columnas baratas, y
     * el motor ni llega a las caras: ahí calcularlas todas de una vez es más
     * lento (medido: buscar «7» en un millón de órdenes, el triple).
     */
    private function isSelective(string $text): bool
    {
        return mb_strlen($text) >= 3;
    }

    /**
     * Condición sobre un campo calculado que suma renglones, resuelta con una
     * sola agrupación: las llaves cuyos renglones la cumplen. Null si el campo
     * no tiene esa forma.
     *
     * @param \Closure(string): string $condition recibe la expresión y devuelve la condición
     */
    private function groupedKeys($field, \Closure $condition): ?string
    {
        // Firebird evalúa `llave IN (SELECT ... GROUP BY)` por cada fila.
        $parts = $this->isFirebird() ? null : $this->totalOfRows((string) $field->getQuery());
        if ($parts === null) {
            return null;
        }

        return "SELECT {$parts['key']} FROM {$parts['from']} GROUP BY {$parts['key']} HAVING " . $condition($parts['total']);
    }

    /**
     * Reconoce `select sum(...) from renglones r where r.orden = ordenes.id`
     * (también avg, min y max) y separa sus partes. Cualquier otra cosa da
     * null: COUNT vale 0 sin renglones y COALESCE(SUM()) también, y esos
     * registros no saldrían en la agrupación.
     *
     * @return array{total: string, from: string, key: string}|null
     */
    private function totalOfRows(string $sql): ?array
    {
        $q = $this->isPostgres() || $this->isOracle() || $this->isSqlsrv() ? '"' : '`';
        if ($this->isSqlsrv()) {
            // [nombre] y "nombre" son lo mismo en SQL Server.
            $sql = (string) preg_replace('/\[(\w+)\]/u', '"$1"', $sql);
        }
        $name    = "(?:{$q}\\w+{$q}|\\w+)";
        $column  = "(?:{$name}\\s*\\.\\s*)?{$name}";
        $pattern = "/^\\s*select\\s+((?:sum|avg|min|max)\\s*(\\((?:[^()'\"`]|{$q}\\w+{$q}|(?2))+\\)))(?:\\s+(?:as\\s+)?{$name})?"
            . "\\s+from\\s+({$name})(?:\\s+(?:as\\s+)?(?!where\\b)({$name}))?"
            . "\\s+where\\s+({$column})\\s*=\\s*({$column})\\s*;?\\s*$/iu";
        if (preg_match($pattern, $sql, $m) !== 1) {
            return null;
        }
        [, $total, $argument, $table, $alias, $left, $right] = $m;

        $clean = fn (string $id): string => match (true) {
            $this->isOracle()                                   => \Ragnos\Database\OracleNames::ragnos(str_starts_with($id, $q) ? trim($id, $q) : strtoupper($id)),
            str_starts_with($id, $q) || !$this->isPostgres() => trim($id, $q),
            default                                             => strtolower($id),
        };
        $split = static function (string $ref) use ($clean): array {
            $ids = array_map(static fn (string $id): string => $clean(trim($id)), explode('.', $ref));

            return count($ids) === 2 ? $ids : [null, $ids[0]];
        };
        $inner = $clean($alias !== '' ? $alias : $table);
        if (strcasecmp($inner, $this->table) === 0) {
            return null;
        }
        $isOuter = fn (array $ref): bool => $ref[0] === $this->table && $ref[1] === $this->primaryKey;
        if ($isOuter($split($left))) {
            [$left, $right] = [$right, $left];
        }
        [$owner, $key] = $split($left);
        if (!$isOuter($split($right)) || ($owner !== null && $owner !== $inner)) {
            return null;
        }

        try {
            // Llave entera en las dos tablas: comparar textos o tipos distintos
            // no siempre junta los mismos valores que agrupar por ellos.
            $rowTypes = $this->columnTypes($clean($table));
            $types    = $this->columnTypes($this->table);
        } catch (\Throwable) {
            return null;
        }
        foreach ([$rowTypes[$key] ?? '', $types[$this->primaryKey] ?? ''] as $type) {
            if (!in_array(strtolower((string) $type), ['int', 'integer', 'bigint', 'smallint', 'mediumint', 'tinyint'], true)) {
                return null;
            }
        }

        // Todo lo que se suma debe ser de los renglones, no del registro.
        $rest = preg_replace("/(?<![\\w{$q}.]){$name}\\s*\\.\\s*{$name}/u", ' ', $argument, -1);
        preg_match_all("/(?<![\\w{$q}.]){$name}\\s*\\.\\s*{$name}/u", $argument, $qualified);
        foreach ($qualified[0] as $ref) {
            // «0.16» también tiene esta forma.
            if (!is_numeric($ref) && $split($ref)[0] !== $inner) {
                return null;
            }
        }
        preg_match_all("/({$name})(\\s*\\()?/u", (string) $rest, $loose, PREG_SET_ORDER);
        foreach ($loose as $word) {
            $known = isset($word[2])
                ? in_array(strtolower($word[1]), ['coalesce', 'ifnull', 'nullif', 'round', 'abs'], true)
                : is_numeric($word[1]) || isset($rowTypes[$clean($word[1])]);
            if (!$known) {
                return null;
            }
        }

        return ['total' => $total, 'from' => trim($table . ' ' . $alias), 'key' => trim($left)];
    }

    /** @return array<string, string> tipo de cada columna; en Oracle, un NUMBER(n) sin decimales es "integer" */
    private function columnTypes(string $table): array
    {
        $types = [];
        foreach ($this->db->getFieldData($table) as $field) {
            $types[$field->name] = $this->isOracle() && $field->type === 'NUMBER' && (string) ($field->scale ?? '') === '0'
                ? 'integer' : (string) $field->type;
        }

        return $types;
    }

    /**
     * "contiene" sobre el texto de una relación: los registros cuya relación
     * está entre las que lo contienen. En MySQL/MariaDB, SQLite, Oracle y SQL
     * Server, que buscaban la relación de cada registro, y en Firebird, que
     * además repite la subconsulta por cada fila. PostgreSQL ya lee la otra
     * tabla de corrido, pero una condición sobre ella le impide usar los
     * índices de esta: con las llaves escritas sí puede.
     *
     * @param \Closure(string): string $condition
     */
    private function relatedKeys($field, \Closure $condition): ?string
    {
        if (!$field instanceof RSearchField || $field->joined === null || $field->getQuery() != '') {
            return null;
        }
        [$table, $key] = $field->joined;
        if ($this->isFirebird() || $this->isPostgres()) {
            return $this->relatedKeyList($field, $table, $key, $condition);
        }

        return $this->qi($this->table . '.' . $field->getFieldName())
            . ' IN (SELECT ' . $this->qi("{$table}.{$key}") . ' FROM ' . $this->qi($table)
            . ' WHERE ' . $condition($field->getSqlForSearch()) . ')';
    }

    /**
     * Para Firebird y PostgreSQL: busca primero qué relaciones contienen el texto y deja sus
     * llaves escritas en la consulta. Null si son demasiadas.
     *
     * @param \Closure(string): string $condition
     */
    private function relatedKeyList(RSearchField $field, string $table, string $key, \Closure $condition): ?string
    {
        try {
            $query = $this->db->table($table)->select($key)
                ->where($condition($field->getSqlForSearch()), null, false)
                ->limit(self::RELATED_KEYS + 1)->get();
        } catch (\Throwable) {
            return null;
        }
        $keys = $query ? array_column($query->getResultArray(), $key) : null;
        if ($keys === null || count($keys) > self::RELATED_KEYS) {
            return null;
        }

        return $keys === [] ? '1 = 0' : $this->qi($this->table . '.' . $field->getFieldName())
            . ' IN (' . implode(',', array_map(fn ($value) => $this->db->escape($value), $keys)) . ')';
    }

    /**
     * Junta las condiciones de la búsqueda con las llaves de groupedKeys().
     *
     * PostgreSQL, con un `OR llave IN (SELECT ...)` de muchas coincidencias,
     * deja de usar una tabla hash y compara todas contra todas; una sola lista
     * de llaves con UNION evita ese caso. Y va como arreglo porque, con un índice
     * que da el orden de la grilla, recorría esa lista completa por cada fila
     * hasta juntar la página: ocho segundos en lugar de uno. SQL Server también
     * prefiere una sola lista. MySQL y MariaDB, en cambio, no saben calcular ese
     * UNION una sola vez.
     *
     * @param list<string> $conditions
     * @param list<string> $keyQueries
     */
    private function anyOf(array $conditions, array $keyQueries): string
    {
        $pk = $this->qi($this->table . '.' . $this->primaryKey);
        if ($keyQueries === []) {
            return implode(' OR ', $conditions);
        }
        if (!$this->isPostgres() && !$this->isSqlsrv()) {
            return implode(' OR ', [...$conditions, ...array_map(static fn (string $sql): string => "{$pk} IN ({$sql})", $keyQueries)]);
        }
        if ($conditions !== []) {
            $plain = clone $this->builder();
            (function (): void {
                $this->QBSelect   = [];
                $this->QBNoEscape = [];
            })->call($plain);
            $keyQueries[] = $plain->select($pk, false)->where('(' . implode(' OR ', $conditions) . ')', null, false)->getCompiledSelect(false);
        }

        $keys = implode(' UNION ALL ', $keyQueries);

        return $this->isPostgres() ? "{$pk} = ANY (ARRAY({$keys}))" : "{$pk} IN ({$keys})";
    }
}
