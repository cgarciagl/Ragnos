<?php $formCardId = 'form_card_' . uniqid(); ?>
<div class="card" id="<?= $formCardId ?>">
    <div class="card-body">
        <form class="" role="form" method='post' onsubmit='return false;'>
            <input type="hidden" name="Ragnos_action" value="<?= $primaryKeyValue === 'new' ? 'insert' : 'update' ?>">
            <?php
            // Agrupar campos por pestañas o secciones: la opción 'tab' de cada
            // campo, o setFieldGroups() (que asigna esa opción y fija el orden).
            $groupOrder  = $groupOrder ?? [];
            $groupLayout = ($groupLayout ?? 'tabs') === 'sections' ? 'sections' : 'tabs';
            $ungrouped   = [];
            $hiddenFree  = []; // ocultos sin grupo: van fuera, para no crear una pestaña "General" vacía
            $groups      = array_fill_keys($groupOrder, []);
            foreach ($fields as $fieldItem) {
                $tabName = method_exists($fieldItem, 'getTab') ? $fieldItem->getTab() : null;
                if ($tabName !== null && $tabName !== '') {
                    $groups[$tabName][] = $fieldItem;
                } elseif ($fieldItem instanceof \Ragnos\Models\Fields\RIdField || (method_exists($fieldItem, 'getType') && $fieldItem->getType() === 'hidden')) {
                    $hiddenFree[] = $fieldItem;
                } else {
                    $ungrouped[] = $fieldItem;
                }
            }
            $groups = array_filter($groups);
            if ($groups !== []) {
                foreach ($hiddenFree as $fieldItem) {
                    echo $fieldItem->constructControl();
                }
            }

            if ($groups === []) {
                // Sin grupos: todos los campos en una sola cuadrícula, como siempre.
                ?>
                <div class="row">
                    <?php foreach ($fields as $fieldItem): ?>
                        <?= $fieldItem->constructControl() ?>
                    <?php endforeach; ?>
                </div>
                <?php
            } elseif ($groupLayout === 'sections') {
                // Secciones apiladas: los campos sin grupo van primero, sin título.
                ?>
                <?php if ($ungrouped !== []): ?>
                    <div class="row">
                        <?php foreach ($ungrouped as $fieldItem): ?>
                            <?= $fieldItem->constructControl() ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php foreach ($groups as $groupName => $groupFields): ?>
                    <fieldset class="mt-2" data-role="ragnos-field-section">
                        <legend class="fs-6 fw-semibold text-body-secondary border-bottom pb-1 mb-2"><?= esc($groupName) ?></legend>
                        <div class="row">
                            <?php foreach ($groupFields as $fieldItem): ?>
                                <?= $fieldItem->constructControl() ?>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
                <?php
            } else {
                // Pestañas: los campos sin grupo van en "General", la primera.
                $tabs = $ungrouped !== [] ? ['General' => $ungrouped] : [];
                foreach ($groups as $groupName => $groupFields) {
                    $tabs[$groupName] = array_merge($tabs[$groupName] ?? [], $groupFields);
                }
                $uniqueTabId = isset($primaryKeyValue) ? md5($primaryKey . '_' . $primaryKeyValue) : uniqid();
                ?>
                <ul class="nav nav-tabs" id="myTab<?= $uniqueTabId ?>" role="tablist" data-role="ragnos-field-tabs">
                    <?php $loop = 0;
                    foreach ($tabs as $tabName => $tabFields):
                        $active      = ($loop === 0) ? 'active' : '';
                        $safeTabName = md5((string) $tabName) . $uniqueTabId; // md5: sin caracteres extraños en los ids
                        ?>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link <?= $active ?>" id="tab-<?= $safeTabName ?>" data-bs-toggle="tab"
                                data-bs-target="#pane-<?= $safeTabName ?>" type="button" role="tab"
                                aria-controls="pane-<?= $safeTabName ?>"
                                aria-selected="<?= ($loop === 0) ? 'true' : 'false' ?>"><?= esc((string) $tabName) ?></button>
                        </li>
                        <?php $loop++; endforeach; ?>
                </ul>

                <div class="tab-content pt-3" id="myTabContent<?= $uniqueTabId ?>">
                    <?php $loop = 0;
                    foreach ($tabs as $tabName => $tabFields):
                        $active      = ($loop === 0) ? 'show active' : '';
                        $safeTabName = md5((string) $tabName) . $uniqueTabId;
                        ?>
                        <div class="tab-pane fade <?= $active ?>" id="pane-<?= $safeTabName ?>" role="tabpanel"
                            aria-labelledby="tab-<?= $safeTabName ?>">
                            <div class="row">
                                <?php foreach ($tabFields as $fieldItem): ?>
                                    <?= $fieldItem->constructControl() ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php $loop++; endforeach; ?>
                </div>
                <?php
            }
            ?>
            <div id='group_general_error' class='general_error'></div>
        </form>
        <?php if (!empty($auditUrl)): ?>
            <div class="text-end lh-1 mt-n2 mb-n2">
                <a href="<?= esc($auditUrl, 'attr') ?>" target="_blank" rel="noopener" data-role="ragnos-audit-link"
                    class="ragnos-audit-link text-body-tertiary small text-decoration-none"
                    title="<?= esc(lang('Ragnos.audit_record_link'), 'attr') ?>" aria-label="<?= esc(lang('Ragnos.audit_record_link'), 'attr') ?>">
                    <i class="bi bi-clock-history" aria-hidden="true"></i>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
    onReady(() => {
        <?php use Ragnos\Controllers\Ragnos; ?>
        let currency = <?= json_encode((string) (Ragnos::config()->currency ?? 'USD')) ?>;
        let locale = <?= json_encode(str_replace('_', '-', (string) (Ragnos::config()->locale ?? 'es_MX'))) ?>;
        document.querySelectorAll('input[money]').forEach((input) => {
            if (input.value !== '') {
                input.value = moneyFormat(input.value, currency, locale);
            }
        });

        <?php if ($canSave ?? true): ?>
        // Detectar si este formulario está dentro de una sección de "Detalles"
        const formCard = document.getElementById('<?= $formCardId ?>');
        if (formCard.closest('[id^="detalle"]')) {
            // Solo destacar y mostrar el aviso si el botón de guardar está visible
            const button = formCard.closest('.tab-pane')?.querySelector('.card-footer [id$="btn_ok"]');
            if (button && !button.hidden) {
                // Añadir estilos para destacar la tarjeta
                formCard.classList.remove('border-0', 'shadow-sm');
                formCard.classList.add('border-warning', 'border-3', 'shadow');

                // Agregar alerta solo si no se ha agregado antes
                if (!formCard.querySelector('.alert-detail-form')) {
                    let htmlAlert = `
                    <div class="alert alert-warning d-flex align-items-center mb-0 alert-detail-form shadow-sm" style="border-bottom-left-radius: 0; border-bottom-right-radius: 0;">
                        <i class="bi bi-info-circle-fill fs-3 me-3"></i>
                        <div>
                            <h5 class="mb-1 text-body fw-bold"><?= lang('Ragnos.Ragnos_detail_form_alert_title') ?></h5>
                            <p class="mb-0 text-body"><?= lang('Ragnos.Ragnos_detail_form_alert_text') ?></p>
                        </div>
                    </div>`;
                    formCard.insertAdjacentHTML('afterbegin', htmlAlert);

                    // Resaltar el botón de Aceptar propio de esta pestaña
                    button.classList.remove('btn-success');
                    button.classList.add('btn-warning', 'fw-bold', 'text-dark', 'border-dark');
                    button.innerHTML = '<i class="bi bi-check-lg"></i>&nbsp; <?= lang('Ragnos.Ragnos_accept_and_save_detail') ?>';
                }
            }
        }
        <?php endif; ?>
    });
