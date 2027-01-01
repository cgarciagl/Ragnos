# Hooks e ciclo de vida no Ragnos

No Ragnos, os **hooks** permitem executar lógica personalizada em diferentes momentos do ciclo de vida de um dataset.
São o mecanismo principal para **estender o comportamento** sem quebrar o modelo declarativo.

Os hooks são definidos como métodos públicos dentro do controlador que estende `RDatasetController`, igual à classe base. Se você os declarar `protected`, o PHP para a aplicação com um erro fatal, porque um método herdado não pode ser menos visível que o original.

!!! info "Conceito-chave"

    O controlador **não implementa o CRUD** manualmente. O Ragnos se encarrega da operação no banco de dados, e você só "se engancha" (hook) nos pontos-chave para injetar a sua lógica de negócio.

---

## Ciclo de vida visual

Entender o fluxo de execução é fundamental para saber onde colocar a sua lógica.

```mermaid
graph TD
    A["Requisição do usuário"] --> B{"Validação dos campos"}
    B -- Falha --> Z["Mostrar erro"]
    B -- Sucesso --> C{"Existe hook _before*?"}
    C -- Sim --> D["Executar _before*( )"]
    D -- "raise( )" --> Z
    C -- Não --> E["Operação no banco de dados"]
    D -- Sucesso --> E
    E --> F{"Operação bem-sucedida?"}
    F -- Não --> Z
    F -- Sim --> G{"Existe hook _after*?"}
    G -- Sim --> H["Executar _after*( )"]
    G -- Não --> J["COMMIT"]
    H -- Sucesso --> J
    H -- "raise( ) ou erro" --> R["ROLLBACK de tudo"]
    R --> Z
    J --> I["Resposta de sucesso"]
```

---

## Hooks disponíveis

O Ragnos expõe os seguintes hooks, todos opcionais:

| Hook | Momento de execução |
| ----------------- | --------------------------------- |
| `_beforeInsert()` | Antes de inserir um registro |
| `_afterInsert()` | Depois de inserir um registro |
| `_beforeUpdate()` | Antes de atualizar um registro |
| `_afterUpdate()` | Depois de atualizar um registro |
| `_beforeDelete()` | Antes de excluir um registro |
| `_afterDelete()` | Depois de excluir um registro |
| `_afterRestore($record)` | Depois de restaurar um registro excluído |

!!! warning "Os hooks rodam dentro da transação"

    O Ragnos abre uma transação, executa `_before*`, grava o registro e sua auditoria, executa `_after*` e só então confirma (COMMIT). Por isso:

    - O que você gravar no banco dentro de um hook é desfeito se algo falhar depois: não ficam dados pela metade.
    - Um `raise()` (ou uma exceção, ou uma consulta que falha) em `_after*` também desfaz o registro recém-gravado.
    - O que sai do banco (e-mails, chamadas a outras APIs, arquivos) **não** é desfeito. Faça isso no final de `_after*`, quando todas as suas gravações tiverem terminado bem, ou deixe em uma fila.

    Se uma consulta falha, o Ragnos mostra uma mensagem clara no lugar do erro técnico, igual em MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird e SQL Server: chave estrangeira ("Não é possível excluir: existem outros registros que dependem deste." / "Um dos valores relacionados não existe no seu catálogo."), valor duplicado, `NOT NULL`, texto longo demais, número fora do intervalo ou formato inválido. O detalhe fica em `writable/logs/`.

---

## Ferramentas e conceitos fundamentais

Antes de escrever funções específicas, é importante conhecer as ferramentas que o Ragnos oferece dentro dos hooks para interagir com os dados e o fluxo da aplicação.

### 1. Estrutura básica

Os hooks do tipo `_before*` (Insert e Update) recebem por referência o array `$data`, o que permite modificar os valores antes que cheguem ao banco de dados. Se você não precisa modificar dados, em alguns casos pode omitir o argumento ou não usá-lo.

