<?php

use CodeIgniter\Model;
use Ragnos\Controllers\Ragnos;

if (!function_exists('raise')) {
    /**
     * Throws an exception with the specified message
     *
     * @param string $exception_message The error message to display
     * @param int $code Optional error code (default: 0)
     * @param \Throwable|null $previous Optional previous exception
     * @throws \Exception
     * @return never
     */
    function raise(string $exception_message, int $code = 0, ?\Throwable $previous = null): never
    {
        throw new \Exception($exception_message, $code, $previous);
    }
}

if (!function_exists('setInputOverride')) {
    /**
     * Registra un valor que tendrá prioridad sobre la petición HTTP al leerlo
     * con getInputValue()/newValue(). Sustituye la antigua práctica de escribir
     * directamente en $_POST (por ejemplo, para exponer el ID recién insertado
     * a los hooks _afterInsert).
     *
     * Pasar null elimina el valor; sin argumentos devuelve todos los valores.
     * Con $reset = true se descartan todos (se hace al iniciar cada guardado).
     */
    function setInputOverride(?string $key = null, $value = null, bool $reset = false): array
    {
        static $overrides = [];

        if ($reset) {
            $overrides = [];
        }

        if ($key === null) {
            return $overrides;
        }

        if ($value === null) {
            unset($overrides[$key]);
        } else {
            $overrides[$key] = $value;
        }

        return $overrides;
    }
}

if (!function_exists('getInputValue')) {
    /**
     * Helper interno para obtener el valor de cualquier fuente (JSON, Input Raw, GET, POST)
     */
    function getInputValue($key, $default = null)
    {
        $overrides = setInputOverride();
        if (array_key_exists($key, $overrides)) {
            return $overrides[$key];
        }

        $request = request();

        if (!method_exists($request, 'getVar')) {
            return $default;
        }

        // 1. Verificamos si el Content-Type indica que es JSON
        $contentType = $request->getHeaderLine('Content-Type');

        // strpos verifica si 'application/json' está en el header (por si viene con charset=utf-8, etc.)
        if (strpos($contentType, 'application/json') !== false) {
            // Envolvemos en try-catch por si el JSON viene mal formado aunque el header diga que es JSON
            try {
                $jsonData = $request->getJSON(true);

                if (!empty($jsonData) && array_key_exists($key, $jsonData)) {
                    return $jsonData[$key];
                }
            } catch (\Exception $e) {
                // Si el JSON falla, ignoramos silenciosamente y dejamos que getVar intente resolverlo
            }
        }

        // 2. Si no es JSON, intentar obtener usando getVar() 
        // Esto cubre GET, POST y datos RAW (form-urlencoded) para PUT/PATCH
        return $request->getVar($key) ?? $default;
    }
}

if (!function_exists('newValue')) {
    /**
     * Valor que se va a guardar. En un campo addSearch es la llave, no el texto
     * que ve el usuario (lo prepara CrudOperationsTrait::exposeSearchKeys()).
     */
    function newValue($fieldname)
    {
        return getInputValue($fieldname);
    }
}

if (!function_exists('_oldRecordCache')) {
    /**
     * Getter/setter de caché de registro anterior para el request actual.
     * Usado como fallback de oldValue() cuando el cliente no envía campos Ragnos_value_ant_.
     */
    function _oldRecordCache(?array $record = null): ?array
    {
        static $cachedRecord = null;
        if ($record !== null) {
            $cachedRecord = $record;
        }
        return $cachedRecord;
    }
}

if (!function_exists('_oldRecordIsAuthoritative')) {
    /**
     * Indica si la caché de registro anterior tiene prioridad sobre los
     * Ragnos_value_ant_ del cliente (se usa en los borrados).
     */
    function _oldRecordIsAuthoritative(?bool $value = null): bool
    {
        static $authoritative = false;
        if ($value !== null) {
            $authoritative = $value;
        }
        return $authoritative;
    }
}

