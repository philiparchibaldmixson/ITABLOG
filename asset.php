<?php
/**
 * Entrega os bundles de CSS/JS (minificados, com gzip) e as fontes, sempre com cache longo.
 * Como não há .htaccess, compressão e cabeçalhos de cache são feitos aqui.
 * Não abre sessão nem conecta ao banco.
 */
define('ITABLOG', 1);

$root = __DIR__;
$bundles = [
    'site.css'  => ['css/base.css', 'css/site.css'],
    'admin.css' => ['css/base.css', 'css/admin.css'],
    'site.js'   => ['js/app.js', 'js/site.js'],
    'admin.js'  => ['js/app.js', 'js/admin.js'],
];

// Fontes: arquivos já comprimidos, entregues como estão, com cache longo (a URL leva a versão).
$fonts = [
    'inter.woff2'        => 'fonts/inter-latin-wght-normal.woff2',
    'inter-italic.woff2' => 'fonts/inter-latin-wght-italic.woff2',
    'fraunces.woff2'     => 'fonts/fraunces-latin-wght-normal.woff2',
];

$name = isset($_GET['f']) && is_string($_GET['f']) ? $_GET['f'] : '';

if (isset($fonts[$name])) {
    $path = $root . '/assets/' . $fonts[$name];
    if (!is_file($path)) {
        http_response_code(404);
        exit;
    }
    $etag = '"' . md5($name . '|' . filemtime($path) . '|' . filesize($path)) . '"';
    header_remove('X-Powered-By');
    header('Content-Type: font/woff2');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=31536000, immutable');
    header('ETag: ' . $etag);
    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
        http_response_code(304);
        exit;
    }
    if (!ini_get('zlib.output_compression')) {
        header('Content-Length: ' . filesize($path));
    }
    readfile($path);
    exit;
}

if (!isset($bundles[$name])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Recurso não encontrado.');
}

$isCss = substr($name, -4) === '.css';
$mtime = 0;
foreach ($bundles[$name] as $file) {
    $mtime = max($mtime, (int) @filemtime($root . '/assets/' . $file));
}
$etag = '"' . md5($name . '|' . $mtime) . '"';

header_remove('X-Powered-By');
header('Content-Type: ' . ($isCss ? 'text/css' : 'application/javascript') . '; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('Vary: Accept-Encoding');

if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

$cacheFile = $root . '/app/cache/asset-' . md5($name) . '.php';
$body = null;
if (is_file($cacheFile)) {
    $cached = include $cacheFile;
    if (is_array($cached) && ($cached['m'] ?? 0) === $mtime) {
        $body = (string) $cached['b'];
    }
}

if ($body === null) {
    $body = '';
    foreach ($bundles[$name] as $file) {
        $body .= (string) @file_get_contents($root . '/assets/' . $file) . "\n";
    }
    if ($isCss) {
        $body = (string) preg_replace('~/\*.*?\*/~s', '', $body);
        $body = (string) preg_replace('~\s+~', ' ', $body);
        $body = (string) preg_replace('~\s*([{};,])\s*~', '$1', $body);
        $body = str_replace([': ', ';}'], [':', '}'], $body);
    } else {
        // Minificação conservadora: só comentários de linha inteira, recuo e linhas vazias.
        $lines = [];
        foreach (preg_split('~\R~', $body) ?: [] as $line) {
            $line = trim($line);
            if ($line !== '' && strncmp($line, '//', 2) !== 0) {
                $lines[] = $line;
            }
        }
        $body = implode("\n", $lines);
    }
    $body = trim($body);
    $php = "<?php if (!defined('ITABLOG')) { http_response_code(403); exit; } return " . var_export(['m' => $mtime, 'b' => $body], true) . ';';
    if (@file_put_contents($cacheFile, $php, LOCK_EX) !== false && function_exists('opcache_invalidate')) {
        @opcache_invalidate($cacheFile, true);
    }
}

$acceptsGzip = strpos((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false;
// Se o servidor já comprime a saída do PHP, não comprime de novo nem informa o tamanho.
if (!ini_get('zlib.output_compression')) {
    if ($acceptsGzip && function_exists('gzencode')) {
        $body = gzencode($body, 6);
        header('Content-Encoding: gzip');
    }
    header('Content-Length: ' . strlen($body));
}
echo $body;