```php
// Hook com manipulação de dados (por referência)
public function _beforeInsert(&$data)
{
    $data['criado_em'] = date('Y-m-d');
}
```

### 2. Acesso a valores: `newValue()` e `oldValue()`

Para facilitar a lógica de negócio, o Ragnos oferece funções helper para inspecionar o estado dos dados:

- **`newValue('campo')`**: Valor que se está tentando salvar (payload da requisição). Em um campo `addSearch` é a chave, não o texto que se vê no formulário.
- **`oldValue('campo')`**: Valor original que já existe no banco de dados (antes da modificação). Em `_beforeUpdate()` e `_afterUpdate()` ele é lido do registro salvo, não da requisição, por isso você pode apoiar nele uma regra de negócio. Em um campo `addSearch` é a chave. Os campos calculados (`query`) não estão na tabela: consulte-os de novo se uma regra depende deles.

| Helper       | Insert | Update | Delete |
| :----------- | :----: | :----: | :----: |
| `newValue()` |   ✅   |   ✅   |   ❌   |
| `oldValue()` |   ❌   |   ✅   |   ✅   |

!!! tip "ID recém-inserido em `_afterInsert()`"

    Depois de um insert, `newValue('<chave primária>')` devolve o ID gerado. O Ragnos o expõe com o helper `setInputOverride()` em vez de escrever em `$_POST`. Se você precisa que os seus próprios hooks compartilhem um valor calculado com o resto da gravação, use `setInputOverride('campo', $valor)`; os valores são descartados ao iniciar cada gravação.

### 3. Detecção de mudanças: `fieldHasChanged()`

Útil especialmente em atualizações, para executar ações só se um campo específico foi modificado.

```php
if (fieldHasChanged('status')) {
    // Enviar notificação de mudança de status
}
```

A API e o servidor MCP permitem enviar **só os campos que mudam**. Um campo que a requisição não menciona não mudou, por isso `fieldHasChanged()` responde `false`:

| A requisição traz | `fieldHasChanged('status')` |
| :--------------- | :-------------------------: |
| `status` com outro valor (ou vazio) | `true` |
| `status` com o mesmo valor | `false` |
| Outros campos, sem `status` | `false` |
| Um arquivo novo ou a ordem de excluí-lo (campos de arquivo) | `true` |

!!! warning "Não compare `newValue()` com `oldValue()` à mão"

    `newValue('status')` devolve `null` quando o campo não vem na requisição. `newValue('status') !== oldValue('status')` funciona no formulário, que envia todos os campos, mas em uma atualização parcial pela API vê uma mudança que não existe. `fieldHasChanged()` já distingue os dois casos.

### 4. Interrupção segura: `raise()`

Se você precisa parar uma operação por causa de uma regra de negócio, use `raise()`. Isso interrompe o processo e mostra uma mensagem de erro ao usuário, evitando que a operação CRUD continue.

```php
if (oldValue('locked') == 1) {
    raise('Não é possível modificar um registro bloqueado.');
}
```

!!! tip "Nota de design"

    `raise()` é preferível a `throw new Exception` para erros de validação lógica ("soft errors") que o usuário deve corrigir.

!!! note "Refatoração e organização"

    Embora o Ragnos **não obrigue você** a criar classes externas para as funções dos hooks (a lógica pode ser escrita diretamente no controlador), se as **regras de negócio são suficientemente complexas**, é conveniente e recomendável refatorá-las em **modelos**, **bibliotecas** ou **serviços** dedicados. Isso ajuda a manter o código organizado, reutilizável e mais fácil de manter.

---

## Hooks de inserção

Estes hooks são executados durante a criação de novos registros.

### `_beforeInsert(&$data)`

É executado **antes** do INSERT. Recebe `$data` por referência.

**Usos comuns:**

