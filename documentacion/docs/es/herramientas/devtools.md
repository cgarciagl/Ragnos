# Ragnos DevTools: la extensión para Chrome

[**Ragnos DevTools**](https://github.com/cgarciagl/ragnos-devtools) agrega un panel **Ragnos** a las herramientas de desarrollo de Chrome (F12). Con tu aplicación abierta, muestra sus módulos y los campos de cada uno, y comprueba qué páginas puede abrir tu usuario.

![Panel Ragnos en las herramientas de desarrollo, con los módulos de la demo y los campos de Líneas](img/devtools-panel.jpg)

## Instalación

La extensión se carga desde su carpeta:

1. Descarga el código: `git clone https://github.com/cgarciagl/ragnos-devtools.git`, o en GitHub **Code → Download ZIP** y descomprímelo.
2. Abre `chrome://extensions` y activa el **Modo de desarrollador**.
3. Pulsa **Cargar descomprimida** y elige la carpeta `ragnos-devtools` (la que contiene `manifest.json`).
4. Abre tu aplicación, pulsa F12 y elige la pestaña **Ragnos**. Si no la ves, está en el menú **»**. Si las herramientas ya estaban abiertas, ciérralas y ábrelas de nuevo.

No borres ni muevas la carpeta: Chrome lee la extensión desde ahí. Para actualizarla, descarga la versión nueva en la misma carpeta y pulsa el botón de recargar de la extensión en `chrome://extensions`.

## Uso

| Control | Qué hace |
|---|---|
| **URL base** | Se llena sola con la dirección de la pestaña abierta, también si la aplicación está en una subcarpeta. Si la corriges a mano, se recuerda para esa aplicación. |
| **Detectar** | Vuelve a tomar la URL de la pestaña y olvida la corrección. |
| **Explorar** | Lee los módulos y sus campos: nombre, etiqueta, tipo, si es obligatorio, si es de solo lectura y sus opciones. |
| **Filtrar** | Busca por módulo, ruta, campo o etiqueta. |
| **Comprobar páginas** | Pide cada módulo con tu sesión y muestra el resultado: `200`, *sin permiso*, *pide iniciar sesión* o el código de error. |
| **Documentación de la API** | Abre Swagger UI (`/api/docs`). |

**Comprobar páginas** sirve para revisar los [permisos por grupo](../datasets/datasets.md): entra con un usuario de cada grupo y mira qué módulos puede abrir.

La marca *solo lectura* junto a un módulo significa que no permite crear ni modificar registros.

## De dónde salen los módulos

El panel lee `/api/openapi.json`, la [descripción OpenAPI](../avanzado/guia_modo_api.md#documentacion-openapi) que genera Ragnos. Por eso solo aparecen los controladores registrados en `$Ragnos_openapi_controllers`, en `app/Config/RagnosConfig.php`. Si falta un módulo, agrégalo ahí.

En desarrollo esa descripción es pública. En producción hace falta una sesión del grupo administrador, salvo que actives `$Ragnos_openapi_public`.

## Permisos y privacidad

- La extensión no pide permiso sobre ningún sitio. Las consultas las hace la propia página abierta, con la sesión que ya tienes en ella, así que solo puede explorar el sitio de esa pestaña.
- Solo consulta cuando pulsas **Explorar** o **Comprobar páginas**, y siempre para leer: no crea, modifica ni borra registros.
- No envía datos a terceros.

## Idioma

El panel está en español, inglés y portugués, y usa el idioma de Chrome; en cualquier otro idioma aparece en inglés. Los nombres de los módulos y las etiquetas salen de tu aplicación, en el idioma que ella use.

## Si algo no funciona

| Mensaje | Qué revisar |
|---|---|
| *No se puede leer esta pestaña* | La pestaña no tiene una página web abierta (por ejemplo, `chrome://extensions`). Abre tu aplicación y pulsa **Detectar**. |
| *No se encontró …/api/openapi.json* | La URL base no es la de la aplicación, o faltan en `app/Config/Routes.php` las rutas del grupo `api`. |
| *La aplicación no muestra la descripción de su API* | En producción, inicia sesión como administrador. También puede estar desactivada con `$Ragnos_openapi_enabled`. |
| *Solo se puede explorar el sitio de la pestaña abierta* | Escribiste la URL de otro sitio. Ábrelo primero en la pestaña. |
