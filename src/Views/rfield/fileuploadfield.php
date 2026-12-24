<div class="divfield col-sm-3 mb-2">
    <label class="form-label" for="<?= $name ?>"><?= $label ?></label>
    <div class="position-relative" id='group_<?= $name ?>'>
        <div class="p-4 text-center border rounded bg-body-secondary"
            style="border: 2px dashed var(--bs-border-color, #ccc) !important; position: relative;"
            ondragover="this.style.borderColor='var(--bs-primary, #0d6efd)'; event.preventDefault();"
            ondragleave="this.style.borderColor='var(--bs-border-color, #ccc)';"
            ondrop="this.style.borderColor='var(--bs-border-color, #ccc)';">

            <input type="file" class="position-absolute top-0 start-0 w-100 h-100 opacity-0" style="cursor: pointer;"
                id="<?= $name ?>" name="<?= $name ?>" <?php if (!empty($accept)): ?>accept="<?= esc($accept) ?>" <?php endif; ?>data-valueant="<?= esc($value) ?>" <?= $extra_attributes ?? '' ?>
                onchange="updateFileBox_<?= $name ?>(this)">

            <input type="hidden" name="Ragnos_current_<?= $name ?>" value="<?= esc($value) ?>">

            <div id="placeholder_<?= $name ?>">
                <?php if (!empty($value)): ?>
                    <div class="mb-2 fs-2">📄</div>
                    <?php
                        // El valor puede ser la ruta pública del archivo o la URL
                        // de descarga de un campo privado. Se muestra como enlace
                        // solo si su esquema es seguro (http/https o una ruta
                        // relativa), nunca javascript: u otros.
                        $fileScheme = parse_url((string) $value, PHP_URL_SCHEME);
                        $fileSafe   = $fileScheme === null || in_array(strtolower((string) $fileScheme), ['http', 'https'], true);
                    ?>
                    <?php if ($fileSafe): ?>
                        <a class="text-break fw-bold" href="<?= esc($value, 'attr') ?>" target="_blank" rel="noopener" download><?= lang('Ragnos.Ragnos_download_file') ?></a>
                    <?php else: ?>
                        <div class="text-break fw-bold"><?= esc($value) ?></div>
                    <?php endif; ?>
                    <div class="small text-muted mt-1"><?= lang('Ragnos.Ragnos_upload_replace') ?></div>
                <?php else: ?>
                    <div class="mb-2 fs-2">📂</div>
                    <div class="fw-bold"><?= lang('Ragnos.Ragnos_upload_drop_file') ?></div>
                    <div class="small text-muted"><?= lang('Ragnos.Ragnos_upload_click_browse') ?></div>
                <?php endif; ?>
            </div>

            <div id="new_file_info_<?= $name ?>" class="d-none">
                <div class="mb-2 fs-2 text-primary">🆕</div>
                <div class="text-break fw-bold text-primary" id="new_filename_<?= $name ?>"></div>
            </div>
        </div>

        <?php if (!empty($value)): ?>
            <div class="mt-1">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="delete_<?= $name ?>" name="delete_<?= $name ?>"
                        value="1">
                    <label class="form-check-label text-danger small" for="delete_<?= $name ?>">
                        <?= lang('Ragnos.Ragnos_remove_current_file') ?>
                    </label>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script>
        function updateFileBox_<?= $name ?>(input) {
            var placeholder = document.getElementById('placeholder_<?= $name ?>');
            var newInfo = document.getElementById('new_file_info_<?= $name ?>');
            var newName = document.getElementById('new_filename_<?= $name ?>');
            var delCheck = document.getElementById('delete_<?= $name ?>');

            if (input.files && input.files[0]) {
                placeholder.classList.add('d-none');
                newInfo.classList.remove('d-none');
                newName.textContent = input.files[0].name;
                if (delCheck) {
                    delCheck.checked = false;
                    delCheck.parentElement.style.display = 'none'; // Ocultar opción borrar si se reemplaza
                }
            } else {
                // Revert
                placeholder.classList.remove('d-none');
                newInfo.classList.add('d-none');
                if (delCheck) {
                    delCheck.parentElement.style.display = 'block';
                }
            }
        }
    </script>
</div>