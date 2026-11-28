<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('users.manage');
$id = (int) (is_post() ? post('id') : get('id'));
$target = $id ? db_row('SELECT * FROM #_users WHERE id = ?', [$id]) : null;
if ($id && !$target) {
    abort(404);
}
$isSelf = $target && (int) $target['id'] === (int) $user['id'];
$lastAdmin = $target && $target['role'] === 'admin' && $target['status'] === 'active' && active_admin_count() <= 1;
$form = $target ?: ['id' => 0, 'name' => '', 'email' => '', 'role' => 'author', 'status' => 'active', 'bio' => ''];
$errors = [];

if (is_post()) {
    $form['name'] = mb_substr(plain_text(post('name')), 0, 100);
    $form['email'] = strtolower(post('email'));
    $form['bio'] = mb_substr(post('bio'), 0, 600);
    $role = post('role');
    $status = post('status') === 'blocked' ? 'blocked' : 'active';
    $pass = post_raw('password');

    // Ninguém altera o próprio papel ou status; o último administrador não pode ser rebaixado.
    if ($isSelf) {
        $role = $target['role'];
        $status = $target['status'];
    } elseif (!isset(roles()[$role])) {
        $errors[] = 'Escolha um papel válido.';
    } elseif ($lastAdmin && ($role !== 'admin' || $status !== 'active')) {
        $errors[] = 'Este é o último administrador ativo: não é possível rebaixá-lo nem bloqueá-lo.';
        $role = 'admin';
        $status = 'active';
    }
    $form['role'] = $role;
    $form['status'] = $status;

    if (mb_strlen($form['name']) < 2) {
        $errors[] = 'Informe o nome (mínimo de 2 caracteres).';
    }
    if (!is_email($form['email'])) {
        $errors[] = 'Informe um e-mail válido.';
    } elseif (db_val('SELECT COUNT(*) FROM #_users WHERE email = ? AND id <> ?', [$form['email'], $id])) {
        $errors[] = 'Já existe uma conta com este e-mail.';
    }
    if (!$target || $pass !== '') {
        if (($pe = password_error($pass)) !== '') {
            $errors[] = $pe;
        }
    }

    if (!$errors) {
        $data = ['name' => $form['name'], 'email' => $form['email'], 'role' => $role, 'status' => $status, 'bio' => $form['bio'] ?: null, 'updated_at' => now()];
        if ($pass !== '') {
            $data['password_hash'] = password_hash($pass, PASSWORD_DEFAULT);
        }
        if ($target) {
            db_update('users', $data, 'id = ?', [$id]);
            $changes = [];
            if ($target['role'] !== $role) {
                $changes[] = 'papel: ' . role_label($target['role']) . ' → ' . role_label($role);
            }
            if ($pass !== '') {
                $changes[] = 'senha redefinida';
            }
            audit('user_update', 'user', $id, $form['email'] . ($changes ? ' (' . implode(', ', $changes) . ')' : ''));
            if ($isSelf && $pass !== '') {
                $_SESSION['sig'] = auth_sig(db_row('SELECT * FROM #_users WHERE id = ?', [$id]));
            }
        } else {
            $id = db_insert('users', $data + ['slug' => unique_slug('users', slugify($form['name']) ?: 'usuario'), 'created_at' => now()]);
            audit('user_create', 'user', $id, $form['email'] . ' (' . role_label($role) . ')');
        }
        cache_flush();
        flash('success', $target ? 'Usuário atualizado.' : 'Usuário criado.');
        redirect(admin_url('users.php'));
    }
}

admin_header($target ? 'Editar usuário' : 'Novo usuário', 'users', ['back' => [admin_url('users.php'), 'Todos os usuários']]);
?>
<form method="post" class="card box form-narrow" autocomplete="off">
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
  <?php if ($errors): ?><div class="alert alert--danger" role="alert"><?= icon('alert', 18) ?><div><?= implode('<br>', array_map('e', $errors)) ?></div></div><?php endif; ?>
  <?php if ($isSelf): ?><div class="alert alert--info"><?= icon('info', 18) ?><div>Esta é a sua conta. Por segurança, você não pode alterar o próprio papel nem o próprio status.</div></div><?php endif; ?>

  <div class="field-row">
    <div class="field"><label class="label" for="name">Nome</label><input class="input" id="name" name="name" value="<?= e($form['name']) ?>" maxlength="100" required></div>
    <div class="field"><label class="label" for="email">E-mail</label><input class="input" id="email" type="email" name="email" value="<?= e($form['email']) ?>" maxlength="190" required></div>
  </div>
  <div class="field-row">
    <div class="field"><label class="label" for="role">Papel</label>
      <select class="select" id="role" name="role"<?= $isSelf ? ' disabled' : '' ?>>
        <?php foreach (roles() as $key => $label): ?><option value="<?= $key ?>"<?= $form['role'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field"><label class="label" for="status">Status</label>
      <select class="select" id="status" name="status"<?= $isSelf ? ' disabled' : '' ?>>
        <option value="active"<?= $form['status'] === 'active' ? ' selected' : '' ?>>Ativo</option>
        <option value="blocked"<?= $form['status'] === 'blocked' ? ' selected' : '' ?>>Bloqueado</option>
      </select></div>
  </div>
  <div class="field"><label class="label" for="password"><?= $target ? 'Nova senha' : 'Senha' ?><?= $target ? ' <small>(deixe em branco para manter)</small>' : '' ?></label>
    <input class="input" id="password" type="password" name="password" minlength="8" autocomplete="new-password"<?= $target ? '' : ' required' ?>>
    <p class="hint">Mínimo de 8 caracteres. Ao trocar a senha, as sessões abertas desse usuário são encerradas.</p></div>
  <div class="field"><label class="label" for="bio">Biografia</label><textarea class="textarea" id="bio" name="bio" rows="3" maxlength="600"><?= e((string) $form['bio']) ?></textarea></div>
  <div class="box__actions box__actions--row">
    <button class="btn btn--primary" type="submit"><?= icon('check', 18) ?> Salvar</button>
    <a class="btn btn--ghost" href="<?= e(admin_url('users.php')) ?>">Cancelar</a>
  </div>
</form>
<?php
admin_footer();
