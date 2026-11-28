<?php
define('ITABLOG', 1);
define('ITABLOG_INSTALLER', 1);
require __DIR__ . '/app/bootstrap.php';
require ITB_APP . '/core/schema.php';

function install_page(string $title, string $body, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . e($title) . ' · ITABLOG</title>'
        . '<link rel="icon" href="' . e(img_url('favicon.svg')) . '" type="image/svg+xml">'
        . '<link rel="stylesheet" href="' . e(asset_url('admin.css')) . '"></head>'
        . '<body class="auth"><main class="auth__card auth__card--wide"><div class="auth__brand">' . brand_logo(40) . '</div>' . $body . '</main></body></html>';
    exit;
}

// Instalação concluída: o instalador se recusa a rodar de novo.
if (is_installed()) {
    install_page(
        'Instalador bloqueado',
        '<h1 class="auth__title">Instalador bloqueado</h1>'
        . '<div class="alert alert--warning">' . icon('lock', 18) . '<div>O ITABLOG já está instalado. Por segurança, este instalador não pode ser executado novamente. <strong>Apague o arquivo <code>install.php</code> do servidor.</strong></div></div>'
        . '<p class="auth__foot"><a class="btn btn--primary" href="' . e(base_path() . '/') . '">Ir para o site</a></p>',
        403
    );
}

session_boot();
send_security_headers();

$detectedUrl = base_url();
$timezones = [
    'America/Sao_Paulo' => 'Brasília (São Paulo)', 'America/Manaus' => 'Manaus', 'America/Belem' => 'Belém', 'America/Fortaleza' => 'Fortaleza',
    'America/Recife' => 'Recife', 'America/Bahia' => 'Salvador', 'America/Cuiaba' => 'Cuiabá', 'America/Campo_Grande' => 'Campo Grande',
    'America/Porto_Velho' => 'Porto Velho', 'America/Boa_Vista' => 'Boa Vista', 'America/Rio_Branco' => 'Rio Branco', 'America/Noronha' => 'Fernando de Noronha',
    'Europe/Lisbon' => 'Lisboa', 'UTC' => 'UTC',
];

