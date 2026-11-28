<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

/** Login com bloqueio por tentativas (por IP, por conta e por par conta+IP). Retorna "" em caso de sucesso. */
function login_with_throttle(string $email, string $password): string
{
    $email = strtolower($email);
    $ip = client_ip();
    $pair = $email . '|' . $ip;
    if (rate_count('login_ip', $ip, 900) >= 20 || rate_count('login_acct', $email, 900) >= 10 || rate_count('login_pair', $pair, 900) >= 5) {
        return 'Muitas tentativas de acesso. Aguarde 15 minutos e tente novamente.';
    }
    $user = is_email($email) ? auth_attempt($email, $password) : null;
    if (!$user) {
        rate_hit('login_ip', $ip);
        rate_hit('login_acct', $email);
        rate_hit('login_pair', $pair);
        audit('login_failed', 'user', 0, str_limit($email, 80));
        return 'E-mail ou senha incorretos.';
    }
    rate_clear('login_pair', $pair);
    rate_clear('login_acct', $email);
    login_user($user);
    return '';
}

function social_fields(): array
{
    return ['instagram' => 'Instagram', 'x' => 'X (Twitter)', 'linkedin' => 'LinkedIn'];
}

function user_social(array $user): array
{
    $social = json_decode((string) ($user['social'] ?? ($user['author_social'] ?? '')), true);
    return is_array($social) ? array_filter($social, 'is_string') : [];
}

/** Atualiza o próprio perfil. O papel nunca é alterado por aqui. Retorna a lista de erros. */
function profile_update(array $user): array
{
    $errors = [];
    $name = post('name');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors[] = 'Informe seu nome (de 2 a 100 caracteres).';
    }
    $website = post('website');
    if ($website !== '' && clean_http_url($website) === '') {
        $errors[] = 'O site deve ser um endereço completo, começando com http:// ou https://.';
    }
    $social = [];
    foreach (social_fields() as $key => $label) {
        $v = post('social_' . $key);
        if ($v === '') {
            continue;
        }
        if (clean_http_url($v) === '') {
            $errors[] = 'O link de ' . $label . ' deve começar com http:// ou https://.';
        } else {
            $social[$key] = $v;
        }
    }
    $data = [
        'name' => $name, 'bio' => mb_substr(post('bio'), 0, 600), 'website' => $website !== '' ? $website : null,
        'social' => $social ? json_encode($social, JSON_UNESCAPED_SLASHES) : null, 'updated_at' => now(),
    ];

    $email = strtolower(post('email', $user['email']));
    $newPass = post_raw('new_password');
    $sensitive = $email !== $user['email'] || $newPass !== '';
    if ($sensitive && !password_verify(post_raw('current_password'), $user['password_hash'])) {
        $errors[] = 'Para trocar e-mail ou senha, informe corretamente a senha atual.';
    } elseif ($sensitive) {
        if ($email !== $user['email']) {
            if (!is_email($email)) {
                $errors[] = 'Informe um e-mail válido.';
            } elseif (db_val('SELECT COUNT(*) FROM #_users WHERE email = ? AND id <> ?', [$email, (int) $user['id']])) {
                $errors[] = 'Este e-mail já está em uso por outra conta.';
            } else {
                $data['email'] = $email;
            }
        }
        if ($newPass !== '') {
            if (($pe = password_error($newPass)) !== '') {
                $errors[] = $pe;
            } elseif ($newPass !== post_raw('new_password2')) {
                $errors[] = 'A confirmação da nova senha não confere.';
            } else {
                $data['password_hash'] = password_hash($newPass, PASSWORD_DEFAULT);
            }
        }
    }

    $newAvatar = null;
    if (!$errors && isset($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $res = avatar_store_upload($_FILES['avatar']);
        if (isset($res['error'])) {
            $errors[] = $res['error'];
        } else {
            $newAvatar = $data['avatar'] = $res['path'];
        }
    } elseif (!$errors && post('remove_avatar') === '1') {
        $data['avatar'] = null;
    }

    if ($errors) {
        return $errors;
    }
    db_update('users', $data, 'id = ?', [(int) $user['id']]);
    if (array_key_exists('avatar', $data) && $user['avatar'] !== $data['avatar']) {
        avatar_delete($user['avatar']);
    }
    $fresh = db_row('SELECT * FROM #_users WHERE id = ?', [(int) $user['id']]);
    $_SESSION['sig'] = auth_sig($fresh);
    $GLOBALS['itb_user'] = $fresh;
    audit('profile_update', 'user', (int) $user['id'], isset($data['password_hash']) ? 'senha alterada' : '');
    cache_flush();
    return [];
}

/* ---------- Recuperação de senha ---------- */

/** Sempre silencioso: não revela se o e-mail existe. */
function password_reset_request(string $email): void
{
    $user = is_email($email) ? db_row("SELECT id, name, email FROM #_users WHERE email = ? AND status = 'active'", [strtolower($email)]) : null;
    if (!$user) {
        return;
    }
    $token = bin2hex(random_bytes(32));
    db_delete('password_resets', 'user_id = ? OR expires_at < ?', [(int) $user['id'], now()]);
    db_insert('password_resets', [
        'user_id' => (int) $user['id'], 'token_hash' => hash('sha256', $token),
        'expires_at' => date('Y-m-d H:i:s', time() + 3600), 'created_at' => now(),
    ]);
    $link = site_origin() . admin_url('reset.php', ['token' => $token]);
    send_mail(
        $user['email'],
        'Redefinição de senha',
        '<p>Olá, ' . e($user['name']) . '.</p><p>Recebemos um pedido para redefinir a sua senha. O link abaixo vale por 1 hora:</p>'
        . '<p><a href="' . e($link) . '">' . e($link) . '</a></p><p>Se você não fez este pedido, ignore esta mensagem.</p>'
    );
    audit('password_reset_request', 'user', (int) $user['id']);
}

function password_reset_find(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return db_row(
        "SELECT r.id, r.user_id FROM #_password_resets r JOIN #_users u ON u.id = r.user_id AND u.status = 'active'
         WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > ?",
        [hash('sha256', $token), now()]
    );
}

function password_reset_apply(array $reset, string $password): void
{
    db_update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => now()], 'id = ?', [(int) $reset['user_id']]);
    db_update('password_resets', ['used_at' => now()], 'id = ?', [(int) $reset['id']]);
    audit('password_reset', 'user', (int) $reset['user_id']);
}
