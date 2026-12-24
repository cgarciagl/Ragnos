<?php

namespace Ragnos\Models\Fields;

use CodeIgniter\HTTP\IncomingRequest;

class RFileUploadField extends RField
{
    protected string $uploadPath = 'assets/uploads';
    protected bool $isImage = false;
    /** Valor del atributo HTML accept del selector de archivos (opcional). */
    protected string $accept = '';

    /**
     * Extensiones que nunca se guardan en la carpeta pública. Incluye tanto
     * código que el servidor podría ejecutar (PHP, CGI, ASP, JSP…) como
     * archivos que el navegador interpreta como una página (HTML, SVG, XML…):
     * los archivos subidos los sirve el servidor web directamente, sin pasar
     * por los filtros de CodeIgniter, así que un .svg o .html con <script>
     * abierto por su URL ejecutaría código en el dominio de la aplicación
     * (XSS almacenado).
     */
    /**
     * Ejecutables del lado del servidor: NUNCA se guardan, ni siquiera cuando
     * el campo los liste en downloadExtensions. El .htaccess de descarga solo
     * protege en Apache; en Nginx (que sirve public/ directo e ignora
     * .htaccess) un .php se ejecutaría igual, así que estos se bloquean siempre.
     */
    public const SERVER_EXECUTABLE_EXTENSIONS = [
        'php', 'php1', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
        'phtml', 'phtm', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh',
        'asp', 'aspx', 'asa', 'asax', 'jsp', 'jspx', 'cer', 'htaccess', 'htpasswd',
    ];

    /** Tipos MIME de ejecutables del servidor: bloqueados siempre (ver arriba). */
    public const SERVER_EXECUTABLE_MIME_TYPES = [
        'application/x-php', 'text/x-php', 'application/x-httpd-php',
        'application/x-httpd-php-source', 'text/x-asp',
    ];

    /**
     * Tipos que el navegador interpreta como una página (XSS al abrirlos por su
     * URL). Se bloquean por defecto, pero un campo puede permitirlos con
     * downloadExtensions (se entregan como descarga).
     */
    public const BROWSER_RENDERED_EXTENSIONS = [
        'html', 'htm', 'shtml', 'xhtml', 'xht', 'htc', 'svg', 'svgz',
        'xml', 'xsl', 'xslt', 'mht', 'mhtml', 'hta', 'swf',
    ];

    /** Todas las extensiones bloqueadas por defecto (ejecutables + interpretables). */
    public const BLOCKED_EXTENSIONS = [
        // Ejecutables del lado del servidor.
        'php', 'php1', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
        'phtml', 'phtm', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh',
        'asp', 'aspx', 'asa', 'asax', 'jsp', 'jspx', 'cer', 'htaccess', 'htpasswd',
        // Se interpretan en el navegador (XSS al abrirlos por su URL).
        'html', 'htm', 'shtml', 'xhtml', 'xht', 'htc', 'svg', 'svgz',
        'xml', 'xsl', 'xslt', 'mht', 'mhtml', 'hta', 'swf',
    ];

    /**
     * Tipos MIME (detectados del contenido real, no de lo que declare el
     * cliente) que nunca se guardan: así un archivo renombrado como imagen pero
     * con contenido HTML/SVG/PHP tampoco pasa.
     */
    public const BLOCKED_MIME_TYPES = [
        'text/html', 'application/xhtml+xml', 'image/svg+xml',
        'text/xml', 'application/xml', 'text/xsl',
        'application/x-php', 'text/x-php', 'application/x-httpd-php',
        'application/x-httpd-php-source', 'text/x-asp', 'application/hta',
        'application/x-shockwave-flash',
    ];

    /**
     * Extensiones que este campo acepta aunque estén en la lista de bloqueo,
     * porque el dato mismo es ese formato (p. ej. un XML de factura CFDI). El
     * archivo se guarda con un .htaccess que obliga a descargarlo en lugar de
     * abrirlo, para que un XML con XSLT/script no se ejecute en el navegador.
     * Se activa por campo: addField('cfdi', ['type'=>'fileupload', 'downloadExtensions'=>['xml']]).
     *
     * @var list<string>
     */
    protected array $downloadExtensions = [];

