<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$next = safe_next(is_post() ? post('next') : get('next'), '');
$user = current_user();
$landing = function (array $u) use ($next): string {
    if ($next !== '') {
        return $next;
    }
    return can($u, 'panel.access') ? admin_url() : url('conta');
};
if ($user) {
    redirect($landing($user));
}

$email = '';
if (is_post()) {
    csrf_check();
    $email = post('email');
    $error = login_with_throttle($email, post_raw('password'));
    if ($error === '') {
        redirect($landing(current_user()));
    }
    flash('danger', $error);
}

auth_page(
    'Entrar',
    '<h1 class="auth__title">Entrar no painel</h1><p class="auth__sub">Use seu e-mail e senha para continuar.</p>'
    . '<form method="post" class="form">' . csrf_field() . '<input type="hidden" name="next" value="' . e($next) . '">'
    . '<div class="field"><label class="label" for="email">E-mail</label><input class="input" id="email" type="email" name="email" value="' . e($email) . '" maxlength="190" autocomplete="username" required autofocus></div>'
    . '<div class="field"><label class="label" for="password">Senha</label><input class="input" id="password" type="password" name="password" autocomplete="current-password" required></div>'
    . '<button class="btn btn--primary btn--lg btn--block" type="submit">' . icon('lock', 18) . ' Entrar</button></form>'
    . '<p class="auth__foot"><a href="' . e(admin_url('forgot.php')) . '">Esqueci minha senha</a> · <a href="' . e(url()) . '">Voltar ao site</a></p>'
);
