<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('pages.manage');
$id = (int) (is_post() ? post('id') : get('id'));
$page = $id ? db_row('SELECT * FROM #_pages WHERE id = ?', [$id]) : null;
if ($id && !$page) {
    abort(404);
}
$form = $page ?: ['id' => 0, 'title' => '', 'slug' => '', 'content' => '', 'template' => 'default', 'status' => 'published', 'meta_title' => '', 'meta_description' => ''];
$errors = [];

if (is_post()) {
    $form = array_merge($form, [
        'title' => mb_substr(plain_text(post('title')), 0, 200),
        'content' => content_collapse_urls(sanitize_html(post_raw('content'))),
        'template' => post('template') === 'contact' ? 'contact' : 'default',
        'status' => post('status') === 'draft' ? 'draft' : 'published',
        'meta_title' => mb_substr(plain_text(post('meta_title')), 0, 200),
        'meta_description' => mb_substr(plain_text(post('meta_description')), 0, 300),
    ]);
    $slug = slugify(post('slug') !== '' ? post('slug') : $form['title']);
    if ($form['title'] === '') {
        $errors[] = 'Informe o título da página.';
    }
    if (!$errors) {
        $data = [
            'title' => $form['title'], 'slug' => unique_slug('pages', $slug !== '' ? $slug : 'pagina', $id), 'content' => $form['content'],
            'template' => $form['template'], 'status' => $form['status'], 'meta_title' => $form['meta_title'] ?: null,
            'meta_description' => $form['meta_description'] ?: null, 'updated_at' => now(),
        ];
        if ($page) {
            db_update('pages', $data, 'id = ?', [$id]);
        } else {
            $id = db_insert('pages', $data + ['author_id' => (int) $user['id'], 'created_at' => now()]);
        }
        audit('page_save', 'page', $id, $data['title']);
        cache_flush();
        flash('success', 'Página salva.');
        redirect(post('after') === 'preview' ? url('pagina', ['slug' => $data['slug']]) : admin_url('page-edit.php', ['id' => $id]));
    }
    $form['slug'] = $slug;
}

admin_header($page ? 'Editar página' : 'Nova página', 'pages', ['back' => [admin_url('pages.php'), 'Todas as páginas']]);
?>
<?php if ($errors): ?>
<div class="alert alert--danger" role="alert"><?= icon('alert', 18) ?><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>
<form method="post" class="editor-layout" id="post-form" data-autosave="0">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int) $form['id'] ?>"><input type="hidden" name="after" id="post-after" value="">
  <div class="editor-main">
    <label class="sr-only" for="title">Título</label>
    <input class="title-input" id="title" name="title" value="<?= e($form['title']) ?>" placeholder="Título da página" maxlength="200" required autocomplete="off">
    <div class="slug-row">
      <label for="slug"><?= icon('link', 15) ?> <span><?= e(base_path()) ?>/index.php?p=pagina&amp;slug=</span></label>
      <input id="slug" name="slug" value="<?= e($form['slug']) ?>" maxlength="90" data-auto="<?= $page ? '0' : '1' ?>" autocomplete="off" spellcheck="false" aria-label="Endereço (slug)">
    </div>
    <div class="editor" data-editor>
      <label class="sr-only" for="content">Conteúdo (HTML)</label>
      <textarea class="textarea editor__source" id="content" name="content" rows="20"><?= e(content_expand_urls($form['content'])) ?></textarea>
    </div>
  </div>
  <aside class="editor-side">
    <section class="card box">
      <h2 class="box__title">Publicação</h2>
      <div class="field"><label class="label" for="status">Status</label>
        <select class="select" id="status" name="status">
          <option value="published"<?= $form['status'] === 'published' ? ' selected' : '' ?>>Publicada</option>
          <option value="draft"<?= $form['status'] === 'draft' ? ' selected' : '' ?>>Rascunho</option>
        </select></div>
      <div class="field"><label class="label" for="template">Modelo</label>
        <select class="select" id="template" name="template">
          <option value="default"<?= $form['template'] === 'default' ? ' selected' : '' ?>>Página padrão</option>
          <option value="contact"<?= $form['template'] === 'contact' ? ' selected' : '' ?>>Página com formulário de contato</option>
        </select></div>
      <div class="box__actions">
        <button class="btn btn--primary btn--block" type="submit"><?= icon('check', 18) ?> Salvar</button>
        <button class="btn btn--ghost btn--block" type="submit" data-after="preview"><?= icon('eye', 18) ?> Salvar e ver</button>
      </div>
    </section>
    <section class="card box">
      <h2 class="box__title">SEO</h2>
      <div class="field"><label class="label" for="meta_title">Título para buscadores <small data-counter="meta_title" data-max="60"></small></label>
        <input class="input" id="meta_title" name="meta_title" value="<?= e((string) $form['meta_title']) ?>" maxlength="200"></div>
      <div class="field"><label class="label" for="meta_description">Descrição <small data-counter="meta_description" data-max="160"></small></label>
        <textarea class="textarea" id="meta_description" name="meta_description" rows="3" maxlength="300"><?= e((string) $form['meta_description']) ?></textarea></div>
    </section>
  </aside>
</form>
<?php
admin_footer();
