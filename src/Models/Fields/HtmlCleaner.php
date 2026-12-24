<?php

declare(strict_types=1);

namespace Ragnos\Models\Fields;

/**
 * Limpia en el servidor el HTML de los campos htmltextarea.
 *
 * El editor del navegador ya limpia lo que se escribe en él, pero la API, la
 * importación, MCP o una petición alterada no pasan por el editor. Aquí no se
 * buscan cosas peligrosas para quitarlas: se vuelve a escribir el documento
 * solo con etiquetas, atributos y estilos conocidos, con los atributos siempre
 * entre comillas y escapados, y todo "<" que no abra una de esas etiquetas
 * queda como texto. Así el resultado no depende de cómo interprete cada
 * navegador un HTML mal formado.
 *
 * Acepta todo lo que produce el editor (RagnosRichTextEditor en ragnos.js) y
 * además imágenes y formato común que puede llegar de otros sistemas.
 */
final class HtmlCleaner
{
    private const TAGS = [
        'a', 'abbr', 'address', 'article', 'aside', 'b', 'big', 'blockquote', 'br', 'caption', 'center', 'cite',
        'code', 'col', 'colgroup', 'dd', 'del', 'dfn', 'div', 'dl', 'dt', 'em', 'figcaption', 'figure', 'font',
        'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'i', 'img', 'ins', 'kbd', 'li', 'main', 'mark',
        'nav', 'ol', 'p', 'pre', 'q', 's', 'samp', 'section', 'small', 'span', 'strike', 'strong', 'sub', 'sup',
        'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'time', 'tr', 'tt', 'u', 'ul', 'var', 'wbr',
    ];

