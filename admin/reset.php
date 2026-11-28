<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$token = is_post() ? post('token') : get('token');
$reset = rate_count('reset', client_ip(), 900) >= 10 ? null : password_reset_find($token);

if (!$reset) {
    rate_hit('reset', client_ip());
    auth_page(
        'Link inválido',
        '<h1 class="auth__title">Link inválido ou expirado</h1><p class="auth__sub">Este link de redefinição não é mais válido. Solicite um novo.</p>'
        . '<p class="auth__foot"><a class="btn btn--primary" href="' . e(admin_url('forgot.php')) . '">Solicitar novo link</a></p>'
    );
}

if (is_post()) {
    csrf_check();
    $pass = post_raw('password');
    $error = password_error($pass);
    if ($error === '' && $pass !== post_raw('password2')) {
        $error = 'A confirmação da senha não confere.';
    }
    if ($error === '') {
        password_reset_apply($reset, $pass);
        logout_user();
        flash('success', 'Senha redefinida! Entre com a nova senha.');
        redirect(admin_url('login.php'));
    }
    flash('danger', $error);
}

// Evita que o token vaze pelo cabeçalho Referer.
header('Referrer-Policy: no-referrer');
auth_page(
    'Nova senha',
    '<h1 class="auth__title">Criar nova senha</h1><p class="auth__sub">Escolha uma senha com pelo menos 8 caracteres.</p>'
    . '<form method="post" class="form">' . csrf_field() . '<input type="hidden" name="token" value="' . e($token) . '">'
    . '<div class="field"><label class="label" for="password">Nova senha</label><input class="input" id="password" type="password" name="password" minlength="8" autocomplete="new-password" required autofocus></div>'
    . '<div class="field"><label class="label" for="password2">Confirmar nova senha</label><input class="input" id="password2" type="password" name="password2" minlength="8" autocomplete="new-password" required></div>'
    . '<button class="btn btn--primary btn--lg btn--block" type="submit">Salvar nova senha</button></form>'
);
