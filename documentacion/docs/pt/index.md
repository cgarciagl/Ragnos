# Ragnos Framework

![Image](https://github.com/cgarciagl/Ragnos/blob/main/public/img/logo.webp?raw=true){ width="300" }

O Ragnos é um framework moderno e leve para o desenvolvimento de aplicações web. Seu objetivo é oferecer uma base sólida e flexível para construir aplicações escaláveis e de alto desempenho. Ele se baseia no **CodeIgniter 4**, o que garante um núcleo robusto e comprovado pelo tempo. Sua interface usa **JavaScript nativo**, **DataTables 3** e **AdminLTE** para oferecer uma experiência de desenvolvimento completa e eficiente.

!!! tip "Pré-requisitos recomendados"

    Embora o Ragnos facilite muito o desenvolvimento, **é muito recomendável** se familiarizar com o **[CodeIgniter 4](https://codeigniter.com/user_guide/index.html)** e ter conhecimentos básicos de **SQL** antes de começar. Assim você aproveita ao máximo a flexibilidade do framework e entende melhor o que acontece "por baixo do capô".

!!! success "Ragnos 2.0"

    PostgreSQL, SQLite, Oracle, Firebird e SQL Server, importação a partir do Excel, ações em massa, permissões por grupo, verificação em duas etapas, dashboards declarativos e um servidor MCP para assistentes de IA. Tudo em [Novidades da 2.0](fundamentos/novedades.md).

## Características

- **Leve e rápido**: Projetado para ser eficiente e minimizar o uso de recursos.
- **Modular**: Estrutura modular que permite adicionar ou remover componentes conforme a necessidade.
- **Escalável**: Ideal para projetos pequenos e grandes, com capacidade de crescer conforme as necessidades.
- **Fácil de usar**: Sintaxe clara e documentação completa para facilitar o desenvolvimento.
- **Baseado no CodeIgniter 4**: Aproveita as vantagens de um framework PHP moderno, com suporte a namespaces, controladores, modelos e views.
- **JavaScript nativo**: Manipula o DOM, faz requisições assíncronas e gerencia eventos.
- **Uso do DataTables 3**: Permite criar tabelas dinâmicas com busca global e por campo, paginação, ordenação e seleção individual.
- **Design com AdminLTE**: Oferece uma interface moderna e responsiva, ideal para painéis de administração e aplicações web.

!!! check "Flexibilidade no frontend"

    Seu núcleo de frontend usa APIs padrão do navegador e pode conviver com bibliotecas reativas como **Alpine.js**, **Vue.js** ou **React**. Você também pode construir interfaces totalmente personalizadas consumindo os dados pelo **Modo API** do Ragnos.

## Funcionalidades e benefícios

1. **Desenvolvimento rápido**: Graças à estrutura baseada no CodeIgniter 4, o Ragnos permite que os desenvolvedores se concentrem na lógica de negócio sem se preocupar com configurações complexas.
2. **Interface moderna**: O AdminLTE oferece um design atraente e responsivo, para que as aplicações fiquem bem em qualquer dispositivo.
3. **Gestão de dados eficiente**: O DataTables facilita a visualização e a manipulação de grandes conjuntos de dados de forma interativa.
4. **Flexibilidade**: Sua arquitetura modular permite personalizar o framework conforme as necessidades específicas do projeto.
5. **Comunidade e suporte**: Por se basear em tecnologias amplamente usadas, como CodeIgniter, Bootstrap e JavaScript padrão, os desenvolvedores têm acesso a uma grande quantidade de recursos e suporte on-line.

## Organização da documentação

Esta documentação está dividida em cinco seções principais para facilitar o seu aprendizado:

**🔰 Fundamentos**
Tudo o que é necessário para começar. Comece pela [Instalação](fundamentos/instalacion.md), revise a [Configuração](fundamentos/configuracion.md) e crie seu primeiro módulo em [Primeiros passos](fundamentos/primeros_pasos.md).

**💾 Datasets e modelos**
O núcleo do Ragnos. Aprenda a declarar [Datasets](datasets/datasets.md), definir [Campos](datasets/campos.md) e trabalhar com relações [Mestre-detalhe](datasets/maestro-detalle.md).

**🚀 Funcionalidades avançadas**
Para usuários intermediários. Aprofunde-se no [Modo API](avanzado/guia_modo_api.md), no sistema de [Hooks](avanzado/hooks.md) e na [Implantação em produção](avanzado/despliegue.md).

**🎨 Frontend e UI**
Personalização da interface. Aprenda a modificar [Menus ou temas](frontend/personalizacion_ui.md) e a gerar [Relatórios](frontend/reportes_simples.md).

**🔥 Ferramentas**
[PyroStudio](herramientas/pyrostudio.md), o cliente de bancos de dados para desktop do mesmo autor do Ragnos: gera seus datasets com um clique direito, carrega os scripts, administra o banco de produção por um túnel HTTP e protege seus dados com o Modo Seguro.

[Ragnos DevTools](herramientas/devtools.md), a extensão para Chrome que explica cada requisição da sua aplicação: o que falhou, quais permissões foram aplicadas e quais consultas SQL foram executadas. A instalação é gratuita pela [Chrome Web Store](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga).

!!! info "Demo ao vivo"

    Para ver o Ragnos em ação com o banco de dados de exemplo **Classicmodels**, visite a seção [Banco de dados demo](fundamentos/base_de_datos_demo.md), onde você encontra credenciais de acesso e uma explicação detalhada dos dados.
