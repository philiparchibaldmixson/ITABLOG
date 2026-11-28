<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

/* ---------- Posts ---------- */

function post_select(string $extra = ''): string
{
    return 'SELECT p.id, p.title, p.slug, p.excerpt, p.status, p.featured, p.views, p.reading_time, p.published_at,
            p.author_id, p.category_id, p.allow_comments, p.created_at, p.updated_at' . $extra . ',
            u.name AS author_name, u.slug AS author_slug, u.avatar AS author_avatar,
            c.name AS category_name, c.slug AS category_slug, c.color AS category_color,
            m.path AS cover_path, m.variants AS cover_variants, m.width AS cover_width, m.height AS cover_height, m.alt AS cover_alt
        FROM #_posts p
        JOIN #_users u ON u.id = p.author_id
        LEFT JOIN #_categories c ON c.id = p.category_id
        LEFT JOIN #_media m ON m.id = p.cover_id';
}

/** Monta o WHERE a partir dos filtros. Por padrão só enxerga o que está publicado. */
function posts_where(array $f, array &$params): string
{
    $w = [];
    if ($f['public'] ?? true) {
        $w[] = "p.status = 'published' AND p.published_at <= ?";
        $params[] = now();
    }
    if (!empty($f['status'])) {
        $w[] = 'p.status = ?';
        $params[] = $f['status'];
    }
    foreach (['category_id', 'author_id'] as $col) {
        if (!empty($f[$col])) {
            $w[] = 'p.' . $col . ' = ?';
            $params[] = (int) $f[$col];
        }
    }
    if (!empty($f['tag_id'])) {
        $w[] = 'EXISTS (SELECT 1 FROM #_post_tag pt WHERE pt.post_id = p.id AND pt.tag_id = ?)';
        $params[] = (int) $f['tag_id'];
    }
    if (!empty($f['featured'])) {
        $w[] = 'p.featured = 1';
    }
    if (!empty($f['exclude'])) {
        $ids = array_map('intval', (array) $f['exclude']);
        $w[] = 'p.id NOT IN (' . db_in($ids) . ')';
        $params = array_merge($params, $ids);
    }
    if (!empty($f['favorite_of'])) {
        $w[] = 'EXISTS (SELECT 1 FROM #_favorites fv WHERE fv.post_id = p.id AND fv.user_id = ?)';
        $params[] = (int) $f['favorite_of'];
    }
    $term = trim((string) ($f['q'] ?? ''));
    if ($term !== '') {
        foreach (array_slice(preg_split('/\s+/u', $term) ?: [], 0, 5) as $word) {
            $like = like_escape($word);
            $w[] = '(p.title LIKE ? OR p.excerpt LIKE ? OR p.content LIKE ?)';
            array_push($params, $like, $like, $like);
        }
    }
    return $w ? ' WHERE ' . implode(' AND ', $w) : '';
}

