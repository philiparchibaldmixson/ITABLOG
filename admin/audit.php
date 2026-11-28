<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('audit.view');

$state = list_state(['date'], 'date');
$userId = (int) get('user');
$where = [];
$params = [];
if ($state['q'] !== '') {
    $like = like_escape($state['q']);
    $where[] = '(a.action LIKE ? OR a.details LIKE ? OR a.ip LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($userId) {
    $where[] = 'a.user_id = ?';
    $params[] = $userId;
}
$sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$pg = paginate((int) db_val('SELECT COUNT(*) FROM #_audit_log a' . $sql, $params), 30, $state['page']);
$rows = db_all(
    'SELECT a.*, u.name FROM #_audit_log a LEFT JOIN #_users u ON u.id = a.user_id' . $sql . ' ORDER BY a.id ' . ($state['dir'] === 'asc' ? 'ASC' : 'DESC') . ' LIMIT ? OFFSET ?',
    array_merge($params, [$pg['per'], $pg['offset']])
);
$people = [];
foreach (db_all("SELECT id, name FROM #_users WHERE role <> 'reader' ORDER BY name") as $p) {
    $people[$p['id']] = $p['name'];
}
$danger = ['login_failed', 'access_denied', 'post_delete', 'user_delete', 'user_block', 'page_delete', 'media_delete', 'comment_delete'];

admin_header('Auditoria', 'audit', ['subtitle' => 'Quem fez o quê, quando e de onde. O registro não pode ser editado pelo painel.']);
echo search_toolbar($state, 'Buscar por ação, detalhe ou IP…', select_html('user', $people, (string) ($userId ?: ''), 'Usuário', 'Todos os usuários'));
?>
<?php if ($rows): ?>
<div class="table-wrap card">
  <table class="table">
    <thead><tr><?= sort_th('Quando', 'date', $state) ?><th scope="col">Usuário</th><th scope="col">Ação</th><th scope="col" class="hide-sm">Detalhes</th><th scope="col" class="hide-md">IP</th></tr></thead>
    <tbody>
      <?php foreach ($rows as $a): ?>
      <tr>
        <td class="nowrap muted"><time datetime="<?= e(date('c', strtotime($a['created_at']))) ?>"><?= e(fmt_date($a['created_at'], 'datetime')) ?></time></td>
        <td><?= $a['name'] ? e($a['name']) : '<span class="muted">—</span>' ?></td>
        <td><span class="badge badge--<?= in_array($a['action'], $danger, true) ? 'danger' : 'neutral' ?>"><?= e(audit_label($a['action'])) ?></span></td>
        <td class="hide-sm muted"><?= e((string) $a['details']) ?><?= $a['entity_id'] ? ' <small>#' . (int) $a['entity_id'] . '</small>' : '' ?></td>
        <td class="hide-md muted"><code><?= e($a['ip']) ?></code></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhum registro', 'Nada encontrado com esses filtros.') ?>
<?php endif; ?>
<?php
admin_footer();
