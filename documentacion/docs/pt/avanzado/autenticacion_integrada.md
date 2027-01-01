# Sistema de autenticação e permissões no Ragnos

O Ragnos incorpora um sistema de autenticação leve e flexível, integrado diretamente ao núcleo do framework. Esse sistema gerencia as sessões de usuário, a proteção dos controladores e o controle de acesso baseado em papéis (grupos).

O sistema se apoia principalmente no serviço `App\Services\Admin_aut` e na classe `BaseController`.

## Tabelas do banco de dados

O sistema espera uma estrutura de banco de dados específica:

- **`gen_usuarios`**: Tabela de usuários (`usu_id`, `usu_nombre`, `usu_login`, `usu_pword`, `usu_activo`, `usu_grupo`, `usu_token`, `usu_avatar`).
- **`gen_gruposdeusuarios`**: Tabela de papéis (`gru_id`, `gru_nombre`).

## Proteção dos controladores

Todos os controladores que estendem `BaseController` (incluindo [`RDatasetController`](../datasets/datasets.md), [`RProcessController`](server_side_events.md), etc.) têm acesso a métodos de proteção simplificados.

### Fluxo de verificação

```mermaid
graph TD
    Req["Requisição recebida"] --> Controller["Controlador"]
    Controller -->|Chama| Check{"checkLogin( )"}

    Check -- "Não há sessão" --> Type{"É API?"}
    Type -- "Sim" --> Error401["JSON 401 Unauthorized"]
    Type -- "Não" --> Login["Redirecionar ao login"]

    Check -- "Há sessão" --> Group{"checkUserInGroup( )?"}

    Group -- "Não exigido" --> Access["✅ Acesso permitido"]
    Group -- "Exigido" --> Role{"Usuário no grupo?"}

    Role -- "Sim" --> Access
    Role -- "Não" --> Error403["⛔ Redirecionar / Erro 403"]

    %% Estilos melhorados
    style Access fill:#d4edda,stroke:#155724,stroke-width:2px,color:#155724
    style Error401 fill:#f8d7da,stroke:#721c24,stroke-width:2px,color:#721c24
    style Login fill:#fff3cd,stroke:#856404,stroke-width:2px,color:#856404
    style Error403 fill:#f8d7da,stroke:#721c24,stroke-width:2px,color:#721c24
```

### `checkLogin()`

Este método verifica se o usuário tem uma sessão ativa. Se não tem:

1.  Para requisições web: Redireciona ao login (`admin/login`).
2.  Para API: Compara o cabeçalho `Authorization` com a impressão digital guardada em `usu_token` e verifica se o token não expirou. Se falha, devolve um erro 401 em JSON.

**Uso:**
Recomenda-se chamá-lo no início de qualquer função que exija autenticação, ou no construtor se todo o controlador é privado.

!!! tip "Controladores públicos"

    Se você tem um controlador público (ex.: a página inicial), simplesmente não chame `checkLogin()`.

```php
public function minhaFuncaoPrivada()
{
    $this->checkLogin();

    // O resto do código só é executado se o usuário fez login
    return view('minha_view');
}
```

### `checkUserInGroup($grupos)`

Restringe o acesso exclusivamente aos usuários que pertencem aos grupos indicados.

- **Parâmetro**: Pode ser um `string` com o nome de um grupo ou um `array` de strings para permitir vários grupos.
- **Comportamento**:
  - Se a condição não é cumprida, redireciona para `admin/index` (ou devolve 403/401 se é API).
  - Internamente chama `checkLogin()`, por isso não é preciso chamar os dois.

**Uso:**

```php
public function __construct()
{
    // Permitir o acesso só a Administradores
    $this->checkUserInGroup('Administrador');
}

public function relatorioGerencial()
{
    // Permitir o acesso a Administradores ou Gerentes
    $this->checkUserInGroup(['Administrador', 'Gerência']);

    // Lógica do relatório...
}
```

