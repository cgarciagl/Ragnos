<?php

namespace App\Models;

use CodeIgniter\Model;

class Dashboard extends Model
{

    /*
     * Funciones de fecha de MySQL con su equivalente en PostgreSQL, SQLite y
     * Oracle, para que la demo corra en los cuatro motores. Los nombres camelCase van
     * entre acentos graves: Ragnos los convierte a comillas dobles en
     * PostgreSQL (ver portableSql() y Ragnos\Database\PortableSql); SQLite
     * los acepta tal cual y Ragnos le agrega CONCAT() si su versión no lo trae.
     */
    private function motor(): string
    {
        return $this->db->getPlatform();
    }

    private function anio(string $col): string
    {
        return match ($this->motor()) {
            'Postgre'          => "CAST(EXTRACT(YEAR FROM {$col}) AS INTEGER)",
            'SQLite3'          => "CAST(strftime('%Y', {$col}) AS INTEGER)",
            'OCI8', 'Firebird' => "EXTRACT(YEAR FROM {$col})",
            default            => "YEAR({$col})",
        };
    }

    private function mes(string $col): string
    {
        return match ($this->motor()) {
            'Postgre'          => "CAST(EXTRACT(MONTH FROM {$col}) AS INTEGER)",
            'SQLite3'          => "CAST(strftime('%m', {$col}) AS INTEGER)",
            'OCI8', 'Firebird' => "EXTRACT(MONTH FROM {$col})",
            default            => "MONTH({$col})",
        };
    }

    private function nombreMes(string $col): string
    {
        if (in_array($this->motor(), ['SQLite3', 'Firebird'], true)) {
            // SQLite y Firebird no tienen nombres de mes: los mismos que MONTHNAME() de MySQL.
            $meses = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
                'August', 'September', 'October', 'November', 'December'];
            $casos = '';
            foreach ($meses as $i => $nombre) {
                $casos .= ' WHEN ' . ($i + 1) . " THEN '{$nombre}'";
            }

            return "(CASE {$this->mes($col)}{$casos} END)";
        }

