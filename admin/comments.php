<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('comments.moderate');

if (is_post()) {
    $do = post('do');
    $comment = db_row('SELECT id, author_name FROM #_comments WHERE id = ?', [(int) post('id')]);
    if (!$comment) {
        abort(404);
    }
    $map = ['approve' => ['approved', 'Comentário aprovado.'], 'pending' => ['pending', 'Comentário devolvido para a fila.'], 'spam' => ['spam', 'Comentário marcado como spam.']];
    if (isset($map[$do])) {
        db_update('comments', ['status' => $map[$do][0]], 'id = ?', [(int) $comment['id']]);
        audit('comment_' . $do, 'comment', (int) $comment['id'], $comment['author_name']);
        flash('success', $map[$do][1]);
    } elseif ($do === 'delete') {
        db_delete('comments', 'id = ?', [(int) $comment['id']]);
        audit('comment_delete', 'comment', (int) $comment['id'], $comment['author_name']);
        flash('success', 'Comentário excluído.');
    } else {
        abort(400, 'Ação desconhecida.');
    }
    redirect(post('back') === 'index' ? admin_url() : self_url());
}

$state = list_state(['date', 'author'], 'date');
$statuses = ['pending', 'approved', 'spam'];
$status = in_array(get('status'), $statuses, true) ? get('status') : '';

$where = [];
$params = [];
if ($state['q'] !== '') {
    $like = like_escape($state['q']);
    $where[] = '(cm.content LIKE ? OR cm.author_name LIKE ? OR cm.author_email LIKE ?)';
    array_push($params, $like, $like, $like);
}
$baseWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$counts = ['' => 0, 'pending' => 0, 'approved' => 0, 'spam' => 0];
foreach (db_all('SELECT cm.status, COUNT(*) AS n FROM #_comments cm' . $baseWhere . ' GROUP BY cm.status', $params) as $r) {
    $counts[$r['status']] = (int) $r['n'];
    $counts[''] += (int) $r['n'];
}
if ($status !== '') {
    $where[] = 'cm.status = ?';
    $params[] = $status;
}
$sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$pg = paginate($counts[$status], 15, $state['page']);
$order = ($state['sort'] === 'author' ? 'cm.author_name' : 'cm.created_at') . ($state['dir'] === 'asc' ? ' ASC' : ' DESC');
$rows = db_all(
    'SELECT cm.*, p.title AS post_title, p.slug AS post_slug, u.avatar AS user_avatar FROM #_comments cm
     JOIN #_posts p ON p.id = cm.post_id LEFT JOIN #_users u ON u.id = cm.user_id' . $sql . ' ORDER BY ' . $order . ', cm.id DESC LIMIT ? OFFSET ?',
    array_merge($params, [$pg['per'], $pg['offset']])
);

admin_header('Comentários', 'comments', ['subtitle' => 'Aprove, rejeite ou exclua o que os leitores escrevem.']);
?>
<nav class="tabs" aria-label="Filtrar por status">
  <?php foreach (['' => 'Todos', 'pending' => 'Pendentes', 'approved' => 'Aprovados', 'spam' => 'Spam'] as $key => $label): ?>
  <a class="tabs__item<?= $status === $key ? ' is-active' : '' ?>" href="<?= e(self_url(['status' => $key ?: null, 'pg' => null])) ?>"<?= $status === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="tabs__count"><?= (int) $counts[$key] ?></span></a>
  <?php endforeach; ?>
</nav>
<?= search_toolbar($state, 'Buscar por autor, e-mail ou texto…') ?>

<?php if ($rows): ?>
<div class="table-wrap card">
  <table class="table table--top">
    <thead><tr><?= sort_th('Autor', 'author', $state) ?><th scope="col">Comentário</th><?= sort_th('Data', 'date', $state, 'hide-sm') ?><th scope="col" class="actions-col"><span class="sr-only">Ações</span></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $c): ?>
      <tr>
        <td><div class="user-cell"><?= avatar_html(['name' => $c['author_name'], 'avatar' => $c['user_avatar']], 34) ?>
          <div><strong><?= e($c['author_name']) ?></strong><small class="muted"><?= e($c['author_email']) ?></small><small class="muted hide-sm">IP <?= e($c['ip'] ?: '—') ?></small></div></div></td>
        <td>
          <p class="comment-text"><?= nl2br(e(str_limit($c['content'], 400))) ?></p>
          <p class="muted"><?= status_badge($c['status']) ?> em <a href="<?= e(url('post', ['slug' => $c['post_slug']])) ?>#comentario-<?= (int) $c['id'] ?>" target="_blank" rel="noopener"><?= e(str_limit($c['post_title'], 50)) ?></a><?= $c['parent_id'] ? ' · resposta' : '' ?></p>
        </td>
        <td class="hide-sm muted"><?= e(time_ago($c['created_at'])) ?></td>
        <td class="actions-col"><div class="row-actions">
          <?php if ($c['status'] !== 'approved'): ?><?= post_button('approve', (int) $c['id'], 'Aprovar', 'check') ?><?php endif; ?>
          <?php if ($c['status'] === 'approved'): ?><?= post_button('pending', (int) $c['id'], 'Devolver à fila', 'clock') ?><?php endif; ?>
          <?php if ($c['status'] !== 'spam'): ?><?= post_button('spam', (int) $c['id'], 'Marcar como spam', 'alert') ?><?php endif; ?>
          <?= post_button('delete', (int) $c['id'], 'Excluir', 'trash', ['confirm' => 'O comentário de ' . $c['author_name'] . ' será excluído definitivamente, junto com as respostas.', 'ok' => 'Excluir']) ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhum comentário', $status === 'pending' ? 'A fila de moderação está vazia.' : 'Nada por aqui com esses filtros.') ?>
<?php endif; ?>
<?php
admin_footer();
