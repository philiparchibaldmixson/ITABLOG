<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';

// Sair altera estado: só por POST com token CSRF.
if (!is_post()) {
    redirect(admin_url());
}
csrf_check();
$user = current_user();
if ($user) {
    audit('logout', 'user', (int) $user['id']);
    logout_user();
    flash('info', 'Você saiu do painel.');
}
redirect(admin_url('login.php'));
