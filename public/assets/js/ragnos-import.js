/* Ragnos: importar CSV/XLSX a un dataset (botón "Importar" de la grilla).
 *
 * Pasos: 1) elegir archivo → vista previa, modo de importación (agregar,
 * actualizar, agregar o actualizar, agregar sin actualizar, borrar, copiar),
 * mapeo sugerido (columna → campo) y campos clave;
 * 2) "Revisar sin guardar" → errores por fila y resumen de lo que hará;
 * 3) "Importar" → todo o nada.
 * El servidor es RDatasetController::import(); cada paso vuelve a enviar el
 * archivo, así no se guarda nada en el servidor entre pasos.
 */
window.Ragnos = window.Ragnos || {};

Ragnos.Import = {
  /**
   * @param {object} options
   * @param {string} options.url        Acción import del dataset (p. ej. 'tienda/productos/import').
   * @param {object} options.texts      Textos traducidos (data-texts del botón).
   * @param {function} [options.params] Parámetros extra de cada petición (CSRF, maestro).
   * @param {function} [options.onDone] Se llama tras importar (refrescar la grilla).
   */
  open(options) {
    const t = options.texts || {};
    const fmt = (text, ...args) => String(text || "").replace(/\{(\d+)\}/g, (_, i) => args[i] ?? "");
    const esc = (value) => window.escapeHtml(String(value ?? ""));

    const modal = document.createElement("div");
    modal.className = "modal fade";
    modal.tabIndex = -1;
    modal.setAttribute("aria-labelledby", "ragnos_import_title");
    modal.innerHTML = `
      <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="ragnos_import_title"><i class="bi bi-upload"></i> ${esc(t.title)}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <label class="mb-2" for="ragnos_import_file">${esc(t.choose)}</label>
            <input type="file" class="form-control mb-2" accept=".csv,.txt,.xlsx" data-role="file" id="ragnos_import_file">
            <p class="small text-muted mb-3">${esc(t.hint)}</p>
            <div data-role="preview"></div>
            <div data-role="result" class="mt-3" role="status"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-primary" data-role="validate" disabled>
              <i class="bi bi-check2-square"></i> ${esc(t.validate)}</button>
            <button type="button" class="btn btn-primary" data-role="import" disabled>
              <i class="bi bi-upload"></i> ${esc(t.run)}</button>
          </div>
        </div>
      </div>`;
    document.body.appendChild(modal);
    const bsModal = new bootstrap.Modal(modal);
    modal.addEventListener("hidden.bs.modal", () => modal.remove());
    bsModal.show();

    const part = (role) => modal.querySelector(`[data-role="${role}"]`);
    let file = null;
    let types = [];

    const currentType = () => modal.querySelector('input[name="ragnos_import_type"]:checked')?.value || "";
    const currentKeys = () => Array.from(modal.querySelectorAll("input[data-key]:checked")).map((box) => box.dataset.key);
    const typeNeedsKeys = () => !!types.find((x) => x.name === currentType())?.keys;

    const send = (mode, mapping, callback) => {
      const data = new FormData();
      data.append("archivo", file);
      data.append("Ragnos_import_mode", mode);
      if (mapping) data.append("Ragnos_import_map", JSON.stringify(mapping));
      if (mode !== "preview" && currentType()) {
        data.append("Ragnos_import_type", currentType());
        data.append("Ragnos_import_keys", JSON.stringify(typeNeedsKeys() ? currentKeys() : []));
      }
      const extra = typeof options.params === "function" ? options.params() : {};
      Object.entries(extra).forEach(([key, value]) => data.append(key, value));
      part("validate").disabled = part("import").disabled = true;
      window.uploadObject(options.url, data, (response, error) => {
        part("validate").disabled = part("import").disabled = !file;
        if (error || !response) {
          Swal.fire({ icon: "error", text: String(error?.error || error || "Error") });
          return;
        }
        callback(response);
      });
    };

    const currentMapping = () => {
      const mapping = {};
      modal.querySelectorAll("select[data-field]").forEach((select) => {
        if (select.value !== "") mapping[select.dataset.field] = parseInt(select.value, 10);
      });
      return mapping;
    };

    const showPreview = (r) => {
      const options = ['<option value="">' + esc(t.ignore) + "</option>"]
        .concat(r.headers.map((h, i) => `<option value="${i}">${esc(h || "#" + (i + 1))}</option>`))
        .join("");
      types = r.types || [];
      const suggested = new Set(r.keys || []);
      const rows = r.fields
        .map(
          (f) => `<tr${f.keyOnly ? ' class="text-muted" data-key-only="1"' : ""}><td>${esc(f.label)}${f.required ? ' <span class="text-danger">*</span>' : ""}</td>
            <td><select class="form-select form-select-sm" data-field="${esc(f.name)}" aria-label="${esc(f.label)}: ${esc(t.column)}">${options}</select></td>
            <td class="text-center" data-role="keycell"><input type="checkbox" class="form-check-input" data-key="${esc(f.name)}" aria-label="${esc(t.key)}: ${esc(f.label)}"${suggested.has(f.name) ? " checked" : ""}></td></tr>`
        )
        .join("");
      const typeOptions = types
        .map(
          (x, i) => `<div class="col"><div class="form-check border rounded p-2 ps-4 h-100">
            <input class="form-check-input" type="radio" name="ragnos_import_type" id="ragnos_import_type_${i}" value="${esc(x.name)}"${i === 0 ? " checked" : ""}>
            <label class="form-check-label w-100" for="ragnos_import_type_${i}"><strong>${esc(x.label)}</strong>
              <span class="small text-muted d-block">${esc(x.help)}</span></label></div></div>`
        )
        .join("");
      const sample = r.preview
        .map((row) => "<tr>" + row.map((v) => `<td>${esc(v)}</td>`).join("") + "</tr>")
        .join("");
      part("preview").innerHTML = `
        <fieldset class="mb-3${types.length > 1 ? "" : " d-none"}" data-role="types">
          <legend class="fs-6 fw-semibold mb-2">${esc(t.type)}</legend>
          <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-2">${typeOptions}</div>
        </fieldset>
        <div class="row g-3">
          <div class="col-lg-5">
            <table class="table table-sm align-middle">
              <thead><tr><th>${esc(t.field)}</th><th>${esc(t.column)}</th><th class="text-center" data-role="keycell" title="${esc(t.keysHint)}">${esc(t.key)}</th></tr></thead>
              <tbody>${rows}</tbody>
            </table>
            <p class="small text-muted" data-role="keyshint">${esc(t.keysHint)}</p>
          </div>
          <div class="col-lg-7">
            <p class="small mb-1">${esc(fmt(t.rows, r.total))}</p>
            <div class="table-responsive border rounded">
              <table class="table table-sm table-striped mb-0 small">
                <thead><tr>${r.headers.map((h) => `<th>${esc(h)}</th>`).join("")}</tr></thead>
                <tbody>${sample}</tbody>
              </table>
            </div>
          </div>
        </div>`;
      Object.entries(r.mapping || {}).forEach(([field, index]) => {
        const select = modal.querySelector(`select[data-field="${CSS.escape(field)}"]`);
        if (select) select.value = String(index);
      });
      // La columna "Clave" y la llave autonumérica solo se muestran en los modos que buscan.
      const toggleKeys = () => {
        const show = typeNeedsKeys();
        modal.querySelectorAll('[data-role="keycell"], [data-role="keyshint"], [data-key-only]').forEach((el) => el.classList.toggle("d-none", !show));
        part("result").replaceChildren();
      };
      modal.querySelectorAll('input[name="ragnos_import_type"]').forEach((radio) => radio.addEventListener("change", toggleKeys));
      toggleKeys();
    };

    const showReport = (r, mode) => {
      requestAnimationFrame(() => part("result")?.scrollIntoView({ block: "nearest", behavior: "smooth" }));
      if (r.result === "ok") {
        const simple = currentType() === "append" || !currentType();
        const counts = [r.inserted ?? r.imported, r.updated ?? 0, r.deleted ?? 0, r.skipped ?? 0];
        const text = simple
          ? mode === "import" ? fmt(t.done, r.imported) : fmt(t.valid, r.total)
          : fmt(mode === "import" ? t.summaryDone : t.summaryValid, ...counts);
        part("result").innerHTML = `<div class="alert alert-success mb-0">${esc(text)}</div>`;
        if (mode === "import") {
          window.showToast(text, "success");
          if (typeof options.onDone === "function") options.onDone(r);
          bsModal.hide();
        }
        return;
      }
      const errors = r.errors || [];
      if (!errors.length && r.errors?.general_error) {
        part("result").innerHTML = `<div class="alert alert-danger mb-0">${esc(r.errors.general_error)}</div>`;
        return;
      }
      const list = Array.isArray(errors) ? errors : Object.entries(errors).map(([field, message]) => ({ row: 0, field, message }));
      const items = list
        .slice(0, 200)
        .map((e) => `<tr><td>${e.row || ""}</td><td>${esc(e.field === "general_error" ? "" : e.field)}</td><td>${esc(e.message)}</td></tr>`)
        .join("");
      part("result").innerHTML = `
        <div class="alert alert-danger">${esc(fmt(t.hasErrors, list.length))}
          <button type="button" class="btn btn-sm btn-outline-danger ms-2" data-role="download">
            <i class="bi bi-download"></i> ${esc(t.download)}</button></div>
        <div class="table-responsive" style="max-height: 18rem">
          <table class="table table-sm small"><thead><tr><th>${esc(t.row)}</th><th>${esc(t.field)}</th><th>${esc(t.message)}</th></tr></thead>
          <tbody>${items}</tbody></table></div>`;
      part("download").addEventListener("click", () => {
        const quote = (v) => `"${String(v ?? "").replace(/"/g, '""')}"`;
        const csv = [[t.row, t.field, t.message].map(quote).join(",")]
          .concat(list.map((e) => [e.row, e.field, e.message].map(quote).join(",")))
          .join("\r\n");
        const link = document.createElement("a");
        link.href = URL.createObjectURL(new Blob(["﻿" + csv], { type: "text/csv;charset=utf-8" }));
        link.download = "errores-importacion.csv";
        link.click();
        URL.revokeObjectURL(link.href);
      });
    };

    part("file").addEventListener("change", (event) => {
      file = event.target.files[0] || null;
      part("preview").replaceChildren();
      part("result").replaceChildren();
      if (!file) return;
      send("preview", null, (r) => {
        if (r.result !== "ok") {
          showReport(r, "preview");
          return;
        }
        showPreview(r);
      });
    });
    part("validate").addEventListener("click", () => send("validate", currentMapping(), (r) => showReport(r, "validate")));
    part("import").addEventListener("click", () => {
      const run = () => send("import", currentMapping(), (r) => showReport(r, "import"));
      const warning = { copy: t.copyConfirm, delete: t.deleteConfirm }[currentType()];
      if (!warning) return run();
      Swal.fire({ icon: "warning", text: warning, showCancelButton: true }).then((answer) => answer.isConfirmed && run());
    });
  },
};