!!! tip "Saber por que o acesso foi negado"

    Ao negar o acesso, o Ragnos dispara o evento `ragnos_group_denied` com os grupos que a página pedia. A resposta continua a mesma e não diz quais grupos faltavam: só recebe esse dado o código do seu servidor que o pedir, por exemplo em `app/Config/Events.php`:

    ```php
    Events::on('ragnos_group_denied', static function (array $grupos): void {
        log_message('notice', 'Acesso negado a {url}. Pedia: {grupos}', [
            'url'    => uri_string(),
            'grupos' => implode(', ', $grupos),
        ]);
    });
    ```

    Em desenvolvimento, o [Ragnos DevTools](../herramientas/devtools.md) o mostra na requisição que recebeu o 403.

---

## Serviço `Admin_aut`

Para uma lógica mais granular dentro das suas views ou controladores, você pode acessar diretamente o serviço de autenticação.

O ideal é invocá-lo com `service('Admin_aut')`.

### Funções principais

#### `isLoggedIn()`

Devolve `true` se há um usuário com login feito, `false` caso contrário.

```php
if (service('Admin_aut')->isLoggedIn()) {
    echo "Usuário conectado";
}
```

#### `id()`

Devolve o ID (`usu_id`) do usuário atual.

#### `name()`

Devolve o nome completo (`usu_nombre`) do usuário atual.

#### `isUserInGroup($grupo)`

Avalia se o usuário atual pertence ao grupo indicado. É muito útil para ocultar ou mostrar botões nas views ou aplicar lógica condicional. Comparação _case-insensitive_.

```php
// Em um controlador ou view
if (service('Admin_aut')->isUserInGroup('Vendas')) {
    // Mostrar o botão de criar pedido
}
```

#### `getField($campo)`

Obtém qualquer campo da tabela `gen_usuarios` para o usuário atual. As informações são carregadas sob demanda (lazy loading) na primeira vez que um campo é pedido.

```php
// Obter o e-mail ou qualquer campo personalizado
$email = service('Admin_aut')->getField('usu_email');
```

---

## Arquitetura de drivers (`RagnosAuthInterface`)

No Ragnos Framework, o sistema de autenticação está desacoplado com o padrão **Adapter/Driver**. Isso permite trocar a camada de autenticação sem alterar a API pública documentada (`service('Admin_aut')`, `$this->checkLogin()`, `$this->checkUserInGroup()`, logs de auditoria, etc.).

### Drivers disponíveis

1. **`native` (padrão)**:
   - Baseado nas sessões nativas do PHP e nas tabelas `gen_usuarios` e `gen_gruposdeusuarios`.
   - Inclui suporte a Bearer Tokens em requisições da API: `usu_token` guarda só a impressão digital SHA-256 do token.
   - Comparação de papéis sem distinguir maiúsculas e minúsculas.
