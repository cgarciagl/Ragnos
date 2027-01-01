# Novidades do Ragnos 2.0

O Ragnos 2.0 é a maior versão até agora e é publicado junto com o **PyroStudio 2.0**. Inclui tudo o que havia sido preparado para a 1.2, que não foi publicada separadamente. Se você vem da 1.1, o guia [Atualizar o Ragnos](actualizacion.md#da-11-para-a-20) diz o que copiar para o seu projeto.

## Bancos de dados

| Novidade | O que oferece | Onde ler mais |
|---|---|---|
| **PostgreSQL** | O Ragnos funciona igual sobre PostgreSQL 15 ou posterior, com scripts de instalação e demo próprios. | [PostgreSQL](../avanzado/postgresql.md) |
| **SQLite** | Um banco em um único arquivo, sem servidor: `php spark ragnos:sqlite` o cria com dados de exemplo. | [SQLite](../avanzado/sqlite.md) |
| **Oracle** | O Ragnos funciona sobre Oracle 19c ou posterior, também sobre esquemas existentes (tabelas de outro esquema, sequências, triggers): `php spark ragnos:oracle` cria as tabelas e a demo. | [Oracle](../avanzado/oracle.md) |
| **Firebird** | O Ragnos funciona sobre Firebird 4.0 ou posterior (driver próprio sobre `pdo_firebird`), também sobre bancos existentes em MAIÚSCULAS com generator + trigger: `php spark ragnos:firebird` cria as tabelas e a demo. | [Firebird](../avanzado/firebird.md) |
| **SQL Server** | O Ragnos funciona sobre Microsoft SQL Server 2017 ou posterior (`Ragnos\Database\SQLSRV` sobre `sqlsrv`), também sobre bancos existentes com esquemas próprios, `IDENTITY` e `BIT`: `php spark ragnos:sqlserver` cria as tabelas e a demo. | [SQL Server](../avanzado/sqlserver.md) |
| **Espanhol, inglês e português** | A interface, a demo e os comandos seguem `app.defaultLocale`; com `ragnosconfig.locale = pt_BR` os valores monetários são lidos com vírgula decimal. | [Configuração](configuracion.md#idioma-da-interface) |
| **Acessibilidade e celular** | Os registros são escolhidos e abertos só com o teclado, os controles têm nome para leitores de tela e as telas cabem em um celular. | [Acessibilidade](../frontend/accesibilidad.md) |
| **`ragnos:doctor`** | Revisa o PHP, o `.env`, a conexão, as tabelas, as migrações e a senha de exemplo, e diz como resolver cada problema. | [Instalação](instalacion.md#se-algo-falhar) |

## Desenvolvimento mais rápido

| Novidade | O que oferece | Onde ler mais |
|---|---|---|
| **Gerador com relações** | `ragnos:make` converte as chaves estrangeiras em `addSearch`, os `TINYINT(1)` em switches e, com `--menu`, adiciona a opção ao menu. | [Gerador CLI](plantilla.md) |
| **Menu declarativo** | O menu lateral é montado a partir de `app/Config/RagnosMenu.php`, sem mexer em código. | [Personalização da UI](../frontend/personalizacion_ui.md) |
| **`--from-spec`** | Gera um dataset a partir de uma spec JSON; é o que o PyroStudio 2.0 usa para criar datasets com um clique direito. | [Gerador CLI](plantilla.md), [PyroStudio](../herramientas/pyrostudio.md) |
| **Campo `multiselect`** | Várias opções de uma lista fixa em um único campo. | [Campos](../datasets/campos.md) |

## Trabalho com muitos registros

| Novidade | O que oferece | Onde ler mais |
|---|---|---|
| **Importar CSV ou Excel** | `setCanImport()` adiciona um botão para enviar um arquivo, revisar as colunas e salvar tudo ou nada, com as validações e os hooks do dataset. Seis modos, os mesmos do PyroStudio: adicionar, atualizar, adicionar ou atualizar, adicionar sem atualizar, excluir e copiar. | [Datasets](../datasets/datasets.md#importar-de-csv-ou-excel) |
| **Ações em massa** | `setBulkActions()` e `addBulkAction()` permitem selecionar linhas e excluí-las, exportá-las ou aplicar a elas uma ação própria. | [Datasets](../datasets/datasets.md#acoes-em-massa) |
| **Aviso de conflito** | Se duas pessoas alteram o mesmo campo de um registro, a segunda vê os dois valores e decide, em vez de apagar sem saber a alteração da primeira. | [Datasets](../datasets/datasets.md#duas-pessoas-no-mesmo-registro) |
| **Filtros da grade** | Um botão para combinar condições por campo e salvá-las como filtros pessoais, aplicados com um clique. | [Datasets](../datasets/datasets.md#filtros-da-grade) |
| **Grupos de campos** | `setFieldGroups()` distribui um formulário longo em abas ou seções com título. | [Campos](../datasets/campos.md#grupos-de-campos-setfieldgroups) |
| **Mestre-detalhe renovado** | Vários detalhes por mestre (uma aba cada um), detalhes aninhados até três níveis (`setMaxDetailDepth()`), formulários de detalhe e buscas em um painel lateral com caminho de volta ao mestre, e o rodapé do formulário como primeira aba *Resumo* (`setFooterTab()`). | [Mestre-detalhe](../datasets/maestro-detalle.md#detalhes-aninhados-e-protecao-contra-ciclos) |
| **Dashboards declarativos** | `RDashboardController` monta um dashboard com indicadores, gráficos e tabelas a partir de consultas, sem escrever HTML nem JavaScript. | [Dashboards](../frontend/tableros.md) |
| **Tabelas grandes** | As listagens, as buscas e a importação foram medidas com um milhão de registros e o que estava lento foi corrigido; o relatório avançado tem um limite de linhas configurável (`setReportLimit()`). | [Desempenho](../avanzado/rendimiento.md) |
| **Muitas pessoas ao mesmo tempo** | Foi medido com até 200 pessoas simuladas e os choques foram corrigidos: inclusões com o mesmo número sequencial, itens simultâneos de um pedido, relatórios lentos que travavam as outras abas e consultas em cache que todos repetiam ao expirar (`releaseSession()` para os seus próprios relatórios). | [Desempenho](../avanzado/rendimiento.md#muitas-pessoas-ao-mesmo-tempo) |

## Segurança

| Novidade | O que oferece | Onde ler mais |
|---|---|---|
| **Permissões por grupo e ação** | `setPermissions()` decide qual grupo pode ver, criar, editar, excluir, importar ou exportar em cada dataset, também no modo API, e o administrador pode ajustar isso por grupo na tela de grupos, também com Shield. | [Datasets](../datasets/datasets.md#permissoes-por-grupo-e-acao) |
| **Explorador de auditoria** | Administração > Auditoria: quem alterou o quê e quando, com filtros e o antes/depois de cada campo; um ícone discreto em cada ficha abre o seu histórico. Os registros excluídos podem ser [restaurados](../avanzado/auditlog.md#restaurar-um-registro-excluido) com um botão. | [Auditoria](../avanzado/auditlog.md#explorador-de-auditoria) |
| **Cor da interface** | `$Ragnos_theme_color` pinta a tela de entrada, os botões, os links e as abas com a cor da sua marca, também no tema escuro. | [Configuração](configuracion.md#cor-da-interface) |
| **Campos fora do relatório** | `'report' => false` em `addField()` remove um campo dos filtros, dos agrupamentos e das colunas do relatório avançado. | [Relatórios](../avanzado/reportes_automaticos.md#quais-campos-aparecem-como-filtro) |
| **Verificação em duas etapas** | Códigos TOTP com qualquer app autenticador, códigos de backup, obrigatória por grupo e bloqueio após 5 tentativas com falha. | [Autenticação](../avanzado/autenticacion_integrada.md#verificacao-em-duas-etapas-totp) |
| **Limite de tentativas de senha** | O login web e o da API ficam bloqueados por 15 minutos após 5 falhas, sem que ninguém consiga deixar o dono da conta de fora a partir de outra rede. | [Autenticação](../avanzado/autenticacion_integrada.md#limite-de-tentativas-de-senha) |
| **Arquivos internos protegidos** | Um `.htaccess` na raiz impede baixar o `.env` se o Apache apontar para o projeto, e `ragnos:doctor` comprova isso por HTTP. | [Configuração](configuracion.md#pasta-publica-public) |
| **CSRF e cabeçalhos seguros** | Ativos por padrão nos projetos novos. | [Configuração](configuracion.md#seguranca-csrf-e-cabecalhos-seguros) |

## Inteligência artificial

| Novidade | O que oferece | Onde ler mais |
|---|---|---|
| **Kit para assistentes de IA** | Cada projeto traz `AGENTS.md` e um guia do Ragnos que Claude Code, Cursor, Copilot e outros leem sozinhos, para gerar código que segue as regras do framework. | [Assistentes de IA](../herramientas/asistentes_ia.md) |
| **Chat com IA integrado** | Seus usuários perguntam sobre seus dados dentro da aplicação, cada um com as suas permissões. Somente consulta e desligado de fábrica; com Claude, Gemini, OpenAI ou um modelo na sua rede. | [Chat](../herramientas/chat.md) |
| **Servidor MCP** | `php spark ragnos:mcp` permite que um assistente consulte (e, se você autorizar, modifique) seus datasets com as permissões de um usuário. | [Servidor MCP](../herramientas/mcp.md) |
