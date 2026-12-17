<?= $this->extend('template/template_lte') ?>

<?php
/**
 * Perfil del usuario con sesión iniciada.
 *
 * @var array<string, mixed>       $usuario      usu_id, usu_login, usu_nombre, usu_activo, usu_avatar, gru_nombre
 * @var list<array<string, mixed>> $actividad    Últimos movimientos del usuario en gen_audit_logs
 * @var array{total:int, mes:int, ultimo:?string} $estadisticas
 * @var array{available:bool, enabled:bool, required:bool, recovery:int} $tfa
 */
$avatar = ! empty($usuario['usu_avatar']) && is_file(FCPATH . $usuario['usu_avatar'])
    ? base_url($usuario['usu_avatar'])
    : base_url('img/avatar.svg');
$acciones = [
    'INSERT' => [lang('Admin.action_insert'), 'text-bg-success'],
    'UPDATE' => [lang('Admin.action_update'), 'text-bg-primary'],
    'DELETE' => [lang('Admin.action_delete'), 'text-bg-danger'],
];
?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="mb-1 fw-bold text-body"><?= lang('Admin.profile_title') ?></h3>
        <p class="text-muted small mb-0"><?= lang('Admin.profile_subtitle') ?></p>
    </div>
</div>

<div class="row">
    <div class="col-lg-4 mb-4">
        <div class="card shadow-sm">
            <div class="card-body text-center pt-4">
                <img src="<?= esc($avatar, 'attr') ?>" alt="<?= esc(lang('Admin.profile_photo_alt'), 'attr') ?>"
                    class="rounded-circle border border-3 shadow-sm mb-3" width="112" height="112" style="object-fit: cover;">
                <h4 class="fw-bold mb-1"><?= esc($usuario['usu_nombre'] ?? '') ?></h4>
                <span class="badge rounded-pill text-bg-light border px-3 py-2">
                    <i class="bi bi-shield-check me-1"></i><?= esc($usuario['gru_nombre'] ?? lang('Admin.profile_no_group')) ?>
                </span>
            </div>
            <ul class="list-group list-group-flush">
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted"><?= lang('Admin.profile_user') ?></span>
                    <code><?= esc(strtolower((string) ($usuario['usu_login'] ?? ''))) ?></code>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted"><?= lang('Admin.profile_status') ?></span>
                    <?php if (($usuario['usu_activo'] ?? 'N') === 'S'): ?>
                        <span class="badge text-bg-success"><?= lang('Admin.profile_active') ?></span>
                    <?php else: ?>
                        <span class="badge text-bg-secondary"><?= lang('Admin.profile_inactive') ?></span>
                    <?php endif ?>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted"><?= lang('Admin.profile_changes') ?></span>
                    <strong><?= integerFormat((int) $estadisticas['total']) ?></strong>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted"><?= lang('Admin.profile_last_30') ?></span>
                    <strong><?= integerFormat((int) $estadisticas['mes']) ?></strong>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span class="text-muted"><?= lang('Admin.profile_last_activity') ?></span>
                    <span><?= esc($estadisticas['ultimo'] ?? '—') ?></span>
                </li>
            </ul>
            <div class="card-body">
                <button type="button" class="btn btn-outline-primary w-100" id="perfil-cambiar-password">
                    <i class="bi bi-key me-1"></i><?= lang('Admin.profile_change_password') ?>
                </button>
            </div>
        </div>

        <?php if ($tfa['available']): ?>
            <div class="card shadow-sm mt-4" id="tfa">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0"><i class="bi bi-shield-lock me-2"></i><?= lang('Admin.tfa_title') ?></h3>
                    <span class="badge <?= $tfa['enabled'] ? 'text-bg-success' : 'text-bg-secondary' ?> ms-auto">
                        <?= lang($tfa['enabled'] ? 'Admin.tfa_enabled' : 'Admin.tfa_disabled') ?>
                    </span>
                </div>
                <div class="card-body">
                    <?php if ($tfa['required'] && ! $tfa['enabled']): ?>
                        <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i><?= lang('Admin.tfa_required_notice') ?></div>
                    <?php endif ?>
                    <p class="small text-muted"><?= lang('Admin.tfa_description') ?></p>

                    <?php if ($tfa['enabled']): ?>
                        <p class="small mb-3"><?= lang('Admin.tfa_recovery_left', [$tfa['recovery']]) ?></p>
                        <?php if (! $tfa['required']): ?>
                            <button type="button" class="btn btn-outline-danger w-100" id="tfa-desactivar">
                                <i class="bi bi-shield-x me-1"></i><?= lang('Admin.tfa_disable') ?>
                            </button>
                        <?php endif ?>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary w-100" id="tfa-activar">
                            <i class="bi bi-shield-check me-1"></i><?= lang('Admin.tfa_enable') ?>
                        </button>
                        <div id="tfa-setup" hidden>
                            <p class="small mt-3 mb-2"><?= lang('Admin.tfa_scan') ?></p>
                            <div class="text-center mb-2" id="tfa-qr"></div>
                            <p class="text-center"><code class="user-select-all" id="tfa-secret"></code></p>
                            <label for="tfa-codigo" class="form-label small"><?= lang('Admin.tfa_confirm') ?></label>
                            <input type="text" class="form-control text-center font-monospace mb-2" id="tfa-codigo"
                                inputmode="numeric" autocomplete="one-time-code" maxlength="6">
                            <div class="invalid-feedback" id="tfa-error"></div>
                            <button type="button" class="btn btn-success w-100" id="tfa-confirmar"><?= lang('Admin.tfa_confirm_button') ?></button>
                        </div>
                    <?php endif ?>
                </div>
            </div>
        <?php endif ?>
    </div>

    <div class="col-lg-8 mb-4">
        <div class="card shadow-sm h-100">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="bi bi-activity me-2"></i><?= lang('Admin.profile_my_activity') ?></h3>
            </div>
            <div class="card-body p-0">
                <?php if (empty($actividad)): ?>
                    <div class="text-center text-muted py-5">
                        <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                        <?= lang('Admin.profile_no_activity') ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?= lang('Admin.col_date') ?></th>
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
</div>