    /**
     * Si es true, el archivo se guarda FUERA de la carpeta pública (en
     * WRITEPATH/uploads, que el servidor web no expone) y solo se entrega por
     * la ruta `<dataset>/file/<id>?f=<campo>`, que verifica sesión y permisos
     * por registro. Es la forma de proteger facturas, identificaciones o
     * contratos: con la URL ya no basta, hace falta ver el registro.
     * Se activa por campo: addField('cfdi', ['type'=>'fileupload', 'private'=>true]).
     * Por defecto es false (compatibilidad: se comporta como siempre).
     */
    protected bool $isPrivate = false;

    /**
     * Contenido del .htaccess que se deja en la carpeta de subida cuando el
     * campo permite extensiones "de descarga": fuerza la descarga y el
     * nosniff de los tipos que el navegador interpretaría como página, sin
     * afectar a las imágenes ni a los PDF. Envuelto en IfModule para no
     * provocar un 500 si falta mod_headers. php_flag, no php_admin_flag: Apache
     * no acepta ese en un .htaccess y daría 500 en toda la carpeta. (En Nginx
     * hay que añadir la regla equivalente a mano; ver la documentación.)
     */
    private const DOWNLOAD_GUARD_HTACCESS = <<<'HT'
# Generado por Ragnos: los archivos que el navegador interpretaría como una
# página se entregan como descarga y nunca se ejecutan. No editar a mano.
<FilesMatch "(?i)\.(xml|xsl|xslt|svg|svgz|html?|xht|xhtml|shtml|mht|mhtml|hta|swf)$">
    ForceType application/octet-stream
    <IfModule mod_headers.c>
        Header set Content-Disposition attachment
        Header set X-Content-Type-Options nosniff
    </IfModule>
</FilesMatch>
<IfModule mod_php.c>
    php_flag engine off
</IfModule>
HT;

    public function setUploadPath(string $path)
    {
        $this->uploadPath = $path;
    }

    public function loadFromArray(array $array): void
    {
        parent::loadFromArray($array);
        if (isset($array['uploadPath'])) {
            $this->setUploadPath($array['uploadPath']);
        }
        if (isset($array['accept'])) {
            $this->accept = (string) $array['accept'];
        }
        if (isset($array['downloadExtensions'])) {
            $this->setDownloadExtensions($array['downloadExtensions']);
        }
        if (isset($array['private'])) {
            $this->setPrivate((bool) $array['private']);
        }
    }

    public function setPrivate(bool $private): void
    {
        $this->isPrivate = $private;
    }

    public function isPrivate(): bool
    {
        return $this->isPrivate;
    }

    /**
     * Carpeta raíz física donde vive este campo: la pública (FCPATH) para los
     * campos normales, o WRITEPATH/uploads/ (fuera de la raíz web) para los
     * privados. La ruta guardada en la base (uploadPath/nombre) es relativa a
     * esta raíz, así que basta con anteponerla para llegar al archivo.
     */
    public function storageRoot(): string
    {
        return $this->isPrivate
            ? rtrim(WRITEPATH, '/\\') . '/uploads/'
            : FCPATH;
    }