- Inicializar valores automáticos (datas, UUIDs).
- Normalizar dados (maiúsculas, formatos).
- Validações personalizadas do payload.

```php
public function _beforeInsert(&$data)
{
    // Atribuir a data de criação manualmente
    $data['created_at'] = date('Y-m-d H:i:s');

    // Forçar maiúsculas na sigla do estado
    if (isset($data['uf'])) {
        $data['uf'] = strtoupper($data['uf']);
    }
}
```

!!! tip "O próximo número"

    Com uma coluna que é chave primária ou tem índice único, o hook pode calcular o número sequencial com `MAX + 1`. Se outra pessoa pegar esse número um instante antes, o Ragnos desfaz a tentativa e chama `_beforeInsert()` de novo. Por isso este hook pode ser executado mais de uma vez em uma mesma gravação: deixe os e-mails e as chamadas externas para `_afterInsert()`.

### `_afterInsert()`

É executado **depois** de um INSERT bem-sucedido, ainda dentro da transação.

**Usos comuns:**

- Gravar registros relacionados (com o ID recém-gerado).
- Envio de notificações de boas-vindas (no final do hook: elas não podem ser desfeitas).

```php
public function _afterInsert()
{
    // newValue() com a chave primária devolve o ID recém-gerado
    log_message('info', 'Novo usuário registrado com ID ' . newValue('usu_id'));
}
```

---

## Hooks de atualização

Estes hooks tratam a modificação de registros existentes. É onde reside a maior parte da lógica de negócio complexa.

### `_beforeUpdate(&$data)`

É executado **antes** do UPDATE. Recebe `$data` com os campos a atualizar.

**Usos comuns:**

- Validações de transição de status.
- Registrar metadados de edição (`updated_by`).
- Proteção de campos críticos.

```php
public function _beforeUpdate(&$data)
{
    // Registrar quem modificou o registro
    $data['updated_by'] = session('user_id');

    // Validar a regra de negócio: não reabrir tarefas concluídas
    if (oldValue('status') === 'completed' && newValue('status') === 'pending') {
        raise('Não é possível reabrir uma tarefa concluída.');
    }
}
```

### `_afterUpdate()`

É executado **depois** de um UPDATE bem-sucedido, ainda dentro da transação.

**Usos comuns:**

- Invalidar o cache.
- Recalcular dados dependentes em outras tabelas.

```php
public function _afterUpdate()
{
    // Se o limite de crédito mudou, invalidar o cache dos extratos de conta
    if (fieldHasChanged('creditLimit')) {
        \Config\Services::cache()->delete('estadosdecuenta');
    }
}
```

---

## Hooks de exclusão

Tratam a exclusão de informações.

### `_beforeDelete()`

É executado **antes** do DELETE.

**Usos comuns:**

- Validar dependências (integridade referencial manual).
- Evitar a exclusão de registros do sistema.

```php
public function _beforeDelete()
{
    // Proteger o usuário Administrador (ID 1)
    if (oldValue('usu_id') == 1) {
        raise('Não é possível excluir o usuário administrador principal.');
    }

    // Verificar relações manualmente (por exemplo, pedidos registrados pelo usuário)
    $pedidos = db_connect()->table('pedidos')
        ->where('usuario_id', oldValue('usu_id'))
        ->countAllResults();

    if ($pedidos > 0) {
        raise('Não é possível excluir o registro porque ele tem dados associados.');
    }
}
```

### `_afterDelete()`

É executado **depois** do DELETE, ainda dentro da transação.

**Usos comuns:**

- Limpeza de arquivos anexos (imagens, documentos), no final do hook: um arquivo apagado não volta se a transação falhar.
- Logs de atividade.

```php
public function _afterDelete()
{
    log_message('info', 'Registro excluído corretamente.');
}
```

### `_afterRestore($record)`

