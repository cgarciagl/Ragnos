<?= $this->extend('template/template_lte') ?>

<?php
/**
 * Tablero declarativo (RDashboardController).
 *
 * @var string                     $title
 * @var list<array<string, mixed>> $widgets
 */

$format = static function ($value, string $format, int $decimals = 0): string {
    if ($value === null || $value === '') {
        return '—';
    }
    if (! is_numeric($value) || $format === 'text') {
        return esc((string) $value);
    }

    return match ($format) {
        'money'   => esc(moneyFormat((float) $value)),
        'percent' => esc(percentFormat((float) $value, max($decimals, 1))),
        default   => esc(decimalFormat((float) $value, $decimals)),
    };
};
$colors = ['primary' => \Ragnos\Theme\ThemeColor::hex(), 'success' => '#198754', 'warning' => '#ffc107', 'danger' => '#dc3545', 'info' => '#0dcaf0', 'secondary' => '#6c757d'];
$charts = array_values(array_filter($widgets, static fn ($w) => $w['kind'] === 'chart'));
?>

<?= $this->section('content') ?>

<link rel="stylesheet" href="<?= base_url('assets/css/dashboard.css') ?>">
<?php if ($charts !== []): ?>
    <script src="<?= base_url('assets/js/echarts/echarts.min.js') ?>"></script>
    <?php if (array_filter($charts, static fn ($w) => $w['options']['chart'] === 'map')): ?>
        <script src="<?= base_url('assets/js/echarts/world.js') ?>"></script>
    <?php endif ?>
<?php endif ?>

<?php if ($title !== ''): ?>
    <div class="mb-4">
        <h3 class="mb-1 fw-bold text-body"><?= esc($title) ?></h3>
    </div>
<?php endif ?>

<div class="row" data-role="ragnos-dashboard">
    <?php foreach ($widgets as $w): ?>
        <?php $o = $w['options']; ?>
        <div class="col-12 col-md-<?= min(12, max(6, $o['width'])) ?> col-xl-<?= $o['width'] ?> mb-4" data-widget="<?= esc($w['id'], 'attr') ?>">
            <?php if ($w['kind'] === 'kpi'): ?>
                <div class="custom-info-card">
                    <div class="icon-container" style="background-color: <?= esc($colors[$o['color']] ?? $o['color'], 'attr') ?>;">
                        <i class="bi <?= esc($o['icon'], 'attr') ?>"></i>
                    </div>
                    <div class="text-content">
                        <p><?= esc($w['label']) ?></p>
                        <h3 data-role="kpi-value"><?= $format($w['data'], $o['format'], (int) ($o['decimals'] ?? ($o['format'] === 'money' ? 2 : 0))) ?></h3>
                        <?php if (! empty($o['subtitle'])): ?><small class="text-muted"><?= esc($o['subtitle']) ?></small><?php endif ?>
                    </div>
                </div>
            <?php else: ?>
                <div class="card shadow-sm h-100">
                    <div class="card-header">
                        <h3 class="card-title mb-0"><?= esc($w['label']) ?></h3>
                        <?php if (! empty($o['subtitle'])): ?><div class="small text-muted"><?= esc($o['subtitle']) ?></div><?php endif ?>
                    </div>
                    <?php if ($w['kind'] === 'chart'): ?>
                        <div class="card-body">
                            <?php if ($w['data']['labels'] === []): ?>
                                <div class="text-center text-muted py-5"><i class="bi bi-inbox fs-1 d-block"></i><?= lang('Ragnos.Ragnos_no_records_found') ?></div>
                            <?php else: ?>
                                <div id="dash_<?= esc($w['id'], 'attr') ?>" style="height: <?= (int) $o['height'] ?>px;"></div>
                            <?php endif ?>
                        </div>
                    <?php else: ?>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <?php foreach ($w['data']['columns'] as $column): ?>
                                                <th class="<?= ($o['formats'][$column] ?? 'text') !== 'text' ? 'text-end' : '' ?>"><?= esc($column) ?></th>
                                            <?php endforeach ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($w['data']['rows'] as $row): ?>
                                            <tr>
                                                <?php foreach ($row as $i => $cell): ?>
                                                    <?php $f = $o['formats'][$w['data']['columns'][$i]] ?? 'text'; ?>
                                                    <td class="<?= $f !== 'text' ? 'text-end' : '' ?>"><?= $format($cell, $f, $f === 'money' ? 2 : 0) ?></td>
                                                <?php endforeach ?>
                                            </tr>
                                        <?php endforeach ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif ?>
                </div>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</div>

