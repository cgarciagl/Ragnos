-- =============================================================================
--  Ragnos Framework · Base de datos del sistema (SQLite)
-- -----------------------------------------------------------------------------
--  Equivalente de sampledatabase/ragnos_base.sql para SQLite 3.35+.
--  Tablas mínimas: usuarios, grupos y bitácora de auditoría.
--  SQLite 3.35+ equivalent of ragnos_base.sql.
--
--  Uso / Usage (sin cliente sqlite3 / no sqlite3 client needed):
--      php spark ragnos:sqlite              -> writable/ragnos.db
--  Con el cliente sqlite3 / With the sqlite3 client:
--      sqlite3 writable/ragnos.db < sampledatabase/sqlite/ragnos_base.sql
--
--  Acceso inicial / Initial login:  admin / admin   (¡cámbialo! / change it!)
--
--  ⚠ Script de instalación inicial: elimina y recrea estas tablas.
--  ⚠ Fresh-install script: it drops and recreates these tables.
-- =============================================================================

-- WAL: lecturas sin esperar a quien escribe. Se guarda en el archivo .db.
-- WAL: readers don't wait for the writer. Stored in the .db file itself.
PRAGMA journal_mode = WAL;

DROP TABLE IF EXISTS gen_audit_logs;
DROP TABLE IF EXISTS gen_chat_log;
DROP TABLE IF EXISTS gen_filtros;
DROP TABLE IF EXISTS gen_permisos;
DROP TABLE IF EXISTS gen_usuarios;
DROP TABLE IF EXISTS gen_gruposdeusuarios;

CREATE TABLE gen_gruposdeusuarios (
  gru_id     INTEGER      PRIMARY KEY AUTOINCREMENT,
  gru_nombre VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE gen_usuarios (
  usu_id     INTEGER      PRIMARY KEY AUTOINCREMENT,
  usu_login  VARCHAR(50)  NOT NULL UNIQUE,
  usu_pword  VARCHAR(255) NOT NULL,
  usu_nombre VARCHAR(100) NOT NULL,
  usu_activo VARCHAR(1)   NOT NULL DEFAULT 'S',
  usu_grupo  INTEGER      NULL,
  usu_token  VARCHAR(100) NULL,
  usu_avatar VARCHAR(250) NULL,
  usu_totp_secret VARCHAR(64) NULL,
  usu_totp_last INTEGER NULL,
  usu_totp_recovery TEXT NULL
);
CREATE INDEX gen_usuarios_usu_grupo ON gen_usuarios (usu_grupo);
CREATE INDEX gen_usuarios_usu_token ON gen_usuarios (usu_token);

-- Permisos por grupo y dataset editados desde Grupos de usuarios
CREATE TABLE gen_permisos (
  per_id       INTEGER      PRIMARY KEY AUTOINCREMENT,
  per_grupo    INTEGER      NOT NULL,
  per_dataset  VARCHAR(150) NOT NULL,
  per_acciones VARCHAR(100) NOT NULL DEFAULT '',
  UNIQUE (per_grupo, per_dataset)
);

CREATE TABLE gen_filtros (
  fil_id      INTEGER      PRIMARY KEY AUTOINCREMENT,
  fil_usuario INTEGER      NOT NULL,
  fil_dataset VARCHAR(150) NOT NULL,
  fil_nombre  VARCHAR(80)  NOT NULL,
  fil_estado  TEXT         NOT NULL,
  fil_fecha   DATETIME     NULL,
  UNIQUE (fil_usuario, fil_dataset, fil_nombre)
);

CREATE TABLE gen_chat_log (
  cha_id        INTEGER PRIMARY KEY AUTOINCREMENT,
  cha_usuario   INTEGER NOT NULL,
  cha_fecha     DATETIME NOT NULL,
  cha_modelo    VARCHAR(100) NOT NULL,
  cha_pregunta  TEXT,
  cha_consultas TEXT,
  cha_entrada   INTEGER DEFAULT 0 NOT NULL,
  cha_salida    INTEGER DEFAULT 0 NOT NULL,
  cha_estado    VARCHAR(20) NOT NULL
);
CREATE INDEX gen_chat_log_fecha ON gen_chat_log (cha_fecha);

CREATE TABLE gen_audit_logs (
  id         INTEGER      PRIMARY KEY AUTOINCREMENT,
  user_id    INTEGER      NULL,          -- ID del usuario que hizo el cambio
  table_name VARCHAR(100) NOT NULL,      -- Tabla afectada
  record_id  VARCHAR(50)  NOT NULL,      -- ID del registro afectado
  action     VARCHAR(6)   NOT NULL CHECK (action IN ('INSERT', 'UPDATE', 'DELETE')),
  changes    TEXT         NULL,          -- {campo: {old: A, new: B}}
  ip_address VARCHAR(45)  NULL,
  user_agent TEXT         NULL,
  created_at DATETIME     NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX gen_audit_logs_table_record ON gen_audit_logs (table_name, record_id);
CREATE INDEX gen_audit_logs_user ON gen_audit_logs (user_id);

-- Sin tabla ci_sessions: el manejador de sesiones en base de datos de
-- CodeIgniter solo existe para MySQL y PostgreSQL. Con SQLite las sesiones
-- van en archivos (writable/session/), que es lo que Ragnos usa por omisión.
-- No ci_sessions table: CodeIgniter's database session handler only supports
-- MySQL and PostgreSQL. With SQLite, sessions stay in files (the default).

INSERT INTO gen_gruposdeusuarios (gru_id, gru_nombre) VALUES
  (1, 'ADMINISTRADOR'),
  (2, 'CAPTURISTA'),
  (3, 'INVITADO');

INSERT INTO gen_usuarios (usu_id, usu_login, usu_pword, usu_nombre, usu_activo, usu_grupo, usu_token, usu_avatar) VALUES
  (1, 'ADMIN', '$2y$10$3fZ/HriMoOJgqGcnlsEDhe/KSE87.KIinYP2MVCwsfCi0L/XIEASu', 'Administrador', 'S', 1, NULL, NULL);
