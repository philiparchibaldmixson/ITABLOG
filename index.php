<?php
/**
 * ITABLOG — entrada principal do site público e roteador.
 * Rotas por query string (sem .htaccess): index.php?p=post&slug=meu-post
 */
define('ITABLOG', 1);
require __DIR__ . '/app/bootstrap.php';
require ITB_APP . '/pages/layout.php';

if (is_post()) {
    require ITB_APP . '/pages/actions.php';
    handle_public_action();
}

$routes = [
    'home'      => 'home.php',
    'post'      => 'post.php',
    'categoria' => 'archive.php',
    'tag'       => 'archive.php',
    'autor'     => 'archive.php',
    'busca'     => 'archive.php',
    'pagina'    => 'page.php',
    'descadastrar' => 'page.php',
    'entrar'    => 'auth.php',
    'cadastro'  => 'auth.php',
    'conta'     => 'account.php',
    'favoritos' => 'account.php',
];

$route = get('p', 'home');
if (!isset($routes[$route])) {
    site_not_found();
}
require ITB_APP . '/pages/' . $routes[$route];
