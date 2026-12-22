<?= $this->extend('template/template_lte_simple') ?>

<?php
/**
 * Segundo paso del inicio de sesión (verificación en dos pasos).
 *
 * @var string|null $error
 */
?>

<?= $this->section('content') ?>

<div class="login-box" role="main">
    <div class="login-logo">
        <img src="<?= base_url('img/logo.webp') ?>" alt="<?= esc(lang('Admin.logo_alt'), 'attr') ?>" class="img-fluid" style="max-width: 75%;">
    </div>
    <div class="card card-outline card-primary shadow-lg">
        <div class="card-body login-card-body">
            <p class="login-box-msg fw-bold" role="heading" aria-level="1">
                <i class="bi bi-shield-lock"></i> <?= lang('Admin.tfa_title') ?>
            </p>
            <p class="text-muted small"><?= lang('Admin.tfa_prompt') ?></p>

            <form action="<?= site_url('admin/verificar') ?>" method="post" id="formverificar">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="codigo" class="form-label"><?= lang('Admin.tfa_code_label') ?></label>
                    <input type="text" class="form-control form-control-lg text-center font-monospace" id="codigo" name="codigo"
                        inputmode="numeric" autocomplete="one-time-code" maxlength="9" required>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger" role="alert">
                        <i class="bi bi-exclamation-triangle-fill"></i> <?= esc($error) ?>
                    </div>
                    <script>
                        onReady(() => shakeElement(document.getElementById('formverificar')));
                    </script>
                <?php endif; ?>

                <div class="d-grid">
                    <button type="submit" class="btn btn-primary"><?= lang('Admin.tfa_verify_button') ?></button>
                </div>
            </form>

            <div class="mt-3 text-center">
                <a href="<?= site_url('admin/login') ?>" class="small"><?= lang('Admin.tfa_back') ?></a>
            </div>
        </div>
    </div>
</div>

<script>
    onReady(() => document.getElementById('codigo').focus());
</script>

<link rel="stylesheet" href="<?= base_url('assets/css/login.css') ?>">

<?= $this->endSection() ?>
