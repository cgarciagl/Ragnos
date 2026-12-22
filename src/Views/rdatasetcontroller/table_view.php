<?php
$controllerUniqueID = uniqid($controller_name);
$tableController    = $controller_name;
$clase              = mapClassToURL($controller_class);
?>

<div id="<?= $controllerUniqueID ?>" class="card  card-primary card-outline shadow-lg Ragnos-widget" data-idactivo=""
    data-preselect="">

    <?php if ($title): ?>
            <div class="card-header text-center">
                <h3 class="card-title">
                    <?= $title; ?>
                </h3>
                <div class="card-tools"> <button type="button" class="btn btn-tool" data-lte-toggle="card-maximize"> <i
                            data-lte-icon="maximize" class="bi bi-fullscreen"></i> <i data-lte-icon="minimize"
                            class="bi bi-fullscreen-exit"></i> </button> </div>
            </div>
    <?php endif; ?>

    <div id="<?= $controllerUniqueID ?>tabs" class="card-body">
        <div>
            <ul class="nav nav-tabs" role="tablist" id="<?= $controllerUniqueID ?>ultabs">
                <li class="nav-item" role="presentation">
                    <button class="nav-link" data-bs-target="#<?= $controllerUniqueID ?>_Form" data-bs-toggle="tab"
                        id="tab_<?= $controllerUniqueID ?>_Form" type="button" role="tab"
                        aria-controls="<?= $controllerUniqueID ?>_Form" aria-selected="false">
                        <i class="bi bi-pencil"></i>&nbsp;
                        <?= lang('Ragnos.Ragnos_form_label') ?>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" data-bs-target="#<?= $controllerUniqueID ?>_Tablediv"
                        data-bs-toggle="tab" id="tab_<?= $controllerUniqueID ?>_Table" type="button" role="tab"
                        aria-controls="<?= $controllerUniqueID ?>_Tablediv" aria-selected="true">
                        <i class="bi bi-table"></i>&nbsp;
                        <?= lang('Ragnos.Ragnos_table_label') ?>
                    </button>
                </li>
            </ul>
        </div>
        <div class="tab-content">
            <div id="<?= $controllerUniqueID ?>_Tablediv" class="tablediv tab-pane show active p-3" role="tabpanel"
                aria-labelledby="tab_<?= $controllerUniqueID ?>_Table">
                <!-- Toolbar & Filters -->
                <div
                    class="d-flex flex-wrap justify-content-between align-items-center mb-3 p-2 px-3 bg-body-secondary rounded-3 border shadow-sm">
                    <div id="<?= $controllerUniqueID ?>_combo" class="d-flex align-items-center gap-2 mb-2 mb-lg-0">
                        <span class="fw-bold text-secondary text-uppercase small">
                            <i class="bi bi-funnel me-1"></i><?= lang('Ragnos.Ragnos_in') ?>:
                        </span>
                        <div style="min-width: 200px;">
                            <?php
                            // Primero, construye el array de opciones a partir de tus datos
                            $options = [];
                            foreach ($tablefields as $fieldItem) {
                                // Cada elemento del array de opciones debe tener el 'valueField' y el 'textField'
                                $options[] = [
                                    'value' => $fieldItem,
                                    'label' => $fieldlist[$fieldItem]->getLabel()
                                ];
                            }

                            // Opcional: añade la opción 'all' al inicio del array
                            array_unshift($options, [
                                'value' => '',
                                'label' => lang('Ragnos.Ragnos_all')
                            ]);

                            echo arrayToSelect(
                                $controllerUniqueID . '_sel', // Nombre del campo
                                $options,                     // El array de opciones que creamos
                                'value',                      // La clave para el valor de la opción
                                'label',                      // La clave para el texto de la opción
                                null,                         // No hay valor preseleccionado
                                [
                                    'id'         => $controllerUniqueID . '_sel',
                                    'aria-label' => lang('Ragnos.Ragnos_search') . ' ' . lang('Ragnos.Ragnos_in'),
                                    'class'      => 'form-select form-select-sm shadow-sm'
                                ]
                            );
                            ?>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($modelo->canInsert): ?>
                            <button id="btn_<?= $controllerUniqueID ?>_New" class="toolbtn btn btn-primary shadow-sm"
                                title="<?= lang('Ragnos.Ragnos_new_record_tooltip') ?>">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        <?php endif; ?>

                        <?php if ($modelo->allowedImportTypes() !== []): ?>
                            <?php
                            $importTexts = [];
                            foreach (['title', 'choose', 'hint', 'column', 'field', 'ignore', 'rows', 'validate', 'run', 'valid', 'done', 'has_errors', 'download_errors', 'row', 'message', 'type', 'keys', 'key', 'keys_hint', 'summary_valid', 'summary_done', 'copy_confirm', 'delete_confirm'] as $key) {
                                $importTexts[lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $key))))] = lang('Ragnos.Ragnos_import_' . $key);
                            }
                            $importTexts['download']  = $importTexts['downloadErrors'];
                            ?>
                            <button id="btn_<?= $controllerUniqueID ?>_Import" class="toolbtn btn btn-outline-secondary shadow-sm"
                                title="<?= lang('Ragnos.Ragnos_import_tooltip') ?>"
                                data-texts="<?= esc(json_encode($importTexts, JSON_UNESCAPED_UNICODE), 'attr') ?>">
                                <i class="bi bi-upload"></i>
                            </button>
                        <?php endif; ?>

                        <?php if (!empty($bulkActions)): ?>
                            <div class="dropdown" id="<?= $controllerUniqueID ?>_bulk">
                                <button type="button" class="btn btn-outline-secondary shadow-sm dropdown-toggle d-inline-flex align-items-center gap-1" data-bs-toggle="dropdown"
                                    aria-expanded="false" disabled title="<?= lang('Ragnos.Ragnos_bulk_selected') ?>" aria-label="<?= lang('Ragnos.Ragnos_bulk_selected') ?>">
                                    <i class="bi bi-check2-square"></i>
                                    <span class="badge text-bg-primary" data-role="bulk-count">0</span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow">
                                    <?php foreach ($bulkActions as $name => $action): ?>
                                        <li>
                                            <button type="button" class="dropdown-item<?= $name === 'delete' ? ' text-danger' : '' ?>"
                                                data-bulk-action="<?= esc($name, 'attr') ?>"
                                                data-label="<?= esc($action['label'], 'attr') ?>"
                                                data-confirm="<?= esc((string) $action['confirm'], 'attr') ?>">
                                                <i class="bi <?= esc($action['icon'], 'attr') ?> me-2"></i><?= esc($action['label']) ?>
                                            </button>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <?php
                        // Botón Filtros: condiciones por campo y filtros guardados por usuario.
                        $filterFields = [];
                        foreach ($tablefields as $fieldName) {
                            $fieldItem = $fieldlist[$fieldName];
                            $rules     = (string) $fieldItem->getRules();
                            $kind      = match (true) {
                                $fieldItem->getType() === 'dropdown'                                          => 'dropdown',
                                in_array($fieldItem->getType(), ['date', 'datetime'], true)                   => 'date',
                                (bool) preg_match('/\b(numeric|integer|decimal|money|is_natural)\b/', $rules) => 'number',
                                default                                                                       => 'text',
                            };
                            $filterFields[] = ['name' => $fieldName, 'label' => (string) $fieldItem->getLabel(), 'kind' => $kind]
                                + ($kind === 'dropdown' ? ['options' => (object) $fieldItem->getOptions()] : []);
                        }
                        $filterTexts = [];
                        foreach (['button', 'saved', 'none', 'conditions', 'save', 'clear', 'name_prompt', 'saved_ok', 'delete', 'delete_confirm', 'apply', 'add', 'field', 'op', 'value', 'nothing', 'bad_name',
                            'op_eq', 'op_ne', 'op_lt', 'op_le', 'op_gt', 'op_ge', 'op_contains', 'op_empty', 'op_notempty'] as $key) {
                            $filterTexts[lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $key))))] = lang('Ragnos.filters_' . $key);
                        }
                        $filterTexts += ['cancel' => lang('Ragnos.Ragnos_cancel'), 'yes' => lang('Ragnos.Ragnos_yes'), 'no' => lang('Ragnos.Ragnos_no'), 'saveButton' => lang('Ragnos.Ragnos_accept')];
                        ?>
                        <div class="dropdown" id="<?= $controllerUniqueID ?>_filters" data-role="ragnos-filters"
                            data-fields="<?= esc(json_encode($filterFields, JSON_UNESCAPED_UNICODE), 'attr') ?>"
                            data-texts="<?= esc(json_encode($filterTexts, JSON_UNESCAPED_UNICODE), 'attr') ?>">
                            <button type="button" class="btn btn-outline-secondary shadow-sm dropdown-toggle d-inline-flex align-items-center gap-1"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="<?= esc(lang('Ragnos.filters_button'), 'attr') ?>" aria-label="<?= esc(lang('Ragnos.filters_button'), 'attr') ?>">
                                <i class="bi bi-funnel"></i>
                                <span class="badge text-bg-light" data-role="filters-count" hidden>0</span>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow" style="min-width: 260px;"></ul>
                        </div>

                        <button id="btn_<?= $controllerUniqueID ?>_Refresh"
                            class="toolbtn btn btn-outline-secondary shadow-sm"
                            title="<?= lang('Ragnos.Ragnos_refresh_data_tooltip') ?>">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>

                        <?php if ($modelo->grantedActions === null || in_array('export', $modelo->grantedActions, true)): ?>
                            <a href="<?= site_url($clase . '/genericAdvancedReport') ?>"
                                class="toolbtn btn btn-outline-secondary shadow-sm"
                                title="<?= lang('Ragnos.Ragnos_advanced_report_tooltip') ?>">
                                <i class="bi bi-printer"></i>
                            </a>
                        <?php endif; ?>

                        <span class="Ragnos-searchingtitle" id="<?= $controllerUniqueID ?>_searching_title"></span>
                    </div>
                </div>

                <p class="visually-hidden" id="<?= $controllerUniqueID ?>_keys"><?= lang('Ragnos.a11y_grid_keys') ?></p>

                <!-- Table -->
                <div class="table-responsive shadow-sm rounded border">
                    <table class="Ragnos_table table table-hover table-striped mb-0 align-middle"
                        id="<?= $controllerUniqueID ?>_table"
                        aria-label="<?= esc(strip_tags((string) $title), 'attr') ?>" aria-describedby="<?= $controllerUniqueID ?>_keys">
                        <thead class="bg-body-secondary">
                            <tr>
                                <?php foreach ($tablefields as $fieldItem): ?>
                                        <th class="text-secondary text-uppercase small py-3 fw-bold border-bottom-0">
                                            <?= $fieldlist[$fieldItem]->getLabel(); ?>
                                        </th>
                                <?php endforeach; ?>
                                <th width="30px" class="border-bottom-0">
                                    <span class="visually-hidden"><?= lang('Ragnos.a11y_actions') ?></span>
                                    <?php if (!empty($bulkActions)): ?>
                                        <input type="checkbox" class="form-check-input" data-role="bulk-all"
                                            aria-label="<?= lang('Ragnos.Ragnos_bulk_select_all') ?>" title="<?= lang('Ragnos.Ragnos_bulk_select_all') ?>">
                                    <?php endif; ?>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                        <tfoot>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div id="<?= $controllerUniqueID ?>_Form" class="tab-pane " role="tabpanel"
                aria-labelledby="tab_<?= $controllerUniqueID ?>_Form">
                <div id="<?= $controllerUniqueID ?>_FormContent" class="Ragnos-formcontent"></div>
                <div class="card-footer">
                    <button class='btn btn-success' id="<?= $controllerUniqueID ?>btn_ok">
                        <i class="bi bi-check-lg"></i>&nbsp;
                        <?= lang('Ragnos.Ragnos_accept') ?>
                    </button>
                    <button class='btn btn-secondary' id="<?= $controllerUniqueID ?>btn_cancel">
                        <i class="bi bi-arrow-counterclockwise"></i>&nbsp;
                        <?= lang('Ragnos.Ragnos_cancel') ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<?= view(
    'Ragnos\Views\rdatasetcontroller/table_view_js',
    [
        'controllerUniqueID' => $controllerUniqueID,
        'tableController'    => $tableController,
        'title'              => $title ?? $tableController,
        'clase'              => $clase,
        'hasdetails'         => $hasdetails,
        'master'             => $master,
        'detailAncestors'    => $detailAncestors ?? [],
        'sortingField'       => $sortingField,
        'sortingDir'         => $sortingDir,
        'bulkActions'        => $bulkActions ?? [],
    ]
);
?>