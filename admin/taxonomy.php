<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('taxonomies.manage');
$isTag = get('type') === 'tag';
$type = $isTag ? 'tag' : 'category';
$table = $isTag ? 'tags' : 'categories';
$one = $isTag ? 'tag' : 'categoria';
$errors = [];
$editId = (int) get('edit');
$form = ['id' => 0, 'name' => '', 'slug' => '', 'description' => '', 'color' => '#0F766E', 'sort' => 0];

if (is_post()) {
    $do = post('do');
    $id = (int) post('id');
    if ($do === 'delete') {
        $row = db_row("SELECT id, name FROM #_{$table} WHERE id = ?", [$id]);
        if ($row) {
            db_delete($table, 'id = ?', [$id]);
            audit($type . '_delete', $type, $id, $row['name']);
            cache_flush();
            flash('success', ucfirst($one) . ' excluída. Os posts foram mantidos.');
        }
        redirect(self_url(['edit' => null]));
    }

    $form = [
        'id' => $id, 'name' => mb_substr(plain_text(post('name')), 0, $isTag ? 60 : 80), 'slug' => slugify(post('slug')),
        'description' => mb_substr(plain_text(post('description')), 0, 300), 'color' => post('color', '#0F766E'), 'sort' => (int) post('sort'),
    ];
    if ($id && !db_val("SELECT COUNT(*) FROM #_{$table} WHERE id = ?", [$id])) {
        abort(404);
    }
    if ($form['name'] === '') {
        $errors[] = 'Informe o nome.';
    }
    if ($form['slug'] === '') {
        $form['slug'] = slugify($form['name']);
    }
    if ($form['slug'] === '') {
        $errors[] = 'O nome precisa conter letras ou números.';
    }
    if (!$isTag && !is_hex_color($form['color'])) {
        $errors[] = 'Escolha uma cor válida.';
    }
    if (!$errors) {
        $data = ['name' => $form['name'], 'slug' => unique_slug($table, $form['slug'], $id)];
        if (!$isTag) {
            $data += ['description' => $form['description'] ?: null, 'color' => strtoupper($form['color']), 'sort' => max(0, min(9999, $form['sort']))];
        }
        if ($id) {
            db_update($table, $data, 'id = ?', [$id]);
        } else {
            $id = db_insert($table, $data);
        }
        audit($type . '_save', $type, $id, $data['name']);
        cache_flush();
        flash('success', ucfirst($one) . ' salva.');
        redirect(self_url(['edit' => null]));
    }
    $editId = $id;
} elseif ($editId) {
    $row = db_row("SELECT * FROM #_{$table} WHERE id = ?", [$editId]);
    if (!$row) {
        abort(404);
    }
    $form = array_merge($form, $row);
}

$state = list_state(['name', 'total'], $isTag ? 'name' : 'sort', 'asc');
$where = $state['q'] !== '' ? ' WHERE t.name LIKE ?' : '';
$params = $state['q'] !== '' ? [like_escape($state['q'])] : [];
$pg = paginate((int) db_val("SELECT COUNT(*) FROM #_{$table} t" . $where, $params), 20, $state['page']);
$countSql = $isTag
    ? '(SELECT COUNT(*) FROM #_post_tag pt WHERE pt.tag_id = t.id)'
    : '(SELECT COUNT(*) FROM #_posts p WHERE p.category_id = t.id)';
$orderCol = $state['sort'] === 'total' ? 'total' : ($state['sort'] === 'name' || $isTag ? 't.name' : 't.sort');
$rows = db_all(
    "SELECT t.*, {$countSql} AS total FROM #_{$table} t{$where} ORDER BY {$orderCol} " . ($state['dir'] === 'desc' ? 'DESC' : 'ASC') . ', t.name ASC LIMIT ? OFFSET ?',
    array_merge($params, [$pg['per'], $pg['offset']])
);

