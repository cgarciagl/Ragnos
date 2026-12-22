// Initialize Ragnos namespace
window.Ragnos = window.Ragnos || {};

/* ==========================================================================
   1. Ragnos.Stack / RagnosStack
   ========================================================================== */
class RagnosStack {
  constructor() {
    this.items = [];
  }

  push(item) {
    this.items.push(item);
  }

  pop() {
    return this.items.pop();
  }

  remove(item) {
    const index = this.items.lastIndexOf(item);
    if (index >= 0) this.items.splice(index, 1);
  }

  peek() {
    return this.items.at(-1);
  }

  get length() {
    return this.items.length;
  }

  clear() {
    this.items.length = 0;
  }
}

/* ==========================================================================
   2. Ragnos.Search / RagnosSearch
   ========================================================================== */
class RagnosSearch {
  static searchStack = new RagnosStack();
  static instances = new Map();

  static destroyWithin(root) {
    this.instances.forEach((instance, key) => {
      if (root.contains(instance.control)) {
        this.searchStack.remove(instance.control);
        this.instances.delete(key);
      }
    });
  }

  static setupSimpleSearch(control, route, params = {}, callback = null) {
    const input = getElement(control);
    if (!(input instanceof HTMLInputElement)) return null;

    if (input.classList.contains("Ragnosffied")) return input;
    input.classList.add("Ragnosffied");

    const wrapper =
      input.closest(".input-group") || this.wrapInInputGroup(input);

    let searchButton = wrapper.querySelector(".btn-ragnos-search");
    if (!searchButton) {
      searchButton = this.createButton("search", this.buttonLabel(input, "searchField", "Search"));
      searchButton.classList.add("btn-ragnos-search");
      wrapper.append(searchButton);
    }

    let clearButton = wrapper.querySelector(".btn-ragnos-clear");
    if (params.canSetToNull !== false && !clearButton) {
      clearButton = this.createButton("x-lg", this.buttonLabel(input, "clearField", "Clear"));
      clearButton.classList.add("btn-ragnos-clear");
      wrapper.append(clearButton);
    }

    const triggerHooks = (element) => {
      if (typeof callback === "function") callback(element);
      const hookId = element.id ? `_${element.id}OnSearch` : null;
      const hookName = element.name ? `_${element.name}OnSearch` : null;
      if (hookId && typeof window[hookId] === "function") {
        window[hookId](element);
      } else if (hookName && typeof window[hookName] === "function") {
        window[hookName](element);
      }
    };

    const clearField = () => {
      input.value = "";
      input.ragnosSearchData = null;
      const hiddenInput = wrapper.nextElementSibling;
      if (hiddenInput?.matches("input[type=hidden].searchhiddenfield")) {
        hiddenInput.value = "";
      }
      dispatchInputEvents(input);
      triggerHooks(input);
    };

    if (clearButton) {
      clearButton.addEventListener("click", (event) => {
        event.preventDefault();
        clearField();
      });
    }

    const executeSearch = async (searchValue = input.value) => {
      try {
        const cleanValue = String(searchValue || "")
          .replace(/[^\p{L}\p{N} ]/gu, "")
          .trim();
        const result = await getValue("admin/busqueda", {
          valorabuscar: cleanValue,
          ruta: route,
          params,
        });
        const existingModal = document.getElementById("busquedaModal");
        if (existingModal) existingModal.ragnosResultData = null;

        showModal(result, "", "busquedaModal", () => {
          const modal = document.getElementById("busquedaModal");
          if (
            modal &&
            modal.ragnosResultData !== undefined &&
            modal.ragnosResultData !== null
          ) {
            input.ragnosSearchData = modal.ragnosResultData;
          }
          modal
            ?.querySelectorAll("table")
            .forEach((table) => destroyDataTable(table));
          triggerHooks(input);
        });
      } catch (error) {
        console.error("Simple search error:", error);
        showToast(globalThis.Ragnos_lang?.searchFailed || "The search could not be completed", "error");
      }
    };

    input.autocomplete = "off";

    if (!input.readOnly && !input.disabled) {
      input.addEventListener("input", () => {
        if (input.value.trim()) {
          debounce(() => executeSearch(input.value), 400, input);
        } else {
          input.ragnosSearchData = null;
          const hiddenInput = wrapper.nextElementSibling;
          if (hiddenInput?.matches("input[type=hidden].searchhiddenfield")) {
            hiddenInput.value = "";
          }
        }
      });

      input.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
          event.preventDefault();
          if (input.value.trim()) {
            executeSearch(input.value);
          }
        }
      });

      searchButton.addEventListener("click", (event) => {
        event.preventDefault();
        executeSearch(input.value);
      });
    }

    return input;
  }

  static wrapInInputGroup(input) {
    const wrapper = document.createElement("div");
    wrapper.className = "input-group";
    input.replaceWith(wrapper);
    wrapper.append(input);
    return wrapper;
  }

  /** "Buscar: Cliente": con varios buscadores en pantalla, cada botón dice de cuál es. */
  static buttonLabel(input, key, fallback) {
    const field = (input.labels?.[0]?.textContent || input.getAttribute("aria-label") || "").trim();
    const action = globalThis.Ragnos_lang?.[key] || fallback;
    return field ? `${action}: ${field}` : action;
  }

  static createButton(icon, label) {
    const button = document.createElement("button");
    button.className = "btn btn-outline-secondary";
    button.type = "button";
    button.ariaLabel = label;
    button.innerHTML = `<i class="bi bi-${icon}" aria-hidden="true"></i>`;
    return button;
  }

  constructor(control, params) {
    this.control = getElement(control);
    if (!(this.control instanceof HTMLInputElement)) {
      throw new TypeError("RagnosSearch requires an input element");
    }

    this.params = {
      controller: String(params.controller || "").toLowerCase(),
      filter: params.filter || "",
      callback: params.callback || (() => {}),
      canSetToNull: params.canSetToNull !== false,
    };
    this.initialize();
  }

  initialize() {
    if (this.control.classList.contains("Ragnosffied")) return;

    const controlName = this.control.name;
    const searchButton = RagnosSearch.createButton("search", RagnosSearch.buttonLabel(this.control, "searchField", "Search"));
    const removeButton = this.params.canSetToNull
      ? RagnosSearch.createButton("x-lg", RagnosSearch.buttonLabel(this.control, "clearField", "Clear"))
      : null;
    const hiddenField = document.createElement("input");
    hiddenField.type = "hidden";
    hiddenField.className = "searchhiddenfield";
    hiddenField.name = `Ragnos_id_${controlName}`;
    hiddenField.id = hiddenField.name;

    const inputGroup = this.control.closest(".input-group");
    if (inputGroup) {
      inputGroup.append(searchButton);
      if (removeButton) inputGroup.append(removeButton);
      inputGroup.insertAdjacentElement("afterend", hiddenField);
    } else {
      this.control.insertAdjacentElement("afterend", searchButton);
      if (removeButton)
        searchButton.insertAdjacentElement("afterend", removeButton);
      (removeButton || searchButton).insertAdjacentElement(
        "afterend",
        hiddenField,
      );
    }

    this.control.classList.add("Ragnosffied");
    this.setupEventListeners(searchButton, removeButton, hiddenField);
    RagnosSearch.instances.set(this.control, this);
  }

  setupEventListeners(searchButton, removeButton, hiddenField) {
    if (this.control.readOnly) return;

    this.control.addEventListener("input", () => {
      debounce(() => this.search(this.control.value, false), 400, this.control);
    });
    searchButton.addEventListener("click", (event) => {
      event.preventDefault();
      this.search("", true);
    });
    removeButton?.addEventListener("click", (event) => {
      event.preventDefault();
      this.control.value = "";
      this.control.ragnosSearchData = null;
      hiddenField.value = "";
      dispatchInputEvents(this.control);
    });
  }

  processFilter() {
    try {
      const decoded = atob(this.params.filter);
      const filters = decoded ? JSON.parse(decoded) : [];
      const processed = filters.map((filter) => ({
        ...filter,
        value:
          typeof filter.value === "string"
            ? filter.value.replace(/\[([^\]]+)]/g, (_, id) => {
                return document.getElementById(id)?.value ?? "";
              })
            : filter.value,
      }));
      return btoa(JSON.stringify(processed));
    } catch (error) {
      console.error("Error processing JSON filter:", error);
      return btoa("[]");
    }
  }

  sanitizeSearchText(text) {
    return String(text || "")
      .replace(/[^\p{L}\p{N} ]/gu, "")
      .trim();
  }

  async search(searchText, forced) {
    const sanitizedText = this.sanitizeSearchText(searchText);
    const hiddenInput =
      this.control.closest(".input-group")?.nextElementSibling;

    if (!sanitizedText && !forced) {
      if (hiddenInput?.matches("input[type=hidden]")) hiddenInput.value = "";
      return;
    }

    RagnosSearch.searchStack.push(this.control);
    try {
      const content = await getValue(`${this.params.controller}/searchByAjax`, {
        sSearch: sanitizedText,
        sFilter: this.processFilter(),
        ...(globalThis.Ragnos_csrf || {}),
      });
      await new Promise((resolve) => {
        const searchTitle = globalThis.Ragnos_lang?.searchTitle || "Search";
        if (window.RagnosDetailDrawer) {
          const frameEl = RagnosDetailDrawer.push({
            title: searchTitle,
            crumb: searchTitle,
            hideFooter: true,
            isSearch: true,
            onAfterClose: () => {
              frameEl.querySelectorAll("table").forEach((table) => destroyDataTable(table));
              resolve();
            },
          });
          setHtml(frameEl, content);
        } else {
          showModal(content, searchTitle, "YSearchModal", () => {
            document
              .getElementById("YSearchModal")
              ?.querySelectorAll("table")
              .forEach((table) => destroyDataTable(table));
            resolve();
          });
        }
      });
      RagnosSearch.searchStack.remove(this.control);
      this.params.callback(this.control);
    } catch (error) {
      RagnosSearch.searchStack.remove(this.control);
      console.error("Search error:", error);
    }
  }
}

