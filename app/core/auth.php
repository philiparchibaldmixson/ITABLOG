<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

/* ---------- Sessão ---------- */

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    session_name('itablog_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_path() . '/',
        'domain'   => '',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function auth_sig(array $user): string
{
    return hash_hmac('sha256', $user['id'] . '|' . $user['password_hash'], (string) config('secret', ''));
}

function current_user(): ?array
{
    if (array_key_exists('itb_user', $GLOBALS)) {
        return $GLOBALS['itb_user'];
    }
    $user = null;
    $uid = (int) ($_SESSION['uid'] ?? 0);
    if ($uid > 0) {
        $row = db_row("SELECT * FROM #_users WHERE id = ? AND status = 'active'", [$uid]);
        // A assinatura muda quando a senha muda: derruba as outras sessões.
        if ($row && hash_equals(auth_sig($row), (string) ($_SESSION['sig'] ?? ''))) {
            $user = $row;
        } else {
            unset($_SESSION['uid'], $_SESSION['sig']);
        }
    }
    return $GLOBALS['itb_user'] = $user;
}

function auth_attempt(string $email, string $password): ?array
{
    $user = db_row('SELECT * FROM #_users WHERE email = ?', [$email]);
    // Hash fictício mantém o tempo de resposta parecido quando o e-mail não existe.
    $hash = $user['password_hash'] ?? '$2y$10$7rLSvRVyTQORapkDOqmkhetjF6H9lJHngr4hJMSM2lHObJbW5EQh6';
    $ok = password_verify($password, $hash);
    if (!$user || !$ok || $user['status'] !== 'active') {
        return null;
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        $user['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        db_update('users', ['password_hash' => $user['password_hash']], 'id = ?', [(int) $user['id']]);
    }
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['sig'] = auth_sig($user);
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    $GLOBALS['itb_user'] = $user;
    db_update('users', ['last_login_at' => now()], 'id = ?', [(int) $user['id']]);
    audit('login', 'user', (int) $user['id']);
}

function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    $GLOBALS['itb_user'] = null;
}

function password_error(string $password): string
{
    if (strlen($password) < 8) {
        return 'A senha deve ter pelo menos 8 caracteres.';
    }
    if (strlen($password) > 200) {
        return 'A senha é longa demais.';
    }
    return '';
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], $token)) {
        abort(419);
    }
}

/* ---------- Limite de tentativas (guardado no banco) ---------- */

function rate_ident(string $ident): string
{
    return hash('sha256', $ident . '|' . config('secret', ''));
}

function rate_count(string $bucket, string $ident, int $window): int
{
    return (int) db_val(
        'SELECT COUNT(*) FROM #_rate_limits WHERE bucket = ? AND ident = ? AND created_at > ?',
        [$bucket, rate_ident($ident), time() - $window]
    );
}

function rate_hit(string $bucket, string $ident): void
{
    db_insert('rate_limits', ['bucket' => $bucket, 'ident' => rate_ident($ident), 'created_at' => time()]);
    if (random_int(1, 50) === 1) {
        db_delete('rate_limits', 'created_at < ?', [time() - 86400]);
    }
}

function rate_clear(string $bucket, string $ident): void
{
    db_delete('rate_limits', 'bucket = ? AND ident = ?', [$bucket, rate_ident($ident)]);
}

/** Registra a tentativa e informa se o limite foi ultrapassado. */
function rate_limited(string $bucket, int $max, int $window, string $ident = ''): bool
{
    $ident = $ident !== '' ? $ident : client_ip();
    if (rate_count($bucket, $ident, $window) >= $max) {
        return true;
    }
    rate_hit($bucket, $ident);
    return false;
}

/* ---------- Auditoria ---------- */

