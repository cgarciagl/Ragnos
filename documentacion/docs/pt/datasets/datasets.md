# 💾 Datasets no Ragnos

## O que é um dataset?

Um dataset (`RDatasetController`) é o conceito central do Ragnos para o desenvolvimento **declarativo**. Em vez de escrever controladores, modelos e views para cada módulo CRUD, um dataset permite definir a **estrutura e o comportamento** de uma entidade por meio de metadados no construtor.

O framework usa essa definição para gerar automaticamente:

- Interfaces de usuário (formulários e grades/listagens).
- Validações de entrada, verificadas no servidor para o formulário, a API e a importação.
- Consultas SQL e persistência no banco de dados.
- Respostas para APIs.

## Vantagens dos datasets

- **Centralização**: Tudo (validação, exibição, persistência) é definido em um só lugar.
- **Produtividade**: Elimina a necessidade de escrever HTML repetitivo ou consultas CRUD básicas.
- **Consistência**: Todos os módulos se comportam e se apresentam da mesma forma.
- **Flexibilidade**: Extensões por meio de hooks e campos virtuais.

## Criar um dataset

Um dataset é um controlador que estende `RDatasetController`. Toda a configuração é feita no construtor.

!!! warning "Uma única maiúscula no nome"

    `app/Controllers/Tienda/Clientes.php` é aberto em `/tienda/clientes`. O Auto Routing só põe em maiúscula a primeira letra de cada parte da URL, por isso um detalhe se chama `Ordenesdetalles` e não `OrdenesDetalles`: com a segunda maiúscula, a URL em minúsculas funciona no Windows e no macOS, mas dá 404 em um servidor Linux.

    Também não dê a um controlador o nome de uma pasta: se existem `Vendas.php` e `Vendas/Clientes.php`, o Auto Routing encontra primeiro `Vendas.php` e `/vendas/clientes` dá 404. `ragnos:make` avisa nos dois casos.

### Exemplo mínimo

```php
namespace App\Controllers\Tienda;

use Ragnos\Controllers\RDatasetController;

class Clientes extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        // Segurança e contexto
        $this->checkLogin();
        $this->setTitle('Clientes');

        // Persistência
        $this->setTableName('customers');
        $this->setIdField('customerNumber');
        $this->setAutoIncrement(false);

        // Campos
        $this->addField('customerName', [
            'label' => 'Nome',
            'rules' => 'required'
        ]);

        // Campo calculado
        $this->addField('Contacto', [
            'label' => 'Contato',
            'rules' => 'readonly',
            'query' => "concat(contactLastName, ', ', contactFirstName)",
            'type'  => 'hidden'
        ]);

        // Relações
        $this->addSearch('salesRepEmployeeNumber', 'Tienda\\Empleados');

        // Grade
        $this->setTableFields([
            'customerName',
            'Contacto',
            'salesRepEmployeeNumber'
        ]);
    }
}
```

## Segurança e contexto

- `checkLogin()` para exigir uma sessão ativa.
- `setTitle()` para o título do módulo e os breadcrumbs.

!!! tip "Segurança por padrão"

    Sempre chame `checkLogin()` no início do construtor se o seu módulo deve ser privado. Se você esquecer esta linha, o módulo ficará acessível publicamente.

## Tabela e chave primária

- `setTableName('table')` define a tabela principal.
  !!! warning "Coerência com o banco"

      O valor de `setTableName` deve coincidir exatamente com o nome da tabela física no seu banco de dados. O Ragnos não cria a tabela por você; ele assume que ela já existe.

- `setIdField('id')` estabelece a chave primária.
- `setAutoIncrement(true|false)` controla se a PK é autoincremental.

## Timestamps automáticos

Se a sua tabela usa campos de auditoria para registrar quando os registros foram criados ou atualizados, você pode habilitar o tratamento automático de timestamps diretamente no controlador. Isso configura o modelo subjacente do CodeIgniter 4 para que gerencie essas datas por você.

- `setUseTimeStamps(true|false)`: Habilita ou desabilita o uso de timestamps.
- `setCreatedField('campo')`: Define o nome da coluna para a data de criação (por padrão `created_at`).
- `setUpdatedField('campo')`: Define o nome da coluna para a data da última atualização (por padrão `updated_at`).

### Exemplo de configuração

```php
public function __construct()
{
    parent::__construct();

    // ... outras configurações

    // Habilitar timestamps automáticos
    $this->setUseTimeStamps(true);

    // Opcional: personalizar os nomes dos campos se não forem os padrões
    $this->setCreatedField('data_criacao');
    $this->setUpdatedField('data_modificacao');
}
```

