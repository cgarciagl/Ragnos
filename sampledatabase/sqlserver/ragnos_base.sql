-- =============================================================================
--  Ragnos Framework · Base de datos del sistema / System database
-- -----------------------------------------------------------------------------
--  Tablas mínimas para que Ragnos funcione: usuarios, grupos, permisos,
--  filtros guardados, bitácora de auditoría y sesiones.
--  Minimal tables Ragnos needs to run: users, groups, permissions, saved
--  filters, audit log and sessions.
--
--  Motor / Engine: Microsoft SQL Server 2017+
--
--  Uso / Usage:
--      php spark ragnos:sqlserver
--      (o / or: sqlcmd -S localhost -U sa -P ... -d ragnos -C -i sampledatabase/sqlserver/ragnos_base.sql)
--
--  Acceso inicial / Initial login:  admin / admin   (¡cámbialo! / change it!)
--
--  ⚠ Script de instalación inicial: elimina y recrea estas tablas.
--  ⚠ Fresh-install script: it drops and recreates these tables.
-- =============================================================================

DROP TABLE IF EXISTS gen_chat_log;
DROP TABLE IF EXISTS gen_filtros;
DROP TABLE IF EXISTS gen_permisos;
DROP TABLE IF EXISTS gen_audit_logs;
DROP TABLE IF EXISTS ci_sessions;
DROP TABLE IF EXISTS gen_usuarios;
DROP TABLE IF EXISTS gen_gruposdeusuarios;
GO

CREATE TABLE gen_gruposdeusuarios (
    gru_id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    gru_nombre NVARCHAR(100) NOT NULL UNIQUE
);
GO

SET IDENTITY_INSERT gen_gruposdeusuarios ON;
INSERT INTO gen_gruposdeusuarios (gru_id, gru_nombre) VALUES
    (1, N'ADMINISTRADOR'),
    (2, N'CAPTURISTA'),
    (3, N'INVITADO');
SET IDENTITY_INSERT gen_gruposdeusuarios OFF;
GO

CREATE TABLE gen_usuarios (
    usu_id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    usu_login NVARCHAR(50) NOT NULL UNIQUE,
    usu_pword NVARCHAR(255) NOT NULL,
    usu_nombre NVARCHAR(100) NOT NULL,
    usu_activo NVARCHAR(1) NOT NULL DEFAULT N'S',
    usu_grupo INT NULL,
    usu_token NVARCHAR(100) NULL,
    usu_avatar NVARCHAR(250) NULL,
    usu_totp_secret NVARCHAR(64) NULL,
    usu_totp_last BIGINT NULL,
    usu_totp_recovery NVARCHAR(MAX) NULL
);
CREATE INDEX idx_gen_usuarios_grupo ON gen_usuarios (usu_grupo);
CREATE INDEX idx_gen_usuarios_token ON gen_usuarios (usu_token);
GO

SET IDENTITY_INSERT gen_usuarios ON;
INSERT INTO gen_usuarios (usu_id, usu_login, usu_pword, usu_nombre, usu_activo, usu_grupo, usu_token, usu_avatar, usu_totp_secret, usu_totp_last, usu_totp_recovery) VALUES
    (1, N'ADMIN', N'$2y$10$3fZ/HriMoOJgqGcnlsEDhe/KSE87.KIinYP2MVCwsfCi0L/XIEASu', N'Administrador', N'S', 1, NULL, NULL, NULL, NULL, NULL);
SET IDENTITY_INSERT gen_usuarios OFF;
GO

CREATE TABLE gen_permisos (
    per_id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    per_grupo INT NOT NULL,
    per_dataset NVARCHAR(150) NOT NULL,
    per_acciones NVARCHAR(100) NOT NULL DEFAULT N'',
    CONSTRAINT uq_per_grupo_dataset UNIQUE (per_grupo, per_dataset)
);
GO

CREATE TABLE gen_filtros (
    fil_id INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    fil_usuario INT NOT NULL,
    fil_dataset NVARCHAR(150) NOT NULL,
    fil_nombre NVARCHAR(80) NOT NULL,
    fil_estado NVARCHAR(MAX) NOT NULL,
    fil_fecha DATETIME2 NULL,
    CONSTRAINT uq_fil_usuario_dataset_nombre UNIQUE (fil_usuario, fil_dataset, fil_nombre)
);
GO

CREATE TABLE gen_chat_log (
  cha_id        INT IDENTITY(1,1) NOT NULL PRIMARY KEY,
  cha_usuario   INT NOT NULL,
  cha_fecha     DATETIME2 NOT NULL,
  cha_modelo    NVARCHAR(100) NOT NULL,
  cha_pregunta  NVARCHAR(MAX),
  cha_consultas NVARCHAR(MAX),
  cha_entrada   INT DEFAULT 0 NOT NULL,
  cha_salida    INT DEFAULT 0 NOT NULL,
  cha_estado    NVARCHAR(20) NOT NULL
);
CREATE INDEX gen_chat_log_fecha ON gen_chat_log (cha_fecha);
GO

CREATE TABLE gen_audit_logs (
    id BIGINT IDENTITY(1,1) NOT NULL PRIMARY KEY,
    user_id INT NULL,
    table_name NVARCHAR(100) NOT NULL,
    record_id NVARCHAR(50) NOT NULL,
    action NVARCHAR(10) NOT NULL CHECK (action IN (N'INSERT', N'UPDATE', N'DELETE')),
    changes NVARCHAR(MAX) NULL,
    ip_address NVARCHAR(45) NULL,
    user_agent NVARCHAR(MAX) NULL,
    created_at DATETIME2 NULL DEFAULT SYSDATETIME()
);
CREATE INDEX idx_audit_table_record ON gen_audit_logs (table_name, record_id);
CREATE INDEX idx_audit_user ON gen_audit_logs (user_id);
GO

CREATE TABLE ci_sessions (
    id NVARCHAR(128) NOT NULL PRIMARY KEY,
    ip_address NVARCHAR(45) NOT NULL,
    [timestamp] DATETIME2 NOT NULL DEFAULT SYSDATETIME(),
    data VARBINARY(MAX) NOT NULL
);
CREATE INDEX idx_ci_sessions_timestamp ON ci_sessions ([timestamp]);
GO
