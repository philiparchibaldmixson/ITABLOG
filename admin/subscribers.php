<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('subscribers.manage');

if (is_post()) {
    $do = post('do');
    if ($do === 'export') {
        // Exportação contém dados pessoais: POST com CSRF e registro em auditoria.
        audit('subscribers_export', 'subscriber');
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="assinantes-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['E-mail', 'Status', 'Inscrito em'], ';', '"', '\\');
        $stmt = q('SELECT email, status, created_at FROM #_subscribers ORDER BY id');
        while ($r = $stmt->fetch()) {
            // Neutraliza fórmulas ao abrir no Excel (CSV injection).
            $email = preg_match('/^[=+\-@\t\r]/', $r['email']) ? "'" . $r['email'] : $r['email'];
            fputcsv($out, [$email, status_label($r['status']), $r['created_at']], ';', '"', '\\');
        }
        exit;
    }
    $sub = db_row('SELECT id, email FROM #_subscribers WHERE id = ?', [(int) post('id')]);
    if (!$sub) {
        abort(404);
    }
    if ($do === 'delete') {
        db_delete('subscribers', 'id = ?', [(int) $sub['id']]);
        audit('subscriber_delete', 'subscriber', (int) $sub['id'], $sub['email']);
        flash('success', 'Assinante removido.');
    }
    redirect(self_url());
}

$state = list_state(['email', 'date'], 'date');
$status = in_array(get('status'), ['active', 'unsubscribed'], true) ? get('status') : '';
$where = [];
$params = [];
if ($state['q'] !== '') {
    $where[] = 'email LIKE ?';
    $params[] = like_escape($state['q']);
}
if ($status !== '') {
    $where[] = 'status = ?';
    $params[] = $status;
}
$sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$pg = paginate((int) db_val('SELECT COUNT(*) FROM #_subscribers' . $sql, $params), 20, $state['page']);
$order = ($state['sort'] === 'email' ? 'email' : 'created_at') . ($state['dir'] === 'asc' ? ' ASC' : ' DESC');
$rows = db_all('SELECT * FROM #_subscribers' . $sql . ' ORDER BY ' . $order . ', id DESC LIMIT ? OFFSET ?', array_merge($params, [$pg['per'], $pg['offset']]));
$active = (int) db_val("SELECT COUNT(*) FROM #_subscribers WHERE status = 'active'");

admin_header('Assinantes', 'subscribers', [
    'subtitle' => $active . ' ' . ($active === 1 ? 'inscrição ativa' : 'inscrições ativas') . ' na newsletter.',
    'actions' => '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="do" value="export"><button class="btn" type="submit">' . icon('download', 18) . ' Exportar CSV</button></form>',
]);
echo search_toolbar($state, 'Buscar por e-mail…', select_html('status', ['active' => 'Ativos', 'unsubscribed' => 'Cancelados'], $status, 'Status', 'Todos os status'));
?>
<?php if ($rows): ?>
<div class="table-wrap card">
  <table class="table">
    <thead><tr><?= sort_th('E-mail', 'email', $state) ?><th scope="col">Status</th><?= sort_th('Inscrito em', 'date', $state, 'hide-sm') ?><th scope="col" class="actions-col"><span class="sr-only">Ações</span></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $s): ?>
      <tr>
        <td><span class="table__title"><?= e($s['email']) ?></span></td>
        <td><?= status_badge($s['status']) ?></td>
        <td class="hide-sm muted"><?= e(fmt_date($s['created_at'], 'datetime')) ?></td>
        <td class="actions-col"><div class="row-actions"><?= post_button('delete', (int) $s['id'], 'Remover', 'trash', ['confirm' => 'O e-mail ' . $s['email'] . ' será removido da lista.', 'ok' => 'Remover']) ?></div></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhum assinante', 'Quem se inscrever pela newsletter do site aparecerá aqui.') ?>
<?php endif; ?>
<?php
admin_footer();