Ao ativar `setUseTimeStamps(true)`, o Ragnos se encarrega de inserir a data atual ao criar um registro e de atualizá-la automaticamente cada vez que houver uma modificação, usando o formato de data configurado no banco de dados (normalmente `datetime`).

## Exclusão lógica (Soft Deletes)

Em muitos sistemas não convém excluir fisicamente um registro: ele pode ter histórico contábil, estar referenciado por outras tabelas ou simplesmente precisar ser recuperado depois. A **exclusão lógica** resolve isso marcando a linha como excluída (com a data em uma coluna) em vez de executar um `DELETE`.

- `setUseSoftDeletes(true|false)`: Ativa ou desativa a exclusão lógica.
- `setDeletedField('campo')`: Define a coluna que guarda a data de exclusão (por padrão `deleted_at`).

```php
public function __construct()
{
    parent::__construct();

    $this->setUseSoftDeletes(true);
    $this->setDeletedField('deleted_at'); // Opcional se você usa o nome padrão
}
```

A coluna deve existir na tabela e aceitar `NULL`:

```sql
ALTER TABLE products
  ADD COLUMN deleted_at DATETIME NULL DEFAULT NULL;
```

Com a exclusão lógica ativa:

- Ao excluir pela interface ou pela API, o Ragnos preenche `deleted_at` em vez de apagar a linha.
- A grade e a listagem da API **ocultam automaticamente** os registros com `deleted_at` diferente de `NULL`.
- O [Audit Log](../avanzado/auditlog.md) continua registrando a operação como `DELETE`, com a cópia completa do registro.

!!! note "Buscas e relatórios"
    O filtro automático se aplica à grade, à listagem da API, às operações por ID (ler, editar, excluir, histórico), ao relatório avançado e à janela de busca de um `addSearch` que aponte para o dataset. Nas suas próprias consultas (relatórios, dashboards), acrescente você mesmo a condição `deleted_at IS NULL`.

## Remover campos herdados (`removeField`)

`removeField('campo')` remove um campo da definição do dataset. É útil quando um controlador **herda** de outro (por exemplo, uma versão simplificada de um cadastro para certo perfil) e não deve mostrar ou editar alguma coluna:

```php
class Produtosvendas extends Productos
{
    public function __construct()
    {
        parent::__construct();

        // Os vendedores não devem ver o custo de compra
        $this->removeField('buyPrice');
        $this->setTableFields(['productName', 'productLine', 'MSRP']);
    }
}
```

Se o campo também aparece em `setTableFields()`, defina de novo a lista de colunas sem ele, como no exemplo.

## Controle de operações

É possível restringir quais operações CRUD são permitidas no dataset por meio dos seguintes métodos:

- `setCanInsert(bool)`: Habilita ou desabilita a criação de novos registros.
- `setCanUpdate(bool)`: Habilita ou desabilita a edição de registros existentes.
- `setCanDelete(bool)`: Habilita ou desabilita a exclusão de registros.

Isso é útil para tabelas somente leitura, cadastros históricos ou dados sensíveis que não devem ser modificados nem excluídos.

### Exemplo de uso

```php
// Desabilitar a exclusão de registros
$this->setCanDelete(false);

// Dataset somente leitura (só visualização)
$this->setCanInsert(false);
$this->setCanUpdate(false);
$this->setCanDelete(false);
```

## Duas pessoas no mesmo registro

Ana e Luís abrem a ficha do mesmo cliente. Ana corrige o telefone e salva; um minuto depois, Luís salva outro telefone. O Ragnos detecta isso: não salva nada e mostra a Luís os dois valores para que ele decida.

![Aviso com o valor salvo e o valor do usuário, e três botões](img/conflicto_aviso.jpg)

| Botão | O que acontece |
|---|---|
| **Salvar meu valor** | É salvo todo o formulário de Luís, inclusive os campos do aviso. |
| **Manter o salvo** | Os campos do aviso ficam como Ana os deixou; as demais alterações de Luís são salvas. |
| **Continuar editando** | O aviso é fechado e nada é salvo. |

O aviso está ativo em todos os datasets e não precisa de colunas novas: o formulário já envia o valor que cada campo tinha ao ser aberto (`Ragnos_value_ant_<campo>`) e o Ragnos o compara com o que há no banco.

- **Só compara os campos que o usuário alterou.** Se Ana muda o telefone e Luís a cidade, as duas alterações são salvas sem perguntar.
- Se os dois escreveram a mesma coisa, também não há aviso.
- Os hooks não são executados até que o conflito esteja resolvido.
- A auditoria registra como valor anterior o que realmente foi substituído.
- Os campos `password` não são comparados: o formulário nunca recebe o valor deles.
- Se outra pessoa **excluiu** o registro, aparece um erro ao salvar.

