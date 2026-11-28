<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle) { return $needle === '' || strpos($haystack, $needle) !== false; }
}
if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle) { return strncmp($haystack, $needle, strlen($needle)) === 0; }
}
if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle) { return $needle === '' || substr($haystack, -strlen($needle)) === $needle; }
}

/* ---------- Configuração e ajustes ---------- */

function config(string $key, $default = null)
{
    $cfg = $GLOBALS['itb_config'] ?? null;
    foreach (explode('.', $key) as $part) {
        if (!is_array($cfg) || !array_key_exists($part, $cfg)) {
            return $default;
        }
        $cfg = $cfg[$part];
    }
    return $cfg;
}

function is_installed(): bool
{
    return (bool) config('installed', false);
}

function is_debug(): bool
{
    return (bool) config('debug', false);
}

function settings_all(bool $refresh = false): array
{
    static $cache = null;
    if ($cache === null || $refresh) {
        $cache = [];
        foreach (db_all('SELECT name, value FROM #_settings') as $r) {
            $cache[$r['name']] = (string) $r['value'];
        }
    }
    return $cache;
}

function setting(string $key, string $default = ''): string
{
    $all = settings_all();
    return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
}

function setting_on(string $key): bool
{
    return setting($key, '0') === '1';
}

function set_setting(string $key, string $value): void
{
    q('INSERT INTO #_settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$key, $value]);
    settings_all(true);
}

/* ---------- Saída e requisição ---------- */

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function post_raw(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? $v : '';
}

function get(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_ajax(): bool
{
    return strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function redirect(string $url, int $code = 302): void
{
    header('Location: ' . $url, true, $code);
    exit;
}

/* ---------- URLs ---------- */

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Caminho da pasta do blog na URL, sem barra final ("" na raiz do domínio). */
function base_path(): string
{
    static $bp = null;
    if ($bp !== null) {
        return $bp;
    }
    $fixed = (string) config('base_url', '');
    if ($fixed !== '') {
        return $bp = rtrim((string) parse_url($fixed, PHP_URL_PATH), '/');
    }
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    if (defined('ITABLOG_ADMIN')) {
        $dir = str_replace('\\', '/', dirname($dir));
    }
    return $bp = rtrim($dir, '/');
}

function site_origin(): string
{
    $fixed = (string) config('base_url', '');
    if ($fixed !== '') {
        $p = parse_url($fixed);
        if (!empty($p['scheme']) && !empty($p['host'])) {
            return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        }
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-zA-Z0-9.\-]+(:\d{1,5})?$/', $host)) {
        $host = 'localhost';
    }
    return (is_https() ? 'https' : 'http') . '://' . $host;
}

function base_url(): string
{
    return site_origin() . base_path();
}

function url(string $page = 'home', array $params = []): string
{
    $base = base_path() . '/';
    if ($page !== 'home') {
        $params = ['p' => $page] + $params;
    }
    return $params ? $base . 'index.php?' . http_build_query($params) : $base;
}

function abs_url(string $page = 'home', array $params = []): string
{
    return site_origin() . url($page, $params);
}

function admin_url(string $file = 'index.php', array $params = []): string
{
    return base_path() . '/admin/' . $file . ($params ? '?' . http_build_query($params) : '');
}

function post_url(array $post, bool $absolute = false): string
{
    return $absolute ? abs_url('post', ['slug' => $post['slug']]) : url('post', ['slug' => $post['slug']]);
}

function upload_url(string $path): string
{
    return base_path() . '/uploads/' . ltrim($path, '/');
}

function img_url(string $file): string
{
    return base_path() . '/assets/img/' . $file;
}

/** URL de um bundle de CSS/JS servido por asset.php (minificado, gzip e cache longo). */
function asset_url(string $bundle): string
{
    $map = asset_bundles();
    $v = 0;
    foreach ($map[$bundle] ?? [] as $f) {
        $v = max($v, (int) @filemtime(ITB_ROOT . '/assets/' . $f));
    }
    return base_path() . '/asset.php?f=' . rawurlencode($bundle) . '&v=' . base_convert((string) $v, 10, 36);
}

function asset_bundles(): array
{
    return [
        'site.css'  => ['css/base.css', 'css/site.css'],
        'admin.css' => ['css/base.css', 'css/admin.css'],
        'site.js'   => ['js/app.js', 'js/site.js'],
        'admin.js'  => ['js/app.js', 'js/admin.js'],
    ];
}

/** Aceita apenas destinos internos, para evitar redirecionamento aberto. */
function safe_next(string $next, string $fallback): string
{
    if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, '\\') || preg_match('/[\r\n]/', $next)) {
        return $fallback;
    }
    $bp = base_path();
    return ($bp === '' || str_starts_with($next, $bp . '/')) ? $next : $fallback;
}

