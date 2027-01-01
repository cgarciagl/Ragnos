# Guia de uso: modo API do Ragnos

O **Ragnos Framework** suporta controladores híbridos. Isso significa que o mesmo controlador que serve o seu painel administrativo (HTML) pode funcionar como uma **API RESTful** (JSON) sem escrever código adicional.

---

## 📋 Pré-requisitos

1. **Token de acesso:** é obtido com o usuário e a senha, como se explica abaixo.
2. **Endpoint:** A URL é a mesma que você usa no navegador (ex.: `https://seu-site.com/tienda/productos`).

---

## Autenticar-se com o modo API e obter o token

Para usar o modo API, você deve primeiro se autenticar e obter um token. Para isso, envie uma requisição POST ao endpoint de login com as suas credenciais.
**Requisição:**

```http
POST /admin/login
Headers:
  Content-Type: application/json
  Accept: application/json
Body (JSON):
{
    "usuario": "admin",
    "pword": "sua_senha"
}
```

**Resposta (200 OK):**

```json
{
  "status": "success",
  "message": "Login successful",
  "token": "4984656be2ff893362b3b023d0b55df74494fb87552916031143e6431e8d9a7c.6a5c1e80",
  "expires_at": "2026-08-18T00:46:56+00:00",
  "user_id": "1",
  "user_name": "Administrador",
  "user_group": "Administrador"
}
```

Assim você obtém um token que deverá usar nos cabeçalhos das suas próximas requisições à API.

