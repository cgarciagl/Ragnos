<?= $this->extend('template/template_lte') ?>

<?php
/**
 * Explorador de auditoría (Auditoria::index).
 *
 * @var array{tabla:string, registro:string, usuario:string, accion:string, desde:string, hasta:string} $filters
 * @var array{rows:list<array<string,mixed>>, total:int, page:int, pages:int, perPage:int}               $result
 * @var list<string>                                                                                       $tables
 * @var array<int,string>                                                                                  $users
 * @var string|null                                                                                        $error
 * @var array{ok:bool, message:string}|null                                                               $notice
 * @var \Ragnos\Audit\AuditLabels                                                                           $labels
 */
$badges  = ['INSERT' => 'success', 'UPDATE' => 'primary', 'DELETE' => 'danger'];
$link    = static fn (array $changes): string => site_url('auditoria') . '?' . http_build_query(array_filter($changes, static fn ($v) => $v !== '' && $v !== null));
$current = array_filter($filters, static fn ($v) => $v !== '');
$shown   = static fn (?string $v): string => $v === null ? '' : ($v === '' ? '∅' : $v);
?>

<?= $this->section('content') ?>

<div class="mb-3 d-flex flex-wrap justify-content-between align-items-end gap-2">
    <div>
        <h3 class="mb-1 fw-bold text-body"><i class="bi bi-clock-history me-2"></i><?= esc(lang('Admin.audit_title')) ?></h3>
        <p class="text-muted small mb-0"><?= esc(lang('Admin.audit_intro')) ?></p>
    </div>
    <?php if ($filters['tabla'] !== '' && $filters['registro'] !== ''): ?>
        <span class="badge text-bg-light border fs-6 fw-normal" data-role="audit-record-chip">
            <?= esc(lang('Admin.audit_record_of', [$filters['registro'], $labels->title($filters['tabla']) ?? $filters['tabla']])) ?>
        </span>
    <?php endif; ?>
</div>

<?php if (! empty($notice)): ?>
    <div class="alert alert-<?= $notice['ok'] ? 'success' : 'danger' ?>" role="<?= $notice['ok'] ? 'status' : 'alert' ?>" data-role="audit-notice"><?= esc($notice['message']) ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-warning"><?= esc($error) ?></div>
<?php endif; ?>

