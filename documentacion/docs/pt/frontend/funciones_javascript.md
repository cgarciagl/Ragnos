# ⚡ Funções JavaScript e namespace `Ragnos`

Este documento descreve as funções utilitárias `getValue` e `getObject`, assim como a arquitetura do namespace unificado `window.Ragnos`, usado no projeto para fazer requisições assíncronas, manipular tabelas e componentes de UI.

!!! info "Namespace global `Ragnos.*`"

    Todas as funções utilitárias e componentes JavaScript do cliente estão organizados dentro do namespace `window.Ragnos`:

    - `Ragnos.Http`: Requisições AJAX e redirecionamentos (`getValue`, `getObject`, `postFormData`, `fixUrl`, etc.).
    - `Ragnos.UI`: Notificações Toast, modais e retorno visual (`showToast`, `showModal`, `cierraModal`, `mostrarCargando`, etc.).
    - `Ragnos.Table`: DataTables e exportação/totais em tabelas (`destroyDataTable`, `ponTablaPaginada`, `exportToExcel`, etc.).
    - `Ragnos.DOM`: Manipulação do DOM e helpers (`onReady`, `getElement`, `debounce`, `moneyFormat`, etc.).
    - `Ragnos.Search`, `Ragnos.Editor`, `Ragnos.Utils`, `Ragnos.Stack`: Componentes de `ragnos.js`.

    Para manter a retrocompatibilidade, todas as funções e classes continuam disponíveis como aliases globais diretos (`getValue`, `showToast`, `RagnosSearch`, etc.).

## `getValue(url, params, callback)`

Faz uma requisição HTTP `POST` a uma URL indicada e devolve a resposta como texto puro.

### Parâmetros

- **`url`** (string): A URL à qual será feita a requisição. É processada internamente com `fixUrl`, por isso pode ser um caminho relativo.
- **`params`** (object, opcional): Um objeto com os parâmetros que serão enviados no corpo da requisição (codificados como `application/x-www-form-urlencoded`).
  - Além dos dados a enviar, este objeto aceita configurações especiais:
    - `timeout` (number): Tempo máximo de espera em milissegundos (padrão: 12000).
    - `retryAttempts` (number): Número de tentativas em caso de falha (padrão: 1).
    - `retryDelay` (number): Intervalo entre tentativas em milissegundos (padrão: 1000).
- **`callback`** (function, opcional): Uma função que será executada ao completar a requisição. Recebe dois argumentos: `(response, error)`.

### Retorno

- Se um `callback` é fornecido, a função não devolve nada e o resultado é tratado no callback.
- Se **não** é fornecido um `callback`, devolve uma `Promise` que resolve com o texto da resposta ou rejeita com um erro.

### Exemplos de uso

!!! tip "Modernize o seu código"

    Embora suportem callbacks, recomendamos fortemente usar a sintaxe `async/await` para um código mais limpo e legível, evitando o "callback hell".

**Uso básico com promessas (async/await):**

```javascript
try {
  const respostaTexto = await getValue("controller/metodo", { id: 123 });
  console.log("Resposta do servidor:", respostaTexto);
} catch (error) {
  console.error("Houve um erro:", error);
}
```

**Uso com callback:**

```javascript
getValue("controller/metodo", { usuario: "joao" }, function (response, error) {
  if (error) {
    console.error("Erro:", error);
  } else {
    console.log("Resposta:", response);
  }
});
```

**Configuração de timeout e novas tentativas:**

```javascript
const params = {
  dado: "valor",
  timeout: 5000, // Esperar no máximo 5 segundos
  retryAttempts: 3, // Tentar até 3 vezes se falhar
};

try {
  const res = await getValue("api/data", params);
} catch (e) {
  console.error("Falhou após 3 tentativas");
}
```

---

## `getObject(purl, pparameters, callbackfunction)`

É uma função que envolve (wrapper) `getValue`. Faz a requisição e tenta automaticamente interpretar a resposta como um objeto JSON.

### Parâmetros

