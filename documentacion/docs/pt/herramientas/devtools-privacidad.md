# Política de privacidade do Ragnos DevTools

Vigente desde 30 de dezembro de 2026.

O [Ragnos DevTools](devtools.md) é uma extensão para Chrome e Microsoft Edge que ajuda a desenvolver aplicações feitas com o Ragnos. **Ela não coleta dados, não os envia aos seus autores nem a terceiros, não os vende e não usa ferramentas de análise nem publicidade.**

## Quais informações ela trata

Tudo acontece no seu computador, e só enquanto o DevTools está aberto sobre uma página:

| Informação | Para quê | Onde fica |
|---|---|---|
| Requisições da página que você inspeciona: endereço, valores enviados, status, tempos e mensagens de erro | Mostrar o que cada requisição fez | Na memória do DevTools. Perde-se ao fechá-lo |
| Descrição dos módulos (`/api/openapi.json`) e, se você acrescentou o arquivo auxiliar, consultas SQL, permissões e regras dos campos | Mostrá-los no painel | Na memória do DevTools. Perde-se ao fechá-lo |
| Endereço base que você corrige à mão | Lembrá-lo na próxima vez | No armazenamento local da extensão, até que você a desinstale ou clique em **Detectar** |

A extensão oculta as senhas, os tokens e os cookies que reconhece antes de guardar a requisição na memória.

O arquivo auxiliar é opcional, quem o instala é você no seu projeto e ele só funciona em desenvolvimento. Guarda suas anotações no seu servidor, no máximo por uma hora.

## Quando saem informações da extensão

Só quando você pede:

- **Copiar para a IA** põe um texto na área de transferência. A extensão não o envia a nenhum assistente: você decide onde colá-lo.
- **Enviar ao PyroStudio** entrega essa consulta SQL ao PyroStudio, um programa instalado no seu computador, pelas mensagens nativas do navegador. Não passa pela internet.
- As consultas à sua aplicação são feitas pela página que você tem aberta, e vão para o próprio servidor dela.

## Permissões

A única permissão é `nativeMessaging`, para **Enviar ao PyroStudio**. A extensão não pede acesso a nenhum site e não executa código remoto.

## Uso limitado

O uso das informações recebidas das APIs do Google cumpre a [política de dados do usuário da Chrome Web Store](https://developer.chrome.com/docs/webstore/program-policies/policies), inclusive os requisitos de uso limitado.

## Contato e mudanças

O código é público. Para dúvidas sobre privacidade, abra uma *issue* em [github.com/cgarciagl/ragnos-devtools](https://github.com/cgarciagl/ragnos-devtools/issues). Se esta política mudar, a data acima é atualizada.
