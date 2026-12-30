<?php

namespace App\Controllers\Tienda;

use Ragnos\Controllers\BaseController;
use Ragnos\Controllers\RSimpleLevelReport;

class Reportes extends BaseController
{

    public function reporte_avanzado()
    {
        // Instanciamos el controlador de Pagos para obtener su configuración
        $pagosController = new Pagos();

        return $pagosController->genericAdvancedReport();
    }

    function ventaspormes()
    {
        $this->checkLogin();
        releaseSession(); // un reporte lento no detiene las otras pestañas del usuario
        //cargar el helper utiles
        helper('Ragnos\Helpers\ragnos_helper');
        $model = new \App\Models\Dashboard();
        $datos = $model->ventasultimos12meses();
        //recorremos los datos y formateamos como moneda el Total
        foreach ($datos as $key => $value) {
            $datos[$key]['Total'] = moneyFormat($value['Total']);
        }
        $reporte = new RSimpleLevelReport();
        $reporte->setShowTotals(true);
        $reporte->quickSetup(lang('Demo.rep_sales_by_month'), $datos, ['Mes' => lang('Demo.rc_month'), 'Total' => lang('Demo.rc_total')]);
        $contenido = $reporte->render();
        return view('admin/reporte_view', ['contenido' => $contenido]);
    }

    function estadosdecuenta()
    {
        $this->checkLogin();
        releaseSession(); // un reporte lento no detiene las otras pestañas del usuario
        helper('Ragnos\Helpers\ragnos_helper');
        $model = new \App\Models\Dashboard();
        $datos = $model->estadosDeCuenta();

        foreach ($datos as $key => $value) {
            $datos[$key]['Comprado']        = moneyFormat($value['Comprado']);
            $datos[$key]['Pagado']          = moneyFormat($value['Pagado']);
            $datos[$key]['Deuda']           = moneyFormat($value['Deuda']);
            $datos[$key]['LimiteDeCredito'] = moneyFormat($value['LimiteDeCredito']);
        }

        $reporte = new RSimpleLevelReport();
        $reporte->setShowTotals(true);
        $reporte->quickSetup(lang('Demo.rep_account_statements'), $datos, [
            'customerNumber' => lang('Demo.rc_customer_number'),
            'customerName'   => lang('Demo.rc_customer_name'),
            'Comprado'       => lang('Demo.rc_bought'),
            'Pagado'         => lang('Demo.rc_paid'),
            'Deuda'          => lang('Demo.rc_debt'),
            'LimiteDeCredito' => lang('Demo.rc_credit_limit'),
        ]);
        $contenido = $reporte->render();
        return view('admin/reporte_view', ['contenido' => $contenido]);
    }

    function ventasporlinea()
    {
        $this->checkLogin();
        releaseSession(); // un reporte lento no detiene las otras pestañas del usuario
        helper('Ragnos\Helpers\ragnos_helper');
        $model = new \App\Models\Dashboard();
        $datos = $model->ventasPorLinea();

        // Ordenar por productLine para el agrupamiento
        usort($datos, function ($a, $b) {
            return strcmp($a['productLine'], $b['productLine']);
        });

        foreach ($datos as $key => $value) {
            $datos[$key]['Total'] = moneyFormat($value['Total']);
        }

        $reporte = new RSimpleLevelReport();
        $reporte->setShowTotals(true);
        $reporte->quickSetup(lang('Demo.rep_sales_by_line'), $datos, ['Mes' => lang('Demo.rc_month'), 'Total' => lang('Demo.rc_total')], ['productLine' => ['label' => lang('Demo.rc_line')]]);
        $contenido = $reporte->render();
        return view('admin/reporte_view', ['contenido' => $contenido]);
    }

