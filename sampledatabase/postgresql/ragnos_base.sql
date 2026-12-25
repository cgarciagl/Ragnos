-- =============================================================================
--  Ragnos Framework · Base de datos del sistema (PostgreSQL)
-- -----------------------------------------------------------------------------
--  Equivalente de sampledatabase/ragnos_base.sql para PostgreSQL 15+.
--  Tablas mínimas: usuarios, grupos, bitácora de auditoría y sesiones.
--  PostgreSQL 15+ equivalent of ragnos_base.sql.
--
--  Uso / Usage:
--      createdb ragnos
--      psql -d ragnos -f sampledatabase/postgresql/ragnos_base.sql
--
--  Acceso inicial / Initial login:  admin / admin   (¡cámbialo! / change it!)
--
--  ⚠ Script de instalación inicial: elimina y recrea estas tablas.
--  ⚠ Fresh-install script: it drops and recreates these tables.
-- =============================================================================

SET client_encoding = 'UTF8';
SET client_min_messages = warning;

DROP TABLE IF EXISTS gen_audit_logs, gen_chat_log, gen_filtros, gen_permisos, gen_usuarios, gen_gruposdeusuarios, ci_sessions CASCADE;

CREATE TABLE gen_gruposdeusuarios (
  gru_id     SERIAL PRIMARY KEY,
  gru_nombre VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE gen_usuarios (
  usu_id     SERIAL PRIMARY KEY,
  usu_login  VARCHAR(50)  NOT NULL UNIQUE,
  usu_pword  VARCHAR(255) NOT NULL,
  usu_nombre VARCHAR(100) NOT NULL,
  usu_activo VARCHAR(1)   NOT NULL DEFAULT 'S',
  usu_grupo  INTEGER      NULL,
  usu_token  VARCHAR(100) NULL,
  usu_avatar VARCHAR(250) NULL,
  usu_totp_secret VARCHAR(64) NULL,
  usu_totp_last BIGINT NULL,
  usu_totp_recovery TEXT NULL
);
CREATE INDEX gen_usuarios_usu_grupo ON gen_usuarios (usu_grupo);
CREATE INDEX gen_usuarios_usu_token ON gen_usuarios (usu_token);

-- Permisos por grupo y dataset editados desde Grupos de usuarios
CREATE TABLE gen_permisos (
  per_id       SERIAL PRIMARY KEY,
  per_grupo    INTEGER      NOT NULL,
  per_dataset  VARCHAR(150) NOT NULL,
  per_acciones VARCHAR(100) NOT NULL DEFAULT '',
  UNIQUE (per_grupo, per_dataset)
);

CREATE TABLE gen_filtros (
  fil_id      SERIAL PRIMARY KEY,
  fil_usuario INTEGER      NOT NULL,
  fil_dataset VARCHAR(150) NOT NULL,
  fil_nombre  VARCHAR(80)  NOT NULL,
  fil_estado  TEXT         NOT NULL,
  fil_fecha   TIMESTAMP    NULL,
  UNIQUE (fil_usuario, fil_dataset, fil_nombre)
);

CREATE TABLE gen_chat_log (
  cha_id        SERIAL PRIMARY KEY,
  cha_usuario   INTEGER NOT NULL,
  cha_fecha     TIMESTAMP NOT NULL,
  cha_modelo    VARCHAR(100) NOT NULL,
  cha_pregunta  TEXT,
  cha_consultas TEXT,
  cha_entrada   INTEGER DEFAULT 0 NOT NULL,
  cha_salida    INTEGER DEFAULT 0 NOT NULL,
  cha_estado    VARCHAR(20) NOT NULL
);
CREATE INDEX gen_chat_log_fecha ON gen_chat_log (cha_fecha);

CREATE TABLE gen_audit_logs (
  id         BIGSERIAL PRIMARY KEY,
  user_id    INTEGER      NULL,
  table_name VARCHAR(100) NOT NULL,
  record_id  VARCHAR(50)  NOT NULL,
  action     VARCHAR(6)   NOT NULL CHECK (action IN ('INSERT', 'UPDATE', 'DELETE')),
  changes    TEXT         NULL,
  ip_address VARCHAR(45)  NULL,
  user_agent TEXT         NULL,
  created_at TIMESTAMP    NULL DEFAULT CURRENT_TIMESTAMP
);
COMMENT ON COLUMN gen_audit_logs.user_id IS 'ID del usuario que hizo el cambio';
COMMENT ON COLUMN gen_audit_logs.table_name IS 'Tabla afectada';
COMMENT ON COLUMN gen_audit_logs.record_id IS 'ID del registro afectado';
COMMENT ON COLUMN gen_audit_logs.changes IS 'Guarda diferencias: {campo: {old: A, new: B}}';
CREATE INDEX gen_audit_logs_table_record ON gen_audit_logs (table_name, record_id);
CREATE INDEX gen_audit_logs_user ON gen_audit_logs (user_id);

-- Sesiones de CodeIgniter con el driver de base de datos para PostgreSQL.
CREATE TABLE ci_sessions (
  id         VARCHAR(128) NOT NULL PRIMARY KEY,
  ip_address INET         NOT NULL,
  timestamp  TIMESTAMPTZ  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  data       BYTEA        NOT NULL DEFAULT ''
);
CREATE INDEX ci_sessions_timestamp ON ci_sessions (timestamp);


INSERT INTO gen_gruposdeusuarios VALUES
	(1, 'ADMINISTRADOR'),
	(2, 'CAPTURISTA'),
	(3, 'INVITADO');

INSERT INTO gen_usuarios VALUES
	(1, 'ADMIN', '$2y$10$3fZ/HriMoOJgqGcnlsEDhe/KSE87.KIinYP2MVCwsfCi0L/XIEASu', 'Administrador', 'S', 1, NULL, NULL);

-- Las secuencias SERIAL siguen después de los datos.
SELECT setval(pg_get_serial_sequence('gen_gruposdeusuarios', 'gru_id'), (SELECT MAX(gru_id) FROM gen_gruposdeusuarios));
SELECT setval(pg_get_serial_sequence('gen_usuarios', 'usu_id'), (SELECT MAX(usu_id) FROM gen_usuarios));