function current_uri(): string
{
    return (string) ($_SERVER['REQUEST_URI'] ?? base_path() . '/');
}

/** Conteúdo do robots.txt, usado por robots.php e pelo arquivo estático gerado na instalação. */
function robots_body(): string
{
    $bp = base_path();
    $lines = ['User-agent: *'];
    foreach (['/admin/', '/app/', '/install.php', '/index.php?p=busca', '/index.php?p=entrar', '/index.php?p=cadastro', '/index.php?p=conta', '/index.php?p=favoritos'] as $path) {
        $lines[] = 'Disallow: ' . $bp . $path;
    }
    $lines[] = '';
    $lines[] = 'Sitemap: ' . base_url() . '/sitemap.php';
    return implode("\n", $lines) . "\n";
}

/* ---------- Texto ---------- */

function plain_text(string $html): string
{
    $text = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', ' ', $html);
    $text = preg_replace('/<[^>]+>/', ' ', (string) $text);
    $text = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

function str_limit(string $s, int $max): string
{
    return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 1)) . '…' : $s;
}

function reading_time(string $html): int
{
    $words = preg_match_all('/\S+/u', plain_text($html));
    return max(1, (int) ceil($words / 200));
}

function slugify(string $s): string
{
    $s = mb_strtolower(trim($s), 'UTF-8');
    $s = strtr($s, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
    ]);
    $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return trim(substr($s, 0, 90), '-');
}

function unique_slug(string $table, string $slug, int $ignoreId = 0): string
{
    $base = $slug !== '' ? $slug : 'item';
    $try = $base;
    $i = 2;
    while ((int) db_val("SELECT COUNT(*) FROM #_{$table} WHERE slug = ? AND id <> ?", [$try, $ignoreId]) > 0) {
        $try = $base . '-' . $i++;
    }
    return $try;
}

function is_email(string $v): bool
{
    return strlen($v) <= 190 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
}

/** Valida URL http(s) informada pelo usuário; devolve "" se inválida. */
function clean_http_url(string $v): string
{
    $v = trim($v);
    if ($v === '' || strlen($v) > 255 || !preg_match('~^https?://[^\s<>"\']+$~i', $v)) {
        return '';
    }
    return $v;
}

/* ---------- Datas ---------- */

function now(): string
{
    return date('Y-m-d H:i:s');
}

function fmt_date(?string $dt, string $style = 'long'): string
{
    $t = $dt ? strtotime($dt) : false;
    if (!$t) {
        return '—';
    }
    $months = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    $m = $months[(int) date('n', $t) - 1];
    switch ($style) {
        case 'short':
            return date('j', $t) . ' ' . mb_substr($m, 0, 3) . '. ' . date('Y', $t);
        case 'datetime':
            return date('d/m/Y H:i', $t);
        default:
            return date('j', $t) . ' de ' . $m . ' de ' . date('Y', $t);
    }
}

function time_ago(?string $dt): string
{
    $t = $dt ? strtotime($dt) : false;
    if (!$t) {
        return '—';
    }
    $d = time() - $t;
    if ($d < 60) {
        return 'agora mesmo';
    }
    if ($d < 3600) {
        return 'há ' . (int) floor($d / 60) . ' min';
    }
    if ($d < 86400) {
        return 'há ' . (int) floor($d / 3600) . ' h';
    }
    if ($d < 86400 * 7) {
        $n = (int) floor($d / 86400);
        return 'há ' . $n . ($n === 1 ? ' dia' : ' dias');
    }
    return fmt_date($dt, 'short');
}

