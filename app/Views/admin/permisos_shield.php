<?= $this->extend('template/template_lte') ?>

<?php
/**
 * Grupos de Shield y sus permisos por dataset (Permisos::index).
 *
 * @var list<array{key:string, title:string, protected:bool, adjusted:int}> $groups
 * @var bool $available
 */
?>

<?= $this->section('content') ?>

<div class="mb-3">
    <h3 class="mb-1 fw-bold text-body"><?= esc(lang('Admin.perm_shield_title')) ?></h3>
    <p class="text-muted small mb-0"><?= esc(lang('Admin.perm_shield_intro')) ?></p>
</div>

<?php if (! $available): ?>
    <div class="alert alert-warning"><?= esc(lang('Admin.perm_shield_unavailable')) ?></div>
<?php else: ?>
<div class="card shadow-sm">
    <div class="list-group list-group-flush" data-role="ragnos-shield-groups">
        <?php foreach ($groups as $group): ?>
            <?php if ($group['protected']): ?>
                <div class="list-group-item d-flex justify-content-between align-items-center">
                    <span><strong><?= esc($group['title']) ?></strong> <code class="ms-2"><?= esc($group['key']) ?></code></span>
                    <span class="badge text-bg-secondary"><?= esc(lang('Admin.perm_shield_protected')) ?></span>
                </div>
            <?php else: ?>
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                    href="<?= esc(site_url('permisos/grupo/' . rawurlencode($group['key'])), 'attr') ?>" data-group="<?= esc($group['key'], 'attr') ?>">
                    <span><strong><?= esc($group['title']) ?></strong> <code class="ms-2"><?= esc($group['key']) ?></code></span>
                    <span class="badge <?= $group['adjusted'] ? 'text-bg-warning' : 'text-bg-light' ?>">
                        <?= esc(lang('Admin.perm_shield_adjusted', [$group['adjusted']])) ?>
                    </span>
                </a>
            <?php endif ?>
        <?php endforeach ?>
    </div>
</div>
<?php endif ?>

<?= $this->endSection() ?>
