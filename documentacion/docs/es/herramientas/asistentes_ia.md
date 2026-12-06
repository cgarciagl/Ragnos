# Ragnos con asistentes de IA

Cursor, GitHub Copilot, Claude Code y otros asistentes escriben mucho mejor código Ragnos cuando saben cómo funciona el framework. Sin ese contexto suelen hacer lo que harían en cualquier proyecto PHP: escribir modelos, formularios y acciones de guardado que en Ragnos **sobran**, o inventar métodos que no existen.

Por eso cada proyecto Ragnos (ZIP o Composer) ya trae las instrucciones para ellos. No tienes que configurar nada.

## Qué archivos trae tu proyecto

| Archivo | Quién lo lee |
| :-- | :-- |
| `ai/ragnos-guide.md` | La guía completa para asistentes: datasets, campos, `addSearch`, hooks, modo API, errores comunes. Los demás archivos apuntan aquí. |
| `AGENTS.md` | Claude Code, Codex, Cursor y otros agentes que siguen la convención `AGENTS.md`. |
| `CLAUDE.md` | Claude Code (remite a `AGENTS.md`). |
| `.cursor/rules/ragnos.mdc` | Cursor (regla siempre activa para `app/`). |
| `.github/copilot-instructions.md` | GitHub Copilot en VS Code y en GitHub. |

```
            ai/ragnos-guide.md   (una sola fuente)
          ┌─────────┬─────────┬──────────────┐
          ▼         ▼         ▼              ▼
     AGENTS.md  CLAUDE.md  .cursor/rules  .github/copilot-instructions.md
```

La guía está en inglés porque es el idioma en el que mejor rinden los asistentes; te responderán en español si les escribes en español. Puedes agregar tus propias reglas (por ejemplo, convenciones de nombres de tu empresa) al final de `AGENTS.md`.

## En el sitio web

- `https://ragnos.build/llms.txt`: mapa de la documentación para modelos de lenguaje.
- `https://ragnos.build/llms-full.txt`: la misma guía de `ai/ragnos-guide.md` en una sola página, útil para pegarla en un chat o dársela a una herramienta que no ve tu proyecto.

## Cómo pedirle cosas al asistente

Lo que mejor funciona es pedir en términos de datasets:

> Crea el dataset `Escuela/Alumnos` para la tabla `alumnos`. La matrícula es la llave y la escribe el usuario. `grupo_id` se busca en `Escuela/Grupos`. El estado es un dropdown con Activo y Baja. Muestra en la grilla nombre, grupo y estado.

> En `Escuela/Calificaciones`, impide guardar una calificación mayor a 10 y, si el alumno está dado de baja, muestra un error.

Para empezar desde una tabla existente, genera primero el controlador con `php spark ragnos:make` y pídele al asistente que lo afine; así parte de los tipos y la llave que Ragnos detectó.

!!! tip "Revisa siempre lo que genera"

    El asistente puede equivocarse. Señales de que no siguió la guía: crea un modelo para un dataset, escribe un método `save()`, usa `$_POST` o se le olvida `checkLogin()`. Pídele que lo rehaga "siguiendo ai/ragnos-guide.md".

## Mantener la guía al día

Si actualizas Ragnos, copia también la carpeta `ai/` y los archivos de la tabla de arriba de la nueva versión (ver [Actualizar Ragnos](../fundamentos/actualizacion.md)). La suite de pruebas de Ragnos revisa que cada método, función y comando que menciona la guía exista de verdad.

## Conectar el asistente a tus datos

Además de ayudarte a escribir código, un asistente puede consultar (y, si lo permites, modificar) los datos de tu aplicación con el [servidor MCP](mcp.md): `php spark ragnos:mcp --no-header --user=admin`.
