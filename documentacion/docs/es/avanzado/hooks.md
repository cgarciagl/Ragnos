# Hooks y ciclo de vida en Ragnos

En Ragnos, los **hooks** permiten ejecutar lógica personalizada en distintos momentos del ciclo de vida de un dataset.
Son el mecanismo principal para **extender comportamiento** sin romper el modelo declarativo.

Los hooks se definen como métodos públicos dentro del controlador que extiende `RDatasetController`, igual que en la clase base. Si los declaras `protected`, PHP detiene la aplicación con un error fatal, porque un método heredado no puede ser menos visible que el original.

!!! info "Concepto Clave"

    El controlador **no implementa el CRUD** manualmente. Ragnos se encarga de la operación de base de datos, y tú solo "te enganchas" (hook) en los puntos clave para inyectar tu lógica de negocio.

---

## Ciclo de Vida Visual

Entender el flujo de ejecución es crucial para saber dónde colocar tu lógica.

```mermaid
graph TD
    A["Petición del Usuario"] --> B{"Validación de Campos"}
    B -- Fallo --> Z["Mostrar Error"]
    B -- Éxito --> C{"¿Existe Hook _before*?"}
    C -- Sí --> D["Ejecutar _before*( )"]
    D -- "raise( )" --> Z
    C -- No --> E["Operación en Base de Datos"]
    D -- Éxito --> E
    E --> F{"¿Operación Exitosa?"}
    F -- No --> Z
    F -- Sí --> G{"¿Existe Hook _after*?"}
    G -- Sí --> H["Ejecutar _after*( )"]
    G -- No --> J["COMMIT"]
    H -- Éxito --> J
    H -- "raise( ) o error" --> R["ROLLBACK de todo"]
    R --> Z
    J --> I["Respuesta Exitosa"]
```

---

## Hooks disponibles

Ragnos expone los siguientes hooks, todos opcionales:

| Hook              | Momento de ejecución              |
| ----------------- | --------------------------------- |
| `_beforeInsert()` | Antes de insertar un registro     |
| `_afterInsert()`  | Después de insertar un registro   |
| `_beforeUpdate()` | Antes de actualizar un registro   |
| `_afterUpdate()`  | Después de actualizar un registro |
| `_beforeDelete()` | Antes de eliminar un registro     |
| `_afterDelete()`  | Después de eliminar un registro   |
| `_afterRestore($record)` | Después de restaurar un registro borrado |

!!! warning "Los hooks corren dentro de la transacción"

    Ragnos abre una transacción, ejecuta `_before*`, escribe el registro y su auditoría, ejecuta `_after*` y solo entonces confirma (COMMIT). Por eso:

    - Lo que escribas en la base dentro de un hook se deshace si algo falla después: no quedan datos a medias.
    - Un `raise()` (o una excepción, o una consulta que falla) en `_after*` también deshace el registro recién escrito.
    - Lo que sale de la base (correos, llamadas a otras APIs, archivos) **no** se deshace. Hazlo al final de `_after*`, cuando todas tus escrituras terminaron bien, o déjalo en una cola.

    Si una consulta falla, Ragnos muestra un mensaje claro en lugar del error técnico, igual en MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird y SQL Server: llave foránea ("No se puede eliminar: hay otros registros que dependen de este." / "Uno de los valores relacionados no existe en su catálogo."), valor duplicado, `NOT NULL`, texto demasiado largo, número fuera de rango o formato inválido. El detalle queda en `writable/logs/`.

---

## Herramientas y conceptos fundamentales

Antes de escribir funciones específicas, es importante conocer las herramientas que Ragnos proporciona dentro de los hooks para interactuar con los datos y el flujo de la aplicación.

### 1. Estructura básica

Los hooks de tipo `_before*` (Insert y Update) reciben por referencia el array `$data`, permitiendo modificar los valores antes de que lleguen a la base de datos. Si no necesitas modificar datos, en algunos casos puedes omitir el argumento o no usarlo.