<script src="<?= base_url('assets/js/qrcode.js') ?>"></script>
<script>
    onReady(() => {
        document.getElementById('perfil-cambiar-password')?.addEventListener('click', () => {
            document.getElementById('btn-cambiar-password-propio')?.click();
        });

        // Verificación en dos pasos
        const t = <?= json_encode([
            'recoveryTitle'  => lang('Admin.tfa_recovery_title'),
            'recoveryText'   => lang('Admin.tfa_recovery_text'),
            'disablePrompt'  => lang('Admin.tfa_disable_prompt'),
            'password'       => lang('Admin.tfa_password_label'),
            'code'           => lang('Admin.tfa_code_label'),
            'disable'        => lang('Admin.tfa_disable'),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const firstError = (r) => Object.values(r?.errors || {})[0] || 'Error';

        document.getElementById('tfa-activar')?.addEventListener('click', async (event) => {
            const button = event.currentTarget;
            const r = await getObject('admin/tfa_iniciar', {});
            if (r?.result !== 'ok') {
                Swal.fire({ icon: 'error', text: firstError(r) });
                return;
            }
            const qr = qrcode(0, 'M');
            qr.addData(r.uri);
            qr.make();
            document.getElementById('tfa-qr').innerHTML = qr.createSvgTag({ cellSize: 5, margin: 2, scalable: false });
            document.getElementById('tfa-secret').textContent = r.secret.match(/.{1,4}/g).join(' ');
            button.hidden = true;
            document.getElementById('tfa-setup').hidden = false;
            document.getElementById('tfa-codigo').focus();
        });

        document.getElementById('tfa-confirmar')?.addEventListener('click', async () => {
            const input = document.getElementById('tfa-codigo');
            const r = await getObject('admin/tfa_confirmar', { codigo: input.value });
            if (r?.result !== 'ok') {
                input.classList.add('is-invalid');
                document.getElementById('tfa-error').textContent = firstError(r);
                return;
            }
            const codes = r.recovery.map((c) => `<li class="font-monospace">${escapeHtml(c)}</li>`).join('');
            await Swal.fire({
                icon: 'success',
                title: t.recoveryTitle,
                html: `<p class="small">${escapeHtml(t.recoveryText)}</p><ul class="list-unstyled columns-2 fs-5" style="columns: 2" data-role="tfa-recovery">${codes}</ul>`,
                allowOutsideClick: false,
            });
            window.location.href = '<?= site_url('admin/perfil') ?>';
        });

        document.getElementById('tfa-desactivar')?.addEventListener('click', () => {
            Swal.fire({
                title: t.disable,
                html: `<p class="small">${escapeHtml(t.disablePrompt)}</p>
                    <input type="password" id="tfa-actual" class="swal2-input" placeholder="${escapeHtml(t.password)}">
                    <input type="text" id="tfa-codigo-off" class="swal2-input" placeholder="${escapeHtml(t.code)}" inputmode="numeric" autocomplete="one-time-code">`,
                showCancelButton: true,
                confirmButtonColor: '#d33',
                preConfirm: () => getObject('admin/tfa_desactivar', {
                    actual: document.getElementById('tfa-actual').value,
                    codigo: document.getElementById('tfa-codigo-off').value,
                }).then((r) => {
                    if (r?.result !== 'ok') Swal.showValidationMessage(firstError(r));
                    return r;
                }),
            }).then((result) => {
                if (result.isConfirmed && result.value?.result === 'ok') window.location.reload();
            });
        });
    });
</script>

<?= $this->endSection() ?>
