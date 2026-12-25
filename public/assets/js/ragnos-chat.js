/* Ragnos: panel del chat con IA (solo consulta).
 *
 * - La respuesta llega como NDJSON: una línea por paso y, al final, el texto.
 * - Todo se dibuja con textContent: ni el modelo ni los datos pueden meter
 *   HTML, enlaces o imágenes (una imagen bastaría para sacar datos a otro sitio).
 *   Los únicos enlaces son los que arma el servidor hacia sus pantallas.
 * - La conversación vive en sessionStorage, por usuario: se borra al cerrar la
 *   pestaña, al salir del sistema y si entra otra persona.
 */
(function () {
  "use strict";

  const PREFIX = "ragnos-chat-";
  const MAX_TURNS = 20;

  const forget = (keep) => {
    Object.keys(sessionStorage)
      .filter((key) => key.startsWith(PREFIX) && key !== keep)
      .forEach((key) => sessionStorage.removeItem(key));
  };

  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };

  /* ---------- Markdown mínimo: párrafos, negritas, cursivas, listas y tablas ---------- */

  /* Cursiva solo si los asteriscos envuelven texto: «2*3*4» y «a * b» se quedan igual. */
  const italics = (parent, text) => {
    const found = /(^|[\s(«"])\*([^\s*](?:[^*]*[^\s*])?)\*(?![\p{L}\d*])/gu;
    let from = 0;
    for (const match of text.matchAll(found)) {
      const start = match.index + match[1].length;
      if (start > from) parent.append(text.slice(from, start));
      parent.append(el("em", "", match[2]));
      from = match.index + match[0].length;
    }
    if (from < text.length) parent.append(text.slice(from));
  };

  const inline = (parent, text) => {
    text.split(/(\*\*[^*]+\*\*|`[^`]+`)/).forEach((part) => {
      if (/^\*\*[^*]+\*\*$/.test(part)) parent.append(el("strong", "", part.slice(2, -2)));
      else if (/^`[^`]+`$/.test(part)) parent.append(el("code", "", part.slice(1, -1)));
      else if (part) italics(parent, part);
    });
    return parent;
  };

  const cells = (line) => line.trim().replace(/^\||\|$/g, "").split("|").map((c) => c.trim());
  const isRow = (line) => /^\s*\|.*\|\s*$/.test(line || "");
  const isRule = (line) => /^\s*\|?[\s:|-]*-[\s:|-]*\|?\s*$/.test(line || "") && line.includes("-");
  const item = /^\s*(?:[-*•]|\d+[.)])\s+/;

  const render = (text) => {
    const root = document.createDocumentFragment();
    const lines = String(text).split(/\r?\n/);
    let i = 0;
    while (i < lines.length) {
      const line = lines[i];
      if (!line.trim()) {
        i++;
      } else if (isRow(line) && isRule(lines[i + 1])) {
        const wrap = el("div", "table-responsive mb-2");
        const table = el("table", "table table-sm table-striped mb-0");
        const head = el("tr");
        cells(line).forEach((c) => {
          const th = inline(el("th"), c);
          th.scope = "col";
          head.append(th);
        });
        const thead = el("thead");
        thead.append(head);
        const body = el("tbody");
        for (i += 2; isRow(lines[i]); i++) {
          const row = el("tr");
          cells(lines[i]).forEach((c) => row.append(inline(el("td"), c)));
          body.append(row);
        }
        table.append(thead, body);
        wrap.append(table);
        root.append(wrap);
      } else if (item.test(line)) {
        const list = el(/^\s*\d/.test(line) ? "ol" : "ul", "mb-2 ps-4");
        for (; i < lines.length && item.test(lines[i]); i++) {
          list.append(inline(el("li"), lines[i].replace(item, "")));
        }
        root.append(list);
      } else if (/^#{1,6}\s/.test(line)) {
        const p = el("p", "mb-2 fw-bold", line.replace(/^#+\s+/, "").replace(/\*\*/g, ""));
        root.append(p);
        i++;
      } else {
        const p = el("p", "mb-2");
        for (let first = true; i < lines.length && lines[i].trim() && !item.test(lines[i]) && !isRow(lines[i]) && !/^#{1,6}\s/.test(lines[i]); i++) {
          if (!first) p.append(document.createElement("br"));
          inline(p, lines[i]);
          first = false;
        }
        if (!p.childNodes.length) {
          p.textContent = lines[i++];
        }
        root.append(p);
      }
    }
    return root;
  };

  /* ---------- Panel ---------- */

  const start = () => {
    const panel = document.getElementById("ragnos-chat");
    if (!panel) {
      // Otra persona sin chat, o el chat se apagó: no queda nada guardado.
      forget();
      return;
    }

    const part = (name) => panel.querySelector(`[data-chat="${name}"]`);
    const texts = JSON.parse(panel.dataset.texts);
    const key = PREFIX + panel.dataset.user;
    const box = part("messages");
    const field = panel.querySelector("textarea");
    let controller = null;
    let turns = [];

    forget(key);
    try {
      turns = JSON.parse(sessionStorage.getItem(key)) || [];
    } catch {
      turns = [];
    }

    const store = () => {
      try {
        sessionStorage.setItem(key, JSON.stringify(turns.slice(-MAX_TURNS)));
      } catch {
        // Sin espacio: la conversación sigue en pantalla.
      }
    };

    const toBottom = () => {
      box.scrollTop = box.scrollHeight;
    };

    const bubble = (who, className) => {
      const node = el("div", `mb-3 ${className}`);
      node.append(el("div", "small fw-semibold text-body-secondary mb-1", who));
      box.append(node);
      return node;
    };

    const showQuestion = (text) => {
      const body = el("div", "d-inline-block text-start rounded-3 px-3 py-2 bg-primary-subtle text-primary-emphasis text-break", text);
      body.style.whiteSpace = "pre-wrap";
      bubble(texts.you, "text-end").append(body);
    };

    /* El resultado de una consulta. Los datos vienen de Ragnos, no del modelo. */
    const results = (item) => {
      const card = el("div", "border rounded mb-2");
      const head = el("div", "small px-2 py-1 bg-body-tertiary border-bottom text-break");
      const link = el("a", "fw-semibold", item.title);
      link.href = item.url;
      head.append(link, `: ${item.summary}`);
      card.append(head);
      if (!item.empty) {
        const wrap = el("div", "table-responsive");
        const table = el("table", "table table-sm table-striped mb-0");
        const thead = el("thead");
        const titles = el("tr");
        item.columns.forEach((column) => {
          const th = el("th", "", column);
          th.scope = "col";
          titles.append(th);
        });
        thead.append(titles);
        const body = el("tbody");
        item.rows.forEach((row) => {
          const line = el("tr");
          row.forEach((value) => line.append(el("td", "", value)));
          body.append(line);
        });
        table.append(thead, body);
        wrap.append(table);
        card.append(wrap);
      }
      if (item.more) card.append(el("div", "small px-2 py-1 text-body-secondary", item.more));
      return card;
    };

    const showAnswer = (node, turn) => {
      // Arriba, antes de leer: lo que Ragnos advierte sobre esta respuesta.
      (turn.notes || []).forEach((note) => {
        node.append(el("div", "small rounded px-2 py-1 mb-2 text-warning-emphasis bg-warning-subtle", note));
      });
      const body = el("div", "text-break");
      body.append(render(turn.a));
      node.append(body);
      (turn.data || []).forEach((item) => node.append(results(item)));
      if (!turn.data && turn.sources?.length) {
        const list = el("div", "small text-body-secondary", `${texts.sources} `);
        turn.sources.forEach((source, i) => {
          if (i) list.append(", ");
          const link = el("a", "", source.title);
          link.href = source.url;
          list.append(link);
        });
        node.append(list);
      }
    };

    const refresh = () => {
      part("clear").hidden = turns.length === 0 || controller !== null;
      part("send").hidden = controller !== null;
      part("stop").hidden = controller === null;
      part("intro").hidden = box.children.length > 1;
    };

    turns.forEach((turn) => {
      showQuestion(turn.q);
      showAnswer(bubble(texts.assistant, ""), turn);
    });
    refresh();

    const ask = async (question) => {
      const history = turns.map((turn) => ({ q: turn.q, a: turn.context || turn.a })).slice(-6);
      showQuestion(question);
      const node = bubble(texts.assistant, "");
      const status = el("div", "text-body-secondary");
      const spinner = el("span", "spinner-border spinner-border-sm me-2");
      spinner.setAttribute("aria-hidden", "true");
      const step = el("span", "", texts.thinking);
      status.append(spinner, step);
      node.append(status);

      controller = new AbortController();
      refresh();
      toBottom();

      const failed = (text) => {
        status.remove();
        const alert = el("div", "alert alert-warning py-2 px-3 mb-0", text);
        node.append(alert);
      };
      let done = false;
      const handle = (event) => {
        if (event.type === "step") {
          step.textContent = event.text;
        } else if (event.type === "answer") {
          done = true;
          status.remove();
          const turn = { q: question, a: event.text, sources: event.sources, data: event.data, notes: event.notes, context: event.context };
          showAnswer(node, turn);
          turns.push(turn);
          store();
        } else if (event.type === "error") {
          done = true;
          failed(event.text);
        }
      };

      try {
        const body = new URLSearchParams({ ...(globalThis.Ragnos_csrf || {}), question, history: JSON.stringify(history) });
        const headers = { "X-Requested-With": "XMLHttpRequest", Accept: "application/x-ndjson" };
        const csrf = globalThis.Ragnos_csrf_token;
        if (csrf) headers[csrf.header] = csrf.hash;
        const response = await fetch(panel.dataset.url, { method: "POST", body, headers, credentials: "same-origin", signal: controller.signal });

        const type = response.headers.get("Content-Type") || "";
        if (type.includes("x-ndjson")) {
          const reader = response.body.getReader();
          const decoder = new TextDecoder();
          let pending = "";
          for (;;) {
            const { value, done: end } = await reader.read();
            pending += decoder.decode(value || new Uint8Array(), { stream: !end });
            const parts = pending.split("\n");
            pending = end ? "" : parts.pop();
            parts.filter((p) => p.trim()).forEach((p) => handle(JSON.parse(p)));
            if (end) break;
          }
        } else if (type.includes("json")) {
          handle(await response.json());
        } else {
          // Una página en lugar de datos: la sesión o el token de la página ya no valen.
          handle({ type: "error", text: texts.session });
        }
        if (!done) failed(texts.network);
      } catch (error) {
        if (!done) failed(error.name === "AbortError" ? texts.stopped : texts.network);
      } finally {
        controller = null;
        refresh();
        // Una respuesta larga se lee desde su pregunta, no desde el final.
        box.scrollTop = node.previousElementSibling.offsetTop - box.offsetTop - 8;
      }
    };

    part("form").addEventListener("submit", (event) => {
      event.preventDefault();
      const question = field.value.trim();
      if (!question || controller) return;
      field.value = "";
      ask(question);
    });
    field.addEventListener("keydown", (event) => {
      // isComposing: Enter que confirma un carácter de un teclado japonés o chino.
      if (event.key === "Enter" && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        part("form").requestSubmit();
      }
    });
    part("stop").addEventListener("click", () => controller?.abort());
    part("clear").addEventListener("click", () => {
      turns = [];
      sessionStorage.removeItem(key);
      [...box.children].forEach((child) => child !== part("intro") && child.remove());
      refresh();
      field.focus();
    });
    panel.addEventListener("shown.bs.offcanvas", () => {
      toBottom();
      field.focus();
    });
    document.addEventListener("click", (event) => {
      if (event.target.closest?.('a[href*="admin/logout"]')) forget();
    });
  };

  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
  else start();
})();