$checks = [
    ['PHP 7.4 ou superior (atual: ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '7.4.0', '>=')],
    ['Extensão pdo_mysql', extension_loaded('pdo_mysql')],
    ['Extensão mbstring', extension_loaded('mbstring')],
    ['Extensão gd', extension_loaded('gd')],
    ['Extensão fileinfo', extension_loaded('fileinfo')],
    ['Extensão json', function_exists('json_encode')],
    ['Pasta app/ com permissão de escrita', is_writable(ITB_APP)],
    ['Pasta app/cache/ com permissão de escrita', is_writable(ITB_APP . '/cache')],
    ['Pasta app/logs/ com permissão de escrita', is_writable(ITB_APP . '/logs')],
    ['Pasta uploads/ com permissão de escrita', is_writable(ITB_UPLOADS)],
];
$ready = !in_array(false, array_column($checks, 1), true);

$in = [
    'db_host' => 'localhost', 'db_port' => '3306', 'db_name' => '', 'db_user' => '', 'db_prefix' => 'itb_',
    'site_name' => 'ITABLOG', 'base_url' => $detectedUrl, 'timezone' => 'America/Sao_Paulo',
    'admin_name' => '', 'admin_email' => '', 'demo' => '1',
];
$errors = [];

if (is_post() && $ready) {
    csrf_check();
    foreach ($in as $k => $v) {
        $in[$k] = post($k);
    }
    $dbPass = post_raw('db_pass');
    $adminPass = post_raw('admin_pass');

    if ($in['db_host'] === '' || !preg_match('/^[a-zA-Z0-9.\-_:\[\]]+$/', $in['db_host'])) {
        $errors[] = 'Informe um host de banco válido (em geral, "localhost").';
    }
    $port = (int) $in['db_port'];
    if ($port < 1 || $port > 65535) {
        $errors[] = 'Porta do banco inválida.';
    }
    if (!preg_match('/^[A-Za-z0-9_$\-]{1,64}$/', $in['db_name'])) {
        $errors[] = 'Informe o nome do banco de dados (letras, números, "_" e "-").';
    }
    if ($in['db_user'] === '') {
        $errors[] = 'Informe o usuário do banco de dados.';
    }
    if (!preg_match('/^[A-Za-z0-9_]{0,20}$/', $in['db_prefix'])) {
        $errors[] = 'O prefixo aceita apenas letras, números e "_" (até 20 caracteres).';
    }
    if ($in['site_name'] === '' || mb_strlen($in['site_name']) > 60) {
        $errors[] = 'Informe o nome do site (até 60 caracteres).';
    }
    $baseUrl = rtrim($in['base_url'], '/');
    if ($baseUrl !== '' && clean_http_url($baseUrl) === '') {
        $errors[] = 'A URL base deve começar com http:// ou https://.';
    }
    if (!isset($timezones[$in['timezone']])) {
        $in['timezone'] = 'America/Sao_Paulo';
    }
    if (mb_strlen($in['admin_name']) < 2 || mb_strlen($in['admin_name']) > 100) {
        $errors[] = 'Informe o nome do administrador.';
    }
    if (!is_email($in['admin_email'])) {
        $errors[] = 'Informe um e-mail válido para o administrador.';
    }
    if (($pe = password_error($adminPass)) !== '') {
        $errors[] = $pe;
    } elseif ($adminPass !== post_raw('admin_pass2')) {
        $errors[] = 'A confirmação da senha não confere.';
    }

    if (!$errors) {
        try {
            db_connect($in['db_host'], $port, $in['db_name'], $in['db_user'], $dbPass);
        } catch (PDOException $ex) {
            $code = (int) $ex->getCode();
            if ($code === 1049) {
                // Banco inexistente: tenta criar (na HostGator isso deve ser feito pelo cPanel).
                try {
                    $tmp = db_connect($in['db_host'], $port, '', $in['db_user'], $dbPass);
                    $tmp->exec('CREATE DATABASE `' . $in['db_name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                } catch (PDOException $ex2) {
                    $errors[] = 'O banco "' . $in['db_name'] . '" não existe e não pôde ser criado automaticamente. Crie-o no cPanel (MySQL® Databases) e tente de novo.';
                }
            } elseif ($code === 1045 || $code === 1044) {
                $errors[] = 'Acesso negado pelo MySQL. Confira usuário, senha e se o usuário tem permissão no banco.';
            } else {
                $errors[] = 'Não foi possível conectar ao MySQL em "' . $in['db_host'] . '". Confira o host e a porta.';
            }
        }
    }

    if (!$errors) {
        $GLOBALS['itb_config'] = [
            'installed' => false,
            'db' => ['host' => $in['db_host'], 'port' => $port, 'name' => $in['db_name'], 'user' => $in['db_user'], 'pass' => $dbPass, 'prefix' => $in['db_prefix']],
            'base_url' => ($baseUrl !== '' && $baseUrl !== rtrim($detectedUrl, '/')) ? $baseUrl : '',
            'secret' => bin2hex(random_bytes(32)),
            'timezone' => $in['timezone'],
            'debug' => false,
        ];
        date_default_timezone_set($in['timezone']);
        $p = $in['db_prefix'];
        $created = [];
        try {
            $existing = db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            foreach (schema_table_names() as $t) {
                if (in_array(strtolower($p . $t), array_map('strtolower', $existing), true)) {
                    $errors[] = 'Já existem tabelas do ITABLOG com o prefixo "' . $p . '" neste banco. Use outro prefixo ou esvazie o banco.';
                    break;
                }
            }
            if (!$errors) {
                foreach (schema_sql($p) as $i => $ddl) {
                    db()->exec($ddl);
                    $created[] = schema_table_names()[$i];
                }
                $adminId = seed_base($in + ['admin_pass' => $adminPass]);
                $demoPass = '';
                if ($in['demo'] === '1') {
                    $demoPass = 'Demo-' . bin2hex(random_bytes(4));
                    seed_demo($adminId, $demoPass);
                }
                try {
                    db()->exec("ALTER TABLE `{$p}posts` ADD FULLTEXT KEY ft_search (title, excerpt, content)");
                    set_setting('fulltext', '1');
                } catch (PDOException $ftEx) {
                    app_log('install', 'FULLTEXT indisponível: ' . $ftEx->getMessage());
                }
                // Instalado por HTTPS: já nasce exigindo conexão segura (a detecção acabou de ser comprovada).
                if (is_https()) {
                    set_setting('force_https', '1');
                }
                $GLOBALS['itb_user'] = ['id' => $adminId];
                audit('install', 'system', 0, 'ITABLOG ' . ITB_VERSION . ' instalado');

                $cfg = $GLOBALS['itb_config'];
                $cfg['installed'] = true;
                $php = "<?php\nif (!defined('ITABLOG')) { http_response_code(403); exit; }\n\nreturn " . var_export($cfg, true) . ";\n";
                if (@file_put_contents(ITB_APP . '/config.php', $php, LOCK_EX) === false) {
                    throw new RuntimeException('Não foi possível gravar app/config.php. Dê permissão de escrita à pasta app/.');
                }
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate(ITB_APP . '/config.php', true);
                }
                // Na raiz do domínio, deixa um robots.txt estático (o único lugar que os buscadores consultam).
                if (base_path() === '' && !is_file(ITB_ROOT . '/robots.txt')) {
                    @file_put_contents(ITB_ROOT . '/robots.txt', robots_body());
                }
                cache_flush();
                unset($_SESSION['csrf']);

                $demoBox = '';
                if ($demoPass !== '') {
                    $demoBox = '<div class="alert alert--info">' . icon('users', 18) . '<div><strong>Contas de demonstração</strong> (senha de todas: <code>' . e($demoPass) . '</code>)<br>'
                        . 'editor@example.com · autor@example.com · colaborador@example.com · leitor@example.com<br>'
                        . '<small>Anote agora: esta senha não será exibida de novo. Troque-a ou remova essas contas antes de divulgar o site.</small></div></div>';
                }
                install_page(
                    'Instalação concluída',
                    '<h1 class="auth__title">Tudo pronto!</h1><p class="auth__sub">O ' . e($in['site_name']) . ' foi instalado com sucesso.</p>'
                    . '<div class="alert alert--success">' . icon('check', 18) . '<div>Banco de dados criado, administrador cadastrado e configuração gravada em <code>app/config.php</code>.</div></div>'
                    . $demoBox
                    . '<div class="alert alert--warning">' . icon('alert', 18) . '<div><strong>Último passo:</strong> apague o arquivo <code>install.php</code> do servidor. Ele já está bloqueado, mas não deve permanecer publicado.</div></div>'
                    . '<div class="auth__actions"><a class="btn btn--primary" href="' . e(base_path() . '/admin/login.php') . '">Entrar no painel</a>'
                    . '<a class="btn btn--ghost" href="' . e(base_path() . '/') . '">Ver o site</a></div>'
                );
            }
        } catch (Throwable $ex) {
            app_log('install', $ex->getMessage());
            if ($created) {
                try {
                    db()->exec('SET FOREIGN_KEY_CHECKS = 0');
                    foreach ($created as $t) {
                        db()->exec("DROP TABLE IF EXISTS `{$p}{$t}`");
                    }
                    db()->exec('SET FOREIGN_KEY_CHECKS = 1');
                } catch (Throwable $ignored) {
                }
            }
            $errors[] = 'A instalação falhou e foi desfeita. Detalhe técnico: ' . str_limit($ex->getMessage(), 220);
        }
    }
}

$f = function (string $k) use ($in): string {
    return e($in[$k]);
};

$body = '<h1 class="auth__title">Instalação</h1><p class="auth__sub">Configure o banco de dados e crie a conta de administrador.</p>';

$body .= '<ul class="checklist">';
foreach ($checks as $c) {
    $body .= '<li class="' . ($c[1] ? 'is-ok' : 'is-bad') . '">' . icon($c[1] ? 'check' : 'x', 16) . '<span>' . e($c[0]) . '</span></li>';
}
$body .= '</ul>';

if (!$ready) {
    $body .= '<div class="alert alert--danger">' . icon('alert', 18) . '<div>O servidor não atende a todos os requisitos. Corrija os itens marcados (permissão 755 nas pastas indicadas, em geral) e recarregue esta página.</div></div>';
    install_page('Instalação', $body);
}

if ($errors) {
    $body .= '<div class="alert alert--danger" role="alert">' . icon('alert', 18) . '<div>' . implode('<br>', array_map('e', $errors)) . '</div></div>';
}

$tzOptions = '';
foreach ($timezones as $id => $label) {
    $tzOptions .= '<option value="' . e($id) . '"' . ($in['timezone'] === $id ? ' selected' : '') . '>' . e($label) . '</option>';
}

$body .= '<form method="post" class="form" autocomplete="off" novalidate>' . csrf_field()
    . '<fieldset class="fieldset"><legend>1. Banco de dados MySQL</legend>'
    . '<p class="hint">Na HostGator, crie o banco e o usuário em <strong>cPanel → MySQL® Databases</strong> e associe um ao outro com todos os privilégios.</p>'
    . '<div class="field-row"><div class="field"><label class="label" for="db_host">Host</label><input class="input" id="db_host" name="db_host" value="' . $f('db_host') . '" required></div>'
    . '<div class="field"><label class="label" for="db_port">Porta</label><input class="input" id="db_port" name="db_port" inputmode="numeric" value="' . $f('db_port') . '" required></div></div>'
    . '<div class="field-row"><div class="field"><label class="label" for="db_name">Nome do banco</label><input class="input" id="db_name" name="db_name" value="' . $f('db_name') . '" placeholder="usuario_itablog" required></div>'
    . '<div class="field"><label class="label" for="db_prefix">Prefixo das tabelas</label><input class="input" id="db_prefix" name="db_prefix" value="' . $f('db_prefix') . '"></div></div>'
    . '<div class="field-row"><div class="field"><label class="label" for="db_user">Usuário</label><input class="input" id="db_user" name="db_user" value="' . $f('db_user') . '" required></div>'
    . '<div class="field"><label class="label" for="db_pass">Senha</label><input class="input" type="password" id="db_pass" name="db_pass" autocomplete="new-password"></div></div>'
    . '</fieldset>'
    . '<fieldset class="fieldset"><legend>2. Site</legend>'
    . '<div class="field-row"><div class="field"><label class="label" for="site_name">Nome do site</label><input class="input" id="site_name" name="site_name" value="' . $f('site_name') . '" required></div>'
    . '<div class="field"><label class="label" for="timezone">Fuso horário</label><select class="select" id="timezone" name="timezone">' . $tzOptions . '</select></div></div>'
    . '<div class="field"><label class="label" for="base_url">URL base</label><input class="input" id="base_url" name="base_url" value="' . $f('base_url') . '">'
    . '<p class="hint">Detectada automaticamente. Mantenha como está para o site continuar funcionando se a pasta ou o domínio mudarem.</p></div>'
    . '</fieldset>'
    . '<fieldset class="fieldset"><legend>3. Administrador</legend>'
    . '<div class="field-row"><div class="field"><label class="label" for="admin_name">Nome</label><input class="input" id="admin_name" name="admin_name" value="' . $f('admin_name') . '" required></div>'
    . '<div class="field"><label class="label" for="admin_email">E-mail</label><input class="input" type="email" id="admin_email" name="admin_email" value="' . $f('admin_email') . '" required></div></div>'
    . '<div class="field-row"><div class="field"><label class="label" for="admin_pass">Senha</label><input class="input" type="password" id="admin_pass" name="admin_pass" minlength="8" autocomplete="new-password" required><p class="hint">Mínimo de 8 caracteres.</p></div>'
    . '<div class="field"><label class="label" for="admin_pass2">Confirmar senha</label><input class="input" type="password" id="admin_pass2" name="admin_pass2" minlength="8" autocomplete="new-password" required></div></div>'
    . '</fieldset>'
    . '<label class="check"><input type="hidden" name="demo" value="0"><input type="checkbox" name="demo" value="1"' . ($in['demo'] === '1' ? ' checked' : '') . '><span>Incluir conteúdo de demonstração (posts, categorias, tags e um usuário de cada papel)</span></label>'
    . '<button class="btn btn--primary btn--lg btn--block" type="submit">Instalar o ITABLOG</button>'
    . '</form>';

install_page('Instalação', $body);