/* ==========================================================================
   3. Ragnos.Editor / RagnosRichTextEditor
   ========================================================================== */
class RagnosRichTextEditor {
  static allowedTags = new Set([
    "A",
    "B",
    "BLOCKQUOTE",
    "BR",
    "CODE",
    "DIV",
    "EM",
    "H1",
    "H2",
    "H3",
    "H4",
    "H5",
    "H6",
    "HR",
    "I",
    "LI",
    "OL",
    "P",
    "PRE",
    "S",
    "SPAN",
    "STRONG",
    "TABLE",
    "TBODY",
    "TD",
    "TFOOT",
    "TH",
    "THEAD",
    "TR",
    "U",
    "UL",
  ]);

  static blockedTags = new Set([
    "BASE",
    "EMBED",
    "FORM",
    "IFRAME",
    "INPUT",
    "LINK",
    "META",
    "OBJECT",
    "SCRIPT",
    "STYLE",
  ]);

  constructor(textarea) {
    this.textarea = getElement(textarea);
    if (!(this.textarea instanceof HTMLTextAreaElement)) return;
    this.createEditor();
  }

  static sanitize(html) {
    const template = document.createElement("template");
    template.innerHTML = String(html || "");

    Array.from(template.content.querySelectorAll("*")).forEach((element) => {
      if (this.blockedTags.has(element.tagName)) {
        element.remove();
        return;
      }
      if (!this.allowedTags.has(element.tagName)) {
        element.replaceWith(...element.childNodes);
        return;
      }

      Array.from(element.attributes).forEach((attribute) => {
        const name = attribute.name.toLowerCase();
        const commonAttributes = ["class", "colspan", "rowspan", "title"];
        const linkAttributes =
          element.tagName === "A" ? ["href", "target", "rel"] : [];
        if (![...commonAttributes, ...linkAttributes, "style"].includes(name)) {
          element.removeAttribute(attribute.name);
        }
      });

      if (element.tagName === "A") {
        const href = element.getAttribute("href") || "";
        if (!/^(?:https?:|mailto:|tel:|#|\/|\.\/|\.\.\/)/i.test(href)) {
          element.removeAttribute("href");
        }
        if (element.getAttribute("target") === "_blank") {
          element.setAttribute("rel", "noopener noreferrer");
        } else {
          element.removeAttribute("target");
          element.removeAttribute("rel");
        }
      }

      const style = element.getAttribute("style");
      if (style) {
        const safeStyle = style
          .split(";")
          .map((rule) => rule.trim())
          .filter((rule) =>
            /^(?:text-align|margin-left|list-style-type)\s*:/i.test(rule),
          )
          .filter((rule) => !/(?:url|expression|javascript)/i.test(rule))
          .join("; ");
        if (safeStyle) element.setAttribute("style", safeStyle);
        else element.removeAttribute("style");
      }
    });

    return template.innerHTML;
  }

  /** Textos del editor en el idioma de la interfaz (inglés si faltan). */
  texts() {
    return {
      formatBlock: "Paragraph style",
      bold: "Bold",
      underline: "Underline",
      removeFormat: "Clear formatting",
      insertUnorderedList: "Bulleted list",
      insertOrderedList: "Numbered list",
      justifyLeft: "Align left",
      justifyCenter: "Align center",
      justifyRight: "Align right",
      outdent: "Decrease indent",
      indent: "Increase indent",
      table: "Insert table",
      createLink: "Insert link",
      code: "HTML source",
      fullscreen: "Fullscreen",
      help: "Help",
      p: "Paragraph",
      h2: "Heading 2",
      h3: "Heading 3",
      blockquote: "Quote",
      pre: "Code block",
      toolbar: "Text formatting",
      rows: "Rows",
      columns: "Columns",
      title: "Rich text editor",
      helpText: "Select text and use the toolbar to apply styles, lists, alignment, links or tables. HTML source mode accepts only safe formatting markup.",
      ...(globalThis.Ragnos_lang?.editor || {}),
    };
  }

  createEditor() {
    const editor = document.createElement("div");
    editor.className = "ragnos-rich-text border rounded";
    const t = this.texts();
    const label = escapeHtml(this.textarea.labels?.[0]?.textContent.trim() || this.textarea.placeholder || t.title);
    editor.innerHTML = `
      <div class="ragnos-rich-text__toolbar btn-toolbar gap-1 p-2 border-bottom" role="toolbar" aria-label="${t.toolbar}">
        <select class="form-select form-select-sm ragnos-rich-text__style" data-action="formatBlock" aria-label="${t.formatBlock}" title="${t.formatBlock}">
          <option value="p">${t.p}</option>
          <option value="h2">${t.h2}</option>
          <option value="h3">${t.h3}</option>
          <option value="blockquote">${t.blockquote}</option>
          <option value="pre">${t.pre}</option>
        </select>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="bold" aria-label="${t.bold}" title="${t.bold}"><b>B</b></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="underline" aria-label="${t.underline}" title="${t.underline}"><u>U</u></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="removeFormat" aria-label="${t.removeFormat}" title="${t.removeFormat}"><i class="bi bi-eraser"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="insertUnorderedList" aria-label="${t.insertUnorderedList}" title="${t.insertUnorderedList}"><i class="bi bi-list-ul"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="insertOrderedList" aria-label="${t.insertOrderedList}" title="${t.insertOrderedList}"><i class="bi bi-list-ol"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="justifyLeft" aria-label="${t.justifyLeft}" title="${t.justifyLeft}"><i class="bi bi-text-left"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="justifyCenter" aria-label="${t.justifyCenter}" title="${t.justifyCenter}"><i class="bi bi-text-center"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="justifyRight" aria-label="${t.justifyRight}" title="${t.justifyRight}"><i class="bi bi-text-right"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="outdent" aria-label="${t.outdent}" title="${t.outdent}"><i class="bi bi-text-indent-right"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="indent" aria-label="${t.indent}" title="${t.indent}"><i class="bi bi-text-indent-left"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-action="table" aria-label="${t.table}" title="${t.table}"><i class="bi bi-table"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-command="createLink" aria-label="${t.createLink}" title="${t.createLink}"><i class="bi bi-link-45deg"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-action="code" aria-label="${t.code}" title="${t.code}"><i class="bi bi-code-slash"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-action="fullscreen" aria-label="${t.fullscreen}" title="${t.fullscreen}"><i class="bi bi-arrows-fullscreen"></i></button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-action="help" aria-label="${t.help}" title="${t.help}"><i class="bi bi-question-circle"></i></button>
      </div>
      <div class="ragnos-rich-text__content p-3" contenteditable="true" role="textbox" aria-multiline="true" aria-label="${label}"></div>`;
    this.textarea.hidden = true;
    this.textarea.insertAdjacentElement("afterend", editor);
    this.editor = editor;
    this.content = editor.querySelector(".ragnos-rich-text__content");
    this.content.innerHTML = RagnosRichTextEditor.sanitize(this.textarea.value);
    this.sync();

    editor
      .querySelector(".ragnos-rich-text__toolbar")
      .addEventListener("mousedown", (event) => {
        if (event.target.closest("button")) event.preventDefault();
      });
    editor
      .querySelector(".ragnos-rich-text__toolbar")
      .addEventListener("click", (event) => {
        const button = event.target.closest("button");
        if (button) this.runAction(button);
      });
    editor
      .querySelector('[data-action="formatBlock"]')
      .addEventListener("change", (event) => {
        this.restoreSelection();
        document.execCommand("formatBlock", false, event.target.value);
        this.sync();
      });
    ["input", "keyup", "mouseup"].forEach((eventName) => {
      this.content.addEventListener(eventName, () => {
        this.saveSelection();
        if (eventName === "input") this.sync();
      });
    });
    this.content.addEventListener("paste", (event) => this.handlePaste(event));
    this.textarea.form?.addEventListener("submit", () => this.sync());
  }

  runAction(button) {
    this.restoreSelection();
    if (button.dataset.action === "fullscreen") {
      this.editor.classList.toggle("ragnos-rich-text--fullscreen");
      return;
    }
    if (button.dataset.action === "code") {
      const showingCode = this.content.dataset.code === "true";
      if (showingCode) {
        this.content.innerHTML = RagnosRichTextEditor.sanitize(
          this.content.textContent,
        );
      } else {
        this.content.textContent = RagnosRichTextEditor.sanitize(
          this.content.innerHTML,
        );
      }
      this.content.dataset.code = String(!showingCode);
      this.editor.classList.toggle("ragnos-rich-text--code", !showingCode);
      this.sync();
      return;
    }
    if (button.dataset.action === "table") {
      this.insertTable();
      return;
    }
    if (button.dataset.action === "help") {
      this.showHelp();
      return;
    }

    const command = button.dataset.command;
    const value = command === "createLink" ? prompt("URL") : null;
    if (command !== "createLink" || value)
      document.execCommand(command, false, value);
    this.sync();
  }

  saveSelection() {
    const selection = window.getSelection();
    if (!selection?.rangeCount) return;
    const range = selection.getRangeAt(0);
    if (this.content.contains(range.commonAncestorContainer)) {
      this.selection = range.cloneRange();
    }
  }

  restoreSelection() {
    this.content.focus();
    if (!this.selection) return;
    const selection = window.getSelection();
    selection.removeAllRanges();
    selection.addRange(this.selection);
  }

  handlePaste(event) {
    event.preventDefault();
    const clipboard = event.clipboardData;
    const html = clipboard?.getData("text/html");
    const text = clipboard?.getData("text/plain") || "";
    const safeContent = html
      ? RagnosRichTextEditor.sanitize(html)
      : escapeHtml(text).replace(/\r?\n/g, "<br>");
    document.execCommand("insertHTML", false, safeContent);
    this.sync();
  }

  insertTable() {
    const requestedRows = prompt(this.texts().rows, "2");
    if (requestedRows === null) return;
    const requestedColumns = prompt(this.texts().columns, "2");
    if (requestedColumns === null) return;

    const rows = Math.min(
      20,
      Math.max(1, Number.parseInt(requestedRows, 10) || 1),
    );
    const columns = Math.min(
      10,
      Math.max(1, Number.parseInt(requestedColumns, 10) || 1),
    );

    const cells = `<td><br></td>`.repeat(columns);
    const html = `<table class="table table-bordered"><tbody>${`<tr>${cells}</tr>`.repeat(rows)}</tbody></table><p><br></p>`;
    document.execCommand("insertHTML", false, html);
    this.sync();
  }

  showHelp() {
    const { helpText: message, title } = this.texts();
    if (globalThis.Swal) {
      Swal.fire({ icon: "info", title, text: message });
    } else {
      alert(message);
    }
  }

  sync() {
    const html =
      this.content.dataset.code === "true"
        ? this.content.textContent
        : this.content.innerHTML;
    this.textarea.value = RagnosRichTextEditor.sanitize(html);
    dispatchInputEvents(this.textarea);
  }
}

/* ==========================================================================
   4. Ragnos.Utils / RagnosUtils
   ========================================================================== */
class RagnosUtils {
  static async showControllerTableIn(selector, controller, master = "", ancestors = "") {
    try {
      const parameters = { ...(globalThis.Ragnos_csrf || {}) };
      if (master) parameters.Ragnos_master = master;
      if (ancestors) parameters.Ragnos_ancestors = ancestors;
      setHtml(
        selector,
        await getValue(`${controller}/tableByAjax`, parameters),
      );
    } catch (error) {
      console.error("Error loading controller table:", error);
    }
  }

