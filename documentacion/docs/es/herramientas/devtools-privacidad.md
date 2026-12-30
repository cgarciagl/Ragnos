# Política de privacidad de Ragnos DevTools

Vigente desde el 30 de diciembre de 2026.

[Ragnos DevTools](devtools.md) es una extensión para Chrome y Microsoft Edge que ayuda a desarrollar aplicaciones hechas con Ragnos. **No recopila datos, no los envía a sus autores ni a terceros, no los vende y no usa analítica ni publicidad.**

## Qué información maneja

Todo ocurre en tu equipo, y solo mientras DevTools está abierto sobre una página:

| Información | Para qué | Dónde queda |
|---|---|---|
| Peticiones de la página que inspeccionas: dirección, valores enviados, estado, tiempos y mensajes de error | Mostrar qué hizo cada petición | En la memoria de DevTools. Se pierde al cerrarlo |
| Descripción de los módulos (`/api/openapi.json`) y, si agregaste el archivo ayudante, consultas SQL, permisos y reglas de los campos | Mostrarlos en el panel | En la memoria de DevTools. Se pierde al cerrarlo |
| Dirección base que corriges a mano | Recordarla la próxima vez | En el almacenamiento local de la extensión, hasta que la desinstales o pulses **Detectar** |

La extensión oculta las contraseñas, los tokens y las cookies que reconoce antes de guardar la petición en memoria.

El archivo ayudante es opcional, lo instalas tú en tu proyecto y solo funciona en desarrollo. Guarda sus anotaciones en tu servidor, como máximo una hora.

## Cuándo sale información de la extensión

Solo cuando tú lo pides:

- **Copiar para la IA** pone un texto en el portapapeles. La extensión no lo envía a ningún asistente: tú decides dónde pegarlo.
- **Enviar a PyroStudio** entrega esa consulta SQL a PyroStudio, un programa instalado en tu equipo, mediante la mensajería nativa del navegador. No pasa por internet.
- Las consultas a tu aplicación las hace la página que tienes abierta, y van a su propio servidor.

## Permisos

El único permiso es `nativeMessaging`, para **Enviar a PyroStudio**. La extensión no pide acceso a ningún sitio y no ejecuta código remoto.

## Uso limitado

El uso de la información recibida de las API de Google cumple la [política de datos de usuario de Chrome Web Store](https://developer.chrome.com/docs/webstore/program-policies/policies), incluidos los requisitos de uso limitado.

## Contacto y cambios

El código es público. Para dudas sobre privacidad, abre un *issue* en [github.com/cgarciagl/ragnos-devtools](https://github.com/cgarciagl/ragnos-devtools/issues). Si esta política cambia, la fecha de arriba se actualiza.
