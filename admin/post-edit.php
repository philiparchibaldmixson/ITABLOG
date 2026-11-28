<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('posts.create');
$id = (int) (is_post() ? post('id') : get('id'));
$post = $id ? db_row('SELECT * FROM #_posts WHERE id = ?', [$id]) : null;
if ($id && !$post) {
    abort(404);
}
// A permissão é conferida no servidor para cada post, não só na listagem.
if ($post && !can($user, 'posts.edit', $post)) {
    audit('access_denied', 'post', $id, 'edição');
    abort(403);
}
$canPublish = can($user, 'posts.publish', $post);
$allowed = allowed_post_statuses($user, $post);
$canTag = can($user, 'taxonomies.manage');
$errors = [];

/** Lê e higieniza os campos de texto comuns ao salvamento e ao autosave. */
function post_text_input(): array
{
    $content = content_collapse_urls(sanitize_html(post_raw('content')));
    $excerpt = mb_substr(plain_text(post('excerpt')), 0, 500);
    return [
        'title'   => mb_substr(plain_text(post('title')), 0, 200),
        'content' => $content,
        'excerpt' => $excerpt,
    ];
}

function save_revision(array $post, int $userId): void
{
    db_insert('post_revisions', [
        'post_id' => (int) $post['id'], 'user_id' => $userId, 'title' => $post['title'],
        'excerpt' => $post['excerpt'], 'content' => $post['content'], 'created_at' => now(),
    ]);
    $keep = db_col('SELECT id FROM #_post_revisions WHERE post_id = ? ORDER BY id DESC LIMIT 10', [(int) $post['id']]);
    if (count($keep) === 10) {
        db_delete('post_revisions', 'post_id = ? AND id < ?', [(int) $post['id'], (int) min($keep)]);
    }
}

