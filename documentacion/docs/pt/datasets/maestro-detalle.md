# 📑 Relação mestre-detalhe no Ragnos

Este guia explica como criar uma tela em que há um registro principal (como um **pedido de compra**) e uma lista de elementos relacionados (os **detalhes** ou produtos desse pedido).

## Arquitetura da relação

```mermaid
graph TD
    User["Usuário"] -->|Abre a tela| Master["Controlador mestre<br/>(Ordenes)"]
    Master -->|Renderiza| View["View principal"]
    View -->|Contém| Form["Formulário mestre"]

    subgraph Vinculacion ["Lógica de vinculação"]
        direction TB
        Form -->|"ID do pedido"| Logic{"O pedido existe?"}
        Logic -- NÃO --> Info("Só mostra o formulário")
        Logic -- "SIM (ID=100)" --> LoadDetails["Carrega o controlador de detalhe"]
    end

    LoadDetails -->|"Injeta ID=100 como $this->master"| Detail["Controlador de detalhe<br/>(Ordenesdetalles)"]

    subgraph Detalle ["Zona do detalhe"]
        direction TB
        Detail -->|Aplica o filtro| Filter["WHERE orderNumber = 100"]
        Filter -->|Mostra| Grid["Grade de produtos"]
        Grid -->|Novo registro| NewLine["Formulário de detalhe"]
        NewLine -->|Campo oculto| Hidden["orderNumber = 100"]
    end

    %% Estilos
    classDef mainNode fill:#f9f,stroke:#333,stroke-width:2px;
    classDef detailNode fill:#bbf,stroke:#333,stroke-width:2px;
    classDef logicNode fill:#fff9c4,stroke:#fbc02d,stroke-width:2px;

    style Master fill:#e1bee7,stroke:#4a148c,stroke-width:2px
    style Detail fill:#bbdefb,stroke:#0d47a1,stroke-width:2px
    style Hidden fill:#c8e6c9,stroke:#2e7d32,stroke-dasharray: 5 5
```

A ideia básica é ter dois controladores:

1. **O mestre (Ordenes):** Controla as informações gerais (data, cliente, total).
2. **O detalhe (Ordenesdetalles):** Controla a lista de produtos dentro desse pedido.

---

## 1. Configurando o mestre (controlador `Ordenes`)

Este é o "pai" da relação. Aqui definimos o cabeçalho do pedido.

