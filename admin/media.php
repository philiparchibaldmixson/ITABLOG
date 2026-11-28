<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('media.view');
$canUpload = can($user, 'media.upload');

if (is_post()) {
    $do = post('do');
    if ($do === 'upload') {
        if (!$canUpload) {
            is_ajax() ? json_out(['ok' => false, 'error' => 'Seu papel não permite enviar imagens.'], 403) : abort(403);
        }
        $res = isset($_FILES['file']) ? media_store_upload($_FILES['file'], (int) $user['id']) : ['error' => 'Nenhum arquivo foi enviado.'];
        if (isset($res['error'])) {
            if (is_ajax()) {
                json_out(['ok' => false, 'error' => $res['error']], 422);
            }
            flash('danger', $res['error']);
        } else {
            audit('media_upload', 'media', (int) $res['media']['id'], $res['media']['title']);
            if (is_ajax()) {
                json_out(['ok' => true, 'item' => media_json($res['media'])]);
            }
            flash('success', 'Imagem enviada.');
        }
        redirect(self_url(['pg' => null]));
    }

    $media = db_row('SELECT * FROM #_media WHERE id = ?', [(int) post('id')]);
    if (!$media) {
        abort(404);
    }
    // Editar e excluir: só o dono do arquivo ou quem gerencia toda a biblioteca.
    if (!can($user, 'media.delete', $media)) {
        abort(403);
    }
    if ($do === 'update') {
        db_update('media', ['alt' => mb_substr(plain_text(post('alt')), 0, 255), 'title' => mb_substr(plain_text(post('title')), 0, 190) ?: 'imagem'], 'id = ?', [(int) $media['id']]);
        audit('media_update', 'media', (int) $media['id']);
        cache_flush();
        flash('success', 'Imagem atualizada.');
    } elseif ($do === 'delete') {
        media_delete($media);
        audit('media_delete', 'media', (int) $media['id'], $media['title']);
        cache_flush();
        flash('success', 'Imagem excluída.');
    }
    redirect(self_url());
}

function media_json(array $m): array
{
    return [
        'id' => (int) $m['id'], 'title' => $m['title'], 'alt' => $m['alt'], 'width' => (int) $m['width'], 'height' => (int) $m['height'],
        'thumb' => media_src($m['path'], (string) $m['variants'], 400), 'src' => media_src($m['path'], (string) $m['variants'], 800), 'full' => upload_url($m['path']),
    ];
}

$state = list_state(['date'], 'date');
$where = $state['q'] !== '' ? ' WHERE (m.title LIKE ? OR m.alt LIKE ?)' : '';
$params = $state['q'] !== '' ? [like_escape($state['q']), like_escape($state['q'])] : [];
$pg = paginate((int) db_val('SELECT COUNT(*) FROM #_media m' . $where, $params), 24, $state['page']);
$rows = db_all(
    'SELECT m.*, u.name AS uploader FROM #_media m LEFT JOIN #_users u ON u.id = m.user_id' . $where . ' ORDER BY m.id DESC LIMIT ? OFFSET ?',
    array_merge($params, [$pg['per'], $pg['offset']])
);

if (get('json') === '1') {
    json_out(['ok' => true, 'items' => array_map('media_json', $rows), 'page' => $pg['page'], 'pages' => $pg['pages'], 'canUpload' => $canUpload]);
}

admin_header('Mídia', 'media', ['subtitle' => 'Imagens enviadas para posts, páginas e capas. Formatos: JPG, PNG, WebP e GIF (até ' . (int) (media_max_bytes() / 1048576) . ' MB).']);
?>
<?php if ($canUpload): ?>
<form class="dropzone" method="post" enctype="multipart/form-data" data-dropzone>
  <?= csrf_field() ?><input type="hidden" name="do" value="upload">
  <?= icon('upload', 28) ?>
  <p class="dropzone__title">Arraste imagens para cá</p>
  <p class="dropzone__hint">ou</p>
  <label class="btn btn--primary" for="file">Escolher arquivos</label>
  <input class="sr-only" id="file" type="file" name="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
  <noscript><button class="btn" type="submit">Enviar</button></noscript>
  <ul class="dropzone__list" aria-live="polite"></ul>
</form>
<?php else: ?>
<div class="alert alert--info"><?= icon('info', 18) ?><div>Seu papel permite usar as imagens da biblioteca, mas não enviar novas. Peça a um editor ou autor para enviar o que você precisa.</div></div>
<?php endif; ?>

<?= search_toolbar($state, 'Buscar por título ou texto alternativo…') ?>

<?php if ($rows): ?>
<div class="media-grid">
  <?php foreach ($rows as $m):
      $manage = can($user, 'media.delete', $m); ?>
  <article class="media-card card">
    <a class="media-card__thumb" href="<?= e(upload_url($m['path'])) ?>" target="_blank" rel="noopener" aria-label="Abrir <?= e($m['title']) ?> em tamanho real">
      <img src="<?= e(media_src($m['path'], (string) $m['variants'], 400)) ?>" alt="<?= e($m['alt']) ?>" loading="lazy" decoding="async" width="<?= (int) $m['width'] ?>" height="<?= (int) $m['height'] ?>">
    </a>
    <div class="media-card__body">
      <strong class="media-card__title" title="<?= e($m['title']) ?>"><?= e($m['title']) ?></strong>
      <small class="muted"><?= (int) $m['width'] ?>×<?= (int) $m['height'] ?> · <?= e(fmt_bytes((int) $m['size'])) ?><?= $m['uploader'] ? ' · ' . e($m['uploader']) : '' ?></small>
      <?php if ($m['alt'] === ''): ?><small class="media-card__warn"><?= icon('alert', 13) ?> Sem texto alternativo</small><?php endif; ?>
      <div class="row-actions">
        <button class="icon-btn icon-btn--sm" type="button" data-copy-url="<?= e(site_origin() . upload_url($m['path'])) ?>" aria-label="Copiar endereço" title="Copiar endereço"><?= icon('copy', 18) ?></button>
        <?php if ($manage): ?>
        <?= post_button('delete', (int) $m['id'], 'Excluir', 'trash', ['confirm' => 'A imagem será excluída do servidor. Posts que a utilizam ficarão sem ela.', 'ok' => 'Excluir imagem']) ?>
        <?php endif; ?>
      </div>
      <?php if ($manage): ?>
      <details class="media-card__edit">
        <summary>Editar descrição</summary>
        <form method="post">
          <?= csrf_field() ?><input type="hidden" name="do" value="update"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
          <label class="label" for="alt-<?= (int) $m['id'] ?>">Texto alternativo</label>
          <input class="input" id="alt-<?= (int) $m['id'] ?>" name="alt" value="<?= e($m['alt']) ?>" maxlength="255" placeholder="Descreva a imagem">
          <label class="label" for="title-<?= (int) $m['id'] ?>">Título</label>
          <input class="input" id="title-<?= (int) $m['id'] ?>" name="title" value="<?= e($m['title']) ?>" maxlength="190">
          <button class="btn btn--sm btn--primary" type="submit">Salvar</button>
        </form>
      </details>
      <?php endif; ?>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhuma imagem', $state['q'] !== '' ? 'Nada encontrado para essa busca.' : 'As imagens enviadas aparecem aqui.') ?>
<?php endif; ?>
<?php
admin_footer();