/* ---------- Mensagens flash ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($f) ? $f : [];
}

/* ---------- Paginação ---------- */

function paginate(int $total, int $perPage, int $page): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    return ['total' => $total, 'per' => $perPage, 'page' => $page, 'pages' => $pages, 'offset' => ($page - 1) * $perPage];
}

function pagination_html(array $pg, callable $urlFor): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $cur = $pg['page'];
    $last = $pg['pages'];
    $nums = array_unique(array_filter([1, $cur - 1, $cur, $cur + 1, $last], function ($n) use ($last) {
        return $n >= 1 && $n <= $last;
    }));
    sort($nums);
    $h = '<nav class="pagination" aria-label="Paginação">';
    $h .= $cur > 1
        ? '<a class="pagination__item" rel="prev" href="' . e($urlFor($cur - 1)) . '" aria-label="Página anterior">' . icon('chevron-left', 18) . '</a>'
        : '<span class="pagination__item is-disabled" aria-hidden="true">' . icon('chevron-left', 18) . '</span>';
    $prev = 0;
    foreach ($nums as $n) {
        if ($prev && $n > $prev + 1) {
            $h .= '<span class="pagination__gap" aria-hidden="true">…</span>';
        }
        $h .= $n === $cur
            ? '<span class="pagination__item is-current" aria-current="page">' . $n . '</span>'
            : '<a class="pagination__item" href="' . e($urlFor($n)) . '" aria-label="Página ' . $n . '">' . $n . '</a>';
        $prev = $n;
    }
    $h .= $cur < $last
        ? '<a class="pagination__item" rel="next" href="' . e($urlFor($cur + 1)) . '" aria-label="Próxima página">' . icon('chevron-right', 18) . '</a>'
        : '<span class="pagination__item is-disabled" aria-hidden="true">' . icon('chevron-right', 18) . '</span>';
    return $h . '</nav>';
}

/* ---------- Cache em arquivo (protegido por guarda) ---------- */

function cache_file(string $key): string
{
    return ITB_APP . '/cache/' . md5($key) . '.php';
}

function cache_remember(string $key, int $ttl, callable $producer)
{
    $file = cache_file($key);
    if (is_file($file) && filemtime($file) + $ttl > time()) {
        $data = include $file;
        if (is_array($data) && array_key_exists('v', $data)) {
            return $data['v'];
        }
    }
    $value = $producer();
    cache_write($file, $value);
    return $value;
}

function cache_write(string $file, $value): void
{
    $php = "<?php if (!defined('ITABLOG')) { http_response_code(403); exit; } return " . var_export(['v' => $value], true) . ';';
    // O temporário também é .php (com guarda): nem por um instante existe arquivo legível pela web.
    $tmp = dirname($file) . '/tmp-' . bin2hex(random_bytes(6)) . '.php';
    if (@file_put_contents($tmp, $php, LOCK_EX) !== false) {
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
        } elseif (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }
}

function cache_flush(): void
{
    foreach (glob(ITB_APP . '/cache/*.php') ?: [] as $f) {
        @unlink($f);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($f, true);
        }
    }
}

/* ---------- Log e erros ---------- */

function app_log(string $level, string $message): void
{
    $file = ITB_APP . '/logs/app-' . date('Y-m') . '.php';
    $line = '[' . date('Y-m-d H:i:s') . '] [' . $level . '] ' . str_replace(["\r", "\n"], ' ', $message) . "\n";
    if (!is_file($file)) {
        $line = "<?php http_response_code(403); exit; ?>\n" . $line;
    }
    @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
}

function itb_error_handler(int $no, string $msg, string $file = '', int $line = 0): bool
{
    if (!(error_reporting() & $no)) {
        return false;
    }
    app_log('php', $msg . ' em ' . $file . ':' . $line);
    return true;
}

function itb_exception_handler(Throwable $ex): void
{
    app_log('erro', get_class($ex) . ': ' . $ex->getMessage() . ' em ' . $ex->getFile() . ':' . $ex->getLine());
    $detail = is_debug() ? get_class($ex) . ': ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')' : '';
    $isDb = $ex instanceof PDOException;
    error_page(
        500,
        $isDb ? 'Serviço temporariamente indisponível' : 'Algo deu errado',
        $isDb ? 'Não foi possível acessar o banco de dados. Tente novamente em instantes.' : 'Ocorreu um erro inesperado. Nossa equipe foi notificada.',
        $detail
    );
}