- **`purl`** (string): A URL à qual será feita a requisição.
- **`pparameters`** (object): Objeto com os parâmetros a enviar.
- **`callbackfunction`** (function, opcional): Função de callback que recebe `(objeto, error)`.
  - `objeto`: O resultado interpretado como JSON se tudo deu certo (ou `null` se houve erro).
  - `error`: Objeto de erro se a requisição falhou ou o JSON não é válido (ou `null` se tudo deu certo).

### Retorno

- Se `callbackfunction` é usada, não devolve nada explícito.
- Se `callbackfunction` **não** é usada, devolve uma `Promise` que resolve com o objeto JavaScript interpretado ou rejeita com o erro.

### Exemplos de uso

**Uso básico para obter dados JSON:**

```javascript
// Suponhamos que o servidor devolve: {"nome": "Ragnos", "versao": 1.0}
try {
  const data = await getObject("api/config", { modulo: "admin" });
  console.log("Nome do sistema:", data.nome);
} catch (error) {
  console.error("Erro ao obter a configuração:", error);
}
```

**Uso com callback:**

```javascript
getObject("clientes/buscar", { q: "Empresa X" }, function (clientes, error) {
  if (error) {
    alert("Erro na busca");
    return;
  }

  // 'clientes' já é um array ou objeto JS
  clientes.forEach((c) => console.log(c.nome));
});
```

---

## `Ragnos.Http.csrfHeaders(headers)`

A proteção CSRF está ativa: todo `POST`, `PUT`, `PATCH` ou `DELETE` do navegador deve levar o token (se não, a resposta é 403). `getValue()`, `getObject()`, `exportToExcel()` e `redirectByPost()` o enviam sozinhas. Nos seus próprios `fetch()`, acrescente o cabeçalho com `csrfHeaders()`, que recebe os seus cabeçalhos e soma a eles o do token:

```javascript
await fetch(base_url + "processo/tarefas/arquivar", {
  method: "POST",
  headers: Ragnos.Http.csrfHeaders({ "Content-Type": "application/json" }),
  body: JSON.stringify({ ids: [12, 15] }),
});
```

O token está em `Ragnos_csrf_token` (`{ name, header, hash }`), que o modelo de página do Ragnos publica.

## `RagnosSearch` e classes relacionadas

A classe `RagnosSearch` e seus métodos auxiliares oferecem uma interface padronizada para fazer buscas em inputs, integrando a interface gráfica (botões) e o tratamento dos resultados.

### `RagnosSearch.setupSimpleSearch(elemento, ruta, params, callback)`

Método estático para configurar uma busca simples em um input existente. Transforma o input adicionando ou reutilizando botões de busca e limpeza em um grupo de entrada (`.input-group`), e protege a idempotência com a marca `Ragnosffied`.

#### Parâmetros

- **`elemento`** (string | DOM Element): O seletor CSS ou elemento DOM input em que a busca será habilitada.
- **`ruta`** (string): A URL do servidor (Controlador/Método) que processará a busca.
- **`params`** (object): Configuração adicional.
  - `canSetToNull` (boolean): Define se é mostrado o botão "X" para limpar o campo (padrão: `true`).
- **`callback`** (function, opcional): Função a executar após uma busca ou limpeza bem-sucedida. Recebe o elemento DOM do input como argumento `e`.

#### Retorno

- Devolve o elemento `HTMLInputElement` configurado (ou `null` se o elemento não é válido). Retorna antes se o controle já foi marcado com `Ragnosffied`.

#### Características em destaque

- **Idempotência (`Ragnosffied`)**: Evita a duplicação de listeners e botões se a função é invocada várias vezes sobre o mesmo controle.
- **Busca por botão e tecla `Enter`**: Ao clicar na lupa ou apertar `Enter`, executa a busca enviando o valor atual do input (`input.value`) e impede o envio acidental do formulário.
- **Sincronização de estado e campos ocultos**: Ao esvaziar o input ou apertar o botão de limpeza "X", redefine `input.ragnosSearchData = null` e limpa qualquer campo `hidden` associado.
- **Suporte a hooks por convenção**: Ao completar uma busca ou limpar o campo, procura e executa automaticamente a função global `_{id}OnSearch(control)` ou `_{name}OnSearch(control)` se ela está definida em `custom.js`.

