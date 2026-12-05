<script type="text/javascript">
    var base_url = '<?= base_url() ?>';
    var wait_label = '<?= lang('Ragnos.Ragnos_wait') ?>';

    var Ragnos_csrf = {};

    // Token CSRF: Ragnos lo envía solo en cada POST (campo y cabecera).
    var Ragnos_csrf_token = null;

    <?php if (csrf_token()): ?>
        Ragnos_csrf['<?= csrf_token() ?>'] = '<?= csrf_hash(); ?>';
        Ragnos_csrf_token = {
            name: '<?= csrf_token() ?>',
            header: '<?= csrf_header() ?>',
            hash: '<?= csrf_hash() ?>'
        };
    <?php endif; ?>
</script>