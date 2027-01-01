# ⏳ Processos de longa duração com Server-Side Events (SSE)

O Ragnos inclui uma implementação para tratar processos de longa duração no servidor, que permite enviar atualizações de progresso em tempo real ao navegador do usuário usando **Server-Side Events (SSE)**.

Esta funcionalidade é ideal para tarefas que excedem o tempo de espera habitual de uma requisição HTTP ou em que o usuário precisa de um retorno visual do andamento (barras de progresso).

!!! warning "Limites de tempo no PHP"

    Embora o SSE permita manter a conexão aberta, o seu servidor web ou a configuração do PHP (`max_execution_time`) pode encerrar o processo se ele durar demais. Configure `set_time_limit(0)` na sua lógica se espera processos muito longos.

## Arquitetura

O sistema se baseia em dois componentes principais:

1.  **`Ragnos\Controllers\RProcessController`**: Uma classe base para os controladores que executarão processos.
2.  **`process_helper.php`**: Um helper que contém as funções para gerenciar o fluxo de eventos SSE (cabeçalhos, envio de dados, controle de buffer, etc.).

### Fluxo de trabalho

1.  O usuário acessa uma ação do controlador que renderiza a tela de progresso (método `showProgress`).
2.  A tela se conecta por JavaScript (`EventSource`) ao método `start` do mesmo controlador.
3.  O método `start` executa a lógica pesada, enviando eventos de progresso periodicamente com as funções do helper.
4.  Ao finalizar, o servidor envia um evento de conclusão e encerra a conexão.

---

## Classe RProcessController

Para criar um novo processo, crie um controlador que estenda `RProcessController`.

**Localização**: `App\Controllers\` ou qualquer subpasta, desde que o namespace esteja correto.

### Métodos e propriedades principais

- **`$requireConfirmation`**: Propriedade booleana (por padrão `false`). Se for definida como `true`, aparecerá uma caixa de diálogo de confirmação antes de iniciar o processo, para avisar o usuário.
- **`$confirmationMessage`**: Propriedade de texto para configurar uma mensagem personalizada para a caixa de diálogo de confirmação se `$requireConfirmation` é `true`. Por padrão, usa uma mensagem genérica definida nos arquivos de idioma do framework.
- **`__construct()`**: Carrega automaticamente o `process_helper`.
- **`showProgress()`**: Mostra a interface com a barra de progresso. Calcula automaticamente a URL do endpoint `start` com base no nome da classe.
- **`start()`**: **Deve ser sobrescrito**. Aqui fica a lógica do seu processo de longa duração. Como `EventSource` só faz `GET`, não leva token CSRF: o Ragnos recusa com 403 o início que o navegador marca como vindo de outro site (`Sec-Fetch-Site`, que só é enviado por HTTPS ou em `localhost`). Proteja também o processo com `checkUserInGroup()` no construtor.

---

## Funções do helper (process_helper)

Estas funções estão disponíveis automaticamente dentro do seu controlador.

### `processStart($title = 'Processing...')`

Inicializa o processo SSE.

- Limpa os buffers de saída e define os cabeçalhos `text/event-stream`.
- Desabilita os limites de tempo (`set_time_limit(0)`) e de memória do PHP para evitar timeouts.
- Envia o título do processo ao cliente.

### `setProgress($percentage)`

Atualiza a barra de progresso para a porcentagem indicada.

- `$percentage`: Número inteiro (0-100).

### `setProgressText($text)`

Atualiza o texto descritivo abaixo da barra de progresso. Útil para informar ao usuário o que exatamente está sendo feito (ex.: "Processando linha 45...").

### `setProgressOf($currentStep, $total)`

Uma função utilitária que calcula a porcentagem automaticamente e chama `setProgress`.

- `$currentStep`: O passo atual (iterador).
- `$total`: O total de passos a executar.

### `endProcess($additionalData = null)`

Finaliza o processo.

- Calcula o tempo total de execução.
- Envia o evento de conclusão ao cliente com dados opcionais.
- Termina a execução do script (`exit`).

---

## Aplicações comuns

Esta funcionalidade é útil para:

- **Importações em massa**: Carga de arquivos Excel/CSV com milhares de registros no banco de dados.
- **Geração de relatórios**: Criação de PDFs complexos ou planilhas grandes.
- **Manutenção**: Tarefas de limpeza, recálculo de preços, regeneração de cache ou imagens.
- **Envio de e-mails em massa**: Envio de newsletters em que é preciso um retorno de cada bloco enviado.

---

## Exemplos de implementação

### Exemplo 1: Recálculo de preços (básico)

Este exemplo simula um processo que percorre 100 elementos.

```php
<?php

