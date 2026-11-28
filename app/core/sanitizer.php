<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

/**
 * Sanitização por whitelist: o HTML é reconstruído do zero. Só tags e atributos
 * permitidos são reemitidos; todo o resto vira texto escapado ou é descartado.
 */
function sanitize_html(string $html): string
{
    static $allowed = [
        'p' => [], 'br' => [], 'hr' => [], 'h2' => [], 'h3' => [], 'h4' => [],
        'strong' => [], 'em' => [], 'u' => [], 's' => [], 'mark' => [], 'small' => [], 'sub' => [], 'sup' => [],
        'blockquote' => [], 'cite' => [], 'ul' => [], 'ol' => ['start'], 'li' => [],
        'pre' => [], 'code' => [], 'kbd' => [],
        'a' => ['href', 'title', 'target'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'figure' => [], 'figcaption' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];
    static $alias = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'h1' => 'h2', 'h5' => 'h4', 'h6' => 'h4', 'div' => 'p'];
    static $void = ['br', 'hr', 'img'];
    static $block = ['p', 'h2', 'h3', 'h4', 'blockquote', 'ul', 'ol', 'li', 'pre', 'hr', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tr', 'th', 'td'];

    if (strlen($html) > 2000000) {
        $html = substr($html, 0, 2000000);
    }
    if (!mb_check_encoding($html, 'UTF-8')) {
        $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');
    }
    $html = str_replace("\0", '', $html);
    $html = (string) preg_replace('~<!--.*?-->~s', '', $html);
    $html = (string) preg_replace(
        '~<(script|style|iframe|frame|frameset|object|embed|applet|noscript|template|svg|math|form|textarea|select|button|head|title|xmp|plaintext|noembed|noframes)\b[^>]*>.*?</\1\s*>~is',
        '',
        $html
    );
    $html = (string) preg_replace('~<[!?][^>]*>~', '', $html);

    $out = '';
    $stack = [];
    $pieces = preg_split('~(<[^<>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    foreach ($pieces as $piece) {
        if ($piece === '') {
            continue;
        }
        if ($piece[0] !== '<' || !preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9]*)(\s[^<>]*?)?\s*/?>$~s', $piece, $m)) {
            // Texto solto na raiz ganha um parágrafo, para o conteúdo sair sempre bem formado.
            if (!$stack) {
                if (trim(str_replace('&nbsp;', ' ', $piece)) === '') {
                    continue;
                }
                $out .= '<p>';
                $stack[] = 'p';
            }
            $out .= htmlspecialchars($piece, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
            continue;
        }
        $closing = $m[1] === '/';
        $tag = strtolower($m[2]);
        $tag = $alias[$tag] ?? $tag;
        if (!isset($allowed[$tag])) {
            continue;
        }
        if ($closing) {
            if (in_array($tag, $void, true) || !in_array($tag, $stack, true)) {
                continue;
            }
            while ($stack) {
                $top = array_pop($stack);
                $out .= '</' . $top . '>';
                if ($top === $tag) {
                    break;
                }
            }
            continue;
        }
        $attrs = sanitize_attributes($tag, $m[3] ?? '', $allowed[$tag]);
        if ($tag === 'img' && !str_contains($attrs, ' src=')) {
            continue;
        }
        if ($tag === 'a' && !str_contains($attrs, ' href=')) {
            $attrs = '';
        }
        if (in_array($tag, $block, true)) {
            // Parágrafo não contém blocos: fecha o que estiver aberto (comum ao converter <div>).
            while (in_array('p', $stack, true)) {
                $out .= '</' . array_pop($stack) . '>';
            }
        } elseif (!$stack) {
            if ($tag === 'br') {
                continue;
            }
            $out .= '<p>';
            $stack[] = 'p';
        }
        $out .= '<' . $tag . $attrs . '>';
        if (!in_array($tag, $void, true)) {
            $stack[] = $tag;
        }
    }
    while ($stack) {
        $out .= '</' . array_pop($stack) . '>';
    }
    $out = (string) preg_replace('~<p>(\s|&nbsp;|<br>)*</p>~', '', $out);
    return trim($out);
}

function sanitize_attributes(string $tag, string $raw, array $allowed): string
{
    if (!$allowed || trim($raw) === '') {
        return '';
    }
    $out = '';
    $seen = [];
    $blank = false;
    preg_match_all('~([a-zA-Z][a-zA-Z0-9_:-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))~', $raw, $matches, PREG_SET_ORDER);
    foreach ($matches as $a) {
        $name = strtolower($a[1]);
        if (!in_array($name, $allowed, true) || isset($seen[$name])) {
            continue;
        }
        $value = html_entity_decode((string) ($a[2] !== '' ? $a[2] : ($a[3] ?? '') . ($a[4] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($name === 'href' || $name === 'src') {
            $value = sanitize_url($value, $name === 'href');
            if ($value === '') {
                continue;
            }
        } elseif (in_array($name, ['width', 'height', 'colspan', 'rowspan', 'start'], true)) {
            if (!preg_match('/^\d{1,4}$/', $value)) {
                continue;
            }
        } elseif ($name === 'target') {
            if ($value !== '_blank') {
                continue;
            }
            $blank = true;
        } else {
            $value = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, 300);
        }
        $seen[$name] = true;
        $out .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }
    if ($tag === 'a' && $blank) {
        $out .= ' rel="noopener noreferrer"';
    }
    if ($tag === 'img' && isset($seen['src'])) {
        if (!isset($seen['alt'])) {
            $out .= ' alt=""';
        }
        $out .= ' loading="lazy" decoding="async"';
    }
    return $out;
}

/** Aceita apenas http, https, mailto/tel (em links) e caminhos relativos. */
function sanitize_url(string $url, bool $isLink): string
{
    $url = trim($url);
    $probe = (string) preg_replace('/[\x00-\x20\x7f]+/', '', $url);
    if ($probe === '' || strlen($url) > 2000) {
        return '';
    }
    if (preg_match('~^([a-zA-Z][a-zA-Z0-9+.\-]*):~', $probe, $m)) {
        $scheme = strtolower($m[1]);
        $ok = $isLink ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'];
        if (!in_array($scheme, $ok, true)) {
            return '';
        }
    }
    return $probe === $url ? $url : $probe;
}

/** Adiciona âncoras aos títulos e devolve [html, índice]. */
function build_toc(string $html): array
{
    $toc = [];
    $used = [];
    $html = (string) preg_replace_callback('~<(h2|h3)>(.*?)</\1>~s', function ($m) use (&$toc, &$used) {
        $text = plain_text($m[2]);
        if ($text === '') {
            return $m[0];
        }
        $base = slugify($text) ?: 'secao';
        $id = $base;
        $n = 2;
        while (isset($used[$id])) {
            $id = $base . '-' . $n++;
        }
        $used[$id] = true;
        $toc[] = ['id' => $id, 'text' => $text, 'level' => $m[1] === 'h2' ? 2 : 3];
        return '<' . $m[1] . ' id="' . $id . '">' . $m[2] . '</' . $m[1] . '>';
    }, $html);
    return [$html, $toc];
}

/** No banco, imagens internas ficam como "uploads/..." para o site poder mudar de pasta. */
function content_collapse_urls(string $html): string
{
    $prefix = preg_quote(base_path() . '/uploads/', '~');
    $origin = preg_quote(site_origin(), '~');
    return (string) preg_replace('~(\ssrc=")(?:' . $origin . ')?' . $prefix . '~', '$1uploads/', $html);
}

function content_expand_urls(string $html): string
{
    return str_replace(' src="uploads/', ' src="' . e(base_path()) . '/uploads/', $html);
}
