<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('pages.manage');

if (is_post() && post('do') === 'delete') {
    $page = db_row('SELECT id, title FROM #_pages WHERE id = ?', [(int) post('id')]);
    if (!$page) {
        abort(404);
    }
    db_delete('pages', 'id = ?', [(int) $page['id']]);
    audit('page_delete', 'page', (int) $page['id'], $page['title']);
    flash('success', 'Página excluída. Confira se ela ainda aparece em algum menu.');
    redirect(self_url());
}

$state = list_state(['title', 'updated'], 'title', 'asc');
$where = $state['q'] !== '' ? ' WHERE title LIKE ? OR content LIKE ?' : '';
$params = $state['q'] !== '' ? [like_escape($state['q']), like_escape($state['q'])] : [];
$pg = paginate((int) db_val('SELECT COUNT(*) FROM #_pages' . $where, $params), 15, $state['page']);
$order = ($state['sort'] === 'updated' ? 'updated_at' : 'title') . ($state['dir'] === 'asc' ? ' ASC' : ' DESC');
$rows = db_all('SELECT * FROM #_pages' . $where . ' ORDER BY ' . $order . ' LIMIT ? OFFSET ?', array_merge($params, [$pg['per'], $pg['offset']]));

admin_header('Páginas', 'pages', [
    'subtitle' => 'Conteúdo institucional, como Sobre, Contato e Privacidade.',
    'actions' => '<a class="btn btn--primary" href="' . e(admin_url('page-edit.php')) . '">' . icon('plus', 18) . ' Nova página</a>',
]);
echo search_toolbar($state, 'Buscar páginas…');
?>
<?php if ($rows): ?>
<div class="table-wrap card">
  <table class="table">
    <thead><tr><?= sort_th('Título', 'title', $state) ?><th scope="col" class="hide-sm">Endereço</th><th scope="col">Status</th><?= sort_th('Atualizada', 'updated', $state, 'hide-sm') ?><th scope="col" class="actions-col"><span class="sr-only">Ações</span></th></tr></thead>
    <tbody>
      <?php foreach ($rows as $p): ?>
      <tr>
        <td><a class="table__title" href="<?= e(admin_url('page-edit.php', ['id' => $p['id']])) ?>"><?= e($p['title']) ?></a>
          <?php if ($p['template'] === 'contact'): ?><span class="badge badge--info">Formulário de contato</span><?php endif; ?></td>
        <td class="hide-sm muted"><code>?p=pagina&amp;slug=<?= e($p['slug']) ?></code></td>
        <td><?= status_badge($p['status'] === 'published' ? 'published' : 'draft') ?></td>
        <td class="hide-sm muted"><?= e(time_ago($p['updated_at'])) ?></td>
        <td class="actions-col"><div class="row-actions">
          <a class="icon-btn icon-btn--sm" href="<?= e(admin_url('page-edit.php', ['id' => $p['id']])) ?>" aria-label="Editar" title="Editar"><?= icon('edit', 18) ?></a>
          <a class="icon-btn icon-btn--sm" href="<?= e(url('pagina', ['slug' => $p['slug']])) ?>" target="_blank" rel="noopener" aria-label="Ver no site" title="Ver no site"><?= icon('eye', 18) ?></a>
          <?= post_button('delete', (int) $p['id'], 'Excluir', 'trash', ['confirm' => 'A página “' . $p['title'] . '” será excluída definitivamente.', 'ok' => 'Excluir página']) ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhuma página', 'Crie páginas institucionais e adicione-as aos menus do site.') ?>
<?php endif; ?>
<?php
admin_footer();