function itb_shutdown_handler(): void
{
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        app_log('fatal', $err['message'] . ' em ' . $err['file'] . ':' . $err['line']);
        if (!headers_sent()) {
            error_page(500, 'Algo deu errado', 'Ocorreu um erro inesperado. Tente novamente em instantes.', is_debug() ? $err['message'] : '');
        }
    }
}

/** Página de erro autônoma: não depende de banco nem de layout. */
function error_page(int $code, string $title, string $message, string $detail = ''): void
{
    if (ob_get_level() > 0) {
        @ob_clean();
    }
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
    }
    if (is_ajax() || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
        echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $home = e(base_path() . '/');
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . e($title) . ' · ITABLOG</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#FAFAF7;color:#1C1A17;padding:24px}'
        . 'main{max-width:480px;text-align:center}.c{font-size:72px;font-weight:800;color:#0F766E;line-height:1;letter-spacing:-.04em}h1{font-size:24px;margin:16px 0 8px}p{color:#55514A;line-height:1.6;margin:0 0 24px}'
        . 'a{display:inline-block;background:#0F766E;color:#fff;text-decoration:none;padding:12px 22px;border-radius:999px;font-weight:600}code{display:block;margin:0 0 24px;padding:12px;background:#F1EFE9;border-radius:8px;font-size:13px;text-align:left;word-break:break-word}'
        . '@media(prefers-color-scheme:dark){body{background:#0D1211;color:#ECEFEA}p{color:#B4BAB3}.c{color:#2DD4BF}a{background:#2DD4BF;color:#04211D}code{background:#1C2423}}</style></head>'
        . '<body><main><div class="c">' . $code . '</div><h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
        . ($detail !== '' ? '<code>' . e($detail) . '</code>' : '')
        . '<a href="' . $home . '">Voltar ao início</a></main></body></html>';
    exit;
}

function abort(int $code = 404, string $message = ''): void
{
    if ($code === 404 && !defined('ITABLOG_ADMIN') && function_exists('site_not_found')) {
        site_not_found();
    }
    $titles = [403 => 'Acesso negado', 404 => 'Página não encontrada', 419 => 'Sessão expirada', 429 => 'Muitas tentativas'];
    $defaults = [
        403 => 'Você não tem permissão para acessar este recurso.',
        404 => 'O conteúdo que você procura não existe ou foi movido.',
        419 => 'Sua sessão expirou ou o formulário é inválido. Volte e tente novamente.',
        429 => 'Você fez muitas tentativas em pouco tempo. Aguarde alguns minutos.',
    ];
    error_page($code, $titles[$code] ?? 'Erro', $message !== '' ? $message : ($defaults[$code] ?? 'Não foi possível concluir a operação.'));
}

/* ---------- Cabeçalhos de segurança ---------- */

function csp_nonce(): string
{
    static $nonce = null;
    return $nonce ?? ($nonce = base64_encode(random_bytes(16)));
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    $script = "script-src 'self' 'nonce-" . csp_nonce() . "'";
    $connect = "connect-src 'self'";
    // Scripts de analytics configurados pelo administrador exigem origens externas.
    if (is_installed() && !defined('ITABLOG_INSTALLER') && !defined('ITABLOG_ADMIN') && !defined('ITABLOG_LIGHT') && setting('analytics_code') !== '') {
        $script .= ' https:';
        $connect .= ' https:';
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; font-src 'self'; "
        . $script . '; ' . $connect . "; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    header_remove('X-Powered-By');
}

/* ---------- E-mail ---------- */

function send_mail(string $to, string $subject, string $html): bool
{
    if (!is_email($to)) {
        return false;
    }
    $host = preg_replace('/:\d+$/', '', (string) parse_url(site_origin(), PHP_URL_HOST));
    $from = setting('mail_from');
    if (!is_email($from)) {
        $from = 'no-reply@' . ($host ?: 'localhost');
    }
    $name = trim((string) preg_replace('/[\r\n"<>]+/', ' ', setting('site_name', 'ITABLOG')));
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>',
        'X-Mailer: ITABLOG',
    ];
    $body = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1C1A17;max-width:560px">' . $html
        . '<hr style="border:0;border-top:1px solid #E5E3DC;margin:24px 0"><p style="color:#6B665E;font-size:13px">' . e($name) . '</p></div>';
    if (is_debug()) {
        app_log('mail', 'Para ' . $to . ' | ' . $subject . ' | ' . plain_text($html));
    }
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers));
    if (!$ok) {
        app_log('mail', 'Falha ao enviar para ' . $to . ' (' . $subject . ')');
    }
    return $ok;
}

