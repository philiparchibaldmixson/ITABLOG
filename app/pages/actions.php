<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

/** Trata todos os POST do site público. Toda ação exige token CSRF. */
function handle_public_action(): void
{
    csrf_check();
    $action = post('_action');
    $back = safe_next(post('_back'), url());
    $user = current_user();

    switch ($action) {
        case 'login':
            if ($user) {
                redirect($back);
            }
            $error = login_with_throttle(post('email'), post_raw('password'));
            if ($error !== '') {
                flash('danger', $error);
                $_SESSION['old_email'] = str_limit(post('email'), 190);
                redirect(url('entrar', post('_back') !== '' ? ['next' => $back] : []));
            }
            flash('success', 'Bem-vindo de volta, ' . current_user()['name'] . '!');
            redirect($back);
            // no break

        case 'logout':
            if ($user) {
                audit('logout', 'user', (int) $user['id']);
                logout_user();
                flash('info', 'Você saiu da sua conta.');
            }
            redirect(url());
            // no break

        case 'register':
            action_register($user);
            // no break

        case 'comment':
            action_comment($user);
            // no break

        case 'favorite':
            action_favorite($user, $back);
            // no break

        case 'newsletter':
            if (post('website') === '' && !rate_limited('newsletter', 5, 3600)) {
                $email = strtolower(post('email'));
                if (!is_email($email)) {
                    flash('danger', 'Informe um e-mail válido para assinar a newsletter.');
                    redirect($back);
                }
                q(
                    "INSERT INTO #_subscribers (email, token, status, ip, created_at) VALUES (?, ?, 'active', ?, ?)
                     ON DUPLICATE KEY UPDATE status = 'active'",
                    [$email, bin2hex(random_bytes(16)), client_ip(), now()]
                );
            }
            flash('success', 'Inscrição confirmada! Você receberá nossas novidades por e-mail.');
            redirect($back);
            // no break

        case 'contact':
            action_contact($back);
            // no break

        case 'profile':
            if (!$user) {
                redirect(url('entrar'));
            }
            $errors = profile_update($user);
            if ($errors) {
                flash('danger', implode(' ', $errors));
            } else {
                flash('success', 'Perfil atualizado.');
            }
            redirect(url('conta'));
            // no break

        default:
            abort(400, 'Ação desconhecida.');
    }
}

function action_register(?array $user): void
{
    if ($user) {
        redirect(url('conta'));
    }
    if (!setting_on('registration_enabled')) {
        abort(403, 'O cadastro de novas contas está desativado.');
    }
    $name = post('name');
    $email = strtolower(post('email'));
    $pass = post_raw('password');
    $_SESSION['old_register'] = ['name' => str_limit($name, 100), 'email' => str_limit($email, 190)];
    $error = '';
    if (post('website') !== '') {
        $error = 'Não foi possível concluir o cadastro.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $error = 'Informe seu nome (de 2 a 100 caracteres).';
    } elseif (!is_email($email)) {
        $error = 'Informe um e-mail válido.';
    } elseif (($pe = password_error($pass)) !== '') {
        $error = $pe;
    } elseif ($pass !== post_raw('password2')) {
        $error = 'A confirmação da senha não confere.';
    } elseif (rate_limited('register', 5, 3600)) {
        $error = 'Muitos cadastros a partir deste endereço. Tente novamente mais tarde.';
    } elseif (db_val('SELECT COUNT(*) FROM #_users WHERE email = ?', [$email])) {
        $error = 'Não foi possível criar a conta com esses dados. Se você já tem cadastro, faça login.';
    }
    if ($error !== '') {
        flash('danger', $error);
        redirect(url('cadastro'));
    }
    $id = db_insert('users', [
        'name' => $name, 'slug' => unique_slug('users', slugify($name) ?: 'leitor'), 'email' => $email,
        'password_hash' => password_hash($pass, PASSWORD_DEFAULT), 'role' => 'reader', 'created_at' => now(), 'updated_at' => now(),
    ]);
    unset($_SESSION['old_register']);
    login_user(db_row('SELECT * FROM #_users WHERE id = ?', [$id]));
    audit('register', 'user', $id);
    flash('success', 'Conta criada! Agora você pode comentar e favoritar artigos.');
    redirect(safe_next(post('_back'), url('conta')));
}