if (is_post()) {
    $do = post('do', 'save');

    if ($do === 'autosave') {
        // Autosave só grava rascunhos e textos em revisão; nunca altera o que já está no ar.
        $in = post_text_input();
        if ($in['title'] === '' && $in['content'] === '') {
            json_out(['ok' => false, 'error' => 'Nada para salvar.']);
        }
        if ($post && !in_array($post['status'], ['draft', 'review'], true)) {
            json_out(['ok' => false, 'skip' => true]);
        }
        $data = $in + ['reading_time' => reading_time($in['content']), 'updated_at' => now()];
        if ($data['title'] === '') {
            $data['title'] = 'Sem título';
        }
        if ($post) {
            db_update('posts', $data, 'id = ?', [$id]);
        } else {
            $id = db_insert('posts', $data + [
                'author_id' => (int) $user['id'], 'slug' => unique_slug('posts', slugify($data['title']) ?: 'post'),
                'status' => 'draft', 'created_at' => now(),
            ]);
            audit('post_create', 'post', $id, $data['title'] . ' (autosave)');
        }
        json_out(['ok' => true, 'id' => $id, 'time' => date('H:i')]);
    }

    if ($do === 'delete') {
        if (!$post || !can($user, 'posts.delete', $post)) {
            abort(403);
        }
        db_delete('posts', 'id = ?', [$id]);
        audit('post_delete', 'post', $id, $post['title']);
        cache_flush();
        flash('success', 'Post excluído.');
        redirect(admin_url('posts.php'));
    }

    if ($do === 'restore') {
        $rev = $post ? db_row('SELECT * FROM #_post_revisions WHERE id = ? AND post_id = ?', [(int) post('revision'), $id]) : null;
        if (!$rev) {
            abort(404);
        }
        save_revision($post, (int) $user['id']);
        db_update('posts', [
            'title' => $rev['title'], 'excerpt' => $rev['excerpt'], 'content' => $rev['content'],
            'reading_time' => reading_time($rev['content']), 'updated_at' => now(),
        ], 'id = ?', [$id]);
        audit('post_restore', 'post', $id, 'revisão de ' . fmt_date($rev['created_at'], 'datetime'));
        cache_flush();
        flash('success', 'Revisão restaurada. A versão anterior foi guardada no histórico.');
        redirect(admin_url('post-edit.php', ['id' => $id]));
    }

    /* ----- Salvar ----- */
    $in = post_text_input();
    if ($in['title'] === '') {
        $errors[] = 'Informe o título do post.';
    }
    $status = post('status', 'draft');
    if (!in_array($status, $allowed, true)) {
        $status = $post && in_array($post['status'], $allowed, true) ? $post['status'] : 'draft';
    }
    if (in_array($do, ['publish', 'review'], true)) {
        $status = $do === 'publish' && $canPublish ? 'published' : 'review';
    }

    $when = null;
    $rawDate = post('published_at');
    if ($rawDate !== '') {
        $ts = strtotime(str_replace('T', ' ', $rawDate));
        if ($ts === false) {
            $errors[] = 'Data de publicação inválida.';
        } else {
            $when = date('Y-m-d H:i:s', $ts);
        }
    }
    if ($status === 'scheduled') {
        if (!$when || strtotime($when) <= time()) {
            $errors[] = 'Para agendar, informe uma data e hora futuras.';
        }
    } elseif ($status === 'published') {
        $when = $when ?: (($post['published_at'] ?? null) ?: now());
        if (strtotime($when) > time()) {
            $status = 'scheduled';
        }
    } elseif ($status === 'archived') {
        $when = $when ?: ($post['published_at'] ?? null);
    } else {
        $when = null;
    }

    $slug = slugify(post('slug') !== '' ? post('slug') : $in['title']);
    $categoryId = (int) post('category_id');
    if ($categoryId && !db_val('SELECT COUNT(*) FROM #_categories WHERE id = ?', [$categoryId])) {
        $categoryId = 0;
    }
    $coverId = (int) post('cover_id');
    if ($coverId && !db_val('SELECT COUNT(*) FROM #_media WHERE id = ?', [$coverId])) {
        $coverId = 0;
    }

    $data = $in + [
        'slug'             => unique_slug('posts', $slug !== '' ? $slug : 'post', $id),
        'category_id'      => $categoryId ?: null,
        'cover_id'         => $coverId ?: null,
        'status'           => $status,
        'published_at'     => $when,
        'allow_comments'   => post('allow_comments') === '1' ? 1 : 0,
        'meta_title'       => mb_substr(plain_text(post('meta_title')), 0, 200) ?: null,
        'meta_description' => mb_substr(plain_text(post('meta_description')), 0, 300) ?: null,
        'reading_time'     => reading_time($in['content']),
        'updated_at'       => now(),
    ];
    if ($data['excerpt'] === '') {
        $data['excerpt'] = str_limit(plain_text($in['content']), 180);
    }
    // Destaque na home é decisão editorial: só quem publica pode marcar.
    if ($canPublish) {
        $data['featured'] = post('featured') === '1' ? 1 : 0;
    }

    if (!$errors) {
        $wasPublished = $post && $post['status'] === 'published';
        db_tx(function () use (&$id, $post, $data, $user, $canTag) {
            if ($post) {
                // Revisão registra mudança de título ou de texto; o resumo acompanha, mas sozinho não gera versão.
                if ($post['title'] !== $data['title'] || $post['content'] !== $data['content']) {
                    save_revision($post, (int) $user['id']);
                }
                db_update('posts', $data, 'id = ?', [$id]);
            } else {
                $id = db_insert('posts', $data + ['author_id' => (int) $user['id'], 'created_at' => now()]);
            }
            // Tags: quem não gerencia taxonomias só pode usar as que já existem.
            $tagIds = [];
            foreach (array_slice(array_unique(array_filter(array_map('trim', explode(',', post('tags'))))), 0, 12) as $name) {
                $name = mb_substr(plain_text($name), 0, 60);
                $tagSlug = slugify($name);
                if ($tagSlug === '') {
                    continue;
                }
                $tagId = (int) db_val('SELECT id FROM #_tags WHERE slug = ?', [$tagSlug]);
                if (!$tagId && $canTag) {
                    $tagId = db_insert('tags', ['name' => $name, 'slug' => $tagSlug]);
                }
                if ($tagId) {
                    $tagIds[$tagId] = true;
                }
            }
            db_delete('post_tag', 'post_id = ?', [$id]);
            foreach (array_keys($tagIds) as $tagId) {
                q('INSERT INTO #_post_tag (post_id, tag_id) VALUES (?, ?)', [$id, $tagId]);
            }
        });
        audit($post ? 'post_update' : 'post_create', 'post', $id, $data['title']);
        if ($status === 'published' && !$wasPublished) {
            audit('post_publish', 'post', $id, $data['title']);
        }
        cache_flush();
        $messages = [
            'published' => 'Post publicado.', 'scheduled' => 'Post agendado para ' . fmt_date($when, 'datetime') . '.',
            'review' => 'Post enviado para revisão.', 'archived' => 'Post arquivado.', 'draft' => 'Rascunho salvo.',
        ];
        flash('success', $messages[$status]);
        if (post('after') === 'preview') {
            redirect(url('post', ['slug' => $data['slug']]));
        }
        // Quem não publica perde o acesso de edição quando o texto sai de rascunho/revisão.
        $fresh = db_row('SELECT * FROM #_posts WHERE id = ?', [$id]);
        redirect(can($user, 'posts.edit', $fresh) ? admin_url('post-edit.php', ['id' => $id]) : admin_url('posts.php'));
    }
    $post = array_merge($post ?: ['id' => 0, 'author_id' => (int) $user['id'], 'featured' => 0, 'views' => 0], $data, ['status' => $status]);
    $tagsValue = post('tags');
}

