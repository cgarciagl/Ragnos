# Primeiros passos: Olá, mundo

Neste tutorial vamos criar um módulo funcional completo (CRUD) para gerenciar uma lista de "Tarefas" em menos de 5 minutos.

## 1. Preparar o banco de dados

Primeiro, precisamos de uma tabela física onde salvar os dados. Execute este SQL no seu banco de dados:

```sql
CREATE TABLE `tarefas` (
  `id_tarefa` int(11) NOT NULL AUTO_INCREMENT,
  `titulo` varchar(100) NOT NULL,
  `descricao` text,
  `status` enum('pendente','em_andamento','concluida') DEFAULT 'pendente',
  `data_vencimento` date DEFAULT NULL,
  PRIMARY KEY (`id_tarefa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

## 2. Gerar o controlador

Abra o terminal na pasta raiz do projeto e use o gerador do Ragnos:

```bash
php spark ragnos:make Processo/Tarefas -table tarefas
```

Isso criará o arquivo `app/Controllers/Processo/Tarefas.php`.

## 3. Configurar o dataset

Abra o arquivo recém-criado `app/Controllers/Processo/Tarefas.php` e complete a configuração no construtor. O gerador terá criado uma estrutura básica; edite-a para que fique assim:

```php
namespace App\Controllers\Processo;

use Ragnos\Controllers\RDatasetController;

class Tarefas extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        // 1. Título e segurança
        $this->checkLogin(); // Exige estar autenticado
        $this->setTitle('Gestão de tarefas');

        // 2. Configuração da tabela
        $this->setTableName('tarefas');
        $this->setIdField('id_tarefa');

        // 3. Definição dos campos
        $this->addField('titulo', [
            'label' => 'Título da tarefa',
            'rules' => 'required|min_length[5]'
        ]);

        $this->addField('descricao', [
            'label' => 'Detalhe',
            'type'  => 'textarea'
        ]);

        $this->addField('data_vencimento', [
            'label' => 'Vence em',
            'type'  => 'date'
        ]);

        $this->addField('status', [
            'label' => 'Status atual',
            'type'  => 'dropdown',
            'options' => [
                'pendente' => 'Pendente',
                'em_andamento' => 'Em andamento',
                'concluida' => 'Concluída'
            ]
        ]);

        // 4. Configurar a grade (listagem)
        $this->setTableFields(['titulo', 'status', 'data_vencimento']);
    }
}
```

## 4. Testar no navegador

1. Abra o navegador e entre no sistema.
2. Navegue manualmente até a URL do seu controlador. Se a sua URL base é `localhost/ragnos`, vá para:
   `http://localhost/ragnos/processo/tarefas`

Pronto! Você deve ver:

- Uma listagem de tarefas (vazia por enquanto).
- Um botão "Novo" que abre um formulário.
- Funcionalidade completa de salvar, editar e excluir.

## Próximos passos

- Adicione este novo módulo ao menu em `app/Config/RagnosMenu.php` (veja [Menu declarativo](../frontend/personalizacion_ui.md#menu-declarativo-ragnosmenu)), ou gere-o com `--menu` da próxima vez.
- Conheça mais tipos de campos na [Referência de campos](../datasets/campos.md).
- Algo não é salvo ou não aparece? O [Ragnos DevTools](../herramientas/devtools.md), a extensão para Chrome ([instalar](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga)), mostra o motivo em cada requisição.
