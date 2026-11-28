<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

$user = current_user();
$tab = get('p') === 'favoritos' ? 'favoritos' : 'conta';
if (!$user) {
    redirect(url('entrar', ['next' => url($tab)]));
}
$social = user_social($user);

site_header(['title' => $tab === 'favoritos' ? 'Favoritos' : 'Minha conta', 'noindex' => true]);
?>
<header class="page-hero page-hero--compact"><div class="container">
  <div class="account-head"><?= avatar_html($user, 64) ?><div><h1 class="page-hero__title"><?= e($user['name']) ?></h1><p class="muted"><?= e(role_label($user['role'])) ?> · membro desde <?= e(fmt_date($user['created_at'], 'short')) ?></p></div></div>
  <nav class="tabs" aria-label="Seções da conta">
    <a class="tabs__item<?= $tab === 'conta' ? ' is-active' : '' ?>" href="<?= e(url('conta')) ?>"<?= $tab === 'conta' ? ' aria-current="page"' : '' ?>><?= icon('user', 16) ?> Perfil</a>
    <a class="tabs__item<?= $tab === 'favoritos' ? ' is-active' : '' ?>" href="<?= e(url('favoritos')) ?>"<?= $tab === 'favoritos' ? ' aria-current="page"' : '' ?>><?= icon('heart', 16) ?> Favoritos</a>
  </nav>
</div></header>

<?php if ($tab === 'favoritos'):
    $pg = paginate(posts_count(['favorite_of' => (int) $user['id']]), 12, max(1, (int) get('pg', '1')));
    $favs = posts_find(['favorite_of' => (int) $user['id']], 12, $pg['offset']); ?>
<section class="container section">
  <?php if ($favs): ?>
  <div class="post-grid post-grid--3"><?php foreach ($favs as $p) { echo post_card($p, 'h2'); } ?></div>
  <?= pagination_html($pg, function ($n) { return url('favoritos', $n > 1 ? ['pg' => $n] : []); }) ?>
  <?php else: ?>
  <?= empty_state('Nenhum favorito ainda', 'Toque em “Favoritar” em qualquer artigo para guardá-lo aqui.', 'Explorar artigos', url()) ?>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="container container--narrow section">
  <form class="card form-card" method="post" action="<?= e(url()) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?><input type="hidden" name="_action" value="profile">
    <h2 class="form-card__title">Perfil</h2>
    <div class="avatar-field">
      <?= avatar_html($user, 72) ?>
      <div>
        <label class="label" for="avatar">Foto de perfil</label>
        <input class="input" id="avatar" type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
        <?php if ($user['avatar']): ?><label class="check"><input type="checkbox" name="remove_avatar" value="1"><span>Remover a foto atual</span></label><?php endif; ?>
      </div>
    </div>
    <div class="field"><label class="label" for="name">Nome</label><input class="input" id="name" name="name" value="<?= e($user['name']) ?>" maxlength="100" autocomplete="name" required></div>
    <div class="field"><label class="label" for="bio">Sobre você</label><textarea class="textarea" id="bio" name="bio" rows="3" maxlength="600"><?= e((string) $user['bio']) ?></textarea></div>
    <div class="field"><label class="label" for="website">Site</label><input class="input" id="website" type="url" name="website" value="<?= e((string) $user['website']) ?>" placeholder="https://" maxlength="255"></div>
    <div class="field-row field-row--3">
      <?php foreach (social_fields() as $k => $label): ?>
      <div class="field"><label class="label" for="social_<?= $k ?>"><?= e($label) ?></label><input class="input" id="social_<?= $k ?>" type="url" name="social_<?= $k ?>" value="<?= e($social[$k] ?? '') ?>" placeholder="https://" maxlength="255"></div>
      <?php endforeach; ?>
    </div>

    <h2 class="form-card__title">Acesso</h2>
    <div class="field"><label class="label" for="email">E-mail</label><input class="input" id="email" type="email" name="email" value="<?= e($user['email']) ?>" maxlength="190" autocomplete="username" required></div>
    <div class="field-row">
      <div class="field"><label class="label" for="new_password">Nova senha</label><input class="input" id="new_password" type="password" name="new_password" minlength="8" autocomplete="new-password"></div>
      <div class="field"><label class="label" for="new_password2">Confirmar nova senha</label><input class="input" id="new_password2" type="password" name="new_password2" minlength="8" autocomplete="new-password"></div>
    </div>
    <div class="field"><label class="label" for="current_password">Senha atual</label><input class="input" id="current_password" type="password" name="current_password" autocomplete="current-password"><p class="hint">Necessária apenas para trocar o e-mail ou a senha.</p></div>
    <button class="btn btn--primary btn--lg" type="submit">Salvar alterações</button>
  </form>
</section>
<?php endif; ?>
<?php
site_footer();