  static async showControllerReportIn(selector, controller) {
    try {
      setHtml(
        selector,
        await getValue(
          `${controller}/reportByAjax`,
          globalThis.Ragnos_csrf || {},
        ),
      );
    } catch (error) {
      console.error("Error loading controller report:", error);
    }
  }
}

/* ==========================================================================
   4b. Ragnos.DetailDrawer / RagnosDetailDrawer
   Single Bootstrap 5 Offcanvas with an internal navigation stack for nested
   master-detail forms (avoids stacked backdrops and preserves parent state).
   ========================================================================== */
class RagnosDetailDrawer {
  static stack = [];
  static el = null;
  static offcanvas = null;
  static closing = false;
  static asking = false;
  static lastFocus = null;

  static ensureDom() {
    if (this.el) return this.el;
    const wrapper = document.createElement("div");
    wrapper.innerHTML = `
      <div class="offcanvas offcanvas-end shadow-lg" tabindex="-1" id="ragnosDetailDrawer"
           aria-labelledby="ragnosDetailDrawerTitle" data-bs-backdrop="true"
           style="width: min(95vw, max(50vw, 760px)); max-width: 100vw;">
        <div class="offcanvas-header border-bottom bg-body-tertiary py-2 px-3 flex-column align-items-stretch gap-1">
          <div class="d-flex align-items-center justify-content-between gap-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
              <button type="button" class="btn btn-sm btn-outline-secondary" id="ragnosDetailDrawer_back" aria-label="${globalThis.Ragnos_lang?.back || "Back"}" hidden>
                <i class="bi bi-arrow-left"></i>
              </button>
              <h5 class="offcanvas-title mb-0 text-truncate" id="ragnosDetailDrawerTitle"></h5>
            </div>
            <button type="button" class="btn-close" id="ragnosDetailDrawer_close" aria-label="${globalThis.Ragnos_lang?.close || "Close"}"></button>
          </div>
          <nav aria-label="breadcrumb" id="ragnosDetailDrawerBreadcrumbWrap" hidden>
            <ol class="breadcrumb mb-0 small" id="ragnosDetailDrawerBreadcrumb"></ol>
          </nav>
        </div>
        <div class="offcanvas-body p-3 flex-grow-0" id="ragnosDetailDrawerBody" style="overflow-y: auto;"></div>
        <div class="border-top bg-body-tertiary px-3 py-2 d-flex justify-content-start align-items-center gap-2" id="ragnosDetailDrawerFooter">
          <button type="button" class="btn btn-success" id="ragnosDetailDrawer_ok"></button>
          <button type="button" class="btn btn-secondary" id="ragnosDetailDrawer_cancel"></button>
        </div>
      </div>`;
    this.el = wrapper.firstElementChild;
    document.body.appendChild(this.el);

    this.el.querySelector("#ragnosDetailDrawer_back").addEventListener("click", () => {
      this.requestPop();
    });
    this.el.querySelector("#ragnosDetailDrawer_cancel").addEventListener("click", () => {
      this.requestPop();
    });
    this.el.querySelector("#ragnosDetailDrawer_close").addEventListener("click", () => {
      this.requestCloseAll();
    });
    this.el.querySelector("#ragnosDetailDrawer_ok").addEventListener("click", () => {
      const top = this.current();
      if (top && typeof top.onSave === "function") top.onSave(top.frameEl);
    });
    // Escape y el clic fuera del panel también preguntan antes de descartar.
    // Escape vuelve un nivel; el clic fuera cierra todo, como la X.
    this.el.addEventListener("hide.bs.offcanvas", (event) => {
      if (event.target !== this.el || this.closing || this.stack.length === 0) return;
      event.preventDefault();
      const top = this.current();
      // La búsqueda atiende Escape por su cuenta (cancela y devuelve el valor anterior).
      if (Ragnos.A11y.usingKeyboard && top.isSearch && top.frameEl.querySelector(".Ragnos-search-widget")) return;
      if (Ragnos.A11y.usingKeyboard) this.requestPop();
      else this.requestCloseAll();
    });
    this.el.addEventListener("hidden.bs.offcanvas", () => {
      this.closing = false;
      const returnFocus = this.stack[0]?.returnFocus || this.lastFocus;
      const body = this.el.querySelector("#ragnosDetailDrawerBody");
      while (this.stack.length > 0) {
        const entry = this.stack.pop();
        if (typeof entry.onAfterClose === "function") entry.onAfterClose();
      }
      body.replaceChildren();
      Ragnos.A11y.recoverFocus(returnFocus);
      this.lastFocus = null;
    });

    this.offcanvas = bootstrap.Offcanvas.getOrCreateInstance(this.el);
    return this.el;
  }

