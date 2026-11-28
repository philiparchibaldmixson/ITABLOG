<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

$isRegister = get('p') === 'cadastro';
$next = safe_next(get('next'), '');
if (current_user()) {
    redirect($next !== '' ? $next : url('conta'));
}
if ($isRegister && !setting_on('registration_enabled')) {
    site_not_found();
}
$oldEmail = (string) ($_SESSION['old_email'] ?? '');
$oldReg = (array) ($_SESSION['old_register'] ?? []);
unset($_SESSION['old_email'], $_SESSION['old_register']);

site_header(['title' => $isRegister ? 'Criar conta' : 'Entrar', 'noindex' => true]);
?>
<section class="container section auth-section">
  <div class="card auth-card">
    <div class="auth-card__mark"><?= brand_mark(44) ?></div>
    <?php if ($isRegister): ?>
    <h1 class="auth-card__title">Crie sua conta</h1>
    <p class="auth-card__sub">Comente, salve seus artigos favoritos e acompanhe o <?= e(site_name()) ?>.</p>
    <form method="post" action="<?= e(url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="register"><input type="hidden" name="_back" value="<?= e($next) ?>">
      <div class="hp" aria-hidden="true"><label>Não preencha<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="field"><label class="label" for="r-name">Nome</label><input class="input" id="r-name" name="name" value="<?= e($oldReg['name'] ?? '') ?>" maxlength="100" autocomplete="name" required></div>
      <div class="field"><label class="label" for="r-email">E-mail</label><input class="input" id="r-email" type="email" name="email" value="<?= e($oldReg['email'] ?? '') ?>" maxlength="190" autocomplete="email" required></div>
      <div class="field"><label class="label" for="r-pass">Senha</label><input class="input" id="r-pass" type="password" name="password" minlength="8" autocomplete="new-password" required><p class="hint">Mínimo de 8 caracteres.</p></div>
      <div class="field"><label class="label" for="r-pass2">Confirmar senha</label><input class="input" id="r-pass2" type="password" name="password2" minlength="8" autocomplete="new-password" required></div>
      <button class="btn btn--primary btn--block btn--lg" type="submit">Criar conta</button>
    </form>
    <p class="auth-card__foot">Já tem conta? <a href="<?= e(url('entrar', $next !== '' ? ['next' => $next] : [])) ?>">Entrar</a></p>
    <?php else: ?>
    <h1 class="auth-card__title">Entrar</h1>
    <p class="auth-card__sub">Acesse sua conta no <?= e(site_name()) ?>.</p>
    <form method="post" action="<?= e(url()) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="_action" value="login"><input type="hidden" name="_back" value="<?= e($next) ?>">
      <div class="field"><label class="label" for="l-email">E-mail</label><input class="input" id="l-email" type="email" name="email" value="<?= e($oldEmail) ?>" maxlength="190" autocomplete="username" required></div>
      <div class="field"><label class="label" for="l-pass">Senha</label><input class="input" id="l-pass" type="password" name="password" autocomplete="current-password" required></div>
      <button class="btn btn--primary btn--block btn--lg" type="submit">Entrar</button>
    </form>
    <p class="auth-card__foot"><a href="<?= e(admin_url('forgot.php')) ?>">Esqueci minha senha</a>
      <?php if (setting_on('registration_enabled')): ?> · <a href="<?= e(url('cadastro', $next !== '' ? ['next' => $next] : [])) ?>">Criar conta</a><?php endif; ?></p>
    <?php endif; ?>
  </div>
</section>
<?php
site_footer();