    /**
     * Ruta física absoluta del archivo a partir del valor guardado,
     * verificando que quede DENTRO de la raíz del campo: un valor manipulado
     * como "../../.env" (p. ej. escrito por la API en la columna) se rechaza.
     * Devuelve null si el valor es inválido, se sale de la raíz o no existe.
     */
    public function resolveStoredPath(string $storedValue): ?string
    {
        $storedValue = trim($storedValue);
        if ($storedValue === '' || str_contains($storedValue, "\0")) {
            return null;
        }
        $base = realpath($this->storageRoot());
        $full = realpath($this->storageRoot() . $storedValue);
        if ($base === false || $full === false) {
            return null;
        }
        if ($full !== $base && ! str_starts_with($full, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }
        return is_file($full) ? $full : null;
    }

    /**
     * Extensiones permitidas aunque estén bloqueadas por defecto; se entregan
     * como descarga. Acepta un arreglo o una lista separada por comas.
     *
     * @param list<string>|string $extensions
     */
    public function setDownloadExtensions(array|string $extensions): void
    {
        $list  = is_string($extensions) ? explode(',', $extensions) : $extensions;
        $clean = array_values(array_filter(array_map(
            static fn ($e): string => strtolower(ltrim(trim((string) $e), '.')),
            $list,
        ), static fn (string $e): bool => $e !== ''));

        // Los ejecutables del servidor (php, phtml, htaccess…) nunca se permiten,
        // aunque el programador los liste por error: el .htaccess de descarga no
        // los protegería en Nginx. Se descartan en silencio y se registra.
        $rejected = array_intersect($clean, self::SERVER_EXECUTABLE_EXTENSIONS);
        if ($rejected !== []) {
            log_message('warning', '[RFileUploadField] downloadExtensions ignora extensiones ejecutables del servidor: ' . implode(', ', $rejected));
        }
        $this->downloadExtensions = array_values(array_diff($clean, self::SERVER_EXECUTABLE_EXTENSIONS));
    }

    /** @return list<string> */
    public function getDownloadExtensions(): array
    {
        return $this->downloadExtensions;
    }

    public function loadVars(): array
    {
        $vars           = parent::loadVars();
        $vars['accept'] = $this->accept;
        return $vars;
    }

    /** Un archivo se trata sólo cuando se sube uno nuevo o se pide borrarlo. */
    public function isInRequest(): bool
    {
        return $this->hasChanged();
    }

    public function hasChanged(): bool
    {
        $request = request();
        $file    = $request->getFile($this->getFieldName());

        // Si hay archivo subido válido
        if ($file && $file->isValid()) {
            return true;
        }

        // Si se marcó borrar
        if ($request->getPost('delete_' . $this->getFieldName())) {
            return true;
        }

        return false;
    }

    public function getDataFromInput(IncomingRequest $request): mixed
    {
        $file = $request->getFile($this->getFieldName());

        // Caso: borrar archivo
        if ($request->getPost('delete_' . $this->getFieldName())) {
            return '';
        }

        // Caso: subir archivo
        if ($file && $file->isValid() && !$file->hasMoved()) {
            // Los archivos se guardan dentro de la carpeta pública: nunca se
            // acepta código que el servidor ejecute ni contenido que el
            // navegador interprete como página, aunque el campo no tenga reglas
            // ext_in/mime_in. Se revisan la extensión del cliente, la deducida
            // del contenido, la que tendría el archivo guardado y el tipo MIME
            // real (finfo), para que no baste con renombrar el archivo.
            $newName    = $file->getRandomName(); // Nombre aleatorio (extensión según el contenido)
            $extensions = array_filter([
                strtolower((string) $file->getClientExtension()),
                strtolower((string) $file->guessExtension()),
                strtolower((string) pathinfo($newName, PATHINFO_EXTENSION)),
            ]);
            // Un campo puede permitir, a propósito, una extensión bloqueada
            // (p. ej. 'xml' para facturas CFDI): el bloqueo se salta solo si
            // TODAS las extensiones del archivo están en esa lista blanca, para
            // que renombrar un .php a .xml no sirva (el .php seguiría presente).
            $mime = strtolower((string) $file->getMimeType());

            // Los ejecutables del servidor (PHP, CGI, ASP, JSP…) se rechazan
            // SIEMPRE, aunque el campo los listara en downloadExtensions: el
            // .htaccess de descarga solo protege en Apache, no en Nginx.
            if (array_intersect($extensions, self::SERVER_EXECUTABLE_EXTENSIONS) !== []
                || in_array($mime, self::SERVER_EXECUTABLE_MIME_TYPES, true)) {
                throw new \RuntimeException(lang('Ragnos.Ragnos_file_type_not_allowed'));
            }

            // El resto de tipos bloqueados (los que el navegador interpreta:
            // HTML, SVG, XML…) solo se saltan si el campo los permite y TODAS
            // las extensiones del archivo están en esa lista blanca, para que
            // renombrar un archivo no sirva.
            $permitted    = $this->downloadExtensions;
            $allPermitted = $permitted !== [] && $extensions !== [] && array_diff($extensions, $permitted) === [];
            if (! $allPermitted
                && (array_intersect($extensions, self::BLOCKED_EXTENSIONS) !== []
                    || in_array($mime, self::BLOCKED_MIME_TYPES, true))) {
                throw new \RuntimeException(lang('Ragnos.Ragnos_file_type_not_allowed'));
            }

            // Ruta física: en public/ para los campos normales, o fuera de la
            // raíz web (WRITEPATH/uploads) para los privados.
            $targetDir = $this->storageRoot() . $this->uploadPath;

            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0777, true);
            }

            // Si el campo permite tipos que el navegador interpretaría, se deja
            // en la carpeta un .htaccess que obliga a descargarlos. Los campos
            // privados no lo necesitan: no los sirve el servidor web, solo la
            // ruta de descarga de Ragnos (que ya entrega con attachment+nosniff).
            if ($permitted !== [] && ! $this->isPrivate) {
                $this->guardUploadDir($targetDir);
            }

            $file->move($targetDir, $newName);

            // Retornar ruta relativa normalizada (con slashes normales)
            return rtrim($this->uploadPath, '/\\') . '/' . $newName;
        }

