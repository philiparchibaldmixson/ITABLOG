<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

$post = post_by_slug(get('slug'));
if (!$post) {
    site_not_found();
}
$user = current_user();
$isPublic = post_is_public($post);
// Conteúdo não publicado só aparece (como prévia) para quem pode editá-lo.
if (!$isPublic && !can($user, 'posts.edit', $post)) {
    site_not_found();
}
if ($isPublic) {
    register_view((int) $post['id']);
}

[$content, $toc] = build_toc(content_expand_urls($post['content']));
$tags = post_tags((int) $post['id']);
$related = $isPublic ? related_posts($post, array_column($tags, 'id'), 3) : [];
$prev = $isPublic ? adjacent_post($post, false) : null;
$next = $isPublic ? adjacent_post($post, true) : null;
$comments = comments_tree((int) $post['id']);
$commentsOpen = comments_open($post) && $isPublic;
$isFav = $user && db_val('SELECT COUNT(*) FROM #_favorites WHERE user_id = ? AND post_id = ?', [(int) $user['id'], (int) $post['id']]);

$permalink = post_url($post, true);
$shareUrl = rawurlencode($permalink);
$shareText = rawurlencode($post['title']);
$social = user_social($post);
$oldComment = (string) ($_SESSION['old_comment'] ?? '');
unset($_SESSION['old_comment']);

site_header([
    'title' => $post['meta_title'] ?: $post['title'],
    'description' => $post['meta_description'] ?: ($post['excerpt'] ?: str_limit(plain_text($post['content']), 160)),
    'canonical' => $permalink,
    'image' => og_image_for($post),
    'type' => 'article',
    'noindex' => !$isPublic,
    'progress' => true,
    'body_class' => 'is-post',
    'jsonld' => [
        '@context' => 'https://schema.org', '@type' => 'BlogPosting',
        'headline' => str_limit($post['title'], 110), 'description' => (string) $post['excerpt'], 'image' => [og_image_for($post)],
        'datePublished' => date('c', strtotime((string) ($post['published_at'] ?: $post['created_at']))),
        'dateModified' => date('c', strtotime((string) $post['updated_at'])),
        'inLanguage' => 'pt-BR', 'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $permalink],
        'author' => ['@type' => 'Person', 'name' => $post['author_name'], 'url' => abs_url('autor', ['slug' => $post['author_slug']])],
        'publisher' => ['@type' => 'Organization', 'name' => site_name(), 'logo' => ['@type' => 'ImageObject', 'url' => site_origin() . img_url('icon-512.png')]],
    ],
]);

function render_comment(array $c, bool $canReply): string
{
    $name = $c['user_name'] ?: $c['author_name'];
    $staff = in_array($c['user_role'], ['admin', 'editor', 'author'], true);
    $h = '<article class="comment" id="comentario-' . (int) $c['id'] . '">'
        . avatar_html(['name' => $name, 'avatar' => $c['user_avatar']], 40)
        . '<div class="comment__body"><header class="comment__head"><strong>' . e($name) . '</strong>'
        . ($staff ? '<span class="badge badge--brand">Equipe</span>' : '')
        . '<time datetime="' . e(date('c', strtotime($c['created_at']))) . '">' . e(time_ago($c['created_at'])) . '</time></header>'
        . '<p>' . nl2br(e($c['content'])) . '</p>';
    if ($canReply) {
        $h .= '<button class="comment__reply" type="button" data-reply="' . (int) $c['id'] . '" data-reply-name="' . e($name) . '">' . icon('reply', 15) . ' Responder</button>';
    }
    return $h . '</div></article>';
}
?>
<?php if (!$isPublic): ?>
<div class="preview-bar" role="status"><?= icon('eye', 18) ?> Pré-visualização — este artigo está como <strong><?= e(mb_strtolower(status_label($post['status']))) ?></strong> e não é visível ao público.
  <a href="<?= e(admin_url('post-edit.php', ['id' => $post['id']])) ?>">Voltar à edição</a></div>
<?php endif; ?>