!!! warning "Os cálculos que dependem de vários campos"
    O aviso compara campo por campo. Se Ana muda o preço e Luís a quantidade, não há choque, mas o formulário de Luís ainda tem o preço anterior. Em um hook que calcula um total, leia do banco os campos que não mudaram em vez de usar `newValue()`.

Para desligá-lo em um dataset (vale o último que salvar, sem aviso):

```php
$this->setConflictCheck(false);
```

A [API](../avanzado/guia_modo_api.md#conflitos-409) também pode usá-lo.

## Permissões por grupo e ação

`setPermissions()` define o que cada grupo de usuários pode fazer no dataset. Exige sessão (ou token no modo API), igual a `checkLogin()`, por isso substitui essa linha:

```php
$this->setPermissions([
    'Administrador' => 'all',
    'Vendas'        => 'read,insert,update,export',
    'Consulta'      => 'read',
]);
```

| Ação | O que permite |
|---|---|
| `read` | Ver a grade, o formulário, o histórico e a listagem da API. Sem `read` em nenhum dos seus grupos, o usuário recebe 403. |
| `insert`, `update`, `delete` | Inclusão, edição e exclusão (formulário, API e excluir selecionados). |
| `export` | Relatório avançado e exportar selecionados. |
| `import` | Importar de CSV ou Excel (além de `setCanImport(true)`). |
| `bulk` | Ações em massa próprias (`addBulkAction`). |

- `all` dá todas as ações. A chave `'*'` se aplica a qualquer usuário autenticado.
- Um usuário em vários grupos soma as permissões de todos.
- Combina-se com `setCanInsert/Update/Delete()` e `setCanImport()`, em qualquer ordem: uma ação só fica permitida se as duas coisas a permitirem. Assim, `setCanDelete(false)` continua impedindo a exclusão mesmo que o grupo tenha `delete`.
- Os botões que não se aplicam não são mostrados, e o servidor recusa a operação mesmo que alguém chame a URL diretamente.
- `isAllowed('export')` diz, no seu próprio código, se o usuário atual tem uma ação.
- Para ocultar a entrada do menu de quem não tem acesso, use `groups` em `app/Config/RagnosMenu.php` (veja [menu declarativo](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu)).

### Ajustar as permissões pela administração

Um administrador pode mudar a matriz sem mexer no código: em **Administração > Grupos de usuários**, ele abre um grupo e clica em **Permissões por dataset**. A tela lista os datasets de `app/Controllers` que chamam `setPermissions()` e, para cada um, permite escolher entre *O que diz o código* ou permissões *Personalizado* com uma caixa por ação.

![Permissões do grupo CAPTURISTA](img/permisos_grupo.jpg)

- O personalizado **substitui** o que o código diz para esse grupo, ou concede a permissão se o código não o mencionava. Personalizado sem nenhuma caixa marcada tira o acesso desse grupo.
- *O que diz o código* apaga o ajuste e volta à matriz de `setPermissions()`.
- O grupo de administradores (id 1) não é editado: usa sempre o que está no código, para que ninguém fique de fora.
- Os ajustes vivem na tabela `gen_permisos`, com o dataset identificado pela sua classe sem `App\Controllers\` (por exemplo, `Tienda\Productos`). Os scripts de instalação já a trazem; em um banco anterior, `php spark migrate` a cria. Sem a tabela, tudo funciona como antes. Com Shield, veja [mais abaixo](#com-codeigniter-shield).
- As mudanças valem a partir da próxima requisição de cada usuário, também na API e no [servidor MCP](../herramientas/mcp.md).

#### Como o Ragnos decide

Cada requisição (tela, API ou servidor MCP) segue o mesmo caminho:

![Como se combinam setPermissions(), gen_permisos e setCan*()](img/permisos_flujo.jpg)

1. Toma-se a matriz de `setPermissions()` do código.
2. Se em `gen_permisos` há uma linha para o grupo do usuário e esse dataset, essa linha **substitui** a entrada do grupo. Se não há linha, fica a do código. Com linha, a entrada `'*'` do código também não conta para esse grupo: a linha é tudo o que ele tem. O grupo 1 nunca consulta a tabela.
3. Sobre o resultado, `setCan*()` impõe o limite final: se o código diz `setCanDelete(false)`, nenhuma linha devolve a exclusão.
4. O que não fica permitido responde 403 e seu botão não aparece.

#### O que `gen_permisos` guarda

Uma linha por grupo e dataset (o par `per_grupo` + `per_dataset` é único):

| Coluna | Conteúdo |
|---|---|
| `per_id` | Chave autoincremental. |
| `per_grupo` | Id do grupo (`gen_gruposdeusuarios.gru_id`). |
| `per_dataset` | Classe do dataset sem `App\Controllers\`, por exemplo `Tienda\Productos`. |
| `per_acciones` | Ações separadas por vírgulas (`read`, `insert`, `update`, `delete`, `export`, `import`, `bulk`). Vazia = sem acesso. |

Com a demo, se o código de *Produtos* dá a CAPTURISTA `read,insert,update,import,export`, estas linhas significam:

| per_grupo | per_dataset | per_acciones | Efeito |
|---|---|---|---|
| 2 (CAPTURISTA) | `Tienda\Productos` | `read,export` | Só vê e exporta produtos. |
| 3 (INVITADO) | `Tienda\Clientes` | *(vazia)* | Não entra mais em clientes: 403. |
| 2 (CAPTURISTA) | `Tienda\Clientes` | *(sem linha)* | Usa o que o código diz. |

O normal é editá-la pela tela, mas são linhas comuns: você pode carregá-las com um seeder ao implantar. Use o Query Builder, que serve igualmente nos seis bancos (em SQL escrito à mão, o MySQL trata a `\` como escape e seria preciso duplicá-la):

```php
db_connect()->table('gen_permisos')->insert([
    'per_grupo'    => 2,
    'per_dataset'  => 'Tienda\Productos',
    'per_acciones' => 'read,export',
]);
```

#### Nos seis bancos

A tela e a leitura de permissões usam o Query Builder do CodeIgniter, sem SQL próprio de nenhum banco, por isso funcionam igual em **MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird e SQL Server**. Os scripts de instalação dos seis bancos (`sampledatabase/ragnos_base.sql`, `sampledatabase/postgresql/`, `sampledatabase/sqlite/`, `sampledatabase/oracle/`, `sampledatabase/firebird/` e `sampledatabase/sqlserver/`) criam a tabela, e a migração `AddPermissionsTable` a adiciona a um banco anterior em qualquer um deles. `php spark ragnos:doctor` avisa se ela falta.

#### Com CodeIgniter Shield

Com `authDriver = 'shield'` os grupos são os do Shield, por isso a tela fica em **Administração > Permissões por dataset** (`/permisos`) e lista os grupos de `app/Config/AuthGroups.php`. Funciona igual à nativa, mas os ajustes são permissões do Shield com este formato:

| Permissão do Shield | Significado |
|---|---|
| `ragnos.tienda.productos.export` | O grupo pode exportar em `Tienda\Productos` (dataset em minúsculas, com pontos). |
| `ragnos.tienda.productos.*` | Todas as ações nesse dataset. |
| `ragnos.tienda.*` ou `ragnos.*` | Todas as ações nesses datasets. |
| `ragnos.tienda.productos.none` | Ajuste sem ações: o grupo não entra (403). |

![Permissões do grupo capturista com Shield](img/permisos_shield.jpg)

Há dois lugares para escrevê-las, e a tela prevalece:

1. **A tela** salva na tabela `settings` do Shield (chave `RagnosConfig.shieldPermissions`). *O que diz o código* remove esse ajuste.
2. **`$matrix` em `AuthGroups.php`**, no código e com controle de versão:

    ```php
    public array $matrix = [
        'capturista' => ['ragnos.tienda.productos.read', 'ragnos.tienda.productos.export'],
    ];
    ```

As mesmas regras: um grupo com ajuste deixa de usar o que está no código (e o `'*'`) nesse dataset, `setCan*()` impõe o limite final e os grupos de `RagnosConfig::$shieldAdminGroups` (`superadmin`, `admin`, `administrador` por padrão) abrem a tela e não são ajustados. Além disso, uma permissão `ragnos.*` atribuída a uma pessoa com `$user->addPermission()` se soma às dos seus grupos (o Shield pede que ela seja declarada antes em `AuthGroups::$permissions`). Lembre-se de que o Shield exige `csrfProtection = 'session'` em `app/Config/Security.php`.

`checkUserInGroup()` continua funcionando igual: é a forma curta de dar tudo a alguns grupos e nada aos demais.

## Importar de CSV ou Excel

Um dataset pode carregar dados de um arquivo `.csv` ou `.xlsx`: incluir, atualizar ou excluir registros em massa. Ativa-se com uma linha:

```php
$this->setCanImport(true);
$this->setImportLimit(2000);    // opcional, 5000 linhas por padrão
$this->setImportModes(['append', 'append_update', 'delete']); // opcional: escolher os modos
```

Com isso aparece o botão **Importar** ao lado de **Adicionar** na grade. O assistente tem três passos:

1. **Escolher o arquivo.** CSV (detecta-se o separador `,` `;` tabulação ou `|`, e arquivos em UTF-8 ou Windows-1252) ou Excel `.xlsx` (primeira planilha). A primeira linha são os cabeçalhos. Tamanho máximo de 10 MB.
2. **Escolher o modo e relacionar as colunas.** Você escolhe o modo de importação (veja abaixo). O Ragnos propõe a relação comparando cada cabeçalho com o nome e o rótulo de cada campo (sem considerar acentos nem maiúsculas); você pode mudá-la ou ignorar colunas. Nos modos que procuram registros, você marca os **campos-chave**.
3. **Validar e importar.** Primeiro *todas* as linhas são revisadas com as mesmas regras do formulário; se alguma falhar, você verá a lista de erros por linha e campo, e poderá baixá-la como CSV. Se tudo estiver certo, verá quantas linhas serão adicionadas, atualizadas, excluídas ou omitidas. **Importar** faz tudo em uma única transação: ou se aplica tudo, ou nada.

### Modos de importação

São os mesmos do PyroStudio:

| Modo (`Ragnos_import_type`) | Linha que já existe | Linha que não existe | Permissão exigida |
|---|---|---|---|
| **Adicionar** (`append`, padrão) | É incluída de novo (veja abaixo) | É incluída | `insert` |
| **Atualizar** (`update`) | É atualizada | É omitida | `update` |
| **Adicionar ou atualizar** (`append_update`) | É atualizada | É incluída | `insert` e `update` |
| **Adicionar sem atualizar** (`append_without_update`) | É omitida, sem alterações | É incluída | `insert` |
| **Excluir** (`delete`) | É excluída | É omitida | `delete` |
| **Copiar** (`copy`) | Primeiro se exclui tudo o que o usuário vê; depois cada linha é incluída | | `delete` e `insert` |

- **Campos-chave.** Os modos que procuram (todos menos Adicionar e Copiar) encontram o registro de cada linha pelos seus campos-chave. Por padrão, a chave primária se o arquivo a traz (mesmo que seja autonumérica); se não, um campo com `is_unique` que venha no arquivo. É possível marcar vários (chave composta), e eles podem ser campos `addSearch` escritos pelo seu texto: primeiro se resolve o texto para a sua chave e depois se procura.
- **Só o que o usuário vê.** A busca respeita `_filters()`, o mestre ativo e a exclusão lógica, igual à grade. Em um detalhe, **Copiar** substitui só os itens do mestre ativo.
- **Ao atualizar só mudam as colunas do arquivo.** As demais conservam seu valor (não assumem o `default`), e as regras são aplicadas como na edição: `is_unique` não conta o próprio registro.
- **Erros por linha:** chave vazia, chave repetida dentro do arquivo ou chave que coincide com vários registros.
- Cada linha passa pelo mesmo caminho que o formulário: `_beforeInsert`/`_afterInsert`, `_beforeUpdate`/`_afterUpdate` ou `_beforeDelete`/`_afterDelete`, e a auditoria. A interface pede confirmação antes de **Excluir** e **Copiar**.
- **Excluir e Copiar vêm desligados.** Sem `setImportModes()`, o dataset oferece Adicionar, Atualizar, Adicionar ou atualizar e Adicionar sem atualizar. Excluir e Copiar, que removem registros, só aparecem se você os incluir em `setImportModes()`. Dos modos do dataset, cada usuário vê os que a sua permissão autoriza.

Detalhes de conversão:

| Tipo de campo | O que a célula aceita |
|---|---|
| `addSearch` (relação) | A chave do registro relacionado ou seu texto descritivo (primeiro campo de `setTableFields` do dataset relacionado). Se o texto coincide com mais de um registro, a linha é marcada como ambígua. |
| `switch` | `1/0`, `sí/no`, `si/no`, `yes/no`, `sim/não`, `true/false`, `verdadero/falso`, `verdadeiro/falso`. |
| `dropdown` / `multiselect` | A chave da opção ou seu rótulo. |
| `date` | `AAAA-MM-DD`, `DD/MM/AAAA` ou uma data do Excel. |
| `money` | Números com ou sem símbolo e separadores de milhar (`$1,234.50`, `1.234,50` ou `R$ 1.234,50`). |

Na inclusão, uma célula vazia ou uma coluna sem relacionar usa o valor padrão do campo. Não se importam campos de arquivo nem campos calculados; a chave autonumérica só serve como campo-chave.

O que esperar em três casos frequentes:

- **Quem pode importar.** É preciso `setCanImport(true)` e, com `setPermissions()`, a ação `import` (no código, em *Grupos de usuários* ou, com Shield, `ragnos.<dataset>.import`) mais a permissão de cada modo (tabela acima). Sem `setPermissions()`, pode importar qualquer um que possa entrar no dataset, com os modos que `setCanInsert/Update/Delete()` permitirem. Se não resta nenhum modo, não há botão e `POST <dataset>/import` responde 403.
- **Colunas de várias tabelas.** Só se grava na tabela do dataset. Uma coluna de outra tabela serve se corresponde a um `addSearch` (procura-se a chave ou a descrição; se não existe ou há várias, é erro dessa linha). As colunas sem campo são ignoradas. Nunca são criados registros relacionados: importe primeiro os cadastros. A busca vê o mesmo que a janela de busca do formulário: é preciso permissão de leitura no outro dataset e só contam os registros que seus `_filters()` deixam ver; um oculto é informado como inexistente.
- **Linhas que já existem.** Escolha o modo: *Adicionar ou atualizar*, *Atualizar* ou *Adicionar sem atualizar*. No modo *Adicionar*, uma linha repetida é tratada como uma inclusão: se o campo que identifica o registro tem `is_unique`, a revisão a marca e nada é salvo; se só a chave primária ou um índice único do banco impede isso, falha ao salvar e tudo é desfeito; se nada impede, é criado um duplicado.

A importação também está disponível pela API: veja [Importar registros](../avanzado/guia_modo_api.md#5-importar-registros-post-multipart).

## Ações em massa

Com ações em massa, a grade mostra uma caixa em cada linha (e uma no cabeçalho para selecionar toda a página) e o botão **Selecionados** com as ações disponíveis. A seleção é conservada ao mudar de página.

```php
$this->setBulkActions();   // Excluir selecionados (se setCanDelete continua em true) e Exportar selecionados (Excel)
```

*Exportar selecionados* escreve os valores monetários, as porcentagens e as datas como valores do Excel, não como texto:

![Os arquivos exportados, abertos em uma planilha; a soma da célula E9 fomos nós que adicionamos](img/excel_valores_reales.jpg)

Você também pode declarar ações próprias. Cada uma é executada **uma vez por linha selecionada**, dentro da sua própria transação:

```php
$this->addBulkAction('marcarEnviados', 'Marcar como enviados', 'marcarEnviado', ['icon' => 'bi-truck']);

protected function marcarEnviado($id, array $pedido)
{
    if ($pedido['status'] === 'Cancelled') {
        return 'Está cancelado; não pode ser enviado.';   // esta linha fica com erro
    }
    $this->db->table('orders')->where('orderNumber', $id)
        ->update(['status' => 'Shipped', 'shippedDate' => date('Y-m-d')]);
}
```

- O terceiro parâmetro é o nome de um método do dataset ou qualquer *callable*. Recebe a chave primária e o registro completo. Declare o método `protected`: só a ação em massa o chama. Se for `public`, o Ragnos também não o deixa responder por URL, porque ali ele contornaria o token, as permissões e os filtros.
- Devolver um texto ou `false`, ou chamar `raise()`, marca essa linha com erro e desfaz o que foi feito nela. As demais linhas continuam.
- `addBulkAction()` ativa por si só as ações em massa. Opções: `icon` (Bootstrap Icons) e `confirm` (texto de confirmação; `{0}` é o número de registros).
- Só são processados os registros visíveis com os filtros do dataset (`_filters()`, mestre-detalhe, exclusão lógica).
- **Excluir selecionados** passa por `_beforeDelete` e `_afterDelete` em cada linha, como o botão de excluir; se um hook recusa uma linha, as demais são excluídas mesmo assim.
- Ao terminar são mostrados o resumo ("8 de 10 registros processados") e a lista de linhas que não foram processadas, com o motivo. Essas linhas continuam selecionadas.
- Máximo de 1000 registros por operação.

A mesma ação está disponível pela API: veja [Ações em massa](../avanzado/guia_modo_api.md#6-acoes-em-massa-post).

## Definição de campos

Use `addField(name, options)` para descrever validação, apresentação e persistência.
Para uma referência completa de todas as opções e tipos de campo, consulte o [Guia de campos](campos.md).

Opções habituais:

- `label`: texto visível.
- `rules`: regras de validação (CI4 + validadores do Ragnos como `money`, `readonly`).
- `type`: `text`, `hidden`, etc.
- `query`: expressão SQL para campos virtuais.

Exemplos:

- Campo simples: required, texto.
- Campo numérico: `numeric`.
- Monetário: `rules => 'required|money'`.
- Readonly / Hidden: visível na grade, não editável.
- Calculado: `query => "concat(...)"` (não é persistido).

## Relações entre datasets (`addSearch`)

- Para relações mais complexas do tipo cabeçalho-itens, consulte o guia de [Mestre-detalhe](maestro-detalle.md).

A função `addSearch(campoLocal, 'Namespace\Do\DatasetRelacionado')` é uma ferramenta poderosa que conecta dois datasets.

### Busca contextual inteligente

Ao vincular um campo a outro dataset, o Ragnos habilita automaticamente **buscas contextuais**. Isso significa que o critério de busca não se limita ao ID ou ao campo principal: ele se estende a **todos os campos visíveis** definidos no `setTableFields()` do dataset relacionado.

**Exemplo:**
Imagine que você está no módulo de **Pagamentos** (`Tienda/Pagos`) e precisa selecionar um **Cliente**.
Se no dataset de **Clientes** (`Tienda/Clientes`) você definiu:

```php
$this->setTableFields([
    'customerName',
    'Contacto', // Campo calculado: concat(contactLastName, ', ', contactFirstName)
    'salesRepEmployeeNumber' // Vendedor responsável
]);
```

Quando você procurar um cliente a partir do formulário de Pagamentos, poderá digitar:

- Uma parte do **nome da empresa** (`customerName`).
- O **nome do contato** (`Contacto`).
- Ou até o **nome do vendedor** responsável.

O Ragnos procurará correspondências em qualquer um desses campos definidos no dataset de destino, oferecendo uma experiência muito mais flexível e poderosa sem escrever SQL adicional.

### A chave é verificada ao salvar

A janela de busca só oferece os registros que o usuário pode ver no dataset relacionado: ele precisa da permissão de leitura, e são aplicados os `_filters()` e a exclusão lógica desse dataset. Ao salvar, o Ragnos verifica o mesmo com a chave que chega, venha do formulário, da API ou do MCP. Se o registro não existe ou o usuário não pode vê-lo, nada é salvo e o campo mostra o erro *"O registro escolhido em "Cliente" não existe ou você não tem acesso a ele"* (a mesma mensagem nos dois casos, para não revelar se ele existe).

| Caso | O que acontece |
|---|---|
| Inclusão ou mudança para um registro visível | É salvo. |
| Inclusão ou mudança para um registro oculto ou inexistente | É recusado com um erro nesse campo. |
| Edita-se um registro que já apontava para um oculto, sem mudar essa chave | É salvo. Compara-se com o que há no banco, não com o que a requisição diz. |
| Chave vazia | É salva como `NULL` (use `required` se ela deve ser obrigatória). |
| A chave é o `default` declarado no campo, em uma inclusão | É aceita: foi o seu código que a decidiu. |
| A chave é definida por um hook (`_beforeInsert`, `_beforeUpdate`) em `$data` | Não é revisada: é código do servidor. |

O terceiro parâmetro de `addSearch()` (o filtro da busca) só restringe o que a janela oferece; não é verificado ao salvar. Se é uma regra de negócio, valide-a em um hook com `raise()`.

Para usar outra regra, redefina `_isSearchKeyVisible()` no dataset que tem o `addSearch`:

```php
public function _isSearchKeyVisible(string $fieldName, $key): bool
{
    // Qualquer usuário pode atribuir qualquer vendedor, mesmo que não o veja no seu cadastro
    return $fieldName === 'salesRepEmployeeNumber' || parent::_isSearchKeyVisible($fieldName, $key);
}
```

### Agrupamento automático em relatórios

Outra vantagem importante é que os campos associados por `addSearch` se tornam automaticamente **critérios de agrupamento** disponíveis no gerador de relatórios. Isso permite agrupar métricas (como vendas totais) por qualquer um dos critérios de busca (ex.: vendas por "Vendedor responsável" do cliente) sem configuração extra.

### Vantagens de `addSearch`

- **Reutilização**: Defina a lógica de "como procurar um cliente" uma única vez no dataset de Clientes e use-a em Pagamentos, Pedidos, etc.
- **Sem JOINs manuais**: O framework gerencia as consultas subjacentes.
- **UX superior**: Seletores intuitivos que procuram por vários atributos relevantes.

### Referências circulares

Evite que dois datasets se procurem entre si com `addSearch()` (**A** procura em **B** e **B** procura em **A**), também com intermediários (**A** → **B** → **C** → **A**). O Ragnos não entra em loop, porque de cada busca só lê o dataset vizinho; o problema é de digitação e de dados:

- Se os dois campos são obrigatórios, nenhum dos dois registros pode ser incluído primeiro.
- Se há chaves estrangeiras no banco, nenhum pode ser excluído enquanto o outro o mencionar.

A regra prática: as transações procuram nos cadastros, e os cadastros nos seus pais. O caminho contrário (os pedidos de um cliente) é mostrado como [detalhe](maestro-detalle.md) ou como relatório. Uma tabela que aponta para si mesma, como um funcionário com seu chefe, é válida se o campo puder ficar vazio.

## Configuração da grade

- `setTableFields([...])` define as colunas visíveis na listagem (DataTable).

!!! info "Importância do primeiro campo"

    O **primeiro campo** adicionado em `setTableFields()` é muito relevante, pois é o campo usado como **"descrição" do registro**. É o texto que aparece ao selecionar o registro nos controles de busca ou nos dropdowns associados a este cadastro. Por isso é importante escolhê-lo muito bem; ele pode até ser um campo calculado que combine dois ou mais campos, como no caso do cadastro de "funcionários", em que foi usado o `nombreCompleto` como primeiro campo.

- Pode incluir campos virtuais e rótulos.
- `setSortingField('campo', 'desc')` define a ordenação inicial.

### Filtros da grade

Toda grade traz um botão **Filtros** (o funil). Não é preciso programar nada: ele trabalha sobre as colunas de `setTableFields()`.

![Condições Status é igual a Em espera e Data do pedido maior ou igual a 2005](img/filtros_condiciones.jpg)

- **Condições…** abre uma janela para combinar condições (todas devem ser cumpridas). O campo decide o controle: uma lista mostra suas opções, uma data um calendário, um número uma caixa numérica.
- Operadores: *contém*, *é igual a*, *é diferente de*, *menor / maior (ou igual)*, *está vazio* e *tem valor*. *Contém* procura como a caixa de busca (sem diferenciar maiúsculas nem acentos, sobre o texto que se vê); as comparações usam a chave em uma lista e o texto visível em um campo de busca (`addSearch`) ou calculado.
- **Salvar filtro atual…** salva, com um nome, a busca, o campo escolhido em *Em*, a ordem e as condições. Os filtros são **pessoais** (de cada usuário e de cada cadastro) e são aplicados com um clique no mesmo menu; o botão de lixeira os exclui. Salvar com um nome que já existe o substitui.

![Menu Filtros com um filtro salvo e a grade filtrada](img/filtros_menu.jpg)

Os filtros salvos vivem na tabela `gen_filtros` (criada pelos scripts básicos e por `php spark migrate`; `php spark ragnos:doctor` avisa se ela falta). Funcionam em MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird e SQL Server, com a autenticação nativa e com Shield. As condições viajam no parâmetro `sConditions` da grade, são validadas contra as colunas da grade, e os valores numéricos ou de data são revisados antes de chegar ao banco de dados.

## Ciclo de vida (Hooks)

Você pode intervir no ciclo de vida dos dados e da interface por meio de hooks: métodos públicos como `_beforeInsert()`, `_afterUpdate()` ou `_filters()` que você define no seu dataset. As condições de `_filters()` limitam a grade e a listagem da API, e também as operações por ID (ler, editar, excluir e histórico) e o relatório avançado: um registro que não passa no filtro responde como inexistente.

👉 **[Ver o guia completo de hooks e eventos](../avanzado/hooks.md)**

## Tipos de campo suportados (resumo)

- Texto, Numérico, Money (validador `money`), Readonly, Hidden, Calculado (`query`), Relação (via `addSearch`), Chave primária.
- Campos com `query` ou sem coluna física não são inseridos nem atualizados; só são calculados na leitura.

## O que NÃO se escreve no Ragnos

Com `RDatasetController` você não precisa de:

- Modelos CRUD manuais.
- Controladores com SQL explícito.
- Formulários e validações duplicadas.

Tudo é gerado a partir dos metadados do dataset.

## Boas práticas e recomendações

- **Design primeiro**: Projete primeiro o banco de dados de maneira sólida.
- **Um dataset = uma tabela**: Cada dataset deve gerenciar uma tabela principal. Se você precisa de visões complexas, crie um `RQueryController`.
- **Campos virtuais**: Use `query` em `addField` para combinar colunas (ex.: nome completo) ao buscar/listar sem desnormalizar o banco.
- **Centralização**: Se uma validação é regra de negócio, coloque-a em `rules` do dataset, não no cliente.
- **Desacoplamento**: Use os hooks para limpar o cache ou registrar eventos, mas evite colocar lógica de negócio pesada diretamente no controlador; chame serviços ou bibliotecas reutilizáveis.

## Próximos passos

- Criar novos datasets seguindo este padrão.
- Estender validadores e tipos.
- Integrar relatórios e otimizar o cache por eventos.
- Manter os metadados consistentes para a escalabilidade.
