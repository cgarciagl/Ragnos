# Registro de auditoria (audit log)

O framework Ragnos inclui um sistema nativo e automático para registrar as alterações feitas nos dados das entidades. Ele permite rastrear quem fez uma ação, quando, de qual endereço IP e quais dados específicos foram modificados, o que dá rastreabilidade às operações.

## Configuração

### Uso em datasets (RDatasetController)

!!! success "Ativado por padrão"

    Todas as classes que estendem `RDatasetController` têm o registro de auditoria **ativado automaticamente**.

Se você quer **desativar** a auditoria de um dataset específico (por exemplo, para tabelas temporárias ou de movimentos em massa em que não se precisa de rastreabilidade), use o método `setEnableAudit(false)` dentro do construtor.

**Exemplo:**

```php
class Logstemporarios extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        $this->setTableName('logs_temp');
        $this->setIdField('id');

        // ❌ Desativar a auditoria deste controlador
        $this->setEnableAudit(false);

        // ... resto da configuração
    }
}
```

### O que não é registrado

Quem escreve a auditoria é a gravação do dataset: o formulário, a API, a importação, as ações em massa e o servidor MCP. O que você grava por outro caminho **não fica registrado**:

- Um model próprio do CodeIgniter (`$modelo->insert()`, `update()`, `delete()`).
- O Query Builder ou SQL direto (`db_connect()->table(...)->update(...)`), também dentro de um hook.
- As alterações feitas fora da aplicação, por exemplo com um cliente de banco de dados.

Se uma alteração precisa ficar no log de auditoria, faça-a por meio do dataset.

## Funcionamento interno

O sistema funciona por meio de `Ragnos\Models\Traits\CrudOperationsTrait`. Quando uma ação de gravação é executada, ele faz os seguintes passos de forma transparente:

### 1. Inclusão (INSERT)

- É executada depois que o registro foi salvo com sucesso.
- Guarda no log todos os dados do novo registro sob a chave `new`.

### 2. Alteração (UPDATE)

- Antes de salvar, o sistema compara os valores atuais do banco de dados com os novos valores enviados.
- O log só é gravado se houver diferenças reais.
- **Otimização**: É registrado um JSON que contém só os campos que mudaram, com seu valor anterior (`old`) e o novo (`new`).

  _Exemplo de JSON gravado:_

  ```json
  {
    "status": {
      "old": "pendente",
      "new": "ativo"
    },
    "limite_credito": {
      "old": "1000.00",
      "new": "2500.00"
    }
  }
  ```

### 3. Exclusão (DELETE)

