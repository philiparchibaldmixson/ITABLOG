<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

if (get('p') === 'descadastrar') {
    $token = get('token');
    $done = preg_match('/^[a-f0-9]{32}$/', $token)
        && q("UPDATE #_subscribers SET status = 'unsubscribed' WHERE token = ?", [$token])->rowCount() >= 0
        && db_val('SELECT COUNT(*) FROM #_subscribers WHERE token = ?', [$token]);
    site_header(['title' => 'Newsletter', 'noindex' => true]);
    echo '<section class="container section">' . ($done
        ? empty_state('Inscrição cancelada', 'Você não receberá mais nossos e-mails. Sentiremos sua falta!', 'Voltar ao início', url())
        : empty_state('Link inválido', 'Não encontramos uma inscrição para este link.', 'Voltar ao início', url())) . '</section>';
    site_footer();
    return;
}

$page = db_row('SELECT * FROM #_pages WHERE slug = ?', [get('slug')]);
$user = current_user();
if (!$page || ($page['status'] !== 'published' && !can($user, 'pages.manage'))) {
    site_not_found();
}
$old = (array) ($_SESSION['old_contact'] ?? []);
unset($_SESSION['old_contact']);
$self = url('pagina', ['slug' => $page['slug']]);

site_header([
    'title' => $page['meta_title'] ?: $page['title'],
    'description' => $page['meta_description'] ?: str_limit(plain_text($page['content']), 160),
    'canonical' => abs_url('pagina', ['slug' => $page['slug']]),
    'noindex' => $page['status'] !== 'published',
]);
?>
<?php if ($page['status'] !== 'published'): ?>
<div class="preview-bar" role="status"><?= icon('eye', 18) ?> Pré-visualização — esta página é um rascunho.</div>
<?php endif; ?>
<?= page_hero('', $page['title']) ?>
<section class="container container--narrow section">
  <div class="prose"><?= content_expand_urls($page['content']) ?></div>

  <?php if ($page['template'] === 'contact'): ?>
  <form class="card contact-form" method="post" action="<?= e(url()) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="_action" value="contact"><input type="hidden" name="_back" value="<?= e($self) ?>">
    <div class="hp" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <div class="field-row">
      <div class="field"><label class="label" for="ct-name">Nome</label><input class="input" id="ct-name" name="name" value="<?= e($old['name'] ?? '') ?>" maxlength="100" autocomplete="name" required></div>
      <div class="field"><label class="label" for="ct-email">E-mail</label><input class="input" id="ct-email" type="email" name="email" value="<?= e($old['email'] ?? '') ?>" maxlength="190" autocomplete="email" required></div>
    </div>
    <div class="field"><label class="label" for="ct-subject">Assunto</label><input class="input" id="ct-subject" name="subject" value="<?= e($old['subject'] ?? '') ?>" maxlength="200" required></div>
    <div class="field"><label class="label" for="ct-message">Mensagem</label><textarea class="textarea" id="ct-message" name="message" rows="7" minlength="10" maxlength="5000" required><?= e($old['message'] ?? '') ?></textarea></div>
    <button class="btn btn--primary btn--lg" type="submit"><?= icon('send', 18) ?> Enviar mensagem</button>
  </form>
  <?php endif; ?>
</section>
<?php
site_footer();