#### Exemplo de uso

```javascript
RagnosSearch.setupSimpleSearch(
  document.querySelector("#meuInput"),
  "admin/usuarios/buscar",
  {},
  function (e) {
    // Os dados do resultado são anexados ao elemento DOM
    const resultado = e.ragnosSearchData;

    if (resultado) {
      console.log("ID selecionado:", resultado.id);
      console.log("Nome:", resultado.nome);
      // Atribuir o valor ao input visível
      e.value = resultado.nome;
    }
  },
);
```

---

### `new RagnosSearch(elemento, params)`

Classe nativa para buscas mais complexas, tipicamente vinculadas a um controlador padrão do sistema (`RagnosController`) que implementa `searchByAjax` e suporta filtros estruturados.

#### Parâmetros (`params`)

Objeto de configuração com:

- **`controller`** (string): Nome do controlador que gerencia a busca (ex.: `'usuarios'`, `'produtos'`). O sistema buscará em `controller/searchByAjax`.
- **`filter`** (string): String em Base64 que contém um array JSON de filtros.
  - Estrutura: `Base64( JSON_String([ {field, op, value}, ... ]) )`.
- **`callback`** (function): Função a executar ao selecionar um resultado.
- **`canSetToNull`** (boolean): (Opcional) Permite limpar o campo.

#### Exemplo de uso

```javascript
new RagnosSearch(document.querySelector("#inputBuscaAvancada"), {
  controller: "usuarios", // Busca em: usuarios/searchByAjax

  // Filtro: usuários ativos (usu_activo = 'S') e do grupo 2
  filter: btoa(
    JSON.stringify([
      { field: "usu_activo", op: "=", value: "S" },
      { field: "usu_grupo", op: "=", value: 2 },
    ]),
  ),

  callback: function (e) {
    const dados = e.ragnosSearchData;
    console.log("Dados recebidos:", dados);

    if (dados && dados.id) {
      // Lógica personalizada
    }
  },
});
```

---

## Hooks do sistema e funções em `custom.js`

O arquivo `custom.js` é o lugar designado para a lógica específica da aplicação, incluindo os "hooks" (ganchos) que o sistema invoca automaticamente com base em convenções de nomes. Isso permite estender a funcionalidade de buscas e tabelas sem modificar o núcleo.

### Convenção de nomes para hooks

O sistema detecta automaticamente funções globais com padrões específicos de nome para executar ações após certos eventos.

#### 1. Hooks de busca (`_NomeCampoOnSearch`)

São executados automaticamente depois que um controle `RagnosSearch` completa uma seleção.

- **Padrão:** `_{id_do_input}OnSearch`
- **Parâmetro:** Recebe o elemento DOM do controle (input).
- **Uso:** Ideal para preencher outros campos do formulário com base no resultado da busca.

**Exemplo do sistema (`_productCodeOnSearch`):**
Quando um produto é selecionado no input `productCode`, esta função procura o input `priceEach` no detalhe do pedido e lhe atribui o preço sugerido (MSRP).

```javascript
// É ativada ao selecionar algo em <input id="productCode" ...>
function _productCodeOnSearch(control) {
  // 'control' é o input do código do produto
  // Acessamos os dados devolvidos pela busca
  const dados = control.ragnosSearchData;

  // Atualizamos outro campo (preço unitário) com o valor MSRP do produto
  const preco = control.closest("form")?.querySelector('input[name="priceEach"]');
  if (preco && dados) preco.value = dados.MSRP;
}
```

#### 2. Hooks de alteração em tabela (`_NomeDoControladorOnChange`)

São executados quando ocorre uma alteração em uma tabela gerenciada (por exemplo, ao adicionar ou editar linhas em uma tabela de detalhe).

