<?= $this->extend('template/template_lte') ?>

<?php $auth = service('Admin_aut'); ?>

<?= $this->section('content') ?>

<script src="<?= base_url(); ?>/assets/js/echarts/echarts.min.js" type="text/javascript"></script>
<script src="<?= base_url(); ?>/assets/js/echarts/world.js" type="text/javascript"></script>

<link rel="stylesheet" href="<?= base_url(); ?>/assets/css/dashboard.css?v=<?= time(); ?>">

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="mb-1 fw-bold text-body animate__animated animate__fadeInDown"><?= lang('Admin.menu_administration') ?></h3>
        <p class="text-muted small mb-0"><?= lang('Demo.dash_subtitle') ?></p>
    </div>
</div>

<div class="row">
    <?php
    if (!empty($datosinfobox) && is_array($datosinfobox)) {
        $datos = $datosinfobox[0];
    } else {
        $datos = [
            'VentasUltimoSemestre'        => '0.00',
            'OrdenesEnviadasSemestre'     => 0,
            'ValorPromedioOrdenSemestral' => '0.00',
            'MargenPromedioSemestral'     => '0.00'
        ];
    }
    // Mismo formato que las tablas: separador de miles según el locale de Ragnos.
    $formatoNumero = static function ($valor, int $decimales = 0): string {
        $fmt = new \NumberFormatter(\Ragnos\Controllers\Ragnos::config()->locale ?? 'es_MX', \NumberFormatter::DECIMAL);
        $fmt->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $decimales);
        $fmt->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimales);

        return (string) $fmt->format((float) $valor);
    };
    ?>

    <div class="row">
        <div class="col-lg-3 col-sm-6 mb-4 animate__animated animate__fadeInUp" style="animation-delay: 0.1s;">
            <div class="custom-info-card">
                <div class="icon-container" style="background-color: #007bff;">
                    <i class="bi bi-currency-dollar"></i>
                </div>
                <div class="text-content">
                    <p><?= lang('Demo.kpi_sales_6m') ?></p>
                    <h3><?= esc(moneyFormat((float) $datos['VentasUltimoSemestre'])) ?></h3>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-sm-6 mb-4 animate__animated animate__fadeInUp" style="animation-delay: 0.2s;">
            <div class="custom-info-card">
                <div class="icon-container" style="background-color: #28a745;">
                    <i class="bi bi-graph-up"></i>
                </div>
                <div class="text-content">
                    <p><?= lang('Demo.kpi_margin_6m') ?></p>
                    <h3><?= esc($formatoNumero($datos['MargenPromedioSemestral'], 2)) ?><sup style="font-size: 1rem">%</sup></h3>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-sm-6 mb-4 animate__animated animate__fadeInUp" style="animation-delay: 0.3s;">
            <div class="custom-info-card">
                <div class="icon-container" style="background-color: #3f51b5;">
                    <i class="bi bi-bag-check"></i>
                </div>
                <div class="text-content">
                    <p><?= lang('Demo.kpi_avg_order') ?></p>
                    <h3><?= esc(moneyFormat((float) $datos['ValorPromedioOrdenSemestral'])) ?></h3>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-sm-6 mb-4 animate__animated animate__fadeInUp" style="animation-delay: 0.4s;">
            <div class="custom-info-card">
                <div class="icon-container" style="background-color: #6c757d;">
                    <i class="bi bi-truck"></i>
                </div>
                <div class="text-content">
                    <p><?= lang('Demo.kpi_shipped_6m') ?></p>
                    <h3><?= esc($formatoNumero($datos['OrdenesEnviadasSemestre'])) ?></h3>
                </div>
            </div>
        </div>

    </div>
</div>


