<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

$perPage = max(1, min(30, (int) setting('posts_per_page', '8')));
$pageNum = max(1, (int) get('pg', '1'));

$featured = posts_find(['featured' => 1], 1)[0] ?? (posts_find([], 1)[0] ?? null);
$filters = $featured ? ['exclude' => [(int) $featured['id']]] : [];
$pg = paginate(posts_count($filters), $perPage, $pageNum);
$posts = posts_find($filters, $perPage, $pg['offset']);
$popular = popular_posts(5);
$categories = categories_with_counts();
$tags = tag_cloud(14);

site_header([
    'canonical' => $pg['page'] > 1 ? abs_url('home', ['pg' => $pg['page']]) : abs_url(),
    'title' => $pg['page'] > 1 ? 'Artigos — página ' . $pg['page'] : '',
    'jsonld' => [
        '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => site_name(), 'url' => abs_url(),
        'description' => setting('description'), 'inLanguage' => 'pt-BR',
        'potentialAction' => ['@type' => 'SearchAction', 'target' => site_origin() . base_path() . '/index.php?p=busca&q={search_term_string}', 'query-input' => 'required name=search_term_string'],
    ],
]);
?>
<h1 class="sr-only"><?= e(site_name()) ?> — <?= e(setting('tagline')) ?></h1>

<?php if (!$featured): ?>
<section class="container section">
  <?= empty_state('Ainda não há artigos publicados', 'Assim que o primeiro texto for publicado, ele aparecerá aqui.') ?>
</section>
<?php else: ?>

<?php if ($pg['page'] === 1): ?>
<section class="container hero" aria-label="Artigo em destaque">
  <article class="hero-card">
    <a class="hero-card__media" href="<?= e(post_url($featured)) ?>" tabindex="-1" aria-hidden="true"><?= cover_html($featured, '(min-width: 900px) 620px, 100vw', true, 1200) ?></a>
    <div class="hero-card__body">
      <div class="hero-card__top"><span class="kicker"><?= icon('star', 14) ?> Em destaque</span><?= cat_chip($featured) ?></div>
      <h2 class="hero-card__title"><a href="<?= e(post_url($featured)) ?>"><?= e($featured['title']) ?></a></h2>
      <p class="hero-card__excerpt"><?= e((string) $featured['excerpt']) ?></p>
      <?= post_meta_html($featured) ?>
      <a class="btn btn--primary" href="<?= e(post_url($featured)) ?>">Ler artigo <?= icon('arrow-right', 18) ?></a>
    </div>
  </article>
</section>
<?php endif; ?>

<div class="container layout-sidebar section">
  <section aria-labelledby="ultimos">
    <div class="section__head">
      <h2 class="section__title" id="ultimos"><?= $pg['page'] > 1 ? 'Artigos — página ' . $pg['page'] : 'Últimos artigos' ?></h2>
      <a class="section__link" href="<?= e(base_path() . '/feed.php') ?>"><?= icon('rss', 16) ?> RSS</a>
    </div>
    <?php if ($posts): ?>
    <div class="post-grid">
      <?php foreach ($posts as $p) { echo post_card($p); } ?>
    </div>
    <?= pagination_html($pg, function ($n) { return $n > 1 ? url('home', ['pg' => $n]) : url(); }) ?>
    <?php else: ?>
    <p class="muted">Novos artigos em breve.</p>
    <?php endif; ?>
  </section>

  <aside class="sidebar" aria-label="Destaques do blog">
    <?php if ($popular): ?>
    <section class="widget" aria-labelledby="w-popular">
      <h2 class="widget__title" id="w-popular">Mais lidos</h2>
      <ol class="rank-list">
        <?php foreach ($popular as $i => $p): ?>
        <li><span class="rank-list__num" aria-hidden="true"><?= $i + 1 ?></span>
          <div><a class="rank-list__title" href="<?= e(post_url($p)) ?>"><?= e($p['title']) ?></a>
          <span class="rank-list__meta"><?= e((string) $p['category_name']) ?> · <?= (int) $p['reading_time'] ?> min</span></div></li>
        <?php endforeach; ?>
      </ol>
    </section>
    <?php endif; ?>

    <section class="widget" aria-labelledby="w-cats">
      <h2 class="widget__title" id="w-cats">Categorias</h2>
      <ul class="cat-list">
        <?php foreach ($categories as $c): if ((int) $c['total'] > 0): ?>
        <li><a href="<?= e(url('categoria', ['slug' => $c['slug']])) ?>" style="<?= cat_style($c['color']) ?>"><span class="cat-list__dot" aria-hidden="true"></span><?= e($c['name']) ?><span class="cat-list__count"><?= (int) $c['total'] ?></span></a></li>
        <?php endif; endforeach; ?>
      </ul>
    </section>

    <?php if ($tags): ?>
    <section class="widget" aria-labelledby="w-tags">
      <h2 class="widget__title" id="w-tags">Assuntos</h2>
      <div class="tag-cloud">
        <?php foreach ($tags as $t): ?><a class="tag" href="<?= e(url('tag', ['slug' => $t['slug']])) ?>">#<?= e($t['name']) ?></a><?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>
  </aside>
</div>

<section class="cta-band" aria-labelledby="cta-title">
  <div class="container cta-band__inner">
    <div>
      <p class="kicker kicker--light">Newsletter</p>
      <h2 class="cta-band__title" id="cta-title">Receba os melhores textos por e-mail</h2>
      <p class="cta-band__text">Um resumo dos artigos novos, sem spam. Cancele quando quiser.</p>
    </div>
    <?= newsletter_form('cta') ?>
  </div>
</section>
<?php endif; ?>
<?php
site_footer();