if (!function_exists('setOldRecordCache')) {
    function setOldRecordCache(?array $record, bool $authoritative = false): void
    {
        _oldRecordCache($record);
        if ($record !== null) {
            _oldRecordIsAuthoritative($authoritative);
        }
    }
}

if (!function_exists('oldValue')) {
    function oldValue($fieldname)
    {
        $cached = _oldRecordCache();
        if (_oldRecordIsAuthoritative() && is_array($cached) && array_key_exists($fieldname, $cached)) {
            return $cached[$fieldname];
        }
        $inputVal = getInputValue('Ragnos_value_ant_' . $fieldname);
        if ($inputVal !== null) {
            return $inputVal;
        }
        return $cached[$fieldname] ?? null;
    }
}

if (!function_exists('fieldHasChanged')) {
    /**
     * Indica si el guardado cambia el campo.
     *
     * La API y MCP pueden enviar solo los campos que cambian: uno que la
     * petición no menciona no cambió (y tampoco se guarda). El formulario web
     * siempre envía el valor anterior de cada campo, así que ahí un campo que
     * llega vacío o no llega sí cuenta como cambio.
     */
    function fieldHasChanged($fieldname)
    {
        // Un archivo no llega como valor: cambia si se sube otro o se borra.
        $request = request();
        if (getInputValue('delete_' . $fieldname)
            || ($request instanceof \CodeIgniter\HTTP\IncomingRequest && $request->getFile($fieldname)?->isValid())) {
            return true;
        }

        // Un campo addSearch envía desde el formulario su texto y, aparte, su
        // llave: manda la llave, porque dos registros pueden llamarse igual.
        $key    = getInputValue('Ragnos_id_' . $fieldname);
        $oldKey = getInputValue('Ragnos_value_ant_Ragnos_id_' . $fieldname);
        if (is_scalar($key) && is_scalar($oldKey)) {
            return (string) $key !== (string) $oldKey;
        }

        // Mismas condiciones que RField::isInRequest(): solo se responde "no
        // cambió" cuando el campo tampoco se va a guardar.
        if ($key === null && newValue($fieldname) === null
            && getInputValue('Ragnos_value_ant_' . $fieldname) === null) {
            return false;
        }

        return (newValue($fieldname) != oldValue($fieldname));
    }
}