<div class="row">
    <div class="col-lg-5 animate__animated animate__fadeInLeft" style="animation-delay: 0.6s;">
        <div class="card card-success card-outline mb-4">
            <div class="card-header border-0 d-flex justify-content-between align-items-center">
                <h3 class="card-title"><?= lang('Demo.sales') ?></h3>
                <div class="card-tools ms-auto">
                    <a role="button" tabindex="0" data-ragnos-key
                        class="link-primary link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover me-2"
                        id="btnVerReporteDeVentas"><?= lang('Demo.view_report') ?></a>
                    <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="position-relative mb-4">
                    <div id="chartventas"></div>
                </div>
            </div>
        </div> <!-- /.card -->

        <div class="card card-info card-outline mb-4 animate__animated animate__fadeInLeft"
            style="animation-delay: 0.7s;">
            <div class="card-header border-0 d-flex justify-content-between align-items-center">
                <h3 class="card-title"><?= lang('Demo.sales_by_line') ?></h3>
                <div class="card-tools ms-auto">
                    <a href="<?= site_url('tienda/reportes/ventasporlinea') ?>"
                        class="link-primary link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover me-2"><?= lang('Demo.view_report') ?></a>
                    <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="position-relative mb-4">
                    <div id="chartventasporlinea"></div>
                </div>
            </div>
        </div> <!-- /.card -->

        <div class="card card-success card-outline mb-4 animate__animated animate__fadeInLeft"
            style="animation-delay: 0.8s;">
            <div class="card-header border-0 d-flex justify-content-between align-items-center">
                <h3 class="card-title"><?= lang('Demo.top_employees_3m') ?></h3>
                <div class="card-tools ms-auto">
                    <a href="<?= site_url('tienda/reportes/mejoresempleados') ?>"
                        class="link-primary link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover me-2"><?= lang('Demo.view_report') ?></a>
                    <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="position-relative mb-4">
                    <table class="table table-hover table-borderless table-striped table-vcenter table-sm"
                        id="tableEmpleadosMasVentas">
                        <thead>
                            <tr>
                                <th><?= lang('Demo.employee_number') ?></th>
                                <th><?= lang('Demo.employee') ?></th>
                                <th><?= lang('Demo.office') ?></th>
                                <th><?= lang('Demo.sales') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($empleadosConMasVentasEnElUltimoTrimestre as $empleado): ?>
                                <tr>
                                    <td> <span class="btn-link ligaempleado" role="link" tabindex="0" data-ragnos-key>
                                            <?= esc($empleado['employeeNumber']) ?>
                                        </span>
                                    </td>
                                    <td><?= esc($empleado['Empleado']) ?></td>
                                    <td><?= esc($empleado['Oficina']) ?></td>
                                    <td class="text-success">
                                        <?= moneyFormat($empleado['TotalVentasTrimestre']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div id="chartEmpleadosRanking" style="height: 300px;"></div>

                    <script>
                        onReady(() => {
                            document.querySelectorAll('.ligaempleado').forEach((link) => link.addEventListener('click', () => {
                                const empleado = link.textContent.trim();
                                redirectByPost('<?= site_url('/tienda/empleados') ?>', {
                                    sSearch: empleado
                                }, false);
                            }));
                        });
                    </script>

                </div>
            </div>
        </div>

        <div class="card card-primary card-outline mb-4 animate__animated animate__fadeInLeft"
            style="animation-delay: 0.9s;">
            <div class="card-header border-0 d-flex justify-content-between align-items-center">
                <h3 class="card-title"><?= lang('Demo.margin_by_line_6m') ?></h3>
                <div class="card-tools ms-auto">
                    <a href="<?= site_url('tienda/reportes/margenporlinea') ?>"
                        class="link-primary link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover me-2"><?= lang('Demo.view_report') ?></a>
                    <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <table class="table table-hover table-borderless table-striped table-vcenter table-sm"
                    id="tableMargenPorLinea">
                    <thead>
                        <tr>
                            <th><?= lang('Demo.line') ?></th>
                            <th><?= lang('Demo.total_margin') ?></th>
                            <th><?= lang('Demo.margin_pct') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($margenDeGananciaPorLinea as $linea): ?>
                            <tr>
                                <td>
                                    <span class="btn-link ligalinea" role="link" tabindex="0" data-ragnos-key><?= esc($linea['productLine']) ?></span>
                                </td>
                                <td class="text-success"><?= moneyFormat($linea['MargenTotal']) ?></td>
                                <td class="text-success"> <?= percentFormat((float) $linea['PorcentajeMargen'], 2) ?> </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <hr>
                <div id="chartMargenDona" style="height: 400px;"></div>

                <script>
                    onReady(() => {
                        document.querySelectorAll('.ligalinea').forEach((link) => link.addEventListener('click', () => {
                            const linea = link.textContent.trim();
                            redirectByPost('<?= site_url('/tienda/lineas') ?>', { sSearch: linea }, false);
                        }));
                    });
                </script>
            </div>
        </div>

    </div> <!-- /.col-md-5 -->


    <div class="col-lg-7 animate__animated animate__fadeInRight" style="animation-delay: 0.6s;">
        <div class="card card-warning card-outline mb-4">
            <div class="card-header border-0 d-flex justify-content-between align-items-center">
                <h3 class="card-title"><?= lang('Demo.account_statements') ?></h3>
                <div class="card-tools ms-auto d-flex align-items-center">
                    <span class="badge rounded-pill text-bg-info me-2"><?= lang('Demo.customers_with_debt') ?></span>
                    <a href="<?= site_url('tienda/reportes/estadosdecuenta') ?>"
                        class="link-primary link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover me-2"><?= lang('Demo.view_report') ?></a>
                    <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-borderless table-striped table-vcenter table-sm"
                        id="tableclientescondeuda">
                        <thead>
                            <tr>
                                <th><?= lang('Demo.customer') ?></th>
                                <th><?= lang('Demo.bought') ?></th>
                                <th><?= lang('Demo.paid') ?></th>
                                <th><?= lang('Demo.debt') ?></th>
                                <th><?= lang('Demo.credit_limit_col') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($estadosDeCuenta as $item): ?>
                                <tr>
                                    <td data-customerNumber="<?= esc($item['customerNumber'], 'attr') ?>">
                                        <span class="btn-link ligacliente" role="link" tabindex="0" data-ragnos-key>
                                            <?= esc($item['customerName']) ?>
                                        </span>
                                    </td>
                                    <td class="text-success"><?= moneyFormat($item['Comprado']) ?></td>
                                    <td class="text-primary"><?= moneyFormat($item['Pagado']) ?></td>
                                    <td class="text-danger"><?= moneyFormat($item['Deuda']) ?></td>
                                    <td>
                                        <?= moneyFormat($item['LimiteDeCredito']) ?>
                                        <?php if ($item['Deuda'] > $item['LimiteDeCredito']): ?>
                                            <span class="badge rounded-pill text-bg-warning"><?= lang('Demo.overdraft') ?></span>
                                        <?php elseif ($item['Deuda'] < 0): ?>
                                            <span class="badge rounded-pill text-bg-success"><?= lang('Demo.credit_balance') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div id="chartParetoDeuda" style="height: 400px;"></div>
                <script>
                    onReady(() => {
                        document.querySelectorAll('.ligacliente').forEach((link) => link.addEventListener('click', () => {
                            const cliente = link.textContent.trim();
                            redirectByPost('<?= site_url('/tienda/clientes') ?>', { sSearch: cliente }, false);
                        }));
                    });
                </script>

            </div>
        </div> <!-- /.card -->

        <div class="card card-warning card-outline mb-4 animate__animated animate__fadeInRight"
            style="animation-delay: 0.7s;">
            <div class="card-header border-0 d-flex justify-content-between align-items-center">
                <h3 class="card-title"><?= lang('Demo.slow_movers_6m') ?></h3>
                <div class="card-tools ms-auto">
                    <a href="<?= site_url('tienda/reportes/menorrotacion') ?>"
                        class="link-primary link-offset-2 link-underline-opacity-25 link-underline-opacity-100-hover me-2"><?= lang('Demo.view_report') ?></a>
                    <button type="button" class="btn btn-tool" data-lte-toggle="card-collapse">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-borderless table-striped table-vcenter table-sm"
                        id="tableProductosMenorRotacion">
                        <thead>
                            <tr>
                                <th><?= lang('Demo.code') ?></th>
                                <th><?= lang('Demo.product') ?></th>
                                <th><?= lang('Demo.line') ?></th>
                                <th><?= lang('Demo.quantity_in_stock') ?></th>
                                <th><?= lang('Demo.sales') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($productosConMenorRotacion as $producto): ?>
                                <tr>
                                    <td>
                                        <span class="btn-link ligaproducto" role="link" tabindex="0" data-ragnos-key><?= esc($producto['productCode']) ?></span>
                                    </td>
                                    <td><?= esc($producto['productName']) ?></td>
                                    <td><?= esc($producto['productLine']) ?></td>
                                    <td><?= esc($producto['quantityInStock']) ?></td>
                                    <td class="text-danger">
                                        <?= moneyFormat($producto['TotalVendidoUltimos6Meses']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <script>
                    onReady(() => {
                        document.querySelectorAll('.ligaproducto').forEach((link) => link.addEventListener('click', () => {
                            const codigo = link.textContent.trim();
                            redirectByPost('<?= site_url('/tienda/productos') ?>', { sSearch: codigo }, false);
                        }));
                    });
                </script>

                <div id="chartInventarioMuerto" style="height: 350px;"></div>

            </div>
        </div>

    </div> <!-- /.col-md-7 -->
</div> <!--end::Row-->

<script>
    document.addEventListener("DOMContentLoaded", function () {
        // --- 1. CONFIGURACIÓN GENERAL Y UTILIDADES ---

        // Ejecutar funciones de tablas existentes (Totales y limpieza)
        onReady(() => {
            ponTotalesEnTabla('#tableclientescondeuda');
            quitaTotaldeColumna('#tableclientescondeuda', [1, 2, 4]);

            ponTotalesEnTabla('#tableEmpleadosMasVentas');
            quitaTotaldeColumna('#tableEmpleadosMasVentas', [1, 2]);
            ponTotalesEnTabla('#tableProductosMenorRotacion');
            quitaTotaldeColumna('#tableProductosMenorRotacion', [1, 2]);
            ponTotalesEnTabla('#tableMargenPorLinea');
            quitaTotaldeColumna('#tableMargenPorLinea', 2);
        });

        // Textos de la interfaz en el idioma activo
        const L = <?= json_encode([
            'chart_sales_12m' => lang('Demo.chart_sales_12m'),
            'sales_by_line_month' => lang('Demo.sales_by_line_month'),
            'margin_contribution' => lang('Demo.margin_contribution'),
            'margin' => lang('Demo.margin'),
            'sales_quarter' => lang('Demo.sales_quarter'),
            'inventory_matrix' => lang('Demo.inventory_matrix'),
            'stock_vs_sales' => lang('Demo.stock_vs_sales'),
            'stock' => lang('Demo.stock'),
            'units_abbr' => lang('Demo.units_abbr'),
            'sales_usd' => lang('Demo.sales_usd'),
            'current_stock' => lang('Demo.current_stock'),
            'critical_zone' => lang('Demo.critical_zone'),
            'pareto_title' => lang('Demo.pareto_title'),
            'pareto_sub' => lang('Demo.pareto_sub'),
            'accumulated' => lang('Demo.accumulated'),
            'of_total' => lang('Demo.of_total'),
            'cum_pct' => lang('Demo.cum_pct'),
            'cum_pct_short' => lang('Demo.cum_pct_short'),
            'cutoff_80' => lang('Demo.cutoff_80'),
            'impact_80' => lang('Demo.impact_80'),
            'save' => lang('Demo.save'),
            'print' => lang('Demo.print'),
            'accept' => lang('Demo.accept'),
            'sales' => lang('Demo.sales'),
            'debt' => lang('Demo.debt'),
            'line' => lang('Demo.line'),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

        // Obtención de datos desde PHP
        let ventasultimos12meses = <?= json_encode($ventasultimos12meses, JSON_HEX_TAG) ?>;
        // Invertimos para que sea cronológico (Ene -> Dic)
        let meses = ventasultimos12meses.map(item => item.Mes).reverse();
        let datosVentasTotales = ventasultimos12meses.map(item => item.Total).reverse();

        let ventasporlinea = <?= json_encode($ventasporlinea, JSON_HEX_TAG) ?>;

        <?php use Ragnos\Controllers\Ragnos; ?>
        let currency = '<?= Ragnos::config()->currency ?? 'USD' ?>';

        // Procesamiento de datos para Ventas por Línea
        let lineasMap = ventasporlinea.reduce((acc, item) => {
            if (!acc[item.productLine]) {
                acc[item.productLine] = {
                    name: item.productLine,
                    type: 'line',
                    smooth: true,
                    data: Array(meses.length).fill(0)
                };
            }
            let mesIndex = meses.indexOf(item.Mes);
            if (mesIndex !== -1) {
                acc[item.productLine].data[mesIndex] = parseFloat(item.Total);
            }
            return acc;
        }, {});

        let serieslineas = Object.values(lineasMap);

        // Variables de instancias de gráficos
        let chartVentas, chartLineas, chartMargen, chartEmp, chartInv, chartPareto;

        function initAllCharts() {
            const isDark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
            const theme = isDark ? 'dark' : null;

            // Disponer instancias previas si existen
            [chartVentas, chartLineas, chartMargen, chartEmp, chartInv, chartPareto].forEach(c => {
                if (c && typeof c.dispose === 'function') {
                    c.dispose();
                }
            });

            const commonGrid = {
                left: '3%',
                right: '4%',
                bottom: '3%',
                containLabel: true
            };

            const commonTooltip = {
                trigger: 'axis',
                backgroundColor: isDark ? '#1e293b' : '#ffffff',
                borderColor: isDark ? '#334155' : '#e2e8f0',
                textStyle: { color: isDark ? '#f8fafc' : '#1e293b' },
                formatter: function (params) {
                    let tooltipResult = escapeHtml(params[0].axisValueLabel) + '<br/>';
                    params.forEach(item => {
                        let val = typeof moneyFormat === 'function' ? moneyFormat(item.value, currency) : item.value;
                        tooltipResult += `${item.marker} ${escapeHtml(item.seriesName)}: <b>${val}</b><br/>`;
                    });
                    return tooltipResult;
                }
            };

            // --- GRÁFICA 1: VENTAS ÚLTIMOS 12 MESES ---
            const chartVentasDom = document.getElementById('chartventas');
            if (chartVentasDom) {
                chartVentasDom.style.height = '350px';
                chartVentas = echarts.init(chartVentasDom, theme);
                const optionVentas = {
                    backgroundColor: 'transparent',
                    title: { text: L.chart_sales_12m, textStyle: { fontSize: 13 } },
                    tooltip: commonTooltip,
                    grid: commonGrid,
                    xAxis: {
                        type: 'category',
                        boundaryGap: false,
                        data: meses
                    },
                    yAxis: {
                        type: 'value',
                        axisLabel: {
                            formatter: function (value) {
                                return typeof moneyFormat === 'function' ? moneyFormat(value, currency) : value;
                            }
                        }
                    },
                    series: [{
                        name: L.sales,
                        type: 'line',
                        smooth: true,
                        data: datosVentasTotales,
                        itemStyle: { color: '#3b82f6' },
                        areaStyle: { opacity: 0.12 }
                    }]
                };
                chartVentas.setOption(optionVentas);
                chartVentas.on('click', function (params) {
                    let mes = params.name;
                    let index = params.dataIndex;
                    if (mes) {
                        let ventasPorLineaHTML = serieslineas.map(linea => {
                            let ventas = linea.data[index];
                            return `<tr><td>${escapeHtml(linea.name)}</td><td>${moneyFormat(ventas, currency)}</td></tr>`;
                        }).join('');

                        Swal.fire({
                            title: L.sales_by_line_month.replace('{0}', mes),
                            html: `<table class="table table-hover table-borderless table-striped table-vcenter table-sm">
                                <thead>
                                    <tr>
                                        <th><?= lang('Demo.line') ?></th>
                                        <th><?= lang('Demo.sales') ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${ventasPorLineaHTML}
                                </tbody>
                               </table>`,
                            showCloseButton: true,
                            showConfirmButton: false,
                        });
                    }
                });
            }

            // --- GRÁFICA 2: VENTAS POR LÍNEA ---
            const chartLineasDom = document.getElementById('chartventasporlinea');
            if (chartLineasDom) {
                chartLineasDom.style.height = '350px';
                chartLineas = echarts.init(chartLineasDom, theme);
                const optionLineas = {
                    backgroundColor: 'transparent',
                    title: { text: L.sales_by_line, textStyle: { fontSize: 13 } },
                    tooltip: commonTooltip,
                    legend: {
                        data: serieslineas.map(s => s.name),
                        bottom: 0,
                        textStyle: { color: isDark ? '#cbd5e1' : '#334155' }
                    },
                    grid: { ...commonGrid, bottom: '12%' },
                    xAxis: {
                        type: 'category',
                        boundaryGap: false,
                        data: meses
                    },
                    yAxis: {
                        type: 'value',
                        axisLabel: {
                            formatter: function (value) {
                                return typeof moneyFormat === 'function' ? moneyFormat(value, currency) : value;
                            }
                        }
                    },
                    series: serieslineas
                };
                chartLineas.setOption(optionLineas);
            }

            // --- GRÁFICA 3: DONA DE RENTABILIDAD ---
            const datosMargen = <?= json_encode($margenDeGananciaPorLinea, JSON_HEX_TAG) ?>;
            const chartMargenDom = document.getElementById('chartMargenDona');
            if (chartMargenDom) {
                chartMargen = echarts.init(chartMargenDom, theme);
                const optionMargen = {
                    backgroundColor: 'transparent',
                    title: {
                        text: L.margin_contribution,
                        left: 'center',
                        textStyle: { fontSize: 13 }
                    },
                    tooltip: {
                        trigger: 'item',
                        backgroundColor: isDark ? '#1e293b' : '#ffffff',
                        borderColor: isDark ? '#334155' : '#e2e8f0',
                        textStyle: { color: isDark ? '#f8fafc' : '#1e293b' },
                        formatter: function (params) {
                            let val = typeof moneyFormat === 'function' ? moneyFormat(params.value, currency) : params.value;
                            return `${escapeHtml(params.name)}<br/><b>${val}</b> (${params.percent}%)`;
                        }
                    },
                    series: [
                        {
                            name: L.margin,
                            type: 'pie',
                            radius: ['40%', '70%'],
                            avoidLabelOverlap: false,
                            itemStyle: {
                                borderRadius: 5,
                                borderColor: isDark ? '#1e293b' : '#ffffff',
                                borderWidth: 2
                            },
                            label: {
                                show: false,
                                position: 'center'
                            },
                            emphasis: {
                                label: {
                                    show: true,
                                    fontSize: 15,
                                    fontWeight: 'bold'
                                }
                            },
                            data: datosMargen.map(item => ({
                                value: parseFloat(item.MargenTotal),
                                name: item.productLine
                            }))
                        }
                    ]
                };
                chartMargen.setOption(optionMargen);
                chartMargen.on('click', function (params) {
                    let linea = params.name;
                    if (linea) {
                        redirectByPost('<?= site_url('/tienda/lineas') ?>', { sSearch: linea }, false);
                    }
                });
            }

            // --- GRÁFICA 4: RANKING DE EMPLEADOS ---
            const datosEmpleados = <?= json_encode($empleadosConMasVentasEnElUltimoTrimestre, JSON_HEX_TAG) ?>;
            datosEmpleados.sort((a, b) => parseFloat(a.TotalVentasTrimestre) - parseFloat(b.TotalVentasTrimestre));
            const chartEmpDom = document.getElementById('chartEmpleadosRanking');
            if (chartEmpDom) {
                chartEmp = echarts.init(chartEmpDom, theme);
                const optionEmp = {
                    backgroundColor: 'transparent',
                    title: { text: '' },
                    tooltip: {
                        trigger: 'axis',
                        axisPointer: { type: 'shadow' },
                        backgroundColor: isDark ? '#1e293b' : '#ffffff',
                        borderColor: isDark ? '#334155' : '#e2e8f0',
                        textStyle: { color: isDark ? '#f8fafc' : '#1e293b' }
                    },
                    grid: {
                        left: '3%',
                        right: '6%',
                        bottom: '3%',
                        containLabel: true
                    },
                    xAxis: {
                        type: 'value',
                        boundaryGap: [0, 0.01],
                        axisLabel: {
                            formatter: function (val) {
                                return val >= 1000 ? (val / 1000) + 'k' : val;
                            }
                        }
                    },
                    yAxis: {
                        type: 'category',
                        data: datosEmpleados.map(item => item.Empleado)
                    },
                    series: [
                        {
                            name: L.sales_quarter,
                            type: 'bar',
                            data: datosEmpleados.map(item => parseFloat(item.TotalVentasTrimestre)),
                            itemStyle: {
                                color: function (params) {
                                    var numItems = datosEmpleados.length;
                                    if (params.dataIndex === numItems - 1) {
                                        return '#22c55e';
                                    }
                                    return '#06b6d4';
                                },
                                borderRadius: [0, 4, 4, 0]
                            },
                            label: {
                                show: true,
                                position: 'right',
                                formatter: function (params) {
                                    return typeof moneyFormat === 'function' ? moneyFormat(params.value, currency) : params.value;
                                },
                                fontSize: 10,
                                color: isDark ? '#cbd5e1' : '#475569'
                            }
                        }
                    ]
                };
                chartEmp.setOption(optionEmp);
                chartEmp.on('click', function (params) {
                    let empleado = params.name;
                    if (empleado) {
                        redirectByPost('<?= site_url('/tienda/empleados') ?>', { sSearch: empleado }, false);
                    }
                });
            }

            // --- GRÁFICA 5: MATRIZ DE INVENTARIO (SCATTER) ---
            const datosInventario = <?= json_encode($productosConMenorRotacion, JSON_HEX_TAG) ?>;
            const chartInvDom = document.getElementById('chartInventarioMuerto');
            if (chartInvDom) {
                chartInv = echarts.init(chartInvDom, theme);
                const optionInv = {
                    backgroundColor: 'transparent',
                    title: {
                        text: L.inventory_matrix,
                        subtext: L.stock_vs_sales,
                        left: 'center',
                        top: 0,
                        textStyle: { fontSize: 13 },
                        subtextStyle: { fontSize: 11, color: isDark ? '#94a3b8' : '#64748b' }
                    },
                    tooltip: {
                        backgroundColor: isDark ? '#1e293b' : '#ffffff',
                        borderColor: isDark ? '#334155' : '#e2e8f0',
                        textStyle: { color: isDark ? '#f8fafc' : '#1e293b' },
                        formatter: function (params) {
                            return `<b>${escapeHtml(params.data[2])}</b><br/>` +
                                `${L.stock}: <b>${params.data[1]}</b> ${L.units_abbr}<br/>` +
                                `${L.sales}: <b>${typeof moneyFormat === 'function' ? moneyFormat(params.data[0], currency) : '$' + params.data[0]}</b>`;
                        }
                    },
                    grid: {
                        left: '4%',
                        right: '8%',
                        top: '18%',
                        bottom: '12%',
                        containLabel: true
                    },
                    xAxis: {
                        name: L.sales_usd,
                        nameLocation: 'middle',
                        nameGap: 26,
                        type: 'value',
                        splitLine: { show: true, lineStyle: { type: 'dashed', opacity: 0.15 } },
                        axisLabel: {
                            formatter: function (val) {
                                return val >= 1000 ? (val / 1000).toFixed(0) + 'k' : val;
                            }
                        }
                    },
                    yAxis: {
                        name: L.current_stock,
                        nameLocation: 'end',
                        type: 'value',
                        splitLine: { show: true, lineStyle: { type: 'dashed', opacity: 0.15 } }
                    },
                    series: [{
                        type: 'scatter',
                        symbolSize: 14,
                        itemStyle: {
                            color: function (params) {
                                if (params.data[1] > 5000 && params.data[0] < 500) return '#ef4444';
                                return '#3b82f6';
                            },
                            opacity: 0.8
                        },
                        data: datosInventario.map(item => [
                            parseInt(item.TotalVendidoUltimos6Meses),
                            parseInt(item.quantityInStock),
                            item.productName
                        ]),
                        markArea: {
                            silent: true,
                            itemStyle: {
                                color: 'rgba(239, 68, 68, 0.12)'
                            },
                            label: {
                                position: 'insideTopLeft',
                                color: '#ef4444',
                                fontSize: 10,
                                fontWeight: '600',
                                distance: 8
                            },
                            data: [[
                                {
                                    name: L.critical_zone,
                                    xAxis: 0,
                                    yAxis: 5000
                                },
                                {
                                    xAxis: 500,
                                    yAxis: 'max'
                                }
                            ]]
                        }
                    }]
                };
                chartInv.setOption(optionInv);
                chartInv.on('click', function (params) {
                    let producto = params.data[2];
                    if (producto) {
                        redirectByPost('<?= site_url('/tienda/productos') ?>', { sSearch: producto }, false);
                    }
                });
            }

            // --- GRÁFICA 6: PARETO DE DEUDA ---
            const datosDeudaRaw = <?= json_encode($estadosDeCuenta, JSON_HEX_TAG) ?>;
            const datosDeuda = datosDeudaRaw.map(item => ({
                name: item.customerName,
                value: parseFloat(item.Deuda)
            })).sort((a, b) => b.value - a.value);

            const totalDeudaCartera = datosDeuda.reduce((sum, item) => sum + item.value, 0);
            const nombresDeudores = [];
            const valoresDeuda = [];
            const porcentajesAcumulados = [];
            let acumulado = 0;

            datosDeuda.forEach(item => {
                nombresDeudores.push(item.name);
                valoresDeuda.push(item.value);
                acumulado += item.value;
                const porcentaje = totalDeudaCartera > 0 ? (acumulado / totalDeudaCartera) * 100 : 0;
                porcentajesAcumulados.push(porcentaje.toFixed(2));
            });

            const chartParetoDom = document.getElementById('chartParetoDeuda');
            if (chartParetoDom) {
                chartPareto = echarts.init(chartParetoDom, theme);
                const optionPareto = {
                    backgroundColor: 'transparent',
                    title: {
                        text: L.pareto_title,
                        subtext: L.pareto_sub,
                        left: 'center',
                        top: 0,
                        textStyle: { fontSize: 13 },
                        subtextStyle: { fontSize: 11, color: isDark ? '#94a3b8' : '#64748b' }
                    },
                    tooltip: {
                        trigger: 'axis',
                        axisPointer: { type: 'cross' },
                        backgroundColor: isDark ? '#1e293b' : '#ffffff',
                        borderColor: isDark ? '#334155' : '#e2e8f0',
                        textStyle: { color: isDark ? '#f8fafc' : '#1e293b' },
                        formatter: function (params) {
                            var deuda = params[0];
                            var percent = params[1];
                            var valDeuda = typeof moneyFormat === 'function' ? moneyFormat(deuda.value, currency) : deuda.value;
                            return `<b>${escapeHtml(deuda.name)}</b><br/>` +
                                `${L.debt}: <b>${valDeuda}</b><br/>` +
                                `${L.accumulated}: <b>${percent.value}%</b> ${L.of_total}`;
                        }
                    },
                    toolbox: {
                        feature: { saveAsImage: { show: true, title: L.save } }
                    },
                    grid: {
                        top: '22%',
                        right: '8%',
                        left: '5%',
                        bottom: '16%',
                        containLabel: true
                    },
                    xAxis: {
                        type: 'category',
                        data: nombresDeudores,
                        axisLabel: {
                            interval: 0,
                            rotate: 35,
                            fontSize: 10
                        }
                    },
                    yAxis: [
                        {
                            type: 'value',
                            name: L.debt,
                            position: 'left',
                            axisLabel: {
                                formatter: function (value) {
                                    return value >= 1000 ? (value / 1000).toFixed(0) + 'k' : value;
                                }
                            }
                        },
                        {
                            type: 'value',
                            name: L.cum_pct_short,
                            min: 0,
                            max: 100,
                            position: 'right',
                            axisLabel: {
                                formatter: '{value}%'
                            }
                        }
                    ],
                    series: [
                        {
                            name: L.debt,
                            type: 'bar',
                            data: valoresDeuda,
                            yAxisIndex: 0,
                            itemStyle: { color: '#ef4444', borderRadius: [4, 4, 0, 0] },
                            barMaxWidth: 45
                        },
                        {
                            name: L.cum_pct,
                            type: 'line',
                            data: porcentajesAcumulados,
                            yAxisIndex: 1,
                            smooth: true,
                            symbol: 'circle',
                            symbolSize: 7,
                            itemStyle: { color: '#38bdf8' },
                            lineStyle: { width: 3, color: '#38bdf8' },
                            markLine: {
                                data: [{ yAxis: 80, name: L.cutoff_80 }],
                                lineStyle: { type: 'dashed', color: '#f59e0b' },
                                label: { formatter: L.impact_80 }
                            }
                        }
                    ]
                };
                chartPareto.setOption(optionPareto);
                chartPareto.on('click', function (params) {
                    let cliente = params.name;
                    if (cliente) {
                        redirectByPost('<?= site_url('/tienda/clientes') ?>', { sSearch: cliente }, false);
                    }
                });
            }
        }

        // Inicializar todos los gráficos
        initAllCharts();

        // Responsive resize
        window.addEventListener('resize', function () {
            [chartVentas, chartLineas, chartMargen, chartEmp, chartInv, chartPareto].forEach(c => {
                if (c && typeof c.resize === 'function') {
                    c.resize();
                }
            });
        });

        // Re-renderizado instantáneo al alternar tema claro/oscuro
        window.addEventListener('themeChanged', function () {
            initAllCharts();
        });

        // --- BOTÓN REPORTE ---
        document.getElementById('btnVerReporteDeVentas')?.addEventListener('click', (e) => {
            e.preventDefault();
            let tabla = convertToTable(ventasultimos12meses);
            tabla = tabla.replace(/<td>([^<]+)<\/td>/g, (match, p1) => {
                if (p1.match(/^\d+(\.\d+)?$/)) {
                    return `<td>${moneyFormat(p1, currency)}</td>`;
                }
                return match;
            });
            Swal.fire({
                title: L.chart_sales_12m,
                html: tabla,
                showCloseButton: true,
                showConfirmButton: true,
                confirmButtonText: L.print,
                showCancelButton: true,
                cancelButtonText: L.accept
            }).then((result) => {
                if (result.isConfirmed) {
                    redirectByPost('tienda/reportes/ventaspormes', {}, false);
                }
            });
        });
    });
</script>

<?= $this->endSection() ?>
