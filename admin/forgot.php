<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

if (current_user()) {
    redirect(admin_url());
}

if (is_post()) {
    csrf_check();
    // A resposta é sempre a mesma, exista ou não a conta.
    if (!rate_limited('forgot', 5, 3600)) {
        password_reset_request(strtolower(post('email')));
    }
    flash('success', 'Se o e-mail estiver cadastrado, enviaremos um link para redefinir a senha. Confira também a caixa de spam.');
    redirect(admin_url('forgot.php'));
}

auth_page(
    'Recuperar senha',
    '<h1 class="auth__title">Recuperar senha</h1><p class="auth__sub">Informe seu e-mail e enviaremos um link para criar uma nova senha.</p>'
    . '<form method="post" class="form">' . csrf_field()
    . '<div class="field"><label class="label" for="email">E-mail</label><input class="input" id="email" type="email" name="email" maxlength="190" autocomplete="username" required autofocus></div>'
    . '<button class="btn btn--primary btn--lg btn--block" type="submit">' . icon('mail', 18) . ' Enviar link</button></form>'
    . '<p class="auth__foot"><a href="' . e(admin_url('login.php')) . '">Voltar ao login</a></p>'
);
