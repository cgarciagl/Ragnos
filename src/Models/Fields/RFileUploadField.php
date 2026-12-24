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
            if (array_intersect($extensions, self::BLOCKED_EXTENSIONS) !== []
                || in_array(strtolower((string) $file->getMimeType()), self::BLOCKED_MIME_TYPES, true)) {
                throw new \RuntimeException(lang('Ragnos.Ragnos_file_type_not_allowed'));
            }

            // Ruta física en public
            $targetDir = FCPATH . $this->uploadPath;

            if (!is_dir($targetDir)) {
                mkdir($targetDir, 0777, true);
            }

            $file->move($targetDir, $newName);

            // Retornar ruta relativa normalizada (con slashes normales)
            return rtrim($this->uploadPath, '/\\') . '/' . $newName;
        }

        return '';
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
