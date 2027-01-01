# 🚀 Ragnos Framework

<div align="center">

![Image](https://github.com/cgarciagl/Ragnos/blob/main/public/img/logo.webp?raw=true)

**⚡ The Declarative PHP Framework for Modern Development**

**Build secure, enterprise-grade applications in record time** using **Configuration over Programming** and **AI Vibecoding**.

> Stop writing repetitive code. Ragnos automatically generates APIs, UIs, and complex validations from your data models.

---

## 📚 Official Manual Available Now!

**Learn Ragnos from zero to pro** with our comprehensive guides:

[![English Version](https://img.shields.io/badge/🇬🇧_Get_the_Book-Ragnos_From_Zero_to_Pro-blue?style=for-the-badge&logo=leanpub)](https://leanpub.com/ragnosfromzerotopro)
[![Versión en Español](https://img.shields.io/badge/🇪🇸_Lee_el_Libro-Ragnos_de_Cero_a_Pro-green?style=for-the-badge&logo=leanpub)](https://leanpub.com/ragnosdeceroapro)

</div>

---

## 💡 What is Ragnos?

**Ragnos** is a modern, lightweight PHP framework that revolutionizes web application development through declarative programming. Built on the solid foundation of **CodeIgniter 4**, it integrates **Vanilla JavaScript**, **DataTables 3**, and **AdminLTE 4** to deliver a complete, efficient development experience.

### Core Philosophy

Instead of writing boilerplate code, you define your data structure and business rules once—Ragnos handles the rest. Controllers, views, APIs, validations, and UI components are generated automatically.

## ✨ Key Features

| Feature                         | Benefit                                                                                       |
| ------------------------------- | --------------------------------------------------------------------------------------------- |
| **💾 Declarative Datasets**     | Define data structure once, get a fully functional CRUD module with APIs automatically        |
| **🔌 Hybrid Core (HTML + API)** | Your admin panel automatically serves as a secure RESTful API for mobile and modern frontends |
| **🛡️ Enterprise Security**      | Per-group permissions, audit log, two-step login, and CSRF, XSS and SQL injection protection  |
| **⚡ Zero Configuration**       | Works instantly with smart defaults; customize only what you need                             |
| **📊 Advanced Data Tables**     | Built-in search, filtering, pagination, and sorting with DataTables integration               |
| **🎨 Beautiful UI**             | AdminLTE 4 provides a modern, fully responsive interface ready for production                 |
| **🚀 Native REST API**          | Expose your data to mobile apps and SPAs with integrated token-based security                 |
| **📱 Responsive Design**        | Mobile-first approach ensuring perfect display on all devices                                 |

## 🏗️ Built on Proven Technology

**Ragnos leverages industry-standard technologies:**

- **CodeIgniter 4** — Ultra-lightweight PHP framework with minimal learning curve
- **AdminLTE 4** — Modern dashboard UI built on Bootstrap 5, fully customizable and responsive
- **Vanilla JavaScript & DataTables 3** — Robust client-side data manipulation without jQuery or build complexity
- **Bootstrap** — Responsive design framework for consistent, professional appearance
- **MariaDB/MySQL, PostgreSQL, SQLite, Oracle, Firebird or SQL Server** — The same code runs on all six engines

## 🚀 Quick Start

### 1. Choose your path

| | **SQLite** (no server) | **MySQL / MariaDB** | **PostgreSQL 15+** |
| :-- | :-- | :-- | :-- |
| PHP extension | `sqlite3` | `mysqli` | `pgsql` |
| **Standalone ZIP** | Database with the demo **already included** | Create the database, import 2 scripts | Create user + database, import 2 scripts |
| **Composer** | `php spark ragnos:sqlite --demo` | Create the database, import 2 scripts | Create user + database, import 2 scripts |
| Best for | Learning, demos, small systems | Most projects; the book's examples | Teams already on PostgreSQL |

> 🔶 **Oracle 19c+** also works: it needs the `oci8` extension with Oracle Instant Client, and `php spark ragnos:oracle --demo` creates the tables ([Oracle guide](https://ragnos.build/docs/en/avanzado/oracle/)).
>
> 🔥 **Firebird 4.0+** also works: it needs the `pdo_firebird` extension (`php-interbase` on Linux, `fbclient.dll` on Windows), a `UTF8` database, and `php spark ragnos:firebird --demo` creates the tables ([Firebird guide](https://ragnos.build/docs/en/avanzado/firebird/)).
>
> 🟦 **SQL Server 2017+** also works: it needs the `sqlsrv` extension with Microsoft ODBC Driver 17/18, and `php spark ragnos:sqlserver --demo` creates the tables ([SQL Server guide](https://ragnos.build/docs/en/avanzado/sqlserver/)).

> 🟢 **First time?** Use **ZIP + SQLite**: nothing to install besides PHP 8.2+, and the demo is ready to go.

### 2. Get the code

- **Standalone ZIP (no Composer or Git needed)**: download **[ragnos.zip](https://github.com/cgarciagl/Ragnos/releases/download/latest/ragnos.zip)** and unzip it **inside** your project folder (e.g. `C:\laragon\www\my-project`). It includes CodeIgniter 4, every dependency in `vendor/`, the SQL scripts and a ready SQLite database (`writable/ragnos.db`). *Don't use GitHub's "Code → Download ZIP" button: it has no `vendor/`.*
- **Composer**:
  ```bash
  composer create-project --no-dev cgarciagl/ragnos my-project
  cd my-project
  ```
  *(Omit `--no-dev` if you plan to write and run unit tests with PHPUnit.)*

### 3. Configure `.env`

With the ZIP, copy the template: `cp .env.example .env` (Windows: `copy .env.example .env`). Composer already created it. Then edit two things:

1. **`app.baseURL`**: the exact address you'll type in the browser, ending in `/`:
   - Laragon / XAMPP / Apache: `http://localhost/my-project/public/`
   - `php spark serve`: `http://localhost:8080/`
2. **Database**: `.env.example` has six blocks (MySQL active; PostgreSQL, SQLite, Oracle, Firebird and SQL Server commented out). Leave **only one** active: for another engine, put `#` in front of the 7 MySQL lines and remove the `#` from your engine's lines.

Never commit `.env`.

### 4. Prepare the database (only your engine)

- **SQLite**: with the ZIP, nothing to do. With Composer: `php spark ragnos:sqlite --demo`.
- **MySQL / MariaDB**:
  ```bash
  mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
  mysql -u root -p ragnos < sampledatabase/ragnos_base.sql
  mysql -u root -p ragnos < sampledatabase/demo_classicmodels.sql   # optional demo
  ```
  On Ubuntu/Debian, MySQL's `root` can't sign in from PHP: create a `ragnos` user ([guide](https://ragnos.build/docs/en/fundamentos/instalacion/)).
- **PostgreSQL**: create the role and database (`CREATE ROLE ragnos LOGIN PASSWORD '...'; CREATE DATABASE ragnos OWNER ragnos;`), set `DBDriver = Postgre` and `charset = utf8`, then:
  ```bash
  psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
  psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/demo_classicmodels.sql   # optional demo
  ```
- **Oracle**: install Oracle Instant Client and the `oci8` extension, set `DBDriver = Ragnos\Database\OCI8` and `hostname = server:1521/service`, then `php spark ragnos:oracle --demo` ([Oracle guide](https://ragnos.build/docs/en/avanzado/oracle/)).
- **Firebird**: install `pdo_firebird` (`php-interbase` / `fbclient.dll`), create a `UTF8` `.fdb` database, set `DBDriver = Ragnos\Database\Firebird`, then `php spark ragnos:firebird --demo` ([Firebird guide](https://ragnos.build/docs/en/avanzado/firebird/)).
- **SQL Server**: install Microsoft ODBC Driver 17/18 and the `sqlsrv` extension, set `DBDriver = Ragnos\Database\SQLSRV`, then `php spark ragnos:sqlserver --demo` ([SQL Server guide](https://ragnos.build/docs/en/avanzado/sqlserver/)).

> 💡 Prefer a GUI? Try **[PyroStudio](https://github.com/cgarciagl/PyroStudio)**, the native MariaDB/MySQL/SQLite/PostgreSQL/Oracle/Firebird/SQL Server client by the author of Ragnos: right-click the database → *Backup / Restore* → *Restore into Existing DB*. It also opens `writable/ragnos.db` directly and ships an HTTP tunnel for shared hosting.

### 5. Open it

Open the address you set in `app.baseURL` (or run `php spark serve` and go to `http://localhost:8080/`) and sign in with `admin` / `admin`. Change the password right away.

> 🩺 Something not working? Run `php spark ragnos:doctor --lang en`: it checks PHP, `.env`, the database, permissions and the sample password, and tells you how to fix each problem.

> Step by step for each engine, with a troubleshooting table: [Installation guide](https://ragnos.build/docs/en/fundamentos/instalacion/) · Book: [Ragnos from Zero to Pro](https://leanpub.com/ragnosfromzerotopro)

### Create Your First Dataset

1. **Create the database table** (SQL):

```sql
CREATE TABLE `tasks` (
  `id_task` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(100) NOT NULL,
  `description` text,
  `status` enum('pending','in_progress','completed') DEFAULT 'pending',
  PRIMARY KEY (`id_task`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

2. **Generate the controller** in your terminal:

```bash
php spark ragnos:make Modules/Tasks -table tasks
```

3. **Configure your dataset** in `app/Controllers/Modules/Tasks.php`:

```php
namespace App\Controllers\Modules;

use Ragnos\Controllers\RDatasetController;

class Tasks extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();
        $this->checkLogin();
        $this->setTitle('Tasks Management');
        $this->setTableName('tasks');
        $this->setIdField('id_task');

        $this->addField('title', [
            'label' => 'Task Title',
            'rules' => 'required|min_length[3]'
        ]);

        $this->addField('description', [
            'label' => 'Details',
            'type'  => 'textarea'
        ]);

        $this->addField('status', [
            'label' => 'Status',
            'type'  => 'dropdown',
            'options' => [
                'pending' => 'Pending',
                'in_progress' => 'In Progress',
                'completed' => 'Completed'
            ]
        ]);

        $this->setTableFields(['title', 'status']);
    }
}
```

4. **Access in your browser** at `http://localhost/mi-proyecto/public/modules/tasks`

**That's it!** Ragnos automatically generates:

- ✅ Complete CRUD interface
- ✅ RESTful API endpoints
- ✅ Form validations
- ✅ Data security
- ✅ Search and filtering
- ✅ Automated reports and exports

## 📖 Documentation & Resources

- 📖 **[Official Documentation](https://ragnos.build/docs/en/)** — Guides, API reference, and examples ([Español](https://ragnos.build/docs/) · [Português](https://ragnos.build/docs/pt/))
- 📚 **[Official Manual](https://leanpub.com/ragnosfromzerotopro)** — Comprehensive guide to mastering Ragnos
- 🌐 **[Live Demo](https://ragnos.yupii.org/)** — See Ragnos in action
- 🧩 **[Ragnos DevTools](https://chromewebstore.google.com/detail/ragnos-devtools/ddngcmnjkbaoioajkidjdbkgcafnliga)** — Free Chrome extension that explains each request: validation errors, permissions and SQL ([guide](https://ragnos.build/docs/en/herramientas/devtools/))
- 💬 **[Discord Community](https://discord.gg/4z7tCxA4Fp)** — Connect with developers and get support
- 🔗 **[GitHub Repository](https://github.com/cgarciagl/Ragnos)** — Source code and issue tracking

## ⚙️ Requirements

- **PHP 8.2** or higher (required by CodeIgniter 4.7), with the `intl` and `mbstring` extensions plus your engine's: `mysqli`, `pgsql`, `sqlite3`, `oci8`, `pdo_firebird` or `sqlsrv`
- **Composer** 2.x
- **MariaDB 10.2.1+** or **MySQL 8.0+** (`RQueryController` relies on common table expressions, `WITH`)
- **PostgreSQL 15+** (tested with 15 and 18): needs the `pgsql` extension and `DBDriver = Postgre`. See the [installation guide](https://ragnos.build/docs/) for the details
- **SQLite 3.35+** (no server; one file in `writable/`): needs the `sqlite3` extension and `DBDriver = SQLite3`. For development, demos and small systems, since writes go one at a time. See the [SQLite guide](https://ragnos.build/docs/avanzado/sqlite/)
- **Oracle Database 19c+** (tested with Oracle Database Free 23): needs the `oci8` extension with Oracle Instant Client and `DBDriver = Ragnos\Database\OCI8`. Works on existing schemas too (tables in another schema, sequences, triggers). See the [Oracle guide](https://ragnos.build/docs/avanzado/oracle/)
- **Firebird 4.0+** (tested with Firebird 4 and 5): needs the `pdo_firebird` extension (`php-interbase` on Linux, `fbclient.dll` on Windows), a `UTF8` database, and `DBDriver = Ragnos\Database\Firebird`. Works on existing databases too (UPPERCASE names, generator + trigger). See the [Firebird guide](https://ragnos.build/docs/avanzado/firebird/)
- **Microsoft SQL Server 2017+** (tested with SQL Server 2019 and 2022): needs the `sqlsrv` extension + Microsoft ODBC Driver 17/18 and `DBDriver = Ragnos\Database\SQLSRV`. Works on existing databases too (custom schemas, `IDENTITY`, `BIT`, `NVARCHAR`, `DATETIME2`). See the [SQL Server guide](https://ragnos.build/docs/avanzado/sqlserver/)

## 🛠️ Available Commands

```bash
# List all available Ragnos commands
php spark list

# Generate a new Dataset Controller from database table
php spark ragnos:make Modules/Users -table users

# Generate a Query Controller from SQL query
php spark ragnos:make:query Dashboard/Reports -query "SELECT * FROM users"

# Create the SQLite database (writable/ragnos.db); --demo adds the demo
php spark ragnos:sqlite --demo

# Create the Ragnos tables on Oracle (.env connection); --demo adds the demo
php spark ragnos:oracle --demo

# Create the Ragnos tables on Firebird (.env connection); --demo adds the demo
php spark ragnos:firebird --demo

# Create the Ragnos tables on SQL Server (.env connection); --demo adds the demo
php spark ragnos:sqlserver --demo

# Validate or export the OpenAPI specification (json or yaml)
php spark ragnos:openapi --format yaml --output writable/openapi.yaml

# Start development server
php spark serve
```

## 🎯 Use Cases

✅ **Admin Panels** — Build feature-rich dashboards in hours, not weeks  
✅ **REST APIs** — Generate production-ready APIs automatically  
✅ **Mobile Backends** — Serve iOS/Android apps with built-in security  
✅ **MVPs & Prototypes** — Rapid application development for startups  
✅ **Enterprise Apps** — Scalable, secure, and maintainable applications

## 🤝 Contributing

We welcome contributions! Please feel free to submit pull requests or open issues for bugs and feature requests.

1. Fork the repository
2. Create your feature branch (`git checkout -b feature/amazing-feature`)
3. Commit your changes (`git commit -m 'Add amazing feature'`)
4. Push to the branch (`git push origin feature/amazing-feature`)
5. Open a Pull Request

## 📄 License

This project is licensed under the **MIT License** — see [LICENSE](LICENSE) file for details.

The bundled libraries and the demo data keep their own licenses: see [THIRD_PARTY_LICENSES.md](THIRD_PARTY_LICENSES.md).

## 🔒 Security

Please do not report vulnerabilities in public issues. See [SECURITY.md](SECURITY.md) ([español](SECURITY.es.md)) for how to report them privately.

## 💡 Philosophy: Configuration Over Programming

Ragnos embodies the principle that **configuration should be preferred over writing repetitive code**. By declaratively describing what you need, the framework handles the implementation details, allowing developers to focus on business logic and user experience.

## 🌟 Recognition & Community

- ⭐ Star us on [GitHub](https://github.com/cgarciagl/Ragnos)
- 💬 Join our [Discord community](https://discord.gg/4z7tCxA4Fp)
- 📢 Follow us on social media for updates and announcements

---

<div align="center">

**Built with ❤️ for developers who value their time**

[GitHub](https://github.com/cgarciagl/Ragnos) • [Discord](https://discord.gg/4z7tCxA4Fp) • [Get the Book](https://leanpub.com/ragnosfromzerotopro)

</div>
