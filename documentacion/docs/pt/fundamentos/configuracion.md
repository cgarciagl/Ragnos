# Configuração do Ragnos

Além da configuração padrão do CodeIgniter 4 (banco de dados, rotas, etc.), o Ragnos inclui um arquivo de configuração específico para personalizar o comportamento global do framework.

## Arquivo de configuração

O arquivo fica em `app/Config/RagnosConfig.php`.

```php
namespace Config;

use CodeIgniter\Config\BaseConfig;

class RagnosConfig extends BaseConfig
{
    public $Ragnos_application_title = '🏪 Loja';
    public $Ragnos_footer_text = '© Minha Empresa. Todos os direitos reservados.';
    public $Ragnos_theme_color = 'primary';
    public $Ragnos_all_to_uppercase = false;

    public $currency = 'BRL';
    public $locale = 'pt_BR';
}
```

## Variáveis disponíveis

### Identidade da aplicação

| Variável | Tipo | Descrição |
| :-- | :-- | :-- |
| `$Ragnos_application_title` | `string` | Define o nome público da aplicação. Este texto aparece na barra superior (Topbar), no menu lateral (Sidebar) e nos cabeçalhos de página. |
| `$Ragnos_footer_text` | `string` | Texto do rodapé do template. |
| `$Ragnos_theme_color` | `string` | Cor da interface (por padrão `primary`, o azul de fábrica). Veja [Cor da interface](#cor-da-interface). |

### Cor da interface

`$Ragnos_theme_color` pinta os botões principais, os links, as abas, a paginação, o foco dos campos e os dashboards, no tema claro e no escuro, e a tela de entrada, que é sempre clara:

```php
public $Ragnos_theme_color = '#0f766e';   // ou um nome: 'teal', 'indigo', 'purple', 'red'...
```

![Clientes com a cor #0f766e, no tema claro e no escuro](img/tema_color.jpg)

- **Valores:** um hexadecimal (`#0f766e` ou `#abc`) ou um nome do Bootstrap: `blue`, `indigo`, `purple`, `pink`, `red`, `orange`, `yellow`, `green`, `teal`, `cyan`, `gray`, `dark`, `success`, `danger`, `warning`, `info` ou `secondary`. Um valor que não é entendido mantém o azul de fábrica.
- **Sempre legível:** o Ragnos mede o contraste. Com um amarelo, o texto dos botões sai preto e os links usam um tom mais escuro; com um azul-marinho, o tema escuro usa um mais claro.
- **Não altera** o verde de *Aceitar*, o vermelho de excluir, o logotipo nem as cores que suas views ou gráficos escrevem à mão. No seu CSS use `var(--bs-primary)` e no JavaScript `RagnosConfig.themeColor` para seguir a cor configurada.

### Comportamento dos dados

| Variável | Tipo | Descrição |
| :-- | :-- | :-- |
| `$Ragnos_all_to_uppercase` | `bool` | Se for definida como `true`, converte em maiúsculas o que é digitado nos campos de texto dos formulários gerados automaticamente (não nos de senha). |

### Regionalização

| Variável | Tipo | Descrição |
| :-- | :-- | :-- |
| `$currency` | `string` | Define o código da moeda padrão (ex.: 'USD', 'BRL', 'EUR') usado nos helpers de formatação de dinheiro. |
| `$locale` | `string` | Define o locale padrão para formatos de data e número (ex.: 'pt_BR', 'en_US'). Nota: isso é independente do idioma da interface, controlado pelo CI4. |

> **Formato de moeda:** A combinação padrão de fábrica (`$locale = 'es_MX'` e `$currency = 'USD'`) conserva o formato `$1,234.56`. Se você mudar `$locale` e `$currency` (por exemplo, `'pt_BR'`/`'BRL'`, `'es_ES'`/`'EUR'` ou `'ja_JP'`/`'JPY'`), o Ragnos adapta automaticamente o símbolo, os separadores de milhar/decimal e a quantidade de casas decimais em tabelas, formulários e dashboards, salvando sempre o número puro no banco de dados.

### Autenticação e API

| Variável | Tipo | Descrição |
| :-- | :-- | :-- |
| `$authDriver` | `string` | Driver de autenticação: `native` (padrão) ou `shield`. Pode ser fixado no `.env` com `ragnos.authDriver`. Veja [Autenticação](../avanzado/autenticacion_integrada.md). |
| `$twoFactorRequiredGroups` | `array` | Grupos que devem usar a verificação em duas etapas (vazio por padrão). Só com a autenticação nativa. Veja [Verificação em duas etapas](../avanzado/autenticacion_integrada.md#verificacao-em-duas-etapas-totp). |
| `$loginMaxFailures`, `$loginMaxFailuresPerIp`, `$loginMaxFailuresPerAccount`, `$loginLockSeconds` | `int` | Limite de tentativas de senha do login nativo: 5 por usuário e endereço IP, 100 por endereço, 100 por conta e 900 segundos de bloqueio (0 = sem esse limite). Veja [Tentativas de senha](../avanzado/autenticacion_integrada.md#limite-de-tentativas-de-senha). |
| `$apiTokenLifetime` | `int` | Segundos de validade de um token da API do login nativo: `2592000` (30 dias). 0 = não expira. Veja [Validade do token](../avanzado/guia_modo_api.md#validade-do-token). |
| `$shieldAdminGroups` | `array` | Com Shield, grupos tratados como administradores (`superadmin`, `admin`, `administrador` por padrão): veem a auditoria e a tela de permissões. |
| `$shieldPublicRegistration` | `bool` | Com Shield, `true` se o cadastro público (`$allowRegistration` em `Config/Auth.php`) está aberto de propósito: `ragnos:doctor` o informa como aviso e não como erro em produção (`false` por padrão). Veja [Instalar e configurar o Shield](../avanzado/autenticacion_integrada.md#instalar-e-configurar-o-shield). |
| `$Ragnos_openapi_*` | vários | Ativam e configuram a documentação OpenAPI (`enabled`, `public`, `title`, `version`, `controllers`). Veja [Modo API](../avanzado/guia_modo_api.md#documentacao-openapi). |

## Roteamento: a URL sai do arquivo

No Ragnos você nunca escreve rotas à mão: a URL de cada tela sai do caminho do seu arquivo em `app/Controllers` (`Tienda/Productos.php` → `tienda/productos`) e cada método público próprio acrescenta um segmento (`tienda/ordenes/calculatotal`).

O Ragnos **não precisa** do Auto Routing (Legacy) do CodeIgniter 4 para cumprir essa convenção. Há dois mecanismos, e ambos produzem exatamente as mesmas URLs:

| | Auto Routing (Legacy) | Rotas explícitas (`RagnosRoutes::discover`) |
| :-- | :-- | :-- |
| Quando atua | `$autoRoute = true` em `app/Config/Routing.php` (valor da instalação) | `$autoRoute = false`; a chamada já está em `app/Config/Routes.php` |
| O que fica exposto | Qualquer método público, inclusive herdado (em um dataset, só suas ações e os métodos públicos da sua classe) | Só as ações do Ragnos e os métodos que o seu controlador declara |
| Rotas que você escreve | Nenhuma | Nenhuma |
| Recomendado para | Desenvolvimento | Produção |

A instalação traz o Auto Routing ligado (o CodeIgniter o traz desligado de fábrica) só por comodidade durante o desenvolvimento: qualquer controlador que você criar responde na hora. Nenhuma função do Ragnos depende dele; desligá-lo não remove telas, menus, buscas, relatórios nem o modo API.

### Trabalhar sem Auto Routing (rotas explícitas)

Para produção, ou se a sua política de segurança proíbe o Auto Routing, basta mudar uma linha em `app/Config/Routing.php`:

```php
public bool $autoRoute = false;
```

Ao detectar isso, `app/Config/Routes.php` chama `Ragnos\Routing\RagnosRoutes::discover($routes)`, que percorre `app/Controllers` e registra, para cada controlador:

| Tipo de controlador | Rotas que registra |
| :-- | :-- |
| `RDatasetController` / `RQueryController` | `index` e as ações que as views, o JavaScript e o modo API usam (`getAjaxGridData`, `getFormData`, `formProcess`, `searchByAjax`, `tableByAjax`, `getRecordByAjax`, `ajaxdelete`, `save`, `delete`, `history`, `getFieldsConfig`, `getTableFields`, `genericAdvancedReport`, `search`, `import`, `bulk`, `file`, `savedFilters`) |
| `RProcessController` | `showProgress` e `start` |
| Qualquer outro controlador | Seus próprios métodos públicos |

Em todos os casos também são acrescentados os métodos públicos que a própria classe declara (por exemplo, `Ordenes::calculatotal` ou `Reportes::ventaspormes`). As URLs são as mesmas que com Auto Routing, então menus e links não mudam.

!!! tip "Mais seguro que o Auto Routing"

    Com o Auto Routing, qualquer método público, inclusive herdado, é alcançável por URL. Os datasets se protegem sozinhos (um *setter* como `setSortingField()` ou o método de uma ação em massa dão 404), mas nos demais controladores todo método público responde: declare `protected` o que não for uma tela. `RagnosRoutes` só expõe ações conhecidas e os métodos que você declarou.

Se você prefere declarar cada controlador à mão, use os métodos individuais em `Routes.php`:

```php
use Ragnos\Routing\RagnosRoutes;

RagnosRoutes::dataset($routes, 'tienda/productos', \App\Controllers\Tienda\Productos::class);
RagnosRoutes::process($routes, 'tienda/proceso', \App\Controllers\Tienda\Proceso::class);
RagnosRoutes::controller($routes, 'admin', \App\Controllers\Admin::class);
```

## Pasta pública (`public`)

Por padrão, a pasta raiz do site se chama `public`, igual ao CodeIgniter 4. Se o seu servidor ou hospedagem exige outro nome (`content`, `public_html`, `www`, …) ou você simplesmente prefere um diferente, pode mudá-lo assim:

1. Renomeie a pasta (por exemplo, de `public` para `content`).
2. Atualize o caminho em `app/Config/Paths.php`:

    ```php
    public string $publicDirectory = __DIR__ . '/../../content';
    ```

3. Aponte o *Document Root* do seu servidor web para a pasta renomeada.
4. Ajuste os caminhos que mencionem o nome anterior: a URL de acesso (`app.baseURL` no `.env`), a linha do `.gitignore` que exclui as imagens enviadas pelos usuários (`public/assets/img/usuarios/*`) e, se você usa o testador de API, `apitest/config.js` e `apitest/app.js` (apontam para `../public/index.php`).

O navegador entra pelo `index.php` dessa pasta, que não precisa de mudanças. `$publicDirectory` é usado pelo `php spark` (inclusive `php spark serve`) e pelos testes automatizados.

!!! warning "A raiz do site é a pasta pública, não o projeto"

    Se o servidor web aponta para a pasta do projeto, qualquer pessoa pode pedir `https://seu-site/.env` e ler a senha do banco de dados. No Apache, o `.htaccess` da raiz do projeto impede isso (responde 403 a tudo o que não estiver na pasta pública); conserve-o ao enviar o projeto e, se você está atualizando de uma versão anterior, copie-o. **O Nginx não lê `.htaccess`**: ali, `root` deve apontar para `public/`. `php spark ragnos:doctor` pede esses arquivos por HTTP, como faria um estranho, e avisa se o servidor os entrega.

!!! note "Nomes de pasta nesta documentação"

    Em todos os exemplos desta documentação a pasta pública se chama `public` (por exemplo, `public/assets/js/custom.js`). Se você a renomeou, substitua mentalmente `public` pelo nome que escolheu.

## Segurança: CSRF e cabeçalhos seguros

A proteção **CSRF** e os **cabeçalhos seguros** do CodeIgniter vêm ativos em `app/Config/Filters.php`:

```php
public array $aliases = [
    'csrf' => \Ragnos\Filters\RagnosCsrf::class,
    // ...
];

public array $globals = [
    'before' => [
        'csrf' => ['except' => ['admin/login']],
    ],
    'after' => [
        'secureheaders',
    ],
];
```

- `Ragnos\Filters\RagnosCsrf` é o filtro CSRF do CI4 que **ignora as requisições com `Authorization: Bearer`** (modo API): essas se autenticam com o token, não com o cookie de sessão. `admin/login` fica de fora para que um cliente da API possa obter seu token.
- Todo `POST`, `PUT`, `PATCH` ou `DELETE` do navegador sem token responde **403**. As telas do Ragnos (grade, formulários, buscas, relatórios, `getValue()`, `getObject()`, `exportToExcel()`) enviam o token sozinhas.
- Nos seus próprios `fetch()` use `Ragnos.Http.csrfHeaders()`; nos seus formulários HTML, `<?= csrf_field() ?>`.
- Em `app/Config/Security.php`, o Ragnos usa `$regenerate = false` (as telas fazem muitas requisições AJAX com o mesmo token) e `$expires = 0` (o token dura a sessão do navegador).
- Em testes com `FeatureTestTrait`, acrescente `$this->csrfFields()` aos dados de um `POST`.

!!! warning "Projetos criados com a versão 1.1 ou anterior"

    `app/Config/Filters.php` e `Security.php` são seus e uma atualização não os altera. Copie as mudanças acima para ativar a proteção. Veja [Atualizar o Ragnos](actualizacion.md).

Para um frontend em outro domínio que consome a API, configure o **CORS** como explicado no [guia do modo API](../avanzado/guia_modo_api.md#cors-frontends-em-outro-dominio).

## Idioma da interface

Os textos do framework (abas, busca, botões, mensagens, tela de acesso) saem de `app/Language/{es,en,pt}/Ragnos.php` e `Admin.php` (espanhol, inglês e português). Para mudar o idioma:

```ini
# .env
app.defaultLocale = pt
```

(ou `$defaultLocale` em `app/Config/App.php`; `$supportedLocales = ['es', 'en', 'pt']`). Seus títulos, rótulos, menu e mensagens de `raise()` não mudam sozinhos: use `lang('Arquivo.chave')` com seus próprios arquivos em `app/Language/` se a sua aplicação precisar ser multilíngue. Para outro idioma, copie `app/Language/en` com o novo código e acrescente-o a `$supportedLocales`.

O idioma da interface é independente do formato de números e moeda: para uma aplicação em português do Brasil, combine `app.defaultLocale = pt` com `ragnosconfig.locale = pt_BR` e `ragnosconfig.currency = BRL`. Com esse locale, os valores que o usuário digita são lidos com vírgula decimal (`1.500` são mil e quinhentos e `1,5` é um e meio), e a exportação para Excel lê do mesmo jeito os números dos relatórios.

## Outras configurações (CodeIgniter)

Lembre-se de que o Ragnos respeita a configuração nativa do CI4. Arquivos importantes em `app/Config/`:

- **App.php**: Configuração básica (`baseURL`, `indexPage`).
- **Database.php**: Credenciais de conexão.
- **Security.php**: Configuração de CSRF e cabeçalhos de segurança.