  static current() {
    return this.stack.length > 0 ? this.stack[this.stack.length - 1] : null;
  }

  static isAnyDirty() {
    return this.stack.some((entry) => entry.frameEl.querySelector('[data-dirty="1"]'));
  }

  static isTopDirty() {
    const top = this.current();
    return Boolean(top?.frameEl?.querySelector('[data-dirty="1"]'));
  }

  static async confirmDiscardIfDirty(everything = false) {
    if (!(everything ? this.isAnyDirty() : this.isTopDirty())) return true;
    if (typeof Swal !== "undefined" && Swal.fire) {
      this.asking = true;
      const res = await Swal.fire({
        icon: "warning",
        title: globalThis.Ragnos_lang?.unsavedTitle || "Cambios sin guardar",
        text: globalThis.Ragnos_lang?.unsavedText || "Hay cambios sin guardar en este formulario. ¿Deseas descartarlos?",
        showCancelButton: true,
        confirmButtonText: globalThis.Ragnos_lang?.discard || "Descartar",
        cancelButtonText: globalThis.Ragnos_lang?.keepEditing || "Seguir editando",
      });
      this.asking = false;
      return Boolean(res.isConfirmed);
    }
    return window.confirm(globalThis.Ragnos_lang?.unsavedText || "Hay cambios sin guardar en este formulario. ¿Deseas descartarlos?");
  }