    /** Se quitan con todo lo que llevan dentro: su contenido no es texto para leer. */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'applet', 'svg', 'math', 'template', 'title', 'xmp',
        'noembed', 'noframes', 'audio', 'video', 'canvas',
    ];

    private const VOID_TAGS = ['br', 'col', 'hr', 'img', 'wbr'];

    /** HTML permite no cerrarlas; añadir su cierre crearía párrafos vacíos. */
    private const OPTIONAL_CLOSE = ['p', 'li', 'dt', 'dd', 'td', 'th', 'tr', 'thead', 'tbody', 'tfoot', 'colgroup', 'caption'];

    private const COMMON_ATTRIBUTES = [
        'class', 'style', 'title', 'lang', 'dir', 'align', 'valign', 'width', 'height', 'colspan', 'rowspan',
    ];

    private const TAG_ATTRIBUTES = [
        'a'     => ['href', 'target', 'rel'],
        'img'   => ['src', 'alt'],
        'ol'    => ['start', 'type', 'reversed'],
        'ul'    => ['type'],
        'li'    => ['value'],
        'table' => ['border', 'cellpadding', 'cellspacing', 'bgcolor'],
        'tr'    => ['bgcolor'],
        'td'    => ['bgcolor', 'headers', 'scope'],
        'th'    => ['bgcolor', 'headers', 'scope'],
        'col'   => ['span'],
        'font'  => ['color', 'face', 'size'],
        'time'  => ['datetime'],
    ];

    /** Estilos de formato. Fuera position, z-index y similares, que tapan la página. */
    private const STYLE = '/^(?:text-(?:align|decoration|indent|transform)(?:-[a-z]+)*|list-style-type|color|background-color'
        . '|font(?:-[a-z]+)*|line-height|letter-spacing|word-spacing|white-space|vertical-align|direction|width|height'
        . '|(?:min|max)-(?:width|height)|(?:margin|padding)(?:-[a-z]+)*|border(?:-[a-z]+)*|float|clear)\s*:/i';

    public static function clean(string $html): string
    {
        $html  = str_replace("\0", '', $html);
        $out   = '';
        $open  = [];
        $count = []; // cuántas hay abiertas de cada etiqueta
        $pos   = 0;
        $total = strlen($html);

        while ($pos < $total) {
            $next = strpos($html, '<', $pos);
            if ($next === false) {
                $out .= substr($html, $pos);
                break;
            }
            $out .= substr($html, $pos, $next - $pos);
            $pos  = $next;

            // Comentarios, <!DOCTYPE> y <?xml: se quitan.
            if (preg_match('/\G<[!?]/', $html, $m, 0, $pos) === 1) {
                $mark = substr($html, $pos, 4) === '<!--' ? '-->' : '>';
                $end  = strpos($html, $mark, $pos + 2);
                if ($end === false) {
                    break;
                }
                $pos = $end + strlen($mark);
                continue;
            }

            if (preg_match('/\G<(\/?)([a-z][^\s\/<>"\']*+)((?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+)>/i', $html, $m, 0, $pos) !== 1) {
                // Un "<" suelto ("a < b"), o el comienzo de una etiqueta rota.
                $out .= '&lt;';
                $pos++;
                continue;
            }
            $pos += strlen($m[0]);
            $tag  = strtolower($m[2]);

            if ($m[1] === '/') {
                $out .= self::close($tag, $open, $count);
                continue;
            }
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                if (in_array($tag, ['svg', 'math'], true) && str_ends_with($m[3], '/')) {
                    continue;
                }
                $end = stripos($html, '</' . $tag, $pos);
                if ($end === false) {
                    break;
                }
                $pos = $end;
                continue;
            }
            if (! in_array($tag, self::TAGS, true)) {
                continue; // se quita la etiqueta y se conserva su texto
            }

            $out .= '<' . $tag . self::attributes($tag, $m[3]) . '>';
            if (! in_array($tag, self::VOID_TAGS, true)) {
                $open[]      = $tag;
                $count[$tag] = ($count[$tag] ?? 0) + 1;
            }
        }

        // Lo que quedó abierto se cierra: no debe alcanzar al resto de la página.
        while ($open !== []) {
            $out .= self::closing(array_pop($open));
        }

        return $out;
    }

    /**
     * Cierra $tag y lo que siga abierto dentro. Un cierre sin apertura se
     * descarta: un "</div>" suelto cerraría un elemento de la página.
     *
     * @param list<string>       $open
     * @param array<string, int> $count
     */
    private static function close(string $tag, array &$open, array &$count): string
    {
        if (($count[$tag] ?? 0) === 0) {
            return '';
        }
        $out = '';
        while (($last = array_pop($open)) !== $tag) {
            $count[$last]--;
            $out .= self::closing($last);
        }
        $count[$tag]--;

        return $out . '</' . $tag . '>';
    }

    private static function closing(string $tag): string
    {
        return in_array($tag, self::OPTIONAL_CLOSE, true) ? '' : '</' . $tag . '>';
    }

    private static function attributes(string $tag, string $source): string
    {
        $allowed = [...self::COMMON_ATTRIBUTES, ...(self::TAG_ATTRIBUTES[$tag] ?? [])];
        $result  = [];
        preg_match_all('/([^\s"\'<>\/=]++)(?:\s*+=\s*+("[^"]*+"|\'[^\']*+\'|[^\s"\'<>]++))?/', $source, $found, PREG_SET_ORDER);

        foreach ($found as $attribute) {
            $name = strtolower($attribute[1]);
            if (! in_array($name, $allowed, true) || array_key_exists($name, $result)) {
                continue;
            }
            $value = $attribute[2] ?? '';
            if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                $value = substr($value, 1, -1);
            }
            // Se revisa y se escribe el mismo valor ya decodificado: lo que el
            // navegador lea es exactamente lo que aquí se aprobó.
            $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $value = match ($name) {
                'href'  => self::url($value, '/^(?:https?|mailto|tel)$/i'),
                'src'   => self::url($value, '/^https?$/i', true),
                'style' => self::style($value),
                default => $value,
            };
            if ($value !== null) {
                $result[$name] = $value;
            }
        }

        if ($tag === 'a') {
            if (strtolower($result['target'] ?? '') === '_blank') {
                $result['rel'] = 'noopener noreferrer';
            } else {
                unset($result['target'], $result['rel']);
            }
        }

        $out = '';
        foreach ($result as $name => $value) {
            $out .= ' ' . $name . '="' . htmlspecialchars($value, ENT_COMPAT | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8') . '"';
        }

        return $out;
    }

    /** La dirección, o null si su esquema no está permitido. */
    private static function url(string $url, string $schemes, bool $image = false): ?string
    {
        // El navegador ignora espacios y controles en "java\nscript:".
        $plain = (string) preg_replace('/[\x00-\x20\x7F]+/', '', $url);
        if (preg_match('/^([^\/?#]*?):/', $plain, $m) !== 1) {
            return $url; // relativa, ancla o //servidor
        }
        if (preg_match($schemes, $m[1]) === 1
            || ($image && preg_match('/^data:image\/(?:png|gif|jpe?g|webp);base64,/i', $plain) === 1)) {
            return $url;
        }

        return null;
    }

    private static function style(string $style): ?string
    {
        // Escapes y comentarios de CSS sirven para disfrazar url() y similares.
        if (preg_match('/[\\\\<>@{}]|\/\*/', $style) === 1) {
            return null;
        }
        $rules = array_filter(array_map('trim', explode(';', $style)), static fn (string $rule): bool => $rule !== '');
        $safe  = array_filter($rules, static fn (string $rule): bool => preg_match(self::STYLE, $rule) === 1
            && preg_match('/url|expression|javascript|image/i', $rule) !== 1);
        if ($safe === []) {
            return null;
        }

        return count($safe) === count($rules) ? $style : implode('; ', $safe);
    }
}
