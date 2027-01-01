<?= $this->extend('template/template_lte') ?>

<?php
/**
 * Panel de inicio genérico.
 *
 * Se muestra cuando la demo Classicmodels no está instalada: usa solo las
 * tablas del sistema (usuarios, grupos y bitácora de auditoría).
 *
 * @var array{usuarios:int, activos:int, grupos:int, cambios7dias:int} $contadores
 * @var list<array<string, mixed>>                                   $actividad
 * @var bool                                                         $esAdministrador
 * @var string|null                                                  $aviso
 */
$acciones = [
    'INSERT' => [lang('Admin.action_insert'), 'text-bg-success'],
    'UPDATE' => [lang('Admin.action_update'), 'text-bg-primary'],
    'DELETE' => [lang('Admin.action_delete'), 'text-bg-danger'],
];
$tarjetas = [
    [lang('Admin.home_card_users'), $contadores['usuarios'], 'bi-people-fill', '#007bff'],
    [lang('Admin.home_card_active'), $contadores['activos'], 'bi-person-check-fill', '#28a745'],
    [lang('Admin.home_card_groups'), $contadores['grupos'], 'bi-diagram-3-fill', '#3f51b5'],
    [lang('Admin.home_card_changes'), $contadores['cambios7dias'], 'bi-clock-history', '#fd7e14'],
];
?>

<?= $this->section('content') ?>

<link rel="stylesheet" href="<?= base_url('assets/css/dashboard.css') ?>">

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="mb-1 fw-bold text-body animate__animated animate__fadeInDown"><?= lang('Admin.home_welcome') ?></h3>
        <p class="text-muted small mb-0"><?= lang('Admin.home_subtitle') ?></p>
    </div>
</div>

<?php if (! empty($aviso)): ?>
    <div class="alert alert-warning d-flex align-items-center" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>
        <div><?= esc($aviso) ?></div>
    </div>
<?php endif ?>

<div class="row">
    <?php foreach ($tarjetas as $i => [$titulo, $valor, $icono, $color]): ?>
        <div class="col-lg-3 col-sm-6 mb-4 animate__animated animate__fadeInUp" style="animation-delay: <?= 0.1 * ($i + 1) ?>s;">
            <div class="custom-info-card">
                <div class="icon-container" style="background-color: <?= $color ?>;">
                    <i class="bi <?= $icono ?>"></i>
                </div>
                <div class="text-content">
                    <p><?= esc($titulo) ?></p>
                    <h3><?= integerFormat((int) $valor) ?></h3>
                </div>
            </div>
        </div>
    <?php endforeach ?>
</div>

<div class="row">
    <div class="col-lg-8 mb-4">
        <div class="card h-100 shadow-sm">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="bi bi-activity me-2"></i><?= lang('Admin.home_recent') ?></h3>
            </div>
            <div class="card-body p-0">
                <?php if (empty($actividad)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                        <?= lang('Admin.home_no_changes') ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?= lang('Admin.col_date') ?></th>
                                    <th><?= lang('Admin.col_user') ?></th>
                                    <th><?= lang('Admin.col_action') ?></th>
                                    <th><?= lang('Admin.col_table') ?></th>
                                    <th class="text-end"><?= lang('Admin.col_record') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($actividad as $fila): ?>
                                    <?php [$etiqueta, $clase] = $acciones[$fila['action']] ?? [$fila['action'], 'text-bg-secondary']; ?>
                                    <tr>
                                        <td class="text-nowrap small"><?= esc((string) $fila['created_at']) ?></td>
                                        <td><?= esc($fila['usu_nombre'] ?? lang('Admin.audit_system_user')) ?></td>
                                        <td><span class="badge <?= $clase ?>"><?= esc($etiqueta) ?></span></td>
                                        <td><code><?= esc($fila['table_name']) ?></code></td>
                                        <td class="text-end"><?= esc((string) $fila['record_id']) ?></td>
                                    </tr>
                                <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4 mb-4">
        <?php if ($esAdministrador): ?>
            <div class="card shadow-sm mb-4">
                <div class="card-header">
                    <h3 class="card-title mb-0"><i class="bi bi-lightning-charge me-2"></i><?= lang('Admin.home_quick') ?></h3>
                </div>
                <div class="list-group list-group-flush">
                    <?php if (\Ragnos\Auth\Drivers\ShieldAuthDriver::isActive()): ?>
                    <a class="list-group-item list-group-item-action" href="<?= site_url('permisos') ?>">
                        <i class="bi bi-shield-check me-2"></i><?= lang('Admin.perm_button') ?>
                    </a>
                    <?php else: ?>
                    <a class="list-group-item list-group-item-action" href="<?= site_url('usuarios') ?>">
                        <i class="bi bi-person-circle me-2"></i><?= lang('Admin.menu_users') ?>
                    </a>
                    <a class="list-group-item list-group-item-action" href="<?= site_url('gruposdeusuarios') ?>">
                        <i class="bi bi-people me-2"></i><?= lang('Admin.home_card_groups') ?>
                    </a>
                    <?php endif ?>
                    <a class="list-group-item list-group-item-action" href="<?= site_url('admin/perfil') ?>">
                        <i class="bi bi-person-badge-fill me-2"></i><?= lang('Admin.profile_title') ?>
                    </a>
                </div>
            </div>
        <?php endif ?>

        <div class="card shadow-sm">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="bi bi-rocket-takeoff me-2"></i><?= lang('Admin.home_first_steps') ?></h3>
            </div>
            <div class="card-body small">
                <p class="mb-2"><?= lang('Admin.home_gen_module') ?></p>
                <pre class="bg-body-tertiary rounded p-2 mb-3 text-wrap text-break"><code>php spark ragnos:make</code></pre>
                <p class="mb-2"><?= lang('Admin.home_demo') ?></p>
                <pre class="bg-body-tertiary rounded p-2 mb-3 text-wrap text-break"><code>mysql -u root -p ragnos &lt; sampledatabase/demo_classicmodels.sql</code></pre>
                <a href="https://ragnos.build/docs/<?= ['en' => 'en/', 'pt' => 'pt/'][service('request')->getLocale()] ?? '' ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-book me-1"></i><?= lang('Admin.home_docs') ?>
                </a>
            </div>
        </div>
    </div>
</div>

<?= $this->endSection() ?>