    function mejoresempleados()
    {
        $this->checkLogin();
        releaseSession(); // un reporte lento no detiene las otras pestañas del usuario
        helper('Ragnos\Helpers\ragnos_helper');
        $model = new \App\Models\Dashboard();
        $datos = $model->empleadosConMasVentasEnElUltimoTrimestre();

        // Ordenar por Oficina para el agrupamiento
        usort($datos, function ($a, $b) {
            return strcmp($a['Oficina'], $b['Oficina']);
        });

        foreach ($datos as $key => $value) {
            $datos[$key]['TotalVentasTrimestre'] = moneyFormat($value['TotalVentasTrimestre']);
        }

        $reporte = new RSimpleLevelReport();
        $reporte->setShowTotals(true);
        $reporte->quickSetup(lang('Demo.rep_top_employees'), $datos, [
            'employeeNumber'       => lang('Demo.rc_employee_number'),
            'Empleado'             => lang('Demo.rc_employee'),
            'TotalVentasTrimestre' => lang('Demo.rc_quarter_sales'),
        ], ['Oficina' => ['label' => lang('Demo.rc_office')]]);
        $contenido = $reporte->render();
        return view('admin/reporte_view', ['contenido' => $contenido]);
    }

    function menorrotacion()
    {
        $this->checkLogin();
        releaseSession(); // un reporte lento no detiene las otras pestañas del usuario
        helper('Ragnos\Helpers\ragnos_helper');
        $model = new \App\Models\Dashboard();
        $datos = $model->productosConMenorRotacion();

        // Ordenar por productLine para el agrupamiento
        usort($datos, function ($a, $b) {
            return strcmp($a['productLine'], $b['productLine']);
        });

        foreach ($datos as $key => $value) {
            $datos[$key]['TotalVendidoUltimos6Meses'] = integerFormat((int) $value['TotalVendidoUltimos6Meses']);
        }

        $reporte = new RSimpleLevelReport();
        $reporte->setShowTotals(true);
        $reporte->setFieldFormat('TotalVendidoUltimos6Meses', 'integer'); // piezas, no dinero
        $reporte->quickSetup(lang('Demo.rep_slow_movers'), $datos, [
            'productCode'               => lang('Demo.rc_product_code'),
            'productName'               => lang('Demo.rc_product_name'),
            'quantityInStock'           => lang('Demo.rc_stock'),
            'TotalVendidoUltimos6Meses' => lang('Demo.rc_sold_6m'),
        ], ['productLine' => ['label' => lang('Demo.rc_line')]]);
        $contenido = $reporte->render();
        return view('admin/reporte_view', ['contenido' => $contenido]);
    }

    function margenporlinea()
    {
        $this->checkLogin();
        releaseSession(); // un reporte lento no detiene las otras pestañas del usuario
        helper('Ragnos\Helpers\ragnos_helper');
        $model = new \App\Models\Dashboard();
        $datos = $model->margenDeGananciaPorLinea();

        foreach ($datos as $key => $value) {
            $datos[$key]['MargenTotal']      = moneyFormat($value['MargenTotal']);
            $datos[$key]['PorcentajeMargen'] = percentFormat((float) $value['PorcentajeMargen'], 2);
        }

        $reporte = new RSimpleLevelReport();
        $reporte->setShowTotals(true);
        $reporte->quickSetup(lang('Demo.rep_margin_by_line'), $datos, [
            'productLine'      => lang('Demo.rc_product_line'),
            'MargenTotal'      => lang('Demo.rc_total_margin'),
            'PorcentajeMargen' => lang('Demo.rc_margin_pct'),
        ]);
        $contenido = $reporte->render();
        return view('admin/reporte_view', ['contenido' => $contenido]);
    }

    function ventasporpais()
    {
        $this->checkLogin();
        releaseSession(); // un reporte lento no detiene las otras pestañas del usuario
        //cargar el helper utiles
        helper('Ragnos\Helpers\ragnos_helper');
        $model               = new \App\Models\Dashboard();
        $data['mapa_ventas'] = $model->ventasPorPais();
        return view('admin/ventas_por_pais', $data);
    }
}