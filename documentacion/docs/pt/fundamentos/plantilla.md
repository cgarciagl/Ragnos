# Ragnos CLI Generator

O **Gerador CLI do Ragnos** é uma ferramenta de linha de comando integrada ao Spark (CodeIgniter 4) que permite criar esqueletos de [`RDatasetController`](../datasets/datasets.md) em segundos.

Você pode ver este gerador em ação no guia de [Primeiros passos](primeros_pasos.md).

---

## 📋 Índice

1. [Instalação](#instalacion)
2. [Sintaxe do comando](#sintaxis-del-comando)
3. [Exemplos de uso](#ejemplos-de-uso)
4. [Mapeamento inteligente de tipos](#mapeo-inteligente-de-tipos)
5. [Benefícios](#beneficios)

---

## Instalação {#instalacion}

O Gerador CLI do Ragnos vem pré-instalado com o pacote Ragnos. Basta ter o Ragnos corretamente instalado no seu projeto CodeIgniter 4.

1. Verifique se o comando está disponível executando:

```bash
php spark list
```

Você deve ver o grupo `Ragnos` e os comandos `ragnos:make` e `ragnos:make:query`.

---

## Sintaxe do comando {#sintaxis-del-comando}

### 1. Gerar a partir de uma tabela (RDatasetController)

```bash
php spark ragnos:make [NomeControlador] [Opções]
```

#### Argumentos (ragnos:make)

| Argumento | Descrição |
| :-- | :-- |
| `NomeControlador` | O caminho e o nome da classe (ex.: `Estoque/Produtos`). |

#### Opções (ragnos:make)

| Opção | Descrição |
| :-- | :-- |
| `-table` | Nome exato da tabela no banco. |
| `-menu` | Adiciona o dataset ao menu ([`app/Config/RagnosMenu.php`](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu)). Com um valor (`--menu="Catálogos"`), coloca-o dentro desse submenu; sem valor, na barra. |
| `-from-spec` | Gera o dataset a partir de uma spec JSON em vez de ler a tabela (veja o exemplo 4). |
| `-dry-run` | Com `--from-spec`: valida a spec e mostra o PHP sem escrever nada. |

---

### 2. Gerar a partir de uma consulta (RQueryController)

```bash
php spark ragnos:make:query [NomeControlador] [Opções]
```

#### Argumentos (ragnos:make:query)

| Argumento | Descrição |
| :-- | :-- |
| `NomeControlador` | O caminho e o nome da classe (ex.: `Dashboard/Vendas`). |

#### Opções (ragnos:make:query)

| Opção | Descrição |
| :-- | :-- |
| `-query` | A consulta SQL entre aspas. |

---

## Exemplos de uso {#ejemplos-de-uso}

### 1. Uso básico (tabela)

Se o seu controlador é `Produtos` e a tabela é `produtos`:

```bash
php spark ragnos:make Loja/Produtos
```

### 2. Uso com uma tabela específica

```bash
php spark ragnos:make Admin/Usuarios -table app_users_tbl
```

### 3. Com relações e entrada no menu

```bash
php spark ragnos:make Escola/Alunos --table alunos --menu="Escola"
```

Se `alunos.turma_id` é uma chave estrangeira para `turmas` e você já tem um dataset com `setTableName('turmas')` (por exemplo, `Escola/Turmas`), o gerador escreve a relação:

```php
$this->addField('turma_id', [
    'label' => 'Turma id',
    'rules' => 'required',
]);
$this->addSearch('turma_id', 'Escola\\Turmas');
```

Se esse dataset ainda não existe, ele a deixa comentada com o comando para criá-lo:

```php
// TODO: crie o dataset da tabela 'turmas' e descomente a busca:
//   php spark ragnos:make Escola/Turmas --table turmas
// $this->addSearch('turma_id', 'Escola\\Turmas');
```

!!! tip "Gere primeiro os cadastros"

    Crie os datasets na ordem das relações: primeiro os cadastros (`turmas`), depois as tabelas que os usam (`alunos`). Assim cada `addSearch()` já sai pronto. As chaves estrangeiras são lidas do mesmo jeito em MySQL/MariaDB (InnoDB), PostgreSQL, SQLite, Oracle, Firebird e SQL Server; as de várias colunas são omitidas.

### 4. A partir de uma spec JSON (`--from-spec`)

Uma ferramenta pode descrever o dataset em um arquivo JSON (a *spec de dataset*) e deixar que o Ragnos escreva o controlador. Assim o código sempre segue as convenções da sua versão do Ragnos, e não é preciso conexão com o banco de dados.

!!! tip "Com o PyroStudio você não escreve a spec à mão"

    O [PyroStudio](../herramientas/pyrostudio.md#6-gere-os-seus-datasets-no-pyrostudio), o cliente de bancos de dados do mesmo autor do Ragnos, gera a spec com um clique direito sobre a tabela: preenche-a a partir do esquema, deixa você ajustá-la em um diálogo, valida-a contra o JSON Schema do Ragnos e pode até executar o comando por você.

```bash
php spark ragnos:make --from-spec=produtos.json --dry-run   # valida e mostra o PHP
php spark ragnos:make --from-spec=produtos.json             # cria o controlador e, se a spec traz "menu", a entrada do menu
php spark ragnos:make Cadastro/Produtos --from-spec=produtos.json   # outro caminho para o controlador
```

```json
{
  "ragnosSpec": 1,
  "controller": "Escola/Alunos",
  "table": "alunos",
  "primaryKey": { "name": "id", "autoIncrement": true },
  "fields": [
    { "name": "nome", "label": "Nome", "rules": "required|max_length[80]" },
    { "name": "turma_id", "label": "Turma", "rules": "required", "search": { "table": "turmas", "controller": "Escola/Turmas" } },
    { "name": "ativo", "label": "Ativo", "type": "switch" }
  ],
  "grid": ["nome", "turma_id"],
  "access": { "groups": ["Administrador"], "canImport": true },
  "menu": { "title": "Alunos", "icon": "bi-people", "parent": "Escola" }
}
```

Se a spec tem erros, o comando mostra um por linha com o seu caminho (`fields[2].type: valor "combo" inválido`) e não escreve nada. Ele nunca sobrescreve um controlador existente. A referência completa do formato, para quem quiser gerar specs a partir da sua própria ferramenta, está no repositório: [guia da spec](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/dataset-spec.md), [JSON Schema](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/ragnos-dataset-spec-1.schema.json) e [exemplo](https://github.com/cgarciagl/Ragnos/blob/main/docs/spec/ejemplos/productos.json).

---

## Mapeamento inteligente de tipos {#mapeo-inteligente-de-tipos}

O Ragnos escolhe o componente conforme o seu banco:

| Tipo no banco | Tipo Ragnos | Regras autogeradas |
| :-- | :-- | :-- |
| `INT` | `number` | `required \| integer` |
| `INT` com chave estrangeira | `addSearch()` para o dataset da outra tabela | `required` |
| `DECIMAL` | `money` | `required \| decimal` |
| `DATE` | `date` | `required` |
| `TEXT` | `textarea` | `required` |
| `TINYINT(1)` / `BOOLEAN` | `switch` | `permit_empty` |
| `ENUM('a','b')` | `dropdown` com suas opções | `required \| in_list[a,b]` |
| `VARCHAR` | `text` | `required \| max_length[n]` |
| Nome com `image` ou `foto` | `imageupload` | `permit_empty` |

Funciona igual com MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird e SQL Server: os nomes de tipo de cada banco (`character varying`, `int4`, `VARCHAR(50)`, `REAL`, `NUMBER(10,2)`, `VARCHAR2`, `BLOB SUB_TYPE TEXT`, `NVARCHAR`, `BIT`, `DATETIME2`...) são traduzidos para esta tabela. No SQLite, o comprimento sai do tipo declarado (`VARCHAR(50)` → `max_length[50]`).

---

## Benefícios {#beneficios}

1. **Velocidade:** Crie um CRUD em 10 segundos.
2. **Padronização:** Evite erros de copiar e colar e de namespaces.
3. **Limpeza:** Gera rótulos legíveis ("Data Cadastro" em vez de "data_cadastro").

## Modelo oficial de novo dataset

Se você quer criar um novo dataset do zero, sem usar a linha de comando, use este modelo como guia para definir a estrutura e as convenções recomendadas.

```php
<?php

namespace App\Controllers\Loja;

use Ragnos\Controllers\RDatasetController;

class Exemplodataset extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();
        $this->setTitle('Exemplo');
        $this->setTableName('example_table');
        $this->setIdField('id');
        $this->setAutoIncrement(true);

        $this->addField('name', [
            'label' => 'Nome',
            'rules' => 'required'
        ]);

        $this->setTableFields(['name']);
    }
}
```

## Usar o modelo

1. **Copie** o código para `app/Controllers/Pasta/Nome.php`. Use uma única maiúscula por nome (`Meumodulo`, não `MeuModulo`): com duas, a URL em minúsculas responde 404 no Linux.
2. **Ajuste** o namespace, a classe, a tabela, a chave primária e os campos. A tabela já precisa existir: o Ragnos não a cria.
3. **Abra-o** em `/pasta/nome`. Não é preciso registrá-lo em lugar nenhum: com as rotas automáticas do CodeIgniter, a tela e a [API](../avanzado/guia_modo_api.md) respondem nesse mesmo endereço. Se você usa rotas explícitas, revise a [Configuração](configuracion.md).
4. **Adicione-o ao menu** em [`app/Config/RagnosMenu.php`](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu).
5. **Proteja-o**: `checkLogin()` só exige uma sessão. Para decidir quem lê, edita ou exclui, declare `setPermissions()` ([Autenticação e permissões](../avanzado/autenticacion_integrada.md)).

Os tipos e as opções de cada campo estão em [Tipos de campo](../datasets/campos.md), e as relações (`addSearch`, mestre-detalhe) em [Datasets](../datasets/datasets.md). As validações são escritas uma única vez, em `rules`, e verificadas no servidor.
