# Ragnos v1.1.0

Versión de mantenimiento con los arreglos de la revisión general de diciembre de 2026. Incluye correcciones de seguridad importantes: **se recomienda actualizar**.

### 🔒 Seguridad

- **Inyección SQL en el reporte avanzado:** los filtros sobre campos calculados no escapaban el valor.
- **Subida de archivos ejecutables:** los campos de archivo rechazan extensiones como `.php`, `.phtml`, `.phar` o `.htaccess`.
- **`_filters()` (seguridad por fila) ahora se aplica en todos lados:** lectura por ID (`getFormData`, `getRecordByAjax`), `history`, actualizaciones, borrados y el reporte avanzado. Antes solo filtraba la grilla.
- **Logout revoca el token de la API** (driver `native`), y una cuenta con `usu_activo` distinto de `S` ya no puede usar su sesión web.
- **El navegador ya no recibe datos internos:**
  - `admin/sess` no devuelve `usu_token`.
  - `getRecordByAjax` devuelve solo los campos declarados y la llave primaria, sin campos `password`.
  - El formulario de edición ya no incluye el hash de la contraseña.
- **Borrados:** en `_beforeDelete`, `oldValue()` toma los valores de la base de datos y no los `Ragnos_value_ant_` que manda el cliente. Antes, una petición hecha a mano podía saltarse validaciones como "No puede borrar al superusuario".

### 🐛 Correcciones

- **API:**
  - `POST /save` con la llave primaria de un registro existente ahora actualiza (antes insertaba).
  - Las actualizaciones parciales ya no vacían ni exigen los campos que no se envían.
  - El listado ya no recorta los textos a 30 caracteres.
  - Un archivo opcional que no se envía ya no hace fallar la validación.
- **Maestro-detalle:**
  - Cada tabla envía su propio `Ragnos_master`, así que editar y borrar detalles funciona aunque haya varias tablas en la página.
  - Por API, las llamadas a un detalle deben incluir `Ragnos_master`.
- **Reporte avanzado:** agrupa por el texto completo, no por el texto recortado.
- **Auditoría:**
  - Guardar un registro sin cambios ya no escribe una fila vacía.
  - `setEnableAudit()` ya no falla.
- **Búsquedas:** una búsqueda sin campos aplicables ya no genera SQL inválido (`WHERE ()`).
- **Grilla:** las fechas y montos vacíos ya no muestran basura.
- **Procesos (SSE):** funcionan cuando la app vive en una subcarpeta.
- **Demo:**
  - `/home` ya no da error 500 (redirige al panel).
  - Al editar un usuario, dejar la contraseña vacía la conserva.
  - Una actualización parcial por API ya no borra la contraseña.
- **Campos de archivo:** la opción `accept` ahora se respeta.
- **Formularios:** la conversión a mayúsculas ya no se aplica a los campos de contraseña.

### ⚠️ Cambios incompatibles y migración

1. **PHP 8.2 o superior.** CodeIgniter 4.7 ya lo exigía; ahora `composer.json` también lo declara.
2. **`_filters()` ahora restringe también la lectura por ID, las actualizaciones, los borrados y el reporte.** Si usabas `_filters()` solo para la grilla y esperabas poder editar registros fuera del filtro, revisa esos controladores.
3. **`POST /save` por API con la llave primaria de un registro existente actualiza en lugar de insertar.** Ahora coincide con lo que dicen la documentación y el libro.
4. **`getRecordByAjax` ya no devuelve columnas no declaradas** ni campos `password`. Si tu JavaScript leía otras columnas, decláralas con `addField()`.
5. **`admin/sess` ya no incluye `usu_token`.**
6. **Hooks de contraseña:** en `_beforeUpdate` usa `isset($data['campo'])` en lugar de `fieldHasChanged('campo')`. Un campo `password` vacío ya no llega en `$data`, y `fieldHasChanged()` daba un falso positivo en actualizaciones parciales por API.
7. **En `_beforeDelete`, `oldValue()` devuelve el valor guardado en la base de datos.** Antes devolvía lo que mandaba el cliente.
8. **Si tu base viene de una versión anterior, ejecuta `php spark migrate`.** Amplía la columna de contraseñas.

### Instalación

- **Composer:** `composer create-project --no-dev cgarciagl/ragnos mi-proyecto`
- **ZIP standalone:** `ragnos.zip`, adjunto en esta release.

Documentación: https://ragnos.build/docs/
