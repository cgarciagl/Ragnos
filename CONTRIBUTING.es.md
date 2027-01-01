# Cómo contribuir a Ragnos

> 🇬🇧 [Read in English](CONTRIBUTING.md)

Gracias por ayudar a mejorar **Ragnos**, el framework declarativo de CRUD sobre CodeIgniter 4. Esta guía explica cómo reportar problemas, preparar el proyecto y enviar cambios que pasen la revisión y la CI.

---

## 💬 Preguntas, errores e ideas

- **Preguntas y conversación:** únete a la [comunidad de Discord](https://discord.gg/4z7tCxA4Fp).
- **Errores:** abre un issue en <https://github.com/cgarciagl/Ragnos/issues> e incluye:
  - Versión de Ragnos, versión de PHP y sistema operativo.
  - Motor de base de datos y su versión (MySQL/MariaDB, PostgreSQL, SQLite, Oracle o Firebird).
  - Pasos para reproducirlo, qué esperabas y qué pasó.
  - La salida de `php spark ragnos:doctor` (quita antes contraseñas y nombres de servidor).
- **Ideas de funcionalidades:** abre un issue que describa el caso de uso. En cambios grandes (un motor nuevo, un cambio en la API de los datasets) conviene acordar el enfoque antes de escribir código. Las funcionalidades grandes de este repositorio se planean en `docs/plans/`.

Nunca pegues tu `.env`, contraseñas ni claves de API en un issue.

---

## 🛠️ Preparar el proyecto

Requisitos: **PHP 8.2+** con `intl`, `mbstring` y `sqlite3`, y **Composer**. La CI corre la suite en PHP 8.3 y 8.4.

```bash
git clone https://github.com/TU_USUARIO/Ragnos.git
cd Ragnos
composer install                 # incluye las herramientas de desarrollo: PHPUnit y PHPStan
cp .env.example .env             # Windows: copy .env.example .env
php spark ragnos:sqlite --demo   # la base más rápida: SQLite con el demo
php spark serve                  # http://localhost:8080/  (admin / admin)
```

En `.env`, deja activo un solo bloque de base de datos y ajusta `app.baseURL`. Para otros motores, sigue la [guía de instalación](https://ragnos.build/docs/fundamentos/instalacion/). **Nunca subas `.env` al repositorio.**

### Estructura del repositorio

| Carpeta | Qué contiene |
| :-- | :-- |
| `src/` | El framework (namespace `Ragnos\`). |
| `app/` | La aplicación de demostración que acompaña al framework. |
| `documentacion/` | La documentación publicada (MkDocs), en `docs/es/`, `docs/en/` y `docs/pt/`. |
| `docs/` | Documentos internos de trabajo (planes, decisiones, notas de release). No se publica. |
| `ai/ragnos-guide.md` | La guía que leen los asistentes de IA en cada proyecto Ragnos. |
| `tests/` | Suite de PHPUnit (`tests/Ragnos/`) y recorridos en el navegador (`tests/e2e/`). |
| `sampledatabase/` | Scripts SQL de las tablas base y del demo. |
| `web/` | La página de inicio publicada en ragnos.build. |

---

## 📏 Reglas del proyecto

Salen de [`AGENTS.md`](AGENTS.md) y de lo que revisa la CI. A un pull request que no las cumpla se le pedirán cambios.

### 1. El SQL debe funcionar en los seis motores

El mismo código corre en **MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server**.

- Prefiere el Query Builder de CodeIgniter.
- Pasa el SQL escrito a mano por `portableSql()`.
- No agregues nada que funcione en un solo motor. La CI corre la suite y el demo en cada uno.

### 2. La documentación está en tres idiomas

Todo cambio en `documentacion/` se hace en `documentacion/docs/es/`, `documentacion/docs/en/` y `documentacion/docs/pt/` (portugués de Brasil), con la misma estructura, los mismos fragmentos de código y el mismo significado. Revisa que no falte ningún archivo en ningún idioma.

### 3. Mantén al día la guía para IA

Si cambias la API pública del framework (datasets, campos, hooks, helpers, comandos), actualiza también [`ai/ragnos-guide.md`](ai/ragnos-guide.md). Se publica como <https://ragnos.build/llms-full.txt> y es lo que leen los asistentes de IA en cada proyecto Ragnos.

### 4. Estilo de código

- Sigue el estilo del código que rodea tu cambio. No hay un formateador automático configurado.
- Las clases nuevas del framework van en `src/` con namespaces PSR-4 (`Ragnos\...`).
- El SQL se escribe en el formato *Structured Compact SQL* del proyecto.
- Los módulos extienden `Ragnos\Controllers\RDatasetController` y se declaran en `__construct()`. No escribas a mano modelos, acciones CRUD, formularios ni endpoints de API que Ragnos ya genera (ver `ai/ragnos-guide.md`).

### 5. Notas de release (mantenedores)

El texto de cada release vive en `docs/RELEASE_NOTES_X.Y.Z.md`, escrito **en inglés**, con `docs/RELEASE_NOTES_1.1.0.md` como plantilla. Revísalo con `php scripts/release-notes.php vX.Y.Z`.

---

## 🧪 Pruebas y análisis estático

La suite corre sobre **SQLite en memoria**, así que no necesitas un servidor de base de datos:

```bash
composer test                                   # suite completa
vendor/bin/phpunit --no-coverage                # igual, sin cobertura
vendor/bin/phpunit tests/Ragnos/Regression      # una carpeta
vendor/bin/phpunit --filter testNombre          # una prueba
vendor/bin/phpstan analyse --level=0 app src tests
```

En Windows usa `vendor\bin\phpunit` y `vendor\bin\phpstan`.

- **Otros motores:** la misma suite corre contra PostgreSQL, MySQL/MariaDB, Oracle y Firebird con `RAGNOS_TEST_DB` y las variables de conexión. Usa una base **solo para pruebas**: cada prueba borra sus tablas. Detalles en [`tests/README.md`](tests/README.md).
- **Recorridos en el navegador:** con el demo corriendo, `node tests/e2e/demo-smoke.cjs` y `node tests/e2e/demo-full.cjs` (necesitan Playwright y `RAGNOS_BASE_URL=http://localhost:8080/`).
- **Correcciones de errores:** agrega una prueba que falle sin tu corrección. `tests/Ragnos/Regression/` es buen lugar para ella.

### Qué revisa la CI en cada pull request

El workflow `PHP Tests` (`.github/workflows/tests.yml`) corre en los pull requests hacia `main`:

- `composer validate --strict`
- PHPStan, nivel 0, sobre `app`, `src` y `tests`
- PHPUnit en PHP 8.3 y 8.4 (SQLite)
- PHPUnit contra PostgreSQL 15 y 18, MariaDB 11, Oracle Free 23 y Firebird 5
- El recorrido del demo en el navegador sobre PostgreSQL, MariaDB, SQLite, Oracle y Firebird

---

## 🔄 Flujo de un pull request

1. Haz un fork del repositorio y crea una rama desde `main`:
   ```bash
   git checkout -b feature/descripcion-corta   # o fix/descripcion-corta
   ```
2. Haz tu cambio, con pruebas y documentación en los tres idiomas si aplica.
3. Corre PHPUnit y PHPStan en tu equipo.
4. Escribe los commits al estilo [Conventional Commits](https://www.conventionalcommits.org/es/) que usa el historial, con un ámbito cuando ayude:
   ```text
   feat(firebird): completa el driver Ragnos\Database\Firebird
   fix(i18n): el explorador de auditoría traduce títulos escritos con lang()
   docs(oracle): guía de Oracle ES/EN
   ```
5. Sube tu rama y abre un pull request hacia `main`. En la descripción, explica qué cambia y por qué, en qué motores lo probaste, y enlaza el issue si existe (`Fixes #123`).

Mantén cada pull request enfocado en un solo cambio. Los pull requests pequeños se revisan más fácil.

---

## 📄 Licencia

Ragnos se distribuye bajo la licencia MIT. Ver [`LICENSE`](LICENSE).
