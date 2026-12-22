# Accessibility and mobile use

Applications built with Ragnos can be used with the keyboard alone, with a screen reader and from a phone, with nothing for you to program. Universities and government agencies often require this (WCAG, level AA).

## Keyboard

![Grid with the keyboard focus on a row](img/accesibilidad_teclado.jpg)

| Where | Key | What it does |
| :--- | :--- | :--- |
| Any screen | `Tab` (the first one) | Shows **Skip to content**, which jumps over the menu |
| Grid search box | `↓` | Moves to the results |
| Grid | `↑` `↓` `Home` `End` | Chooses the row |
| Grid | `Enter` | Opens the record and puts the cursor in its first field |
| `addSearch` field lookup | `↑` `↓` and `Enter` | Picks a result |
| `addSearch` field lookup | `Esc` | Cancels and returns to the form |
| Detail panel | `Esc` | Goes back one level; asks first if there are unsaved changes |

When a form or panel closes, the focus returns to the row or button that opened it. Clicking outside the panel also asks before discarding changes.

## Screen readers

- Buttons, fields, tables and dialogs have a name in the interface language (`a11y_*` in `app/Language/{es,en,pt}/Ragnos.php`).
- When saving fails, the focus goes to the first field with an error and the message is read along with it (`aria-invalid` and `aria-describedby`).
- The browser tab shows the screen's title: *Customers · My Company*.

## Phones

![Menu, grid and form on a phone](img/interfaz_celular.jpg)

On small screens the fields stack up and the columns that don't fit move to an expandable row (▶). One tap chooses a row and two quick taps open it.

## In your own views

`public/assets/js/ragnos-a11y.js` loads on every screen and also checks what you add later with JavaScript. It does this for you:

- Hides `<i class="bi ...">` icons from screen readers.
- If the page has no `<h1>`, treats its first heading as the main one.

The rest is up to you:

```html
<!-- An icon-only button needs a name -->
<button type="button" class="btn btn-primary" title="Send reminder">
  <i class="bi bi-envelope"></i>
</button>

<!-- Every field needs its label, joined with for/id -->
<label for="folio">Number</label>
<input id="folio" name="folio" class="form-control">

<!-- An element that is neither a button nor a link but reacts to a click -->
<span role="link" tabindex="0" data-ragnos-key onclick="showCustomer(103)">Atelier graphique</span>
```

- `data-ragnos-key` makes `Enter` and `Space` work like a click. If you can use a `<button>` or an `<a href>`, do: they don't need it.
- Use the [semantic color classes](personalizacion_ui.md): their contrast has been checked in both themes.
- Don't convey something with color alone; add text or an icon.
- Wrap wide tables in `<div class="table-responsive">` so they don't widen the page on a phone.

## Testing it

`tests/e2e/demo-a11y.cjs` walks through the demo with the keyboard, looks for controls without a name and checks that no screen overflows at 360 px:

```bash
npm install --no-save playwright && npx playwright install chromium
RAGNOS_BASE_URL=http://localhost:8080/ node tests/e2e/demo-a11y.cjs
```

An automated test doesn't replace a person: before you deliver, go through your screen without a mouse and, if you can, with a reader such as NVDA (Windows, free) or VoiceOver (Mac and iPhone).
