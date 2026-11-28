<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

/** Toda página do painel passa por aqui: exige login e a permissão informada. */
function admin_guard(string $perm = 'panel.access'): array
{
    $user = current_user();
    if (!$user) {
        redirect(admin_url('login.php', ['next' => current_uri()]));
    }
    if (!can($user, 'panel.access') || !can($user, $perm)) {
        audit('access_denied', 'panel', 0, basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) . ' (' . $perm . ')');
        abort(403);
    }
    if (is_post()) {
        csrf_check();
    }
    header('Cache-Control: no-store');
    return $user;
}

function admin_nav(array $user): array
{
    $pending = can($user, 'comments.moderate') ? (int) db_val("SELECT COUNT(*) FROM #_comments WHERE status = 'pending'") : 0;
    $unread = can($user, 'messages.view') ? (int) db_val('SELECT COUNT(*) FROM #_contact_messages WHERE is_read = 0') : 0;
    $review = can($user, 'posts.publish_any') ? (int) db_val("SELECT COUNT(*) FROM #_posts WHERE status = 'review'") : 0;
    $groups = [
        'Geral' => [
            ['index.php', 'Visão geral', 'grid', 'panel.access', 0, 'index'],
        ],
        'Conteúdo' => [
            ['posts.php', 'Posts', 'file', 'posts.create', $review, 'posts'],
            ['pages.php', 'Páginas', 'pages', 'pages.manage', 0, 'pages'],
            ['media.php', 'Mídia', 'image', 'media.view', 0, 'media'],
            ['taxonomy.php?type=category', 'Categorias', 'folder', 'taxonomies.manage', 0, 'category'],
            ['taxonomy.php?type=tag', 'Tags', 'tag', 'taxonomies.manage', 0, 'tag'],
        ],
        'Comunidade' => [
            ['comments.php', 'Comentários', 'message', 'comments.moderate', $pending, 'comments'],
            ['messages.php', 'Mensagens', 'inbox', 'messages.view', $unread, 'messages'],
            ['subscribers.php', 'Assinantes', 'mail', 'subscribers.manage', 0, 'subscribers'],
        ],
        'Administração' => [
            ['users.php', 'Usuários', 'users', 'users.manage', 0, 'users'],
            ['menus.php', 'Menus', 'list', 'menus.manage', 0, 'menus'],
            ['settings.php', 'Configurações', 'settings', 'settings.manage', 0, 'settings'],
            ['audit.php', 'Auditoria', 'activity', 'audit.view', 0, 'audit'],
            ['backup.php', 'Backup', 'database', 'backup.export', 0, 'backup'],
        ],
        'Conta' => [
            ['profile.php', 'Meu perfil', 'user', 'panel.access', 0, 'profile'],
            ['brand.php', 'Guia da marca', 'gem', 'panel.access', 0, 'brand'],
        ],
    ];
    $out = [];
    foreach ($groups as $label => $items) {
        $items = array_filter($items, function ($i) use ($user) {
            return can($user, $i[3]);
        });
        if ($items) {
            $out[$label] = $items;
        }
    }
    return $out;
}