<article class="article">
  <header class="article__header container container--narrow">
    <nav class="breadcrumbs" aria-label="Você está em">
      <ol>
        <li><a href="<?= e(url()) ?>">Início</a></li>
        <?php if ($post['category_slug']): ?><li><a href="<?= e(url('categoria', ['slug' => $post['category_slug']])) ?>"><?= e($post['category_name']) ?></a></li><?php endif; ?>
        <li aria-current="page"><?= e(str_limit($post['title'], 48)) ?></li>
      </ol>
    </nav>
    <?= cat_chip($post) ?>
    <h1 class="article__title"><?= e($post['title']) ?></h1>
    <?php if ($post['excerpt']): ?><p class="article__lead"><?= e($post['excerpt']) ?></p><?php endif; ?>
    <div class="article__meta">
      <?= avatar_html($post, 44) ?>
      <div>
        <a class="article__author" href="<?= e(url('autor', ['slug' => $post['author_slug']])) ?>"><?= e($post['author_name']) ?></a>
        <div class="article__info">
          <time datetime="<?= e(date('c', strtotime((string) ($post['published_at'] ?: $post['created_at'])))) ?>"><?= e(fmt_date($post['published_at'] ?: $post['created_at'])) ?></time>
          <span aria-hidden="true">·</span><span><?= icon('clock', 14) ?> <?= (int) $post['reading_time'] ?> min de leitura</span>
          <span aria-hidden="true">·</span><span><?= icon('eye', 14) ?> <?= number_format((int) $post['views'], 0, ',', '.') ?></span>
        </div>
      </div>
    </div>
  </header>

  <div class="container article__cover"><?= cover_html($post, '(min-width: 1140px) 1100px, 100vw', true, 1600) ?></div>

  <div class="container article__layout">
    <aside class="article__aside">
      <?php if (count($toc) >= 2): ?>
      <details class="toc" open>
        <summary>Neste artigo</summary>
        <nav aria-label="Índice do artigo">
          <ol>
            <?php foreach ($toc as $t): ?><li class="toc__l<?= $t['level'] ?>"><a href="#<?= e($t['id']) ?>"><?= e($t['text']) ?></a></li><?php endforeach; ?>
          </ol>
        </nav>
      </details>
      <?php endif; ?>
      <div class="share" aria-label="Compartilhar">
        <span class="share__label">Compartilhar</span>
        <div class="share__buttons">
          <a class="icon-btn icon-btn--soft" href="https://wa.me/?text=<?= $shareText ?>%20<?= $shareUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="Compartilhar no WhatsApp"><?= icon('whatsapp', 18) ?></a>
          <a class="icon-btn icon-btn--soft" href="https://twitter.com/intent/tweet?text=<?= $shareText ?>&amp;url=<?= $shareUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="Compartilhar no X"><?= icon('x-brand', 18) ?></a>
          <a class="icon-btn icon-btn--soft" href="https://www.linkedin.com/sharing/share-offsite/?url=<?= $shareUrl ?>" target="_blank" rel="noopener noreferrer" aria-label="Compartilhar no LinkedIn"><?= icon('linkedin', 18) ?></a>
          <button class="icon-btn icon-btn--soft" type="button" data-copy="<?= e($permalink) ?>" aria-label="Copiar link"><?= icon('link', 18) ?></button>
        </div>
        <?php if ($isPublic): ?>
        <form class="fav-form" method="post" action="<?= e(url()) ?>" data-fav>
          <?= csrf_field() ?><input type="hidden" name="_action" value="favorite"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="_back" value="<?= e(url('post', ['slug' => $post['slug']])) ?>">
          <button class="btn btn--outline btn--sm fav-btn<?= $isFav ? ' is-active' : '' ?>" type="submit" aria-pressed="<?= $isFav ? 'true' : 'false' ?>"><?= icon('heart', 16) ?><span><?= $isFav ? 'Favoritado' : 'Favoritar' ?></span></button>
        </form>
        <?php endif; ?>
      </div>
    </aside>

    <div class="article__main">
      <div class="prose"><?= $content ?></div>

      <?php if ($tags): ?>
      <div class="tag-cloud article__tags" aria-label="Assuntos">
        <?php foreach ($tags as $t): ?><a class="tag" href="<?= e(url('tag', ['slug' => $t['slug']])) ?>">#<?= e($t['name']) ?></a><?php endforeach; ?>
      </div>
      <?php endif; ?>

      <section class="author-box" aria-label="Sobre o autor">
        <?= avatar_html($post, 72) ?>
        <div>
          <p class="author-box__label">Escrito por</p>
          <h2 class="author-box__name"><a href="<?= e(url('autor', ['slug' => $post['author_slug']])) ?>"><?= e($post['author_name']) ?></a></h2>
          <?php if ($post['author_bio']): ?><p><?= e($post['author_bio']) ?></p><?php endif; ?>
          <ul class="social social--inline">
            <?php if ($post['author_website']): ?><li><a href="<?= e($post['author_website']) ?>" target="_blank" rel="noopener noreferrer" aria-label="Site do autor"><?= icon('globe', 18) ?></a></li><?php endif; ?>
            <?php foreach (['instagram' => 'instagram', 'x' => 'x-brand', 'linkedin' => 'linkedin'] as $k => $ico): if (!empty($social[$k])): ?>
            <li><a href="<?= e($social[$k]) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e(social_fields()[$k]) ?>"><?= icon($ico, 18) ?></a></li>
            <?php endif; endforeach; ?>
          </ul>
        </div>
      </section>

      <?php if ($prev || $next): ?>
      <nav class="post-nav" aria-label="Outros artigos">
        <?php if ($prev): ?><a class="post-nav__item" rel="prev" href="<?= e(post_url($prev)) ?>"><span><?= icon('arrow-left', 16) ?> Anterior</span><strong><?= e($prev['title']) ?></strong></a><?php else: ?><span></span><?php endif; ?>
        <?php if ($next): ?><a class="post-nav__item post-nav__item--next" rel="next" href="<?= e(post_url($next)) ?>"><span>Próximo <?= icon('arrow-right', 16) ?></span><strong><?= e($next['title']) ?></strong></a><?php endif; ?>
      </nav>
      <?php endif; ?>

      <?php if ($isPublic && (setting_on('comments_enabled') || $comments['total'] > 0)): ?>
      <section class="comments" id="comentarios" aria-labelledby="comments-title">
        <h2 class="comments__title" id="comments-title"><?= icon('message', 22) ?> Comentários <span class="count"><?= (int) $comments['total'] ?></span></h2>

        <?php foreach ($comments['items'] as $c): ?>
        <div class="comment-thread">
          <?= render_comment($c, $commentsOpen) ?>
          <?php if ($c['replies']): ?><div class="comment-replies"><?php foreach ($c['replies'] as $r) { echo render_comment($r, false); } ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if (!$comments['items']): ?><p class="muted">Ainda não há comentários. Que tal começar a conversa?</p><?php endif; ?>

        <?php if (!$commentsOpen): ?>
        <p class="alert alert--info"><?= icon('lock', 18) ?><span>Os comentários estão fechados neste artigo.</span></p>
        <?php elseif (!$user && !setting_on('comments_guest')): ?>
        <p class="alert alert--info"><?= icon('user', 18) ?><span><a href="<?= e(url('entrar', ['next' => url('post', ['slug' => $post['slug']])])) ?>">Entre na sua conta</a> para comentar.</span></p>
        <?php else: ?>
        <form class="comment-form" id="comment-form" method="post" action="<?= e(url()) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="_action" value="comment"><input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>"><input type="hidden" name="parent_id" value="" id="comment-parent">
          <div class="hp" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
          <h3 class="comment-form__title" id="comment-form-title">Deixe um comentário</h3>
          <p class="comment-form__replying" id="comment-replying" hidden>Respondendo a <strong></strong> <button type="button" class="link-btn" data-reply-cancel>Cancelar</button></p>
          <?php if ($user): ?>
          <p class="hint">Comentando como <strong><?= e($user['name']) ?></strong>.</p>
          <?php else: ?>
          <div class="field-row">
            <div class="field"><label class="label" for="c-name">Nome</label><input class="input" id="c-name" name="name" maxlength="100" autocomplete="name" required></div>
            <div class="field"><label class="label" for="c-email">E-mail <small>(não será publicado)</small></label><input class="input" id="c-email" type="email" name="email" maxlength="190" autocomplete="email" required></div>
          </div>
          <?php endif; ?>
          <div class="field"><label class="label" for="c-content">Comentário</label><textarea class="textarea" id="c-content" name="content" rows="5" minlength="3" maxlength="2000" required><?= e($oldComment) ?></textarea></div>
          <div class="comment-form__foot">
            <button class="btn btn--primary" type="submit">Enviar comentário</button>
            <?php if (setting_on('comments_moderation')): ?><span class="hint">Comentários passam por moderação antes de aparecer.</span><?php endif; ?>
          </div>
        </form>
        <?php endif; ?>
      </section>
      <?php endif; ?>
    </div>
  </div>
</article>

<?php if ($related): ?>
<section class="container section related" aria-labelledby="related-title">
  <h2 class="section__title" id="related-title">Continue lendo</h2>
  <div class="post-grid post-grid--3">
    <?php foreach ($related as $p) { echo post_card($p); } ?>
  </div>
</section>
<?php endif; ?>
<?php
site_footer();