  static push({ title, crumb, parentCrumb, hasDetails, canSave, hideFooter, isSearch, okLabel, cancelLabel, onSave, onAfterClose }) {
    this.ensureDom();
    const body = this.el.querySelector("#ragnosDetailDrawerBody");
    // Antes de ocultar el panel anterior: un elemento oculto pierde el foco.
    const returnFocus = document.activeElement;
    const prev = this.current();
    if (prev) prev.frameEl.hidden = true;

    const frameEl = document.createElement("div");
    frameEl.className = "ragnos-drawer-frame";
    body.appendChild(frameEl);

    const entry = {
      title: title || "",
      crumb: crumb || title || "",
      parentCrumb: this.stack.length === 0 ? (parentCrumb || "") : "",
      hasDetails: Boolean(hasDetails),
      canSave: Boolean(canSave),
      hideFooter: Boolean(hideFooter),
      isSearch: Boolean(isSearch),
      okLabel: okLabel || `<i class="bi bi-check-lg"></i> ${globalThis.Ragnos_lang?.accept || "Aceptar"}`,
      cancelLabel: cancelLabel || `<i class="bi bi-x-lg"></i> ${globalThis.Ragnos_lang?.cancel || "Cancelar"}`,
      onSave,
      onAfterClose,
      frameEl,
      returnFocus,
    };
    this.stack.push(entry);
    this.syncChrome();
    this.offcanvas.show();
    return frameEl;
  }