```php
// Hook con manipulación de datos (por referencia)
public function _beforeInsert(&$data)
{
    $data['creado_el'] = date('Y-m-d');
}
```

### 2. Acceso a valores: `newValue()` y `oldValue()`

Para facilitar la lógica de negocio, Ragnos proporciona funciones helper para inspeccionar el estado de los datos:

- **`newValue('campo')`**: Valor que se está intentando guardar (payload de la petición). En un campo `addSearch` es la llave, no el texto que se ve en el formulario.
- **`oldValue('campo')`**: Valor original que ya existe en la base de datos (antes de la modificación). En `_beforeUpdate()` y `_afterUpdate()` se lee del registro guardado, no de la petición, así que puedes apoyar en él una regla de negocio. En un campo `addSearch` es la llave. Los campos calculados (`query`) no están en la tabla: vuelve a consultarlos si una regla depende de ellos.

| Helper       | Insert | Update | Delete |
| :----------- | :----: | :----: | :----: |
| `newValue()` |   ✅   |   ✅   |   ❌   |
| `oldValue()` |   ❌   |   ✅   |   ✅   |

!!! tip "ID recién insertado en `_afterInsert()`"

    Después de un insert, `newValue('<llave primaria>')` devuelve el ID generado. Ragnos lo expone con el helper `setInputOverride()` en lugar de escribir en `$_POST`. Si necesitas que tus propios hooks compartan un valor calculado con el resto del guardado, usa `setInputOverride('campo', $valor)`; los valores se descartan al iniciar cada guardado.

### 3. Detección de cambios: `fieldHasChanged()`

Útil especialmente en actualizaciones para ejecutar acciones solo si un campo específico ha sido modificado.

```php
if (fieldHasChanged('status')) {
    // Enviar notificación de cambio de estatus
}
```

La API y el servidor MCP permiten enviar **solo los campos que cambian**. Un campo que la petición no menciona no cambió, así que `fieldHasChanged()` responde `false`:

| La petición trae | `fieldHasChanged('status')` |
| :--------------- | :-------------------------: |
| `status` con otro valor (o vacío) | `true` |
| `status` con el mismo valor | `false` |
| Otros campos, sin `status` | `false` |
| Un archivo nuevo o la orden de borrarlo (campos de archivo) | `true` |

!!! warning "No compares `newValue()` con `oldValue()` a mano"

    `newValue('status')` devuelve `null` cuando el campo no viene en la petición. `newValue('status') !== oldValue('status')` funciona en el formulario, que envía todos los campos, pero en una actualización parcial por la API ve un cambio que no existe. `fieldHasChanged()` ya distingue los dos casos.

### 4. Interrupción segura: `raise()`

Si necesitas detener una operación debido a una regla de negocio, usa `raise()`. Esto detiene el proceso y muestra un mensaje de error al usuario, evitando que la operación CRUD continúe.

```php
if (oldValue('locked') == 1) {
    raise('No se puede modificar un registro bloqueado.');
}
```

!!! tip "Nota de Diseño"

    `raise()` es preferible a `throw new Exception` para errores de validación lógica ("Soft errors") que el usuario debe corregir.

!!! note "Refactorización y Organización"

    Aunque Ragnos **no te obliga** a crear clases externas para las funciones de los hooks (puedes escribir la lógica directamente en el controlador), si las **reglas de negocio son suficientemente complejas**, es conveniente y recomendable refactorizarlas en **Modelos**, **Librerías** o **Servicios** dedicados. Esto ayuda a mantener el código organizado, reutilizable y más fácil de mantener.

---

## Hooks de Inserción

Estos hooks se ejecutan durante la creación de nuevos registros.

### `_beforeInsert(&$data)`

Se ejecuta **antes** del INSERT. Recibe `$data` por referencia.

**Usos comunes:**

