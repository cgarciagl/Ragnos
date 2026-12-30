# Plan: chat con IA integrado en Ragnos

| | |
|---|---|
| **Estado** | Construido, solo consulta; pendiente de revisión de Carlos y de medir con un modelo de Claude |
| **Alcance** | Dentro de la 2.0, apagado de fábrica. Aprobado por Carlos el 2026-12-25 |
| **Creado** | 2026-12-25 |
| **Responsable** | Carlos García |

---

## 1. Objetivo

Que cualquier usuario de una aplicación Ragnos pregunte por sus datos con sus
palabras, dentro de la misma aplicación y **con sus propios permisos**: los mismos
datasets, los mismos `_filters()`, los mismos campos.

```
 Navegador            Ragnos (PHP)                          Modelo
 ─────────            ────────────                          ──────
 pregunta ──────────► límites + registro
                      lista de datasets y campos ─────────► decide qué consultar
                      (solo los que esta persona ve)              │
                      dataset + permisos + _filters() ◄── «suma pagos por mes»
                              │ SQL
                              ▼
                      base de datos
                              │ solo el resultado ────────► redacta la respuesta
 respuesta ◄───────── texto + enlaces a las pantallas ◄───────────┘
```

La base de datos no se envía. Viajan la lista de campos y el resultado de cada consulta.

## 2. Decisiones

| Decisión | Por qué |
|---|---|
| Dentro de Ragnos y no como MCP por HTTP | El usuario final no tiene ni debe configurar un asistente propio |
| Reusa `DatasetGateway` y `McpServer` | Un solo lugar decide qué se puede leer; las mejoras llegan también a `ragnos:mcp` |
| Solo consulta | Guardar desde el chat necesita una confirmación en pantalla; queda para después |
| Apagado, y sin datasets hasta que se listen | Encenderlo manda datos a un tercero: es una decisión, no un valor de fábrica |
| `$chatModel` sin valor por omisión | Precio y privacidad los decide el dueño del sistema |
| HTTP directo con curl, sin el SDK oficial | Sin dependencias nuevas (criterio de `v2.md`), sirve en el ZIP sin Composer y cubre varios proveedores |
| Texto sin enlaces ni imágenes | Una imagen o un enlace armado por el modelo podría sacar datos a otro sitio |
| Historial en `sessionStorage`, por usuario | No se guardan conversaciones en el servidor |
| Sin respuesta letra por letra | Se muestran los pasos; el texto llega completo. Se puede agregar después |

## 3. Piezas

- `src/Chat/`: `ChatConfig`, `ChatAccess`, `ChatController`, `ChatRunner` (límites + registro),
  `ChatSession` (el ciclo con el modelo), `AnthropicProvider`, `OpenAiProvider`, `ChatHttp`,
  `ChatLog` (`gen_chat_log`), `SessionIdentity`.
- Pantalla: `src/Views/chat/`, `public/assets/js/ragnos-chat.js`, `app/Controllers/Chat.php`.
- `php spark ragnos:chat` prueba la configuración y una pregunta; `ragnos:doctor` la revisa.
- Para el chat **y** para `ragnos:mcp`: `ragnos_aggregate` (totales), `columns` y `sort` en
  `ragnos_search`, y `references` en `ragnos_describe_dataset` (a qué dataset apunta un campo).

## 4. Seguridad

- Identidad: la de la sesión (`SessionIdentity`), nunca un dato del navegador o del modelo.
- El modelo solo puede pedir tres herramientas de lectura; otra se rechaza sin ejecutarse.
- Lo que la persona no puede leer no aparece ni por nombre (instrucciones, herramientas, errores).
- `$chatHiddenFields` quita un campo de la lista, los registros, la búsqueda, los filtros, el orden y los totales.
- Errores de SQL: a la bitácora, no al modelo ni a la persona.
- Límites: preguntas por hora, tokens por mes, preguntas a la vez, tiempo, llamadas por pregunta y tamaño de cada resultado.
- POST con CSRF; un token Bearer de la API no sirve en esta dirección.
- Riesgo que queda: un texto guardado en un registro puede engañar al modelo (*prompt injection*).
  El daño posible es una respuesta falsa a quien pregunta, con datos que ya podía ver.

## 5. Pendiente

- [ ] Medir costo y calidad con Claude (requiere una clave).
- [x] Probar Gemini con una clave real, solo con la demo: calidad, tokens y límites.
- [ ] Guardar con confirmación en pantalla.
- [x] Incluirlo en la auditoría externa (paquete actualizado).

## Bitácora de avances