        return match ($this->motor()) {
            'Postgre' => "TO_CHAR({$col}, 'FMMonth')",
            // En inglés sin importar el idioma de la sesión, como MONTHNAME().
            'OCI8'    => "TO_CHAR({$col}, 'FMMonth', 'NLS_DATE_LANGUAGE=ENGLISH')",
            'SQLSRV'  => "FORMAT({$col}, 'MMMM', 'en-US')",
            default   => "MONTHNAME({$col})",
        };
    }

    private function etiquetaMes(string $col): string
    {
        return "CONCAT({$this->nombreMes($col)}, '/', {$this->anio($col)})";
    }

    /**
     * La consulta etiqueta los meses en inglés en los tres motores ("June/2004")
     * porque MONTHNAME() y TO_CHAR() dependen de la configuración del servidor.
     * Aquí se traducen al idioma de la interfaz ("Junio/2004" con locale es).
     *
     * @param list<array<string, mixed>> $filas
     *
     * @return list<array<string, mixed>>
     */
    private function mesesEnIdioma(array $filas): array
    {
        $locale  = service('request')->getLocale() ?: config('App')->defaultLocale;
        $formato = new \IntlDateFormatter($locale, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', \IntlDateFormatter::GREGORIAN, 'LLLL');
        $cache   = [];

        foreach ($filas as $i => $fila) {
            $etiqueta = (string) ($fila['Mes'] ?? '');
            if ($etiqueta === '' || ! str_contains($etiqueta, '/')) {
                continue;
            }
            if (! isset($cache[$etiqueta])) {
                [$nombre, $anio] = explode('/', $etiqueta, 2);
                $fecha            = \DateTimeImmutable::createFromFormat('!F Y', trim($nombre) . ' ' . trim($anio), new \DateTimeZone('UTC'));
                $mes              = $fecha !== false ? (string) $formato->format($fecha) : '';
                $cache[$etiqueta] = $mes !== ''
                    ? mb_strtoupper(mb_substr($mes, 0, 1)) . mb_substr($mes, 1) . '/' . trim($anio)
                    : $etiqueta;
            }
            $filas[$i]['Mes'] = $cache[$etiqueta];
        }

        return $filas;
    }

    private function mesesAntes(string $expr, int $meses): string
    {
        return match ($this->motor()) {
            'Postgre'  => "({$expr} - INTERVAL '{$meses} months')",
            // date(x, '-3 months') sobre el 31 de mayo da 3 de marzo; MySQL y
            // PostgreSQL dan el último día del mes (28 de febrero). Se recorta igual.
            'SQLite3'  => "MIN(date({$expr}, 'start of month', '-{$meses} months', '+' || (CAST(strftime('%d', {$expr}) AS INTEGER) - 1) || ' days'), "
                . "date({$expr}, 'start of month', '-" . ($meses - 1) . " months', '-1 day'))",
            // ADD_MONTHS y DATEADD recortan al fin de mes, como MySQL y PostgreSQL.
            'OCI8'     => "ADD_MONTHS({$expr}, -{$meses})",
            'Firebird' => "DATEADD(-{$meses} MONTH TO {$expr})",
            'SQLSRV'   => "DATEADD(MONTH, -{$meses}, {$expr})",
            default    => "DATE_SUB({$expr}, INTERVAL {$meses} MONTH)",
        };
    }

    /**
     * Obtiene el total de ventas mensuales de los últimos 12 meses registrados.
     */
    public function ventasultimos12meses(): array
    {
        $sql = "SELECT
                {$this->etiquetaMes('o.`orderDate`')} AS `Mes`,
                SUM(od.`priceEach` * od.`quantityOrdered`) AS `Total`
            FROM orders o
            JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
            WHERE o.status <> 'Cancelled'
            GROUP BY {$this->anio('o.`orderDate`')}, {$this->mes('o.`orderDate`')}, {$this->nombreMes('o.`orderDate`')}
            ORDER BY MAX(o.`orderDate`) DESC
            LIMIT 12";
        return $this->mesesEnIdioma(getCachedData($sql));
    }

    /**
     * Calcula el estado de cuenta y saldos pendientes por cliente.
     */
    public function estadosDeCuenta(): array
    {
        $sql = "WITH `Compras` AS (
                    SELECT
                        c.`customerNumber`,
                        c.`customerName`,
                        COALESCE(ROUND(SUM(od.`priceEach` * od.`quantityOrdered`), 2), 0) AS `Comprado`,
                        COALESCE(c.`creditLimit`, 0) AS `creditLimit`
                    FROM customers c
                    LEFT JOIN orders o ON o.`customerNumber` = c.`customerNumber`
                        AND o.status <> 'Cancelled'
                    LEFT JOIN orderdetails od ON od.`orderNumber` = o.`orderNumber`
                    GROUP BY c.`customerNumber`, c.`customerName`, c.`creditLimit`
                ),
                `Pagos` AS (
                    SELECT
                        `customerNumber`,
                        COALESCE(ROUND(SUM(amount), 2), 0) AS `Pagado`
                    FROM payments
                    GROUP BY `customerNumber`
                ),
                `Deudas` AS (
                    SELECT
                        c.`customerNumber`,
                        c.`customerName`,
                        c.`Comprado`,
                        COALESCE(p.`Pagado`, 0) AS `Pagado`,
                        ROUND(c.`Comprado` - COALESCE(p.`Pagado`, 0), 2) AS `Deuda`,
                        c.`creditLimit` AS `LimiteDeCredito`
                    FROM `Compras` c
                    LEFT JOIN `Pagos` p ON c.`customerNumber` = p.`customerNumber`
                )
                SELECT *
                FROM `Deudas`
                WHERE `Deuda` <> 0
                ORDER BY `Deuda` DESC;";
        return getCachedData($sql, [], 'estadosdecuenta');
    }

    /**
     * Desglosa las ventas por línea de producto en los últimos 12 meses.
     *
     * La CTE solo calcula desde qué día empiezan los 12 meses. No la unas con
     * JOIN a las ventas: SQLite la volvía a calcular por cada renglón.
     */
    public function ventasPorLinea(): array
    {
        $sql = "WITH `Last12Months` AS (
                    SELECT MIN(o.`orderDate`) AS `Desde`
                    FROM orders o
                    GROUP BY {$this->anio('o.`orderDate`')}, {$this->mes('o.`orderDate`')}
                    ORDER BY MAX(o.`orderDate`) DESC
                    LIMIT 12
                )
                SELECT 
                    p.`productLine`, 
                    {$this->etiquetaMes('o.`orderDate`')} AS `Mes`, 
                    SUM(od.`priceEach` * od.`quantityOrdered`) AS `Total`
                FROM orders o
                JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
                JOIN products p ON p.`productCode` = od.`productCode`
                WHERE o.status <> 'Cancelled'
                AND o.`orderDate` >= (SELECT MIN(`Desde`) FROM `Last12Months`)
                GROUP BY p.`productLine`, {$this->anio('o.`orderDate`')}, {$this->mes('o.`orderDate`')}, {$this->nombreMes('o.`orderDate`')}
                ORDER BY p.`productLine` ASC, {$this->anio('o.`orderDate`')} DESC, {$this->mes('o.`orderDate`')} DESC;";
        return $this->mesesEnIdioma(getCachedData($sql));
    }

    /**
     * Obtiene los 10 mejores vendedores por ventas en el último trimestre registrado.
     */
    public function empleadosConMasVentasEnElUltimoTrimestre(): array
    {
        $sql = "WITH `VentasPorVendedor` AS (
                    SELECT 
                        c.`salesRepEmployeeNumber` AS `employeeNumber`, 
                        SUM(od.`priceEach` * od.`quantityOrdered`) AS `TotalVentasTrimestre`
                    FROM customers c
                    JOIN orders ord ON c.`customerNumber` = ord.`customerNumber`
                    JOIN orderdetails od ON ord.`orderNumber` = od.`orderNumber`
                    WHERE ord.status <> 'Cancelled'
                    AND ord.`orderDate` >= {$this->mesesAntes('(SELECT MAX(`orderDate`) FROM orders)', 3)}
                    GROUP BY c.`salesRepEmployeeNumber`
                )
                SELECT 
                    e.`employeeNumber`, 
                    CONCAT(e.`lastName`, ', ', e.`firstName`) AS `Empleado`, 
                    o.city AS `Oficina`, 
                    v.`TotalVentasTrimestre`
                FROM employees e
                JOIN offices o ON e.`officeCode` = o.`officeCode`
                JOIN `VentasPorVendedor` v ON e.`employeeNumber` = v.`employeeNumber`
                ORDER BY v.`TotalVentasTrimestre` DESC
                LIMIT 10;";
        return getCachedData($sql);
    }

    /**
     * Identifica los productos con menor volumen de venta en los últimos 6 meses.
     */
    public function productosConMenorRotacion(): array
    {
        $sql = "WITH `VentasRecientes` AS (
                    SELECT 
                        od.`productCode`, 
                        SUM(od.`quantityOrdered`) AS `TotalVendido`
                    FROM orderdetails od
                    JOIN orders o ON od.`orderNumber` = o.`orderNumber`
                    WHERE o.status <> 'Cancelled'
                    AND o.`orderDate` >= {$this->mesesAntes('(SELECT MAX(`orderDate`) FROM orders)', 6)}
                    GROUP BY od.`productCode`
                )
                SELECT 
                    p.`productCode`, 
                    p.`productName`, 
                    p.`quantityInStock`, 
                    p.`productLine`,
                    COALESCE(vr.`TotalVendido`, 0) AS `TotalVendidoUltimos6Meses`
                FROM products p
                LEFT JOIN `VentasRecientes` vr ON p.`productCode` = vr.`productCode`
                ORDER BY `TotalVendidoUltimos6Meses` ASC, p.`quantityInStock` DESC
                LIMIT 10;";
        return getCachedData($sql);
    }

    /**
     * Calcula el margen bruto y porcentaje de beneficio por línea de producto.
     */
    public function margenDeGananciaPorLinea(): array
    {
        $sql = "SELECT
                    p.`productLine`,
                    SUM(od.`quantityOrdered` * (od.`priceEach` - p.`buyPrice`)) AS `MargenTotal`,
                    COALESCE(ROUND(
                        (SUM(od.`quantityOrdered` * (od.`priceEach` - p.`buyPrice`)) / 
                        NULLIF(SUM(od.`quantityOrdered` * od.`priceEach`), 0)) * 100,
                    2), 0) AS `PorcentajeMargen`
                FROM orderdetails od
                JOIN orders o ON od.`orderNumber` = o.`orderNumber`
                JOIN products p ON od.`productCode` = p.`productCode`
                WHERE o.status <> 'Cancelled'
                AND o.`orderDate` >= {$this->mesesAntes('(SELECT MAX(`orderDate`) FROM orders)', 6)}
                GROUP BY p.`productLine`
                ORDER BY `MargenTotal` DESC;";
        return getCachedData($sql);
    }

    /**
     * Métrica atómica unificada para las tarjetas principales del Dashboard.
     */
    public function datosAtomicosDashboard(): array
    {
        $sql = "SELECT
                -- 1. Total de Ventas del Último Semestre
                (
                    SELECT COALESCE(ROUND(SUM(od.`priceEach` * od.`quantityOrdered`), 2), 0)
                    FROM orders o
                    JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
                    WHERE o.status <> 'Cancelled'
                    AND o.`orderDate` >= {$this->mesesAntes('(SELECT MAX(`orderDate`) FROM orders)', 6)}
                ) AS `VentasUltimoSemestre`,

                -- 2. Órdenes Enviadas en el Último Semestre
                (
                    SELECT COUNT(`orderNumber`)
                    FROM orders o
                    WHERE o.status = 'Shipped'
                    AND o.`shippedDate` IS NOT NULL
                    AND o.`shippedDate` >= {$this->mesesAntes('(SELECT MAX(`shippedDate`) FROM orders)', 6)}
                ) AS `OrdenesEnviadasSemestre`,

                -- 3. Valor Promedio de la Orden
                (
                    SELECT COALESCE(ROUND(AVG(`TotalVentas`), 2), 0)
                    FROM (
                        SELECT o.`orderNumber`, SUM(od.`priceEach` * od.`quantityOrdered`) AS `TotalVentas`
                        FROM orders o
                        JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
                        WHERE o.status <> 'Cancelled'
                        AND o.`orderDate` >= {$this->mesesAntes('(SELECT MAX(`orderDate`) FROM orders)', 6)}
                        GROUP BY o.`orderNumber`
                    ) AS `VentasPorOrden`
                ) AS `ValorPromedioOrdenSemestral`,

                -- 4. Margen Promedio de Beneficio
                (
                    SELECT COALESCE(ROUND(
                        (SUM(od.`quantityOrdered` * (od.`priceEach` - p.`buyPrice`)) / 
                        NULLIF(SUM(od.`quantityOrdered` * od.`priceEach`), 0)) * 100,
                    2), 0)
                    FROM orderdetails od
                    JOIN orders o ON od.`orderNumber` = o.`orderNumber`
                    JOIN products p ON od.`productCode` = p.`productCode`
                    WHERE o.status <> 'Cancelled'
                    AND o.`orderDate` >= {$this->mesesAntes('(SELECT MAX(`orderDate`) FROM orders)', 6)}
                ) AS `MargenPromedioSemestral`;";
        return getCachedData($sql);
    }

    /**
     * Distribución geográfica de ventas totales agrupadas por país del cliente.
     */
    public function ventasPorPais(): array
    {
        $sql = "SELECT 
                    TRIM(c.country) AS `Pais`, 
                    SUM(od.`quantityOrdered` * od.`priceEach`) AS `Total`
                FROM customers c
                JOIN orders o ON c.`customerNumber` = o.`customerNumber`
                JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
                WHERE o.status <> 'Cancelled'
                GROUP BY TRIM(c.country)
                ORDER BY `Total` DESC;";
        return getCachedData($sql, [], 'ventaspais');
    }

    /**
     * Historial de órdenes de un cliente específico (no cacheado para tiempo real).
     */
    public function ventasDelCliente(int $customerNumber): array
    {
        $sql = "SELECT 
                    o.`orderNumber`,
                    o.`orderDate`,
                    o.status,
                    SUM(od.`quantityOrdered` * od.`priceEach`) AS `TotalVenta`
                FROM orders o
                JOIN orderdetails od ON o.`orderNumber` = od.`orderNumber`
                WHERE o.`customerNumber` = ?
                GROUP BY o.`orderNumber`, o.`orderDate`, o.status
                ORDER BY o.`orderDate` DESC
                LIMIT 50;";
        return $this->db->query(portableSql($sql), [$customerNumber])->getResultArray();
    }
}