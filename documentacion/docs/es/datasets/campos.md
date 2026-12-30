# Tipos de campo soportados en Ragnos

En Ragnos, los campos de un dataset se definen mediante el método `addField()`. Este método es parte fundamental de la configuración de un [RDatasetController](datasets.md).
Cada campo es una **descripción declarativa** de cómo un atributo del dominio:

- Se valida
- Se muestra en formularios
- Se muestra en grillas
- Se persiste (o no) en base de datos

Ragnos utiliza esta metadata para generar automáticamente formularios, validaciones, listados y comportamiento CRUD.

---

## 1. Estructura general de `addField()`

```php
$this->addField('nombreCampo', [
    'label' => 'Etiqueta visible',
    'rules' => 'reglas|de|validacion',
    'type'  => 'tipo',
    'query' => 'expresion SQL'
]);
```

### Parámetros comunes

| Parámetro | Descripción                            |
| --------- | -------------------------------------- |
| `label`   | Texto visible en formularios y grillas |
| `rules`   | Reglas de validación (CI4 + Ragnos)    |
| `type`    | Tipo de campo (opcional)               |
| `query`   | Expresión SQL para campos calculados   |
| `tab`     | Nombre de la pestaña (opcional)        |
| `report`  | `false` lo quita del [reporte avanzado](../avanzado/reportes_automaticos.md#que-campos-aparecen-como-filtro); `true` incluye un campo `hidden` (opcional) |

!!! tip "Uso del Enum `RFieldType` (PHP 8.1+)"

    Además de utilizar cadenas de texto (ej. `'type' => 'dropdown'`), Ragnos soporta el Enum respaldado `Ragnos\Models\Fields\RFieldType` para asignación de tipos con autocompletado en IDEs:

    ```php
    use Ragnos\Models\Fields\RFieldType;

    $this->addField('status', [
        'label'   => 'Estado',
        'type'    => RFieldType::SELECT,
        'options' => ['A' => 'Activo', 'I' => 'Inactivo']
    ]);
    ```

    Algunos casos del Enum conservan un nombre distinto al tipo de texto equivalente; Ragnos hace la conversión por ti:

    | Enum                         | Equivale a                                |
    | :--------------------------- | :---------------------------------------- |
    | `RFieldType::SELECT`         | `'dropdown'`                              |
    | `RFieldType::CHECKBOX`       | `'switch'`                                |
    | `RFieldType::FILE`           | `'fileupload'`                            |
    | `RFieldType::IMAGE`          | `'imageupload'`                           |
    | `RFieldType::MONEY`          | `'text'` más la regla `money`             |
    | Los demás (`TEXT`, `DATE`…)  | El mismo nombre en minúsculas             |

!!! tip "Reglas de Validación"

    Ragnos adopta el potente motor de validación de CodeIgniter 4. Puedes usar reglas como `required`, `is_unique`, `min_length`, `valid_email`, etc.

    [Consulta todas las reglas disponibles en la documentación oficial de CodeIgniter 4](https://codeigniter.com/user_guide/libraries/validation.html#available-rules)

!!! note "Validación `is_unique` Simplificada"

    A diferencia de CodeIgniter 4, donde `is_unique` suele requerir parámetros como `is_unique[tabla.campo]`, en Ragnos se ha simplificado su uso: **solo necesitas indicar la palabra clave `is_unique`**.

    El framework detecta automáticamente sobre qué tabla y campo se está operando (usando lo definido en `setTableName` y el nombre del campo en `addField`) para construir la consulta de verificación. Además, maneja correctamente las excepciones al editar un registro (autodetectando la clave primaria definida con `setIdField` para ignorar el registro actual).

    **Casos de uso comunes:**
    Es ideal para campos que deben ser únicos en todo el sistema, como:

    - Direcciones de **correo electrónico** en un registro de usuarios.
    - **Nombres de usuario** o alias.
    - **Códigos de producto** (SKU) o códigos de barras.
    - **DNI** o documentos de identidad.

### Organización en Pestañas

Ragnos permite organizar los campos del formulario en pestañas para mejorar la usabilidad en formularios extensos.
Simplemente agrega la clave `tab` al array de configuracion del campo con el nombre de la pestaña deseada.

```php
$this->addField('informacion_basica', [ ... , 'tab' => 'General' ]);
$this->addField('detalles_tecnicos', [ ... , 'tab' => 'Detalles' ]);
$this->addField('precios', [ ... , 'tab' => 'Finanzas' ]);
```

- Los campos que no tengan definida una pestaña irán automáticamente a una pestaña etiquetada como **"General"**, que es la primera. Los campos ocultos (y la llave primaria) no cuentan: no crean una pestaña "General" vacía.
- Si ningún campo tiene definida una pestaña, el formulario se mostrará sin pestañas (comportamiento clásico).
- Si ocurre un error de validación en un campo oculto por una pestaña, Ragnos marca con un ícono rojo cada pestaña que tiene errores y abre la del primer error.

### Grupos de campos (`setFieldGroups`)

Cuando son muchos campos, es más claro declarar los grupos en un solo lugar, después de los `addField()`:

```php
// app/Controllers/Tienda/Clientes.php
$this->setFieldGroups([
    'Datos generales' => ['customerName', 'contactFirstName', 'contactLastName', 'phone'],
    'Dirección'       => ['addressLine1', 'addressLine2', 'city', 'state', 'postalCode', 'country'],
    'Crédito'         => ['salesRepEmployeeNumber', 'creditLimit'],
]);
```

![Formulario de Clientes en tres pestañas, sobre las pestañas Resumen, Órdenes y Pagos](img/grupos_pestanas.jpg)

- Las pestañas salen en el orden del arreglo; es la forma declarativa de la opción `tab`.
- En un maestro con detalles, las pestañas de campos van dentro del formulario y las de [Resumen y detalles](maestro-detalle.md#el-footer-como-primera-pestana) debajo; el formulario queda corto.
- Un campo que no existe lanza un error que dice cuál es, para no fallar en silencio.

Con un segundo argumento `'sections'`, los grupos se apilan como secciones con título, todo a la vista:

```php
// app/Controllers/Tienda/Productos.php
$this->setFieldGroups([
    'Producto'             => ['productName', 'productCode', 'productLine', 'productScale', 'productVendor', 'productDescription'],
    'Inventario y precios' => ['quantityInStock', 'buyPrice', 'MSRP'],
], 'sections');
```

![Formulario de Productos en dos secciones](img/grupos_secciones.jpg)

Usa pestañas cuando los grupos se consultan por separado, y secciones cuando el usuario captura todo de corrido y solo necesita orden visual. Si un campo de otra pestaña tiene un error, así se ve:

![Pestaña Dirección marcada con el error de Ciudad](img/grupos_error.jpg)

---

## 2. Campo de texto (string)

```php
$this->addField('customerName', [
    'label' => 'Nombre',
    'rules' => 'required'
]);
```

- Persistente
- Editable
- Texto libre

---

## 3. Campo de texto multilínea (`textarea`)

Para textos largos como descripciones o comentarios.

```php
$this->addField('productDescription', [
    'label' => 'Descripción',
    'type'  => 'textarea',
    'rules' => 'required'
]);
```

- **Variante HTML:** Usa `type => 'htmltextarea'` para activar el editor de texto enriquecido nativo. Incluye estilos de párrafo, listas, alineación, sangría, tablas, enlaces, vista de código y pantalla completa. El contenido se limpia dos veces: en el editor y, al guardar, en el servidor. Así también queda limpio lo que llega por la API, la importación o MCP, que no pasan por el editor.
    - **Se conserva** el formato: párrafos, títulos, listas, tablas, enlaces, imágenes y estilos de texto (color, tamaño, alineación, márgenes).
    - **Se quita** lo que puede ejecutar código o tapar la página: `<script>`, `<iframe>`, `<svg>`, video y audio, formularios (queda su texto), atributos `on...`, enlaces `javascript:` y estilos como `position`.
    - **Lo que ya estaba guardado no cambia** hasta que alguien edite ese campo. Para mostrar contenido antiguo en una vista propia, límpialo al imprimirlo: `<?= \Ragnos\Models\Fields\HtmlCleaner::clean($html) ?>`.
    - Lo que un hook escribe en `$data` no se limpia: ahí decide tu código.

---

## 4. Campo de Fecha y Hora

Ragnos maneja automáticamente la selección de fechas mediante los controles nativos del navegador, sin plugins ni dependencias adicionales.

```php
$this->addField('orderDate', [
    'label' => 'Fecha de Orden',
    'type'  => 'datetime', // o 'date'
    'rules' => 'required'
]);
```

- Usa el selector de fecha del navegador.

---

## 5. Campo numérico

```php
$this->addField('postalCode', [
    'label' => 'Código postal',
    'rules' => 'required|numeric'
]);
```

- Persistente
- Editable
- Numérico

---

## 6. Campo monetario (`money`)

```php
$this->addField('creditLimit', [
    'label' => 'Límite de crédito',
    'rules' => 'required|money'
]);
```

- Validador custom
- Normalización automática
- Uso financiero

---

## 7. Campo readonly

```php
$this->addField('Contacto', [
    'label' => 'Contacto',
    'rules' => 'readonly'
]);
```

- Visible
- No editable

**¿Cómo funciona?** Ragnos traduce `readonly` a la regla interna `readonly_Ragnos[campo]`, definida en la clase `RagnosRules`. Al guardar, compara el valor recibido con el valor original del registro (`fieldHasChanged()`); si alguien lo alteró (por ejemplo, manipulando el formulario o enviándolo por la API), la validación falla con el mensaje *"El campo no puede modificarse."*. Así, `readonly` no es solo visual: también se protege en el servidor.

Antes de escribir, Ragnos hace una segunda comprobación contra el registro guardado, no contra lo que envía el navegador, y la aplica igual a los campos `disabled`:

| Operación | Qué hace con un campo `readonly` o `disabled` |
| :-- | :-- |
| Edición, mismo valor o sin enviar | Nada: conserva lo guardado |
| Edición, otro valor | Rechaza el guardado con el mensaje anterior |
| Alta, el campo tiene `default` | Guarda el `default`, aunque la petición traiga otro valor |
| Alta, sin `default` | Rechaza cualquier valor enviado |

Tus hooks sí pueden cambiarlo con `$data['campo'] = ...`.

!!! warning "Campos que se habilitan con JavaScript"

    No uses `disabled` en un campo que tu JavaScript habilita después: el servidor rechazará lo que se capture. Declara el campo normal y deshabilita el control desde tu JavaScript.

---

## 8. Campo hidden

```php
$this->addField('Contacto', [
    'label' => 'Contacto',
    'rules' => 'readonly',
    'type'  => 'hidden'
]);
```

- No visible en formularios
- Útil para UX

---

## 9. Campo calculado (`query`)

```php
$this->addField('Contacto', [
    'label' => 'Contacto',
    'rules' => 'readonly',
    'query' => "concat(contactLastName, ', ', contactFirstName)",
    'type'  => 'hidden'
]);
```

- No persistente
- SQL dinámico
- Solo lectura

---

## 10. Campo relacionado (`addSearch`)

Vincula un campo con otro controlador para seleccionar el registro relacionado (llave foránea).

```php
$this->addSearch('salesRepEmployeeNumber', 'Tienda\\Empleados');
```

- Clave foránea lógica
- Se abre en el mismo panel lateral (Offcanvas) con pila de navegación que los detalles (tanto en formularios y detalles como en reportes).
- Si la búsqueda devuelve **un solo registro**, se selecciona automáticamente sin requerir clic.
- Si el usuario tiene permiso de `insert` o `update` sobre el catálogo relacionado, el pie del buscador muestra el botón **Editar** para administrar el catálogo (por ejemplo dar de alta un registro faltante) y volver a la búsqueda con la tabla actualizada.
- Selector dinámico
- Al guardar, la llave debe ser un registro que el usuario puede ver en el otro dataset ([detalle](datasets.md#la-llave-se-comprueba-al-guardar))
- Sin JOIN manual

> **[Ver explicación detallada sobre Búsqueda Contextual y Reportes en la guía de Datasets](datasets.md#relaciones-entre-datasets-addsearch)**

---

## 11. Campo clave primaria

```php
$this->setIdField('customerNumber');
```

- Identidad del dataset
- Obligatorio

- Por defecto, los campos Id se consideran autoincrementales. Si no es el caso, se debe incluir explícitamente `$this->setAutoIncrement(false);`.

---

## 12. Campo dropdown (enum)

- Breve descripción: un dropdown (enum) presenta un conjunto cerrado de opciones (clave => etiqueta). Se almacena la clave seleccionada en la base de datos; la etiqueta se usa solo para la interfaz.

- Configuración típica:
  - type: "dropdown"
  - options: array asociativo [valor => etiqueta]
  - default: clave por defecto
  - rules: validar con reglas CI4 (ej. required, in_list)
  - se recomienda para listas cortas y estables; para grandes volúmenes usar addSearch (selector relacionado).

- Ejemplo estático:

```php
$this->addField('status', [
        'label'   => 'Estado',
        'type'    => 'dropdown',
        'options' => [
                'shipped'   => 'Enviado',
                'pending'   => 'Pendiente',
                'cancelled' => 'Cancelado'
        ],
        'default' => 'pending',
        'rules'   => 'required|in_list[shipped,pending,cancelled]'
]);
```

- Ejemplo dinámico (cargar desde DB):

```php
$rows   = $this->db->table('categories')->select('id, name')->get()->getResultArray();
$options = array_column($rows, 'name', 'id');

$this->addField('categoryId', [
        'label'   => 'Categoría',
        'type'    => 'dropdown',
        'options' => $options,
        'rules'   => 'required|in_list[' . implode(',', array_keys($options)) . ']'
]);
```

- Placeholder / opción vacía: agregar una entrada con clave vacía para forzar selección:
  'options' => ['' => '(Seleccione)'] + $options

- Validación y seguridad:
  - Use in_list para evitar valores no permitidos.
  - Si las opciones son dinámicas, regenere la lista en cada carga de formulario para que la in_list coincida.

- UX y performance:
  - Dropdown para <~20-30 opciones.
  - Para relaciones con muchas filas, usar addSearch o un componente tipo autocompletar.
  - Si necesita seleccionar múltiples valores, prefiera un componente multiselect (o un campo tipo relación); no use dropdown simple.

- Internacionalización: almacene claves estables y traduzca etiquetas en la generación de options para facilitar cambios de idioma.

- Persistencia: el valor guardado es la clave; si necesita guardar la etiqueta, considere un campo calculado o una vista.

---

## 13. Campo Switch (Booleano)

Renderiza un interruptor (toggle) moderno. Ideal para campos booleanos o de estado (activo/inactivo).

```php
$this->addField('isActive', [
    'label'   => 'Publicado',
    'type'    => 'switch',
    'default' => 1,          // Valor por defecto (checkbox marcado)
    // Opcional: Personalizar valores (por defecto 1 y 0)
    'onValue' => 'Y',
    'offValue'=> 'N'
]);
```

- Interactúa con valores `1/0` (o personalizados).
- UI moderna (Bootstrap switch).

---

## 14. Campo Pillbox (Etiquetas)

Permite gestionar una lista de etiquetas (tags) simples. Se almacena en la base de datos como un array JSON.

```php
$this->addField('tags', [
    'label' => 'Etiquetas',
    'type'  => 'pillbox'
]);
```

- **Interfaz:** Input de texto que convierte entradas en "pastillas" al presionar Enter o Coma.
- **Almacenamiento:** JSON Array (ej. `["Rojo", "Oferta"]`). Requiere un campo tipo `JSON` o `TEXT` en BD.
- **Uso:** Categorización simple, palabras clave.

---

## 15. Campo Multiselect (varias opciones de una lista fija)

Como `dropdown`, pero el usuario elige **una o varias** opciones (con buscador y una "x" para quitar cada una).

```php
$this->addField('canales', [
    'label'   => 'Canales de atención',
    'type'    => 'multiselect', // o RFieldType::MULTISELECT
    'options' => [
        'WEB' => 'Tienda en línea',
        'TEL' => 'Teléfono',
        'MAY' => 'Mayoreo',
    ],
]);
```

- Se guardan las **claves** separadas por coma (`WEB,TEL`) en una columna de texto (`VARCHAR`/`TEXT`).
- La grilla y los reportes muestran las **etiquetas** (`Tienda en línea, Teléfono`).
- Si necesitas consultar o contar por opción con SQL, o relacionar las opciones con otra tabla, usa una tabla intermedia con [maestro-detalle](maestro-detalle.md).

## 16. Carga de Archivos (`fileupload`)

Permite subir archivos generales al servidor.

- **Persistencia:** Guarda la **ruta relativa** del archivo en la base de datos (ej: `assets/uploads/documento.pdf`).
- **Validación Inteligente:** Detecta automáticamente si se está insertando o editando.
  - Al editar, si el usuario no sube un nuevo archivo, se **mantiene el archivo anterior**.
  - Si el campo tiene reglas de archivo (ej: `max_size`, `ext_in`), estas se ignoran automáticamente si no se sube un nuevo archivo en edición, evitando errores de validación.
- **Creación automática de carpetas:** Si la ruta destino no existe, el sistema intenta crearla recursivamente.

```php
$this->addField('documento_adjunto', [
    'label'      => 'Documento PDF',
    'type'       => 'fileupload',
    'uploadPath' => 'assets/docs/contratos',  // Carpeta destino (relativa a public/)
    'rules'      => 'uploaded[documento_adjunto]|ext_in[documento_adjunto,pdf,docx]|max_size[documento_adjunto,4096]'
]);
```

### Parámetros Específicos

| Parámetro    | Descripción                                                                                                      |
| ------------ | ---------------------------------------------------------------------------------------------------------------- |
| `uploadPath` | Ruta relativa a la carpeta pública donde se guardarán los archivos. Por defecto: `assets/uploads`.               |
| `rules`      | Reglas de validación estándar de CodeIgniter 4 para archivos (`uploaded`, `max_size`, `ext_in`, `mime_in`, etc). |
| `accept`     | (Opcional) Atributo HTML `accept` del selector de archivos, p. ej. `'.pdf,.docx'`. Solo filtra el diálogo del navegador; la validación real la hacen `ext_in` o `mime_in`. En `imageupload` vale `image/*` por defecto. |
| `downloadExtensions` | (Opcional) Lista de extensiones que normalmente se bloquean pero que **este** campo acepta, entregándolas siempre como **descarga** (nunca se abren en el navegador). Útil para formatos que son datos, como el XML de una factura CFDI. Ver [Seguridad de las subidas](#seguridad-de-las-subidas). |
| `private` | (Opcional) `true` guarda el archivo **fuera** de `public/` y solo lo entrega por una ruta de Ragnos que verifica sesión y permisos por registro. Para datos sensibles (facturas, identificaciones, contratos). Por defecto `false`. Ver [Archivos privados](#archivos-privados). |

!!! warning "Importante sobre `uploaded`"

    Aunque Ragnos maneja la opcionalidad en edición, si deseas que el archivo sea **obligatorio al crear**, debes incluir la regla `uploaded[campo]`. Ragnos la removerá automáticamente solo cuando sea seguro hacerlo (edición manteniendo archivo previo).

### Seguridad de las subidas

Los archivos subidos se guardan dentro de la carpeta pública (`public/`) y los sirve el servidor web **directamente**, sin pasar por los filtros de CodeIgniter. Por eso Ragnos protege las subidas de forma automática, sin que tengas que configurar nada:

- **Código que ejecutaría el servidor** (`.php`, `.phtml`, `.phar`, `.cgi`, `.pl`, `.py`, `.sh`, `.asp`, `.aspx`, `.jsp`, `.htaccess`…) se **rechaza siempre**. No hay forma de habilitarlo.
- **Archivos que el navegador interpreta como una página** (`.html`, `.htm`, `.xhtml`, `.svg`, `.xml`, `.xsl`, `.mhtml`…) se rechazan **por defecto**, porque un `.svg` o `.html` con un script, abierto por su URL, ejecutaría código en el dominio de tu aplicación (XSS almacenado).
- La comprobación no se basa solo en la extensión del nombre: Ragnos revisa la extensión del cliente, la que deduce del **contenido real** (finfo) y el tipo MIME, así que renombrar un archivo malicioso no sirve.

Cuando el dato mismo es uno de esos formatos interpretables (por ejemplo, el **XML de una factura CFDI**), puedes permitirlo en un campo concreto con `downloadExtensions`:

```php
$this->addField('cfdi', [
    'label'              => 'XML de la factura (CFDI)',
    'type'               => 'fileupload',
    'uploadPath'         => 'assets/docs/cfdi',
    'downloadExtensions' => ['xml'],   // por defecto: nada permitido
]);
```

Al activarlo:

- El archivo se acepta **solo si todas** sus extensiones detectadas están en la lista blanca (renombrar un `.php` a `.xml` sigue sin colarse).
- Los ejecutables del servidor (`.php`, `.htaccess`…) **nunca** se permiten, aunque los pongas en la lista; se descartan y se registra un aviso.
- Ragnos deja en la carpeta de subida un archivo `.htaccess` que obliga a **descargar** esos tipos en lugar de abrirlos (`Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`) y apaga el motor PHP. Así el archivo nunca se ejecuta, ni siquiera abriéndolo por su URL directa.

!!! danger "Nginx no lee `.htaccess`"

    El `.htaccess` que genera Ragnos **solo protege en Apache**. Nginx sirve `public/` directamente e ignora los `.htaccess`, así que **sin una regla equivalente el archivo NO se entrega como descarga** y volvería a abrirse en el navegador. Si usas Nginx y activas `downloadExtensions`, añade a mano una regla como esta en el bloque `server` del sitio:

    ```nginx
    # Entrega como descarga los archivos que el navegador interpretaría.
    location ~* ^/assets/.*\.(xml|xsl|xslt|svg|svgz|html?|xht|xhtml|shtml|mht|mhtml|hta|swf)$ {
        types { }
        default_type application/octet-stream;
        add_header Content-Disposition "attachment" always;
        add_header X-Content-Type-Options "nosniff" always;
    }
    ```

    Ajusta la ruta (`/assets/...`) a tu `uploadPath`. Las imágenes y los PDF no se ven afectados.

### Archivos privados

El bloqueo anterior evita que un archivo subido *ejecute* código. Pero hay otro riesgo: un archivo guardado en `public/` lo sirve el servidor web **a cualquiera que tenga la URL**, sin iniciar sesión, aunque el registro al que pertenece esté protegido. Para datos sensibles (facturas, identificaciones, contratos) eso no basta.

Marca el campo como `private` para guardarlo **fuera** de `public/` (en `writable/uploads/`) y entregarlo solo por una ruta de Ragnos que verifica sesión y permisos:

```php
$this->addField('identificacion', [
    'label'   => 'Identificación oficial',
    'type'    => 'fileupload',
    'private' => true,
]);
```

Con un campo privado:

- El archivo se guarda en `writable/uploads/<uploadPath>`, que el servidor web no expone. **No existe URL directa.**
- La única vía es la ruta `<dataset>/file/<id>?f=<campo>`, que antes de entregar nada comprueba que haya **sesión iniciada** (`checkLogin()`) y que el **registro sea visible** para ese usuario (`_isRecordVisible()`, que aplica `_filters()`). Si no lo es, responde 404 sin revelar si el archivo existe.
- La ruta guardada se resuelve con `realpath()` dentro de la carpeta del campo, así que un valor manipulado como `../../.env` no puede salir de ella.
- Los documentos se entregan como **descarga** (`attachment` + `nosniff`); las imágenes, en línea con su tipo real para poder previsualizarlas en el formulario.
- No hace falta ninguna regla de Nginx: como el archivo no se sirve en crudo, el tema del servidor web desaparece para los campos privados.

!!! tip "Volver privado un campo que ya tenía archivos"

    Cambiar un campo a `private` no mueve los archivos que ya estaban en `public/`. Para trasladarlos a la carpeta privada usa:

    ```bash
    php spark ragnos:uploads-migrate Tienda/Facturas identificacion --dry-run
    php spark ragnos:uploads-migrate Tienda/Facturas identificacion
    ```

    `ragnos:doctor` avisa si la carpeta privada quedara dentro de la raíz pública por una mala configuración.

---

## 17. Carga de Imágenes (`imageupload`)

Una especialización de `fileupload` optimizada para imágenes.

- **Previsualización:** Muestra una vista previa inmediata de la imagen seleccionada antes de guardar.
- **Visualización:** Muestra la imagen actual almacenada si existe.
- **Validación:** Idéntica a `fileupload`, compatible con reglas `is_image`, `max_dims`, etc.

```php
$this->addField('foto_perfil', [
    'label'      => 'Avatar',
    'type'       => 'imageupload',
    'uploadPath' => 'assets/img/usuarios',
    'rules'      => 'is_image[foto_perfil]|max_size[foto_perfil,2048]',
    'accept'     => 'image/*' // Atributo HTML para el input file
]);
```

!!! tip "Hacer la imagen opcional"

    Si quieres que la imagen sea opcional incluso al crear el registro, simplemente **omite** la regla `uploaded`.

    ```php
    'rules' => 'is_image[foto_perfil]' // Opcional, pero si subes algo, debe ser imagen
    ```

---

## 18. Reglas de Validación Personalizadas

Ragnos hereda la capacidad de CodeIgniter 4 para definir reglas de validación personalizadas. Si necesitas una validación que no existe por defecto (por ejemplo, validar un formato específico de ID o verificar contra un servicio externo), sigue estos pasos:

### 1. Crear la clase de reglas

Crea un archivo en el directorio `app/Validation/MyCustomRules.php` (deberás crear la carpeta si no existe):

```php
namespace App\Validation;

class MyCustomRules
{
    public function even_number(string $str, string &$error = null): bool
    {
        if ((int)$str % 2 !== 0) {
            $error = "El campo {field} debe ser un número par.";
            return false;
        }
        return true;
    }
}
```

### 2. Registrar la regla

Edita `app/Config/Validation.php` para incluir tu nueva clase en el array `$ruleSets`:

```php
public array $ruleSets = [
    // ... reglas de CodeIgniter existentes
    \Ragnos\Controllers\RagnosRules::class, // No la quites: implementa 'readonly'
    \App\Validation\MyCustomRules::class,
];
```

### 3. Usar la regla en el Dataset

Ahora puedes usar tu regla personalizada en el método `addField()` de tu controlador:

```php
$this->addField('cantidad', [
    'label' => 'Cantidad Par',
    'rules' => 'required|even_number'
]);
```

---

**En Ragnos, los campos son declaraciones del dominio, no simples inputs.**

---

## 19. Resumen

| Tipo              | Persistente | Editable |
| ----------------- | ----------- | -------- |
| Texto             | Sí          | Sí       |
| Texto Multilínea  | Sí          | Sí       |
| Fecha / Hora      | Sí          | Sí       |
| Numérico          | Sí          | Sí       |
| Money             | Sí          | Sí       |
| Switch (Booleano) | Sí          | Sí       |
| Pillbox (Tags)    | Sí (JSON)   | Sí       |
| Multiselect       | Sí (claves) | Sí       |
| Archivo           | Sí (Ruta)   | Sí       |
| Imagen            | Sí (Ruta)   | Sí       |
| Readonly          | Depende     | No       |
| Hidden            | Depende     | No       |
| Calculado         | No          | No       |
| Relación          | Sí          | Sí       |
| Dropdown          | Sí          | Sí       |
| Clave PK          | Sí          | Sí       |
