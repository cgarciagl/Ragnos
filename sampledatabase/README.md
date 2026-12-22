# Base de datos / Database

| Script | Contenido / Contents | ¿Obligatorio? / Required? |
| :-- | :-- | :-: |
| `ragnos_base.sql` | Tablas del sistema: usuarios, grupos, auditoría y sesiones. Usuario inicial `admin` / `admin`. <br> System tables: users, groups, audit log and sessions. Initial user `admin` / `admin`. | ✅ |
| `demo_classicmodels.sql` | Demo de la tienda de modelos a escala (Classicmodels): catálogos, reportes y panel de ventas. <br> Scale-model store demo (Classicmodels): catalogs, reports and sales dashboard. | Opcional / Optional |

```bash
mysql -u root -p -e "CREATE DATABASE ragnos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root -p ragnos < sampledatabase/ragnos_base.sql
mysql -u root -p ragnos < sampledatabase/demo_classicmodels.sql   # opcional / optional
```

- **PostgreSQL 15+:** los scripts equivalentes están en `postgresql/` (`psql -h localhost -U ragnos -d ragnos -f sampledatabase/postgresql/ragnos_base.sql`). / The equivalent scripts are in `postgresql/`. Guía / Guide: <https://ragnos.build/docs/avanzado/postgresql/>
- **SQLite:** los scripts están en `sqlite/`. Lo más fácil es `php spark ragnos:sqlite --demo`, que crea `writable/ragnos.db` sin necesitar el cliente `sqlite3`. / The scripts are in `sqlite/`; `php spark ragnos:sqlite --demo` creates `writable/ragnos.db` without the `sqlite3` client. Guía / Guide: <https://ragnos.build/docs/avanzado/sqlite/>
- **Oracle Database 19c+:** los scripts están en `oracle/`. Lo más fácil es `php spark ragnos:oracle --demo` (luego `php spark migrate`), que los ejecuta con la conexión del `.env` sin SQL\*Plus. También se pueden correr con SQL\*Plus o SQLcl (`@sampledatabase/oracle/ragnos_base.sql`). La demo se genera desde la de PostgreSQL con `scripts/pg-demo-to-oracle.py`. / The scripts are in `oracle/`; `php spark ragnos:oracle --demo` runs them over the `.env` connection, no SQL\*Plus needed. Guía / Guide: <https://ragnos.build/docs/avanzado/oracle/>
- Los scripts no fijan el nombre de la base: se importan en la seleccionada. / The scripts don't hard-code the database name.
- Ambos eliminan y recrean sus tablas: úsalos solo para instalar. / Both drop and recreate their tables: use them only to install.
- Ragnos detecta la demo automáticamente (menús, panel y reportes). / Ragnos detects the demo automatically.
- Con interfaz gráfica, recomendamos [PyroStudio](https://github.com/cgarciagl/PyroStudio), del mismo autor de Ragnos: clic derecho en la base → *Respaldar / restaurar* → *Restaurar base de datos* → *Restaurar en BD Existente*. / With a GUI, we recommend [PyroStudio](https://github.com/cgarciagl/PyroStudio), by the author of Ragnos: right-click the database → *Backup / restore* → *Restore database* → *Restore into Existing DB*.
- `esquema.png`: diagrama entidad-relación de Classicmodels. / Classicmodels ER diagram.
- **Licencia de la demo / Demo license:** `demo_classicmodels.sql` (en todos los motores / for every engine) deriva de la base Classic Models de Eclipse BIRT y conserva la [Eclipse Public License 2.0](LICENSE-EPL-2.0.txt). / derives from Eclipse BIRT's Classic Models database and keeps the Eclipse Public License 2.0. Ver / See [THIRD_PARTY_LICENSES.md](../THIRD_PARTY_LICENSES.md).

Documentación / Docs: <https://ragnos.build/docs/fundamentos/instalacion/>