/* ---------- Cores ---------- */

function hex_rgb(string $hex): array
{
    $hex = ltrim($hex, '#');
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

function is_hex_color(string $v): bool
{
    return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', $v);
}

function hex_mix(string $a, string $b, float $t): string
{
    $x = hex_rgb($a);
    $y = hex_rgb($b);
    $out = '#';
    for ($i = 0; $i < 3; $i++) {
        $out .= str_pad(dechex((int) round($x[$i] + ($y[$i] - $x[$i]) * $t)), 2, '0', STR_PAD_LEFT);
    }
    return $out;
}

function hex_luminance(string $hex): float
{
    $l = 0.0;
    foreach (hex_rgb($hex) as $i => $c) {
        $c /= 255;
        $c = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
        $l += $c * [0.2126, 0.7152, 0.0722][$i];
    }
    return $l;
}

function contrast_ratio(string $a, string $b): float
{
    $la = hex_luminance($a);
    $lb = hex_luminance($b);
    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

/** Escurece ou clareia a cor até atingir o contraste mínimo sobre o fundo. */
function color_for_contrast(string $color, string $bg, float $min = 4.5): string
{
    $target = hex_luminance($bg) > 0.5 ? '#000000' : '#ffffff';
    for ($t = 0.0; $t <= 1.0; $t += 0.05) {
        $c = hex_mix($color, $target, $t);
        if (contrast_ratio($c, $bg) >= $min) {
            return $c;
        }
    }
    return $target;
}

/* ---------- Componentes pequenos ---------- */

function avatar_html(array $user, int $size = 40, string $class = ''): string
{
    $name = (string) ($user['name'] ?? ($user['author_name'] ?? '?'));
    $avatar = (string) ($user['avatar'] ?? ($user['author_avatar'] ?? ''));
    $cls = trim('avatar ' . $class);
    if ($avatar !== '') {
        return '<img class="' . $cls . '" src="' . e(upload_url($avatar)) . '" alt="" width="' . $size . '" height="' . $size . '" loading="lazy" decoding="async">';
    }
    $parts = preg_split('/\s+/u', trim($name)) ?: ['?'];
    $ini = mb_strtoupper(mb_substr($parts[0], 0, 1) . (count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : ''));
    $hue = crc32($name) % 360;
    return '<span class="' . $cls . ' avatar--initials" style="width:' . $size . 'px;height:' . $size . 'px;font-size:' . round($size * 0.4) . 'px;background:hsl(' . $hue . ' 45% 30%)" aria-hidden="true">' . e($ini) . '</span>';
}

function status_label(string $status): string
{
    $map = [
        'draft' => 'Rascunho', 'review' => 'Em revisão', 'scheduled' => 'Agendado', 'published' => 'Publicado', 'archived' => 'Arquivado',
        'pending' => 'Pendente', 'approved' => 'Aprovado', 'spam' => 'Spam', 'active' => 'Ativo', 'blocked' => 'Bloqueado', 'unsubscribed' => 'Cancelado',
    ];
    return $map[$status] ?? $status;
}

function status_badge(string $status): string
{
    $tone = [
        'published' => 'success', 'approved' => 'success', 'active' => 'success', 'scheduled' => 'info', 'review' => 'warning',
        'pending' => 'warning', 'draft' => 'neutral', 'archived' => 'neutral', 'unsubscribed' => 'neutral', 'spam' => 'danger', 'blocked' => 'danger',
    ];
    return '<span class="badge badge--' . ($tone[$status] ?? 'neutral') . '">' . e(status_label($status)) . '</span>';
}
