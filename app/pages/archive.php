<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

$type = get('p');
$slug = get('slug');
$perPage = max(1, min(30, (int) setting('posts_per_page', '8')));
$pageNum = max(1, (int) get('pg', '1'));
$filters = [];
$params = [];
$hero = '';
$meta = [];

if ($type === 'categoria') {
    $cat = db_row('SELECT * FROM #_categories WHERE slug = ?', [$slug]);
    if (!$cat) {
        site_not_found();
    }
    $filters['category_id'] = (int) $cat['id'];
    $params = ['slug' => $cat['slug']];
    $meta = ['title' => $cat['name'], 'description' => $cat['description'] ?: 'Artigos da categoria ' . $cat['name'] . '.'];
    $hero = page_hero('Categoria', $cat['name'], (string) $cat['description']);
} elseif ($type === 'tag') {
    $tag = db_row('SELECT * FROM #_tags WHERE slug = ?', [$slug]);
    if (!$tag) {
        site_not_found();
    }
    $filters['tag_id'] = (int) $tag['id'];
    $params = ['slug' => $tag['slug']];
    $meta = ['title' => '#' . $tag['name'], 'description' => 'Artigos sobre ' . $tag['name'] . '.'];
    $hero = page_hero('Assunto', '#' . $tag['name']);
} elseif ($type === 'autor') {
    $author = db_row("SELECT id, name, slug, bio, avatar, website, social, role FROM #_users WHERE slug = ? AND status = 'active' AND role <> 'reader'", [$slug]);
    if (!$author) {
        site_not_found();
    }
    $filters['author_id'] = (int) $author['id'];
    $params = ['slug' => $author['slug']];
    $meta = ['title' => $author['name'], 'description' => $author['bio'] ?: 'Artigos de ' . $author['name'] . '.'];
    $links = '';
    $social = user_social($author);
    if ($author['website']) {
        $links .= '<li><a href="' . e($author['website']) . '" target="_blank" rel="noopener noreferrer" aria-label="Site">' . icon('globe', 18) . '</a></li>';
    }
    foreach (['instagram' => 'instagram', 'x' => 'x-brand', 'linkedin' => 'linkedin'] as $k => $ico) {
        if (!empty($social[$k])) {
            $links .= '<li><a href="' . e($social[$k]) . '" target="_blank" rel="noopener noreferrer" aria-label="' . e(social_fields()[$k]) . '">' . icon($ico, 18) . '</a></li>';
        }
    }
    $hero = '<header class="page-hero page-hero--author"><div class="container">' . avatar_html($author, 96)
        . '<p class="kicker">' . e(role_label($author['role'])) . '</p><h1 class="page-hero__title">' . e($author['name']) . '</h1>'
        . ($author['bio'] ? '<p class="page-hero__desc">' . e($author['bio']) . '</p>' : '')
        . ($links !== '' ? '<ul class="social social--inline">' . $links . '</ul>' : '') . '</div></header>';
} else {
    $term = mb_substr(get('q'), 0, 80);
    $filters['q'] = $term;
    $params = ['q' => $term];
    $meta = ['title' => $term !== '' ? 'Busca: ' . $term : 'Busca', 'noindex' => true];

    if (get('json') === '1') {
        $out = [];
        if (mb_strlen($term) >= 2 && !rate_limited('search', 60, 60)) {
            foreach (posts_find($filters, 6) as $p) {
                $out[] = ['title' => $p['title'], 'url' => post_url($p), 'category' => (string) $p['category_name'], 'date' => fmt_date($p['published_at'], 'short')];
            }
        }
        json_out(['ok' => true, 'results' => $out]);
    }
    $form = '<form class="search-inline" action="' . e(base_path() . '/index.php') . '" method="get" role="search"><input type="hidden" name="p" value="busca">'
        . '<label class="sr-only" for="q-inline">Buscar</label><input class="input" id="q-inline" type="search" name="q" value="' . e($term) . '" placeholder="Buscar artigos…" maxlength="80" required>'
        . '<button class="btn btn--primary" type="submit">' . icon('search', 18) . ' Buscar</button></form>';
    $hero = page_hero('Busca', $term !== '' ? 'Resultados para “' . $term . '”' : 'O que você procura?', '', $form);
}

$total = ($type === 'busca' && $filters['q'] === '') ? 0 : posts_count($filters);
$pg = paginate($total, $perPage, $pageNum);
$posts = $total > 0 ? posts_find($filters, $perPage, $pg['offset']) : [];

$meta['canonical'] = abs_url($type, $params + ($pg['page'] > 1 ? ['pg' => $pg['page']] : []));
if ($pg['page'] > 1) {
    $meta['title'] .= ' — página ' . $pg['page'];
}
site_header($meta);
echo $hero;
?>
<section class="container section">
  <?php if ($posts): ?>
  <p class="result-count"><?= $total ?> <?= $total === 1 ? 'artigo' : 'artigos' ?></p>
  <div class="post-grid post-grid--3">
    <?php foreach ($posts as $p) { echo post_card($p, 'h2'); } ?>
  </div>
  <?= pagination_html($pg, function ($n) use ($type, $params) { return url($type, $params + ($n > 1 ? ['pg' => $n] : [])); }) ?>
  <?php elseif ($type === 'busca' && $filters['q'] === ''): ?>
  <?= empty_state('Digite um termo para buscar', 'Procure por título, assunto ou trecho de um artigo.') ?>
  <?php elseif ($type === 'busca'): ?>
  <?= empty_state('Nada encontrado', 'Não encontramos artigos para essa busca. Tente outras palavras.', 'Ver todos os artigos', url()) ?>
  <?php else: ?>
  <?= empty_state('Nenhum artigo por aqui ainda', 'Volte em breve: novos textos estão a caminho.', 'Voltar ao início', url()) ?>
  <?php endif; ?>
</section>
<?php
site_footer();
