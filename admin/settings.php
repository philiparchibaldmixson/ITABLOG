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

    // Envio por SMTP: host vazio desliga (e apaga a senha guardada).
    $in['smtp_host'] = strtolower(post('smtp_host'));
    $in['smtp_port'] = (string) (int) post('smtp_port', '465');
    $in['smtp_secure'] = post('smtp_secure') === 'tls' ? 'tls' : 'ssl';
    $in['smtp_user'] = strtolower(post('smtp_user'));
    $smtpPass = post_raw('smtp_pass');
    if ($in['smtp_host'] !== '') {
        if (!preg_match('/^[a-z0-9.\-]{1,190}$/', $in['smtp_host'])) {
            $errors[] = 'SMTP: informe apenas o nome do servidor, como smtp.titan.email.';
        }
        if ((int) $in['smtp_port'] < 1 || (int) $in['smtp_port'] > 65535) {
            $errors[] = 'SMTP: porta inválida (use 465 ou 587).';
        }
        if (!is_email($in['smtp_user'])) {
            $errors[] = 'SMTP: o usuário é o endereço completo da caixa de e-mail.';
        }
        if (!extension_loaded('openssl')) {
            $errors[] = 'SMTP: a extensão openssl do PHP não está ativa neste servidor.';
        } elseif ($smtpPass !== '') {
            $in['smtp_pass'] = secret_encrypt($smtpPass);
        } elseif (($s['smtp_pass'] ?? '') === '') {
            $errors[] = 'SMTP: informe a senha da caixa de e-mail.';
        }
    } else {
        $in['smtp_port'] = '465';
        $in['smtp_user'] = '';
        $in['smtp_pass'] = '';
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
    // Só liga com o painel já em HTTPS: prova que o servidor detecta a conexão segura e evita laço de redirecionamento.
    $in['force_https'] = post('force_https') === '1' ? '1' : '0';
    if ($in['force_https'] === '1' && ($s['force_https'] ?? '0') !== '1' && !is_https()) {
        $errors[] = 'Para exigir HTTPS, abra o painel pelo endereço https:// e ative a opção de lá.';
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

        // "Salvar e enviar teste": usa exatamente o que acabou de ser gravado e mostra o erro real.
        if (post('do') === 'save_test') {
            $to = strtolower(post('test_to'));
            $to = $to !== '' ? $to : $user['email'];
            $via = smtp_enabled() ? 'SMTP ' . setting('smtp_host') : 'mail() do PHP';
            if (!is_email($to)) {
                $result = [false, 'Informe um e-mail de destino válido para o teste.'];
            } elseif (rate_limited('mail_test', 10, 3600, 'user:' . $user['id'])) {
                $result = [false, 'Muitos testes em sequência. Aguarde alguns minutos.'];
            } elseif (send_mail($to, 'Teste de e-mail — ' . setting('site_name', 'ITABLOG'), '<p>Este é um e-mail de teste enviado pelo painel do <strong>' . e(setting('site_name', 'ITABLOG')) . '</strong>.</p><p>Se você está lendo isto, o envio de e-mails está funcionando.</p>')) {
                $result = [true, smtp_enabled()
                    ? 'O servidor ' . setting('smtp_host') . ' aceitou a mensagem para ' . $to . ', com o remetente ' . mail_from_address() . '. Confira a caixa de entrada (e o spam).'
                    : 'O PHP repassou a mensagem para ' . $to . ' com o remetente ' . mail_from_address() . ', mas mail() não garante a entrega: se ela não chegar em alguns minutos, configure o SMTP abaixo.'];
            } else {
                $result = [false, 'Falha no envio via ' . $via . '. ' . mail_last_error()];
            }
            audit('mail_test', 'settings', 0, $via . ' → ' . ($result[0] ? 'ok' : 'falhou'));
            $_SESSION['mail_test'] = $result;
            redirect(self_url() . '#email');
        }
        redirect(self_url());
    }
    $s = array_merge($s, $in);
}

$v = function (string $k, string $d = '') use ($s): string {
    return e($s[$k] ?? $d);
};
$logo = (string) ($s['logo'] ?? '');
$mailTest = $_SESSION['mail_test'] ?? null;
unset($_SESSION['mail_test']);
$smtpOn = ($s['smtp_host'] ?? '') !== '';

