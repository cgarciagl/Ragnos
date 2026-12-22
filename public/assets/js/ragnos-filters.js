/* Ragnos: filtros de la grilla (botón "Filtros").
 *
 * - Condiciones: campo + operador + valor, todas deben cumplirse. Se mandan al
 *   servidor en cada petición de la grilla como sConditions (JSON).
 * - Filtros guardados: el estado completo de la grilla (búsqueda, campo, orden
 *   y condiciones) con un nombre, por usuario. Se guardan en gen_filtros a
 *   través de la acción savedFilters del dataset y se aplican con un clic.
 */
window.Ragnos = window.Ragnos || {};

Ragnos.Filters = {
  /**
   * @param {object}   o
   * @param {string}   o.id         Id único del widget de la grilla.
   * @param {string}   o.url        Acción savedFilters del dataset.
   * @param {Array}    o.fields     [{name, label, kind: text|number|date|dropdown, options?}]
   * @param {object}   o.texts      Textos traducidos.
   * @param {function} o.params     Parámetros de cada petición (CSRF, maestro).
   * @param {function} o.dataTable  Devuelve la instancia de DataTables.
   * @returns {{conditions: function(): Array}}
   */
  init(o) {
    const t = o.texts || {};
    const esc = (v) => window.escapeHtml(String(v ?? ""));
    const fmt = (text, ...args) => String(text || "").replace(/\{(\d+)\}/g, (_, i) => args[i] ?? "");
    const root = document.getElementById(`${o.id}_filters`);
    if (!root) return { conditions: () => [] };
    const menu = root.querySelector(".dropdown-menu");
    const badge = root.querySelector('[data-role="filters-count"]');
    const select = document.getElementById(`${o.id}_sel`);
    const fieldsByName = Object.fromEntries(o.fields.map((f) => [f.name, f]));
    const opsFor = {
      text: ["contains", "=", "!=", "empty", "notempty"],
      number: ["=", "!=", "<", "<=", ">", ">=", "empty", "notempty"],
      date: ["=", "!=", "<", "<=", ">", ">=", "empty", "notempty"],
      dropdown: ["=", "!=", "empty", "notempty"],
    };
    const opLabel = {
      "=": t.opEq, "!=": t.opNe, "<": t.opLt, "<=": t.opLe, ">": t.opGt, ">=": t.opGe,
      contains: t.opContains, empty: t.opEmpty, notempty: t.opNotempty,
    };
    let conditions = [];
    let saved = [];
    let available = true;

    const refreshBadge = () => {
      badge.textContent = conditions.length;
      badge.hidden = conditions.length === 0;
      root.querySelector(".dropdown-toggle").ariaLabel = conditions.length ? `${t.button}: ${conditions.length}` : t.button;
      root.querySelector(".dropdown-toggle").classList.toggle("btn-primary", conditions.length > 0);
      root.querySelector(".dropdown-toggle").classList.toggle("btn-outline-secondary", conditions.length === 0);
    };

    const request = (extra, done) => {
      getObject(o.url, { ...o.params(), ...extra }, (response, error) => {
        if (error || !response) return;
        if (response.result === "error" && response.errors?.general_error) {
          Swal.fire({ icon: "error", text: response.errors.general_error });
        }
        available = response.available !== false;
        saved = response.filters || [];
        renderMenu();
        if (done && response.result === "ok") done(response);
      });
    };

    const currentState = () => {
      const dt = o.dataTable();
      return {
        search: dt.search() || "",
        field: select?.value || "",
        order: dt.order().map(([col, dir]) => [col, dir]),
        conditions,
      };
    };

    const apply = (state) => {
      conditions = Array.isArray(state.conditions) ? state.conditions : [];
      if (select) select.value = state.field || "";
      const dt = o.dataTable();
      if (Array.isArray(state.order) && state.order.length) dt.order(state.order);
      dt.search(state.search || "");
      const input = root.closest(".Ragnos-widget")?.querySelector(".dt-search input");
      if (input) input.value = state.search || "";
      refreshBadge();
      dt.draw();
    };

    const renderMenu = () => {
      const items = [];
      items.push(`<li><button type="button" class="dropdown-item" data-act="conditions"><i class="bi bi-sliders me-2"></i>${esc(t.conditions)}</button></li>`);
      if (conditions.length) {
        items.push(`<li><button type="button" class="dropdown-item" data-act="clear"><i class="bi bi-x-circle me-2"></i>${esc(t.clear)}</button></li>`);
      }
      if (available) {
        items.push(`<li><button type="button" class="dropdown-item" data-act="save"><i class="bi bi-bookmark-plus me-2"></i>${esc(t.save)}</button></li>`);
        items.push('<li><hr class="dropdown-divider"></li>');
        items.push(`<li><h6 class="dropdown-header">${esc(t.saved)}</h6></li>`);
        if (!saved.length) items.push(`<li><span class="dropdown-item-text small text-muted">${esc(t.none)}</span></li>`);
        saved.forEach((f) => {
          items.push(`<li class="d-flex align-items-center" data-filter-id="${f.id}">
            <button type="button" class="dropdown-item flex-fill" data-act="apply" data-id="${f.id}"><i class="bi bi-bookmark-star me-2"></i>${esc(f.name)}</button>
            <button type="button" class="btn btn-sm btn-link text-danger me-2" data-act="delete" data-id="${f.id}" title="${esc(t.delete)}" aria-label="${esc(t.delete)}: ${esc(f.name)}"><i class="bi bi-trash"></i></button>
          </li>`);
        });
      }
      menu.innerHTML = items.join("");
    };

    const valueInput = (field, value) => {
      if (!field) return `<input class="form-control form-control-sm" data-role="value" aria-label="${esc(t.value)}">`;
      if (field.kind === "dropdown") {
        const options = Object.entries(field.options || {}).map(([k, v]) => `<option value="${esc(k)}" ${String(k) === String(value) ? "selected" : ""}>${esc(v)}</option>`);
        return `<select class="form-select form-select-sm" data-role="value" aria-label="${esc(t.value)}">${options.join("")}</select>`;
      }
      const type = field.kind === "date" ? "date" : field.kind === "number" ? "number" : "text";
      return `<input type="${type}" step="any" class="form-control form-control-sm" data-role="value" aria-label="${esc(t.value)}" value="${esc(value ?? "")}">`;
    };

    const openConditions = () => {
      const modal = document.createElement("div");
      modal.className = "modal fade";
      modal.tabIndex = -1;
      modal.setAttribute("aria-labelledby", `${o.id}_filters_title`);
      modal.innerHTML = `
        <div class="modal-dialog modal-lg">
          <div class="modal-content">
            <div class="modal-header">
              <h5 class="modal-title" id="${o.id}_filters_title"><i class="bi bi-funnel"></i> ${esc(t.button)}</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
              <div data-role="rows" class="d-flex flex-column gap-2"></div>
              <button type="button" class="btn btn-sm btn-outline-primary mt-3" data-act="add"><i class="bi bi-plus-lg"></i> ${esc(t.add)}</button>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">${esc(t.cancel)}</button>
              <button type="button" class="btn btn-primary" data-act="ok"><i class="bi bi-check-lg"></i> ${esc(t.apply)}</button>
            </div>
          </div>
        </div>`;
      document.body.append(modal);
      const rows = modal.querySelector('[data-role="rows"]');

      const addRow = (c = {}) => {
        const field = fieldsByName[c.field] || o.fields[0];
        const row = document.createElement("div");
        row.className = "row g-2 align-items-center";
        row.dataset.role = "condition";
        const fieldOptions = o.fields.map((f) => `<option value="${esc(f.name)}" ${f.name === field.name ? "selected" : ""}>${esc(f.label)}</option>`).join("");
        const drawOps = (f, selected) => opsFor[f.kind].map((op) => `<option value="${op}" ${op === selected ? "selected" : ""}>${esc(opLabel[op])}</option>`).join("");
        row.innerHTML = `
          <div class="col-6 col-sm-4"><select class="form-select form-select-sm" data-role="field" aria-label="${esc(t.field)}">${fieldOptions}</select></div>
          <div class="col-6 col-sm-3"><select class="form-select form-select-sm" data-role="op" aria-label="${esc(t.op)}">${drawOps(field, c.op)}</select></div>
          <div class="col-10 col-sm-4" data-role="value-cell">${valueInput(field, c.value)}</div>
          <div class="col-2 col-sm-1 text-end"><button type="button" class="btn btn-sm btn-link text-danger" data-act="remove" aria-label="${esc(t.delete)}"><i class="bi bi-x-lg"></i></button></div>`;
        const syncValue = () => {
          const op = row.querySelector('[data-role="op"]').value;
          row.querySelector('[data-role="value-cell"]').style.visibility = op === "empty" || op === "notempty" ? "hidden" : "";
        };
        row.querySelector('[data-role="field"]').addEventListener("change", (e) => {
          const f = fieldsByName[e.target.value];
          row.querySelector('[data-role="op"]').innerHTML = drawOps(f);
          row.querySelector('[data-role="value-cell"]').innerHTML = valueInput(f, "");
          syncValue();
        });
        row.querySelector('[data-role="op"]').addEventListener("change", syncValue);
        row.querySelector('[data-act="remove"]').addEventListener("click", () => row.remove());
        rows.append(row);
        syncValue();
      };

      (conditions.length ? conditions : [{}]).forEach(addRow);
      modal.querySelector('[data-act="add"]').addEventListener("click", () => addRow());
      const instance = bootstrap.Modal.getOrCreateInstance(modal);
      modal.querySelector('[data-act="ok"]').addEventListener("click", () => {
        conditions = Array.from(rows.querySelectorAll('[data-role="condition"]'))
          .map((row) => ({
            field: row.querySelector('[data-role="field"]').value,
            op: row.querySelector('[data-role="op"]').value,
            value: row.querySelector('[data-role="value"]')?.value ?? "",
          }))
          .filter((c) => c.op === "empty" || c.op === "notempty" || String(c.value).trim() !== "");
        instance.hide();
        refreshBadge();
        renderMenu();
        o.dataTable().draw();
      });
      modal.addEventListener("hidden.bs.modal", () => modal.remove());
      instance.show();
    };

    menu.addEventListener("click", (event) => {
      const button = event.target.closest("[data-act]");
      if (!button) return;
      const act = button.dataset.act;
      if (act !== "delete") bootstrap.Dropdown.getOrCreateInstance(root.querySelector(".dropdown-toggle")).hide();
      if (act === "conditions") openConditions();
      if (act === "clear") apply({ ...currentState(), conditions: [] });
      if (act === "apply") {
        const filter = saved.find((f) => String(f.id) === button.dataset.id);
        if (filter) apply(filter.state || {});
      }
      if (act === "delete") {
        event.stopPropagation();
        const filter = saved.find((f) => String(f.id) === button.dataset.id);
        Swal.fire({
          text: fmt(t.deleteConfirm, filter?.name || ""), icon: "warning", showCancelButton: true,
          confirmButtonColor: "#d33", confirmButtonText: t.yes, cancelButtonText: t.no,
        }).then((r) => { if (r.isConfirmed) request({ Ragnos_filter_delete: button.dataset.id }); });
      }
      if (act === "save") {
        const state = currentState();
        if (!state.search && !state.conditions.length && !state.field && !state.order.length) {
          Swal.fire({ icon: "info", text: t.nothing });
          return;
        }
        Swal.fire({
          title: t.namePrompt, input: "text", inputAttributes: { maxlength: 80 }, showCancelButton: true,
          confirmButtonText: t.saveButton, cancelButtonText: t.cancel,
          inputValidator: (v) => (String(v || "").trim() === "" ? t.badName : undefined),
        }).then((r) => {
          if (!r.isConfirmed) return;
          request({ Ragnos_filter_name: String(r.value).trim(), Ragnos_filter_state: JSON.stringify(state) }, () => showToast(t.savedOk, "success"));
        });
      }
    });

    root.addEventListener("show.bs.dropdown", () => { renderMenu(); request({}); });
    renderMenu();
    refreshBadge();

    return { conditions: () => conditions };
  },
};