namespace App\Controllers;

use Ragnos\Controllers\RProcessController;

class Recalculoprecos extends RProcessController
{
    public function __construct()
    {
        parent::__construct();
        // Um processo não exige sessão por si só: sem esta linha, qualquer pessoa
        // poderia executá-lo abrindo a URL de start().
        $this->checkLogin();
    }

    // Definir se o processo precisa de uma confirmação prévia (opcional)
    public $requireConfirmation = true;
    public $confirmationMessage = 'Você tem certeza de que quer iniciar o recálculo de preços? Esta ação não pode ser desfeita.';

    // Método principal que executa a lógica
    public function start()
    {
        // 1. Iniciar o processo
        processStart('Recalculando os preços do cadastro');

        $totalProdutos = 100;

        for ($i = 1; $i <= $totalProdutos; $i++) {
            // Simulamos um trabalho pesado
            usleep(100000); // 0,1 segundo

            // 2. Atualizar o progresso (calcula a % automaticamente)
            setProgressOf($i, $totalProdutos);

            // 3. Atualizar o texto informativo
            setProgressText("Atualizando produto ID: #{$i}");
        }

        // 4. Finalizar
        endProcess([
            'mensagem' => 'Os preços foram atualizados corretamente',
            'total'    => $totalProdutos
        ]);
    }
}
```

### Exemplo 2: Importação de usuários (com validação)

Um exemplo mais complexo, que simula uma importação em que as informações são validadas.

```php
<?php

namespace App\Controllers;

use Ragnos\Controllers\RProcessController;

class Importarusuarios extends RProcessController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
    }

    public function start()
    {
        processStart('Importando o banco de dados de usuários');

        // Simular a obtenção dos dados (ex.: ler um CSV)
        $usuarios = $this->obterDadosSimulados(500);
        $total = count($usuarios);
        $importados = 0;
        $erros = 0;

        foreach ($usuarios as $index => $usuario) {
            $passo = $index + 1;

            // Lógica de negócio simulada
            if ($this->salvarUsuario($usuario)) {
                $importados++;
                setProgressText("Usuário {$usuario['nome']} importado.");
            } else {
                $erros++;
                setProgressText("Erro ao importar {$usuario['nome']}.");
            }

            // Atualizar a barra de progresso a cada 5 registros para não saturar a rede
            // em processos muito rápidos
            if ($passo % 5 === 0 || $passo === $total) {
                setProgressOf($passo, $total);
            }

            // Simular o tempo do banco de dados
            usleep(20000);
        }

        endProcess([
            'resultado' => "Importação concluída. Sucesso: {$importados}, Erros: {$erros}"
        ]);
    }

    private function obterDadosSimulados($qty) { /* ... */ return array_fill(0, $qty, ['nome' => 'User']); }
    private function salvarUsuario($user) { return rand(0, 10) > 1; }
}
```

### Exemplo 3: Geração de cópia de segurança

```php
<?php

namespace App\Controllers\Processos;

use Ragnos\Controllers\RProcessController;

class Backupsystem extends RProcessController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
    }

    public function start()
    {
        processStart('Gerando o backup do sistema');

        $steps = [
            'Compactando imagens...',
            'Exportando o banco de dados...',
            'Gerando arquivos de log...',
            'Empacotando o ZIP final...'
        ];

        $totalSteps = count($steps);

        foreach ($steps as $index => $stepName) {
            setProgressText($stepName);

            // Simular uma tarefa longa
            sleep(2);

            setProgressOf($index + 1, $totalSteps);
        }

        endProcess(['file' => 'backup_2023.zip']);
    }
}
```
