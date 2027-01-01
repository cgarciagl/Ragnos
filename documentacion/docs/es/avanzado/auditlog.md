# Registro de Auditoría (Audit Log)

El framework Ragnos incluye un sistema nativo y automático para registrar los cambios realizados en los datos de las entidades. Este sistema permite rastrear quién realizó una acción, cuándo, desde qué dirección IP y qué datos específicos fueron modificados, proporcionando una trazabilidad completa de las operaciones.

## Configuración

### Uso en Datasets (RDatasetController)

!!! success "Activado por defecto"

    Todas las clases que extienden de `RDatasetController` tienen el registro de auditoría **activado automáticamente**.

Si desea **desactivar** la auditoría para un dataset específico (por ejemplo, para tablas temporales o de movimientos masivos donde no se requiere trazabilidad), puede utilizar el método `setEnableAudit(false)` dentro del constructor.

**Ejemplo:**

```php
class Logstemporales extends RDatasetController
{
    public function __construct()
    {
        parent::__construct();

        $this->setTableName('logs_temp');
        $this->setIdField('id');

        // ❌ Desactivar auditoría para este controlador
        $this->setEnableAudit(false);

        // ... resto de configuración
    }
}
```

### Lo que no se registra

La auditoría la escribe el guardado del dataset: el formulario, la API, la importación, las acciones masivas y el servidor MCP. Lo que escribes por otro camino **no queda registrado**:

- Un modelo propio de CodeIgniter (`$modelo->insert()`, `update()`, `delete()`).
- El Query Builder o SQL directo (`db_connect()->table(...)->update(...)`), también dentro de un hook.
- Los cambios hechos fuera de la aplicación, por ejemplo con un cliente de base de datos.

Si un cambio debe quedar en la bitácora, hazlo a través del dataset.

## Funcionamiento Interno

El sistema funciona a través de `Ragnos\Models\Traits\CrudOperationsTrait`. Cuando se ejecuta una acción de escritura, el sistema realiza los siguientes pasos de manera transparente:

### 1. Inserción (INSERT)

- Se ejecuta después de que el registro ha sido guardado exitosamente.
- Guarda en el log todos los datos del nuevo registro bajo la clave `new`.

### 2. Actualización (UPDATE)

- Antes de guardar, el sistema compara los valores actuales en la base de datos con los nuevos valores enviados.
- Solo si hay diferencias reales, se procede a guardar el log.
- **Optimización**: Se registra un JSON que contiene únicamente los campos que cambiaron, con su valor anterior (`old`) y el nuevo (`new`).

  _Ejemplo de JSON guardado:_

  ```json
  {
    "status": {
      "old": "pendiente",
      "new": "activo"
    },
    "limite_credito": {
      "old": "1000.00",
      "new": "2500.00"
    }
  }
  ```

### 3. Eliminación (DELETE)