admin_header($isTag ? 'Tags' : 'Categorias', $type, [
    'subtitle' => $isTag ? 'Assuntos transversais que conectam posts de categorias diferentes.' : 'Os grandes temas do blog. Cada post pertence a uma categoria.',
]);
?>
<div class="split">
  <form method="post" class="card box split__form" action="<?= e(self_url(['edit' => null])) ?>">
    <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
    <h2 class="box__title"><?= $form['id'] ? 'Editar ' . $one : 'Nova ' . $one ?></h2>
    <?php if ($errors): ?><div class="alert alert--danger" role="alert"><?= icon('alert', 18) ?><div><?= implode('<br>', array_map('e', $errors)) ?></div></div><?php endif; ?>
    <div class="field"><label class="label" for="name">Nome</label><input class="input" id="name" name="name" value="<?= e($form['name']) ?>" maxlength="<?= $isTag ? 60 : 80 ?>" required></div>
    <div class="field"><label class="label" for="slug">Slug <small>(opcional)</small></label><input class="input" id="slug" name="slug" value="<?= e($form['slug']) ?>" maxlength="80" spellcheck="false">
      <p class="hint">Usado no endereço. Em branco, é gerado a partir do nome.</p></div>
    <?php if (!$isTag): ?>
    <div class="field"><label class="label" for="description">Descrição</label><textarea class="textarea" id="description" name="description" rows="3" maxlength="300"><?= e((string) $form['description']) ?></textarea></div>
    <div class="field-row">
      <div class="field"><label class="label" for="color">Cor</label><input class="input" id="color" type="color" name="color" value="<?= e($form['color']) ?>"></div>
      <div class="field"><label class="label" for="sort">Ordem</label><input class="input" id="sort" type="number" name="sort" value="<?= (int) $form['sort'] ?>" min="0" max="9999"></div>
    </div>
    <p class="hint">A cor é ajustada automaticamente para manter o contraste nos temas claro e escuro.</p>
    <?php endif; ?>
    <div class="box__actions box__actions--row">
      <button class="btn btn--primary" type="submit"><?= icon('check', 18) ?> Salvar</button>
      <?php if ($form['id']): ?><a class="btn btn--ghost" href="<?= e(self_url(['edit' => null])) ?>">Cancelar</a><?php endif; ?>
    </div>
  </form>

  <div class="split__list">
    <?= search_toolbar($state, 'Buscar por nome…') ?>
    <?php if ($rows): ?>
    <div class="table-wrap card">
      <table class="table">
        <thead><tr><?= sort_th('Nome', 'name', $state) ?><th scope="col" class="hide-sm">Slug</th><?= sort_th('Posts', 'total', $state, 'num') ?><th scope="col" class="actions-col"><span class="sr-only">Ações</span></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
          <tr>
            <td><?php if (!$isTag): ?><span class="color-dot" style="background:<?= e($r['color']) ?>" aria-hidden="true"></span><?php endif; ?><a class="table__title" href="<?= e(self_url(['edit' => $r['id']])) ?>"><?= e($r['name']) ?></a></td>
            <td class="hide-sm muted"><code><?= e($r['slug']) ?></code></td>
            <td class="num"><?= (int) $r['total'] ?></td>
            <td class="actions-col"><div class="row-actions">
              <a class="icon-btn icon-btn--sm" href="<?= e(self_url(['edit' => $r['id']])) ?>" aria-label="Editar" title="Editar"><?= icon('edit', 18) ?></a>
              <a class="icon-btn icon-btn--sm" href="<?= e(url($isTag ? 'tag' : 'categoria', ['slug' => $r['slug']])) ?>" target="_blank" rel="noopener" aria-label="Ver no site" title="Ver no site"><?= icon('eye', 18) ?></a>
              <?= post_button('delete', (int) $r['id'], 'Excluir', 'trash', ['confirm' => 'A ' . $one . ' “' . $r['name'] . '” será excluída. Os ' . (int) $r['total'] . ' posts ligados a ela serão mantidos.', 'ok' => 'Excluir']) ?>
            </div></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?= list_pagination($pg) ?>
    <?php else: ?>
    <?= admin_empty($isTag ? 'Nenhuma tag' : 'Nenhuma categoria', $state['q'] !== '' ? 'Nada encontrado para essa busca.' : 'Use o formulário ao lado para criar a primeira.') ?>
    <?php endif; ?>
  </div>
</div>
<?php
admin_footer();
