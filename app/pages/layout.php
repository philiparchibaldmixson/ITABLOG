<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

function site_name(): string
{
    return setting('site_name', 'ITABLOG');
}

function site_logo(int $size = 34): string
{
    $logo = setting('logo');
    if ($logo !== '' && is_file(ITB_UPLOADS . '/' . $logo)) {
        return '<img class="brand-img" src="' . e(upload_url($logo)) . '" alt="' . e(site_name()) . '" height="' . $size . '">';
    }
    if (site_name() === 'ITABLOG') {
        return brand_logo($size);
    }
    return brand_mark($size) . '<span class="brand-word">' . e(site_name()) . '</span>';
}

/** Cor de destaque escolhida no painel, ajustada para manter contraste AA nos dois temas. */
function brand_css(): string
{
    $c = setting('brand_color', '#0F766E');
    if (!is_hex_color($c) || strtoupper($c) === '#0F766E') {
        return '';
    }
    $light = color_for_contrast($c, '#FFFFFF', 4.6);
    $dark = color_for_contrast($c, '#151B1A', 6.0);
    return '<style>:root{--brand:' . $light . ';--brand-hover:' . hex_mix($light, '#000000', 0.18) . ';--brand-soft:' . hex_mix($light, '#FFFFFF', 0.9) . ';--brand-text:' . $light . '}'
        . '[data-theme="dark"]{--brand:' . $dark . ';--brand-hover:' . hex_mix($dark, '#FFFFFF', 0.25) . ';--brand-soft:' . hex_mix($dark, '#0D1211', 0.82) . ';--brand-text:' . $dark . ';--on-brand:#06120F}</style>';
}

/** Par texto/fundo de um chip colorido, garantindo contraste AA entre os dois. */
function tinted_pair(string $color, string $toward, string $surface, float $mix): array
{
    for ($t = 0.0; $t <= 1.0; $t += 0.04) {
        $text = hex_mix($color, $toward, $t);
        $bg = hex_mix($text, $surface, $mix);
        if (contrast_ratio($text, $bg) >= 4.8) {
            return [$text, $bg];
        }
    }
    return [$toward, $surface];
}

/** Variáveis CSS da cor de uma categoria: texto e fundo para o tema claro (--c, --cb) e o escuro (--cd, --cdb). */
function cat_style(?string $color): string
{
    static $memo = [];
    $color = is_hex_color((string) $color) ? strtoupper((string) $color) : '#0F766E';
    if (!isset($memo[$color])) {
        [$c, $cb] = tinted_pair($color, '#000000', '#FFFFFF', 0.89);
        [$cd, $cdb] = tinted_pair($color, '#FFFFFF', '#151B1A', 0.84);
        $memo[$color] = '--c:' . $c . ';--cb:' . $cb . ';--cd:' . $cd . ';--cdb:' . $cdb;
    }
    return $memo[$color];
}

function cat_chip(array $post): string
{
    if (empty($post['category_slug'])) {
        return '';
    }
    return '<a class="chip" style="' . cat_style($post['category_color']) . '" href="' . e(url('categoria', ['slug' => $post['category_slug']])) . '">' . e($post['category_name']) . '</a>';
}

function post_meta_html(array $post, bool $withAvatar = true): string
{
    $h = '<div class="post-meta">';
    if ($withAvatar) {
        $h .= avatar_html($post, 28);
    }
    $h .= '<a class="post-meta__author" href="' . e(url('autor', ['slug' => $post['author_slug']])) . '">' . e($post['author_name']) . '</a>'
        . '<span class="post-meta__sep" aria-hidden="true">·</span><time datetime="' . e(date('c', strtotime((string) $post['published_at']) ?: time())) . '">' . e(fmt_date($post['published_at'], 'short')) . '</time>'
        . '<span class="post-meta__sep" aria-hidden="true">·</span><span>' . (int) $post['reading_time'] . ' min de leitura</span>';
    return $h . '</div>';
}