  static replaceTop(html, { title, crumb, canSave } = {}) {
    const top = this.current();
    if (!top) return;
    if (title !== undefined) top.title = title;
    if (crumb !== undefined) top.crumb = crumb;
    if (canSave !== undefined) top.canSave = Boolean(canSave);
    this.syncChrome();
    setHtml(top.frameEl, html);
    top.frameEl.querySelectorAll("[readonly]").forEach((control) => control.classList.add("text-bg-info"));
  }

  static pop() {
    const top = this.stack.pop();
    if (!top) return;
    top.frameEl.remove();
    if (typeof top.onAfterClose === "function") top.onAfterClose();
    if (this.stack.length === 0) {
      this.lastFocus = top.returnFocus;
      this.offcanvas?.hide();
    } else {
      const prev = this.current();
      prev.frameEl.hidden = false;
      this.syncChrome();
      Ragnos.A11y.recoverFocus(top.returnFocus);
      if (typeof DataTable !== "undefined" && DataTable.tables) {
        DataTable.tables({ visible: true, api: true }).columns.adjust();
      }
    }
  }

  static async requestPop() {
    if (this.asking) return;
    if (!(await this.confirmDiscardIfDirty())) return;
    this.pop();
  }

  static async requestCloseAll() {
    if (this.asking) return;
    if (!(await this.confirmDiscardIfDirty(true))) return;
    this.closing = true;
    this.offcanvas?.hide();
  }

