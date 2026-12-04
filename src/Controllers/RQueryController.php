<?php

/**
 * RQueryController class
 *
 * This class extends rdatasetcontroller and is responsible for handling
 * query-related operations. It provides methods to set a base query and
 * retrieve data for an AJAX grid.
 *
 * @package Ragnos\Controllers
 */

namespace Ragnos\Controllers;

use Ragnos\Controllers\RDatasetController;

class RQueryController extends RDatasetController
{
    /**
     * @var string $baseQuery The base SQL query to be used for data retrieval.
     */
    protected $baseQuery;

    /**
     * Sets the base query and configures the controller.
     *
     * @param string $query The SQL query to be set as the base query.
     * @return self
     */
    public function setQuery($query)
    {
        // `identificadores` con acentos graves funcionan también en PostgreSQL.
        $query           = \Ragnos\Database\PortableSql::translate((string) $query);
        $this->baseQuery = $query;

        // Alias CTE único por clase concreta para evitar duplicados cuando
        // múltiples RQueryControllers se usan en el mismo controlador padre.
        $shortClass = strtolower(basename(str_replace('\\', '/', static::class)));
        $this->setTableName('rqcte_' . $shortClass);

        // Guardar el SQL base en el modelo para que RSearchField pueda
        // construir un subquery JOIN en lugar de unirse a una tabla inexistente.
        $this->modelo->baseQuerySQL = $query;

        $this->setCanInsert(false);
        $this->setCanUpdate(false);
        $this->setCanDelete(false);
        return $this;
    }

    /**
     * Retrieves data for an AJAX grid based on the base query.
     *
     * This method checks if the request is an AJAX request, applies filters,
     * retrieves data using the base query, and returns the data as a JSON response.
     *
     * @return void
     */
    function getAjaxGridData()
    {
        checkAjaxRequest();
        $this->applyFilters();
        $ajaxTableResponse = $this->modelo->getTableAjaxBySQL($this->baseQuery);
        returnAsJSON($ajaxTableResponse);
    }
}
