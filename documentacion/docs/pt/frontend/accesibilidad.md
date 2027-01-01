# Acessibilidade e uso no celular

As aplicações feitas com o Ragnos podem ser usadas só com o teclado, com leitor de tela e a partir de um celular, sem que você programe nada. Universidades e órgãos públicos costumam exigir isso por norma (WCAG, nível AA).

## Teclado

![Listagem com o foco do teclado em uma linha](img/accesibilidad_teclado.jpg)

| Onde | Tecla | O que faz |
| :--- | :--- | :--- |
| Qualquer tela | `Tab` (o primeiro) | Mostra **Ir para o conteúdo**, que pula o menu |
| Busca da listagem | `↓` | Passa para os resultados |
| Listagem | `↑` `↓` `Home` `End` | Escolhe a linha |
| Listagem | `Enter` | Abre o registro e coloca o cursor no seu primeiro campo |
| Busca de um campo `addSearch` | `↑` `↓` e `Enter` | Escolhe um resultado |
| Busca de um campo `addSearch` | `Esc` | Cancela e volta ao formulário |
| Painel de um detalhe | `Esc` | Volta um nível; se há alterações sem salvar, pergunta |

Ao fechar um formulário ou um painel, o foco volta à linha ou ao botão a partir do qual ele foi aberto. Clicar fora do painel também pergunta antes de descartar alterações.

## Leitores de tela

- Botões, campos, tabelas e janelas têm nome no idioma da interface (`a11y_*` em `app/Language/{es,en,pt}/Ragnos.php`).
- Ao salvar com erros, o foco vai para o primeiro campo com erro e a mensagem é lida junto com ele (`aria-invalid` e `aria-describedby`).
- A aba do navegador mostra o título da tela: *Clientes · Minha Empresa*.

## Celular

![Menu, listagem e formulário em um celular](img/interfaz_celular.jpg)

Em telas pequenas os campos se empilham e as colunas que não cabem passam para uma linha expansível (▶). Um toque escolhe uma linha e dois toques seguidos a abrem.

## Nas suas próprias views

`public/assets/js/ragnos-a11y.js` é carregado em todas as telas e também revisa o que você adiciona depois com JavaScript. Ele faz por você o seguinte:

- Oculta os ícones `<i class="bi ...">` dos leitores de tela.
- Se a página não tem `<h1>`, trata seu primeiro título como o principal.

A você cabe:

```html
<!-- Um botão que só tem ícone precisa de um nome -->
<button type="button" class="btn btn-primary" title="Enviar lembrete">
  <i class="bi bi-envelope"></i>
</button>

<!-- Todo campo precisa do seu rótulo, unido com for/id -->
<label for="numero">Número</label>
<input id="numero" name="numero" class="form-control">

<!-- Um elemento que não é botão nem link, mas reage ao clique -->
<span role="link" tabindex="0" data-ragnos-key onclick="verCliente(103)">Atelier graphique</span>
```

- `data-ragnos-key` faz com que `Enter` e `Espaço` funcionem como um clique. Se você pode usar um `<button>` ou um `<a href>`, é melhor: eles não precisam disso.
- Use as [classes semânticas de cor](personalizacion_ui.md): o contraste delas foi revisado nos dois temas.
- Não comunique algo só com cor; acompanhe com texto ou um ícone.
- Envolva as tabelas largas em `<div class="table-responsive">` para que não alarguem a página no celular.

## Testar

`tests/e2e/demo-a11y.cjs` percorre a demo com o teclado, procura controles sem nome e verifica se nenhuma tela transborda em 360 px:

```bash
npm install --no-save playwright && npx playwright install chromium
RAGNOS_BASE_URL=http://localhost:8080/ node tests/e2e/demo-a11y.cjs
```

Um teste automático não substitui uma pessoa: antes de entregar, percorra a sua tela sem mouse e, se puder, com um leitor como o NVDA (Windows, gratuito) ou o VoiceOver (Mac e iPhone).