function posts_find(array $f = [], int $limit = 10, int $offset = 0): array
{
    $params = [];
    $where = posts_where($f, $params);
    $order = 'p.published_at DESC, p.id DESC';
    $term = trim((string) ($f['q'] ?? ''));
    if ($term !== '') {
        // Título primeiro; FULLTEXT (quando existe) ordena o restante por relevância.
        $order = '(p.title LIKE ?) DESC, ';
        $params[] = like_escape($term);
        if (setting_on('fulltext') && mb_strlen($term) >= 3) {
            $order .= 'MATCH(p.title, p.excerpt, p.content) AGAINST (?) DESC, ';
            $params[] = $term;
        }
        $order .= 'p.published_at DESC';
    } elseif (!empty($f['order'])) {
        $allowed = [
            'title' => 'p.title', 'views' => 'p.views', 'date' => 'COALESCE(p.published_at, p.updated_at)',
            'updated' => 'p.updated_at', 'status' => 'p.status', 'author' => 'u.name',
        ];
        $col = $allowed[$f['order']] ?? 'p.updated_at';
        $order = $col . ' ' . (($f['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC') . ', p.id DESC';
    }
    $params[] = max(1, $limit);
    $params[] = max(0, $offset);
    return db_all(post_select() . $where . ' ORDER BY ' . $order . ' LIMIT ? OFFSET ?', $params);
}

function posts_count(array $f = []): int
{
    $params = [];
    $where = posts_where($f, $params);
    return (int) db_val('SELECT COUNT(*) FROM #_posts p' . $where, $params);
}

function post_by_slug(string $slug): ?array
{
    return db_row(
        post_select(', p.content, p.meta_title, p.meta_description, p.cover_id, u.bio AS author_bio, u.website AS author_website, u.social AS author_social')
        . ' WHERE p.slug = ? LIMIT 1',
        [$slug]
    );
}

function post_is_public(array $post): bool
{
    return $post['status'] === 'published' && $post['published_at'] !== null && strtotime($post['published_at']) <= time();
}

function post_tags(int $postId): array
{
    return db_all('SELECT t.id, t.name, t.slug FROM #_tags t JOIN #_post_tag pt ON pt.tag_id = t.id WHERE pt.post_id = ? ORDER BY t.name', [$postId]);
}

function popular_posts(int $limit = 5): array
{
    return cache_remember('popular_' . $limit, 600, function () use ($limit) {
        return db_all(
            post_select() . " LEFT JOIN (SELECT post_id, SUM(views) AS recent FROM #_post_views WHERE day >= ? GROUP BY post_id) pv ON pv.post_id = p.id
             WHERE p.status = 'published' AND p.published_at <= ?
             ORDER BY COALESCE(pv.recent, 0) DESC, p.views DESC, p.published_at DESC LIMIT ?",
            [date('Y-m-d', strtotime('-30 days')), now(), $limit]
        );
    });
}

function related_posts(array $post, array $tagIds, int $limit = 3): array
{
    $params = [now(), (int) $post['id']];
    $cond = [];
    if (!empty($post['category_id'])) {
        $cond[] = 'p.category_id = ?';
        $params[] = (int) $post['category_id'];
    }
    if ($tagIds) {
        $cond[] = 'p.id IN (SELECT pt.post_id FROM #_post_tag pt WHERE pt.tag_id IN (' . db_in($tagIds) . '))';
        $params = array_merge($params, array_map('intval', $tagIds));
    }
    $rows = [];
    if ($cond) {
        $params[] = $limit;
        $rows = db_all(
            post_select() . " WHERE p.status = 'published' AND p.published_at <= ? AND p.id <> ? AND (" . implode(' OR ', $cond) . ')
             ORDER BY p.published_at DESC LIMIT ?',
            $params
        );
    }
    if (count($rows) < $limit) {
        $exclude = array_merge([(int) $post['id']], array_column($rows, 'id'));
        $rows = array_merge($rows, posts_find(['exclude' => $exclude], $limit - count($rows)));
    }
    return $rows;
}

function adjacent_post(array $post, bool $next): ?array
{
    $op = $next ? '>' : '<';
    $dir = $next ? 'ASC' : 'DESC';
    return db_row(
        "SELECT p.title, p.slug FROM #_posts p WHERE p.status = 'published' AND p.published_at <= ? AND p.published_at {$op} ? ORDER BY p.published_at {$dir} LIMIT 1",
        [now(), $post['published_at']]
    );
}

/** Conta a visita uma vez por sessão e ignora robôs. */
function register_view(int $postId): void
{
    $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|monitor|curl|wget/', $ua)) {
        return;
    }
    if (isset($_SESSION['viewed'][$postId])) {
        return;
    }
    if (count($_SESSION['viewed'] ?? []) > 400) {
        $_SESSION['viewed'] = [];
    }
    $_SESSION['viewed'][$postId] = 1;
    q('UPDATE #_posts SET views = views + 1 WHERE id = ?', [$postId]);
    q('INSERT INTO #_post_views (post_id, day, views) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE views = views + 1', [$postId, date('Y-m-d')]);
}

/** Agendamento sem cron: publica o que venceu, no máximo uma vez por minuto. */
function publish_scheduled_posts(): void
{
    cache_remember('scheduler', 60, function () {
        $n = q("UPDATE #_posts SET status = 'published' WHERE status = 'scheduled' AND published_at <= ?", [now()])->rowCount();
        if ($n > 0) {
            cache_flush();
        }
        return time();
    });
}

/* ---------- Taxonomias ---------- */

function categories_with_counts(): array
{
    return cache_remember('categories', 600, function () {
        return db_all(
            "SELECT c.id, c.name, c.slug, c.description, c.color,
                    (SELECT COUNT(*) FROM #_posts p WHERE p.category_id = c.id AND p.status = 'published' AND p.published_at <= ?) AS total
             FROM #_categories c ORDER BY c.sort, c.name",
            [now()]
        );
    });
}

function tag_cloud(int $limit = 14): array
{
    return cache_remember('tags_' . $limit, 600, function () use ($limit) {
        return db_all(
            "SELECT t.id, t.name, t.slug, COUNT(*) AS total
             FROM #_tags t JOIN #_post_tag pt ON pt.tag_id = t.id
             JOIN #_posts p ON p.id = pt.post_id AND p.status = 'published' AND p.published_at <= ?
             GROUP BY t.id, t.name, t.slug ORDER BY total DESC, t.name LIMIT ?",
            [now(), $limit]
        );
    });
}

/* ---------- Comentários ---------- */

function comments_tree(int $postId): array
{
    $rows = db_all(
        "SELECT cm.id, cm.parent_id, cm.user_id, cm.author_name, cm.content, cm.created_at,
                u.name AS user_name, u.avatar AS user_avatar, u.role AS user_role
         FROM #_comments cm LEFT JOIN #_users u ON u.id = cm.user_id
         WHERE cm.post_id = ? AND cm.status = 'approved' ORDER BY cm.created_at ASC, cm.id ASC",
        [$postId]
    );
    $top = [];
    foreach ($rows as $r) {
        $r['replies'] = [];
        if (!$r['parent_id']) {
            $top[(int) $r['id']] = $r;
        }
    }
    foreach ($rows as $r) {
        if ($r['parent_id'] && isset($top[(int) $r['parent_id']])) {
            $top[(int) $r['parent_id']]['replies'][] = $r;
        }
    }
    return ['items' => array_values($top), 'total' => count($rows)];
}

/* ---------- Menus ---------- */

function menu_items(string $location): array
{
    return cache_remember('menu_' . $location, 900, function () use ($location) {
        return db_all('SELECT label, url, new_tab FROM #_menus WHERE location = ? ORDER BY sort, id', [$location]);
    });
}

/** Itens de menu internos são relativos à raiz do blog, para funcionar em qualquer pasta. */
function menu_href(string $url): string
{
    if ($url === '' || $url === '/') {
        return base_path() . '/';
    }
    if (preg_match('~^(https?:|mailto:|tel:|#)~i', $url)) {
        return $url;
    }
    return base_path() . '/' . ltrim($url, '/');
}

/* ---------- Capas ---------- */

function cover_html(array $post, string $sizes = '(min-width: 900px) 400px, 100vw', bool $eager = false, int $want = 800): string
{
    if (!empty($post['cover_path'])) {
        $w = (int) $post['cover_width'];
        $h = (int) $post['cover_height'];
        return '<img src="' . e(media_src($post['cover_path'], (string) $post['cover_variants'], $want)) . '"'
            . ' srcset="' . e(media_srcset($post['cover_path'], (string) $post['cover_variants'], $w)) . '" sizes="' . e($sizes) . '"'
            . ' alt="' . e((string) $post['cover_alt']) . '" width="' . $w . '" height="' . $h . '"'
            . ($eager ? ' fetchpriority="high" decoding="async"' : ' loading="lazy" decoding="async"') . '>';
    }
    return cover_placeholder($post);
}

/** Capa gerada em SVG: gradiente da categoria e uma "pedra" facetada única por post. */
function cover_placeholder(array $post): string
{
    static $n = 0;
    $n++;
    $color = is_hex_color((string) ($post['category_color'] ?? '')) ? $post['category_color'] : '#0F766E';
    $dark = hex_mix($color, '#07161F', 0.62);
    $seed = crc32(($post['id'] ?? '0') . '|' . ($post['title'] ?? ''));
    $cx = 455 + $seed % 100;
    $cy = 205 + ($seed >> 3) % 50;
    $pts = [];
    for ($i = 0; $i < 6; $i++) {
        $ang = deg2rad($i * 60 + (($seed >> ($i * 2)) % 26));
        $r = 110 + (($seed >> ($i * 3 + 1)) % 70);
        $pts[] = [round($cx + cos($ang) * $r), round($cy + sin($ang) * $r)];
    }
    $alphas = [0.30, 0.17, 0.08, 0.13, 0.22, 0.38];
    $facets = '';
    for ($i = 0; $i < 6; $i++) {
        $a = $pts[$i];
        $b = $pts[($i + 1) % 6];
        $facets .= '<polygon points="' . $cx . ',' . $cy . ' ' . $a[0] . ',' . $a[1] . ' ' . $b[0] . ',' . $b[1] . '" fill="#fff" fill-opacity="' . $alphas[($i + $seed) % 6] . '"/>';
    }
    $id = 'cg' . $n;
    return '<svg class="cover-ph" viewBox="0 0 800 450" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">'
        . '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . e($color) . '"/><stop offset="1" stop-color="' . $dark . '"/></linearGradient></defs>'
        . '<rect width="800" height="450" fill="url(#' . $id . ')"/>'
        . '<circle cx="' . (90 + $seed % 120) . '" cy="' . (360 - ($seed >> 5) % 90) . '" r="' . (150 + ($seed >> 7) % 80) . '" fill="#fff" fill-opacity=".05"/>'
        . $facets
        . '<polygon points="92,58 110,76 92,94 74,76" fill="#FBBF24"/>'
        . '</svg>';
}

function og_image_for(array $post): string
{
    if (!empty($post['cover_path'])) {
        return site_origin() . upload_url($post['cover_path']);
    }
    return site_origin() . img_url('og-default.jpg');
}
