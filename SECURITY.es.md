# Política de seguridad

[Read in English](SECURITY.md)

Ragnos genera paneles de administración y APIs JSON que están frente a datos reales de negocio, así que los reportes de seguridad se toman muy en serio. Gracias por dedicar tiempo a reportar vulnerabilidades de forma responsable.

## Versiones soportadas

Las correcciones de seguridad se aplican en la rama `main` y en la **última versión estable publicada**. No se hace backport a líneas menores anteriores, así que se recomienda actualizar siempre a la versión más reciente.

| Versión | Soportada |
| :--- | :--- |
| `1.1.x` (última estable) | ✅ Sí |
| `< 1.1.0` | ❌ No |

## Cómo reportar una vulnerabilidad

1. **No** abras un issue, una discusión ni un pull request público que describa la vulnerabilidad o incluya código de explotación.
2. Repórtala en privado con el **reporte privado de vulnerabilidades de GitHub**: ve a la pestaña **Security** del repositorio y elige **Report a vulnerability** (enlace directo: <https://github.com/cgarciagl/Ragnos/security/advisories/new>).
3. Si esa opción no está disponible, abre un issue público que solo pida un canal de contacto privado, **sin ningún detalle** de la vulnerabilidad, y el mantenedor se pondrá en contacto.

Incluye en tu reporte:

- Una descripción clara de la vulnerabilidad y del vector de ataque.
- Los pasos detallados para reproducirla (un dataset o controlador mínimo ayuda mucho).
- La versión de Ragnos (o el commit), la versión de PHP y el sistema operativo.
- El motor de base de datos involucrado (MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird o SQL Server), si aplica.
- Si usas la autenticación propia de Ragnos o CodeIgniter Shield.
- El impacto estimado sobre la confidencialidad, integridad o disponibilidad de los datos.

## Proceso de respuesta

Estos plazos son objetivos de mejor esfuerzo del mantenedor:

- **Acuse de recibo:** una primera respuesta en un plazo de **48 horas**.
- **Evaluación y corrección:** análisis de severidad y una corrección preparada en una rama privada o en un aviso de seguridad privado.
- **Divulgación coordinada:** una ventana acordada con quien reporta (normalmente al publicarse la versión corregida, o hasta 30 días después del reporte).
- **Reconocimiento:** mención opcional en las notas de la versión y en el aviso de seguridad.

## Alcance

Dentro del alcance:

- El núcleo del framework (`src/`) y la aplicación base incluida en este repositorio (`app/`): autenticación, verificación en dos pasos (TOTP), roles y permisos, la API JSON y sus tokens bearer, la protección CSRF, la subida de archivos, el asistente de importación CSV/XLSX, la bitácora de auditoría y el servidor MCP (`php spark ragnos:mcp`).
- El código generado por `php spark ragnos:make`.

Fuera del alcance:

- Vulnerabilidades del propio CodeIgniter 4: repórtalas al proyecto CodeIgniter.
- Vulnerabilidades de otras dependencias de terceros, salvo que Ragnos las use de forma insegura.
- Aplicaciones construidas con Ragnos que desactivan sus protecciones o están mal configuradas (por ejemplo, en modo `development` en producción o con el `.env` expuesto).
- Las bases de datos de ejemplo y las credenciales de la demo, pensadas solo para pruebas locales.

## Principios de diseño de seguridad

Como referencia al revisar el código:

- **Protección CSRF y cabeceras seguras activadas por defecto.** El JavaScript de Ragnos envía el token CSRF automáticamente (`Ragnos.Http.csrfHeaders()` para tus propias llamadas `fetch`).
- **Contraseñas** guardadas con `password_hash()` de PHP (`PASSWORD_DEFAULT`); los hashes antiguos se actualizan al iniciar sesión.
- **Verificación en dos pasos (TOTP)** con códigos de respaldo de un solo uso; un código no se puede reutilizar y varios códigos equivocados bloquean la cuenta temporalmente.
- **Límite de intentos de contraseña** en el login web y de la API: por usuario y dirección IP, por dirección y por cuenta.
- **Validación en el servidor:** los permisos y los campos `readonly` se comprueban en el servidor, no solo se ocultan en la interfaz.
- **Subida de archivos:** se bloquean las extensiones ejecutables.
- **Bitácora de auditoría:** registra quién cambió qué y está activa por defecto en cada dataset.
- **Nada de SQL armado con datos del usuario:** la regla del proyecto es usar el Query Builder o parámetros enlazados, nunca concatenar cadenas. Un código que rompa esta regla es un reporte válido.