function admin_header(string $title, string $active, array $opts = []): void
{
    $user = current_user();
    $nonce = e(csp_nonce());
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · Painel <?= e(setting('site_name', 'ITABLOG')) ?></title>
<link rel="icon" href="<?= e(img_url('favicon.ico')) ?>" sizes="32x32">
<link rel="icon" href="<?= e(img_url('favicon.svg')) ?>" type="image/svg+xml">
<script nonce="<?= $nonce ?>">(function(){try{var d=document.documentElement,t=localStorage.getItem('itb-theme');if(t!=='light'&&t!=='dark'){t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'}d.setAttribute('data-theme',t);if(localStorage.getItem('itb-sidebar')==='1'){d.classList.add('sidebar-collapsed')}}catch(e){}})();</script>
<link rel="stylesheet" href="<?= e(asset_url('admin.css')) ?>">
</head>
<body class="admin" data-base="<?= e(base_path()) ?>" data-csrf="<?= e(csrf_token()) ?>">
<a class="skip-link" href="#conteudo">Pular para o conteúdo</a>
<aside class="sidebar" id="sidebar" aria-label="Menu do painel">
  <div class="sidebar__brand"><a class="brand" href="<?= e(admin_url()) ?>" aria-label="Painel — visão geral"><?= brand_logo(32) ?></a></div>
  <nav class="sidebar__nav">
    <?php foreach (admin_nav($user) as $group => $items): ?>
    <p class="sidebar__label"><?= e($group) ?></p>
    <ul>
      <?php foreach ($items as $it): ?>
      <li><a class="sidebar__link<?= $active === $it[5] ? ' is-active' : '' ?>" href="<?= e(admin_url($it[0])) ?>"<?= $active === $it[5] ? ' aria-current="page"' : '' ?> title="<?= e($it[1]) ?>">
        <?= icon($it[2], 20) ?><span class="sidebar__text"><?= e($it[1]) ?></span>
        <?php if ($it[4] > 0): ?><span class="sidebar__badge" aria-label="<?= (int) $it[4] ?> pendentes"><?= (int) $it[4] ?></span><?php endif; ?>
      </a></li>
      <?php endforeach; ?>
    </ul>
    <?php endforeach; ?>
  </nav>
</aside>
<div class="sidebar-backdrop" data-sidebar-close hidden></div>

<div class="admin__main">
  <header class="topbar">
    <button class="icon-btn" type="button" data-sidebar-toggle aria-controls="sidebar" aria-label="Recolher ou expandir o menu"><?= icon('sidebar') ?></button>
    <h1 class="topbar__title"><?= e($title) ?></h1>
    <div class="topbar__actions">
      <a class="btn btn--ghost btn--sm topbar__site" href="<?= e(url()) ?>" target="_blank" rel="noopener"><?= icon('external', 16) ?><span>Ver site</span></a>
      <button class="icon-btn" type="button" data-theme-toggle aria-label="Alternar entre tema claro e escuro"><?= icon('moon', 20, 'theme-icon-dark') ?><?= icon('sun', 20, 'theme-icon-light') ?></button>
      <div class="dropdown" data-dropdown>
        <button class="avatar-btn" type="button" data-dropdown-toggle aria-haspopup="true" aria-expanded="false" aria-label="Menu da conta"><?= avatar_html($user, 34) ?></button>
        <div class="dropdown__menu" hidden>
          <div class="dropdown__head"><strong><?= e($user['name']) ?></strong><span><?= e(role_label($user['role'])) ?></span></div>
          <a class="dropdown__item" href="<?= e(admin_url('profile.php')) ?>"><?= icon('user', 18) ?>Meu perfil</a>
          <a class="dropdown__item" href="<?= e(url()) ?>"><?= icon('external', 18) ?>Ver site</a>
          <form method="post" action="<?= e(admin_url('logout.php')) ?>"><?= csrf_field() ?><button class="dropdown__item" type="submit"><?= icon('logout', 18) ?>Sair</button></form>
        </div>
      </div>
    </div>
  </header>
  <main class="content" id="conteudo" tabindex="-1">
    <?php if (!empty($opts['subtitle']) || !empty($opts['actions']) || !empty($opts['back'])): ?>
    <div class="page-head">
      <div>
        <?php if (!empty($opts['back'])): ?><a class="page-head__back" href="<?= e($opts['back'][0]) ?>"><?= icon('arrow-left', 16) ?> <?= e($opts['back'][1]) ?></a><?php endif; ?>
        <?php if (!empty($opts['subtitle'])): ?><p class="page-head__sub"><?= e($opts['subtitle']) ?></p><?php endif; ?>
      </div>
      <?php if (!empty($opts['actions'])): ?><div class="page-head__actions"><?= $opts['actions'] ?></div><?php endif; ?>
    </div>
    <?php endif;
}

function admin_footer(): void
{
    ?>
  </main>
</div>
<div class="toasts" id="toasts" role="status" aria-live="polite">
<?php foreach (flashes() as $f): ?>
  <div class="toast toast--<?= e($f['type']) ?>"><?= icon($f['type'] === 'success' ? 'check' : ($f['type'] === 'danger' ? 'alert' : 'info'), 18) ?><span><?= e($f['msg']) ?></span><button type="button" class="toast__close" aria-label="Fechar aviso"><?= icon('x', 16) ?></button></div>
<?php endforeach; ?>
</div>
<script src="<?= e(asset_url('admin.js')) ?>" defer></script>
</body>
</html>
    <?php
}

/** Página autônoma de autenticação (login, recuperação e redefinição de senha). */
function auth_page(string $title, string $body): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="pt-BR" data-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . e($title) . ' · ' . e(setting('site_name', 'ITABLOG')) . '</title>'
        . '<link rel="icon" href="' . e(img_url('favicon.ico')) . '" sizes="32x32"><link rel="icon" href="' . e(img_url('favicon.svg')) . '" type="image/svg+xml">'
        . '<script nonce="' . e(csp_nonce()) . '">(function(){try{var t=localStorage.getItem("itb-theme");if(t!=="light"&&t!=="dark"){t=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"}document.documentElement.setAttribute("data-theme",t)}catch(e){}})();</script>'
        . '<link rel="stylesheet" href="' . e(asset_url('admin.css')) . '"></head><body class="auth">'
        . '<main class="auth__card"><div class="auth__brand"><a class="brand" href="' . e(url()) . '" aria-label="Voltar ao site">' . brand_logo(40) . '</a></div>';
    foreach (flashes() as $f) {
        echo '<div class="alert alert--' . e($f['type']) . '" role="alert">' . icon($f['type'] === 'success' ? 'check' : ($f['type'] === 'danger' ? 'alert' : 'info'), 18) . '<div>' . e($f['msg']) . '</div></div>';
    }
    echo $body . '</main></body></html>';
    exit;
}

/* ---------- Listagens: busca, ordenação e paginação ---------- */

function list_state(array $sortable, string $defaultSort, string $defaultDir = 'desc'): array
{
    $sort = get('sort');
    $dir = get('dir');
    return [
        'q'    => mb_substr(get('q'), 0, 80),
        'sort' => in_array($sort, $sortable, true) ? $sort : $defaultSort,
        'dir'  => in_array($dir, ['asc', 'desc'], true) ? $dir : $defaultDir,
        'page' => max(1, (int) get('pg', '1')),
    ];
}

/** URL da própria página preservando os filtros atuais. Valor null remove o parâmetro. */
function self_url(array $params = []): string
{
    $current = array_filter($_GET, 'is_string');
    foreach ($params as $k => $v) {
        if ($v === null || $v === '') {
            unset($current[$k]);
        } else {
            $current[$k] = (string) $v;
        }
    }
    return admin_url(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php')), $current);
}

function sort_th(string $label, string $col, array $state, string $class = ''): string
{
    $active = $state['sort'] === $col;
    $next = $active && $state['dir'] === 'asc' ? 'desc' : 'asc';
    $aria = $active ? ($state['dir'] === 'asc' ? 'ascending' : 'descending') : 'none';
    return '<th scope="col" aria-sort="' . $aria . '"' . ($class !== '' ? ' class="' . $class . '"' : '') . '><a class="th-sort' . ($active ? ' is-active' : '') . '" href="'
        . e(self_url(['sort' => $col, 'dir' => $next, 'pg' => null])) . '">' . e($label)
        . '<span aria-hidden="true">' . ($active ? ($state['dir'] === 'asc' ? '↑' : '↓') : '↕') . '</span></a></th>';
}

function list_pagination(array $pg): string
{
    $info = '<p class="list-foot__info">' . $pg['total'] . ' ' . ($pg['total'] === 1 ? 'registro' : 'registros') . '</p>';
    return '<div class="list-foot">' . $info . pagination_html($pg, function ($n) {
        return self_url(['pg' => $n > 1 ? $n : null]);
    }) . '</div>';
}

/** Pequeno formulário POST (com CSRF) para ações de linha. */
function post_button(string $do, int $id, string $label, string $iconName, array $o = []): string
{
    $attrs = '';
    if (!empty($o['confirm'])) {
        $attrs .= ' data-confirm="' . e($o['confirm']) . '" data-confirm-ok="' . e($o['ok'] ?? $label) . '"' . (empty($o['safe']) ? '' : ' data-confirm-danger="0"');
    }
    $hidden = '';
    foreach (($o['extra'] ?? []) as $k => $v) {
        $hidden .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    $text = !empty($o['text']);
    return '<form method="post" class="inline-form"' . (isset($o['action']) ? ' action="' . e($o['action']) . '"' : '') . $attrs . '>' . csrf_field()
        . '<input type="hidden" name="do" value="' . e($do) . '"><input type="hidden" name="id" value="' . $id . '">' . $hidden
        . '<button type="submit" class="' . e($o['class'] ?? ($text ? 'btn btn--sm' : 'icon-btn icon-btn--sm')) . '"' . ($text ? '' : ' aria-label="' . e($label) . '" title="' . e($label) . '"') . '>'
        . icon($iconName, $text ? 16 : 18) . ($text ? '<span>' . e($label) . '</span>' : '') . '</button></form>';
}

function search_toolbar(array $state, string $placeholder, string $filters = '', string $actions = ''): string
{
    $keep = '';
    foreach (['type', 'status', 'sort', 'dir'] as $k) {
        if (isset($_GET[$k]) && is_string($_GET[$k]) && !str_contains($filters, 'name="' . $k . '"')) {
            $keep .= '<input type="hidden" name="' . $k . '" value="' . e($_GET[$k]) . '">';
        }
    }
    $active = $state['q'] !== '';
    foreach (['cat', 'author', 'role', 'user'] as $k) {
        $active = $active || (isset($_GET[$k]) && is_string($_GET[$k]) && $_GET[$k] !== '');
    }
    $active = $active || (str_contains($filters, 'name="status"') && get('status') !== '');
    return '<div class="toolbar"><form class="toolbar__filters" method="get" role="search">' . $keep
        . '<label class="sr-only" for="list-q">Buscar</label><div class="search-field">' . icon('search', 18)
        . '<input class="input" id="list-q" type="search" name="q" value="' . e($state['q']) . '" placeholder="' . e($placeholder) . '" maxlength="80"></div>'
        . $filters . '<button class="btn btn--sm" type="submit">Filtrar</button>'
        . ($active ? '<a class="btn btn--ghost btn--sm" href="' . e(self_url(['q' => null, 'pg' => null, 'cat' => null, 'author' => null, 'role' => null, 'user' => null] + (str_contains($filters, 'name="status"') ? ['status' => null] : []))) . '">Limpar</a>' : '')
        . '</form>' . ($actions !== '' ? '<div class="toolbar__actions">' . $actions . '</div>' : '') . '</div>';
}

function select_html(string $name, array $options, string $current, string $label, string $empty = ''): string
{
    $h = '<label class="sr-only" for="f-' . e($name) . '">' . e($label) . '</label><select class="select select--sm" id="f-' . e($name) . '" name="' . e($name) . '">';
    if ($empty !== '') {
        $h .= '<option value="">' . e($empty) . '</option>';
    }
    foreach ($options as $value => $text) {
        $h .= '<option value="' . e($value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . e($text) . '</option>';
    }
    return $h . '</select>';
}

function admin_empty(string $title, string $text): string
{
    return '<div class="empty empty--panel">' . brand_mark(40, true) . '<h2>' . e($title) . '</h2><p>' . e($text) . '</p></div>';
}

/** Gráfico de área em SVG puro, gerado no servidor. $series: ['Y-m-d' => valor]. */
function chart_svg(array $series, string $label): string
{
    $w = 720;
    $h = 240;
    $padL = 44;
    $padR = 12;
    $padT = 16;
    $padB = 30;
    $n = count($series);
    $max = max(4, (int) max($series ?: [0]));
    $max = (int) (ceil($max / 4) * 4);
    $plotW = $w - $padL - $padR;
    $plotH = $h - $padT - $padB;
    $step = $n > 1 ? $plotW / ($n - 1) : 0;
    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . e($label) . '">';
    $svg .= '<defs><linearGradient id="chart-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--brand)" stop-opacity=".28"/><stop offset="1" stop-color="var(--brand)" stop-opacity="0"/></linearGradient></defs>';
    for ($i = 0; $i <= 4; $i++) {
        $y = $padT + $plotH - ($plotH * $i / 4);
        $svg .= '<line class="chart__grid" x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '"/>'
            . '<text class="chart__label" x="' . ($padL - 8) . '" y="' . round($y + 4, 1) . '" text-anchor="end">' . (int) ($max * $i / 4) . '</text>';
    }
    $pts = [];
    $dots = '';
    $i = 0;
    foreach ($series as $day => $value) {
        $x = $padL + $step * $i;
        $y = $padT + $plotH - ($plotH * $value / $max);
        $pts[] = round($x, 1) . ',' . round($y, 1);
        $dots .= '<circle class="chart__dot" cx="' . round($x, 1) . '" cy="' . round($y, 1) . '" r="3.5"><title>' . e(date('d/m', strtotime($day)) . ': ' . $value) . '</title></circle>';
        if ($n <= 8 || $i % 2 === ($n - 1) % 2) {
            $svg .= '<text class="chart__label" x="' . round($x, 1) . '" y="' . ($h - 8) . '" text-anchor="middle">' . e(date('d/m', strtotime($day))) . '</text>';
        }
        $i++;
    }
    if ($pts) {
        $base = $padT + $plotH;
        $svg .= '<polygon fill="url(#chart-fill)" points="' . $padL . ',' . $base . ' ' . implode(' ', $pts) . ' ' . round($padL + $step * ($n - 1), 1) . ',' . $base . '"/>'
            . '<polyline class="chart__line" points="' . implode(' ', $pts) . '"/>' . $dots;
    }
    return $svg . '</svg>';
}

function audit_label(string $action): string
{
    static $map = [
        'login' => 'entrou no sistema', 'login_failed' => 'falha de login', 'logout' => 'saiu do sistema', 'register' => 'criou uma conta',
        'profile_update' => 'atualizou o perfil', 'password_reset_request' => 'pediu redefinição de senha', 'password_reset' => 'redefiniu a senha',
        'access_denied' => 'acesso negado', 'install' => 'instalou o sistema', 'installer_removed' => 'removeu o instalador',
        'post_create' => 'criou um post', 'post_update' => 'editou um post', 'post_publish' => 'publicou um post', 'post_delete' => 'excluiu um post',
        'post_restore' => 'restaurou uma revisão', 'page_save' => 'salvou uma página', 'page_delete' => 'excluiu uma página',
        'media_upload' => 'enviou uma imagem', 'media_update' => 'editou uma imagem', 'media_delete' => 'excluiu uma imagem',
        'category_save' => 'salvou uma categoria', 'category_delete' => 'excluiu uma categoria', 'tag_save' => 'salvou uma tag', 'tag_delete' => 'excluiu uma tag',
        'comment_approve' => 'aprovou um comentário', 'comment_pending' => 'devolveu um comentário à fila', 'comment_spam' => 'marcou comentário como spam',
        'comment_delete' => 'excluiu um comentário', 'message_delete' => 'excluiu uma mensagem', 'subscriber_delete' => 'removeu um assinante',
        'subscribers_export' => 'exportou os assinantes', 'user_create' => 'criou um usuário', 'user_update' => 'editou um usuário',
        'user_delete' => 'excluiu um usuário', 'user_block' => 'bloqueou um usuário', 'user_unblock' => 'desbloqueou um usuário',
        'menus_update' => 'atualizou os menus', 'settings_update' => 'alterou as configurações', 'backup_export' => 'exportou um backup',
        'mail_test' => 'enviou um e-mail de teste',
    ];
    return $map[$action] ?? $action;
}