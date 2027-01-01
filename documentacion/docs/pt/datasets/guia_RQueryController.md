# Guia de referência: RQueryController

`RQueryController` é uma variante especializada do controlador básico do Ragnos, projetada para **consultas somente leitura** e **buscas avançadas**.

Ao contrário de [`RDatasetController`](datasets.md) (que é mapeado para uma tabela física para fazer CRUD), `RQueryController` é mapeado para uma **instrução SQL arbitrária**.

---

## 🎯 Quando usar RQueryController?

Use este controlador quando:

1.  **Você não precisa editar:** Só quer listar, buscar e filtrar dados.
2.  **Os dados são complexos:** Precisa fazer `JOINs`, subconsultas ou campos calculados (ex.: `CONCAT`, `CASE WHEN`) que não existem em uma única tabela física.
3.  **Relatórios rápidos:** Quer expor rapidamente uma view do banco de dados no sistema administrativo.

---

## 🧬 Estrutura básica

Um controlador de consulta estende `RQueryController` e define sua lógica no construtor.

**Exemplo analisado:** `Searchusuarios.php`

```php
namespace App\Controllers;

use Ragnos\Controllers\RQueryController;

class Searchusuarios extends RQueryController
{
    public function __construct()
    {
        parent::__construct();

        // 1. Segurança
        $this->checkUserInGroup('Administrador');

        // 2. Configuração visual
        $this->setTitle('🔎 Usuários');

        // 3. A fonte de dados (SQL)
        $this->setQuery("SELECT usu_id, usu_nombre as 'Nome', usu_login as 'Login', usu_activo as Ativo, usu_grupo FROM gen_usuarios");

        // 4. Chave primária (virtual ou real)
        $this->setIdField('usu_id');

        // 5. Configuração dos campos (filtros e exibição)
        $this->addField('Ativo', [
            'label'   => 'Ativo',
            'type'    => 'dropdown',
            'options' => ['S' => 'SIM', 'N' => 'NÃO'],
        ]);

        $this->addField('usu_grupo', ['label' => 'Grupo']);

        // 6. Relações para busca
        $this->addSearch('usu_grupo', 'Gruposdeusuarios');

        // 7. Definição da grade
        $this->setTableFields(['Nome', 'Login', 'Ativo', 'usu_grupo']);
    }
}
```

---

## 📚 Métodos principais

### `setQuery(string $sql)`

Define a fonte de dados.

- **Importante:** Não use `ORDER BY` nem `LIMIT` aqui; o Ragnos os injeta dinamicamente conforme a interação do usuário na grade.
- **Alias:** É muito recomendável usar alias SQL (`AS 'Nome'`) para que os cabeçalhos da tabela sejam legíveis automaticamente.

### `setIdField(string $field)`

Embora seja uma consulta personalizada, o Ragnos precisa saber qual é a coluna que identifica de forma única cada linha (para seleção, detalhes, etc.).

- Ela deve estar presente no `SELECT` de `setQuery`.

### `addField(string $name, array $config)`

Funciona igual ao de `RDatasetController`: dá rótulo e formato às colunas do resultado.

- `'type' => 'money'` apresenta a coluna com formato de moeda.
- `'type' => 'dropdown'` traduz os valores para suas descrições (por exemplo, `S` → `SIM`) e permite que a busca da grade encontre os registros digitando essa descrição.

### `_filters()`

O Ragnos envolve a sua consulta em uma CTE e constrói a consulta da grade sobre o resultado dela. Por isso, em `_filters()` você pode filtrar qualquer coluna do resultado, inclusive as agregadas, com um `WHERE` normal (sem `HAVING`):

```php
public function _filters()
{
    $this->modelo->builder()->where('Ativo', 'S');
}
```

### `addSearch(string $field, string $controller)`

Permite vincular uma coluna da sua consulta a outro controlador do Ragnos.

- Isso habilita o ícone de lupa para buscar valores relacionados.

### `checkUserInGroup(string|array $groups)`

Restringe o acesso a este controlador exclusivamente aos grupos de usuários especificados.

---

## ⚠️ Diferenças em relação a RDatasetController

| Característica | RDatasetController | RQueryController |
| :-- | :-- | :-- |
| **Fonte de dados** | `setTableName('tabela')` | `setQuery('SELECT...')` |
| **Edição (Save/Update)** | ✅ Suportado (automático) | ❌ Não suportado |
| **Exclusão (Delete)** | ✅ Suportado | ❌ Não suportado |
| **Novo registro** | ✅ Suportado | ❌ Não suportado |
| **Uso principal** | CRUDs (cadastros) | Relatórios, dashboards, buscas |

---

## 💡 Dicas de implementação

1.  **Campos calculados:**
    Você pode criar colunas "virtuais" no SQL e usá-las na grade:

    ```php
    $this->setQuery("SELECT id, preco * quantidade AS Total, ... FROM vendas");
    $this->setTableFields(['id', 'Total']);
    ```

2.  **Junções (JOINs):**
    Ideal para mostrar nomes em vez de IDs sem configurar `addSearch` visualmente:
    ```php
    $this->setQuery("
        SELECT p.nome, c.categoria_nome
        FROM produtos p
        JOIN categorias c ON p.cat_id = c.id
    ");
    ```
