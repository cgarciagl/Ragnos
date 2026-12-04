<?php

namespace Ragnos\Models\Traits;

use Ragnos\Models\Fields\RSearchField;

trait SearchFilterTrait
{
    private function setWhereForSearchInMultipleFields($textForSearch, $onlyfield = '')
    {
        if ($onlyfield !== null && $onlyfield !== '' && !in_array($onlyfield, $this->tablefields, true)) {
            throw new \InvalidArgumentException('Campo de búsqueda no permitido.');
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
        } else {
            return $this->buildTextCondition($field, $textForSearch);
        }
    }

    private function buildDropdownCondition($field, $textForSearch)
    {
        $textForSearch = str_replace("'", "''", $textForSearch); // Escape single quotes
        $options       = array_filter($field->getOptions(), function ($v) use ($textForSearch) {
            return strpos(strtolower($v), strtolower($textForSearch)) !== false;
        });
        if (empty($options)) {
            return '';
        }
        $opciones = implode(',', array_map(function ($key) {
            return "'$key'";
        }, array_keys($options)));
        return "{$this->table}.{$this->realField($field->getFieldName())} IN ($opciones)";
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
        $escapedText = "'%" . $db->escapeLikeString((string) $textForSearch) . "%'"
            . sprintf($db->likeEscapeStr, $db->likeEscapeChar);

        // 3. Determinar la columna/expresión a buscar (igual que antes)
        $sqlExpression = $field->getQuery() ?: ($field instanceof RSearchField ? $field->getSqlForSearch() : '');

        if (empty($sqlExpression)) {
            $table         = $field instanceof RSearchField ? $field->tablesearch : $this->table;
            $fieldName     = $this->realField($field->getFieldName());
            $sqlExpression = "$table.$fieldName";
        }

        // 4. Construir la condición concatenando el valor **escapado**
        if ($this->isPostgres()) {
            // La función LOWER se aplica solo al valor de búsqueda en el LIKE
            return "LOWER(CAST(($sqlExpression) AS TEXT)) LIKE LOWER($escapedText)";
        } else {
            // El texto escapado ya incluye las comillas simples
            return "($sqlExpression) LIKE $escapedText";
        }
    }

    function isPostgres()
    {
        $db = db_connect();
        return $db->getPlatform() === 'Postgre';
    }

    private function performSearchForJson()
    {
        $request     = request();
        $searchValue = htmlspecialchars_decode((string) getInputValue('search[value]'));

        if ($searchValue) {
            $field = getInputValue('sOnlyField');
            $this->setWhereForSearchInMultipleFields($searchValue, $field);
        }

        $filterJson = getInputValue('sFilter');
        if ($filterJson) {
            $maxFilterPayloadBytes = 16384;
            if (strlen($filterJson) > $maxFilterPayloadBytes) {
                throw new \InvalidArgumentException('El filtro excede el tamaño permitido.');
            }

            $decodedFilter = base64_decode($filterJson, true);
            if ($decodedFilter === false) {
                throw new \InvalidArgumentException('Formato de filtro Base64 inválido.');
            }

            $filters = json_decode($decodedFilter, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($filters)) {
                throw new \InvalidArgumentException("Formato de filtro JSON inválido.");
            }

            $maxStructuredFilters = 50;
            if (count($filters) > $maxStructuredFilters) {
                throw new \InvalidArgumentException('Se excedió el número máximo de filtros.');
            }

            $this->parseStructuredFilters($filters);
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
                $this->builder()->where(
                    $filter['field'] . ' ' . $filter['op'],
                    $filter['value']
                );
            } else {
                throw new \InvalidArgumentException("Filtro inválido: " . json_encode($filter));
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
        $sqlCompiled = $this->builder()->getCompiledSelect($reset);
        $sqlCompiled = " WITH {$this->table} AS ({$sql})  " . $sqlCompiled;
        $db          = db_connect();
        $query       = $db->query($sqlCompiled);
        return $query->getNumRows();
    }

    public function checkRelations()
    {
        foreach ($this->ofieldlist as $k => $f) {
            if ($f->getQuery() != '') {
                $sql   = $f->getQuery();
                $campo = $f->getFieldToShow();
                $this->builder()->select("( $sql ) as $campo ", FALSE);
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