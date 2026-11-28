<?php
define('ITABLOG', 1);
define('ITABLOG_LIGHT', 1);
require __DIR__ . '/app/bootstrap.php';

$x = function (string $v): string {
    return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
};
$entry = function (string $loc, ?string $lastmod, string $freq, string $priority) use ($x): string {
    return '  <url><loc>' . $x($loc) . '</loc>'
        . ($lastmod ? '<lastmod>' . date('c', strtotime($lastmod)) . '</lastmod>' : '')
        . '<changefreq>' . $freq . '</changefreq><priority>' . $priority . '</priority></url>' . "\n";
};

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo $entry(abs_url(), null, 'daily', '1.0');

foreach (db_all("SELECT slug, updated_at FROM #_posts WHERE status = 'published' AND published_at <= ? ORDER BY published_at DESC LIMIT 5000", [now()]) as $p) {
    echo $entry(abs_url('post', ['slug' => $p['slug']]), $p['updated_at'], 'weekly', '0.8');
}
foreach (categories_with_counts() as $c) {
    if ((int) $c['total'] > 0) {
        echo $entry(abs_url('categoria', ['slug' => $c['slug']]), null, 'weekly', '0.6');
    }
}
foreach (db_all("SELECT slug, updated_at FROM #_pages WHERE status = 'published' ORDER BY id") as $pg) {
    echo $entry(abs_url('pagina', ['slug' => $pg['slug']]), $pg['updated_at'], 'monthly', '0.4');
}
echo '</urlset>' . "\n";