Após 5 senhas erradas, o login responde **429** durante 15 minutos, com os segundos de espera no cabeçalho `Retry-After` ([detalhe](autenticacion_integrada.md#limite-de-tentativas-de-senha)). Guarde o token e reutilize-o: não faça login a cada requisição.

### Validade do token

O token vale **30 dias** a partir da emissão; `expires_at` diz até quando (`null` se não expira). Ele também deixa de valer se o usuário faz login de novo (também na web), encerra a sessão, troca a senha ou tem a conta desativada. Em todos os casos a API responde **401**: o cliente deve fazer login de novo e repetir a requisição.

O prazo é alterado em `app/Config/RagnosConfig.php` e vale também para os tokens já emitidos:

```php
public int $apiTokenLifetime = 7776000; // 90 dias, em segundos (0 = não expira)
```

O banco guarda só a impressão digital SHA-256 do token, por isso ele não pode ser consultado de novo: se o cliente o perder, pede outro. Para emiti-lo no servidor, por exemplo em um comando próprio, use `\Ragnos\Auth\ApiToken::issue($usuarioId)`, que o devolve uma única vez e anula o anterior. Com Shield os tokens são do Shield ([detalhe](autenticacion_integrada.md)).

## 🔐 Autenticação e cabeçalhos

Para ativar o "modo API", o cliente **deve** enviar os seguintes cabeçalhos HTTP. Se não forem enviados, o Ragnos responderá com HTML (redirecionamentos e views).

| Cabeçalho | Valor | Descrição |
| :-- | :-- | :-- |
| `Accept` | `application/json` | **Obrigatório.** Diz ao Ragnos que você não quer HTML, e sim JSON. |
| `Authorization` | `Bearer SEU_TOKEN_AQUI` | **Obrigatório.** Seu token de segurança. |
| `Content-Type` | `application/json` | Necessário quando você envia dados (POST/PUT). |
| `X-Requested-With` | `XMLHttpRequest` | Identifica a requisição como AJAX/Fetch. |

---

## 🛠️ Implementação de referência (Fetch API)

Para facilitar o consumo da API, recomenda-se usar um "wrapper" de fetch como o que está no exemplo `apitest/app.js`:

```javascript
async function apiCall(endpoint, options = {}) {
  const { method = "GET", body = null, token = null, params = {} } = options;
  let url = `${API_BASE}/${endpoint}`;

  // Parâmetros de consulta (Query Params)
  const searchParams = new URLSearchParams();
  for (const [key, val] of Object.entries(params)) {
    if (val) searchParams.set(key, val);
  }
  if (searchParams.toString()) url += "?" + searchParams.toString();

  const headers = {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  };

  if (token) headers["Authorization"] = `Bearer ${token}`;

  const fetchOptions = { method, headers };

  if (body && (method === "POST" || method === "PUT")) {
    headers["Content-Type"] = "application/json";
    fetchOptions.body = JSON.stringify(body);
  }

  const response = await fetch(url, fetchOptions);
  return await response.json();
}
```

---

## 📡 Endpoints e operações

Suponhamos que o seu controlador seja `Tienda/Productos`.

### 1. Listar registros (GET)

Obtém a lista de dados aplicando os filtros da grade.

**Requisição:**

```http
GET /tienda/productos
Headers:
  Accept: application/json
  Authorization: Bearer xyz123
```

**Resposta (200 OK):**

```json
{
  "status": 200,
  "data": [
    { "id": 1, "nome": "Notebook", "preco": "$1,500.00" },
    { "id": 2, "nome": "Mouse", "preco": "$20.00" }
  ],
  "count": 2,
  "total": 122
}
```

Cada linha traz as colunas de `setTableFields()` mais a chave primária, com os valores formatados como na grade (moeda, datas, o texto das relações), mas sem cortar os textos longos. Para os valores originais de um registro use `getRecordByAjax`, que devolve só os campos declarados e a chave primária (nunca outras colunas da tabela nem os campos `password`).

#### Parâmetros de paginação, busca e ordenação

O Ragnos usa internamente o formato de parâmetros do **DataTables** para controlar a grade pela API. Isso permite uma integração fluida com componentes de frontend. Ao fazer requisições `GET` para listar registros, você pode enviar os seguintes parâmetros na _query string_ da URL:

- **Paginação:**
  - `start`: O índice de deslocamento (offset). Indica a partir de qual registro começar (ex.: `0` para a página 1, `10` para a página 2 se o limite é 10).
  - `length`: O número de registros a trazer (limite). Por padrão é 10.
- **Busca:**
  - `search[value]`: Texto para fazer uma busca global em todos os campos habilitados do controlador. Os caracteres `%` e `_` são procurados literalmente (não atuam como curingas do SQL).
- **Ordenação:**
  - `order[0][name]`: (Recomendado) O nome da coluna pela qual você quer ordenar (ex.: `data`, `nome`, `id`).
  - `order[0][dir]`: A direção da ordenação, `asc` (crescente) ou `desc` (decrescente).

##### Exemplo de implementação em JavaScript (Fetch)

Inspirado no exemplo `apitest`, você poderia construir os parâmetros dinamicamente assim:

```javascript
const ITEMS_PER_PAGE = 10;
const currentPage = 1;
const searchTerm = "Notebook";
const sortField = "preco";
const sortDir = "desc";

const params = {
  start: (currentPage - 1) * ITEMS_PER_PAGE,
  length: ITEMS_PER_PAGE,
  "search[value]": searchTerm,
  "order[0][name]": sortField,
  "order[0][dir]": sortDir,
};

// Converter o objeto em query string
const queryString = new URLSearchParams(params).toString();
const url = `/tienda/productos?${queryString}`;

const response = await fetch(url, {
  headers: {
    Accept: "application/json",
    Authorization: `Bearer ${token}`,
    "X-Requested-With": "XMLHttpRequest",
  },
});
const result = await response.json();
console.log("Dados:", result.data); // Registros
console.log("Total:", result.total); // Total filtrado para a paginação
```

---

### 2. Criar um registro (POST)

**Requisição:**

```http
POST /tienda/productos/save
Headers:
  Content-Type: application/json
  Accept: application/json
  Authorization: Bearer xyz123

Body (JSON):
{
    "nome": "Teclado mecânico",
    "preco": 85.50,
    "estoque": 10
}
```

**Resposta (201 Created):**

```json
{
  "status": 201,
  "message": "Registro criado com sucesso.",
  "data": {
    "id": 15
  }
}
```

---

### 3. Atualizar um registro (POST/PUT)

No Ragnos, a atualização é tratada no mesmo endpoint `save`. A diferença é que **você deve incluir o ID** (chave primária): se o registro existe, ele é atualizado. Só são modificados os campos que você envia; os demais conservam seu valor.

**Requisição:**

```http
POST /tienda/productos/save
Headers: ... (os mesmos de cima)

Body (JSON):
{
    "id": 15,
    "preco": 90.00
}
```

**Resposta (200 OK):**

```json
{
  "status": 200,
  "message": "Registro atualizado com sucesso.",
  "data": { "id": 15 }
}
```

#### Campos relacionais (SearchFields)

Se o seu controlador usa `addSearch()` para campos relacionados (por exemplo, `customerNumber`, que abre uma busca de Clientes), no **modo API** você pode enviar simplesmente o ID puro da relação no campo correspondente.

O Ragnos processará automaticamente o valor, sem necessidade dos prefixos internos que a interface web usa.

O ID deve ser um registro que o usuário do token pode ver no dataset relacionado (permissão de leitura e `_filters()`); se não, a resposta é um erro de validação nesse campo. Reenviar sem alterações a chave que o registro já tinha é sempre aceito. Veja [A chave é verificada ao salvar](../datasets/datasets.md#a-chave-e-verificada-ao-salvar).

**Exemplo de pagamento com relação:**

```json
{
  "customerNumber": 103,
  "checkNumber": "ABC-123",
  "paymentDate": "2024-03-24",
  "amount": 500.0
}
```

---

### 4. Excluir um registro (POST/DELETE)

Você pode enviar o ID na URL ou no corpo do JSON.

**Opção A (URL):** `POST /tienda/productos/delete/15`

**Opção B (corpo JSON):**

**Requisição:**

```http
POST /tienda/productos/delete
Headers: ...

Body (JSON):
{
    "id": 15
}
```

**Resposta (200 OK):**

```json
{
  "status": 200,
  "message": "Registro excluído com sucesso"
}
```

---

### 5. Importar registros (POST multipart)

Se o dataset tem `setCanImport(true)`, ele aceita um arquivo CSV ou XLSX em `POST /<dataset>/import`, como `multipart/form-data`:

| Campo | Valor |
|---|---|
| `archivo` | O arquivo `.csv` ou `.xlsx` (máximo de 10 MB; primeira linha = cabeçalhos). |
| `Ragnos_import_mode` | `preview` (padrão), `validate` ou `import`. |
| `Ragnos_import_map` | Opcional. JSON `{"campo": índiceDaColuna}` começando em 0. Sem ele, o Ragnos usa a relação sugerida pelos cabeçalhos. |
| `Ragnos_import_type` | Opcional. Modo: `append` (padrão), `update`, `append_update`, `append_without_update`, `delete` ou `copy`. `delete` e `copy` só se o dataset os ativa com `setImportModes()`. Cada um exige sua permissão (veja [Modos de importação](../datasets/datasets.md#modos-de-importacao)). |
| `Ragnos_import_keys` | Opcional. Campos-chave para encontrar cada registro, em JSON (`["productCode"]`) ou separados por vírgula. Sem ele, a chave primária se vier no arquivo ou um campo `is_unique`. |

```bash
curl -X POST https://seu-dominio.com/tienda/productos/import \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -F archivo=@produtos.csv -F Ragnos_import_mode=import
```

Atualizar preços por código e adicionar os produtos novos:

```bash
curl -X POST https://seu-dominio.com/tienda/productos/import \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -F archivo=@precos.xlsx -F Ragnos_import_mode=import \
  -F Ragnos_import_type=append_update -F Ragnos_import_keys=productCode
```

- `preview` devolve `headers`, as primeiras 5 linhas (`preview`), `total`, os campos importáveis (`fields`, com `keyOnly` para a chave autonumérica e `unique`), a relação sugerida (`mapping`), os modos que o usuário pode usar (`types`) e as chaves sugeridas (`keys`).
- `validate` revisa todas as linhas sem salvar. `import` valida e, se tudo está correto, salva tudo em uma única transação.
- Ambos respondem `{"result": "ok", "total": 120, "imported": 120, "inserted": 100, "updated": 20, "deleted": 0, "skipped": 0, "errors": []}`. Em `validate`, as contagens dizem o que *aconteceria* (`imported` é 0); em `import`, o que foi feito (`imported` = adicionados + atualizados). Com erros respondem **422** e `errors` traz `{row, field, message}` para cada problema (`row` é o número da linha do arquivo, contando o cabeçalho como linha 1); nada é salvo.
- Se o dataset não permite importar, a resposta é **403**; sem arquivo ou com um arquivo ilegível, **400**.

---

### 6. Ações em massa (POST)

Se o dataset tem `setBulkActions()` ou `addBulkAction()`, ele aceita `POST /<dataset>/bulk`:

| Campo | Valor |
|---|---|
| `Ragnos_bulk_action` | `delete`, `export` ou o nome de uma ação própria. |
| `ids` | Lista de chaves primárias (array JSON, ou `ids[]` em um formulário). Máximo de 1000. |

```bash
curl -X POST https://seu-dominio.com/tienda/ordenes/bulk \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"Ragnos_bulk_action": "marcarEnviados", "ids": [10420, 10421]}'
```

Cada registro é processado em sua própria transação. A resposta é **200** com o resumo:

```json
{ "result": "error", "action": "marcarEnviados", "total": 2, "done": 1,
  "errors": [{ "id": "10421", "message": "Está cancelado; não pode ser enviado." }] }
```

`result` é `ok` quando não houve erros. Com `export`, a resposta traz as linhas em `data`, com as colunas da grade. Uma ação que o dataset não tem responde **400** (ou **403** se ele não tem ações em massa); sem `ids`, **400**.

---

## ⚠️ Tratamento de erros

Se algo der errado (validação ou servidor), o Ragnos devolverá um código de status HTTP apropriado e um JSON de erro.

Exemplo: erro de validação (400 Bad Request)

```json
{
  "status": 400,
  "error": 400,
  "messages": {
    "preco": "O campo Preço é obrigatório.",
    "estoque": "O campo Estoque deve conter apenas caracteres numéricos."
  }
}
```

Exemplo: token inválido (401 Unauthorized)

```json
{
  "error": "Unauthorized"
}
```

### Conflitos (409)

Uma atualização pela API salva o que envia, mesmo que outra pessoa tenha alterado esse campo um momento antes. Se o seu cliente mostra um formulário, envie também o valor que o campo tinha ao ser lido, com o prefixo `Ragnos_value_ant_` (em um campo `addSearch`, `Ragnos_id_<campo>` e `Ragnos_value_ant_Ragnos_id_<campo>`):

```json
{ "customerNumber": 112, "phone": "702 555 2222", "Ragnos_value_ant_phone": "702 555 1838" }
```

Se no banco já há outro valor, o Ragnos não salva nada e responde **409 Conflict**:

```json
{
  "status": 409,
  "error": 409,
  "messages": { "general_error": "Outra pessoa alterou este registro enquanto você o editava: Telefone. Nada foi salvo." },
  "conflicts": [
    { "field": "phone", "label": "Telefone", "current": "702 555 1111", "currentText": "702 555 1111", "yoursText": "702 555 2222" }
  ]
}
```

Para salvar mesmo assim, repita a requisição com `Ragnos_value_ant_phone` igual a `current`.

---

## 💻 Exemplos de cliente

### JavaScript (Fetch)

```javascript
const token = "SEU_API_TOKEN";

// Exemplo: salvar produto
fetch("https://seusite.com/tienda/productos/save", {
  method: "POST",
  headers: {
    "Content-Type": "application/json",
    Accept: "application/json",
    Authorization: `Bearer ${token}`,
  },
  body: JSON.stringify({
    nome: "Monitor 4K",
    preco: 300,
  }),
})
  .then((response) => response.json())
  .then((data) => console.log(data))
  .catch((error) => console.error("Erro:", error));
```

### cURL (terminal)

```bash
curl -X GET https://seusite.com/tienda/productos   -H "Accept: application/json"   -H "Authorization: Bearer SEU_API_TOKEN"
```

## CORS: frontends em outro domínio

Se o seu cliente roda em outra origem (por exemplo, Vue em `http://localhost:5173`), o navegador envia antes uma requisição `OPTIONS` (*preflight*) e bloqueia a chamada se o Ragnos não responder com cabeçalhos CORS. O Ragnos traz o filtro `cors` do CodeIgniter pronto, mas desligado. Para ativá-lo:

```php
// app/Config/Cors.php
public array $default = [
    'allowedOrigins'         => ['http://localhost:5173', 'https://app.minhaempresa.com'],
    'allowedOriginsPatterns' => [],
    'supportsCredentials'    => false,
    'allowedHeaders'         => ['Authorization', 'Content-Type', 'Accept'],
    'exposedHeaders'         => [],
    'allowedMethods'         => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],
    'maxAge'                 => 7200,
];

// app/Config/Filters.php
public array $globals = [
    'before' => ['cors', 'csrf' => ['except' => ['admin/login']]],
    'after'  => ['secureheaders', 'cors'],
];
```

O preflight recebe `204` com `Access-Control-Allow-Origin`, e as respostas normais levam o mesmo cabeçalho. Não use `'*'` em uma API com dados privados e deixe `supportsCredentials` em `false`: a API se autentica com o token, não com cookies. As requisições com `Authorization: Bearer` não precisam de token CSRF (veja [Configuração](../fundamentos/configuracion.md#seguranca-csrf-e-cabecalhos-seguros)).

## Documentação OpenAPI

O Ragnos gera uma especificação OpenAPI 3.1 a partir dos controladores registrados em `RagnosConfig`:

- JSON: `GET /api/openapi.json`
- YAML: `GET /api/openapi.yaml`
- Swagger UI local: `GET /api/docs`

A [extensão para Chrome](../herramientas/devtools.md) mostra essas mesmas informações, módulos e campos, dentro das ferramentas de desenvolvimento.

Em desenvolvimento a documentação é pública por padrão. Em produção exige uma sessão do grupo administrador, a menos que `Ragnos_openapi_public` seja habilitado explicitamente. Os endpoints de negócio continuam exigindo `Authorization: Bearer SEU_API_TOKEN`.

Para incluir um controlador, acrescente-o a `Ragnos_openapi_controllers` com sua classe, rota e rótulo. Os campos, regras, tipos, operações CRUD e parâmetros de paginação são inferidos automaticamente. As exceções podem ser acrescentadas no controlador:

```php
public function getOpenApiDefinition(): array
{
    return [
        'paths' => [
            '/tienda/productos' => [
                'get' => [
                    'description' => 'Listagem de produtos disponíveis.',
                ],
            ],
        ],
    ];
}
```

Você também pode validar ou exportar a especificação pela CLI:

```bash
php spark ragnos:openapi --format json --output writable/openapi.json
php spark ragnos:openapi --format yaml --output writable/openapi.yaml
```

## Cliente de testes incluído (`apitest/`)

O repositório inclui na pasta `apitest/` uma pequena aplicação web (HTML + JavaScript, sem dependências de compilação) para testar o modo API sem instalar o Postman nem escrever código. Ela não vem no ZIP nem na instalação com Composer: baixe a pasta do [GitHub](https://github.com/cgarciagl/Ragnos/tree/main/apitest) e copie-a para a raiz do seu projeto. A ferramenta:

- Faz login e obtém o token Bearer.
- Lê a especificação OpenAPI e descobre automaticamente os datasets publicados.
- Permite listar com paginação e busca, criar, editar, excluir e consultar o histórico (`history/{id}`) dos registros.
- Guarda as últimas requisições feitas para revisá-las.

Abra-a no navegador em `http://localhost/seu-projeto/apitest/`. Por padrão ela aponta para `../public/index.php`; se a sua API vive em outra URL, edite `apitest/config.js` ou defina `window.RAGNOS_API_BASE` antes de carregá-lo:

```html
<script>window.RAGNOS_API_BASE = 'https://api.meu-dominio.com';</script>
```

!!! warning "Produção"
    `apitest/` é uma ferramenta de desenvolvimento. Não a publique em servidores de produção.
