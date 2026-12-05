/* Ragnos: importar CSV/XLSX a un dataset (botón "Importar" de la grilla).
 *
 * Pasos: 1) elegir archivo → vista previa y mapeo sugerido (columna → campo);
 * 2) "Revisar sin guardar" → errores por fila; 3) "Importar" → todo o nada.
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
    modal.innerHTML = `
      <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title"><i class="bi bi-upload"></i> ${esc(t.title)}</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <p class="mb-2">${esc(t.choose)}</p>
            <input type="file" class="form-control mb-2" accept=".csv,.txt,.xlsx" data-role="file">
            <p class="small text-muted mb-3">${esc(t.hint)}</p>
            <div data-role="preview"></div>
            <div data-role="result" class="mt-3"></div>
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

    const send = (mode, mapping, callback) => {
      const data = new FormData();
      data.append("archivo", file);
      data.append("Ragnos_import_mode", mode);
      if (mapping) data.append("Ragnos_import_map", JSON.stringify(mapping));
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
      const rows = r.fields
        .map(
          (f) => `<tr><td>${esc(f.label)}${f.required ? ' <span class="text-danger">*</span>' : ""}</td>
            <td><select class="form-select form-select-sm" data-field="${esc(f.name)}">${options}</select></td></tr>`
        )
        .join("");
      const sample = r.preview
        .map((row) => "<tr>" + row.map((v) => `<td>${esc(v)}</td>`).join("") + "</tr>")
        .join("");
      part("preview").innerHTML = `
        <div class="row g-3">
          <div class="col-lg-5">
            <table class="table table-sm align-middle">
              <thead><tr><th>${esc(t.field)}</th><th>${esc(t.column)}</th></tr></thead>
              <tbody>${rows}</tbody>
            </table>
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
    };

    const showReport = (r, mode) => {
      if (r.result === "ok") {
        const text = mode === "import" ? fmt(t.done, r.imported) : fmt(t.valid, r.total);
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
    part("import").addEventListener("click", () => send("import", currentMapping(), (r) => showReport(r, "import")));
  },
};
