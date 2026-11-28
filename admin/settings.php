<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('settings.manage');
$toggles = [
    'comments_enabled'     => ['Permitir comentários', 'Desligado, nenhum post aceita novos comentários.'],
    'comments_guest'       => ['Visitantes podem comentar', 'Sem conta, informando nome e e-mail. Desligado, é preciso estar logado.'],
    'comments_moderation'  => ['Moderar antes de publicar', 'Comentários de leitores ficam pendentes até a aprovação. Os de visitantes são sempre moderados.'],
    'registration_enabled' => ['Permitir criação de contas de leitor', 'Mostra “Criar conta” no site.'],
    'author_can_publish'   => ['Autores publicam sem revisão', 'Desligado, autores só enviam para revisão, como os colaboradores.'],
];
$socials = ['social_instagram' => 'Instagram', 'social_x' => 'X (Twitter)', 'social_linkedin' => 'LinkedIn', 'social_facebook' => 'Facebook', 'social_youtube' => 'YouTube'];
$errors = [];
$s = settings_all();

if (is_post()) {
    $in = [
        'site_name' => mb_substr(plain_text(post('site_name')), 0, 60),
        'tagline' => mb_substr(plain_text(post('tagline')), 0, 120),
        'description' => mb_substr(plain_text(post('description')), 0, 300),
        'footer_text' => mb_substr(plain_text(post('footer_text')), 0, 200),
        'posts_per_page' => (string) max(1, min(30, (int) post('posts_per_page'))),
        'upload_max_mb' => (string) max(1, min(20, (int) post('upload_max_mb'))),
        'contact_email' => strtolower(post('contact_email')),
        'mail_from' => strtolower(post('mail_from')),
        'brand_color' => strtoupper(post('brand_color')),
        'analytics_code' => mb_substr(trim(post_raw('analytics_code')), 0, 5000),
    ];
    if ($in['site_name'] === '') {
        $errors[] = 'Informe o nome do site.';
    }
    foreach (['contact_email' => 'E-mail de contato', 'mail_from' => 'Remetente dos e-mails'] as $k => $label) {
        if ($in[$k] !== '' && !is_email($in[$k])) {
            $errors[] = $label . ': informe um e-mail válido ou deixe em branco.';
        }
    }
    if (!is_hex_color($in['brand_color'])) {
        $errors[] = 'Escolha uma cor de destaque válida.';
    }
    foreach ($socials as $k => $label) {
        $v = post($k);
        if ($v !== '' && clean_http_url($v) === '') {
            $errors[] = $label . ': o link deve começar com http:// ou https://.';
        }
        $in[$k] = $v;
    }
    foreach ($toggles as $k => $_) {
        $in[$k] = post($k) === '1' ? '1' : '0';
    }

    if (!$errors && isset($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $res = media_store_upload($_FILES['logo'], (int) $user['id']);
        if (isset($res['error'])) {
            $errors[] = 'Logo: ' . $res['error'];
        } else {
            $in['logo'] = $res['media']['path'];
        }
    } elseif (post('remove_logo') === '1') {
        $in['logo'] = '';
    }

    if (!$errors) {
        $changed = [];
        foreach ($in as $k => $v) {
            if (($s[$k] ?? '') !== $v) {
                set_setting($k, $v);
                $changed[] = $k;
            }
        }
        if ($changed) {
            audit('settings_update', 'settings', 0, implode(', ', $changed));
            cache_flush();
        }
        flash('success', $changed ? 'Configurações salvas.' : 'Nenhuma alteração para salvar.');
        redirect(self_url());
    }
    $s = array_merge($s, $in);
}

$v = function (string $k, string $d = '') use ($s): string {
    return e($s[$k] ?? $d);
};
$logo = (string) ($s['logo'] ?? '');

admin_header('Configurações', 'settings', ['subtitle' => 'Identidade, comportamento e integrações do site.']);
?>
<?php if ($errors): ?>
<div class="alert alert--danger" role="alert"><?= icon('alert', 18) ?><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="settings">
  <?= csrf_field() ?>
  <section class="card box" id="geral">
    <h2 class="box__title">Geral</h2>
    <div class="field-row">
      <div class="field"><label class="label" for="site_name">Nome do site</label><input class="input" id="site_name" name="site_name" value="<?= $v('site_name') ?>" maxlength="60" required></div>
      <div class="field"><label class="label" for="tagline">Slogan</label><input class="input" id="tagline" name="tagline" value="<?= $v('tagline') ?>" maxlength="120"></div>
    </div>
    <div class="field"><label class="label" for="description">Descrição</label><textarea class="textarea" id="description" name="description" rows="2" maxlength="300"><?= $v('description') ?></textarea>
      <p class="hint">Usada nos buscadores, nas redes sociais e no rodapé.</p></div>
    <div class="field-row">
      <div class="field"><label class="label" for="posts_per_page">Posts por página</label><input class="input" id="posts_per_page" type="number" name="posts_per_page" value="<?= $v('posts_per_page', '9') ?>" min="1" max="30"></div>
      <div class="field"><label class="label" for="footer_text">Texto do rodapé</label><input class="input" id="footer_text" name="footer_text" value="<?= $v('footer_text') ?>" maxlength="200" placeholder="Todos os direitos reservados."></div>
    </div>
  </section>

  <section class="card box" id="aparencia">
    <h2 class="box__title">Aparência</h2>
    <div class="field-row">
      <div class="field"><label class="label" for="brand_color">Cor de destaque</label>
        <div class="color-row"><input class="input" id="brand_color" type="color" name="brand_color" value="<?= $v('brand_color', '#0F766E') ?>"><button class="btn btn--sm btn--ghost" type="button" data-set-color="#0F766E">Restaurar o verde ITABLOG</button></div>
        <p class="hint">Botões e links usam esta cor. Ela é ajustada sozinha para manter contraste AA nos temas claro e escuro.</p></div>
      <div class="field"><label class="label" for="logo">Logo</label>
        <?php if ($logo !== '' && is_file(ITB_UPLOADS . '/' . $logo)): ?>
        <div class="logo-preview"><img src="<?= e(upload_url($logo)) ?>" alt="Logo atual"></div>
        <label class="check"><input type="checkbox" name="remove_logo" value="1"><span>Remover e voltar ao logo ITABLOG</span></label>
        <?php endif; ?>
        <input class="input" id="logo" type="file" name="logo" accept="image/png,image/webp,image/jpeg,image/gif">
        <p class="hint">Opcional. PNG ou WebP com fundo transparente, altura mínima de 80 px.</p></div>
    </div>
  </section>

  <section class="card box" id="comunidade">
    <h2 class="box__title">Comentários e contas</h2>
    <?php foreach ($toggles as $k => $t): ?>
    <label class="switch"><input type="hidden" name="<?= $k ?>" value="0"><input type="checkbox" name="<?= $k ?>" value="1"<?= ($s[$k] ?? '0') === '1' ? ' checked' : '' ?>>
      <span class="switch__track" aria-hidden="true"></span><span class="switch__text"><strong><?= e($t[0]) ?></strong><small><?= e($t[1]) ?></small></span></label>
    <?php endforeach; ?>
  </section>

  <section class="card box" id="contato">
    <h2 class="box__title">E-mail</h2>
    <div class="field-row">
      <div class="field"><label class="label" for="contact_email">E-mail de contato</label><input class="input" id="contact_email" type="email" name="contact_email" value="<?= $v('contact_email') ?>" maxlength="190">
        <p class="hint">Recebe um aviso a cada mensagem do formulário de contato.</p></div>
      <div class="field"><label class="label" for="mail_from">Remetente dos e-mails</label><input class="input" id="mail_from" type="email" name="mail_from" value="<?= $v('mail_from') ?>" maxlength="190" placeholder="no-reply@seudominio.com.br">
        <p class="hint">Na HostGator, use um endereço do próprio domínio para evitar a caixa de spam.</p></div>
    </div>
  </section>

  <section class="card box" id="redes">
    <h2 class="box__title">Redes sociais</h2>
    <div class="field-row">
      <?php foreach ($socials as $k => $label): ?>
      <div class="field"><label class="label" for="<?= $k ?>"><?= e($label) ?></label><input class="input" id="<?= $k ?>" type="url" name="<?= $k ?>" value="<?= $v($k) ?>" maxlength="255" placeholder="https://"></div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card box" id="avancado">
    <h2 class="box__title">Avançado</h2>
    <div class="field"><label class="label" for="upload_max_mb">Tamanho máximo de imagem (MB)</label><input class="input input--short" id="upload_max_mb" type="number" name="upload_max_mb" value="<?= $v('upload_max_mb', '5') ?>" min="1" max="20">
      <p class="hint">O limite real também depende do servidor (upload_max_filesize atual: <?= e((string) ini_get('upload_max_filesize')) ?>).</p></div>
    <div class="field"><label class="label" for="analytics_code">Scripts de analytics</label>
      <textarea class="textarea textarea--code" id="analytics_code" name="analytics_code" rows="5" maxlength="5000" spellcheck="false" placeholder="&lt;script async src=&quot;https://…&quot;&gt;&lt;/script&gt;"><?= $v('analytics_code') ?></textarea>
      <p class="hint">Cole o código do Google Analytics, Plausible etc. Ele é inserido no fim das páginas públicas. <strong>Só cole código de fontes em que você confia:</strong> ele roda no navegador de todos os visitantes.</p></div>
  </section>

  <div class="sticky-save"><button class="btn btn--primary btn--lg" type="submit"><?= icon('check', 18) ?> Salvar configurações</button></div>
</form>
<?php
admin_footer();