- **Padrão:** `_{Controlador}OnChange`, com o nome da classe do detalhe e suas maiúsculas.
- **Parâmetro:** Recebe o objeto do DataTables, não o elemento `<table>`: `tabela.page.info().recordsTotal` dá o número de registros. É chamado ao pedir a recarga da grade; se você precisa dos dados já recarregados, espere o redesenho com `tabela.one("draw", ...)`.
- **Uso:** Recálculo de totais, validações cruzadas.

**Exemplo do sistema (`_OrdenesdetallesOnChange`):**
Cada vez que algo muda na tabela de detalhes de pedidos (`Ordenesdetalles`), o total do pedido inteiro é recalculado chamando o servidor.

```javascript
// É ativada ao alterar um registro do detalhe Tienda\Ordenesdetalles
function _OrdenesdetallesOnChange(tabela) {
  // Obtemos o ID do pedido atual
  const pedido = document.querySelector("input[name='orderNumber']")?.value;
  if (!pedido) return;

  // Chamamos o servidor para recalcular o total
  getObject("tienda/ordenes/calculatotal", { orden: pedido }, function (data) {
    // Atualizamos o campo visual de Total (se a resposta chegou)
    const total = document.querySelector('input[name="total"]');
    if (total && data) total.value = data.total;
  });
}
```

### Funções utilitárias personalizadas

Também é possível definir funções normais para usá-las como callbacks explícitos nas configurações de busca.

**Exemplo (`pruebaBusquedaOffice`):**
Uma função simples feita para ser passada como parâmetro `callback` em `RagnosSearch`.

```javascript
function pruebaBusquedaOffice(e) {
  const dados = e.ragnosSearchData;
  console.log("Os dados da busca por escritório", dados);
}

// Uso:
// new RagnosSearch('#oficina', { ..., callback: pruebaBusquedaOffice });
```

---

## `RagnosUtils.showControllerTableIn(selector, controller, master, ancestors)`

Carrega de forma assíncrona a tabela gerada por um controlador em um elemento específico do DOM. Esta função é fundamental quando se trabalha com relações de "Detalhe" ou quando se quer incorporar uma visualização em tabela de forma dinâmica.

### Parâmetros

- **`selector`** (string | DOM Element): Seletor CSS (ex.: `'#minha_tabela_detalhe'`) ou elemento em que será injetado o conteúdo HTML.
- **`controller`** (string): Nome do controlador (ou caminho URL) que responderá à requisição. Internamente chama o método `tableByAjax` do controlador.
- **`master`** (string, opcional): O ID do registro mestre. Se é fornecido, associa-se ao objeto global de segurança `Ragnos_csrf` para filtrar os resultados por esse ID pai.
- **`ancestors`** (string, opcional): Lista separada por vírgulas dos controladores já abertos na cadeia mestre-detalhe (`Ragnos_ancestors`). O Ragnos a usa para não repetir um detalhe que já é ancestral; normalmente não é preciso passá-la.

### Exemplo de uso

```javascript
// Carregar a tabela de detalhes de um pedido específico
const idPedido = "10123";
RagnosUtils.showControllerTableIn(
  "#conteiner-detalhes",
  "vendas/detalhes",
  idPedido,
);
```

---

## `RagnosUtils.showControllerReportIn(selector, controller)`

Parecida com `showControllerTableIn`, mas para inserir um resumo somente leitura. Chama o método `reportByAjax` do controlador e põe no elemento o HTML que ele devolve.

!!! warning "Quem escreve `reportByAjax` é você"
    Os datasets não trazem esse método. Declare no seu controlador um `public function reportByAjax()` que devolva o HTML; se ele não existe, a requisição responde 404 e o elemento fica como estava.

### Parâmetros

- **`selector`** (string | DOM Element): Seletor CSS ou elemento em que será injetado o relatório.
- **`controller`** (string): Rota do controlador, sem parâmetros. Para enviar parâmetros, use `getValue("rota/reportByAjax", {...})` e `setHtml()`.

### Exemplo de uso

```javascript
// Carregar um resumo estatístico em um div lateral
RagnosUtils.showControllerReportIn(
  "#sidebar-report",
  "estatisticas/grafico_vendas",
);
```

