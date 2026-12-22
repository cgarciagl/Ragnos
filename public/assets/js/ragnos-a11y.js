/* Ragnos: accesibilidad (teclado y lectores de pantalla).
 *
 * Se aplica solo a todas las pantallas, también a las vistas propias de cada
 * proyecto, sin cambiar su aspecto:
 *
 * - Los iconos (<i class="bi ...">) se ocultan a los lectores de pantalla. Sin
 *   esto, un botón que solo tiene icono se anuncia sin nombre aunque tenga title.
 * - Los botones de las tarjetas (maximizar, contraer) y de cerrar reciben nombre.
 * - Si la página no tiene <h1>, su primer título cuenta como título principal, y
 *   la pestaña del navegador muestra ese título y no solo el de la aplicación.
 * - Un elemento con data-ragnos-key responde a Enter y Espacio como a un clic.
 */
window.Ragnos = window.Ragnos || {};

Ragnos.A11y = {
  /** true si lo último que usó la persona fue el teclado (y no el ratón o el dedo). */
  usingKeyboard: false,

  enhance(root = document) {
    const text = (key, fallback) => globalThis.Ragnos_lang?.[key] || fallback;
    const all = (selector) => {
      const found = Array.from(root.querySelectorAll?.(selector) || []);
      if (root.matches?.(selector)) found.unshift(root);
      return found;
    };
    const name = (element, label) => {
      if (!element.hasAttribute("aria-label") && !element.hasAttribute("aria-labelledby") && !element.title) {
        element.setAttribute("aria-label", label);
      }
    };

    all("i.bi:not([aria-hidden]):not([aria-label]):not([role])").forEach((icon) => {
      if (!icon.textContent.trim()) icon.setAttribute("aria-hidden", "true");
    });
    all('[data-lte-toggle="card-maximize"]').forEach((b) => name(b, text("maximize", "Maximize")));
    all('[data-lte-toggle="card-collapse"]').forEach((b) => name(b, text("collapse", "Collapse or expand")));
    all(".btn-close").forEach((b) => name(b, text("close", "Close")));
  },

  /** Título principal de la página y de la pestaña del navegador. */
  describePage() {
    const main = document.querySelector("main");
    const heading = main?.querySelector("h1") || main?.querySelector("h2, h3, h4, h5, h6");
    if (!heading) return;
    if (heading.tagName !== "H1") {
      heading.setAttribute("role", "heading");
      heading.setAttribute("aria-level", "1");
    }
    const title = heading.textContent.replace(/\s+/g, " ").trim();
    const app = document.title.trim();
    if (title && !app.includes(title)) document.title = app ? `${title} · ${app}` : title;
  },

  /**
   * Devuelve el foco a un elemento solo si se perdió (quedó en la página o en
   * algo que ya no se ve), para no quitárselo a quien está escribiendo.
   */
  recoverFocus(element) {
    const active = document.activeElement;
    const lost = !active || active === document.body || active.offsetParent === null || active.id === "ragnosDetailDrawer";
    if (lost && element?.isConnected && element.offsetParent !== null) element.focus({ preventScroll: false });
  },

  /** Primer campo editable de un formulario que se abrió con el teclado. */
  focusFirstField(container) {
    if (!Ragnos.A11y.usingKeyboard) return;
    const field = Array.from(
      container?.querySelectorAll('input:not([type="hidden"]):not([readonly]):not(:disabled):not([tabindex="-1"]), select:not(:disabled):not([tabindex="-1"]), textarea:not([readonly]):not(:disabled)') || [],
    ).find((element) => element.offsetParent !== null);
    field?.focus();
  },

  /**
   * Teclado de una tabla de registros: flechas, Inicio y Fin eligen el renglón
   * y Enter lo abre. Solo el renglón elegido entra en el orden del tabulador.
   *
   * @param {HTMLTableElement} table
   * @param {{select: function(HTMLTableRowElement), open: function(HTMLTableRowElement)}} actions
   */
  gridKeys(table, { select, open }) {
    const tbody = table.tBodies[0];
    const rows = () => Array.from(tbody.rows).filter((row) => !row.classList.contains("child") && !row.querySelector(".dt-empty"));
    const goTo = (row) => {
      if (!row) return;
      select(row);
      row.focus();
    };
    tbody.addEventListener("keydown", (event) => {
      const row = event.target.closest("tr");
      const list = rows();
      const index = list.indexOf(row);
      if (index < 0 || event.target.matches("input, select, textarea") || event.ctrlKey || event.altKey || event.metaKey) return;
      if (event.key === "ArrowDown") goTo(list[index + 1]);
      else if (event.key === "ArrowUp") goTo(list[index - 1]);
      else if (event.key === "Home") goTo(list[0]);
      else if (event.key === "End") goTo(list.at(-1));
      else if (event.key === "Enter" && event.target === row) open(row);
      else return;
      event.preventDefault();
      event.stopPropagation();
    });
    // Flecha abajo en el buscador: pasa a los resultados.
    table.closest(".tablediv")?.querySelector(".dt-search input")?.addEventListener("keydown", (event) => {
      if (event.key !== "ArrowDown") return;
      event.preventDefault();
      goTo(tbody.querySelector(".Ragnos_selected_row") || rows()[0]);
    });
  },

  /** Marca el renglón elegido y deja solo a ese en el orden del tabulador. */
  markRow(tbody, row) {
    Array.from(tbody.rows).forEach((item) => {
      const selected = item === row;
      item.classList.toggle("Ragnos_selected_row", selected);
      if (item.classList.contains("child")) return;
      item.setAttribute("aria-selected", String(selected));
      item.tabIndex = selected ? 0 : -1;
    });
  },

  /**
   * Abrir con doble toque: solo si los dos toques son en el mismo renglón y el
   * dedo no se movió. Deslizar dos veces seguidas la lista no abre un registro.
   */
  doubleTap(tbody, open) {
    let start = null;
    let last = { time: 0, row: null };
    tbody.addEventListener("touchstart", (event) => {
      const touch = event.touches.length === 1 ? event.touches[0] : null;
      start = touch && { x: touch.clientX, y: touch.clientY };
    }, { passive: true });
    tbody.addEventListener("touchend", (event) => {
      const touch = event.changedTouches[0];
      const moved = !start || !touch || Math.hypot(touch.clientX - start.x, touch.clientY - start.y) > 10;
      const row = event.target.closest("tr");
      if (moved || !row) {
        last = { time: 0, row: null };
        return;
      }
      if (last.row === row && Date.now() - last.time < 500) {
        event.preventDefault();
        last = { time: 0, row: null };
        open(row);
        return;
      }
      last = { time: Date.now(), row };
    });
  },
};

document.addEventListener("keydown", (event) => {
  Ragnos.A11y.usingKeyboard = true;
  const target = event.target.closest?.("[data-ragnos-key]");
  if (target && target === event.target && (event.key === "Enter" || event.key === " ")) {
    event.preventDefault();
    target.click();
  }
}, true);
document.addEventListener("pointerdown", () => { Ragnos.A11y.usingKeyboard = false; }, true);

// Un aviso (SweetAlert2) abierto sobre un panel o una ventana de Bootstrap: sin
// esto, Bootstrap regresa el foco al panel y el aviso no se puede usar con Tab.
window.addEventListener("focusin", (event) => {
  if (event.target.closest?.(".swal2-container")) event.stopImmediatePropagation();
}, true);

Ragnos.DOM.onReady(() => {
  Ragnos.A11y.enhance();
  Ragnos.A11y.describePage();
  // Lo que se agrega después: formularios, ventanas, paneles.
  new MutationObserver((changes) => {
    changes.forEach((change) => change.addedNodes.forEach((node) => {
      if (node.nodeType === Node.ELEMENT_NODE) Ragnos.A11y.enhance(node);
    }));
  }).observe(document.body, { childList: true, subtree: true });
});
