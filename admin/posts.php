<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('posts.create');
$seesAll = can($user, 'posts.edit_any');

if (is_post() && post('do') === 'delete') {
    $post = db_row('SELECT id, title, author_id, status FROM #_posts WHERE id = ?', [(int) post('id')]);
    if (!$post) {
        abort(404);
    }
    if (!can($user, 'posts.delete', $post)) {
        abort(403);
    }
    db_delete('posts', 'id = ?', [(int) $post['id']]);
    audit('post_delete', 'post', (int) $post['id'], $post['title']);
    cache_flush();
    flash('success', 'Post excluído.');
    redirect(self_url());
}

$state = list_state(['title', 'date', 'views', 'status', 'author'], 'date');
$statuses = ['published', 'draft', 'review', 'scheduled', 'archived'];
$status = in_array(get('status'), $statuses, true) ? get('status') : '';
$catId = (int) get('cat');
$authorId = $seesAll ? (int) get('author') : (int) $user['id'];

// Autores e colaboradores só listam os próprios posts.
$base = ['public' => false, 'q' => $state['q']];
if ($authorId) {
    $base['author_id'] = $authorId;
}
if ($catId) {
    $base['category_id'] = $catId;
}
$tabCounts = ['' => posts_count($base)];
foreach ($statuses as $s) {
    $tabCounts[$s] = posts_count($base + ['status' => $s]);
}

$filters = $base + ($status !== '' ? ['status' => $status] : []);
$pg = paginate($tabCounts[$status], 15, $state['page']);
$order = $state['q'] !== '' && !isset($_GET['sort']) ? [] : ['order' => $state['sort'], 'dir' => $state['dir']];
$posts = posts_find($filters + $order, $pg['per'], $pg['offset']);

$cats = [];
foreach (db_all('SELECT id, name FROM #_categories ORDER BY sort, name') as $c) {
    $cats[$c['id']] = $c['name'];
}
$filterHtml = select_html('cat', $cats, (string) ($catId ?: ''), 'Categoria', 'Todas as categorias');
if ($seesAll) {
    $authors = [];
    foreach (db_all("SELECT id, name FROM #_users WHERE role <> 'reader' ORDER BY name") as $a) {
        $authors[$a['id']] = $a['name'];
    }
    $filterHtml .= select_html('author', $authors, (string) ($authorId ?: ''), 'Autor', 'Todos os autores');
}

admin_header($seesAll ? 'Posts' : 'Meus posts', 'posts', [
    'subtitle' => $seesAll ? 'Todos os textos do blog, em qualquer etapa.' : 'Seus rascunhos, textos em revisão e publicados.',
    'actions' => '<a class="btn btn--primary" href="' . e(admin_url('post-edit.php')) . '">' . icon('plus', 18) . ' Novo post</a>',
]);
?>
<nav class="tabs" aria-label="Filtrar por status">
  <?php foreach (['' => 'Todos', 'published' => 'Publicados', 'draft' => 'Rascunhos', 'review' => 'Em revisão', 'scheduled' => 'Agendados', 'archived' => 'Arquivados'] as $key => $label): ?>
  <a class="tabs__item<?= $status === $key ? ' is-active' : '' ?>" href="<?= e(self_url(['status' => $key ?: null, 'pg' => null])) ?>"<?= $status === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="tabs__count"><?= (int) $tabCounts[$key] ?></span></a>
  <?php endforeach; ?>
</nav>

<?= search_toolbar($state, 'Buscar por título ou conteúdo…', $filterHtml) ?>

<?php if ($posts): ?>
<div class="table-wrap card">
  <table class="table">
    <thead><tr>
      <?= sort_th('Título', 'title', $state) ?>
      <?= sort_th('Status', 'status', $state) ?>
      <?php if ($seesAll): ?><?= sort_th('Autor', 'author', $state, 'hide-md') ?><?php endif; ?>
      <th scope="col" class="hide-md">Categoria</th>
      <?= sort_th('Visitas', 'views', $state, 'hide-sm num') ?>
      <?= sort_th('Data', 'date', $state, 'hide-sm') ?>
      <th scope="col" class="actions-col"><span class="sr-only">Ações</span></th>
    </tr></thead>
    <tbody>
      <?php foreach ($posts as $p):
          $canEdit = can($user, 'posts.edit', $p);
          $date = $p['published_at'] ?: $p['updated_at']; ?>
      <tr>
        <td>
          <?php if ($canEdit): ?><a class="table__title" href="<?= e(admin_url('post-edit.php', ['id' => $p['id']])) ?>"><?= e($p['title']) ?></a>
          <?php else: ?><span class="table__title"><?= e($p['title']) ?></span><?php endif; ?>
          <?php if ((int) $p['featured'] === 1): ?><span class="badge badge--brand"><?= icon('star', 12) ?> Destaque</span><?php endif; ?>
        </td>
        <td><?= status_badge($p['status']) ?></td>
        <?php if ($seesAll): ?><td class="hide-md"><?= e($p['author_name']) ?></td><?php endif; ?>
        <td class="hide-md"><?= $p['category_name'] ? e($p['category_name']) : '<span class="muted">—</span>' ?></td>
        <td class="hide-sm num"><?= number_format((int) $p['views'], 0, ',', '.') ?></td>
        <td class="hide-sm muted"><time datetime="<?= e(date('c', strtotime($date))) ?>"><?= e(fmt_date($date, 'datetime')) ?></time></td>
        <td class="actions-col"><div class="row-actions">
          <?php if ($canEdit): ?><a class="icon-btn icon-btn--sm" href="<?= e(admin_url('post-edit.php', ['id' => $p['id']])) ?>" aria-label="Editar" title="Editar"><?= icon('edit', 18) ?></a><?php endif; ?>
          <a class="icon-btn icon-btn--sm" href="<?= e(post_url($p)) ?>" target="_blank" rel="noopener" aria-label="<?= $p['status'] === 'published' ? 'Ver no site' : 'Pré-visualizar' ?>" title="<?= $p['status'] === 'published' ? 'Ver no site' : 'Pré-visualizar' ?>"><?= icon('eye', 18) ?></a>
          <?php if (can($user, 'posts.delete', $p)): ?>
          <?= post_button('delete', (int) $p['id'], 'Excluir', 'trash', ['confirm' => 'O post “' . $p['title'] . '” será excluído definitivamente, com seus comentários.', 'ok' => 'Excluir post']) ?>
          <?php endif; ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhum post encontrado', $state['q'] !== '' || $status !== '' ? 'Ajuste a busca ou os filtros.' : 'Crie o primeiro post para começar.') ?>
<?php endif; ?>
<?php
admin_footer();