function audit(string $action, string $entity = '', int $entityId = 0, string $details = ''): void
{
    $user = $GLOBALS['itb_user'] ?? null;
    db_insert('audit_log', [
        'user_id'   => $user ? (int) $user['id'] : null,
        'action'    => $action,
        'entity'    => $entity,
        'entity_id' => $entityId ?: null,
        'details'   => $details !== '' ? str_limit($details, 480) : null,
        'ip'        => client_ip(),
        'created_at' => now(),
    ]);
}

/* ---------- Papéis e permissões (RBAC) ---------- */

function roles(): array
{
    return [
        'admin'       => 'Administrador',
        'editor'      => 'Editor',
        'author'      => 'Autor',
        'contributor' => 'Colaborador',
        'reader'      => 'Leitor',
    ];
}

function role_label(string $role): string
{
    return roles()[$role] ?? $role;
}

/** Matriz central: papel => capacidades. "*" concede tudo. */
function role_caps(): array
{
    $account = ['profile.edit', 'comments.create', 'favorites.use'];
    return [
        'admin'  => ['*'],
        'editor' => array_merge($account, [
            'panel.access', 'posts.create', 'posts.edit_own', 'posts.edit_any', 'posts.publish_own', 'posts.publish_any',
            'posts.delete_own', 'posts.delete_any', 'media.view', 'media.upload', 'media.manage_any',
            'taxonomies.manage', 'comments.moderate',
        ]),
        'author' => array_merge($account, [
            'panel.access', 'posts.create', 'posts.edit_own', 'posts.publish_own', 'posts.delete_own', 'media.view', 'media.upload',
        ]),
        'contributor' => array_merge($account, ['panel.access', 'posts.create', 'posts.edit_own', 'media.view']),
        'reader'      => $account,
    ];
}

function has_cap(?array $user, string $cap): bool
{
    if (!$user || ($user['status'] ?? '') !== 'active') {
        return false;
    }
    $caps = role_caps()[$user['role']] ?? [];
    if (in_array('*', $caps, true)) {
        return true;
    }
    // Publicação pelo autor é configurável nas preferências do site.
    if ($cap === 'posts.publish_own' && $user['role'] === 'author' && !setting_on('author_can_publish')) {
        return false;
    }
    return in_array($cap, $caps, true);
}

/**
 * Verificação única de permissão. Para posts e mídia aceita o recurso,
 * resolvendo "próprio" x "qualquer".
 */
function can(?array $user, string $action, ?array $resource = null): bool
{
    if (!$user) {
        return false;
    }
    if (in_array($action, ['posts.edit', 'posts.delete', 'posts.publish'], true)) {
        $verb = substr($action, 6);
        if (has_cap($user, 'posts.' . $verb . '_any')) {
            return true;
        }
        if ($resource === null) {
            return has_cap($user, 'posts.' . $verb . '_own');
        }
        if ((int) $resource['author_id'] !== (int) $user['id']) {
            return false;
        }
        $editable = in_array($resource['status'] ?? 'draft', ['draft', 'review'], true);
        if ($verb === 'publish') {
            return has_cap($user, 'posts.publish_own');
        }
        if ($verb === 'edit') {
            return has_cap($user, 'posts.edit_own') && (has_cap($user, 'posts.publish_own') || $editable);
        }
        return has_cap($user, 'posts.delete_own') || (has_cap($user, 'posts.edit_own') && ($resource['status'] ?? '') === 'draft');
    }
    if ($action === 'media.delete') {
        if (has_cap($user, 'media.manage_any')) {
            return true;
        }
        return $resource !== null && has_cap($user, 'media.upload') && (int) ($resource['user_id'] ?? 0) === (int) $user['id'];
    }
    return has_cap($user, $action);
}

function active_admin_count(): int
{
    return (int) db_val("SELECT COUNT(*) FROM #_users WHERE role = 'admin' AND status = 'active'");
}

/** Status que o usuário pode atribuir ao post. */
function allowed_post_statuses(array $user, ?array $post): array
{
    if (can($user, 'posts.publish', $post)) {
        return ['draft', 'review', 'scheduled', 'published', 'archived'];
    }
    return ['draft', 'review'];
}