if (!function_exists('importModelFromController')) {
    /**
     * Intenta recuperar una instancia de modelo de la propiedad pública 'modelo' de otro controlador.
     *
     * Esta función está diseñada para un patrón arquitectónico específico donde los controladores son
     * responsables de instanciar y configurar su modelo principal, y otras partes de la aplicación
     * necesitan acceder a ese modelo preconfigurado a través del controlador.
     *
     * @param string $controllername El nombre de la clase del controlador (sin espacio de nombres, por ejemplo, 'Users', 'Products').
     * Se espera que esté en el espacio de nombres 'App\Controllers\'.
     * @return Model La instancia de modelo configurada por el controlador especificado.
     * @throws \RuntimeException Si la clase del controlador no existe, no se puede instanciar,
     * o si su propiedad pública 'modelo' no es una instancia válida de CodeIgniter Model.
     */
    function importModelFromController(string $controllername): Model
    {
        $fullClassName = "App\\Controllers\\" . $controllername; // Construir el nombre completo de la clase.

        // 1. Verificar si la clase del controlador existe
        if (!class_exists($fullClassName)) {
            $errorMessage = "La clase del controlador '{$fullClassName}' no se encontró. No se puede importar el modelo.";
            log_message('error', $errorMessage); // Registrar el error para depuración.
            throw new \RuntimeException($errorMessage);
        }

        $controllerInstance = null;
        try {
            // 2. Intentar instanciar el controlador.
            // Esto es necesario para acceder a su propiedad 'modelo' configurada.
            $controllerInstance = new $fullClassName();
        } catch (\Throwable $e) {
            // Capturar cualquier excepción durante la instanciación del controlador (por ejemplo, errores de constructor).
            $errorMessage = "No se pudo instanciar el controlador '{$fullClassName}'. Error: " . $e->getMessage();
            log_message('error', $errorMessage);
            throw new \RuntimeException($errorMessage, $e->getCode(), $e); // Relanzar con la excepción anterior.
        }

        // 3. Verificar que la propiedad 'modelo' exista y sea accesible.
        // Verificamos la accesibilidad pública implícitamente al intentar acceder a ella.
        if (!property_exists($controllerInstance, 'modelo')) {
            $errorMessage = "El controlador '{$controllername}' no tiene una propiedad pública 'modelo' inicializada.";
            log_message('error', $errorMessage);
            throw new \RuntimeException($errorMessage);
        }

        // 4. Asegurarse de que la propiedad 'modelo' contiene una instancia válida de CodeIgniter Model.
        if (!($controllerInstance->modelo instanceof Model)) {
            $errorMessage = "La propiedad 'modelo' del controlador '{$controllername}' no es una instancia de CodeIgniter\\Model.";
            log_message('error', $errorMessage);
            throw new \RuntimeException($errorMessage);
        }

        // 5. Recuperar la instancia del modelo.
        $model = $controllerInstance->modelo;

        // 6. Limpieza: Desestablecer explícitamente la instancia del controlador.
        // Aunque el recolector de basura de PHP lo manejaría eventualmente,
        // esto puede ser una buena práctica si el controlador pudiera retener recursos significativos.
        unset($controllerInstance);

        return $model;
    }
}

if (!function_exists('mapClassToURL')) {
    /**
     * Convert a fully qualified class name to a URL path
     * 
     * @param string $class Fully qualified class name
     * @return string URL path representation
     */
    function mapClassToURL(string $class): string
    {
        // Remove the first 16 characters (likely "App\Controllers\") and keep the case
        $path = substr($class, 16);

        // Replace backslashes with forward slashes for URL compatibility
        $path = str_replace('\\', '/', $path);

        return $path;
    }
}

if (!function_exists('controllerNameToURL')) {
    function controllerNameToURL(string $controllername): string
    {
        $fullClassName = "App\\Controllers\\" . $controllername;
        return mapClassToURL($fullClassName);
    }
}

if (!function_exists('moneyFormat')) {
    function moneyFormat(float $amt, ?string $currency = null, ?string $locale = null, ?int $decimals = null): string
    {
        if ($locale === null || $currency === null) {
            $config   = Ragnos::config();
            $locale   = $locale ?? ($config->locale ?? 'es_MX');
            $currency = $currency ?? ($config->currency ?? 'USD');
        }

        if (extension_loaded('intl')) {
            $effectiveLocale = ($locale === 'es_MX' && strtoupper($currency) === 'USD') ? 'en_US' : $locale;
            $formatter       = new NumberFormatter($effectiveLocale, NumberFormatter::CURRENCY);
            if ($decimals !== null) {
                $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, $decimals);
            }
            $formatted = $formatter->formatCurrency($amt, $currency);
            if ($formatted !== false) {
                return $formatted;
            }
        }

        return '$' . number_format($amt, $decimals ?? 2);
    }
}

if (!function_exists('ragnosDecimalSeparator')) {
    /**
     * Separador decimal del locale indicado o del configurado en RagnosConfig::$locale
     * (por ejemplo "," en pt_BR o es_ES y "." en es_MX o en_US).
     */
    function ragnosDecimalSeparator(?string $locale = null): string
    {
        if ($locale === null) {
            $config = function_exists('config') ? config('RagnosConfig') : null;
            $locale = is_object($config) && !empty($config->locale) ? (string) $config->locale : 'en_US';
        }

        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
            $symbol    = $formatter->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
            if ($symbol === ',' || $symbol === '.') {
                return $symbol;
            }
        }

        return '.';
    }
}