  static syncChrome() {
    const top = this.current();
    if (!top || !this.el) return;
    this.el.querySelector("#ragnosDetailDrawerTitle").textContent = top.title;

    const backBtn = this.el.querySelector("#ragnosDetailDrawer_back");
    backBtn.hidden = this.stack.length <= 1;

    const bcWrap = this.el.querySelector("#ragnosDetailDrawerBreadcrumbWrap");
    const bcList = this.el.querySelector("#ragnosDetailDrawerBreadcrumb");
    const crumbs = [];
    if (this.stack[0]?.parentCrumb) crumbs.push(this.stack[0].parentCrumb);
    this.stack.forEach((item) => crumbs.push(item.crumb));

    if (crumbs.length > 1) {
      bcWrap.hidden = false;
      bcList.innerHTML = crumbs
        .map((label, idx) => {
          const isLast = idx === crumbs.length - 1;
          return `<li class="breadcrumb-item ${isLast ? "active fw-semibold" : ""}">${escapeHtml(label)}</li>`;
        })
        .join("");
    } else {
      bcWrap.hidden = true;
      bcList.innerHTML = "";
    }

    const footer = this.el.querySelector("#ragnosDetailDrawerFooter");
    if (footer) {
      footer.classList.toggle("d-none", top.hideFooter);
      footer.classList.toggle("d-flex", !top.hideFooter);
    }

    const okBtn = this.el.querySelector("#ragnosDetailDrawer_ok");
    okBtn.hidden = !top.canSave;
    okBtn.className = "btn btn-success";
    okBtn.innerHTML = top.okLabel;

    const cancelBtn = this.el.querySelector("#ragnosDetailDrawer_cancel");
    cancelBtn.innerHTML = top.cancelLabel;
  }
}

/* ==========================================================================
   5. Namespace Composition & Top-Level Global Aliases
   ========================================================================== */
Ragnos.Stack = RagnosStack;
Ragnos.Search = RagnosSearch;
Ragnos.Editor = RagnosRichTextEditor;
Ragnos.Utils = RagnosUtils;
Ragnos.DetailDrawer = RagnosDetailDrawer;

window.RagnosStack = RagnosStack;
window.RagnosSearch = RagnosSearch;
window.RagnosRichTextEditor = RagnosRichTextEditor;
window.RagnosUtils = RagnosUtils;
window.RagnosDetailDrawer = RagnosDetailDrawer;
