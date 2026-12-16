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
                $uniqueTabId = md5($formCardId . '_' . ($primaryKey ?? '') . '_' . ($primaryKeyValue ?? ''));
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
        // Detectar si este formulario está dentro de una sección de "Detalles":
        // el aviso amarillo solo aparece cuando el usuario modifica algún campo
        // (y desaparece si revierte al valor inicial). Se inserta al final de la
        // tarjeta para no desplazar los campos mientras escribe.
        const formCard = document.getElementById('<?= $formCardId ?>');
        const drawer = formCard?.closest('#ragnosDetailDrawer');
        if (formCard && (drawer || formCard.closest('[id^="detalle"]'))) {
            const button = drawer
                ? drawer.querySelector('#ragnosDetailDrawer_ok')
                : formCard.closest('.tab-pane')?.querySelector('.card-footer [id$="btn_ok"]');
            const form = formCard.querySelector('form');
            if (button && !button.hidden && form) {
                const origBtnHtml = button.innerHTML;
                const readFieldValue = (el) => {
                    if (el.type === 'checkbox' || el.type === 'radio') return el.checked ? '1' : '0';
                    return el.value ?? '';
                };
                const getTrackableFields = () => Array.from(form.querySelectorAll('input, select, textarea'))
                    .filter((el) => el.name && el.type !== 'hidden' && !el.disabled);

                const initialValues = new Map();
                getTrackableFields().forEach((el) => initialValues.set(el, readFieldValue(el)));

                const isDirty = () => {
                    for (const [el, initVal] of initialValues.entries()) {
                        if (readFieldValue(el) !== initVal) return true;
                    }
                    return false;
                };

                const setDetailDirty = (dirty) => {
                    const existingAlert = formCard.querySelector('.alert-detail-form');
                    if (dirty) {
                        formCard.dataset.dirty = '1';
                        formCard.classList.remove('border-0', 'shadow-sm');
                        formCard.classList.add('border-warning', 'border-3', 'shadow');
                        if (!existingAlert) {
                            const htmlAlert = `
                            <div class="alert alert-warning d-flex align-items-center mb-0 alert-detail-form py-2 px-3" style="border-top-left-radius: 0; border-top-right-radius: 0;">
                                <i class="bi bi-exclamation-triangle-fill fs-5 me-2"></i>
                                <div class="small">
                                    <strong class="text-body"><?= lang('Ragnos.Ragnos_detail_form_alert_title') ?></strong>
                                    <span class="text-body ms-1"><?= lang('Ragnos.Ragnos_detail_form_alert_text') ?></span>
                                </div>
                            </div>`;
                            formCard.insertAdjacentHTML('beforeend', htmlAlert);
                        }
                        button.classList.remove('btn-success');
                        button.classList.add('btn-warning', 'fw-bold', 'text-dark', 'border-dark');
                        button.innerHTML = '<i class="bi bi-check-lg"></i>&nbsp; <?= lang('Ragnos.Ragnos_accept_and_save_detail') ?>';
                    } else {
                        delete formCard.dataset.dirty;
                        formCard.classList.remove('border-warning', 'border-3', 'shadow');
                        if (existingAlert) existingAlert.remove();
                        button.classList.remove('btn-warning', 'fw-bold', 'text-dark', 'border-dark');
                        button.classList.add('btn-success');
                        button.innerHTML = origBtnHtml;
                    }
                };

                const onFieldChange = () => setDetailDirty(isDirty());
                form.addEventListener('input', onFieldChange);
                form.addEventListener('change', onFieldChange);
            }
        }
        <?php endif; ?>
    });
</script>

<?php
// Pestañas debajo del formulario: el resumen (_customFormDataFooter, si el
// maestro tiene detalles) y los detalles que el usuario puede ver.
$detailTabs      = $detailTabs ?? [];
$detailAncestors = $detailAncestors ?? [];
$panes           = [];
if (! empty($summaryTab)) {
    $panes[] = ['kind' => 'summary', 'title' => $summaryTab['title'], 'html' => $summaryTab['html']];
}
foreach ($detailTabs as $index => $tab) {
    $panes[] = ['kind' => 'detail', 'title' => $tab['title'] ?: lang('Ragnos.details'), 'index' => $index, 'url' => $tab['url']];
}
?>
<?php if ($panes !== []):
    $detailsUid = substr(md5($formCardId . '_' . $primaryKey . '_' . $primaryKeyValue), 0, 12);
    $detailsId  = 'det_' . $detailsUid;
    $paneBody   = static function (array $pane) use ($detailsUid): string {
        return $pane['kind'] === 'summary'
            ? '<div data-role="ragnos-summary-tab">' . $pane['html'] . '</div>'
            : '<div id="detalle_' . $detailsUid . '_' . $pane['index'] . '"></div>';
    };
    ?>
    <hr />
    <div class="row clearfix" id="panel_<?= $detailsUid ?>">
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
            let detailAncestors = <?= json_encode(implode(',', $detailAncestors), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            // En un alta ('new') todavía no hay maestro: el detalle se muestra al
            // guardar. Antes se cargaba con maestro 'new' y PostgreSQL fallaba
            // con WHERE "orderNumber" = 'new' en una columna entera.
            if (primaryKeyValue === '' || primaryKeyValue === 'new') {
                document.getElementById("panel_<?= $detailsUid ?>")?.remove();
            } else {
                <?php foreach ($detailTabs as $index => $tab): ?>
                    RagnosUtils.showControllerTableIn('#detalle_<?= $detailsUid ?>_<?= $index ?>', '<?= $tab['url'] ?>', primaryKeyValue, detailAncestors);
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
