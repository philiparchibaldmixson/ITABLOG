<?php
/**
 * robots.txt dinâmico. Buscadores só leem /robots.txt na raiz do domínio: quando o blog é
 * instalado na raiz, o instalador grava também um robots.txt estático com este mesmo conteúdo.
 */
define('ITABLOG', 1);
define('ITABLOG_LIGHT', 1);
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo robots_body();
