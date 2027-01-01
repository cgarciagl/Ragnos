# Tipos de campo suportados no Ragnos

No Ragnos, os campos de um dataset são definidos com o método `addField()`. Este método é parte fundamental da configuração de um [RDatasetController](datasets.md).
Cada campo é uma **descrição declarativa** de como um atributo do domínio:

- É validado
- É mostrado em formulários
- É mostrado em grades
- É persistido (ou não) no banco de dados

O Ragnos usa esses metadados para gerar automaticamente formulários, validações, listagens e comportamento CRUD.

---

## 1. Estrutura geral de `addField()`

```php
$this->addField('nomeDoCampo', [
    'label' => 'Rótulo visível',
    'rules' => 'regras|de|validacao',
    'type'  => 'tipo',
    'query' => 'expressao SQL'
]);
```

### Parâmetros comuns

| Parâmetro | Descrição |
| --------- | -------------------------------------- |
| `label` | Texto visível em formulários e grades |
| `rules` | Regras de validação (CI4 + Ragnos) |
| `type` | Tipo de campo (opcional) |
| `query` | Expressão SQL para campos calculados |
| `tab` | Nome da aba (opcional) |
| `report` | `false` o remove do [relatório avançado](../avanzado/reportes_automaticos.md#quais-campos-aparecem-como-filtro); `true` inclui um campo `hidden` (opcional) |

!!! tip "Uso do enum `RFieldType` (PHP 8.1+)"

    Além de usar cadeias de texto (ex.: `'type' => 'dropdown'`), o Ragnos suporta o enum `Ragnos\Models\Fields\RFieldType` para atribuir tipos com autocompletar nas IDEs:

    ```php
    use Ragnos\Models\Fields\RFieldType;

    $this->addField('status', [
        'label'   => 'Status',
        'type'    => RFieldType::SELECT,
        'options' => ['A' => 'Ativo', 'I' => 'Inativo']
    ]);
    ```

    Alguns casos do enum têm um nome diferente do tipo de texto equivalente; o Ragnos faz a conversão por você:

    | Enum                         | Equivale a                                |
    | :--------------------------- | :---------------------------------------- |
    | `RFieldType::SELECT`         | `'dropdown'`                              |
    | `RFieldType::CHECKBOX`       | `'switch'`                                |
    | `RFieldType::FILE`           | `'fileupload'`                            |
    | `RFieldType::IMAGE`          | `'imageupload'`                           |
    | `RFieldType::MONEY`          | `'text'` mais a regra `money`             |
    | Os demais (`TEXT`, `DATE`…)  | O mesmo nome em minúsculas                |

!!! tip "Regras de validação"

    O Ragnos adota o poderoso motor de validação do CodeIgniter 4. Você pode usar regras como `required`, `is_unique`, `min_length`, `valid_email`, etc.

    [Consulte todas as regras disponíveis na documentação oficial do CodeIgniter 4](https://codeigniter.com/user_guide/libraries/validation.html#available-rules)

!!! note "Validação `is_unique` simplificada"

    Ao contrário do CodeIgniter 4, em que `is_unique` costuma exigir parâmetros como `is_unique[tabela.campo]`, no Ragnos seu uso foi simplificado: **basta indicar a palavra-chave `is_unique`**.

    O framework detecta automaticamente sobre qual tabela e campo se está operando (usando o que foi definido em `setTableName` e o nome do campo em `addField`) para construir a consulta de verificação. Além disso, trata corretamente as exceções ao editar um registro (detectando sozinho a chave primária definida com `setIdField` para ignorar o registro atual).

    **Casos de uso comuns:**
    É ideal para campos que devem ser únicos em todo o sistema, como:

    - Endereços de **e-mail** em um cadastro de usuários.
    - **Nomes de usuário** ou apelidos.
    - **Códigos de produto** (SKU) ou códigos de barras.
    - **CPF** ou documentos de identidade.

### Organização em abas

O Ragnos permite organizar os campos do formulário em abas para melhorar a usabilidade em formulários extensos.
Basta adicionar a chave `tab` ao array de configuração do campo com o nome da aba desejada.

```php
$this->addField('informacao_basica', [ ... , 'tab' => 'Geral' ]);
$this->addField('detalhes_tecnicos', [ ... , 'tab' => 'Detalhes' ]);
$this->addField('precos', [ ... , 'tab' => 'Finanças' ]);
```

- Os campos que não tiverem uma aba definida vão automaticamente para uma aba com o rótulo **"Geral"**, que é a primeira. Os campos ocultos (e a chave primária) não contam: não criam uma aba "Geral" vazia.
- Se nenhum campo tem uma aba definida, o formulário é mostrado sem abas (comportamento clássico).
- Se ocorre um erro de validação em um campo escondido por uma aba, o Ragnos marca com um ícone vermelho cada aba que tem erros e abre a do primeiro erro.

### Grupos de campos (`setFieldGroups`)

Quando há muitos campos, é mais claro declarar os grupos em um só lugar, depois dos `addField()`:

```php
// app/Controllers/Tienda/Clientes.php
$this->setFieldGroups([
    'Dados gerais' => ['customerName', 'contactFirstName', 'contactLastName', 'phone'],
    'Endereço'     => ['addressLine1', 'addressLine2', 'city', 'state', 'postalCode', 'country'],
    'Crédito'      => ['salesRepEmployeeNumber', 'creditLimit'],
]);
```

![Formulário de Clientes em três abas, acima das abas Resumo, Pedidos e Pagamentos](img/grupos_pestanas.jpg)

- As abas saem na ordem do array; é a forma declarativa da opção `tab`.
- Em um mestre com detalhes, as abas de campos ficam dentro do formulário e as de [Resumo e detalhes](maestro-detalle.md#o-rodape-como-primeira-aba) abaixo; o formulário fica curto.
- Um campo que não existe lança um erro que diz qual é, para não falhar em silêncio.

Com um segundo argumento `'sections'`, os grupos são empilhados como seções com título, tudo à vista:

```php
// app/Controllers/Tienda/Productos.php
$this->setFieldGroups([
    'Produto'          => ['productName', 'productCode', 'productLine', 'productScale', 'productVendor', 'productDescription'],
    'Estoque e preços' => ['quantityInStock', 'buyPrice', 'MSRP'],
], 'sections');
```

![Formulário de Produtos em duas seções](img/grupos_secciones.jpg)

Use abas quando os grupos são consultados separadamente, e seções quando o usuário digita tudo em sequência e só precisa de ordem visual. Se um campo de outra aba tem um erro, fica assim:

![Aba Endereço marcada com o erro de Cidade](img/grupos_error.jpg)

---

## 2. Campo de texto (string)

```php
$this->addField('customerName', [
    'label' => 'Nome',
    'rules' => 'required'
]);
```

- Persistente
- Editável
- Texto livre

---

## 3. Campo de texto multilinha (`textarea`)

Para textos longos, como descrições ou comentários.

```php
$this->addField('productDescription', [
    'label' => 'Descrição',
    'type'  => 'textarea',
    'rules' => 'required'
]);
```

- **Variante HTML:** Use `type => 'htmltextarea'` para ativar o editor nativo de texto formatado. Inclui estilos de parágrafo, listas, alinhamento, recuo, tabelas, links, visualização do código e tela cheia. O conteúdo é limpo duas vezes: no editor e, ao salvar, no servidor. Assim também fica limpo o que chega pela API, pela importação ou pelo MCP, que não passam pelo editor.
    - **Conserva-se** o formato: parágrafos, títulos, listas, tabelas, links, imagens e estilos de texto (cor, tamanho, alinhamento, margens).
    - **Remove-se** o que pode executar código ou cobrir a página: `<script>`, `<iframe>`, `<svg>`, vídeo e áudio, formulários (fica o texto deles), atributos `on...`, links `javascript:` e estilos como `position`.
    - **O que já estava salvo não muda** até que alguém edite esse campo. Para mostrar conteúdo antigo em uma view própria, limpe-o ao imprimi-lo: `<?= \Ragnos\Models\Fields\HtmlCleaner::clean($html) ?>`.
    - O que um hook escreve em `$data` não é limpo: ali quem decide é o seu código.

---

## 4. Campo de data e hora

O Ragnos trata automaticamente a seleção de datas com os controles nativos do navegador, sem plugins nem dependências adicionais.

```php
$this->addField('orderDate', [
    'label' => 'Data do pedido',
    'type'  => 'datetime', // ou 'date'
    'rules' => 'required'
]);
```

- Usa o seletor de data do navegador.

---

## 5. Campo numérico

```php
$this->addField('postalCode', [
    'label' => 'CEP',
    'rules' => 'required|numeric'
]);
```

- Persistente
- Editável
- Numérico

---

## 6. Campo monetário (`money`)

```php
$this->addField('creditLimit', [
    'label' => 'Limite de crédito',
    'rules' => 'required|money'
]);
```

- Validador próprio
- Normalização automática
- Uso financeiro

---

## 7. Campo readonly

```php
$this->addField('Contacto', [
    'label' => 'Contato',
    'rules' => 'readonly'
]);
```

- Visível
- Não editável

**Como funciona?** O Ragnos traduz `readonly` para a regra interna `readonly_Ragnos[campo]`, definida na classe `RagnosRules`. Ao salvar, compara o valor recebido com o valor original do registro (`fieldHasChanged()`); se alguém o alterou (por exemplo, manipulando o formulário ou enviando-o pela API), a validação falha com a mensagem *"O campo não pode ser modificado."*. Assim, `readonly` não é só visual: também é protegido no servidor.

Antes de gravar, o Ragnos faz uma segunda verificação contra o registro salvo, não contra o que o navegador envia, e a aplica igualmente aos campos `disabled`:

| Operação | O que faz com um campo `readonly` ou `disabled` |
| :-- | :-- |
| Edição, mesmo valor ou sem enviar | Nada: conserva o que está salvo |
| Edição, outro valor | Recusa a gravação com a mensagem anterior |
| Inclusão, o campo tem `default` | Salva o `default`, mesmo que a requisição traga outro valor |
| Inclusão, sem `default` | Recusa qualquer valor enviado |

Os seus hooks, esses sim, podem alterá-lo com `$data['campo'] = ...`.

!!! warning "Campos que são habilitados com JavaScript"

    Não use `disabled` em um campo que o seu JavaScript habilita depois: o servidor recusará o que for digitado. Declare o campo normal e desabilite o controle pelo seu JavaScript.

---

## 8. Campo hidden

```php
$this->addField('Contacto', [
    'label' => 'Contato',
    'rules' => 'readonly',
    'type'  => 'hidden'
]);
```

- Não visível em formulários
- Útil para a UX

---

## 9. Campo calculado (`query`)

```php
$this->addField('Contacto', [
    'label' => 'Contato',
    'rules' => 'readonly',
    'query' => "concat(contactLastName, ', ', contactFirstName)",
    'type'  => 'hidden'
]);
```

- Não persistente
- SQL dinâmico
- Somente leitura

---

## 10. Campo relacionado (`addSearch`)

Vincula um campo a outro controlador para selecionar o registro relacionado (chave estrangeira).

```php
$this->addSearch('salesRepEmployeeNumber', 'Tienda\\Empleados');
```

- Chave estrangeira lógica
- É aberto no mesmo painel lateral (Offcanvas) com pilha de navegação dos detalhes (tanto em formulários e detalhes quanto em relatórios).
- Se a busca devolve **um único registro**, ele é selecionado automaticamente, sem exigir clique.
- Se o usuário tem permissão de `insert` ou `update` sobre o cadastro relacionado, o rodapé da busca mostra o botão **Editar** para administrar o cadastro (por exemplo, incluir um registro que falta) e voltar à busca com a tabela atualizada.
- Seletor dinâmico
- Ao salvar, a chave deve ser um registro que o usuário pode ver no outro dataset ([detalhe](datasets.md#a-chave-e-verificada-ao-salvar))
- Sem JOIN manual

> **[Ver a explicação detalhada sobre busca contextual e relatórios no guia de datasets](datasets.md#relacoes-entre-datasets-addsearch)**

---

## 11. Campo chave primária

```php
$this->setIdField('customerNumber');
```

- Identidade do dataset
- Obrigatório

- Por padrão, os campos Id são considerados autoincrementais. Se não for o caso, é preciso incluir explicitamente `$this->setAutoIncrement(false);`.

---

## 12. Campo dropdown (enum)

- Breve descrição: um dropdown (enum) apresenta um conjunto fechado de opções (chave => rótulo). A chave selecionada é armazenada no banco de dados; o rótulo é usado só na interface.

- Configuração típica:
  - type: "dropdown"
  - options: array associativo [valor => rótulo]
  - default: chave padrão
  - rules: validar com regras do CI4 (ex.: required, in_list)
  - recomendado para listas curtas e estáveis; para grandes volumes use addSearch (seletor relacionado).

- Exemplo estático:

```php
$this->addField('status', [
        'label'   => 'Status',
        'type'    => 'dropdown',
        'options' => [
                'shipped'   => 'Enviado',
                'pending'   => 'Pendente',
                'cancelled' => 'Cancelado'
        ],
        'default' => 'pending',
        'rules'   => 'required|in_list[shipped,pending,cancelled]'
]);
```

- Exemplo dinâmico (carregar do banco):

```php
$rows   = $this->db->table('categories')->select('id, name')->get()->getResultArray();
$options = array_column($rows, 'name', 'id');

$this->addField('categoryId', [
        'label'   => 'Categoria',
        'type'    => 'dropdown',
        'options' => $options,
        'rules'   => 'required|in_list[' . implode(',', array_keys($options)) . ']'
]);
```

- Placeholder / opção vazia: acrescente uma entrada com chave vazia para forçar a seleção:
  'options' => ['' => '(Selecione)'] + $options

- Validação e segurança:
  - Use in_list para evitar valores não permitidos.
  - Se as opções são dinâmicas, gere a lista de novo a cada carregamento do formulário para que a in_list coincida.

- UX e desempenho:
  - Dropdown para <~20-30 opções.
  - Para relações com muitas linhas, use addSearch ou um componente do tipo autocompletar.
  - Se você precisa selecionar vários valores, prefira um componente multiselect (ou um campo do tipo relação); não use o dropdown simples.

- Internacionalização: armazene chaves estáveis e traduza os rótulos ao gerar as options, para facilitar mudanças de idioma.

- Persistência: o valor salvo é a chave; se você precisa salvar o rótulo, considere um campo calculado ou uma view.

---

## 13. Campo Switch (booleano)

Renderiza um interruptor (toggle) moderno. Ideal para campos booleanos ou de situação (ativo/inativo).

```php
$this->addField('isActive', [
    'label'   => 'Publicado',
    'type'    => 'switch',
    'default' => 1,          // Valor padrão (checkbox marcado)
    // Opcional: personalizar os valores (por padrão 1 e 0)
    'onValue'  => 'Y',
    'offValue' => 'N'
]);
```

- Trabalha com os valores `1/0` (ou personalizados).
- UI moderna (Bootstrap switch).

---

## 14. Campo Pillbox (tags)

Permite gerenciar uma lista de tags simples. É armazenada no banco de dados como um array JSON.

```php
$this->addField('tags', [
    'label' => 'Tags',
    'type'  => 'pillbox'
]);
```

- **Interface:** Campo de texto que converte as entradas em "pílulas" ao pressionar Enter ou vírgula.
- **Armazenamento:** Array JSON (ex.: `["Vermelho", "Oferta"]`). Requer uma coluna do tipo `JSON` ou `TEXT` no banco.
- **Uso:** Categorização simples, palavras-chave.

---

## 15. Campo Multiselect (várias opções de uma lista fixa)

Como `dropdown`, mas o usuário escolhe **uma ou várias** opções (com busca e um "x" para remover cada uma).

```php
$this->addField('canais', [
    'label'   => 'Canais de atendimento',
    'type'    => 'multiselect', // ou RFieldType::MULTISELECT
    'options' => [
        'WEB' => 'Loja on-line',
        'TEL' => 'Telefone',
        'ATA' => 'Atacado',
    ],
]);
```

- São salvas as **chaves** separadas por vírgula (`WEB,TEL`) em uma coluna de texto (`VARCHAR`/`TEXT`).
- A grade e os relatórios mostram os **rótulos** (`Loja on-line, Telefone`).
- Se você precisa consultar ou contar por opção com SQL, ou relacionar as opções com outra tabela, use uma tabela intermediária com [mestre-detalhe](maestro-detalle.md).

## 16. Envio de arquivos (`fileupload`)

Permite enviar arquivos em geral ao servidor.

- **Persistência:** Salva o **caminho relativo** do arquivo no banco de dados (ex.: `assets/uploads/documento.pdf`).
- **Validação inteligente:** Detecta automaticamente se está sendo feita uma inclusão ou uma edição.
  - Na edição, se o usuário não envia um arquivo novo, o **arquivo anterior é mantido**.
  - Se o campo tem regras de arquivo (ex.: `max_size`, `ext_in`), elas são ignoradas automaticamente quando nenhum arquivo novo é enviado na edição, evitando erros de validação.
- **Criação automática de pastas:** Se o caminho de destino não existe, o sistema tenta criá-lo recursivamente.

```php
$this->addField('documento_anexo', [
    'label'      => 'Documento PDF',
    'type'       => 'fileupload',
    'uploadPath' => 'assets/docs/contratos',  // Pasta de destino (relativa a public/)
    'rules'      => 'uploaded[documento_anexo]|ext_in[documento_anexo,pdf,docx]|max_size[documento_anexo,4096]'
]);
```

### Parâmetros específicos

| Parâmetro | Descrição |
| ------------ | ------------ |
| `uploadPath` | Caminho relativo à pasta pública onde os arquivos serão salvos. Por padrão: `assets/uploads`. |
| `rules` | Regras de validação padrão do CodeIgniter 4 para arquivos (`uploaded`, `max_size`, `ext_in`, `mime_in`, etc.). |
| `accept` | (Opcional) Atributo HTML `accept` do seletor de arquivos, p. ex. `'.pdf,.docx'`. Só filtra o diálogo do navegador; a validação real é feita por `ext_in` ou `mime_in`. Em `imageupload` vale `image/*` por padrão. |
| `downloadExtensions` | (Opcional) Lista de extensões que normalmente são bloqueadas, mas que **este** campo aceita, entregando-as sempre como **download** (nunca são abertas no navegador). Útil para formatos que são dados, como o XML de uma nota fiscal eletrônica (NF-e). Veja [Segurança dos envios](#seguranca-dos-envios). |
| `private` | (Opcional) `true` salva o arquivo **fora** de `public/` e só o entrega por uma rota do Ragnos que verifica a sessão e as permissões por registro. Para dados sensíveis (notas fiscais, documentos de identidade, contratos). Por padrão `false`. Veja [Arquivos privados](#arquivos-privados). |

!!! warning "Importante sobre `uploaded`"

    Embora o Ragnos trate o arquivo como opcional na edição, se você quer que ele seja **obrigatório ao criar**, deve incluir a regra `uploaded[campo]`. O Ragnos a removerá automaticamente só quando for seguro fazê-lo (edição mantendo o arquivo anterior).

### Segurança dos envios

Os arquivos enviados são salvos dentro da pasta pública (`public/`) e servidos pelo servidor web **diretamente**, sem passar pelos filtros do CodeIgniter. Por isso o Ragnos protege os envios de forma automática, sem que você precise configurar nada:

- **Código que o servidor executaria** (`.php`, `.phtml`, `.phar`, `.cgi`, `.pl`, `.py`, `.sh`, `.asp`, `.aspx`, `.jsp`, `.htaccess`…) é **sempre recusado**. Não há como habilitá-lo.
- **Arquivos que o navegador interpreta como uma página** (`.html`, `.htm`, `.xhtml`, `.svg`, `.xml`, `.xsl`, `.mhtml`…) são recusados **por padrão**, porque um `.svg` ou `.html` com um script, aberto pela sua URL, executaria código no domínio da sua aplicação (XSS armazenado).
- A verificação não se baseia só na extensão do nome: o Ragnos revisa a extensão do cliente, a que ele deduz do **conteúdo real** (finfo) e o tipo MIME, por isso renomear um arquivo malicioso não adianta.

Quando o próprio dado é um desses formatos interpretáveis (por exemplo, o **XML de uma NF-e**), você pode permiti-lo em um campo específico com `downloadExtensions`:

```php
$this->addField('nfe', [
    'label'              => 'XML da nota fiscal (NF-e)',
    'type'               => 'fileupload',
    'uploadPath'         => 'assets/docs/nfe',
    'downloadExtensions' => ['xml'],   // por padrão: nada permitido
]);
```

Ao ativá-lo:

- O arquivo é aceito **somente se todas** as suas extensões detectadas estão na lista de permitidas (renomear um `.php` para `.xml` continua sem passar).
- Os executáveis do servidor (`.php`, `.htaccess`…) **nunca** são permitidos, mesmo que você os coloque na lista; eles são descartados e um aviso é registrado.
- O Ragnos deixa na pasta de envio um arquivo `.htaccess` que obriga a **baixar** esses tipos em vez de abri-los (`Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`) e desliga o motor do PHP. Assim o arquivo nunca é executado, nem mesmo ao abri-lo pela sua URL direta.

!!! danger "O Nginx não lê `.htaccess`"

    O `.htaccess` gerado pelo Ragnos **só protege no Apache**. O Nginx serve `public/` diretamente e ignora os `.htaccess`, por isso **sem uma regra equivalente o arquivo NÃO é entregue como download** e voltaria a ser aberto no navegador. Se você usa Nginx e ativa `downloadExtensions`, acrescente à mão uma regra como esta no bloco `server` do site:

    ```nginx
    # Entrega como download os arquivos que o navegador interpretaria.
    location ~* ^/assets/.*\.(xml|xsl|xslt|svg|svgz|html?|xht|xhtml|shtml|mht|mhtml|hta|swf)$ {
        types { }
        default_type application/octet-stream;
        add_header Content-Disposition "attachment" always;
        add_header X-Content-Type-Options "nosniff" always;
    }
    ```

    Ajuste o caminho (`/assets/...`) ao seu `uploadPath`. As imagens e os PDFs não são afetados.

### Arquivos privados

O bloqueio anterior evita que um arquivo enviado *execute* código. Mas há outro risco: um arquivo salvo em `public/` é servido pelo servidor web **a qualquer pessoa que tenha a URL**, sem login, mesmo que o registro ao qual pertence esteja protegido. Para dados sensíveis (notas fiscais, documentos de identidade, contratos) isso não basta.

Marque o campo como `private` para salvá-lo **fora** de `public/` (em `writable/uploads/`) e entregá-lo só por uma rota do Ragnos que verifica a sessão e as permissões:

```php
$this->addField('identificacao', [
    'label'   => 'Documento de identidade',
    'type'    => 'fileupload',
    'private' => true,
]);
```

Com um campo privado:

- O arquivo é salvo em `writable/uploads/<uploadPath>`, que o servidor web não expõe. **Não existe URL direta.**
- O único caminho é a rota `<dataset>/file/<id>?f=<campo>`, que antes de entregar qualquer coisa verifica se há **sessão iniciada** (`checkLogin()`) e se o **registro é visível** para esse usuário (`_isRecordVisible()`, que aplica `_filters()`). Se não for, responde 404 sem revelar se o arquivo existe.
- O caminho salvo é resolvido com `realpath()` dentro da pasta do campo, por isso um valor manipulado como `../../.env` não consegue sair dela.
- Os documentos são entregues como **download** (`attachment` + `nosniff`); as imagens, em linha com seu tipo real, para que possam ser pré-visualizadas no formulário.
- Não é preciso nenhuma regra do Nginx: como o arquivo não é servido diretamente, a questão do servidor web desaparece para os campos privados.

!!! tip "Tornar privado um campo que já tinha arquivos"

    Mudar um campo para `private` não move os arquivos que já estavam em `public/`. Para transferi-los à pasta privada use:

    ```bash
    php spark ragnos:uploads-migrate Loja/Notasfiscais identificacao --dry-run
    php spark ragnos:uploads-migrate Loja/Notasfiscais identificacao
    ```

    `ragnos:doctor` avisa se a pasta privada ficar dentro da raiz pública por uma configuração incorreta.

---

## 17. Envio de imagens (`imageupload`)

Uma especialização de `fileupload` otimizada para imagens.

- **Pré-visualização:** Mostra imediatamente a imagem selecionada antes de salvar.
- **Exibição:** Mostra a imagem armazenada atualmente, se existir.
- **Validação:** Idêntica à de `fileupload`, compatível com as regras `is_image`, `max_dims`, etc.

```php
$this->addField('foto_perfil', [
    'label'      => 'Avatar',
    'type'       => 'imageupload',
    'uploadPath' => 'assets/img/usuarios',
    'rules'      => 'is_image[foto_perfil]|max_size[foto_perfil,2048]',
    'accept'     => 'image/*' // Atributo HTML para o input file
]);
```

!!! tip "Tornar a imagem opcional"

    Se você quer que a imagem seja opcional mesmo ao criar o registro, simplesmente **omita** a regra `uploaded`.

    ```php
    'rules' => 'is_image[foto_perfil]' // Opcional, mas, se algo for enviado, deve ser imagem
    ```

---

## 18. Regras de validação personalizadas

O Ragnos herda a capacidade do CodeIgniter 4 de definir regras de validação personalizadas. Se você precisa de uma validação que não existe por padrão (por exemplo, validar um formato específico de ID ou verificar em um serviço externo), siga estes passos:

### 1. Criar a classe de regras

Crie o arquivo `app/Validation/MyCustomRules.php` (crie a pasta, se ela não existir):

```php
namespace App\Validation;

class MyCustomRules
{
    public function even_number(string $str, string &$error = null): bool
    {
        if ((int)$str % 2 !== 0) {
            $error = "O campo {field} deve ser um número par.";
            return false;
        }
        return true;
    }
}
```

### 2. Registrar a regra

Edite `app/Config/Validation.php` para incluir a sua nova classe no array `$ruleSets`:

```php
public array $ruleSets = [
    // ... regras existentes do CodeIgniter
    \Ragnos\Controllers\RagnosRules::class, // Não a remova: implementa 'readonly'
    \App\Validation\MyCustomRules::class,
];
```

### 3. Usar a regra no dataset

Agora você pode usar a sua regra personalizada no método `addField()` do seu controlador:

```php
$this->addField('quantidade', [
    'label' => 'Quantidade par',
    'rules' => 'required|even_number'
]);
```

---

**No Ragnos, os campos são declarações do domínio, não simples inputs.**

---

## 19. Resumo

| Tipo              | Persistente | Editável |
| ----------------- | ----------- | -------- |
| Texto             | Sim         | Sim      |
| Texto multilinha  | Sim         | Sim      |
| Data / hora       | Sim         | Sim      |
| Numérico          | Sim         | Sim      |
| Money             | Sim         | Sim      |
| Switch (booleano) | Sim         | Sim      |
| Pillbox (tags)    | Sim (JSON)  | Sim      |
| Multiselect       | Sim (chaves) | Sim     |
| Arquivo           | Sim (caminho) | Sim    |
| Imagem            | Sim (caminho) | Sim    |
| Readonly          | Depende     | Não      |
| Hidden            | Depende     | Não      |
| Calculado         | Não         | Não      |
| Relação           | Sim         | Sim      |
| Dropdown          | Sim         | Sim      |
| Chave PK          | Sim         | Sim      |