É executado quando um administrador [restaura um registro excluído](auditlog.md#restaurar-um-registro-excluido) a partir da auditoria, dentro da transação. `$record` é a linha que voltou à tabela. Os hooks de inclusão **não** são executados, para não lhe dar outro número nem contá-lo duas vezes: repita aqui o que o seu `_afterDelete()` desfez. Com `raise()` a restauração é cancelada.

```php
public function _afterRestore(array $record)
{
    $this->atualizarTotal($record['orderNumber']);
}
```

---

## Estudo de caso: criptografia de senhas

Este exemplo real mostra como combinar hooks para tratar as senhas dos usuários de forma segura.

```php
// Ao criar, a senha é SEMPRE criptografada
public function _beforeInsert(&$userData)
{
    $userData['usu_pword'] = \App\Libraries\Passwords::hash($userData['usu_pword']);
}

// Ao editar, SÓ é criptografada se o usuário digitou uma nova senha
public function _beforeUpdate(&$userData)
{
    if (isset($userData['usu_pword'])) {
        $userData['usu_pword'] = \App\Libraries\Passwords::hash($userData['usu_pword']);
    }
}
```

**Explicação:**

1. Em `_beforeInsert`, a senha sempre vem em texto puro, por isso é criptografada incondicionalmente.
2. Em `_beforeUpdate`, a senha só chega em `$userData` se o usuário digitou uma nova: um campo do tipo `password` nunca envia o hash ao formulário e, se ficar vazio, não é tocado. Por isso basta `isset()`; `fieldHasChanged()` não serve aqui: se a requisição traz a senha vazia, ele a compara com o hash salvo, considera que mudou e você criptografaria uma senha vazia.
3. `Passwords::hash()` usa o `password_hash()` do PHP (bcrypt). As contas criadas com versões anteriores do Ragnos (md5) continuam funcionando, e seu hash se atualiza sozinho no próximo login.

---

## Hooks de interface (UI)

O Ragnos também permite intervir na interface visual gerada.

### `_customFormDataFooter($id)`

Insere HTML ou scripts no rodapé do formulário de edição. Recebe o identificador do registro que está sendo editado.

```php
protected function _customFormDataFooter($id)
{
    // Devolvemos uma view parcial
    return view('tienda/detalhe_pedidos', ['orderId' => $id]);
}
```

Em um registro novo, `$id` vale `'new'`; devolva `''` se ainda não há nada para mostrar.

**Em um mestre com detalhes**, o rodapé não é empilhado abaixo das abas: ele se torna a primeira aba, **Resumo**, antes dos detalhes (veja [Mestre-detalhe](../datasets/maestro-detalle.md#o-rodape-como-primeira-aba)). Para mudar o rótulo ou voltar ao comportamento anterior:

```php
$this->setFooterTab('Estatísticas'); // outro rótulo
$this->setFooterTab(false);          // abaixo do formulário, como sem detalhes
```

---

## Boas práticas

!!! success "Recomendado"

    **Mantenha os hooks pequenos:** A lógica complexa deve ir para serviços ou bibliotecas.

    **Documente os efeitos colaterais:** Se um hook altera outra tabela, deixe um comentário claro.

    **Use `raise()`** para erros de validação em vez de exceções duras.

!!! fail "A evitar"

    **Não substitua o controlador:** Os hooks são para _estender_, não para reescrever o fluxo CRUD.

    **Cuidado com o SQL manual:** Tente usar os modelos sempre que possível.

---

## Filosofia

Os hooks no Ragnos permitem **estender sem quebrar**:

- **Desacoplamento:** Não acoplam lógica de negócio rígida ao mecanismo CRUD genérico.
- **Declarativo:** Mantêm a abordagem de configuração em vez de programação.
- **Manutenibilidade:** Separam claramente a responsabilidade "O que salvar" de "O que fazer quando se salva".

!!! quote "Filosofia Ragnos"

    **No Ragnos, os hooks não controlam o fluxo: eles reagem ao domínio.**
