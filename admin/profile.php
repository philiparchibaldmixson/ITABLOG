<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard();

if (is_post()) {
    $errors = profile_update($user);
    if ($errors) {
        flash('danger', implode(' ', $errors));
    } else {
        flash('success', 'Perfil atualizado.');
    }
    redirect(self_url());
}
$social = user_social($user);

admin_header('Meu perfil', 'profile', ['subtitle' => 'Seus dados públicos de autor e as credenciais de acesso.']);
?>
<form method="post" enctype="multipart/form-data" class="card box form-narrow">
  <?= csrf_field() ?>
  <h2 class="box__title">Perfil público</h2>
  <div class="avatar-field">
    <?= avatar_html($user, 72) ?>
    <div>
      <label class="label" for="avatar">Foto</label>
      <input class="input" id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
      <?php if ($user['avatar']): ?><label class="check"><input type="checkbox" name="remove_avatar" value="1"><span>Remover a foto atual</span></label><?php endif; ?>
    </div>
  </div>
  <div class="field-row">
    <div class="field"><label class="label" for="name">Nome</label><input class="input" id="name" name="name" value="<?= e($user['name']) ?>" maxlength="100" required></div>
    <div class="field"><label class="label" for="role">Papel</label><input class="input" id="role" value="<?= e(role_label($user['role'])) ?>" disabled>
      <p class="hint">Definido por um administrador.</p></div>
  </div>
  <div class="field"><label class="label" for="bio">Biografia</label><textarea class="textarea" id="bio" name="bio" rows="3" maxlength="600"><?= e((string) $user['bio']) ?></textarea>
    <p class="hint">Aparece no fim dos seus posts e na sua página de autor.</p></div>
  <div class="field"><label class="label" for="website">Site</label><input class="input" id="website" type="url" name="website" value="<?= e((string) $user['website']) ?>" placeholder="https://" maxlength="255"></div>
  <div class="field-row field-row--3">
    <?php foreach (social_fields() as $k => $label): ?>
    <div class="field"><label class="label" for="social_<?= $k ?>"><?= e($label) ?></label><input class="input" id="social_<?= $k ?>" type="url" name="social_<?= $k ?>" value="<?= e($social[$k] ?? '') ?>" placeholder="https://" maxlength="255"></div>
    <?php endforeach; ?>
  </div>

  <h2 class="box__title box__title--spaced">Acesso</h2>
  <div class="field"><label class="label" for="email">E-mail</label><input class="input" id="email" type="email" name="email" value="<?= e($user['email']) ?>" maxlength="190" autocomplete="username" required></div>
  <div class="field-row">
    <div class="field"><label class="label" for="new_password">Nova senha</label><input class="input" id="new_password" type="password" name="new_password" minlength="8" autocomplete="new-password"></div>
    <div class="field"><label class="label" for="new_password2">Confirmar nova senha</label><input class="input" id="new_password2" type="password" name="new_password2" minlength="8" autocomplete="new-password"></div>
  </div>
  <div class="field"><label class="label" for="current_password">Senha atual</label><input class="input" id="current_password" type="password" name="current_password" autocomplete="current-password">
    <p class="hint">Necessária apenas para trocar o e-mail ou a senha. A troca de senha encerra suas outras sessões.</p></div>
  <div class="box__actions box__actions--row"><button class="btn btn--primary" type="submit"><?= icon('check', 18) ?> Salvar perfil</button></div>
</form>
<?php
admin_footer();