if (!function_exists('moneyToNumber')) {
    /**
     * Convierte un importe escrito por el usuario a número.
     * Cuando solo hay un tipo de separador y el texto es ambiguo ("1.500", "1,500"),
     * decide según el separador decimal del locale ($locale o RagnosConfig::$locale).
     */
    function moneyToNumber(string $amt, ?string $locale = null): float
    {
        $trimmed = trim($amt);
        if ($trimmed === '') {
            return 0.0;
        }

        // Detectar signo negativo (signo menos o formato contable entre paréntesis)
        $isNegative = str_contains($trimmed, '-')
            || (str_starts_with($trimmed, '(') && str_ends_with($trimmed, ')'));

        // Conservar únicamente dígitos, puntos y comas
        $clean = (string) preg_replace('/[^0-9.,]/', '', $trimmed);
        if ($clean === '' || !preg_match('/\d/', $clean)) {
            return 0.0;
        }

        $lastComma = strrpos($clean, ',');
        $lastDot   = strrpos($clean, '.');

        if ($lastComma !== false && $lastDot !== false) {
            // Ambos presentes: el último es el separador decimal y el otro es de miles
            if ($lastComma > $lastDot) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($lastComma !== false) {
            // Solo comas: múltiples comas, o patrón de miles (1,234) en un locale con punto decimal → miles;
            // si no → decimal
            $commaDecimal = ragnosDecimalSeparator($locale) === ',';
            if (substr_count($clean, ',') > 1 || (!$commaDecimal && preg_match('/^\d{1,3}(,\d{3})+$/', $clean))) {
                $clean = str_replace(',', '', $clean);
            } else {
                $clean = str_replace(',', '.', $clean);
            }
        } elseif ($lastDot !== false) {
            // Solo puntos: múltiples puntos (1.234.567), o patrón de miles (1.500) en un locale
            // con coma decimal (pt_BR, es_ES...) → separador de miles; si no → decimal
            $commaDecimal = ragnosDecimalSeparator($locale) === ',';
            if (substr_count($clean, '.') > 1 || ($commaDecimal && preg_match('/^\d{1,3}(\.\d{3})+$/', $clean))) {
                $clean = str_replace('.', '', $clean);
            }
        }

        $number = (float) $clean;
        return $isNegative && $number > 0 ? -$number : $number;
    }
}

if (!function_exists('decimalFormat')) {
    /**
     * Formatea un número con decimales según RagnosConfig::$locale ("1.234,50" en pt_BR, "1,234.50" en es_MX).
     */
    function decimalFormat(float|int|string $num, int $decimals = 2, ?string $locale = null): string
    {
        $num = (float) $num;
        if (extension_loaded('intl')) {
            $locale    = $locale ?? (Ragnos::config()->locale ?? 'es_MX');
            $formatter = new NumberFormatter($locale, NumberFormatter::DECIMAL);
            $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
            $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);
            $formatted = $formatter->format($num);
            if ($formatted !== false) {
                return $formatted;
            }
        }

        return number_format($num, $decimals);
    }
}

if (!function_exists('percentFormat')) {
    /**
     * Formatea un porcentaje ya expresado en puntos (39.23 → "39,23 %" en pt_BR, "39.23 %" en es_MX).
     * Usa el mismo formato que el resto de los números del locale, seguido de " %".
     */
    function percentFormat(float|int|string $num, int $decimals = 2, ?string $locale = null): string
    {
        return decimalFormat($num, $decimals, $locale) . ' %';
    }
}

if (!function_exists('integerFormat')) {
    function integerFormat(float|int $num): string
    {
        if (extension_loaded('intl')) {
            $locale    = Ragnos::config()->locale ?? 'es_MX';
            $formatter = new NumberFormatter($locale, NumberFormatter::DECIMAL);
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);
            return $formatter->format($num);
        }
        return number_format($num, 0);
    }
}