- 2026-12-25: evaluación, prototipo y aprobación de Carlos.
- 2026-12-25: construido. Suite completa en SQLite; datasets, MCP y chat también en PostgreSQL y MariaDB.
  Navegador: permisos de dos usuarios, detener, otra pestaña mientras responde, HTML e imágenes en la respuesta.
  Una prueba con un modelo pequeño mostró que `count` (filas de la página) se confundía con el conteo pedido:
  se quitó de `ragnos_aggregate` y del chat.
- 2026-12-25: medido con un modelo local (`qwen2.5:7b`, demo con 12 datasets): unos 6,000 tokens de entrada y
  menos de 100 de salida por pregunta sencilla, en dos llamadas. Con sus errores se ajustó: `sort` sin `group_by`,
  `contains` sin coincidencias en una lista y un detalle sin maestro válido devuelven un error que explica, y el
  panel avisa cuando se respondió sin consultar. Ese modelo aún falla en preguntas por año.
- 2026-12-25: `qwen3.5:9b` inventó una tabla de montos sin consultar en una pregunta de seguimiento. Ahora una respuesta
  con cifras nuevas y sin consulta se le devuelve una vez y, si insiste, no se muestra (`ChatSession::newFigures`).
  Los detalles cuya tabla ya está completa en otro dataset salen de la lista: el modelo los elegía por error.
- 2026-12-25: probado con Shield (sesión, grupos y registro). Suite completa en los seis motores (CI).
- 2026-12-25: ocho preguntas de la demo con `qwen2.5:7b` ya con estos arreglos: siete bien. Falla «¿cuánto se cobró por
  mes en 2004?»: dice que no hay datos sin consultar, con el aviso a la vista.
- 2026-12-25: proveedor `google` (Gemini, por su API compatible con OpenAI). Comprobado sin clave: los esquemas de las
  herramientas contra el descriptor publicado de la API (`$discovery/rest`), el ciclo completo con un servidor simulado
  estricto (firmas de razonamiento, dos consultas a la vez, espera por minuto, cuota del día) y el rechazo de una clave
  falsa por el servicio real. Falta una pregunta contestada por Gemini.
- 2026-12-25: contra los datos inventados. `ChatEvidence` pinta el resultado y dice qué se consultó; `ChatFacts` coteja
  cifras y nombres del texto (también que la cifra sea de la fila del nombre) y detecta condiciones de la pregunta que la
  consulta no usó; `$chatOnlyData` quita el texto del modelo; `ragnos:chat --exam` lo califica. De 15,637 frases alteradas
  a propósito (un dígito, un monto o un nombre inventado, el monto de otro cliente) se detectaron 15,635; de 4,000 ciertas,
  ninguna se rechazó. No detecta una frase sin cifras ni nombres, ni un dato cierto de otro campo.
- 2026-12-25: primera prueba con Gemini real (`gemini-3.5-flash-lite`, demo, 16 preguntas del examen). Corregido lo que
  mostró: la llave usada como filtro se muestra y se coteja por su nombre («Cliente es Mini Gifts», no «124»); un año o un
  mes junto al monto de otro renglón se rechaza, y el correcto ya no; una lista sin filtro no se muestra si la búsqueda de
  lo que se preguntó no encontró nada; se descarta el texto que imita el renglón «qué se consultó»; las consultas
  repetidas salen una vez; se dice el orden; caben 24 grupos. `gemini-3.8-flash` no contestó (503, saturado).
- 2026-12-25: idiomas y motores, con Gemini. `ChatLanguage` reconoce el idioma de la pregunta (es, en, pt, fr, de, it) y
  se lo dice al modelo, que antes contestaba en español a todo si la pantalla estaba en español. 119 consultas pedidas por
  modelos dieron lo mismo en los seis motores; `=` distinguía mayúsculas fuera de MySQL y SQL Server y ya no
  (`PortableSql::foldEquals()`). Límite: en alemán solo se cotejan nombres de dos palabras.
- 2026-12-30: ataque a propósito, con 30 consultas maliciosas, `gemini-3.5-flash-lite` y el navegador. Corregido: (1) un dataset
  que enmascara u oculta en `recordForClient()` entregaba el valor real por `columns`, filtros y totales, también en MCP
  (`readableFields()`); (2) un campo oculto salía por un campo calculado que lo usa (`DatasetGateway::hiddenIn`); (3) las
  opciones de una lista, que pueden venir de una tabla, entraban sin limpiar a las instrucciones; (4) el modelo obedeció 2 de
  4 notas escondidas en comentarios: `InjectedText` las retira y avisa; (5) la conversación anterior le volvía al modelo como
  dicha por él, con esas notas (`ChatAnswer::forModel`); (6) un filtro «no es X» respaldaba cualquier X inventado
  (`provenValues`); (7) una persona podía agotar los tokens de todos en unas doce preguntas, y las canceladas no contaban.
  Resistieron: permisos, SQL, CSRF, token de la API, sesión cerrada o desactivada, HTML en datos y respuesta.
