<?= $this->extend('template/template_lte') ?>

<?php
/**
 * Tabla de permisos editable de un grupo (Gruposdeusuarios::permisos).
 *
 * @var string                                       $groupName
 * @var string                                       $formAction
 * @var string                                       $backUrl
 * @var string|null                                  $shieldKey  clave del grupo de Shield, si aplica
 * @var list<string>                                 $datasets  Datasets que usan setPermissions()
 * @var array<string, list<string>>                  $guardado  dataset => acciones guardadas
 * @var list<string>                                 $acciones  read, insert, update...
 * @var bool                                         $saved
 */
?>

<?= $this->section('content') ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="mb-1 fw-bold text-body"><?= esc(lang('Admin.perm_title', [$groupName])) ?></h3>
        <p class="text-muted small mb-0"><?= esc(lang('Admin.perm_intro')) ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= esc($backUrl, 'attr') ?>">
        <i class="bi bi-arrow-left me-1"></i><?= esc(lang('Admin.perm_back')) ?>
    </a>
</div>

<?php if ($saved): ?>
    <div class="alert alert-success" data-role="perm-saved"><?= esc(lang('Admin.perm_saved')) ?></div>
<?php endif ?>

<?php if ($datasets === []): ?>
    <div class="alert alert-info"><?= esc(lang('Admin.perm_empty')) ?></div>
<?php else: ?>
<?php if (! empty($shieldKey)): ?>
    <p class="small text-muted"><?= esc(lang('Admin.perm_shield_note', [$shieldKey])) ?></p>
<?php endif ?>
<form method="post" action="<?= esc($formAction, 'attr') ?>" data-role="ragnos-permissions">
    <?= csrf_field() ?>
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th><?= esc(lang('Admin.perm_dataset')) ?></th>
                        <th><?= esc(lang('Admin.perm_mode')) ?></th>
                        <?php foreach ($acciones as $accion): ?>
                            <th class="text-center"><?= esc(lang('Admin.perm_' . $accion)) ?></th>
                        <?php endforeach ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($datasets as $dataset):
                    $key    = md5($dataset);
                    $propio = array_key_exists($dataset, $guardado);
                    $marcas = $guardado[$dataset] ?? [];
                ?>
                    <tr data-dataset="<?= esc($dataset, 'attr') ?>">
                        <td><code><?= esc($dataset) ?></code></td>
                        <td>
                            <select class="form-select form-select-sm" name="modo[<?= $key ?>]" data-role="perm-mode"
                                aria-label="<?= esc($dataset . ': ' . lang('Admin.perm_mode'), 'attr') ?>">
                                <option value="codigo" <?= $propio ? '' : 'selected' ?>><?= esc(lang('Admin.perm_code')) ?></option>
                                <option value="propio" <?= $propio ? 'selected' : '' ?>><?= esc(lang('Admin.perm_custom')) ?></option>
                            </select>
                        </td>
                        <?php foreach ($acciones as $accion): ?>
                            <td class="text-center">
                                <input class="form-check-input" type="checkbox" name="acciones[<?= $key ?>][<?= esc($accion, 'attr') ?>]" value="1"
                                    aria-label="<?= esc($dataset . ' ' . $accion, 'attr') ?>"
                                    <?= in_array($accion, $marcas, true) ? 'checked' : '' ?> <?= $propio ? '' : 'disabled' ?>>
                            </td>
                        <?php endforeach ?>
                    </tr>
                <?php endforeach ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer">
            <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i><?= esc(lang('Admin.perm_save')) ?></button>
        </div>
    </div>
</form>
<script>
    document.querySelectorAll('[data-role="perm-mode"]').forEach((select) => {
        select.addEventListener('change', () => {
            select.closest('tr').querySelectorAll('input[type=checkbox]').forEach((box) => {
                box.disabled = select.value !== 'propio';
            });
        });
    });
</script>
<?php endif ?>

<?= $this->endSection() ?>