        return '';
    }

    /**
     * Deja (o actualiza, si es de otra versión) el .htaccess que obliga a
     * descargar los archivos interpretables en la carpeta de subida. Un fallo al escribirlo no
     * detiene el guardado: solo se registra.
     */
    private function guardUploadDir(string $targetDir): void
    {
        $file = rtrim($targetDir, '/\\') . '/.htaccess';
        if (is_file($file) && @file_get_contents($file) === self::DOWNLOAD_GUARD_HTACCESS) {
            return;
        }
        if (@file_put_contents($file, self::DOWNLOAD_GUARD_HTACCESS) === false) {
            log_message('error', '[RFileUploadField] No se pudo escribir el .htaccess de descarga en ' . $targetDir);
        }
    }

    /**
     * Sobrescribe getRules para manejar la validación condicional en updates
     */
    public function getRules(): ?string
    {
        $rules = parent::getRules();
        if (empty($rules)) {
            return $rules;
        }

        // Verificamos si hay un archivo subido en el request actual
        $request = request();
        $file    = $request->getFile($this->getFieldName());

        // Si hay archivo válido subido, mantenemos todas las reglas
        if ($file && $file->isValid()) {
            return $rules;
        }

        // Si NO hay archivo válido subido (está vacío o error 4)

        // Verificamos si existe un archivo previo (edición)
        // Intentamos obtenerlo del POST (campo hidden inyectado) o de la propiedad value
        $currentValue = $request->getPost('Ragnos_current_' . $this->getFieldName());
        if (empty($currentValue) && !empty($this->value)) {
            $currentValue = $this->value;
        }

        // Si hay valor previo, significa que el usuario quiere "mantener" el archivo.
        if (!empty($currentValue)) {
            // Reglas específicas de archivo en CI4 que debemos remover para que no fallen
            // al no haber un $_FILES válido.
            $fileRules = ['uploaded', 'max_size', 'is_image', 'mime_in', 'ext_in', 'max_dims'];

            $ruleParts = explode('|', $rules);
            $newRules  = [];

            foreach ($ruleParts as $rule) {
                $rule = trim($rule);
                if (empty($rule))
                    continue;

                // Extraer nombre base de la regla (ej: uploaded[campo] -> uploaded)
                $ruleName = $rule;
                if (($pos = strpos($rule, '[')) !== false) {
                    $ruleName = substr($rule, 0, $pos);
                }

                // Si NO es una regla de archivo, la conservamos
                if (!in_array($ruleName, $fileRules)) {
                    $newRules[] = $rule;
                }
            }

            return implode('|', $newRules);
        }

        // Si no hay archivo nuevo Y no hay valor previo:
        // Dejamos las reglas tal cual. 
        // Si tenía 'uploaded', fallará correctamente (campo requerido).
        // Si no tenía 'uploaded', pasará (campo opcional).
        return $rules;
    }
}
