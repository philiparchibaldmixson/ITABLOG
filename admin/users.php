<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard('users.manage');

if (is_post()) {
    $do = post('do');
    $target = db_row('SELECT * FROM #_users WHERE id = ?', [(int) post('id')]);
    if (!$target) {
        abort(404);
    }
    $isSelf = (int) $target['id'] === (int) $user['id'];
    $lastAdmin = $target['role'] === 'admin' && $target['status'] === 'active' && active_admin_count() <= 1;

    if ($isSelf) {
        flash('danger', 'Você não pode bloquear nem excluir a própria conta.');
    } elseif ($lastAdmin && in_array($do, ['block', 'delete'], true)) {
        flash('danger', 'Este é o último administrador ativo. Promova outro usuário antes.');
    } elseif ($do === 'block' || $do === 'unblock') {
        db_update('users', ['status' => $do === 'block' ? 'blocked' : 'active', 'updated_at' => now()], 'id = ?', [(int) $target['id']]);
        audit('user_' . $do, 'user', (int) $target['id'], $target['email']);
        flash('success', $do === 'block' ? 'Usuário bloqueado. As sessões dele foram encerradas.' : 'Usuário desbloqueado.');
    } elseif ($do === 'delete') {
        db_tx(function () use ($target, $user) {
            // Os posts não se perdem: passam para o administrador que está excluindo.
            db_update('posts', ['author_id' => (int) $user['id']], 'author_id = ?', [(int) $target['id']]);
            db_delete('users', 'id = ?', [(int) $target['id']]);
        });
        avatar_delete($target['avatar']);
        audit('user_delete', 'user', (int) $target['id'], $target['email']);
        cache_flush();
        flash('success', 'Usuário excluído. Os posts dele agora pertencem a você.');
    }
    redirect(self_url());
}

$state = list_state(['name', 'role', 'created', 'login'], 'name', 'asc');
$role = isset(roles()[get('role')]) ? get('role') : '';
$where = [];
$params = [];
if ($state['q'] !== '') {
    $like = like_escape($state['q']);
    $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like);
}
if ($role !== '') {
    $where[] = 'u.role = ?';
    $params[] = $role;
}
$sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$pg = paginate((int) db_val('SELECT COUNT(*) FROM #_users u' . $sql, $params), 15, $state['page']);
$cols = ['name' => 'u.name', 'role' => 'u.role', 'created' => 'u.created_at', 'login' => 'u.last_login_at'];
$rows = db_all(
    'SELECT u.*, (SELECT COUNT(*) FROM #_posts p WHERE p.author_id = u.id) AS posts FROM #_users u' . $sql
    . ' ORDER BY ' . $cols[$state['sort']] . ($state['dir'] === 'asc' ? ' ASC' : ' DESC') . ', u.id ASC LIMIT ? OFFSET ?',
    array_merge($params, [$pg['per'], $pg['offset']])
);
$admins = active_admin_count();

admin_header('Usuários', 'users', [
    'subtitle' => 'Contas e papéis de acesso. Só administradores gerenciam usuários.',
    'actions' => '<a class="btn btn--primary" href="' . e(admin_url('user-edit.php')) . '">' . icon('plus', 18) . ' Novo usuário</a>',
]);
echo search_toolbar($state, 'Buscar por nome ou e-mail…', select_html('role', roles(), $role, 'Papel', 'Todos os papéis'));
?>
<?php if ($rows): ?>
<div class="table-wrap card">
  <table class="table">
    <thead><tr>
      <?= sort_th('Usuário', 'name', $state) ?><?= sort_th('Papel', 'role', $state) ?>
      <th scope="col" class="hide-sm">Status</th><th scope="col" class="hide-md num">Posts</th>
      <?= sort_th('Último acesso', 'login', $state, 'hide-md') ?>
      <th scope="col" class="actions-col"><span class="sr-only">Ações</span></th>
    </tr></thead>
    <tbody>
      <?php foreach ($rows as $u):
          $isSelf = (int) $u['id'] === (int) $user['id'];
          $locked = $isSelf || ($u['role'] === 'admin' && $u['status'] === 'active' && $admins <= 1); ?>
      <tr>
        <td><div class="user-cell"><?= avatar_html($u, 36) ?><div>
          <a class="table__title" href="<?= e(admin_url('user-edit.php', ['id' => $u['id']])) ?>"><?= e($u['name']) ?></a><?= $isSelf ? ' <span class="badge">Você</span>' : '' ?>
          <small class="muted"><?= e($u['email']) ?></small></div></div></td>
        <td><span class="badge badge--<?= $u['role'] === 'admin' ? 'brand' : ($u['role'] === 'reader' ? 'neutral' : 'info') ?>"><?= e(role_label($u['role'])) ?></span></td>
        <td class="hide-sm"><?= status_badge($u['status']) ?></td>
        <td class="hide-md num"><?= (int) $u['posts'] ?></td>
        <td class="hide-md muted"><?= $u['last_login_at'] ? e(time_ago($u['last_login_at'])) : 'Nunca' ?></td>
        <td class="actions-col"><div class="row-actions">
          <a class="icon-btn icon-btn--sm" href="<?= e(admin_url('user-edit.php', ['id' => $u['id']])) ?>" aria-label="Editar" title="Editar"><?= icon('edit', 18) ?></a>
          <?php if (!$locked): ?>
            <?php if ($u['status'] === 'active'): ?>
            <?= post_button('block', (int) $u['id'], 'Bloquear', 'lock', ['confirm' => $u['name'] . ' não poderá mais entrar no site até ser desbloqueado.', 'ok' => 'Bloquear']) ?>
            <?php else: ?>
            <?= post_button('unblock', (int) $u['id'], 'Desbloquear', 'check') ?>
            <?php endif; ?>
            <?= post_button('delete', (int) $u['id'], 'Excluir', 'trash', ['confirm' => 'A conta de ' . $u['name'] . ' será excluída. Os ' . (int) $u['posts'] . ' posts dela passarão para você.', 'ok' => 'Excluir usuário']) ?>
          <?php endif; ?>
        </div></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?= list_pagination($pg) ?>
<?php else: ?>
<?= admin_empty('Nenhum usuário encontrado', 'Ajuste a busca ou o filtro de papel.') ?>
<?php endif; ?>

<section class="card box roles-help" aria-labelledby="roles-title">
  <h2 class="box__title" id="roles-title">O que cada papel pode fazer</h2>
  <dl class="roles-list">
    <div><dt>Administrador</dt><dd>Tudo: usuários, configurações, menus, páginas, auditoria e backup, além de todo o conteúdo.</dd></div>
    <div><dt>Editor</dt><dd>Cria, edita, publica e exclui qualquer post; gerencia categorias, tags, mídia e comentários.</dd></div>
    <div><dt>Autor</dt><dd>Escreve, edita e publica os próprios posts; envia imagens.</dd></div>
    <div><dt>Colaborador</dt><dd>Escreve rascunhos e envia para revisão. Não publica nem envia imagens.</dd></div>
    <div><dt>Leitor</dt><dd>Conta pública: comenta, favorita posts e edita o próprio perfil. Não acessa o painel.</dd></div>
  </dl>
</section>
<?php
admin_footer();