- Antes de eliminar el registro físico, el sistema realiza una consulta para obtener los datos actuales.
- Guarda una copia completa de los datos del registro eliminado bajo la clave `deleted_data` para consultarlo después o [restaurarlo](#restaurar-un-registro-borrado). Junto a ella anota en `dataset` la clase que lo borró.

### Contraseñas, tokens y secretos

La bitácora anota que esos campos cambiaron, pero nunca su valor: guarda `••••••`. Vale para los campos de tipo `password` y para las columnas cuyo nombre contiene `pword`, `passw`, `contrase`, `senha`, `token`, `secret`, `segredo`, `totp`, `recovery` o `api_key`, también en la copia completa de una baja. Si restauras a mano un usuario borrado, ponle una contraseña nueva.

Para limpiar los valores que ya estuvieran guardados:

```bash
php spark ragnos:audit-redact --dry-run            # solo cuenta los movimientos afectados
php spark ragnos:audit-redact --fields clave,pin   # --fields: otros campos tuyos que ocultar
```

No borra movimientos, solo cambia esos valores. No se puede deshacer: respalda antes la tabla.

## Información Registrada

Para cada evento, el modelo `AuditLogModel` (tabla `gen_audit_logs`) almacena la siguiente información de contexto:

| Campo        | Descripción                                                                                                                                          |
| ------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| `user_id`    | ID del usuario que realizó la acción. El sistema resuelve automáticamente la identidad ya sea por sesión activa (Web) o por Token Bearer (API).      |
| `table_name` | Nombre de la tabla de la base de datos donde ocurrió el cambio.                                                                                      |
| `record_id`  | ID (Clave primaria) del registro afectado.                                                                                                           |
| `action`     | Tipo de operación: `INSERT`, `UPDATE` o `DELETE`.                                                                                                    |
| `changes`    | Carga útil (Payload) en formato JSON con los detalles del cambio (ver sección anterior). Se almacena con soporte Unicode para caracteres especiales. |
| `ip_address` | Dirección IP desde donde se originó la solicitud.                                                                                                    |
| `user_agent` | Información del navegador o cliente HTTP utilizado.                                                                                                  |

## Detección de Usuario (Web y API)

El mecanismo de auditoría es agnóstico al origen de la petición. El método `getCurrentUserId()` intenta resolver la identidad del actor de la siguiente manera:

1. **Sesión Web:** Verifica si existe una sesión activa de CodeIgniter (`session()->get('usu_id')`).
2. **API Token:** Si es una llamada API, inspecciona el encabezado `Authorization`. Extrae el token Bearer y busca al usuario correspondiente en la tabla `gen_usuarios`.
3. **Fallback:** Si no se identifica al usuario, se registra el ID `0` (Sistema/Anónimo).

## Explorador de auditoría

Los administradores tienen una pantalla para leer la bitácora sin escribir SQL: **Administración > Auditoría** (`/auditoria`).

![Explorador de auditoría filtrado a un cliente, con el detalle antes/después abierto](img/auditoria_explorador.jpg)

- **Filtros:** catálogo, registro, usuario, acción (alta, cambio, baja) y rango de fechas. Las listas de catálogos y usuarios solo muestran los que tienen movimientos.
- **Paginación en el servidor:** 25 movimientos por página, del más reciente al más antiguo. Sirve igual con diez filas que con un millón.
- **Detalle:** el botón *Detalle* despliega cada campo con su valor **antes** y **después**, además de la IP y el navegador. Los campos con contraseñas, tokens o secretos se muestran como `••••••`.
- **Nombres legibles:** el catálogo y los campos aparecen con el título y las etiquetas de tu dataset (*Clientes*, *Límite de crédito*), y a un lado el nombre técnico. Ragnos los obtiene leyendo `setTableName()`, `setTitle()` y las etiquetas de `addField()` en `app/Controllers`; un título o etiqueta escrito como `lang('Archivo.clave')` se muestra traducido al idioma de la interfaz, y cualquier otra cosa que no sea un texto fijo muestra el nombre de la columna.
- **Enlaces:** el usuario, el catálogo y el registro de cada fila son enlaces que filtran por ese valor.

### Restaurar un registro borrado

Cada baja tiene un botón **Restaurar**. El registro vuelve a su tabla con su misma llave y los datos que tenía al borrarlo, y la bitácora anota un alta con la marca *Restaurado*.

![Confirmación para restaurar un registro borrado](img/auditoria_restaurar.jpg)

- **Quién puede:** los administradores que abren el explorador, si el dataset les permite crear o borrar y el registro es visible con sus `_filters()`: igual que al editar o borrar, nadie restaura lo que la grilla le oculta. En un detalle los filtros no se revisan, porque dependen del maestro abierto.
- **No pisa nada:** si ya existe un registro con esa llave, no se cambia nada y la pantalla lo dice. El botón desaparece cuando el registro ya volvió.
- **Solo la baja más reciente:** si un registro se borró, volvió y se borró otra vez, vale la última copia; las anteriores tienen datos viejos.
- **Valores únicos:** si otro registro tomó mientras tanto un valor `is_unique`, no vuelve y la pantalla dice qué campo se repite. Un usuario tampoco vuelve si otra cuenta ya usa su login, aunque cambien las mayúsculas.
- **Grupos de usuarios:** un grupo vuelve con los permisos que le habías ajustado, no con los del código.
- **Contraseñas y tokens:** la bitácora no los guarda, así que quedan vacíos, o con un valor que no sirve para entrar si la columna es obligatoria. La pantalla dice cuáles hay que escribir de nuevo. Lo mismo pasa con los valores binarios (una imagen guardada en la tabla).
- **Solo ese registro:** los renglones que la base borró en cascada no pasaron por el dataset y no están en la bitácora. Si borraste el maestro y sus detalles, restaura primero el maestro.
- **Registros relacionados que ya no existen:** si la base tiene llaves foráneas, no lo deja volver y la pantalla avisa que falta el valor relacionado; restaura antes el otro registro. Sin llaves foráneas, el registro vuelve y la pantalla dice qué campos `addSearch` hay que revisar.
- **Borrado lógico:** la fila sigue en la tabla; restaurar solo quita la marca y conserva todos sus valores.
- **Archivos:** vuelve la ruta guardada; si tu código borró el archivo, no regresa.
- **Hooks:** no se ejecutan `_beforeInsert()` ni `_afterInsert()`; usa [`_afterRestore()`](hooks.md#_afterrestorerecord).

No sustituye a los respaldos: solo recupera lo que se borró desde un dataset con la auditoría activa.

### El ícono de historial en cada ficha

En el formulario de cada registro, el administrador ve un relojito gris en la esquina inferior derecha. Al pasar el mouse dice *Historial de cambios de este registro* y abre el explorador, en otra pestaña, ya filtrado a ese registro.

![Ícono de historial en la esquina del formulario](img/auditoria_icono.jpg)

- Solo lo ven los administradores; no aparece en registros nuevos ni en datasets con `setEnableAudit(false)`.
- Es solo un enlace: dibujarlo no hace consultas a la base de datos.

### Quién puede entrar

| Autenticación | Administradores |
|---|---|
| Nativa | El grupo *Administrador* (el mismo que ve el menú Administración) |
| CodeIgniter Shield | Los grupos de `RagnosConfig::$shieldAdminGroups` (por defecto `superadmin`, `admin`, `administrador`) |

Con Shield, la columna *Usuario* muestra el `username` de la tabla de usuarios de Shield. Cualquier otro usuario que abra `/auditoria` vuelve al inicio.

## Consultar el historial de un registro (API)

Todo dataset basado en `RDatasetController` expone automáticamente el endpoint `history/{id}`, que devuelve las entradas de auditoría de un registro, de la más reciente a la más antigua. Es la base ideal para construir una pestaña de "Historial de cambios" en tu interfaz o en una app externa.

```bash
curl -X GET "https://tu-dominio.com/tienda/productos/history/S10_1678" \
     -H "Accept: application/json" \
     -H "Authorization: Bearer TU_API_TOKEN"
```

Respuesta de ejemplo:

```json
{
  "data": [
    {
      "id": "152",
      "user_id": "3",
      "table_name": "products",
      "record_id": "S10_1678",
      "action": "UPDATE",
      "changes": "{\"buyPrice\":{\"old\":\"48.81\",\"new\":\"52.00\"}}",
      "ip_address": "192.168.1.20",
      "user_agent": "Mozilla/5.0 ...",
      "created_at": "2026-10-28 11:42:07"
    }
  ]
}
```

- Es un endpoint **exclusivo del modo API**: si no se envía `Accept: application/json`, responde `400` con `{"error": "API call required"}`.
- Requiere las mismas credenciales que el resto de la API.
- Aparece documentado automáticamente en la especificación OpenAPI (`GET {ruta}/history/{id}`).
- `user_id`, `ip_address` y `user_agent` solo llegan a los administradores (los mismos que pueden abrir el explorador); los demás ven qué cambió y cuándo, no quién ni desde dónde.
- `changes` solo trae los campos declarados en el dataset y su llave primaria (una baja guarda la fila completa de la tabla, pero el historial no muestra las columnas que el dataset oculta), y los valores de contraseñas, tokens y secretos llegan como `••••••`.
- El campo `changes` es un JSON en texto; decodifícalo en el cliente (`JSON.parse`) para mostrar el antes y el después.