- Antes de excluir o registro físico, o sistema faz uma consulta para obter os dados atuais.
- Guarda uma cópia completa dos dados do registro excluído sob a chave `deleted_data`, para consultá-lo depois ou [restaurá-lo](#restaurar-um-registro-excluido). Junto com ela anota em `dataset` a classe que o excluiu.

### Senhas, tokens e segredos

O log anota que esses campos mudaram, mas nunca seu valor: guarda `••••••`. Vale para os campos do tipo `password` e para as colunas cujo nome contém `pword`, `passw`, `contrase`, `senha`, `token`, `secret`, `segredo`, `totp`, `recovery` ou `api_key`, também na cópia completa de uma exclusão. Se você restaurar à mão um usuário excluído, dê a ele uma nova senha.

Para limpar os valores que já estivessem gravados:

```bash
php spark ragnos:audit-redact --dry-run            # só conta os movimentos afetados
php spark ragnos:audit-redact --fields chave,pin   # --fields: outros campos seus a ocultar
```

Ele não apaga movimentos, só troca esses valores. Não pode ser desfeito: faça antes um backup da tabela.

## Informações registradas

Para cada evento, o model `AuditLogModel` (tabela `gen_audit_logs`) armazena as seguintes informações de contexto:

| Campo | Descrição |
| ------------ | ------------ |
| `user_id` | ID do usuário que fez a ação. O sistema resolve a identidade automaticamente, pela sessão ativa (web) ou pelo token Bearer (API). |
| `table_name` | Nome da tabela do banco de dados em que ocorreu a alteração. |
| `record_id` | ID (chave primária) do registro afetado. |
| `action` | Tipo de operação: `INSERT`, `UPDATE` ou `DELETE`. |
| `changes` | Conteúdo em formato JSON com os detalhes da alteração (veja a seção anterior). É armazenado com suporte a Unicode para caracteres especiais. |
| `ip_address` | Endereço IP de onde partiu a requisição. |
| `user_agent` | Informações do navegador ou cliente HTTP utilizado. |

## Detecção do usuário (web e API)

O mecanismo de auditoria não depende da origem da requisição. O método `getCurrentUserId()` tenta resolver a identidade de quem age da seguinte maneira:

1. **Sessão web:** Verifica se existe uma sessão ativa do CodeIgniter (`session()->get('usu_id')`).
2. **Token da API:** Se é uma chamada de API, examina o cabeçalho `Authorization`. Extrai o token Bearer e busca o usuário correspondente na tabela `gen_usuarios`.
3. **Fallback:** Se o usuário não é identificado, registra o ID `0` (Sistema/Anônimo).

## Explorador de auditoria

Os administradores têm uma tela para ler o log sem escrever SQL: **Administração > Auditoria** (`/auditoria`).

![Explorador de auditoria filtrado por um cliente, com o detalhe antes/depois aberto](img/auditoria_explorador.jpg)

- **Filtros:** catálogo, registro, usuário, ação (inclusão, alteração, exclusão) e intervalo de datas. As listas de catálogos e usuários mostram só os que têm movimentos.
- **Paginação no servidor:** 25 movimentos por página, do mais recente ao mais antigo. Serve do mesmo jeito com dez linhas ou com um milhão.
- **Detalhe:** o botão *Detalhe* abre cada campo com seu valor **antes** e **depois**, além do IP e do navegador. Os campos com senhas, tokens ou segredos aparecem como `••••••`.
- **Nomes legíveis:** o catálogo e os campos aparecem com o título e os rótulos do seu dataset (*Clientes*, *Limite de crédito*) e, ao lado, o nome técnico. O Ragnos os obtém lendo `setTableName()`, `setTitle()` e os rótulos de `addField()` em `app/Controllers`; um título ou rótulo escrito como `lang('Arquivo.chave')` é mostrado traduzido para o idioma da interface, e qualquer outra coisa que não seja um texto fixo mostra o nome da coluna.
- **Links:** o usuário, o catálogo e o registro de cada linha são links que filtram por esse valor.

### Restaurar um registro excluído

Cada exclusão tem um botão **Restaurar**. O registro volta à sua tabela com a mesma chave e os dados que tinha ao ser excluído, e o log anota uma inclusão com a marca *Restaurado*.

![Confirmação para restaurar um registro excluído](img/auditoria_restaurar.jpg)

- **Quem pode:** os administradores que abrem o explorador, se o dataset permite que eles criem ou excluam e o registro é visível com os seus `_filters()`: assim como ao editar ou excluir, ninguém restaura o que a grade lhe oculta. Em um detalhe os filtros não são verificados, porque dependem do mestre aberto.
- **Não sobrescreve nada:** se já existe um registro com essa chave, nada é alterado e a tela informa isso. O botão desaparece quando o registro já voltou.
- **Só a exclusão mais recente:** se um registro foi excluído, voltou e foi excluído outra vez, vale a última cópia; as anteriores têm dados antigos.
- **Valores únicos:** se outro registro pegou nesse meio-tempo um valor `is_unique`, ele não volta e a tela diz qual campo se repete. Um usuário também não volta se outra conta já usa o seu login, mesmo que mudem as maiúsculas.
- **Grupos de usuários:** um grupo volta com as permissões que você tinha ajustado, não com as do código.
- **Senhas e tokens:** o log não os guarda, por isso ficam vazios, ou com um valor que não serve para entrar se a coluna é obrigatória. A tela diz quais é preciso digitar de novo. O mesmo acontece com os valores binários (uma imagem gravada na tabela).
- **Só esse registro:** os itens que o banco excluiu em cascata não passaram pelo dataset e não estão no log. Se você excluiu o mestre e seus detalhes, restaure primeiro o mestre.
- **Registros relacionados que já não existem:** se o banco tem chaves estrangeiras, ele não o deixa voltar e a tela avisa que falta o valor relacionado; restaure antes o outro registro. Sem chaves estrangeiras, o registro volta e a tela diz quais campos `addSearch` é preciso revisar.
- **Exclusão lógica:** a linha continua na tabela; restaurar só tira a marca e conserva todos os seus valores.
- **Arquivos:** volta o caminho gravado; se o seu código apagou o arquivo, ele não retorna.
- **Hooks:** `_beforeInsert()` e `_afterInsert()` não são executados; use [`_afterRestore()`](hooks.md#_afterrestorerecord).

Não substitui os backups: só recupera o que foi excluído por um dataset com a auditoria ativa.

### O ícone de histórico em cada ficha

No formulário de cada registro, o administrador vê um reloginho cinza no canto inferior direito. Ao passar o mouse ele diz *Histórico de alterações deste registro* e abre o explorador, em outra aba, já filtrado por esse registro.

![Ícone de histórico no canto do formulário](img/auditoria_icono.jpg)

- Só os administradores o veem; ele não aparece em registros novos nem em datasets com `setEnableAudit(false)`.
- É só um link: desenhá-lo não faz consultas ao banco de dados.

### Quem pode entrar

| Autenticação | Administradores |
|---|---|
| Nativa | O grupo *Administrador* (o mesmo que vê o menu Administração) |
| CodeIgniter Shield | Os grupos de `RagnosConfig::$shieldAdminGroups` (por padrão `superadmin`, `admin`, `administrador`) |

Com Shield, a coluna *Usuário* mostra o `username` da tabela de usuários do Shield. Qualquer outro usuário que abra `/auditoria` volta ao início.

## Consultar o histórico de um registro (API)

Todo dataset baseado em `RDatasetController` expõe automaticamente o endpoint `history/{id}`, que devolve as entradas de auditoria de um registro, da mais recente à mais antiga. É a base ideal para construir uma aba de "Histórico de alterações" na sua interface ou em um app externo.

```bash
curl -X GET "https://seu-dominio.com/tienda/productos/history/S10_1678" \
     -H "Accept: application/json" \
     -H "Authorization: Bearer SEU_API_TOKEN"
```

Resposta de exemplo:

```json
{
  "data": [
    {
      "id": "152",
      "user_id": "3",
      "table_name": "products",
      "record_id": "S10_1678",
      "action": "UPDATE",
      "changes": "{\"buyPrice\":{\"old\":\"48.81\",\"new\":\"52.00\"}}",
      "ip_address": "192.168.1.20",
      "user_agent": "Mozilla/5.0 ...",
      "created_at": "2026-10-28 11:42:07"
    }
  ]
}
```

- É um endpoint **exclusivo do modo API**: se `Accept: application/json` não é enviado, responde `400` com `{"error": "API call required"}`.
- Exige as mesmas credenciais que o resto da API.
- Aparece documentado automaticamente na especificação OpenAPI (`GET {rota}/history/{id}`).
- `user_id`, `ip_address` e `user_agent` só chegam aos administradores (os mesmos que podem abrir o explorador); os demais veem o que mudou e quando, não quem nem de onde.
- `changes` só traz os campos declarados no dataset e sua chave primária (uma exclusão guarda a linha completa da tabela, mas o histórico não mostra as colunas que o dataset oculta), e os valores de senhas, tokens e segredos chegam como `••••••`.
- O campo `changes` é um JSON em texto; decodifique-o no cliente (`JSON.parse`) para mostrar o antes e o depois.