$isNew = !$post || empty($post['id']);
$post = $post ?: [
    'id' => 0, 'title' => '', 'slug' => '', 'excerpt' => '', 'content' => '', 'status' => 'draft', 'category_id' => null, 'cover_id' => null,
    'featured' => 0, 'allow_comments' => 1, 'meta_title' => '', 'meta_description' => '', 'published_at' => null, 'author_id' => (int) $user['id'],
];
$tagsValue = $tagsValue ?? implode(', ', array_column($isNew ? [] : post_tags((int) $post['id']), 'name'));
$allTags = db_col('SELECT name FROM #_tags ORDER BY name');
$categories = db_all('SELECT id, name FROM #_categories ORDER BY sort, name');
$cover = $post['cover_id'] ? db_row('SELECT id, path, variants, alt FROM #_media WHERE id = ?', [(int) $post['cover_id']]) : null;
$revisions = $isNew ? [] : db_all(
    'SELECT r.id, r.created_at, r.title, u.name FROM #_post_revisions r LEFT JOIN #_users u ON u.id = r.user_id WHERE r.post_id = ? ORDER BY r.id DESC LIMIT 10',
    [(int) $post['id']]
);
$dateValue = $post['published_at'] ? date('Y-m-d\TH:i', strtotime($post['published_at'])) : '';
$autosave = in_array($post['status'], ['draft', 'review'], true);

admin_header($isNew ? 'Novo post' : 'Editar post', 'posts', ['back' => [admin_url('posts.php'), 'Todos os posts']]);
?>
<?php if ($errors): ?>
<div class="alert alert--danger" role="alert"><?= icon('alert', 18) ?><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>