- Inicializar valores automáticos (fechas, UUIDs).
- Normalizar datos (mayúsculas, formatos).
- Validaciones personalizadas del payload.

```php
public function _beforeInsert(&$data)
{
    // Asignar fecha de creación manual
    $data['created_at'] = date('Y-m-d H:i:s');

    // Forzar mayúsculas en el RFC
    if (isset($data['rfc'])) {
        $data['rfc'] = strtoupper($data['rfc']);
    }
}
```

!!! tip "El siguiente número"

    Con una columna que es llave primaria o tiene índice único, el hook puede calcular el consecutivo con `MAX + 1`. Si otra persona toma ese número un instante antes, Ragnos deshace el intento y vuelve a llamar a `_beforeInsert()`. Por eso este hook puede ejecutarse más de una vez en un mismo guardado: deja los correos y las llamadas externas para `_afterInsert()`.

### `_afterInsert()`

Se ejecuta **después** de un INSERT exitoso, todavía dentro de la transacción.

**Usos comunes:**

- Escribir registros relacionados (con el ID recién generado).
- Envío de notificaciones de bienvenida (al final del hook: no se pueden deshacer).

```php
public function _afterInsert()
{
    // newValue() con la llave primaria devuelve el ID recién generado
    log_message('info', 'Nuevo usuario registrado con ID ' . newValue('usu_id'));
}
```

---

## Hooks de Actualización

Estos hooks gestionan la modificación de registros existentes. Es donde reside la mayor parte de la lógica de negocio compleja.

### `_beforeUpdate(&$data)`

Se ejecuta **antes** del UPDATE. Recibe `$data` con los campos a actualizar.

**Usos comunes:**

- Validaciones de transición de estados.
- Registrar metadatos de edición (`updated_by`).
- Protección de campos críticos.

```php
public function _beforeUpdate(&$data)
{
    // Registrar quién modificó el registro
    $data['updated_by'] = session('user_id');

    // Validar regla de negocio: No reabrir tareas completadas
    if (oldValue('status') === 'completed' && newValue('status') === 'pending') {
        raise('No se puede reabrir una tarea completada.');
    }
}
```

### `_afterUpdate()`

Se ejecuta **después** de un UPDATE exitoso, todavía dentro de la transacción.

**Usos comunes:**

- Invalidar cache.
- Recalcular datos dependientes en otras tablas.

```php
public function _afterUpdate()
{
    // Si cambió el límite de crédito, invalidar el cache de estados de cuenta
    if (fieldHasChanged('creditLimit')) {
        \Config\Services::cache()->delete('estadosdecuenta');
    }
}
```

---

## Hooks de Eliminación

Gestionan el borrado de información.

### `_beforeDelete()`

Se ejecuta **antes** del DELETE.

**Usos comunes:**

- Validar dependencias (integridad referencial manual).
- Evitar borrado de registros del sistema.

```php
public function _beforeDelete()
{
    // Proteger al usuario Administrador (ID 1)
    if (oldValue('usu_id') == 1) {
        raise('No se puede eliminar al usuario administrador principal.');
    }

    // Verificar relaciones manualmente (por ejemplo, pedidos capturados por el usuario)
    $pedidos = db_connect()->table('pedidos')
        ->where('usuario_id', oldValue('usu_id'))
        ->countAllResults();

    if ($pedidos > 0) {
        raise('No se puede eliminar el registro porque tiene datos asociados.');
    }
}
```

### `_afterDelete()`

Se ejecuta **después** del DELETE, todavía dentro de la transacción.

**Usos comunes:**

- Limpieza de archivos adjuntos (imágenes, documentos), al final del hook: un archivo borrado no regresa si la transacción falla.
- Logs de actividad.

```php
public function _afterDelete()
{
    log_message('info', 'Registro eliminado correctamente.');
}
```

### `_afterRestore($record)`