---

## `Ragnos.DOM.moneyFormat(amt, currency, locale)` / `moneyToNumber(amt, locale)`

Dão formato de moeda a um número e convertem em número o que o usuário escreveu. Também existem como funções globais `moneyFormat()` e `moneyToNumber()`.

- **`moneyFormat(amt, currency, locale)`**: devolve o valor com o símbolo e os separadores do locale. Se você não passa `currency` nem `locale`, usa `$currency` e `$locale` de `RagnosConfig`.
- **`moneyToNumber(amt, locale)`**: limpa símbolos e espaços e devolve um número (`0` se o texto está vazio). Se o texto traz ponto e vírgula, o último é o decimal. Se traz um só tipo de separador, decide com o separador decimal do locale: em `pt_BR` ou `es_ES`, `"1.500"` é mil e quinhentos; em `es_MX`, um e meio. Sem `locale`, usa o de `RagnosConfig`.

```javascript
Ragnos.DOM.moneyFormat(1234.5, "BRL", "pt-BR"); // "R$ 1.234,50"
Ragnos.DOM.moneyToNumber("R$ 1.234,56"); // 1234.56 em qualquer locale
Ragnos.DOM.moneyToNumber("1.500", "pt-BR"); // 1500
Ragnos.DOM.moneyToNumber("1.500", "es-MX"); // 1.5
```

Do lado do PHP estão os helpers equivalentes, explicados em [Helpers](../avanzado/helpers.md).

---

## `Ragnos.Table.exportToExcel(fileName, htmlContent)` / `exportToExcel()`

Exporta tabelas HTML e relatórios completos diretamente para o formato nativo do Microsoft Excel (**`.xlsx`**), sem avisos de compatibilidade e preservando a hierarquia visual do relatório (títulos, filtros, subtotais, totais e estilos de célula).

Internamente, envia de forma assíncrona (`fetch` POST) o HTML processado ao endpoint nativo `ragnos/export-xlsx`, que usa `htmlToXLSXFile()` no backend para gerar e baixar um pacote OpenXML legítimo.

### Parâmetros

- **`fileName`** (string): Nome base do arquivo baixado (ex.: `'relatorio_vendas'`). Se não termina em `.xlsx`, a extensão é acrescentada automaticamente.
- **`htmlContent`** (string): Conteúdo HTML que será convertido para Excel (geralmente `document.getElementById('imprimible').innerHTML` ou o HTML de uma tabela).

### Retorno

- Devolve uma `Promise<boolean>` que resolve para `true` se o download começou com sucesso ou `false` se ocorreu algum erro (mostrando um toast de notificação).

### Exemplo de uso

```javascript
// Exportar o contêiner do relatório atual
const nomeArquivo = 'relatorio_empregados_' + Date.now();
const html = document.getElementById('imprimible').innerHTML;

await Ragnos.Table.exportToExcel(nomeArquivo, html);

// Ou pelo alias global direto:
exportToExcel('minha_tabela', document.querySelector('table').outerHTML);
```

---

## `Ragnos.UI.printElement(target, title)` / `printElement()`

Imprime de forma limpa e isolada qualquer contêiner ou elemento do DOM (como `#imprimible`), clonando o conteúdo em um iframe fora da tela, preservando os estilos CSS e temas, e evitando interferências de animações ou elementos de navegação.

### Parâmetros

- **`target`** (string | HTMLElement): Seletor CSS (ex.: `'#imprimible'`) ou referência direta ao nó DOM a imprimir.
- **`title`** (string, opcional): Título para a pré-visualização de impressão e cabeçalho do documento (padrão `document.title`).

### Retorno

- Devolve `true` se o elemento alvo foi encontrado e a impressão foi preparada, ou `false` se o elemento não existe.

### Exemplo de uso

```javascript
// Imprimir o relatório atual
printElement('#imprimible', 'Relatório de vendas por mês');

// Ou pelo namespace:
Ragnos.UI.printElement(document.getElementById('imprimible'), 'Extrato de conta');
```


