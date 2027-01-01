# Ragnos DevTools: a extensão para Chrome

O [**Ragnos DevTools**](https://github.com/cgarciagl/ragnos-devtools) acrescenta um painel **Ragnos** às ferramentas de desenvolvimento do Chrome (F12). Com a sua aplicação aberta, ele responde às perguntas de todos os dias: o que a página enviou, por que não salvou, por que um usuário não vê um módulo, quais consultas SQL foram executadas e onde um campo é declarado.

![Aba Requisições: uma gravação que não passou na validação, com o campo, a mensagem e o que foi enviado](img/devtools-requests.jpg)

Ele tem três partes:

| Parte | Para que serve | Precisa do [arquivo auxiliar](#ayudante) |
|---|---|---|
| Aba [**Requisições**](#peticiones) | Ver o que cada requisição fez e o que falhou | Só para o SQL, as permissões e as linhas do seu código |
| Aba [**Módulos**](#modulos) | Listar os módulos e seus campos, e conferir quais páginas o seu usuário abre | Não |
| Ficha **Ragnos** do painel [**Elementos**](#campo) | Saber qual campo do dataset é o que você escolheu na página | Para as regras e a linha do seu código |

## Instalação

1. Abra o [Ragnos DevTools na Chrome Web Store](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga) e clique em **Usar no Chrome**.
2. Abra a sua aplicação, aperte F12 e escolha a aba **Ragnos**. Se você não a vê, ela está no menu **»**. Se as ferramentas já estavam abertas, feche-as e abra-as de novo.

O Chrome a atualiza sozinho. Se antes você a carregou a partir de uma pasta, remova essa cópia em `chrome://extensions` antes de instalar a da loja.

No Microsoft Edge ela se instala nessa mesma página: clique antes em **Permitir extensões de outras lojas** no aviso que o navegador mostra.

## Requisições { #peticiones }

Enquanto o DevTools está aberto, o painel anota as requisições da sua aplicação com o nome que elas têm no Ragnos: “Clientes · Salvar” em vez de `formProcess`. As que falharam levam um ✗, e a aba mostra quantas são. Escolha uma para ver:

- **O que aconteceu.** Os campos que não passaram na validação com sua mensagem, ou o erro 500 com o arquivo e a linha.
- **Por que não vejo?** O grupo do usuário, quais ações `setPermissions()` lhe permite, quais grupos `checkUserInGroup()` exige, se `_filters()` pode ocultar registros e se há uma busca ou um filtro ativo.
- **Enviado.** Os valores do formulário. As senhas, os tokens e os cookies aparecem como •••.
- **Consultas SQL.** As que o Ragnos fez, com seu tempo. As que leem a estrutura das tabelas vão à parte, recolhidas.

![Um 403 explicado: o usuário não está no grupo que a página exige, Administrador](img/devtools-access.jpg)

### Copiar para a IA

O botão **Copiar para a IA** prepara um resumo da requisição para colá-lo em um assistente: o que foi pedido, o que falhou, as regras dos campos, as permissões e as consultas. No lugar dos dados leva `?`, por isso serve para pedir ajuda sem compartilhar informações dos seus clientes.

Se o problema depende de um valor, marque **Incluir dados ao copiar**. As senhas, os tokens e os cookies continuam ocultos.

!!! note "Revise antes de colar"

    As mensagens que o seu próprio código escreve, por exemplo em um hook, podem citar dados com palavras que a extensão não reconhece. Dê uma lida no texto antes de compartilhá-lo.

### Enviar ao PyroStudio

Cada consulta tem um botão **Enviar ao PyroStudio**, que a abre em uma aba do [PyroStudio](pyrostudio.md) com suas quebras de linha e comentários. O PyroStudio se abre se estava fechado e nunca executa a consulta por conta própria: você a revisa e decide.

É preciso ter o PyroStudio 2.0 ou posterior, com **Configurações > Editor SQL > Receber consultas do navegador** ativado. Não são enviadas as consultas cortadas nem as que têm valores ocultos, porque já não são a consulta original.

## Arquivo auxiliar { #ayudante }

As consultas SQL, as permissões e as linhas do seu código não viajam nas respostas do Ragnos. Para que a extensão as mostre, acrescente um arquivo ao seu projeto:

1. Baixe [`RagnosDevtools.php`](https://github.com/cgarciagl/ragnos-devtools/blob/main/helper/RagnosDevtools.php) do repositório da extensão (botão **Download raw file**) e copie-o para `app/Config/`.
2. No final de `app/Config/Events.php` acrescente:

    ```php
    if (ENVIRONMENT === 'development') {
        require_once __DIR__ . '/RagnosDevtools.php';
    }
    ```

3. Recarregue a sua aplicação com o DevTools aberto.

Funciona com MySQL, MariaDB, PostgreSQL, SQLite, Oracle, Firebird e SQL Server, e também com o [CodeIgniter Shield](../avanzado/autenticacion_integrada.md). Acrescenta cerca de um milissegundo a cada requisição.

Ele é feito para não revelar nada fora do seu computador:

- Não faz nada em produção, mesmo que você se esqueça de removê-lo, nem para visitantes da internet, mesmo que o servidor tenha ficado em `development`.
- Cada anotação só pode ser lida pela sessão que a criou. As demais recebem um 404.
- Não guarda o que foi enviado nos formulários. Nas consultas que mencionam senhas, tokens ou outros segredos, todos os valores aparecem como `?`.
- Guarda no máximo 100 anotações, durante uma hora, em `writable/ragnos-devtools/`.

## O campo escolhido { #campo }

No painel **Elementos** do DevTools escolha um campo de um formulário e abra a ficha **Ragnos**, ao lado de *Styles* (se você não a vê, ela está no menu **»**). Mostra o nome do campo, seu tipo, suas regras, o último erro que teve ao salvar e a linha do controlador em que é declarado.

![Ficha Ragnos com o tipo, as regras e a linha em que o campo Descrição é declarado](img/devtools-field.jpg)

## Módulos { #modulos }

![Aba Módulos, com os módulos da demo e os campos de Linhas](img/devtools-panel.jpg)

| Controle | O que faz |
|---|---|
| **URL base** | É preenchida sozinha com o endereço da aba aberta, inclusive quando a aplicação está em uma subpasta. Se você a corrige à mão, ela é lembrada para essa aplicação. |
| **Detectar** | Volta a usar a URL da aba e esquece a correção. |
| **Explorar** | Lê os módulos e seus campos: nome, rótulo, tipo, se é obrigatório, se é somente leitura e suas opções. |
| **Filtrar** | Busca por módulo, rota, campo ou rótulo. |
| **Verificar páginas** | Pede cada módulo com a sua sessão e mostra o resultado: `200`, *sem permissão*, *pede login* ou o código de erro. |
| **Documentação da API** | Abre o Swagger UI (`/api/docs`). |

**Verificar páginas** serve para revisar as [permissões por grupo](../datasets/datasets.md): entre com um usuário de cada grupo e veja quais módulos ele pode abrir.

A marca *somente leitura* ao lado de um módulo significa que ele não permite criar nem modificar registros.

## De onde saem os módulos

O painel lê `/api/openapi.json`, a [descrição OpenAPI](../avanzado/guia_modo_api.md#documentacao-openapi) que o Ragnos gera. Por isso só aparecem os controladores registrados em `$Ragnos_openapi_controllers`, em `app/Config/RagnosConfig.php`. Se falta um módulo, acrescente-o ali.

Em desenvolvimento essa descrição é pública. Em produção é preciso ter uma sessão do grupo administrador, a menos que você ative `$Ragnos_openapi_public`.

## Permissões e privacidade

- A extensão não pede permissão sobre nenhum site. Quem faz as consultas é a própria página aberta, com a sessão que você já tem nela, por isso ela só pode explorar o site dessa aba.
- A única permissão que declara é *comunicar-se com aplicativos nativos*, para **Enviar ao PyroStudio**. Só é usada ao clicar nesse botão.
- A aba **Requisições** lê o que o DevTools já registrou. A extensão só consulta por conta própria quando você clica em um botão ou abre o detalhe de uma requisição ou de um campo, e sempre para ler: não cria, modifica nem exclui registros.
- O que foi anotado fica na memória do DevTools e se perde ao fechá-lo. Ela não envia dados a terceiros. Está tudo na [política de privacidade](devtools-privacidad.md).

## Idioma

O painel está em espanhol, inglês e português, e usa o idioma do Chrome; em qualquer outro idioma aparece em inglês. Os nomes dos módulos e os rótulos saem da sua aplicação, no idioma que ela usar.

## Se algo não funciona

| Mensagem | O que conferir |
|---|---|
| *Não é possível ler esta aba* | A aba não tem uma página web aberta (por exemplo, `chrome://extensions`). Abra a sua aplicação e clique em **Detectar**. |
| *…/api/openapi.json não foi encontrado* | A URL base não é a da aplicação, ou faltam em `app/Config/Routes.php` as rotas do grupo `api`. |
| *A aplicação não mostra a descrição da sua API* | Em produção, faça login como administrador. Também pode estar desativada com `$Ragnos_openapi_enabled`. |
| *As consultas e as permissões desta requisição não estão mais disponíveis* | Passou mais de uma hora, ou você encerrou a sessão com que ela foi feita. Repita a ação. |
| *Para ver também as consultas SQL…, adicione o arquivo auxiliar*, e você já o adicionou | Confira se `CI_ENVIRONMENT` é `development` e se você abre a aplicação pelo endereço local. |
| *Abra o PyroStudio e ative…* | O PyroStudio não está instalado, é anterior à 2.0 ou falta ativar **Receber consultas do navegador**. |
| *O PyroStudio ainda não autoriza esta extensão* | Atualize o PyroStudio. |
| *Só é possível explorar o site da aba aberta* | Você digitou a URL de outro site. Abra-o primeiro na aba. |
