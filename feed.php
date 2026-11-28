<?php
define('ITABLOG', 1);
define('ITABLOG_LIGHT', 1);
require __DIR__ . '/app/bootstrap.php';

$posts = db_all(
    post_select(', p.content') . " WHERE p.status = 'published' AND p.published_at <= ? ORDER BY p.published_at DESC LIMIT 20",
    [now()]
);
$x = function (string $v): string {
    return htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
};
$updated = $posts ? strtotime($posts[0]['published_at']) : time();

header('Content-Type: application/rss+xml; charset=utf-8');
header('Cache-Control: public, max-age=900');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $updated) . ' GMT');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel>
  <title><?= $x(setting('site_name', 'ITABLOG')) ?></title>
  <link><?= $x(abs_url()) ?></link>
  <description><?= $x(setting('description', setting('tagline'))) ?></description>
  <language>pt-BR</language>
  <lastBuildDate><?= date(DATE_RSS, $updated) ?></lastBuildDate>
  <atom:link href="<?= $x(base_url() . '/feed.php') ?>" rel="self" type="application/rss+xml"/>
<?php foreach ($posts as $p):
    $link = post_url($p, true);
    $body = str_replace(' src="uploads/', ' src="' . $x(base_url()) . '/uploads/', $p['content']); ?>
  <item>
    <title><?= $x($p['title']) ?></title>
    <link><?= $x($link) ?></link>
    <guid isPermaLink="true"><?= $x($link) ?></guid>
    <pubDate><?= date(DATE_RSS, strtotime($p['published_at'])) ?></pubDate>
    <dc:creator><?= $x($p['author_name']) ?></dc:creator>
<?php if ($p['category_name']): ?>    <category><?= $x($p['category_name']) ?></category>
<?php endif; ?>
    <description><?= $x((string) $p['excerpt']) ?></description>
    <content:encoded><![CDATA[<?= str_replace(']]>', ']]]]><![CDATA[>', $body) ?>]]></content:encoded>
  </item>
<?php endforeach; ?>
</channel>
</rss>