2. **`shield`**:
   - Integração direta com o [CodeIgniter 4 Shield](https://shield.codeigniter.com/).
   - Mapeia as chamadas para as APIs do Shield (`auth()`, `auth()->user()`, `auth('tokens')`, etc.).
   - Se o Shield não está instalado no projeto, o sistema usa o driver nativo. Nesse caso entram as contas de `gen_usuarios`, inclusive `admin`: troque a senha dela mesmo que você use o Shield, e confira com `php spark ragnos:doctor` que o pacote esteja presente.
   - O [servidor MCP](../herramientas/mcp.md#com-codeigniter-shield) também o usa: `--user` é o username ou o e-mail do Shield.

### Configuração do driver

Você pode definir o driver ativo em `app/Config/RagnosConfig.php`:

```php
public string $authDriver = 'native'; // Opções: 'native' | 'shield'
```

Ou sobrescrevê-lo por ambiente no seu arquivo `.env`:

```ini
ragnos.authDriver = shield
```

### Instalar e configurar o Shield

1. Instale o pacote e configure-o com `ragnos:shield`. O comando executa `shield:setup` (publica `Auth.php`, `AuthGroups.php` e `AuthToken.php`, adiciona suas rotas, define `$csrfProtection = 'session'` e oferece executar as migrações) e deixa o cadastro público fechado:

    ```bash
    composer require codeigniter4/shield
    php spark ragnos:shield
    php spark migrate --all
    ```

2. Em `app/Config/AuthGroups.php`, acrescente a `$groups` os grupos que os seus módulos usam. A chave é comparada com os nomes de `checkUserInGroup()` e `setPermissions()` sem distinguir maiúsculas:

    ```php
    'administrador' => ['title' => 'Administrador', 'description' => 'Acesso completo'],
    'digitador'     => ['title' => 'Digitador', 'description' => 'Entrada de dados'],
    ```

3. Revise o cadastro de contas em `app/Config/Auth.php`. O `ragnos:shield` o deixa fechado, por isso quem cria as contas é um administrador:

    ```php
    public bool $allowRegistration = false;
    ```

    Se o seu sistema precisa de cadastro público (um portal de alunos, por exemplo), mude-o para `true` de propósito, proteja cada módulo com `setPermissions()` em vez de só `checkLogin()` e marque-o como intencional em `app/Config/RagnosConfig.php`:

    ```php
    public bool $shieldPublicRegistration = true;
    ```

    Assim o `ragnos:doctor` o informa como aviso e não como erro em produção.

    !!! warning "O Shield vem com o cadastro aberto"

        Se você instala com `php spark shield:setup` em vez de `ragnos:shield`, o cadastro fica aberto: qualquer pessoa pode criar uma conta na tela de login, e essa conta abre todos os módulos que só chamam `checkLogin()`. O `ragnos:doctor` aponta isso como erro em produção.

4. Ative o driver no `.env` com `ragnos.authDriver = shield` e crie o primeiro administrador (ele pede a senha):

    ```bash
    php spark shield:user create -n ana -e ana@empresa.com -g administrador
    ```

5. Confira tudo com `php spark ragnos:doctor`: ele avisa se faltam o pacote, suas rotas ou suas tabelas, se `csrfProtection` não é `session` e se o cadastro está aberto. Com `CI_ENVIRONMENT = production`, o cadastro aberto conta como erro, não como aviso, a menos que `$shieldPublicRegistration` em `app/Config/RagnosConfig.php` diga que é intencional.

As contas de `gen_usuarios` não são copiadas para o Shield: crie as suas com `shield:user`.

### O que muda nas telas com o Shield

| Tela | Com Shield |
| :--- | :--- |
| `admin/login` | Leva à tela do Shield (`/login`) e, depois de entrar, o usuário volta à página que havia pedido. Se falta o código do Email2FA, leva a esse passo |
| Conta suspensa (`$user->ban()`) | Perde o acesso na sua próxima requisição, mesmo que tivesse a sessão aberta, e vê o motivo na tela de login |
| *Meu perfil* | Mostra o usuário e os grupos do Shield |
| *Alterar senha* | Troca a do Shield e aplica as regras dele (`Auth::$passwordValidators`) |
| Menu *Administração* | Mostra *Permissões por dataset*; não traz *Usuários* nem *Grupos de usuários*, que editam as contas nativas |
| `POST admin/login` em modo API | Responde 400: quem emite os tokens é o Shield |

Para dar um token de API a um usuário do Shield:

```php
$token = $user->generateAccessToken('app-movel')->raw_token; // só é visível desta vez
```

O cliente o envia como sempre, em `Authorization: Bearer <token>`.

### Métodos do contrato `RagnosAuthInterface`

Todos os drivers implementam `Ragnos\Auth\RagnosAuthInterface`:

| Método | Tipo de retorno | Descrição |
| ------------------------------ | ------------ | --------------------------------------------- |
| `checkLogin()` | `bool` | Devolve `true` se há um usuário autenticado. |
| `isUserInGroup(string $group)` | `bool` | Verifica se pertence ao grupo indicado. |
| `getUserId()` | `?int` | Identificador único do usuário ou `null`. |
| `getUserName()` | `?string` | Nome do usuário autenticado ou `null`. |
| `getUserEmail()` | `?string` | E-mail do usuário ou `null`. |
| `logout()` | `void` | Encerra a sessão ativa do usuário e, com o driver `native`, revoga seu token da API. |
| `checkApiToken(string $token)` | `bool` | Valida um token Bearer para requisições da API. |

Para manter a retrocompatibilidade, os drivers e o serviço `Admin_aut` também expõem os métodos clássicos `$auth->isLoggedIn()`, `$auth->id()`, `$auth->name()`, `$auth->getField($field)` e `$auth->checkUserInGroup($grupos)`.

---

## Limite de tentativas de senha

O login nativo, na web e na API, freia as tentativas em massa de senha com três contadores. Passado um limite, nenhuma senha é aceita durante 15 minutos, nem mesmo a correta:

| Contador | Limite | Que ataque freia |
| :-- | :-- | :-- |
| Usuário + endereço IP | `$loginMaxFailures = 5` | Testar muitas senhas em uma conta. O dono pode continuar entrando por outra rede, por isso ninguém pode deixá-lo de fora errando de propósito a partir da sua. |
| Endereço IP | `$loginMaxFailuresPerIp = 100` | Testar uma mesma senha em muitas contas. É alto porque um escritório inteiro costuma sair por um único endereço. |
| Conta | `$loginMaxFailuresPerAccount = 100` | Um ataque distribuído entre muitos endereços. |

- Os limites e a duração (`$loginLockSeconds = 900`) são alterados em `app/Config/RagnosConfig.php`; `0` desativa um limite.
- A API responde **429** com o cabeçalho `Retry-After` (segundos).
- Uma senha correta apaga as falhas dessa conta nesse endereço.
- A resposta é a mesma se o usuário não existe, para não revelar quais contas há.
- Cada bloqueio fica em `writable/logs/` com o usuário e o endereço. Para remover um bloqueio antes do tempo: `php spark cache:clear`.
- *Alterar senha* e *Desativar a verificação em duas etapas* têm o mesmo limite para a senha atual.
- Com Shield não se aplica: o login é o dele.

!!! warning "Atrás de um proxy ou balanceador"

    Declare o endereço do proxy em `$proxyIPs` (`app/Config/App.php`). Se não, o Ragnos vê todos os usuários com o endereço do proxy: eles compartilham o limite por IP e as falhas de um bloqueiam essa conta para todos. Com vários servidores, use um cache compartilhado (Redis ou Memcached) para que contem juntos.

## Troca de senha e sessões abertas

Com o login nativo, trocar a senha encerra as demais sessões dessa conta e anula seu token da API, tanto se quem troca é o usuário em *Alterar senha* (sua sessão atual continua aberta) quanto se é um administrador em *Usuários*. É o que você espera ao suspeitar que mais alguém conhece a senha. Os clientes da API devem pedir seu token de novo.

## Verificação em duas etapas (TOTP)

Cada usuário pode ativar a verificação em duas etapas em **Meu perfil**: escaneia o código QR com seu app autenticador (Google Authenticator, Microsoft Authenticator, Authy, 1Password...), confirma com um código e recebe 10 **códigos de backup** de uso único. A partir daí, ao entrar ele precisa informar o código de 6 dígitos depois da senha.

- É o padrão TOTP (RFC 6238), implementado no Ragnos sem dependências (`Ragnos\Auth\Totp`); o QR é desenhado no navegador com `public/assets/js/qrcode.js` (MIT).
- Um código não pode ser usado duas vezes, e os códigos de backup são guardados como hash.
- **Bloqueio por tentativas**: depois de 5 códigos errados seguidos, a verificação dessa conta fica bloqueada por 15 minutos, também no modo API (mesmo que se digite a senha de novo). Um código correto zera a contagem.
- Para desativá-la, o usuário digita sua senha e um código vigente.
- **Trocar de telefone**: com a verificação ativa não é possível ativá-la por cima (a sessão sozinha não substitui o segredo). Primeiro ela é desativada, com senha e código, e depois é ativada com o app novo.
- Se alguém perde o telefone e seus códigos, um administrador a remove em **Usuários** com a ação em massa *Remover verificação em duas etapas*.
- **Obrigatória por grupo**: em `app/Config/RagnosConfig.php`, `public array $twoFactorRequiredGroups = ['Administrador'];`. Um usuário desses grupos que ainda não a ativou só pode usar seu perfil até fazê-lo, e não pode desativá-la.
- **Modo API**: se a conta tem a verificação ativa, `POST admin/login` também pede o campo `codigo` (código do app ou de backup); sem ele responde 400. O token que devolve é usado do mesmo jeito de sempre. Um usuário de um grupo de `$twoFactorRequiredGroups` que ainda não a ativou não recebe token (400, com o aviso de ativá-la em *Meu perfil* na web): a API não tem perfil onde ativá-la.
- **Vários servidores**: o contador de códigos errados vive no cache do CodeIgniter (`app/Config/Cache.php`). Com o cache de arquivos padrão, cada servidor conta por conta própria; atrás de um balanceador, use um cache compartilhado (Redis ou Memcached) para que o bloqueio valha em todos. O contador não é atômico: algumas requisições simultâneas podem passar uma ou outra tentativa a mais antes do bloqueio, o que na prática não muda as probabilidades de adivinhar um código de 6 dígitos.
- Precisa de três colunas em `gen_usuarios` (`usu_totp_secret`, `usu_totp_last`, `usu_totp_recovery`). Os scripts de instalação da 2.0 já as trazem; em um banco anterior, execute `php spark migrate`. O `php spark ragnos:doctor` avisa se faltam.
- **Só com a autenticação nativa.** Com `authDriver = 'shield'` as contas e o login são do Shield, por isso o cartão não aparece em *Meu perfil* e `$twoFactorRequiredGroups` não se aplica. Para um segundo fator com o Shield, ative a ação **Email2FA** dele (código por e-mail) em `app/Config/Auth.php`: `public array $actions = ['register' => null, 'login' => \CodeIgniter\Shield\Authentication\Actions\Email2FA::class];`. Veja a [documentação do Shield](https://shield.codeigniter.com/latest/references/authentication/auth_actions/).

## Autenticação via API

O sistema suporta autenticação para APIs REST de forma transparente.

1.  Ao fazer login pela API, a resposta traz um token que vale 30 dias (`$apiTokenLifetime`). O banco guarda só sua impressão digital SHA-256 em `usu_token`: quem lê a tabela ou um backup não obtém um token que sirva.
2.  O cliente deve enviar esse token no cabeçalho `Authorization`.
3.  `checkLogin()` detecta automaticamente se a requisição é uma chamada de API (`isApiCall()`) e valida o token em vez da sessão do PHP.

Isso permite usar os mesmos controladores para a interface web e para aplicativos móveis ou frontends desacoplados.

## Exemplo completo

```php
<?php

namespace App\Controllers;

use Ragnos\Controllers\BaseController;

class Pedidos extends BaseController
{
    public function __construct()
    {
        // Carregar os helpers necessários
        helper(['form', 'url']);
    }

    public function index()
    {
        // 1. Garantir que o login foi feito
        $this->checkLogin();

        $auth = service('Admin_aut');

        // 2. Obter os dados do usuário
        $data['usuario'] = $auth->name();
        $data['ehAdmin'] = $auth->isUserInGroup('Administrador');

        return view('pedidos/index', $data);
    }

    public function excluir($id)
    {
        // 3. Restrição estrita: só administradores podem excluir
        $this->checkUserInGroup('Administrador');

        $model = new \App\Models\PedidosModel();
        $model->delete($id);

        return redirect()->to('/pedidos');
    }
}
```
