<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard();
$isAdmin = $user['role'] === 'admin';
$seesAll = can($user, 'posts.edit_any');
$moderates = can($user, 'comments.moderate');
$installer = ITB_ROOT . '/install.php';

if (is_post() && post('do') === 'delete_installer' && $isAdmin) {
    if (is_file($installer) && @unlink($installer)) {
        audit('installer_removed', 'system');
        flash('success', 'O arquivo install.php foi removido.');
    } else {
        flash('danger', 'Não foi possível apagar install.php. Remova-o pelo Gerenciador de Arquivos do cPanel.');
    }
    redirect(admin_url());
}

// Quem não edita posts alheios enxerga apenas os próprios números.
$scope = $seesAll ? '' : ' AND p.author_id = ?';
$sp = $seesAll ? [] : [(int) $user['id']];
$since30 = date('Y-m-d', strtotime('-29 days'));
$since14 = date('Y-m-d', strtotime('-13 days'));

$counts = ['published' => 0, 'draft' => 0, 'review' => 0, 'scheduled' => 0, 'archived' => 0];
foreach (db_all('SELECT p.status, COUNT(*) AS n FROM #_posts p WHERE 1 = 1' . $scope . ' GROUP BY p.status', $sp) as $r) {
    $counts[$r['status']] = (int) $r['n'];
}
$views30 = (int) db_val('SELECT COALESCE(SUM(pv.views), 0) FROM #_post_views pv JOIN #_posts p ON p.id = pv.post_id WHERE pv.day >= ?' . $scope, array_merge([$since30], $sp));

$stats = [
    ['Posts publicados', $counts['published'], 'file', admin_url('posts.php', ['status' => 'published'])],
    ['Visualizações (30 dias)', $views30, 'eye', ''],
];
if ($moderates) {
    $stats[] = ['Comentários pendentes', (int) db_val("SELECT COUNT(*) FROM #_comments WHERE status = 'pending'"), 'message', admin_url('comments.php', ['status' => 'pending'])];
} else {
    $stats[] = ['Rascunhos', $counts['draft'], 'edit', admin_url('posts.php', ['status' => 'draft'])];
}
if ($isAdmin) {
    $stats[] = ['Usuários ativos', (int) db_val("SELECT COUNT(*) FROM #_users WHERE status = 'active'"), 'users', admin_url('users.php')];
} else {
    $stats[] = ['Em revisão', $counts['review'], 'clock', admin_url('posts.php', ['status' => 'review'])];
}

$series = [];
for ($d = 13; $d >= 0; $d--) {
    $series[date('Y-m-d', strtotime('-' . $d . ' days'))] = 0;
}
foreach (db_all('SELECT pv.day, SUM(pv.views) AS v FROM #_post_views pv JOIN #_posts p ON p.id = pv.post_id WHERE pv.day >= ?' . $scope . ' GROUP BY pv.day', array_merge([$since14], $sp)) as $r) {
    if (isset($series[$r['day']])) {
        $series[$r['day']] = (int) $r['v'];
    }
}

$recent = posts_find(['public' => false, 'order' => 'updated', 'dir' => 'desc'] + ($seesAll ? [] : ['author_id' => (int) $user['id']]), 6);
$top = db_all(
    'SELECT p.id, p.title, p.slug, SUM(pv.views) AS v FROM #_post_views pv JOIN #_posts p ON p.id = pv.post_id WHERE pv.day >= ?' . $scope
    . ' GROUP BY p.id, p.title, p.slug ORDER BY v DESC LIMIT 5',
    array_merge([$since30], $sp)
);
$pending = $moderates ? db_all(
    "SELECT cm.id, cm.author_name, cm.content, cm.created_at, p.title FROM #_comments cm JOIN #_posts p ON p.id = cm.post_id
     WHERE cm.status = 'pending' ORDER BY cm.created_at DESC LIMIT 4"
) : [];
$activity = can($user, 'audit.view') ? db_all(
    'SELECT a.action, a.entity, a.details, a.created_at, u.name FROM #_audit_log a LEFT JOIN #_users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 7'
) : [];

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Bom dia' : ($hour < 18 ? 'Boa tarde' : 'Boa noite');
$first = explode(' ', trim($user['name']))[0];

admin_header('Visão geral', 'index', [
    'subtitle' => $greeting . ', ' . $first . '! ' . ($seesAll ? 'Veja como o blog está hoje.' : 'Veja como estão os seus textos.'),
    'actions' => '<a class="btn btn--primary" href="' . e(admin_url('post-edit.php')) . '">' . icon('plus', 18) . ' Novo post</a>',
]);
?>
<?php if ($isAdmin && is_file($installer)): ?>
<div class="alert alert--warning"><?= icon('alert', 18) ?>
  <div><strong>Remova o instalador.</strong> O arquivo <code>install.php</code> ainda está no servidor. Ele está bloqueado, mas deve ser apagado.</div>
  <?= post_button('delete_installer', 0, 'Apagar agora', 'trash', ['text' => true, 'class' => 'btn btn--sm btn--danger']) ?>
</div>
<?php endif; ?>
<?php if ($isAdmin && is_https() && !setting_on('force_https') && config('force_https') === null): ?>
<div class="alert alert--warning"><?= icon('lock', 18) ?>
  <div><strong>O site ainda aceita acesso sem criptografia.</strong> Quem abrir o endereço com <code>http://</code> navega e faz login sem HTTPS.</div>
  <a class="btn btn--sm" href="<?= e(admin_url('settings.php')) ?>#avancado">Exigir HTTPS</a>