<?php if ($charts !== []): ?>
    <script>
        onReady(() => {
            const charts = <?= json_encode(array_map(static fn ($w) => ['id' => $w['id'], 'type' => $w['options']['chart'], 'format' => $w['options']['format'], 'stacked' => ! empty($w['options']['stacked']), 'nameMap' => (object) ($w['options']['nameMap'] ?? []), 'data' => $w['data']], $charts), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const locale = <?= json_encode(str_replace('_', '-', (string) (config('RagnosConfig')->locale ?? 'es_MX'))) ?>;
            const money = new Intl.NumberFormat(locale, { style: 'currency', currency: <?= json_encode((string) (config('RagnosConfig')->currency ?? 'USD')) ?> });
            const num = new Intl.NumberFormat();
            const fmt = (format) => (v) => v === null || v === undefined ? '—'
                : format === 'money' ? money.format(v) : format === 'percent' ? `${num.format(v)}%` : num.format(v);
            const instances = [];

            const optionsFor = (c) => {
                const f = fmt(c.format);
                const { labels, series } = c.data;
                if (c.type === 'pie' || c.type === 'doughnut') {
                    return {
                        tooltip: { trigger: 'item', valueFormatter: f },
                        legend: { bottom: 0, type: 'scroll' },
                        series: [{ type: 'pie', radius: c.type === 'doughnut' ? ['45%', '70%'] : '70%', data: labels.map((name, i) => ({ name, value: series[0]?.data[i] ?? 0 })) }],
                    };
                }
                if (c.type === 'map') {
                    const values = series[0]?.data || [];
                    return {
                        tooltip: { trigger: 'item', valueFormatter: f },
                        visualMap: { min: 0, max: Math.max(1, ...values.filter((v) => v !== null)), left: 'left', bottom: 0, calculable: true },
                        series: [{ type: 'map', map: 'world', roam: true, nameMap: c.nameMap, data: labels.map((name, i) => ({ name, value: values[i] })) }],
                    };
                }
                const horizontal = c.type === 'hbar';
                const category = { type: 'category', data: labels };
                const value = { type: 'value', axisLabel: { formatter: (v) => (c.format === 'money' ? num.format(v) : f(v)) } };
                return {
                    tooltip: { trigger: 'axis', valueFormatter: f },
                    legend: series.length > 1 ? { top: 0 } : undefined,
                    grid: { left: 8, right: 32, top: series.length > 1 ? 32 : 16, bottom: 8, containLabel: true },
                    xAxis: horizontal ? value : category,
                    yAxis: horizontal ? category : value,
                    series: series.map((s) => ({
                        name: s.name,
                        type: c.type === 'line' || c.type === 'area' ? 'line' : 'bar',
                        data: s.data,
                        smooth: c.type === 'area',
                        areaStyle: c.type === 'area' ? {} : undefined,
                        stack: c.stacked ? 'total' : undefined,
                    })),
                };
            };

            const render = () => {
                const dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
                instances.splice(0).forEach((chart) => chart.dispose());
                charts.forEach((c) => {
                    const el = document.getElementById(`dash_${c.id}`);
                    if (!el) return;
                    const chart = echarts.init(el, dark ? 'dark' : null);
                    chart.setOption({ backgroundColor: 'transparent', ...optionsFor(c) });
                    instances.push(chart);
                });
            };
            render();
            window.addEventListener('resize', () => instances.forEach((chart) => chart.resize()));
            // Cambio de tema claro/oscuro: se vuelven a dibujar con los colores del tema.
            new MutationObserver(render).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });
        });
    </script>
<?php endif ?>

<?= $this->endSection() ?>
