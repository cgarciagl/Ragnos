<script type="text/javascript">
    // Parámetros de cada petición de este dataset: el token CSRF y, en un
    // detalle, su propio maestro. Antes se guardaba Ragnos_master en el objeto
    // global Ragnos_csrf sólo al abrir el formulario, así que borrar un detalle
    // sin abrirlo (o tras abrir el de otra orden) mandaba un maestro vacío o
    // equivocado y _filters() ocultaba el registro.
    function <?= $controllerUniqueID ?>requestParams(extra = {}) {
        const params = { ...(globalThis.Ragnos_csrf || {}), ...extra };
        delete params.Ragnos_master;
        delete params.Ragnos_ancestors;
        <?php if ($master): ?>
            params.Ragnos_master = <?= json_encode((string) $master, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        <?php endif; ?>
        <?php if (! empty($detailAncestors)): ?>
            params.Ragnos_ancestors = <?= json_encode(implode(',', $detailAncestors), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        <?php endif; ?>
        return params;
    }

    let <?= $controllerUniqueID ?>focusRow = false;

    function <?= $controllerUniqueID ?>getDataTable() {
        const table = document.getElementById('<?= $controllerUniqueID ?>_table');
        return table.ragnosDataTable || new DataTable.Api(table);
    }

    function <?= $controllerUniqueID ?>refreshAjax() {
        // Al volver del formulario con el teclado, el foco regresa al renglón.
        <?= $controllerUniqueID ?>focusRow = Ragnos.A11y.usingKeyboard;
        const widget = document.getElementById('<?= $controllerUniqueID ?>');
        const table = document.getElementById('<?= $controllerUniqueID ?>_table');
        const rows = Array.from(table.tBodies[0]?.rows || []);
        widget.dataset.preselect = rows.indexOf(table.tBodies[0]?.querySelector('.Ragnos_selected_row'));
        const dataTable = <?= $controllerUniqueID ?>getDataTable();
        dataTable.ajax.reload(null, false);

        const onChange = window['_<?= $tableController ?>OnChange'];
        if (typeof onChange === 'function') onChange(dataTable);
    }

    document.getElementById('<?= $controllerUniqueID ?>btn_cancel').addEventListener('click', (event) => {
        event.preventDefault();
        document.getElementById('tab_<?= $controllerUniqueID ?>_Table').click();
        <?= $controllerUniqueID ?>refreshAjax();
    });

    function <?= $controllerUniqueID ?>isDetailWidget() {
        return Boolean(document.getElementById('<?= $controllerUniqueID ?>')?.closest('[id^="detalle"], #ragnosDetailDrawer'));
    }

    // Control visible de un campo: en un dropdown es el buscador de Tom Select.
    function <?= $controllerUniqueID ?>fieldControl(form, field) {
        const control = form.querySelector(`#${CSS.escape(field)}`) || form.querySelector(`[name="${CSS.escape(field)}"]:not([type="hidden"])`)
            || form.querySelector(`#group_${CSS.escape(field)} :is(input:not([type="hidden"]), select, textarea)`);
        return control?.tomselect?.control_input || control;
    }

    function <?= $controllerUniqueID ?>submitForm(form, inDrawer = false, resolved = null) {
        if (!form) return;
        const container = form.closest('.ragnos-drawer-frame') || document.getElementById('<?= $controllerUniqueID ?>');

        const formData = new FormData(form);
        form.querySelectorAll('input[type="datetime-local"]').forEach((input) => {
            if (input.name && input.value) formData.set(input.name, input.value.replace('T', ' '));
        });
        form.querySelectorAll('input[money]').forEach((input) => {
            if (input.value !== '') formData.set(input.name, moneyToNumber(input.value));
        });
        // Un control que nadie tocó envía el valor original: si no, el formato
        // contaba como cambio y pisaba lo que otro usuario guardó mientras tanto.
        form.querySelectorAll('[data-valueshown][data-valueant]').forEach((control) => {
            if (control.name && !control.disabled && control.value !== '' && control.value === control.dataset.valueshown) {
                formData.set(control.name, control.dataset.valueant);
            }
        });
        form.querySelectorAll('[data-valueant]').forEach((control) => {
            if (control.name) formData.append(`Ragnos_value_ant_${control.name}`, control.dataset.valueant || '');
        });
        // Conflicto ya resuelto por el usuario: su valor se guarda sobre el actual,
        // o el campo se queda con el actual. Ahora se parte de lo que hay en la base.
        resolved?.conflicts.forEach((conflict) => {
            const lookup = formData.has(`Ragnos_id_${conflict.field}`);
            const key = lookup ? `Ragnos_id_${conflict.field}` : conflict.field;
            formData.set(`Ragnos_value_ant_${key}`, conflict.current);
            if (resolved.keepMine) return;
            if (formData.get(key) instanceof File || formData.has(`delete_${conflict.field}`)) {
                formData.delete(key);
                formData.delete(`delete_${conflict.field}`);
                return;
            }
            formData.set(key, conflict.current);
            if (lookup) formData.set(conflict.field, conflict.currentText);
        });
        Object.entries(<?= $controllerUniqueID ?>requestParams()).forEach(([key, value]) => formData.append(key, value));

        form.querySelectorAll('[data-role="ragnos-invalid"]').forEach((control) => {
            ['aria-invalid', 'aria-describedby', 'data-role'].forEach((attribute) => control.removeAttribute(attribute));
        });
        form.querySelectorAll('.ui-state-error').forEach((error) => error.remove());
        container?.querySelectorAll('.has-error').forEach((group) => group.classList.remove('has-error'));

        uploadObject('<?= $clase ?>/formProcess', formData, (response, error) => {
            if (error) {
                console.error('Error submitting form:', error);
                Swal.fire({ icon: 'error', text: globalThis.Ragnos_lang?.saveFailed || "Error saving data." });
                return;
            }

            if (response.conflicts?.length) {
                <?= $controllerUniqueID ?>askConflict(response.conflicts).then((keepMine) => {
                    if (keepMine !== null) <?= $controllerUniqueID ?>submitForm(form, inDrawer, { conflicts: response.conflicts, keepMine });
                });
                return;
            }

            if (response.result !== 'ok') {
                // Errores por campo. Si el formulario tiene pestañas de campos, cada
                // pestaña con errores se marca y se abre la del primer error.
                form.querySelectorAll('[data-role="ragnos-field-tabs"] .ragnos-tab-error').forEach((mark) => mark.remove());
                let firstError = null;
                Object.entries(response.errors || {}).forEach(([field, errorMessage]) => {
                    if (field === 'general_error') return;
                    const group = form.querySelector(`#group_${CSS.escape(field)}`) || document.getElementById(`group_${field}`);
                    if (!group) return;
                    group.insertAdjacentHTML('beforeend', `<span class="ui-state-error badge text-bg-danger text-wrap text-start" id="error_${escapeHtml(field)}">${escapeHtml(String(errorMessage))}</span>`);
                    // El lector de pantalla lee el error al llegar al campo.
                    const input = <?= $controllerUniqueID ?>fieldControl(form, field);
                    if (input && !input.dataset.role && !input.hasAttribute('aria-describedby')) {
                        input.dataset.role = 'ragnos-invalid';
                        input.setAttribute('aria-invalid', 'true');
                        input.setAttribute('aria-describedby', `error_${field}`);
                    }
                    const tabPane = group.closest('.tab-content')?.closest('form') === form ? group.closest('.tab-pane') : null;
                    const tabButton = tabPane ? form.querySelector(`button[data-bs-target="#${CSS.escape(tabPane.id)}"]`) : null;
                    if (tabButton && !tabButton.querySelector('.ragnos-tab-error')) {
                        tabButton.insertAdjacentHTML('beforeend', ' <i class="bi bi-exclamation-circle-fill text-danger ragnos-tab-error" aria-hidden="true"></i>');
                    }
                    firstError ??= { field, tabButton };
                    group.classList.add('has-error');
                    shakeElement(group);
                });
                if (firstError) {
                    if (firstError.tabButton) bootstrap.Tab.getOrCreateInstance(firstError.tabButton).show();
                    <?= $controllerUniqueID ?>fieldControl(form, firstError.field)?.focus();
                }
                if (response.errors?.general_error) {
                    Swal.fire({ icon: 'error', text: response.errors.general_error });
                }
                return;
            }

            if (inDrawer && window.RagnosDetailDrawer) {
                <?php if ($hasdetails): ?>
                    if (response.insertedid) {
                        <?= $controllerUniqueID ?>openInDrawer(response.insertedid, true);
                    } else {
                        RagnosDetailDrawer.pop();
                    }
                <?php else: ?>
                    RagnosDetailDrawer.pop();
                <?php endif; ?>
            } else {
                <?php if ($hasdetails): ?>
                    if (response.insertedid) {
                        <?= $controllerUniqueID ?>getform(response.insertedid);
                    } else {
                        document.getElementById('tab_<?= $controllerUniqueID ?>_Table').click();
                        <?= $controllerUniqueID ?>refreshAjax();
                    }
                <?php else: ?>
                    document.getElementById('tab_<?= $controllerUniqueID ?>_Table').click();
                    <?= $controllerUniqueID ?>refreshAjax();
                <?php endif; ?>
            }

            showToast(
                response.insertedid
                    ? '<?= lang('Ragnos.Ragnos_record_inserted') ?>'
                    : '<?= lang('Ragnos.Ragnos_record_updated') ?>',
                'success'
            );
        });
    }

    // Otra persona cambió los mismos campos: true = guardar mi valor,
    // false = dejar el guardado, null = seguir editando.
    function <?= $controllerUniqueID ?>askConflict(conflicts) {
        const empty = `<span class="text-body-secondary fst-italic"><?= esc(lang('Ragnos.Ragnos_conflict_empty'), 'js') ?></span>`;
        const cell = (text) => (text === '' ? empty : escapeHtml(String(text)));
        const rows = conflicts.map((conflict) => `<tr><th scope="row">${escapeHtml(String(conflict.label))}</th><td class="text-break">${cell(conflict.currentText)}</td><td class="text-break">${cell(conflict.yoursText)}</td></tr>`).join('');
        return Swal.fire({
            icon: 'warning',
            title: '<?= esc(lang('Ragnos.Ragnos_conflict_title'), 'js') ?>',
            html: `<p><?= esc(lang('Ragnos.Ragnos_conflict_text'), 'js') ?></p>
                <div class="table-responsive"><table class="table table-sm text-start mb-0" data-role="ragnos-conflicts">
                <thead><tr><th scope="col"><?= esc(lang('Ragnos.Ragnos_conflict_field'), 'js') ?></th><th scope="col"><?= esc(lang('Ragnos.Ragnos_conflict_current'), 'js') ?></th><th scope="col"><?= esc(lang('Ragnos.Ragnos_conflict_yours'), 'js') ?></th></tr></thead>
                <tbody>${rows}</tbody></table></div>`,
            width: '42rem',
            showDenyButton: true,
            showCancelButton: true,
            focusCancel: true,
            confirmButtonColor: 'var(--bs-primary)',
            denyButtonColor: '#5c636a',
            cancelButtonColor: '#5c636a',
            confirmButtonText: '<?= esc(lang('Ragnos.Ragnos_conflict_keep_mine'), 'js') ?>',
            denyButtonText: '<?= esc(lang('Ragnos.Ragnos_conflict_keep_current'), 'js') ?>',
            cancelButtonText: '<?= esc(lang('Ragnos.Ragnos_conflict_keep_editing'), 'js') ?>'
        }).then((result) => (result.isConfirmed ? true : result.isDenied ? false : null));
    }

    document.getElementById('<?= $controllerUniqueID ?>btn_ok').addEventListener('click', (event) => {
        event.preventDefault();
        const widget = document.getElementById('<?= $controllerUniqueID ?>');
        const form = widget.querySelector('#<?= $controllerUniqueID ?>_FormContent form');
        <?= $controllerUniqueID ?>submitForm(form, false);
    });

    function <?= $controllerUniqueID ?>openInDrawer(id, replaceCurrent = false) {
        const canSave = String(id) === 'new'
            ? <?= ($modelo->canInsert ?? true) ? 'true' : 'false' ?>
            : <?= ($modelo->canUpdate ?? true) ? 'true' : 'false' ?>;
        const baseTitle = <?= json_encode((string) ($title ?? $tableController), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const suffix = String(id) === 'new' ? '<?= lang('Ragnos.Ragnos_new') ?>' : `#${id}`;
        const label = `${baseTitle} — ${suffix}`;

        const okBtnOrig = document.getElementById('<?= $controllerUniqueID ?>btn_ok');
        const cancelBtnOrig = document.getElementById('<?= $controllerUniqueID ?>btn_cancel');

        // Contexto del maestro para el breadcrumb (primer campo visible del formulario padre)
        const parentForm = document.getElementById('<?= $controllerUniqueID ?>')?.closest('[id^="panel_"]')?.previousElementSibling?.previousElementSibling?.querySelector('form')
            || document.querySelector('.tab-pane.active form');
        const parentFirstInput = parentForm ? Array.from(parentForm.querySelectorAll('input:not([type="hidden"]), select'))
            .find((el) => el.value && el.value.trim() !== '') : null;
        const parentCrumb = parentFirstInput
            ? (parentFirstInput.tagName === 'SELECT' ? parentFirstInput.options[parentFirstInput.selectedIndex]?.text : parentFirstInput.value.trim())
            : '';

        let frameEl = null;
        if (!replaceCurrent) {
            frameEl = RagnosDetailDrawer.push({
                title: label,
                crumb: label,
                parentCrumb,
                hasDetails: <?= $hasdetails ? 'true' : 'false' ?>,
                canSave,
                okLabel: okBtnOrig ? okBtnOrig.innerHTML : undefined,
                cancelLabel: cancelBtnOrig ? cancelBtnOrig.innerHTML : undefined,
                onSave: (frame) => <?= $controllerUniqueID ?>submitForm(frame.querySelector('form'), true),
                onAfterClose: () => <?= $controllerUniqueID ?>refreshAjax(),
            });
            frameEl.innerHTML = '<div class="text-center py-5 text-body-secondary"><div class="spinner-border spinner-border-sm me-2" role="status"></div><?= lang('Ragnos.Ragnos_loading') ?></div>';
        }

        getValue(`<?= $clase ?>/getFormData/${id}`, <?= $controllerUniqueID ?>requestParams(), (response, error) => {
            if (error || response === null) {
                console.error('Unable to load form:', error);
                Swal.fire({ icon: 'error', text: '<?= lang('Ragnos.Ragnos_server_error') ?>' });
                if (!replaceCurrent) RagnosDetailDrawer.pop();
                return;
            }
            if (replaceCurrent) {
                RagnosDetailDrawer.replaceTop(response, { title: label, crumb: label, canSave });
            } else if (frameEl) {
                setHtml(frameEl, response);
                frameEl.querySelectorAll('[readonly]').forEach((control) => control.classList.add('text-bg-info'));
                Ragnos.A11y.focusFirstField(frameEl);
            }
        });
    }

    function <?= $controllerUniqueID ?>getform(id) {
        if (<?= $controllerUniqueID ?>isDetailWidget() && window.RagnosDetailDrawer) {
            <?= $controllerUniqueID ?>openInDrawer(id, false);
            return;
        }
        const formContent = document.getElementById('<?= $controllerUniqueID ?>_FormContent');
        document.querySelectorAll('#<?= $controllerUniqueID ?>_Form > [data-role="ragnos-detail-panel"]').forEach((el) => el.remove());
        formContent.replaceChildren();
        formContent.hidden = true;
        // Sin permiso de alta o de edición, el formulario queda de consulta.
        document.getElementById('<?= $controllerUniqueID ?>btn_ok').hidden = String(id) === 'new'
            ? <?= ($modelo->canInsert ?? true) ? 'false' : 'true' ?>
            : <?= ($modelo->canUpdate ?? true) ? 'false' : 'true' ?>;

        getValue(`<?= $clase ?>/getFormData/${id}`, <?= $controllerUniqueID ?>requestParams(), (response, error) => {
            if (error || response === null) {
                formContent.hidden = false;
                console.error('Unable to load form:', error);
                Swal.fire({ icon: 'error', text: '<?= lang('Ragnos.Ragnos_server_error') ?>' });
                return;
            }
            setHtml(formContent, response);
            formContent.hidden = false;
            formContent.querySelectorAll('[readonly]').forEach((control) => control.classList.add('text-bg-info'));
            Ragnos.A11y.focusFirstField(formContent);
        });
    }

    document.querySelectorAll('#<?= $controllerUniqueID ?> button[data-bs-toggle="tab"]').forEach((button) => {
        button.addEventListener('show.bs.tab', (event) => {
            if (event.target.dataset.bsTarget !== '#<?= $controllerUniqueID ?>_Form') return;
            if (!<?= $controllerUniqueID ?>isDetailWidget() || !window.RagnosDetailDrawer) return;
            event.preventDefault();
            const widget = document.getElementById('<?= $controllerUniqueID ?>');
            let activeId = widget.dataset.idactivo || '';
            if (!activeId) {
                activeId = widget.querySelector('tbody tr td:last-child')?.dataset.idr || '';
                widget.dataset.idactivo = activeId;
            }
            if (activeId) <?= $controllerUniqueID ?>openInDrawer(activeId, false);
        });
        button.addEventListener('shown.bs.tab', (event) => {
            if (event.target.dataset.bsTarget !== '#<?= $controllerUniqueID ?>_Form') return;
            const widget = document.getElementById('<?= $controllerUniqueID ?>');
            let activeId = widget.dataset.idactivo || '';
            if (!activeId) {
                activeId = widget.querySelector('tbody tr td:last-child')?.dataset.idr || '';
                widget.dataset.idactivo = activeId;
            }
            <?= $controllerUniqueID ?>getform(activeId);
        });
    });

    <?= view(
        'Ragnos\Views\rdatasetcontroller/datatable_init',
        [
            'controllerUniqueID' => $controllerUniqueID,
            'tableController'    => $tableController,
            'clase'              => $clase,
            'sortingField'       => $sortingField,
            'sortingDir'         => $sortingDir
        ]
    ); ?>

    (() => {
        const widget = document.getElementById('<?= $controllerUniqueID ?>');
        const table = document.getElementById('<?= $controllerUniqueID ?>_table');
        const tbody = table.tBodies[0];
        const search = document.querySelector('#<?= $controllerUniqueID ?>_Tablediv .dt-search');
        const combo = document.getElementById('<?= $controllerUniqueID ?>_combo');
        search?.append(combo);
        search?.classList.add('d-flex', 'flex-wrap', 'justify-content-between', 'align-items-center', 'ps-4', 'bg-body-secondary', 'rounded', 'border-start', 'border-4', 'border-primary', 'shadow-sm');

        const selectRow = (row) => {
            Ragnos.A11y.markRow(tbody, row);
            widget.dataset.idactivo = row.querySelector('td:last-child')?.dataset.idr || '';
        };
        const openRow = (row) => {
            selectRow(row);
            if (!row.querySelector('td:last-child')?.classList.contains('dt-empty')) {
                document.getElementById('tab_<?= $controllerUniqueID ?>_Form').click();
            }
        };

        tbody.addEventListener('dblclick', (event) => {
            const row = event.target.closest('tr');
            if (row) openRow(row);
        });
        Ragnos.A11y.doubleTap(tbody, openRow);
        Ragnos.A11y.gridKeys(table, { select: selectRow, open: openRow });
        tbody.addEventListener('mousedown', (event) => {
            const row = event.target.closest('tr');
            if (row && !row.classList.contains('child')) selectRow(row);
        });

        tbody.addEventListener('click', (event) => {
            if (event.target.closest('[data-role="bulk-row"]')) return;
            const deleteCell = event.target.closest('.<?= $controllerUniqueID ?>deleteme');
            if (!deleteCell) return;
            event.preventDefault();
            event.stopPropagation();
            const row = deleteCell.closest('tr');
            row.classList.add('Ragnostodelete');

            Swal.fire({
                text: '<?= lang('Ragnos.Ragnos_delete_message') ?>',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'var(--bs-primary)',
                cancelButtonColor: '#d33',
                confirmButtonText: '<?= lang('Ragnos.Ragnos_yes') ?>',
                cancelButtonText: '<?= lang('Ragnos.Ragnos_no') ?>'
            }).then((result) => {
                if (!result.isConfirmed) {
                    row.classList.remove('Ragnostodelete');
                    return;
                }

                const request = <?= $controllerUniqueID ?>requestParams({ id: deleteCell.dataset.idr });
                getObject('<?= $clase . '/getRecordByAjax' ?>', request, (record, fetchError) => {
                    if (fetchError || !record) {
                        row.classList.remove('Ragnostodelete');
                        console.error('Unable to load record before deletion:', fetchError);
                        Swal.fire({ icon: 'error', text: '<?= lang('Ragnos.Ragnos_server_error') ?>' });
                        return;
                    }
                    <?php foreach ($fieldlist as $fieldItem): ?>
                        request.Ragnos_value_ant_<?= $fieldItem->getFieldName(); ?> = record.<?= $fieldItem->getFieldName(); ?>;
                    <?php endforeach; ?>
                    getObject('<?= $clase . '/ajaxdelete' ?>', request, (response, deleteError) => {
                        row.classList.remove('Ragnostodelete');
                        if (deleteError || !response) {
                            console.error('Unable to delete record:', deleteError);
                            Swal.fire({ icon: 'error', text: '<?= lang('Ragnos.Ragnos_server_error') ?>' });
                            return;
                        }
                        if (response.result !== 'ok') {
                            Swal.fire({ icon: 'error', text: response.errors?.general_error || '<?= lang('Ragnos.Ragnos_server_error') ?>' });
                            return;
                        }
                        <?= $controllerUniqueID ?>refreshAjax();
                        showToast('<?= lang('Ragnos.Ragnos_record_deleted') ?>', 'success');
                    });
                });
            });
        });

        document.getElementById('btn_<?= $controllerUniqueID ?>_New')?.addEventListener('click', (event) => {
            event.preventDefault();
            widget.dataset.idactivo = 'new';
            document.getElementById('tab_<?= $controllerUniqueID ?>_Form').click();
        });
        document.getElementById('btn_<?= $controllerUniqueID ?>_Import')?.addEventListener('click', (event) => {
            event.preventDefault();
            Ragnos.Import.open({
                url: '<?= $clase ?>/import',
                texts: JSON.parse(event.currentTarget.dataset.texts || '{}'),
                params: () => <?= $controllerUniqueID ?>requestParams(),
                onDone: () => <?= $controllerUniqueID ?>refreshAjax(),
            });
        });

        const filtersRoot = document.getElementById('<?= $controllerUniqueID ?>_filters');
        if (filtersRoot && globalThis.Ragnos?.Filters) {
            globalThis.<?= $controllerUniqueID ?>filters = Ragnos.Filters.init({
                id: '<?= $controllerUniqueID ?>',
                url: '<?= $clase ?>/savedFilters',
                fields: JSON.parse(filtersRoot.dataset.fields || '[]'),
                texts: JSON.parse(filtersRoot.dataset.texts || '{}'),
                params: () => <?= $controllerUniqueID ?>requestParams(),
                dataTable: () => <?= $controllerUniqueID ?>getDataTable(),
            });
        }

        document.getElementById('btn_<?= $controllerUniqueID ?>_Refresh')?.addEventListener('click', (event) => {
            event.preventDefault();
            <?= $controllerUniqueID ?>getDataTable().draw();
        });
        document.getElementById('<?= $controllerUniqueID ?>_sel')?.addEventListener('change', () => {
            document.getElementById('btn_<?= $controllerUniqueID ?>_Refresh').click();
        });
    })();

    <?php if (!empty($bulkActions)): ?>
    // Acciones masivas: la selección (ids) se conserva al cambiar de página.
    const <?= $controllerUniqueID ?>bulkSelection = new Set();

    function <?= $controllerUniqueID ?>bulkRefresh() {
        const table = document.getElementById('<?= $controllerUniqueID ?>_table');
        const menu = document.getElementById('<?= $controllerUniqueID ?>_bulk');
        const checks = Array.from(table.querySelectorAll('tbody [data-role="bulk-row"]'));
        const all = table.querySelector('thead [data-role="bulk-all"]');
        const onPage = checks.filter((check) => check.checked).length;
        all.checked = checks.length > 0 && onPage === checks.length;
        all.indeterminate = onPage > 0 && onPage < checks.length;
        menu.querySelector('[data-role="bulk-count"]').textContent = <?= $controllerUniqueID ?>bulkSelection.size;
        const toggle = menu.querySelector('.dropdown-toggle');
        toggle.ariaLabel = `${toggle.title}: ${<?= $controllerUniqueID ?>bulkSelection.size}`;
        menu.querySelector('.dropdown-toggle').disabled = <?= $controllerUniqueID ?>bulkSelection.size === 0;
    }

    (() => {
        const table = document.getElementById('<?= $controllerUniqueID ?>_table');
        const menu = document.getElementById('<?= $controllerUniqueID ?>_bulk');
        const selection = <?= $controllerUniqueID ?>bulkSelection;
        const texts = <?= json_encode([
            'done'      => lang('Ragnos.Ragnos_bulk_done'),
            'rowErrors' => lang('Ragnos.Ragnos_bulk_row_errors'),
            'confirm'   => lang('Ragnos.Ragnos_bulk_confirm'),
            'yes'       => lang('Ragnos.Ragnos_yes'),
            'no'        => lang('Ragnos.Ragnos_no'),
            'error'     => lang('Ragnos.Ragnos_server_error'),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const format = (text, ...values) => values.reduce((result, value, i) => result.replaceAll(`{${i}}`, value), text);

        table.querySelector('thead [data-role="bulk-all"]').addEventListener('click', (event) => {
            event.stopPropagation();
            table.querySelectorAll('tbody [data-role="bulk-row"]').forEach((check) => {
                check.checked = event.target.checked;
                if (check.checked) selection.add(check.value); else selection.delete(check.value);
            });
            <?= $controllerUniqueID ?>bulkRefresh();
        });
        table.tBodies[0].addEventListener('change', (event) => {
            const check = event.target.closest('[data-role="bulk-row"]');
            if (!check) return;
            if (check.checked) selection.add(check.value); else selection.delete(check.value);
            <?= $controllerUniqueID ?>bulkRefresh();
        });
        // Que la casilla no seleccione la fila ni abra el formulario.
        ['mousedown', 'click', 'dblclick'].forEach((type) => table.tBodies[0].addEventListener(type, (event) => {
            if (event.target.closest('[data-role="bulk-row"]')) event.stopPropagation();
        }, true));

        const exportSelected = () => {
            const form = document.createElement('form');
            form.method = 'post';
            form.action = '<?= site_url($clase . '/bulk') ?>';
            form.hidden = true;
            const add = (name, value) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.append(input);
            };
            Object.entries(<?= $controllerUniqueID ?>requestParams({ Ragnos_bulk_action: 'export' })).forEach(([key, value]) => add(key, value));
            selection.forEach((id) => add('ids[]', id));
            document.body.append(form);
            form.submit();
            form.remove();
        };

        const run = (action, label) => {
            const params = <?= $controllerUniqueID ?>requestParams({ Ragnos_bulk_action: action, ids: JSON.stringify(Array.from(selection)) });
            getObject('<?= $clase ?>/bulk', params, (response, error) => {
                if (error || !response) {
                    Swal.fire({ icon: 'error', text: texts.error });
                    return;
                }
                if (response.errors?.general_error) {
                    Swal.fire({ icon: 'error', text: response.errors.general_error });
                    return;
                }
                const failed = new Set((response.errors || []).map((item) => String(item.id)));
                selection.forEach((id) => { if (!failed.has(id)) selection.delete(id); });
                <?= $controllerUniqueID ?>refreshAjax();
                const summary = format(texts.done, response.done, response.total);
                if (!response.errors?.length) {
                    showToast(`${label}: ${summary}`, 'success');
                    return;
                }
                const list = response.errors.map((item) => `<li><strong>${escapeHtml(String(item.id))}</strong>: ${escapeHtml(String(item.message))}</li>`).join('');
                Swal.fire({
                    icon: response.done > 0 ? 'warning' : 'error',
                    title: escapeHtml(label),
                    html: `<p>${escapeHtml(summary)}</p><p class="mb-1">${escapeHtml(texts.rowErrors)}</p><ul class="text-start small" style="max-height: 40vh; overflow:auto">${list}</ul>`,
                });
            });
        };

        menu.addEventListener('click', (event) => {
            const item = event.target.closest('[data-bulk-action]');
            if (!item || selection.size === 0) return;
            const { bulkAction: action, label } = item.dataset;
            if (action === 'export') {
                exportSelected();
                return;
            }
            const question = item.dataset.confirm ? format(item.dataset.confirm, selection.size) : format(texts.confirm, label, selection.size);
            Swal.fire({
                text: question,
                icon: action === 'delete' ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonColor: action === 'delete' ? '#d33' : 'var(--bs-primary)',
                confirmButtonText: texts.yes,
                cancelButtonText: texts.no,
            }).then((result) => {
                if (result.isConfirmed) run(action, label);
            });
        });
    })();
    <?php endif; ?>

    function fnData2<?= $controllerUniqueID ?>(data, callback) {
        const widget = document.getElementById('<?= $controllerUniqueID ?>');
        const selectedField = document.getElementById('<?= $controllerUniqueID ?>_sel').value;
        if (selectedField) data.sOnlyField = selectedField;
        const gridConditions = globalThis.<?= $controllerUniqueID ?>filters?.conditions() || [];
        if (gridConditions.length) data.sConditions = JSON.stringify(gridConditions);
        <?php if ($master): ?>
            data.Ragnos_master = <?= json_encode((string) $master, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        <?php endif; ?>

        getObject('<?= site_url($clase . '/getAjaxGridData'); ?>', data, (response, error) => {
            if (error || !response) {
                console.error('Unable to load table data:', error);
                callback({ draw: data.draw, data: [], recordsTotal: 0, recordsFiltered: 0 });
                return;
            }
            if (response.result === 'error' && response.errors?.general_error) {
                Swal.fire({ icon: 'error', text: response.errors.general_error });
            }
            const tbody = document.getElementById('<?= $controllerUniqueID ?>_table').tBodies[0];
            const rowHadFocus = tbody.contains(document.activeElement);
            callback(response);
            widget.dataset.idactivo = '';
            document.querySelectorAll('#<?= $controllerUniqueID ?>_table tbody tr').forEach((row) => {
                const lastCell = row.querySelector('td:last-child');
                const recordId = lastCell.textContent;
                lastCell.dataset.idr = recordId;
                const cellParts = [];
                <?php if (!empty($bulkActions)): ?>
                    const check = document.createElement('input');
                    check.type = 'checkbox';
                    check.className = 'form-check-input me-2';
                    check.dataset.role = 'bulk-row';
                    check.value = recordId;
                    check.checked = <?= $controllerUniqueID ?>bulkSelection.has(recordId);
                    check.ariaLabel = <?= json_encode(lang('Ragnos.Ragnos_bulk_select_row')) ?>;
                    cellParts.push(check);
                <?php endif; ?>
                <?php if ($modelo->canDelete): ?>
                    const deleteButton = document.createElement('button');
                    deleteButton.type = 'button';
                    deleteButton.className = 'btn btn-sm btn-link p-0 ybtndelete';
                    deleteButton.ariaLabel = <?= json_encode(lang('Ragnos.a11y_delete_record')) ?>;
                    deleteButton.innerHTML = '<i class="bi bi-trash" aria-hidden="true"></i>';
                    cellParts.push(deleteButton);
                    lastCell.classList.add('<?= $controllerUniqueID ?>deleteme');
                <?php endif; ?>
                lastCell.replaceChildren(...cellParts);
                lastCell.classList.add('text-nowrap');
            });
            <?php if (!empty($bulkActions)): ?>
                <?= $controllerUniqueID ?>bulkRefresh();
            <?php endif; ?>

            const searchTitle = document.getElementById('<?= $controllerUniqueID ?>_searching_title');
            const searchValue = response.sSearch?.value || '';
            searchTitle.textContent = searchValue ? `<?= lang('Ragnos.Ragnos_searching') ?> (${searchValue})...` : '';
            searchTitle.hidden = !searchValue;

            const rows = document.querySelectorAll('#<?= $controllerUniqueID ?>_table tbody tr');
            const preselectedIndex = Number(widget.dataset.preselect || 0);
            const selectedRow = rows[preselectedIndex] || rows[0];
            if (selectedRow) {
                Ragnos.A11y.markRow(tbody, selectedRow);
                widget.dataset.idactivo = selectedRow.querySelector('td:last-child')?.dataset.idr || '';
                if (rowHadFocus || <?= $controllerUniqueID ?>focusRow) Ragnos.A11y.recoverFocus(selectedRow);
            }
            <?= $controllerUniqueID ?>focusRow = false;
            Ragnos.Table.ajustaColumnas(document.getElementById('<?= $controllerUniqueID ?>_table'));
        });
    }
</script>