function post_card(array $post, string $heading = 'h3', string $sizes = '(min-width: 1100px) 380px, (min-width: 640px) 50vw, 100vw'): string
{
    $url = e(post_url($post));
    return '<article class="post-card">'
        . '<a class="post-card__media" href="' . $url . '" tabindex="-1" aria-hidden="true">' . cover_html($post, $sizes) . '</a>'
        . '<div class="post-card__body">' . cat_chip($post)
        . '<' . $heading . ' class="post-card__title"><a href="' . $url . '">' . e($post['title']) . '</a></' . $heading . '>'
        . '<p class="post-card__excerpt">' . e(str_limit((string) $post['excerpt'], 150)) . '</p>'
        . post_meta_html($post)
        . '</div></article>';
}

function site_header(array $m = []): void
{
    $site = site_name();
    $title = ($m['title'] ?? '') !== '' ? $m['title'] . ' · ' . $site : $site . ' — ' . setting('tagline', 'Blog');
    $desc = str_limit(plain_text((string) ($m['description'] ?? setting('description'))), 160);
    $canonical = (string) ($m['canonical'] ?? '');
    $image = (string) ($m['image'] ?? site_origin() . img_url('og-default.jpg'));
    $type = (string) ($m['type'] ?? 'website');
    $user = current_user();
    $nonce = e(csp_nonce());
    $fonts = base_path() . '/asset.php?f=';

    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if (!empty($m['noindex'])): ?><meta name="robots" content="noindex, follow">
<?php endif; if ($canonical !== ''): ?><link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<?php endif; ?>
<meta property="og:site_name" content="<?= e($site) ?>">
<meta property="og:locale" content="pt_BR">
<meta property="og:type" content="<?= e($type) ?>">
<meta property="og:title" content="<?= e($m['title'] ?? $site) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:image" content="<?= e($image) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($m['title'] ?? $site) ?>">
<meta name="twitter:description" content="<?= e($desc) ?>">
<meta name="twitter:image" content="<?= e($image) ?>">
<meta name="theme-color" content="#0F766E" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#0D1211" media="(prefers-color-scheme: dark)">
<link rel="icon" href="<?= e(img_url('favicon.ico')) ?>" sizes="32x32">
<link rel="icon" href="<?= e(img_url('favicon.svg')) ?>" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e(img_url('apple-touch-icon.png')) ?>">
<link rel="alternate" type="application/rss+xml" title="<?= e($site) ?> — RSS" href="<?= e(base_path() . '/feed.php') ?>">
<link rel="preload" href="<?= e($fonts) ?>inter.woff2&amp;v=1" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e($fonts) ?>fraunces.woff2&amp;v=1" as="font" type="font/woff2" crossorigin>
<script nonce="<?= $nonce ?>">(function(){try{var t=localStorage.getItem('itb-theme');if(t!=='light'&&t!=='dark'){t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'}document.documentElement.setAttribute('data-theme',t)}catch(e){}})();</script>
<link rel="stylesheet" href="<?= e(asset_url('site.css')) ?>">
<?= brand_css() ?>
<?php if (!empty($m['jsonld'])): ?>
<script type="application/ld+json" nonce="<?= $nonce ?>"><?= json_encode($m['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>
</head>
<body class="<?= e($m['body_class'] ?? '') ?>" data-base="<?= e(base_path()) ?>" data-csrf="<?= e(csrf_token()) ?>">
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<?php if (!empty($m['progress'])): ?><div class="read-progress" aria-hidden="true"><span id="read-progress"></span></div><?php endif; ?>
<header class="site-header" id="topo">
  <div class="container site-header__inner">
    <a class="brand" href="<?= e(url()) ?>" aria-label="<?= e($site) ?> — página inicial"><?= site_logo() ?></a>
    <nav class="nav" id="nav" aria-label="Navegação principal">
      <ul class="nav__list">
        <?php foreach (menu_items('header') as $item):
            $href = menu_href($item['url']);
            $current = rtrim(current_uri(), '/') === rtrim($href, '/') || current_uri() === $href; ?>
        <li><a class="nav__link<?= $current ? ' is-active' : '' ?>" href="<?= e($href) ?>"<?= $current ? ' aria-current="page"' : '' ?><?= $item['new_tab'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a></li>
        <?php endforeach; ?>
        <?php if (!$user): ?><li class="nav__mobile-only"><a class="nav__link" href="<?= e(url('entrar')) ?>">Entrar</a></li><?php endif; ?>
      </ul>
    </nav>
    <div class="site-header__actions">
      <button class="icon-btn" type="button" data-search-open aria-label="Buscar no site"><?= icon('search') ?></button>
      <button class="icon-btn" type="button" data-theme-toggle aria-label="Alternar entre tema claro e escuro"><?= icon('moon', 20, 'theme-icon-dark') ?><?= icon('sun', 20, 'theme-icon-light') ?></button>
      <?php if ($user): ?>
      <div class="dropdown" data-dropdown>
        <button class="avatar-btn" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false" aria-label="Menu da conta"><?= avatar_html($user, 34) ?></button>
        <div class="dropdown__menu" hidden>
          <div class="dropdown__head"><strong><?= e($user['name']) ?></strong><span><?= e(role_label($user['role'])) ?></span></div>
          <?php if (can($user, 'panel.access')): ?><a class="dropdown__item" href="<?= e(admin_url()) ?>"><?= icon('grid', 18) ?>Painel</a><?php endif; ?>
          <a class="dropdown__item" href="<?= e(url('conta')) ?>"><?= icon('user', 18) ?>Minha conta</a>
          <a class="dropdown__item" href="<?= e(url('favoritos')) ?>"><?= icon('heart', 18) ?>Favoritos</a>
          <form method="post" action="<?= e(url()) ?>"><?= csrf_field() ?><input type="hidden" name="_action" value="logout"><button class="dropdown__item" type="submit"><?= icon('logout', 18) ?>Sair</button></form>
        </div>
      </div>
      <?php else: ?>
      <a class="btn btn--primary btn--sm header-login" href="<?= e(url('entrar')) ?>">Entrar</a>
      <?php endif; ?>
      <button class="icon-btn nav-toggle" type="button" data-nav-toggle aria-controls="nav" aria-expanded="false" aria-label="Abrir menu"><?= icon('menu', 22, 'nav-open') ?><?= icon('x', 22, 'nav-close') ?></button>
    </div>
  </div>
</header>

<div class="search-overlay" id="search" role="dialog" aria-modal="true" aria-label="Buscar no site" hidden>
  <div class="search-overlay__panel">
    <form class="search-form" action="<?= e(base_path() . '/index.php') ?>" method="get" role="search">
      <input type="hidden" name="p" value="busca">
      <?= icon('search', 22) ?>
      <label class="sr-only" for="search-input">O que você procura?</label>
      <input id="search-input" name="q" type="search" placeholder="Buscar artigos…" autocomplete="off" maxlength="80" required>
      <button class="icon-btn" type="button" data-search-close aria-label="Fechar busca"><?= icon('x') ?></button>
    </form>
    <div class="search-results" id="search-results" aria-live="polite"></div>
    <p class="search-hint">Pressione <kbd>Enter</kbd> para ver todos os resultados ou <kbd>Esc</kbd> para fechar.</p>
  </div>
</div>

<main id="conteudo" tabindex="-1">
    <?php
}

function site_footer(): void
{
    $site = site_name();
    $socials = [
        'instagram' => ['Instagram', setting('social_instagram')], 'x-brand' => ['X', setting('social_x')], 'linkedin' => ['LinkedIn', setting('social_linkedin')],
        'facebook' => ['Facebook', setting('social_facebook')], 'youtube' => ['YouTube', setting('social_youtube')],
    ];
    ?>
</main>

<footer class="site-footer">
  <div class="container site-footer__grid">
    <div class="site-footer__about">
      <a class="brand" href="<?= e(url()) ?>" aria-label="<?= e($site) ?>"><?= site_logo(32) ?></a>
      <p><?= e(setting('description')) ?></p>
      <ul class="social">
        <?php foreach ($socials as $ico => $s): if ($s[1] !== ''): ?>
        <li><a href="<?= e($s[1]) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($s[0]) ?>"><?= icon($ico, 18) ?></a></li>
        <?php endif; endforeach; ?>
        <li><a href="<?= e(base_path() . '/feed.php') ?>" aria-label="Feed RSS"><?= icon('rss', 18) ?></a></li>
      </ul>
    </div>
    <nav aria-label="Categorias">
      <h2 class="site-footer__title">Categorias</h2>
      <ul class="site-footer__links">
        <?php foreach (categories_with_counts() as $c): if ((int) $c['total'] > 0): ?>
        <li><a href="<?= e(url('categoria', ['slug' => $c['slug']])) ?>"><?= e($c['name']) ?></a></li>
        <?php endif; endforeach; ?>
      </ul>
    </nav>
    <nav aria-label="Institucional">
      <h2 class="site-footer__title">Institucional</h2>
      <ul class="site-footer__links">
        <?php foreach (menu_items('footer') as $item): ?>
        <li><a href="<?= e(menu_href($item['url'])) ?>"<?= $item['new_tab'] ? ' target="_blank" rel="noopener"' : '' ?>><?= e($item['label']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
    <div>
      <h2 class="site-footer__title">Newsletter</h2>
      <p class="site-footer__note">Os melhores textos, direto no seu e-mail.</p>
      <?= newsletter_form('footer') ?>
    </div>
  </div>
  <div class="container site-footer__bottom">
    <p>© <?= date('Y') ?> <?= e($site) ?>. <?= e(setting('footer_text', 'Todos os direitos reservados.')) ?></p>
    <p>Feito com ITABLOG</p>
  </div>
</footer>

<button class="to-top" type="button" data-to-top aria-label="Voltar ao topo" hidden><?= icon('arrow-up') ?></button>
<div class="toasts" id="toasts" role="status" aria-live="polite">
<?php foreach (flashes() as $f): ?>
  <div class="toast toast--<?= e($f['type']) ?>"><?= icon($f['type'] === 'success' ? 'check' : ($f['type'] === 'danger' ? 'alert' : 'info'), 18) ?><span><?= e($f['msg']) ?></span><button type="button" class="toast__close" aria-label="Fechar aviso"><?= icon('x', 16) ?></button></div>
<?php endforeach; ?>
</div>
<script src="<?= e(asset_url('site.js')) ?>" defer></script>
<?php
    $analytics = setting('analytics_code');
    if ($analytics !== '') {
        echo preg_replace('/<script\b/i', '<script nonce="' . e(csp_nonce()) . '"', $analytics), "\n";
    }
    ?>
</body>
</html>
    <?php
}

function newsletter_form(string $idSuffix): string
{
    return '<form class="newsletter-form" method="post" action="' . e(url()) . '">' . csrf_field()
        . '<input type="hidden" name="_action" value="newsletter"><input type="hidden" name="_back" value="' . e(current_uri()) . '">'
        . '<div class="hp" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>'
        . '<label class="sr-only" for="nl-' . $idSuffix . '">Seu e-mail</label>'
        . '<input class="input" id="nl-' . $idSuffix . '" type="email" name="email" placeholder="voce@email.com" autocomplete="email" maxlength="190" required>'
        . '<button class="btn btn--primary" type="submit">Assinar</button></form>';
}

function page_hero(string $kicker, string $title, string $desc = '', string $extra = ''): string
{
    return '<header class="page-hero"><div class="container">'
        . ($kicker !== '' ? '<p class="kicker">' . e($kicker) . '</p>' : '')
        . '<h1 class="page-hero__title">' . e($title) . '</h1>'
        . ($desc !== '' ? '<p class="page-hero__desc">' . e($desc) . '</p>' : '')
        . $extra . '</div></header>';
}

function empty_state(string $title, string $text, string $cta = '', string $href = ''): string
{
    return '<div class="empty">' . brand_mark(48, true) . '<h2>' . e($title) . '</h2><p>' . e($text) . '</p>'
        . ($cta !== '' ? '<a class="btn btn--primary" href="' . e($href) . '">' . e($cta) . '</a>' : '') . '</div>';
}

function site_not_found(): void
{
    http_response_code(404);
    site_header(['title' => 'Página não encontrada', 'noindex' => true]);
    echo '<section class="container section">' . empty_state('Página não encontrada', 'O conteúdo que você procura não existe ou foi movido.', 'Voltar ao início', url());
    $latest = posts_find([], 3);
    if ($latest) {
        echo '<h2 class="section__title section__title--center">Talvez você goste</h2><div class="post-grid post-grid--3">';
        foreach ($latest as $p) {
            echo post_card($p);
        }
        echo '</div>';
    }
    echo '</section>';
    site_footer();
    exit;
}

/** Só pode comentar quem tem conta, salvo se o site aceitar visitantes. */
function comments_open(array $post): bool
{
    return setting_on('comments_enabled') && (int) $post['allow_comments'] === 1;
}
