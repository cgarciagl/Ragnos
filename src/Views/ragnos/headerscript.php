<script type="text/javascript">
    var base_url = '<?= base_url() ?>';
    var wait_label = '<?= lang('Ragnos.Ragnos_wait') ?>';

    // Textos de la interfaz que el JavaScript necesita (idioma actual).
    var Ragnos_lang = <?= json_encode([
        'processing'   => lang('Ragnos.Ragnos_processing'),
        'lengthMenu'   => lang('Ragnos.Ragnos_show_n_records'),
        'zeroRecords'  => lang('Ragnos.Ragnos_no_records_found'),
        'info'         => lang('Ragnos.Ragnos_showing_from_to'),
        'infoEmpty'    => lang('Ragnos.Ragnos_info_empty'),
        'search'       => lang('Ragnos.Ragnos_search') . ':',
        'first'        => lang('Ragnos.Ragnos_first'),
        'previous'     => lang('Ragnos.Ragnos_prior'),
        'next'         => lang('Ragnos.Ragnos_next'),
        'last'         => lang('Ragnos.Ragnos_last'),
        'total'        => lang('Ragnos.Ragnos_total'),
        'error'        => lang('Ragnos.Ragnos_error'),
        'searchTitle'  => lang('Ragnos.Ragnos_search_title'),
        'searchFailed' => lang('Ragnos.Ragnos_search_failed'),
        'http401'      => lang('Ragnos.Ragnos_http_401'),
        'http403'      => lang('Ragnos.Ragnos_http_403'),
        'http404'      => lang('Ragnos.Ragnos_http_404'),
        'http500'      => lang('Ragnos.Ragnos_http_500'),
        'unknownError' => lang('Ragnos.Ragnos_unknown_error'),
        'exportFailed' => lang('Ragnos.Ragnos_export_excel_failed'),
        'tableFailed'  => lang('Ragnos.Ragnos_table_failed'),
        'modalFailed'  => lang('Ragnos.Ragnos_modal_failed'),
        'processDone'  => lang('Ragnos.Ragnos_process_completed'),
        'backHome'     => lang('Ragnos.Ragnos_back_home'),
        'seconds'      => lang('Ragnos.Ragnos_seconds'),
        'unsavedTitle' => lang('Ragnos.Ragnos_unsaved_changes_title'),
        'unsavedText'  => lang('Ragnos.Ragnos_unsaved_changes_text'),
        'discard'      => lang('Ragnos.Ragnos_discard'),
        'keepEditing'  => lang('Ragnos.Ragnos_keep_editing'),
        'accept'       => lang('Ragnos.Ragnos_accept'),
        'cancel'       => lang('Ragnos.Ragnos_cancel'),
        'saveFailed'   => lang('Ragnos.Ragnos_save_failed'),
        'close'        => lang('Ragnos.a11y_close'),
        'clearField'   => lang('Ragnos.a11y_clear_field'),
        'searchField'  => lang('Ragnos.Ragnos_search'),
        'maximize'     => lang('Ragnos.a11y_maximize'),
        'collapse'     => lang('Ragnos.a11y_collapse'),
        'back'         => lang('Ragnos.Ragnos_back'),
        'editor'       => lang('Ragnos.editor'),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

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