Se ejecuta cuando un administrador [restaura un registro borrado](auditlog.md#restaurar-un-registro-borrado) desde la auditoría, dentro de la transacción. `$record` es la fila que volvió a la tabla. Los hooks de alta **no** se ejecutan, para no darle otro número ni contarlo dos veces: repite aquí lo que deshizo tu `_afterDelete()`. Con `raise()` se cancela la restauración.

```php
public function _afterRestore(array $record)
{
    $this->actualizarTotal($record['orderNumber']);
}
```

---

## Caso de Estudio: Cifrado de Contraseñas

Este ejemplo real muestra cómo combinar hooks para gestionar contraseñas de usuarios de forma segura.

```php
// Al crear, SIEMPRE se cifra la contraseña
public function _beforeInsert(&$userData)
{
    $userData['usu_pword'] = \App\Libraries\Passwords::hash($userData['usu_pword']);
}

// Al editar, SOLO se cifra si el usuario escribió una nueva contraseña
public function _beforeUpdate(&$userData)
{
    if (isset($userData['usu_pword'])) {
        $userData['usu_pword'] = \App\Libraries\Passwords::hash($userData['usu_pword']);
    }
}
```

**Explicación:**

1. En `_beforeInsert`, la contraseña siempre viene en texto plano, así que se cifra incondicionalmente.
2. En `_beforeUpdate`, la contraseña solo llega en `$userData` si el usuario escribió una nueva: un campo de tipo `password` nunca envía el hash al formulario y, si se deja vacío, no se toca. Por eso basta con `isset()`; `fieldHasChanged()` no sirve aquí: si la petición trae la contraseña vacía, la compara con el hash guardado, la da por cambiada y cifrarías una clave vacía.
3. `Passwords::hash()` usa `password_hash()` de PHP (bcrypt). Las cuentas creadas con versiones anteriores de Ragnos (md5) siguen funcionando y su hash se actualiza solo en su siguiente inicio de sesión.

---

## Hooks de Interfaz (UI)

Ragnos permite intervenir también en la interfaz visual generada.

### `_customFormDataFooter($id)`

Inserta HTML o scripts al pie del formulario de edición. Recibe el identificador del registro que se está editando.

```php
protected function _customFormDataFooter($id)
{
    // Retornamos una vista parcial
    return view('tienda/detalle_pedidos', ['orderId' => $id]);
}
```

En un registro nuevo, `$id` vale `'new'`; devuelve `''` si no hay nada que mostrar todavía.

**En un maestro con detalles**, el footer no se apila debajo de las pestañas: se convierte en la primera pestaña, **Resumen**, antes de los detalles (ver [Maestro-detalle](../datasets/maestro-detalle.md#el-footer-como-primera-pestana)). Para cambiar la etiqueta o volver al comportamiento anterior:

```php
$this->setFooterTab('Estadísticas'); // otra etiqueta
$this->setFooterTab(false);          // debajo del formulario, como sin detalles
```

---

## Buenas prácticas

!!! success "Recomendado"

    **Mantén los hooks pequeños:** La lógica compleja debe ir a Servicios o Librerías.

    **Documenta efectos secundarios:** Si un hook altera otra tabla, deja un comentario claro.

    **Usa `raise()`** para errores de validación en lugar de excepciones duras.

!!! fail "A evitar"

    **No reemplaces el controlador:** Los hooks son para _extender_, no para reescribir el flujo CRUD.

    **Cuidado con el SQL manual:** Intenta usar los modelos siempre que sea posible.

---

## Filosofía

Los hooks en Ragnos permiten **extender sin romper**:

- **Desacoplamiento:** No acoplan lógica de negocio dura al mecanismo CRUD genérico.
- **Declarativo:** Mantienen el enfoque de configuración sobre programación.
- **Mantenibilidad:** Separan claramente la responsabilidad "Qué guardar" de "Qué hacer cuando se guarda".

!!! quote "Filosofía Ragnos"

    **En Ragnos, los hooks no controlan el flujo: reaccionan al dominio.**