<div class="card shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="get" action="<?= site_url('auditoria') ?>" class="row g-2 align-items-end" data-role="audit-filters">
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1" for="aud_tabla"><?= esc(lang('Admin.audit_table')) ?></label>
                <select class="form-select form-select-sm" id="aud_tabla" name="tabla">
                    <option value=""><?= esc(lang('Admin.audit_all')) ?></option>
                    <?php foreach ($tables as $table): ?>
                        <option value="<?= esc($table, 'attr') ?>" <?= $filters['tabla'] === $table ? 'selected' : '' ?>><?= esc(($labels->title($table) ?? $table) . ($labels->title($table) ? ' (' . $table . ')' : '')) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label small text-muted mb-1" for="aud_registro"><?= esc(lang('Admin.audit_record')) ?></label>
                <input class="form-control form-control-sm" id="aud_registro" name="registro" value="<?= esc($filters['registro'], 'attr') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1" for="aud_usuario"><?= esc(lang('Admin.audit_user')) ?></label>
                <select class="form-select form-select-sm" id="aud_usuario" name="usuario">
                    <option value=""><?= esc(lang('Admin.audit_all')) ?></option>
                    <?php foreach ($users as $id => $name): ?>
                        <option value="<?= (int) $id ?>" <?= $filters['usuario'] === (string) $id ? 'selected' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label small text-muted mb-1" for="aud_accion"><?= esc(lang('Admin.audit_action')) ?></label>
                <select class="form-select form-select-sm" id="aud_accion" name="accion">
                    <option value=""><?= esc(lang('Admin.audit_all')) ?></option>
                    <?php foreach (['INSERT', 'UPDATE', 'DELETE'] as $action): ?>
                        <option value="<?= $action ?>" <?= $filters['accion'] === $action ? 'selected' : '' ?>><?= esc(lang('Admin.audit_action_' . strtolower($action))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1" for="aud_desde"><?= esc(lang('Admin.audit_from')) ?></label>
                <input type="date" class="form-control form-control-sm" id="aud_desde" name="desde" value="<?= esc($filters['desde'], 'attr') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1" for="aud_hasta"><?= esc(lang('Admin.audit_to')) ?></label>
                <input type="date" class="form-control form-control-sm" id="aud_hasta" name="hasta" value="<?= esc($filters['hasta'], 'attr') ?>">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button class="btn btn-sm btn-primary flex-fill" type="submit"><i class="bi bi-funnel me-1"></i><?= esc(lang('Admin.audit_filter')) ?></button>
                <a class="btn btn-sm btn-outline-secondary" href="<?= site_url('auditoria') ?>" title="<?= esc(lang('Admin.audit_clear'), 'attr') ?>"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="small text-muted" data-role="audit-total"><?= esc(lang('Admin.audit_total', [integerFormat((int) $result['total'])])) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" data-role="audit-table">
            <thead class="bg-body-secondary">
                <tr class="small text-uppercase text-secondary">
                    <th><?= esc(lang('Admin.audit_date')) ?></th>
                    <th><?= esc(lang('Admin.audit_user')) ?></th>
                    <th><?= esc(lang('Admin.audit_action')) ?></th>
                    <th><?= esc(lang('Admin.audit_table')) ?></th>
                    <th><?= esc(lang('Admin.audit_record')) ?></th>
                    <th><?= esc(lang('Admin.audit_fields')) ?></th>
                    <th><span class="visually-hidden"><?= esc(lang('Ragnos.a11y_actions')) ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result['rows'] === []): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4"><?= esc(lang('Admin.audit_empty')) ?></td></tr>
                <?php endif; ?>
                <?php foreach ($result['rows'] as $row): ?>
                    <?php
                    $rowId    = 'aud_' . (int) $row['id'];
                    $names    = array_map(static fn ($f) => $labels->field((string) $row['table_name'], $f['field']) ?? $f['field'], $row['fields']);
                    $userName = $row['user_name'] ?? ((int) $row['user_id'] === 0 ? lang('Admin.audit_system_user') : '#' . (int) $row['user_id']);
                    ?>
                    <tr data-role="audit-row">
                        <td class="text-nowrap small"><?= esc((string) $row['created_at']) ?></td>
                        <td class="small"><a class="text-decoration-none" href="<?= esc($link(['usuario' => (string) (int) $row['user_id']]), 'attr') ?>"><?= esc($userName) ?></a></td>
                        <td><span class="badge text-bg-<?= $badges[$row['action']] ?? 'secondary' ?>"><?= esc(lang('Admin.audit_action_' . strtolower((string) $row['action']))) ?></span><?php if (! empty($row['restored_from'])): ?>
                            <span class="badge text-bg-light border" data-role="audit-restored"><?= esc(lang('Admin.audit_restored')) ?></span><?php endif; ?></td>
                        <td class="small"><a class="text-decoration-none" href="<?= esc($link(['tabla' => (string) $row['table_name']]), 'attr') ?>"><?= esc($labels->title((string) $row['table_name']) ?? '') ?> <code class="small"><?= esc((string) $row['table_name']) ?></code></a></td>
                        <td class="small"><a class="text-decoration-none" href="<?= esc($link(['tabla' => (string) $row['table_name'], 'registro' => (string) $row['record_id']]), 'attr') ?>"><?= esc((string) $row['record_id']) ?></a></td>
                        <td class="small text-muted text-truncate" style="max-width: 280px;"><?= esc(implode(', ', array_slice($names, 0, 6)) . (count($names) > 6 ? '…' : '')) ?></td>
                        <td class="text-end text-nowrap">
                            <?php if (! empty($row['restorable'])): ?>
                                <form method="post" action="<?= site_url('auditoria/restaurar/' . (int) $row['id']) ?>" class="d-inline" data-role="audit-restore"
                                    data-text="<?= esc(lang('Admin.audit_restore_confirm', [(string) $row['record_id'], $labels->title((string) $row['table_name']) ?? (string) $row['table_name']]), 'attr') ?>">
                                    <?= csrf_field() ?>
                                    <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-arrow-counterclockwise"></i> <?= esc(lang('Admin.audit_restore')) ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($row['fields'] !== []): ?>
                                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#<?= $rowId ?>"
                                    aria-expanded="false" aria-controls="<?= $rowId ?>" data-role="audit-toggle">
                                    <i class="bi bi-chevron-expand"></i> <?= esc(lang('Admin.audit_detail')) ?>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($row['fields'] !== []): ?>
                        <tr class="collapse" id="<?= $rowId ?>" data-role="audit-detail">
                            <td colspan="7" class="bg-body-tertiary p-3">
                                <table class="table table-sm table-bordered bg-body mb-2 small">
                                    <thead>
                                        <tr>
                                            <th style="width: 25%"><?= esc(lang('Admin.audit_field')) ?></th>
                                            <th><?= esc(lang('Admin.audit_before')) ?></th>
                                            <th><?= esc(lang('Admin.audit_after')) ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($row['fields'] as $field): ?>
                                            <tr>
                                                <td><?= esc($labels->field((string) $row['table_name'], $field['field']) ?? '') ?> <code class="small"><?= esc($field['field']) ?></code></td>
                                                <td class="<?= $field['before'] !== null && $field['after'] !== null ? 'text-danger-emphasis bg-danger-subtle' : '' ?>"><?= esc($shown($field['before'])) ?></td>
                                                <td class="<?= $field['before'] !== null && $field['after'] !== null ? 'text-success-emphasis bg-success-subtle' : '' ?>"><?= esc($shown($field['after'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <div class="text-muted small">
                                    <i class="bi bi-globe2 me-1"></i><?= esc((string) ($row['ip_address'] ?? '')) ?>
                                    <span class="ms-3 text-truncate d-inline-block align-bottom" style="max-width: 70%"><i class="bi bi-window me-1"></i><?= esc((string) ($row['user_agent'] ?? '')) ?></span>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($result['pages'] > 1): ?>
        <div class="card-footer d-flex justify-content-between align-items-center">
            <span class="small text-muted"><?= esc(lang('Admin.audit_page', [$result['page'], $result['pages']])) ?></span>
            <nav aria-label="<?= esc(lang('Admin.audit_title'), 'attr') ?>">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $from = max(1, $result['page'] - 2);
                    $to   = min($result['pages'], $result['page'] + 2);
                    ?>
                    <li class="page-item <?= $result['page'] <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= esc($link($current + ['pagina' => (string) ($result['page'] - 1)]), 'attr') ?>">&laquo;</a></li>
                    <?php for ($i = $from; $i <= $to; $i++): ?>
                        <li class="page-item <?= $i === $result['page'] ? 'active' : '' ?>"><a class="page-link" href="<?= esc($link($current + ['pagina' => (string) $i]), 'attr') ?>"><?= $i ?></a></li>
                    <?php endfor; ?>
                    <li class="page-item <?= $result['page'] >= $result['pages'] ? 'disabled' : '' ?>"><a class="page-link" href="<?= esc($link($current + ['pagina' => (string) ($result['page'] + 1)]), 'attr') ?>">&raquo;</a></li>
                </ul>
            </nav>
        </div>
    <?php endif; ?>
</div>

<script>
    document.querySelectorAll('form[data-role="audit-restore"]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            Swal.fire({
                title: <?= json_encode(lang('Admin.audit_restore_title'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
                text: form.dataset.text,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: 'var(--bs-primary)',
                confirmButtonText: <?= json_encode(lang('Admin.audit_restore'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
                cancelButtonText: <?= json_encode(lang('Ragnos.Ragnos_cancel'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
            }).then((answer) => answer.isConfirmed && form.submit());
        });
    });
</script>

<?= $this->endSection() ?>