</div>
<?php endif; ?>

<section class="stats" aria-label="Indicadores">
  <?php foreach ($stats as $s): ?>
  <<?= $s[3] !== '' ? 'a href="' . e($s[3]) . '"' : 'div' ?> class="stat card">
    <span class="stat__icon"><?= icon($s[2], 22) ?></span>
    <span class="stat__value"><?= number_format($s[1], 0, ',', '.') ?></span>
    <span class="stat__label"><?= e($s[0]) ?></span>
  </<?= $s[3] !== '' ? 'a' : 'div' ?>>
  <?php endforeach; ?>
</section>

<div class="dash-grid">
  <section class="card panel panel--wide" aria-labelledby="chart-title">
    <header class="panel__head"><h2 class="panel__title" id="chart-title">Visualizações nos últimos 14 dias</h2><span class="badge badge--brand"><?= number_format(array_sum($series), 0, ',', '.') ?> no período</span></header>
    <div class="panel__body"><?= chart_svg($series, 'Visualizações diárias nos últimos 14 dias, total de ' . array_sum($series)) ?></div>
  </section>

  <section class="card panel" aria-labelledby="top-title">
    <header class="panel__head"><h2 class="panel__title" id="top-title">Mais lidos (30 dias)</h2></header>
    <?php if ($top): ?>
    <ol class="mini-list mini-list--rank">
      <?php foreach ($top as $t): ?>
      <li><a href="<?= e(admin_url('post-edit.php', ['id' => $t['id']])) ?>"><?= e(str_limit($t['title'], 58)) ?></a><span class="mini-list__meta"><?= number_format((int) $t['v'], 0, ',', '.') ?></span></li>
      <?php endforeach; ?>
    </ol>
    <?php else: ?><p class="panel__empty">Ainda não há visitas registradas.</p><?php endif; ?>
  </section>

  <section class="card panel panel--wide" aria-labelledby="recent-title">
    <header class="panel__head"><h2 class="panel__title" id="recent-title"><?= $seesAll ? 'Posts recentes' : 'Meus posts recentes' ?></h2><a class="panel__link" href="<?= e(admin_url('posts.php')) ?>">Ver todos</a></header>
    <?php if ($recent): ?>
    <div class="table-wrap"><table class="table table--flush">
      <thead><tr><th scope="col">Título</th><th scope="col">Status</th><th scope="col" class="hide-sm">Autor</th><th scope="col" class="hide-sm">Atualizado</th></tr></thead>
      <tbody>
        <?php foreach ($recent as $p): ?>
        <tr>
          <td><?php if (can($user, 'posts.edit', $p)): ?><a class="table__title" href="<?= e(admin_url('post-edit.php', ['id' => $p['id']])) ?>"><?= e(str_limit($p['title'], 60)) ?></a><?php else: ?><span class="table__title"><?= e(str_limit($p['title'], 60)) ?></span><?php endif; ?></td>
          <td><?= status_badge($p['status']) ?></td>
          <td class="hide-sm"><?= e($p['author_name']) ?></td>
          <td class="hide-sm muted"><?= e(time_ago($p['updated_at'])) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php else: ?><p class="panel__empty">Você ainda não escreveu nenhum post. <a href="<?= e(admin_url('post-edit.php')) ?>">Criar o primeiro</a>.</p><?php endif; ?>
  </section>

  <?php if ($moderates): ?>
  <section class="card panel" aria-labelledby="pending-title">
    <header class="panel__head"><h2 class="panel__title" id="pending-title">Comentários pendentes</h2><a class="panel__link" href="<?= e(admin_url('comments.php', ['status' => 'pending'])) ?>">Moderar</a></header>
    <?php if ($pending): ?>
    <ul class="mini-list">
      <?php foreach ($pending as $c): ?>
      <li class="mini-list__block">
        <p><strong><?= e($c['author_name']) ?></strong> em <em><?= e(str_limit($c['title'], 40)) ?></em></p>
        <p class="muted"><?= e(str_limit($c['content'], 90)) ?></p>
        <div class="row-actions">
          <?= post_button('approve', (int) $c['id'], 'Aprovar', 'check', ['text' => true, 'action' => admin_url('comments.php'), 'extra' => ['back' => 'index']]) ?>
          <?= post_button('spam', (int) $c['id'], 'Spam', 'alert', ['text' => true, 'class' => 'btn btn--sm btn--ghost', 'action' => admin_url('comments.php'), 'extra' => ['back' => 'index']]) ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="panel__empty">Nenhum comentário aguardando moderação.</p><?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if ($activity): ?>
  <section class="card panel" aria-labelledby="activity-title">
    <header class="panel__head"><h2 class="panel__title" id="activity-title">Atividade recente</h2><a class="panel__link" href="<?= e(admin_url('audit.php')) ?>">Auditoria</a></header>
    <ul class="mini-list">
      <?php foreach ($activity as $a): ?>
      <li><span><strong><?= e($a['name'] ?: 'Sistema') ?></strong> · <?= e(audit_label($a['action'])) ?></span><span class="mini-list__meta"><?= e(time_ago($a['created_at'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>
</div>
<?php
admin_footer();