function action_comment(?array $user): void
{
    $post = db_row('SELECT id, slug, status, published_at, allow_comments FROM #_posts WHERE id = ?', [(int) post('post_id')]);
    if (!$post || !post_is_public($post)) {
        abort(404);
    }
    $to = url('post', ['slug' => $post['slug']]) . '#comentarios';
    if (!comments_open($post)) {
        flash('danger', 'Os comentários estão fechados neste artigo.');
        redirect($to);
    }
    if (!$user && !setting_on('comments_guest')) {
        flash('info', 'Entre na sua conta para comentar.');
        redirect(url('entrar', ['next' => url('post', ['slug' => $post['slug']])]));
    }
    $content = trim((string) preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', post('content'))));
    $name = $user ? $user['name'] : post('name');
    $email = $user ? $user['email'] : strtolower(post('email'));
    $_SESSION['old_comment'] = str_limit($content, 2000);

    if (post('website') !== '') {
        // Honeypot preenchido: finge sucesso e descarta.
        unset($_SESSION['old_comment']);
        flash('success', 'Comentário enviado! Ele será publicado após a moderação.');
        redirect($to);
    }
    $error = '';
    if (mb_strlen($content) < 3 || mb_strlen($content) > 2000) {
        $error = 'O comentário deve ter entre 3 e 2000 caracteres.';
    } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $error = 'Informe seu nome.';
    } elseif (!is_email($email)) {
        $error = 'Informe um e-mail válido (ele não será publicado).';
    } elseif (rate_limited('comment', 5, 600)) {
        $error = 'Você comentou várias vezes em pouco tempo. Aguarde alguns minutos.';
    }
    if ($error !== '') {
        flash('danger', $error);
        redirect($to);
    }

    $parentId = null;
    $parent = db_row("SELECT id, parent_id FROM #_comments WHERE id = ? AND post_id = ? AND status = 'approved'", [(int) post('parent_id'), (int) $post['id']]);
    if ($parent) {
        // Um nível de aninhamento: resposta a uma resposta sobe para o comentário raiz.
        $parentId = (int) ($parent['parent_id'] ?: $parent['id']);
    }
    $approved = $user && (can($user, 'comments.moderate') || !setting_on('comments_moderation'));
    $id = db_insert('comments', [
        'post_id' => (int) $post['id'], 'parent_id' => $parentId, 'user_id' => $user ? (int) $user['id'] : null,
        'author_name' => $name, 'author_email' => $email, 'content' => $content,
        'status' => $approved ? 'approved' : 'pending', 'ip' => client_ip(), 'created_at' => now(),
    ]);
    unset($_SESSION['old_comment']);
    flash('success', $approved ? 'Comentário publicado!' : 'Comentário enviado! Ele será publicado após a moderação.');
    redirect($approved ? url('post', ['slug' => $post['slug']]) . '#comentario-' . $id : $to);
}

function action_favorite(?array $user, string $back): void
{
    if (!$user) {
        if (is_ajax()) {
            json_out(['ok' => false, 'login' => url('entrar', ['next' => $back])], 401);
        }
        redirect(url('entrar', ['next' => $back]));
    }
    $postId = (int) post('post_id');
    $exists = db_val("SELECT COUNT(*) FROM #_posts WHERE id = ? AND status = 'published'", [$postId]);
    if (!$exists) {
        abort(404);
    }
    $removed = db_delete('favorites', 'user_id = ? AND post_id = ?', [(int) $user['id'], $postId]);
    if (!$removed) {
        q('INSERT INTO #_favorites (user_id, post_id, created_at) VALUES (?, ?, ?)', [(int) $user['id'], $postId, now()]);
    }
    $msg = $removed ? 'Removido dos favoritos.' : 'Salvo nos seus favoritos.';
    if (is_ajax()) {
        json_out(['ok' => true, 'favorited' => !$removed, 'message' => $msg]);
    }
    flash('success', $msg);
    redirect($back);
}

function action_contact(string $back): void
{
    $in = ['name' => post('name'), 'email' => strtolower(post('email')), 'subject' => post('subject'), 'message' => post('message')];
    if (post('website') !== '') {
        flash('success', 'Mensagem enviada! Responderemos em breve.');
        redirect($back);
    }
    $error = '';
    if (mb_strlen($in['name']) < 2 || mb_strlen($in['name']) > 100) {
        $error = 'Informe seu nome.';
    } elseif (!is_email($in['email'])) {
        $error = 'Informe um e-mail válido.';
    } elseif (mb_strlen($in['subject']) < 3 || mb_strlen($in['subject']) > 200) {
        $error = 'Informe o assunto da mensagem.';
    } elseif (mb_strlen($in['message']) < 10 || mb_strlen($in['message']) > 5000) {
        $error = 'A mensagem deve ter entre 10 e 5000 caracteres.';
    } elseif (rate_limited('contact', 3, 3600)) {
        $error = 'Você já enviou várias mensagens. Tente novamente mais tarde.';
    }
    if ($error !== '') {
        $_SESSION['old_contact'] = $in;
        flash('danger', $error);
        redirect($back);
    }
    unset($_SESSION['old_contact']);
    db_insert('contact_messages', $in + ['ip' => client_ip(), 'created_at' => now()]);
    $to = setting('contact_email');
    if ($to !== '') {
        send_mail($to, 'Nova mensagem de contato: ' . str_limit($in['subject'], 80),
            '<p><strong>' . e($in['name']) . '</strong> (' . e($in['email']) . ') escreveu:</p><p>' . nl2br(e($in['message'])) . '</p>');
    }
    flash('success', 'Mensagem enviada! Responderemos em breve.');
    redirect($back);
}