admin_header('Configurações', 'settings', ['subtitle' => 'Identidade, comportamento e integrações do site.']);
?>
<?php if ($errors): ?>
<div class="alert alert--danger" role="alert"><?= icon('alert', 18) ?><div><?= implode('<br>', array_map('e', $errors)) ?></div></div>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" class="settings">
  <?= csrf_field() ?>
  <?php // Botão padrão do formulário: sem ele, Enter em qualquer campo acionaria "Salvar e enviar teste". ?>
  <button class="sr-only" type="submit" tabindex="-1" aria-hidden="true">Salvar</button>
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

  <section class="card box" id="email">
    <h2 class="box__title">E-mail <span class="badge badge--<?= $smtpOn ? 'success' : 'warning' ?>"><?= $smtpOn ? 'Enviando por SMTP' : 'Usando mail() do PHP' ?></span></h2>
    <?php if ($mailTest): ?>
    <div class="alert alert--<?= $mailTest[0] ? 'success' : 'danger' ?>" role="alert"><?= icon($mailTest[0] ? 'check' : 'alert', 18) ?><div><strong><?= $mailTest[0] ? 'Teste enviado.' : 'O teste falhou.' ?></strong> <?= e($mailTest[1]) ?></div></div>
    <?php endif; ?>
    <?php if (!$smtpOn): ?>
    <div class="alert alert--warning"><?= icon('alert', 18) ?><div>Sem SMTP, os e-mails (recuperação de senha, avisos de contato) saem direto do servidor do site. Em hospedagem compartilhada isso costuma falhar em silêncio: o provedor do destinatário descarta a mensagem porque o servidor não está autorizado a enviar pelo seu domínio. <strong>Configure o SMTP abaixo com uma caixa de e-mail do domínio.</strong></div></div>
    <?php endif; ?>
    <div class="field-row">
      <div class="field"><label class="label" for="contact_email">E-mail de contato</label><input class="input" id="contact_email" type="email" name="contact_email" value="<?= $v('contact_email') ?>" maxlength="190">
        <p class="hint">Recebe um aviso a cada mensagem do formulário de contato.</p></div>
      <div class="field"><label class="label" for="mail_from">Remetente dos e-mails <small>(opcional)</small></label><input class="input" id="mail_from" type="email" name="mail_from" value="<?= $v('mail_from') ?>" maxlength="190" placeholder="<?= e(mail_from_address()) ?>">
        <p class="hint">Em branco, usa a caixa do SMTP. Se preencher, use um endereço que essa caixa possa enviar; a maioria dos provedores recusa remetentes diferentes do usuário autenticado.</p></div>
    </div>

    <h3 class="box__subtitle">Envio por SMTP</h3>
    <div class="field-row">
      <div class="field"><label class="label" for="smtp_host">Servidor</label><input class="input" id="smtp_host" name="smtp_host" value="<?= $v('smtp_host') ?>" maxlength="190" placeholder="smtp.titan.email" autocomplete="off" spellcheck="false">
        <p class="hint">Titan (HostGator): <code>smtp.titan.email</code>. Deixe em branco para desligar o SMTP.</p></div>
      <div class="field-row field-row--tight">
        <div class="field"><label class="label" for="smtp_secure">Segurança</label>
          <select class="select" id="smtp_secure" name="smtp_secure" data-smtp-secure>
            <option value="ssl"<?= ($s['smtp_secure'] ?? 'ssl') !== 'tls' ? ' selected' : '' ?>>SSL/TLS</option>
            <option value="tls"<?= ($s['smtp_secure'] ?? 'ssl') === 'tls' ? ' selected' : '' ?>>STARTTLS</option>
          </select></div>
        <div class="field"><label class="label" for="smtp_port">Porta</label><input class="input" id="smtp_port" type="number" name="smtp_port" value="<?= $v('smtp_port', '465') ?>" min="1" max="65535"></div>
      </div>
    </div>
    <div class="field-row">
      <div class="field"><label class="label" for="smtp_user">Usuário</label><input class="input" id="smtp_user" type="email" name="smtp_user" value="<?= $v('smtp_user') ?>" maxlength="190" placeholder="contato@seudominio.com.br" autocomplete="off">
        <p class="hint">O endereço completo de uma caixa de e-mail que exista no seu provedor.</p></div>
      <div class="field"><label class="label" for="smtp_pass">Senha</label><input class="input" id="smtp_pass" type="password" name="smtp_pass" maxlength="200" autocomplete="new-password" placeholder="<?= ($s['smtp_pass'] ?? '') !== '' ? '•••••••• (guardada; preencha só para trocar)' : '' ?>">
        <p class="hint">Guardada cifrada no banco e nunca exibida de volta.</p></div>
    </div>
    <div class="test-row">
      <div class="field"><label class="label" for="test_to">Enviar teste para</label><input class="input" id="test_to" type="email" name="test_to" maxlength="190" placeholder="<?= e($user['email']) ?>"></div>
      <button class="btn btn--outline" type="submit" name="do" value="save_test"><?= icon('send', 18) ?> Salvar e enviar teste</button>
    </div>
    <p class="hint">O teste grava as configurações desta página e mostra aqui a resposta do servidor de e-mail, inclusive o motivo de uma eventual recusa.</p>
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
    <?php $httpsOn = ($s['force_https'] ?? '0') === '1'; $httpsLocked = !$httpsOn && !is_https(); ?>
    <label class="switch switch--boxed"><input type="hidden" name="force_https" value="0"><input type="checkbox" name="force_https" value="1"<?= $httpsOn ? ' checked' : '' ?><?= $httpsLocked ? ' disabled' : '' ?>>
      <span class="switch__track" aria-hidden="true"></span><span class="switch__text"><strong>Exigir HTTPS</strong>
        <small>Redireciona todo acesso por <code>http://</code> para <code>https://</code> e descarta formulários enviados sem criptografia.
        <?= $httpsLocked ? 'Você está em uma conexão sem HTTPS: abra o painel por https:// para poder ativar.' : 'Requer certificado SSL ativo no domínio.' ?></small></span></label>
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