</script>

<?php
// Pestañas debajo del formulario: el resumen (_customFormDataFooter, si el
// maestro tiene detalles) y los detalles que el usuario puede ver.
$detailTabs = $detailTabs ?? [];
$panes      = [];
if (! empty($summaryTab)) {
    $panes[] = ['kind' => 'summary', 'title' => $summaryTab['title'], 'html' => $summaryTab['html']];
}
foreach ($detailTabs as $index => $tab) {
    $panes[] = ['kind' => 'detail', 'title' => $tab['title'] ?: lang('Ragnos.details'), 'index' => $index, 'url' => $tab['url']];
}
?>
<?php if ($panes !== []):
    $detailsId = 'det_' . preg_replace('/[^A-Za-z0-9_]/', '_', $primaryKey . '_' . $primaryKeyValue);
    $paneBody  = static function (array $pane) use ($primaryKey, $primaryKeyValue): string {
        return $pane['kind'] === 'summary'
            ? '<div data-role="ragnos-summary-tab">' . $pane['html'] . '</div>'
            : '<div id="detalle' . $primaryKey . '_' . $primaryKeyValue . '_' . $pane['index'] . '"></div>';
    };
    ?>
    <hr />
    <div class="row clearfix" id="panel<?= $primaryKey ?>_<?php echo $primaryKeyValue; ?>">
        <div class="card shadow-sm border-secondary">
            <?php if (count($panes) == 1): ?>
                <div class="card-header pt-3 bg-body-secondary">
                    <h5 class="card-title mb-0">
                        <strong><?= esc($panes[0]['title']) ?></strong>
                    </h5>
                </div>
                <div class="card-body">
                    <?= $paneBody($panes[0]) ?>
                </div>
            <?php else: ?>
                <div class="card-header pt-3 bg-body-secondary">
                    <ul class="nav nav-tabs card-header-tabs" id="<?= $detailsId ?>_tabs" role="tablist" data-role="ragnos-detail-tabs">
                        <?php foreach ($panes as $index => $pane): ?>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link <?= $index === 0 ? 'active' : '' ?>" id="<?= $detailsId ?>_tab<?= $index ?>"
                                    data-bs-toggle="tab" data-bs-target="#<?= $detailsId ?>_pane<?= $index ?>" type="button" role="tab"
                                    data-kind="<?= $pane['kind'] ?>"
                                    aria-controls="<?= $detailsId ?>_pane<?= $index ?>"
                                    aria-selected="<?= $index === 0 ? 'true' : 'false' ?>">
                                    <?php if ($pane['kind'] === 'summary'): ?><i class="bi bi-bar-chart-line me-1"></i><?php endif ?>
                                    <strong><?= esc($pane['title']) ?></strong>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content">
                        <?php foreach ($panes as $index => $pane): ?>
                            <div class="tab-pane fade <?= $index === 0 ? 'show active' : '' ?>" id="<?= $detailsId ?>_pane<?= $index ?>"
                                role="tabpanel" aria-labelledby="<?= $detailsId ?>_tab<?= $index ?>">
                                <?= $paneBody($pane) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        onReady(() => {
            let primaryKeyValue = '<?php echo $primaryKeyValue; ?>';
            // En un alta ('new') todavía no hay maestro: el detalle se muestra al
            // guardar. Antes se cargaba con maestro 'new' y PostgreSQL fallaba
            // con WHERE "orderNumber" = 'new' en una columna entera.
            if (primaryKeyValue === '' || primaryKeyValue === 'new') {
                document.getElementById("panel<?= $primaryKey ?>_<?php echo $primaryKeyValue; ?>")?.remove();
            } else {
                <?php foreach ($detailTabs as $index => $tab): ?>
                    RagnosUtils.showControllerTableIn('#detalle<?= $primaryKey ?>_<?php echo $primaryKeyValue; ?>_<?= $index ?>', '<?= $tab['url'] ?>', primaryKeyValue);
                <?php endforeach; ?>
                // Una grilla que se dibujó en una pestaña oculta recalcula sus
                // columnas al mostrarse (y las gráficas del resumen, su tamaño).
                document.querySelectorAll('#<?= $detailsId ?>_tabs button[data-bs-toggle="tab"]').forEach((button) => {
                    button.addEventListener('shown.bs.tab', () => {
                        if (typeof DataTable !== 'undefined' && DataTable.tables) {
                            DataTable.tables({ visible: true, api: true }).columns.adjust();
                        }
                        window.dispatchEvent(new Event('resize'));
                    });
                });
            }
        });
    </script>
<?php endif; ?>
