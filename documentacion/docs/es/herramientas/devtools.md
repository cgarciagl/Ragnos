# Ragnos DevTools: la extensión para Chrome

[**Ragnos DevTools**](https://github.com/cgarciagl/ragnos-devtools) agrega un panel **Ragnos** a las herramientas de desarrollo de Chrome (F12). Con tu aplicación abierta responde las preguntas de todos los días: qué envió la página, por qué no se guardó, por qué un usuario no ve un módulo, qué consultas SQL se ejecutaron y dónde se declara un campo.

![Pestaña Peticiones: un guardado que no pasó la validación, con el campo, el mensaje y lo que se envió](img/devtools-requests.jpg)

Tiene tres partes:

| Parte | Para qué sirve | Necesita el [archivo ayudante](#ayudante) |
|---|---|---|
| Pestaña [**Peticiones**](#peticiones) | Ver qué hizo cada petición y qué falló | Solo para el SQL, los permisos y las líneas de tu código |
| Pestaña [**Módulos**](#modulos) | Listar los módulos y sus campos, y comprobar qué páginas abre tu usuario | No |
| Ficha **Ragnos** del panel [**Elementos**](#campo) | Saber qué campo del dataset es el que elegiste en la página | Para las reglas y la línea de tu código |

## Instalación

La extensión se carga desde su carpeta:

1. Descarga el código: `git clone https://github.com/cgarciagl/ragnos-devtools.git`, o en GitHub **Code → Download ZIP** y descomprímelo.
2. Abre `chrome://extensions` y activa el **Modo de desarrollador**.
3. Pulsa **Cargar descomprimida** y elige la carpeta `ragnos-devtools` (la que contiene `manifest.json`).
4. Abre tu aplicación, pulsa F12 y elige la pestaña **Ragnos**. Si no la ves, está en el menú **»**. Si las herramientas ya estaban abiertas, ciérralas y ábrelas de nuevo.

No borres ni muevas la carpeta: Chrome lee la extensión desde ahí. Para actualizarla, descarga la versión nueva en la misma carpeta y pulsa el botón de recargar de la extensión en `chrome://extensions`. Si tenías una versión anterior a la 0.4.0, quítala y cárgala de nuevo: su identificador cambió.

En Microsoft Edge los pasos son los mismos, desde `edge://extensions`.

## Peticiones { #peticiones }

Mientras DevTools está abierto, el panel anota las peticiones de tu aplicación con el nombre que tienen en Ragnos: «Clientes · Guardar» en lugar de `formProcess`. Las que fallaron llevan una ✗, y la pestaña muestra cuántas son. Elige una para ver:

- **Qué pasó.** Los campos que no pasaron la validación con su mensaje, o el error 500 con el archivo y la línea.
- **¿Por qué no lo veo?** El grupo del usuario, qué acciones le permite `setPermissions()`, qué grupos exige `checkUserInGroup()`, si `_filters()` puede ocultar registros y si hay una búsqueda o un filtro activo.
- **Enviado.** Los valores del formulario. Las contraseñas, los tokens y las cookies aparecen como •••.
- **Consultas SQL.** Las que hizo Ragnos, con su tiempo. Las que leen la estructura de las tablas van aparte, plegadas.

![Un 403 explicado: el usuario es del grupo INVITADO y la página exige Administrador](img/devtools-access.jpg)

### Copiar para la IA

El botón **Copiar para la IA** prepara un resumen de la petición para pegarlo en un asistente: qué se pidió, qué falló, las reglas de los campos, los permisos y las consultas. En lugar de los datos lleva `?`, así que sirve para pedir ayuda sin compartir información de tus clientes.

Si el problema depende de un valor, marca **Incluir datos al copiar**. Las contraseñas, los tokens y las cookies siguen ocultos.

!!! note "Revisa antes de pegar"

    Los mensajes que escribe tu propio código, por ejemplo en un hook, pueden citar datos con palabras que la extensión no reconoce. Dale una lectura al texto antes de compartirlo.

### Enviar a PyroStudio

Cada consulta tiene un botón **Enviar a PyroStudio**, que la abre en una pestaña de [PyroStudio](pyrostudio.md) con sus saltos de línea y comentarios. PyroStudio se abre si estaba cerrado y nunca ejecuta la consulta por su cuenta: la revisas y decides.

Hace falta PyroStudio 2.0 o posterior, con **Configuración > Editor SQL > Recibir consultas del navegador** activado. No se envían las consultas recortadas ni las que tienen valores ocultos, porque ya no son la consulta original.

## Archivo ayudante { #ayudante }

Las consultas SQL, los permisos y las líneas de tu código no viajan en las respuestas de Ragnos. Para que la extensión los muestre, agrega un archivo a tu proyecto:

1. Copia `helper/RagnosDevtools.php`, de la carpeta de la extensión, a `app/Config/`.
2. Al final de `app/Config/Events.php` agrega:

    ```php
    if (ENVIRONMENT === 'development') {
        require_once __DIR__ . '/RagnosDevtools.php';
    }
    ```

3. Recarga tu aplicación con DevTools abierto.

Funciona con MySQL, MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server, y también con [CodeIgniter Shield](../avanzado/autenticacion_integrada.md). Agrega alrededor de un milisegundo a cada petición.

Está hecho para no revelar nada fuera de tu equipo:

- No hace nada en producción, aunque olvides quitarlo, ni para visitantes de internet, aunque el servidor haya quedado en `development`.
- Cada anotación solo la puede leer la sesión que la creó. Las demás reciben un 404.
- No guarda lo que se envió en los formularios. En las consultas que mencionan contraseñas, tokens u otros secretos, todos los valores aparecen como `?`.
- Guarda como máximo 100 anotaciones, durante una hora, en `writable/ragnos-devtools/`.

## El campo elegido { #campo }

En el panel **Elementos** de DevTools elige un campo de un formulario y abre la ficha **Ragnos**, junto a *Styles* (si no la ves, está en el menú **»**). Muestra el nombre del campo, su tipo, sus reglas, el último error que tuvo al guardar y la línea del controlador donde se declara.

![Ficha Ragnos con el tipo, las reglas y la línea donde se declara el campo Descripción](img/devtools-field.jpg)

## Módulos { #modulos }

![Pestaña Módulos, con los módulos de la demo y los campos de Líneas](img/devtools-panel.jpg)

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
- El único permiso que declara es *comunicarse con aplicaciones nativas*, para **Enviar a PyroStudio**. Solo se usa al pulsar ese botón.
- La pestaña **Peticiones** lee lo que DevTools ya registró. La extensión solo consulta por su cuenta cuando pulsas un botón o abres el detalle de una petición o de un campo, y siempre para leer: no crea, modifica ni borra registros.
- Lo anotado queda en la memoria de DevTools y se pierde al cerrarlo. No envía datos a terceros. Está todo en la [política de privacidad](devtools-privacidad.md).

## Idioma

El panel está en español, inglés y portugués, y usa el idioma de Chrome; en cualquier otro idioma aparece en inglés. Los nombres de los módulos y las etiquetas salen de tu aplicación, en el idioma que ella use.

## Si algo no funciona

| Mensaje | Qué revisar |
|---|---|
| *No se puede leer esta pestaña* | La pestaña no tiene una página web abierta (por ejemplo, `chrome://extensions`). Abre tu aplicación y pulsa **Detectar**. |
| *No se encontró …/api/openapi.json* | La URL base no es la de la aplicación, o faltan en `app/Config/Routes.php` las rutas del grupo `api`. |
| *La aplicación no muestra la descripción de su API* | En producción, inicia sesión como administrador. También puede estar desactivada con `$Ragnos_openapi_enabled`. |
| *Las consultas y los permisos de esta petición ya no están* | Pasó más de una hora, o cerraste la sesión con la que se hizo. Repite la acción. |
| *Para ver también las consultas SQL…, agrega el archivo ayudante*, y ya lo agregaste | Revisa que `CI_ENVIRONMENT` sea `development` y que abras la aplicación por su dirección local. |
| *Abre PyroStudio y activa…* | PyroStudio no está instalado, es anterior a la 2.0 o falta activar **Recibir consultas del navegador**. |
| *PyroStudio todavía no autoriza esta extensión* | Actualiza PyroStudio. |
| *Solo se puede explorar el sitio de la pestaña abierta* | Escribiste la URL de otro sitio. Ábrelo primero en la pestaña. |
