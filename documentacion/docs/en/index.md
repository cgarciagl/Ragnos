# Ragnos Framework

![Image](https://github.com/cgarciagl/Ragnos/blob/main/public/img/logo.webp?raw=true){ width="300" }

Ragnos is a modern and lightweight framework for web application development. Its goal is to provide a solid and flexible foundation for building scalable and high-performance applications. It is based on **CodeIgniter 4**, ensuring a robust and time-tested core. Its interface uses **Vanilla JavaScript**, **DataTables 3**, and **AdminLTE** to offer a complete and efficient development experience.

!!! tip "Recommended Prerequisites"

    Although Ragnos greatly simplifies development, it is **highly recommended** to familiarize yourself with **[CodeIgniter 4](https://codeigniter.com/user_guide/index.html)** and have basic knowledge of **SQL** before starting. This will allow you to make the most of the framework's flexibility and better understand what happens "under the hood".

!!! success "Ragnos 2.0"

    PostgreSQL, SQLite, Oracle, Firebird and SQL Server, Excel import, bulk actions, per-group permissions, two-step verification, declarative dashboards and an MCP server for AI assistants. All of it in [What's new in 2.0](fundamentos/novedades.md).

## Features

- **Lightweight and fast**: Designed to be efficient and minimize resource usage.
- **Modular**: Modular structure allowing components to be added or removed as needed.
- **Scalable**: Ideal for both small and large projects, with the capacity to grow according to needs.
- **Easy to use**: Clear syntax and comprehensive documentation to facilitate development.
- **Based on CodeIgniter 4**: Leverages the advantages of a modern PHP framework, with support for namespaces, controllers, models, and views.
- **Vanilla JavaScript**: Handles DOM manipulation, asynchronous requests, and events.
- **DataTables 3 Usage**: Creates dynamic tables with global and per-field search, pagination, sorting, and single-row selection.
- **AdminLTE Design**: Provides a modern and responsive user interface, ideal for admin panels and web applications.

!!! check "Frontend Flexibility"

    Its frontend core uses standard browser APIs and can coexist with reactive libraries such as **Alpine.js**, **Vue.js**, or **React**. You can also build fully custom interfaces by consuming data through Ragnos's **API Mode**.

## Functionalities and Benefits

1. **Rapid Development**: Thanks to its CodeIgniter 4-based structure, Ragnos allows developers to focus on business logic without worrying about complex configurations.
2. **Modern Interface**: AdminLTE offers an attractive and responsive design, ensuring applications look good on any device.
3. **Efficient Data Management**: DataTables facilitates the visualization and manipulation of large datasets interactively.
4. **Flexibility**: Its modular architecture allows customizing the framework according to the specific needs of the project.
5. **Community and Support**: Being based on widely used technologies such as CodeIgniter, Bootstrap, and standard JavaScript, developers have access to a vast amount of resources and online support.

## Documentation Organization

This documentation is divided into five main sections to facilitate your learning:

**🔰 Fundamentals**
Everything you need to get started. Start with [Installation](fundamentos/instalacion.md), review [Configuration](fundamentos/configuracion.md), and create your first module in [Getting Started](fundamentos/primeros_pasos.md).

**💾 Datasets and Models**
The core of Ragnos. Learn to declare [Datasets](datasets/datasets.md), define [Fields](datasets/campos.md), and handle [Master-Detail](datasets/maestro-detalle.md) relationships.

**🚀 Advanced Features**
For intermediate users. Dive into [API Mode](avanzado/guia_modo_api.md), [Hooks](avanzado/hooks.md) system, and [Production Deployment](avanzado/despliegue.md).

**🎨 Frontend and UI**
Interface customization. Learn to modify [Menus or Themes](frontend/personalizacion_ui.md) and generate [Reports](frontend/reportes_simples.md).

**🔥 Tools**
[PyroStudio](herramientas/pyrostudio.md), the desktop database client by the author of Ragnos: generate your datasets with a right click, load the scripts, manage the production database through an HTTP tunnel and protect your data with its Safe Mode.

[Ragnos DevTools](herramientas/devtools.md), the Chrome extension that explains each request of your application: what failed, which permissions applied and which SQL queries ran. It installs for free from the [Chrome Web Store](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga).

!!! info "Live Demo"

    To see Ragnos in action with the **Classicmodels** sample database, visit the [Demo Database](fundamentos/demo_database.md) section where you will find access credentials and a detailed explanation of the data.
