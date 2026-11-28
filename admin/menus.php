<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('menus.manage');
$locations = ['header' => ['Menu principal', 'Aparece no cabeçalho do site.'], 'footer' => ['Menu do rodapé', 'Links institucionais no rodapé.']];

/** Aceita URL absoluta http(s), mailto/tel, âncora ou caminho interno relativo à raiz do blog. */
function menu_url_ok(string $url): bool
{
    if ($url === '/' || preg_match('~^(https?://|mailto:|tel:)[^\s<>"\']+$~i', $url)) {
        return true;
    }
    return (bool) preg_match('~^#?[A-Za-z0-9_\-./]*(\?[A-Za-z0-9_\-.=&%+]*)?(#[A-Za-z0-9_\-]*)?$~', $url) && $url !== '';
}

if (is_post()) {
    $loc = post('location');
    if (!isset($locations[$loc])) {
        abort(400, 'Menu desconhecido.');
    }
    $labels = (array) ($_POST['label'] ?? []);
    $urls = (array) ($_POST['url'] ?? []);
    $tabs = (array) ($_POST['new_tab'] ?? []);
    $items = [];
    $bad = 0;
    foreach (array_slice($labels, 0, 30, true) as $i => $label) {
        $label = is_string($label) ? mb_substr(plain_text($label), 0, 60) : '';
        $url = isset($urls[$i]) && is_string($urls[$i]) ? trim($urls[$i]) : '';
        if ($label === '' && $url === '') {
            continue;
        }
        if ($label === '' || strlen($url) > 255 || !menu_url_ok($url)) {
            $bad++;
            continue;
        }
        $items[] = ['location' => $loc, 'label' => $label, 'url' => $url, 'new_tab' => ($tabs[$i] ?? '0') === '1' ? 1 : 0, 'sort' => count($items)];
    }
    db_tx(function () use ($loc, $items) {
        db_delete('menus', 'location = ?', [$loc]);
        foreach ($items as $it) {
            db_insert('menus', $it);
        }
    });
    audit('menus_update', 'menu', 0, $locations[$loc][0] . ': ' . count($items) . ' itens');
    cache_flush();
    flash($bad ? 'warning' : 'success', $bad ? 'Menu salvo, mas ' . $bad . ' item(ns) com rótulo vazio ou endereço inválido foram ignorados.' : 'Menu salvo.');
    redirect(self_url());
}

$all = ['header' => [], 'footer' => []];
foreach (db_all('SELECT * FROM #_menus ORDER BY location, sort, id') as $m) {
    $all[$m['location']][] = $m;
}
$pages = db_all("SELECT title, slug FROM #_pages WHERE status = 'published' ORDER BY title");
$cats = db_all('SELECT name, slug FROM #_categories ORDER BY sort, name');

function menu_row(array $m = ['label' => '', 'url' => '', 'new_tab' => 0]): string
{
    return '<li class="menu-row"><span class="menu-row__grip" aria-hidden="true">' . icon('list', 16) . '</span>'
        . '<input class="input" name="label[]" value="' . e($m['label']) . '" placeholder="Rótulo" maxlength="60" aria-label="Rótulo">'
        . '<input class="input" name="url[]" value="' . e($m['url']) . '" placeholder="index.php?p=pagina&amp;slug=sobre ou https://…" maxlength="255" aria-label="Endereço" spellcheck="false">'
        . '<select class="select select--sm" name="new_tab[]" aria-label="Como abrir"><option value="0">Mesma aba</option><option value="1"' . ((int) $m['new_tab'] === 1 ? ' selected' : '') . '>Nova aba</option></select>'
        . '<div class="row-actions"><button class="icon-btn icon-btn--sm" type="button" data-row-up aria-label="Mover para cima" title="Mover para cima">' . icon('arrow-up', 16) . '</button>'
        . '<button class="icon-btn icon-btn--sm" type="button" data-row-remove aria-label="Remover item" title="Remover item">' . icon('trash', 16) . '</button></div></li>';
}

admin_header('Menus', 'menus', ['subtitle' => 'Defina os links do cabeçalho e do rodapé. Endereços internos são relativos à pasta do blog e continuam funcionando se o site mudar de lugar.']);
?>
<div class="menus-grid">
  <?php foreach ($locations as $loc => $info): ?>
  <form method="post" class="card box" data-menu>
    <?= csrf_field() ?><input type="hidden" name="location" value="<?= $loc ?>">
    <h2 class="box__title"><?= e($info[0]) ?></h2>
    <p class="hint"><?= e($info[1]) ?></p>
    <ul class="menu-rows">
      <?php foreach ($all[$loc] as $m) { echo menu_row($m); } ?>
      <?php if (!$all[$loc]) { echo menu_row(); } ?>
    </ul>
    <template><?= menu_row() ?></template>
    <div class="box__actions box__actions--row">
      <button class="btn btn--primary" type="submit"><?= icon('check', 18) ?> Salvar menu</button>
      <button class="btn" type="button" data-row-add><?= icon('plus', 18) ?> Adicionar item</button>
    </div>
  </form>
  <?php endforeach; ?>

  <section class="card box">
    <h2 class="box__title">Endereços prontos</h2>
    <p class="hint">Copie e cole no campo de endereço de um item.</p>
    <dl class="link-ref">
      <dt>Início</dt><dd><code>/</code></dd>
      <dt>RSS</dt><dd><code>feed.php</code></dd>
      <?php foreach ($pages as $p): ?><dt><?= e($p['title']) ?></dt><dd><code>index.php?p=pagina&amp;slug=<?= e($p['slug']) ?></code></dd><?php endforeach; ?>
      <?php foreach ($cats as $c): ?><dt><?= e($c['name']) ?></dt><dd><code>index.php?p=categoria&amp;slug=<?= e($c['slug']) ?></code></dd><?php endforeach; ?>
    </dl>
  </section>
</div>
<?php
admin_footer();