<form method="post" class="editor-layout" id="post-form" data-autosave="<?= $autosave ? '1' : '0' ?>" data-draft-key="itb-draft-<?= (int) $post['id'] ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="id" id="post-id" value="<?= (int) $post['id'] ?>">
  <input type="hidden" name="after" id="post-after" value="">

  <div class="editor-main">
    <label class="sr-only" for="title">Título</label>
    <input class="title-input" id="title" name="title" value="<?= e($post['title']) ?>" placeholder="Título do post" maxlength="200" required autocomplete="off">

    <div class="slug-row">
      <label for="slug"><?= icon('link', 15) ?> <span><?= e(base_path()) ?>/index.php?p=post&amp;slug=</span></label>
      <input id="slug" name="slug" value="<?= e($post['slug']) ?>" maxlength="90" data-auto="<?= $isNew ? '1' : '0' ?>" autocomplete="off" spellcheck="false" aria-label="Endereço (slug)">
    </div>

    <div class="editor" data-editor>
      <label class="sr-only" for="content">Conteúdo (HTML)</label>
      <textarea class="textarea editor__source" id="content" name="content" rows="20"><?= e(content_expand_urls($post['content'])) ?></textarea>
    </div>

    <section class="card box">
      <h2 class="box__title">Resumo</h2>
      <label class="sr-only" for="excerpt">Resumo</label>
      <textarea class="textarea" id="excerpt" name="excerpt" rows="3" maxlength="500" placeholder="Uma ou duas frases que aparecem nos cartões e nos resultados de busca."><?= e((string) $post['excerpt']) ?></textarea>
      <p class="hint">Se ficar em branco, é gerado a partir do início do texto.</p>
    </section>

    <section class="card box">
      <h2 class="box__title">SEO</h2>
      <div class="field"><label class="label" for="meta_title">Título para buscadores <small data-counter="meta_title" data-max="60"></small></label>
        <input class="input" id="meta_title" name="meta_title" value="<?= e((string) $post['meta_title']) ?>" maxlength="200" placeholder="Padrão: o título do post"></div>
      <div class="field"><label class="label" for="meta_description">Descrição <small data-counter="meta_description" data-max="160"></small></label>
        <textarea class="textarea" id="meta_description" name="meta_description" rows="2" maxlength="300" placeholder="Padrão: o resumo do post"><?= e((string) $post['meta_description']) ?></textarea></div>
      <div class="serp" aria-label="Prévia no buscador">
        <span class="serp__url"><?= e(site_origin() . base_path()) ?> › post</span>
        <span class="serp__title" id="serp-title"></span>
        <span class="serp__desc" id="serp-desc"></span>
      </div>
    </section>
  </div>

  <aside class="editor-side">
    <section class="card box">
      <h2 class="box__title">Publicação</h2>
      <div class="field"><label class="label" for="status">Status</label>
        <select class="select" id="status" name="status">
          <?php foreach ($allowed as $s): ?><option value="<?= $s ?>"<?= $post['status'] === $s ? ' selected' : '' ?>><?= e(status_label($s)) ?></option><?php endforeach; ?>
        </select>
        <?php if (!$canPublish): ?><p class="hint">Seu papel não publica diretamente: envie para revisão quando terminar.</p><?php endif; ?>
      </div>
      <?php if ($canPublish): ?>
      <div class="field"><label class="label" for="published_at">Data de publicação</label>
        <input class="input" id="published_at" type="datetime-local" name="published_at" value="<?= e($dateValue) ?>">
        <p class="hint">Uma data futura agenda o post automaticamente.</p></div>
      <label class="check"><input type="hidden" name="featured" value="0"><input type="checkbox" name="featured" value="1"<?= (int) $post['featured'] === 1 ? ' checked' : '' ?>><span>Destacar na página inicial</span></label>
      <?php endif; ?>
      <label class="check"><input type="hidden" name="allow_comments" value="0"><input type="checkbox" name="allow_comments" value="1"<?= (int) $post['allow_comments'] === 1 ? ' checked' : '' ?>><span>Permitir comentários</span></label>

      <p class="autosave" id="autosave-status" role="status" aria-live="polite"><?= $autosave ? 'Salvamento automático ativo.' : 'Salvamento automático só em rascunhos.' ?></p>
      <div class="box__actions">
        <button class="btn btn--primary btn--block" type="submit" name="do" value="save"><?= icon('check', 18) ?> Salvar</button>
        <?php if ($canPublish && $post['status'] !== 'published'): ?>
        <button class="btn btn--outline btn--block" type="submit" name="do" value="publish"><?= icon('send', 18) ?> Publicar agora</button>
        <?php elseif (!$canPublish && $post['status'] !== 'review'): ?>
        <button class="btn btn--outline btn--block" type="submit" name="do" value="review"><?= icon('send', 18) ?> Enviar para revisão</button>
        <?php endif; ?>
        <button class="btn btn--ghost btn--block" type="submit" name="do" value="save" data-after="preview"><?= icon('eye', 18) ?> Salvar e pré-visualizar</button>
      </div>
    </section>

    <section class="card box">
      <h2 class="box__title">Organização</h2>
      <div class="field"><label class="label" for="category_id">Categoria</label>
        <select class="select" id="category_id" name="category_id">
          <option value="">Sem categoria</option>
          <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $post['category_id'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label class="label" for="tags">Tags</label>
        <input class="input" id="tags" name="tags" value="<?= e($tagsValue) ?>" list="tags-list" placeholder="Separe por vírgula" autocomplete="off" data-tags>
        <datalist id="tags-list"><?php foreach ($allTags as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
        <p class="hint"><?= $canTag ? 'Tags novas são criadas ao salvar.' : 'Use as tags existentes; novas tags são criadas por editores.' ?></p></div>
    </section>

    <section class="card box">
      <h2 class="box__title">Imagem de capa</h2>
      <div class="cover-field" data-cover>
        <input type="hidden" name="cover_id" value="<?= $cover ? (int) $cover['id'] : '' ?>">
        <div class="cover-field__preview"<?= $cover ? '' : ' hidden' ?>><img src="<?= $cover ? e(media_src($cover['path'], (string) $cover['variants'], 400)) : '' ?>" alt="<?= $cover ? e($cover['alt']) : '' ?>"></div>
        <p class="hint cover-field__empty"<?= $cover ? ' hidden' : '' ?>>Sem capa, o site gera uma arte automática com as cores da categoria.</p>
        <div class="row-actions">
          <button class="btn btn--sm" type="button" data-cover-pick><?= icon('image', 16) ?> Escolher imagem</button>
          <button class="btn btn--sm btn--ghost" type="button" data-cover-clear<?= $cover ? '' : ' hidden' ?>>Remover</button>
        </div>
      </div>
    </section>

    <?php if ($revisions): ?>
    <section class="card box">
      <h2 class="box__title">Revisões</h2>
      <ul class="mini-list mini-list--tight">
        <?php foreach ($revisions as $r): ?>
        <li><span><?= e(fmt_date($r['created_at'], 'datetime')) ?><br><small class="muted"><?= e($r['name'] ?: 'Usuário removido') ?></small></span>
          <button class="btn btn--sm btn--ghost" type="submit" form="restore-<?= (int) $r['id'] ?>">Restaurar</button></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>

    <?php if (!$isNew && can($user, 'posts.delete', $post)): ?>
    <button class="btn btn--ghost btn--block danger-link" type="submit" form="delete-post"><?= icon('trash', 16) ?> Excluir post</button>
    <?php endif; ?>
  </aside>
</form>

<?php foreach ($revisions as $r): ?>
<form method="post" id="restore-<?= (int) $r['id'] ?>" data-confirm="O conteúdo atual será substituído por esta revisão (a versão atual fica guardada no histórico)." data-confirm-ok="Restaurar" data-confirm-danger="0">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="do" value="restore"><input type="hidden" name="revision" value="<?= (int) $r['id'] ?>">
</form>
<?php endforeach; ?>
<?php if (!$isNew): ?>
<form method="post" id="delete-post" data-confirm="Este post será excluído definitivamente, com seus comentários." data-confirm-ok="Excluir post">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="do" value="delete">
</form>
<?php endif; ?>
<?php
admin_footer();