- **Configuração básica:** Dizemos ao Ragnos para usar a tabela `orders` e que a chave principal é `orderNumber`.
- **Campos:** Definimos os campos normais, como data (`orderDate`), status (`status`) e cliente (`customerNumber`).
- **Campo total (calculado):** Para mostrar o total do pedido sem salvá-lo manualmente, usamos uma pequena consulta SQL dentro da configuração do campo. Essa consulta soma `quantidade * preço` da tabela de detalhes.
- **Ativar o modo detalhe:**
  Há uma linha fundamental que você deve adicionar ao seu controlador mestre para avisar que ele terá "filhos". Você pode passar um único controlador ou um array com vários controladores para criar abas automaticamente:

  **Para um único detalhe:**

  ```php
  $this->setDetailsController('Tienda\Ordenesdetalles');
  ```

  Isso diz ao Ragnos que o controlador `Ordenesdetalles` cuidará dos detalhes relacionados a cada pedido.

  **Para vários detalhes (abas):**
  Se o seu registro principal tem vários tipos de detalhe, passe um array de controladores. O Ragnos gera uma aba por detalhe, com o título (`setTitle()`) de cada um. Na demo, *Clientes* mostra seus pedidos e seus pagamentos:

  ```php
  $this->setDetailsController(['Tienda\Clientesordenes', 'Tienda\Clientespagos']);
  ```

  ![Cliente com as abas Pedidos e Pagamentos](img/detalles_pestanas.jpg)

  Cada detalhe é um dataset completo, com suas próprias permissões: se o usuário não pode ler um deles (na demo, o grupo Invitado não lê `Clientespagos`), a aba não aparece. Cada aba recebe a chave do mestre em `$this->master`, e suas ações em massa, sua importação e o [servidor MCP](../herramientas/mcp.md#mestre-detalhe) trabalham com ela.

### O rodapé como primeira aba

Se o mestre também tem um [`_customFormDataFooter()`](../avanzado/hooks.md#_customformdatafooterid), por exemplo com estatísticas do registro, esse conteúdo é mostrado como a primeira aba, **Resumo**, e os detalhes vêm em seguida. A tela fica mais curta e o resumo é a primeira coisa que se vê ao abrir o registro:

![Cliente com as abas Resumo, Pedidos e Pagamentos](img/footer_pestana.jpg)

- `$this->setFooterTab('Estatísticas')` muda o rótulo; `$this->setFooterTab(false)` deixa o rodapé abaixo do formulário.
- Se o usuário não pode ver nenhum detalhe, o resumo é mostrado sozinho, como uma seção com seu título.
- Em um registro novo não há resumo nem detalhes: eles aparecem ao salvar.
- Sem detalhes, o rodapé continua abaixo do formulário, como sempre.

### Detalhes aninhados e proteção contra ciclos

Um controlador de detalhe também pode declarar seu próprio `setDetailsController()`. Na demo, `Tienda\Clientesordenes` mostra `Tienda\Ordenesdetalles`, então, ao abrir um pedido a partir da aba do cliente, também são consultados os seus itens de produto.

- **Sem referências circulares:** o Ragnos propaga a cadeia de controladores abertos (`Ragnos_ancestors`) e omite automaticamente qualquer detalhe que já apareça como ancestral, cortando qualquer ciclo (`A → B → A`).
- **Profundidade máxima:** por padrão são permitidos até `3` níveis de detalhe aninhados; você pode ajustar isso com `$this->setMaxDetailDepth(2)`.
- **Painel lateral (Offcanvas) com pilha de navegação:** ao abrir ou criar um detalhe, seu formulário é aberto em um painel lateral (`RagnosDetailDrawer`) com breadcrumb contextual do mestre, botão `← Voltar` nos níveis aninhados e confirmação se você tentar fechar com alterações não salvas. Os botões **Aceitar / Cancelar** do mestre permanecem logo abaixo dos seus próprios campos, acima das abas de detalhe.

  A relação se baseia em que o campo `orderNumber` nesses controladores é o mesmo, e ele é a chave primária no mestre.

## 2. Configurando o detalhe (controlador `Ordenesdetalles`)

Este é o "filho". Controla cada linha de produto.

- **O truque do campo oculto:**
  Precisamos que cada produto saiba a que pedido pertence. Para isso, no campo `orderNumber` do detalhe fazemos duas coisas:
  1. Nós o colocamos como `hidden` (oculto), para que o usuário não mexa nele.
  2. Atribuímos a ele o valor padrão `$this->master`.
     _O que isso faz?_ Quando você cria um detalhe a partir do pedido nº 100, o Ragnos preenche automaticamente este campo com o número 100.
- **Filtrar os dados:**
  Não queremos ver _todos_ os produtos de _todos_ os pedidos. No método `_filters()`, acrescentamos uma regra para que só sejam carregados os produtos que coincidam com o ID do mestre atual (`$this->master`).

  ```php
  function _filters()
  {
      $this->modelo->builder()->where('orderNumber', $this->master);
  }
  ```

  Neste trecho, `$this->modelo->builder()` permite interagir diretamente com a consulta SQL que vai gerar a grade. A variável `$this->master` é injetada automaticamente pelo framework quando ele detecta que este controlador está sendo executado como "filho", e contém o ID do registro que está sendo exibido no mestre (neste caso, o número do pedido).

  Como `_filters()` também é aplicado ao ler, editar ou excluir um registro por ID, pela API você deve enviar o mestre no parâmetro `Ragnos_master` (por exemplo, `"Ragnos_master": 10424` no JSON de `save`, ou `?Ragnos_master=10424` ao listar). Sem ele, o detalhe responde como inexistente. A interface web o envia sozinha.

  **O mestre também é verificado.** `Ragnos_master` é enviado pelo cliente, por isso o Ragnos não o aceita sem conferir: o detalhe só responde se o usuário pode ver esse registro em algum dos mestres que o declaram com `setDetailsController()` (permissão de leitura e `_filters()` do mestre). Se não, a grade sai vazia e não é possível ler, salvar nem excluir nada. Além disso, o que é adicionado ou editado no detalhe deve continuar pertencendo a esse mestre: um item cuja chave estrangeira oculta aponte para outro mestre é recusado e desfeito. O Ragnos sabe quais mestres declaram cada detalhe lendo o código de `app/Controllers`, sem criar os controladores.

  Em um terceiro nível (o mestre é, por sua vez, detalhe de outro), o Ragnos não pode aplicar os filtros do mestre sem conhecer o registro do próprio mestre dele; ali ele verifica se o usuário pode ler esse dataset e se o registro existe. Se você precisa de uma regra diferente, redefina `_isMasterVisible()` no detalhe.

- **Atualizar alterações:**
  Usamos funções especiais (chamadas _hooks_), como `_afterInsert` ou `_afterUpdate`, para limpar o cache. Isso garante que, se você adicionar um produto, o total do pedido principal seja recalculado corretamente.
  👉 **[Ver o guia de hooks](../avanzado/hooks.md)**

## Hooks de JavaScript personalizados (opcional)

No arquivo custom.js foi adicionada a seguinte função:

```javascript
// a cada alteração na tabela de detalhes de pedidos
// recalcula o total do pedido
function _OrdenesdetallesOnChange(tabla) {
  const orden = document.querySelector("input[name='orderNumber']")?.value;
  if (!orden) return;
  getObject("tienda/ordenes/calculatotal", { orden: orden }, function (data) {
    const total = document.querySelector('input[name="total"]');
    if (total && data) total.value = data.total;
  });
}
```

Esta função é executada a cada alteração na tabela de detalhes de pedidos. O que ela faz é:

1. Obtém o número do pedido atual a partir do campo oculto.
2. Chama um endpoint (`tienda/ordenes/calculatotal`) para recalcular o total do pedido.
3. Atualiza o campo `total` na tela com o novo valor.

Desse modo, o total estará sempre atualizado cada vez que um produto for adicionado, modificado ou excluído no pedido.

Esta função é vinculada automaticamente graças à convenção de nomes: `_NomeDoControladorOnChange`, em que o nome do controlador é o nome curto da classe PHP, respeitando maiúsculas e minúsculas.

## Resumo do fluxo de trabalho

1. **Você abre um pedido:** Vê os dados gerais (mestre).
2. **O sistema verifica:** Este pedido já existe?
   - **Sim:** Carrega automaticamente a tabela de produtos relacionados no final da tela.
   - **Não:** Oculta a seção de produtos até que você salve o pedido pela primeira vez.
3. **Você adiciona um produto:** Ao criar uma linha na tabela de detalhes, o sistema acrescenta a ela, de forma invisível, o número do pedido pai.
4. **Você salva:** Ao salvar o detalhe, o sistema atualiza os totais e tudo se mantém sincronizado.

Pronto! Com esses passos, duas tabelas funcionam como uma única tela integrada.
