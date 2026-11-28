<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('messages.view');

if (is_post()) {
    $msg = db_row('SELECT id, name FROM #_contact_messages WHERE id = ?', [(int) post('id')]);
    if (!$msg) {
        abort(404);
    }
    if (post('do') === 'delete') {
        db_delete('contact_messages', 'id = ?', [(int) $msg['id']]);
        audit('message_delete', 'message', (int) $msg['id'], $msg['name']);
        flash('success', 'Mensagem excluída.');
    } elseif (post('do') === 'unread') {
        db_update('contact_messages', ['is_read' => 0], 'id = ?', [(int) $msg['id']]);
        flash('success', 'Mensagem marcada como não lida.');
    }
    redirect(self_url(['id' => null]));
}

$viewId = (int) get('id');
if ($viewId) {
    $m = db_row('SELECT * FROM #_contact_messages WHERE id = ?', [$viewId]);
    if (!$m) {
        abort(404);
    }
    if (!(int) $m['is_read']) {
        db_update('contact_messages', ['is_read' => 1], 'id = ?', [$viewId]);
    }
    admin_header('Mensagem', 'messages', ['back' => [self_url(['id' => null]), 'Todas as mensagens']]);
    ?>
    <article class="card box message">
      <header class="message__head">
        <div><h2 class="box__title"><?= e($m['subject']) ?></h2>
          <p class="muted"><strong><?= e($m['name']) ?></strong> · <a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a> · <?= e(fmt_date($m['created_at'], 'datetime')) ?> · IP <?= e($m['ip'] ?: '—') ?></p></div>
      </header>
      <div class="message__body"><?= nl2br(e($m['message'])) ?></div>
      <div class="box__actions box__actions--row">
        <a class="btn btn--primary" href="mailto:<?= e($m['email']) ?>?subject=<?= rawurlencode('Re: ' . $m['subject']) ?>"><?= icon('reply', 18) ?> Responder por e-mail</a>
        <?= post_button('unread', (int) $m['id'], 'Marcar como não lida', 'mail', ['text' => true, 'class' => 'btn btn--ghost']) ?>
        <?= post_button('delete', (int) $m['id'], 'Excluir', 'trash', ['text' => true, 'class' => 'btn btn--ghost danger-link', 'confirm' => 'Esta mensagem será excluída definitivamente.', 'ok' => 'Excluir']) ?>
      </div>
    </article>
    <?php
    admin_footer();
    return;
}

$state = list_state(['date', 'name'], 'date');
$where = '';
$params = [];
if ($state['q'] !== '') {
    $like = like_escape($state['q']);
    $where = ' WHERE (name LIKE ? OR email LIKE ? OR subject LIKE ? OR message LIKE ?)';
    $params = [$like, $like, $like, $like];
}
$pg = paginate((int) db_val('SELECT COUNT(*) FROM #_contact_messages' . $where, $params), 15, $state['page']);
$order = ($state['sort'] === 'name' ? 'name' : 'created_at') . ($state['dir'] === 'asc' ? ' ASC' : ' DESC');
$rows = db_all('SELECT * FROM #_contact_messages' . $where . ' ORDER BY ' . $order . ', id DESC LIMIT ? OFFSET ?', array_merge($params, [$pg['per'], $pg['offset']]));

admin_header('Mensagens', 'messages', ['subtitle' => 'Contatos recebidos pelo formulário do site.']);
echo search_toolbar($state, 'Buscar por nome, e-mail ou assunto…');
?>
<?php if ($rows): ?>
<div class="table-wrap card">
  <table class="table">
    <thead><tr><?= sort_th('Remetente', 'name', $state) ?><th scope="col">Assunto</th><?= sort_th('Recebida', 'date', $state, 'hide-sm') ?><th scope="col" class="actions-col"><span class="sr-only">Ações</span></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $m): ?>
      <tr class="<?= (int) $m['is_read'] ? '' : 'is-unread' ?>">
        <td><strong><?= e($m['name']) ?></strong><br><small class="muted"><?= e($m['email']) ?></small></td>
        <td><a class="table__title" href="<?= e(self_url(['id' => $m['id']])) ?>"><?= e(str_limit($m['subject'], 60)) ?></a>
          <?php if (!(int) $m['is_read']): ?><span class="badge badge--info">Nova</span><?php endif; ?>
          <br><small class="muted"><?= e(str_limit($m['message'], 90)) ?></small></td>
        <td class="hide-sm muted"><?= e(time_ago($m['created_at'])) ?></td>
        <td class="actions-col"><div class="row-actions">
          <a class="icon-btn icon-btn--sm" href="<?= e(self_url(['id' => $m['id']])) ?>" aria-label="Ler" title="Ler"><?= icon('eye', 18) ?></a>
          <?= post_button('delete', (int) $m['id'], 'Excluir', 'trash', ['confirm' => 'A mensagem de ' . $m['name'] . ' será excluída definitivamente.', 'ok' => 'Excluir']) ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhuma mensagem', 'As mensagens enviadas pela página de contato aparecem aqui.') ?>
<?php endif; ?>
<?php
admin_footer();
