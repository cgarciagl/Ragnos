# Accesibilidad y uso en celular

Las aplicaciones hechas con Ragnos se pueden usar solo con el teclado, con lector de pantalla y desde un celular, sin que programes nada. Universidades y dependencias de gobierno suelen pedirlo por norma (WCAG, nivel AA).

## Teclado

![Listado con el foco del teclado en un renglón](img/accesibilidad_teclado.jpg)

| Dónde | Tecla | Qué hace |
| :--- | :--- | :--- |
| Cualquier pantalla | `Tab` (el primero) | Muestra **Ir al contenido**, que salta el menú |
| Buscador del listado | `↓` | Pasa a los resultados |
| Listado | `↑` `↓` `Inicio` `Fin` | Elige el renglón |
| Listado | `Enter` | Abre el registro y pone el cursor en su primer campo |
| Búsqueda de un campo `addSearch` | `↑` `↓` y `Enter` | Elige un resultado |
| Búsqueda de un campo `addSearch` | `Esc` | Cancela y regresa al formulario |
| Panel de un detalle | `Esc` | Vuelve un nivel; si hay cambios sin guardar, pregunta |

Al cerrar un formulario o un panel, el foco regresa al renglón o botón desde el que se abrió. Hacer clic fuera del panel también pregunta antes de descartar cambios.

## Lectores de pantalla

- Botones, campos, tablas y ventanas tienen nombre en el idioma de la interfaz (`a11y_*` en `app/Language/{es,en,pt}/Ragnos.php`).
- Al guardar con errores, el foco va al primer campo con error y el mensaje se lee junto con él (`aria-invalid` y `aria-describedby`).
- La pestaña del navegador muestra el título de la pantalla: *Clientes · Mi Empresa*.

## Celular

![Menú, listado y formulario en un celular](img/interfaz_celular.jpg)

En pantallas chicas los campos se apilan y las columnas que no caben pasan a un renglón desplegable (▶). Un toque elige un renglón y dos toques seguidos lo abren.

## En tus propias vistas

`public/assets/js/ragnos-a11y.js` se carga en todas las pantallas y también revisa lo que agregas después con JavaScript. Hace por ti lo siguiente:

- Oculta los iconos `<i class="bi ...">` a los lectores de pantalla.
- Si la página no tiene `<h1>`, trata su primer título como el principal.

A ti te toca:

```html
<!-- Un botón que solo tiene icono necesita un nombre -->
<button type="button" class="btn btn-primary" title="Enviar recordatorio">
  <i class="bi bi-envelope"></i>
</button>

<!-- Todo campo necesita su etiqueta, unida con for/id -->
<label for="folio">Folio</label>
<input id="folio" name="folio" class="form-control">

<!-- Un elemento que no es botón ni enlace, pero reacciona al clic -->
<span role="link" tabindex="0" data-ragnos-key onclick="verCliente(103)">Atelier graphique</span>
```

- `data-ragnos-key` hace que `Enter` y `Espacio` funcionen como un clic. Si puedes usar un `<button>` o un `<a href>`, es mejor: no lo necesitan.
- Usa las [clases semánticas de color](personalizacion_ui.md): su contraste está revisado en los dos temas.
- No comuniques algo solo con color; acompáñalo con texto o un icono.
- Encierra las tablas anchas en `<div class="table-responsive">` para que no ensanchen la página en el celular.

## Probarlo

`tests/e2e/demo-a11y.cjs` recorre la demo con el teclado, busca controles sin nombre y revisa que ninguna pantalla se salga en 360 px:

```bash
npm install --no-save playwright && npx playwright install chromium
RAGNOS_BASE_URL=http://localhost:8080/ node tests/e2e/demo-a11y.cjs
```

Una prueba automática no sustituye a una persona: antes de entregar, recorre tu pantalla sin ratón y, si puedes, con un lector como NVDA (Windows, gratuito) o VoiceOver (Mac y iPhone).
