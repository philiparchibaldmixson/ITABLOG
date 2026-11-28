<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

function schema_table_names(): array
{
    return [
        'users', 'categories', 'tags', 'media', 'posts', 'post_revisions', 'post_tag', 'pages', 'comments', 'subscribers',
        'contact_messages', 'settings', 'menus', 'audit_log', 'rate_limits', 'password_resets', 'post_views', 'favorites',
    ];
}

/** DDL completo, na ordem exigida pelas chaves estrangeiras. $p é o prefixo já validado. */
function schema_sql(string $p): array
{
    $opt = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $ts = 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP';
    return [
        "CREATE TABLE `{$p}users` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL,
            slug VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('admin','editor','author','contributor','reader') NOT NULL DEFAULT 'reader',
            status ENUM('active','blocked') NOT NULL DEFAULT 'active',
            bio TEXT NULL,
            avatar VARCHAR(190) NULL,
            website VARCHAR(255) NULL,
            social TEXT NULL,
            last_login_at DATETIME NULL,
            created_at {$ts},
            updated_at {$ts},
            PRIMARY KEY (id),
            UNIQUE KEY uq_email (email),
            UNIQUE KEY uq_slug (slug),
            KEY idx_role (role, status)
        ){$opt}",

        "CREATE TABLE `{$p}categories` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(80) NOT NULL,
            slug VARCHAR(100) NOT NULL,
            description VARCHAR(300) NULL,
            color CHAR(7) NOT NULL DEFAULT '#0F766E',
            sort INT NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY uq_slug (slug)
        ){$opt}",

        "CREATE TABLE `{$p}tags` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(60) NOT NULL,
            slug VARCHAR(80) NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_slug (slug)
        ){$opt}",

        "CREATE TABLE `{$p}media` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NULL,
            path VARCHAR(190) NOT NULL,
            variants VARCHAR(40) NOT NULL DEFAULT '',
            mime VARCHAR(40) NOT NULL,
            width INT UNSIGNED NOT NULL DEFAULT 0,
            height INT UNSIGNED NOT NULL DEFAULT 0,
            size INT UNSIGNED NOT NULL DEFAULT 0,
            title VARCHAR(190) NOT NULL DEFAULT '',
            alt VARCHAR(255) NOT NULL DEFAULT '',
            created_at {$ts},
            PRIMARY KEY (id),
            UNIQUE KEY uq_path (path),
            KEY idx_user (user_id),
            CONSTRAINT `{$p}fk_media_user` FOREIGN KEY (user_id) REFERENCES `{$p}users` (id) ON DELETE SET NULL
        ){$opt}",

        "CREATE TABLE `{$p}posts` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            author_id INT UNSIGNED NOT NULL,
            category_id INT UNSIGNED NULL,
            cover_id INT UNSIGNED NULL,
            title VARCHAR(200) NOT NULL,
            slug VARCHAR(190) NOT NULL,
            excerpt VARCHAR(500) NULL,
            content MEDIUMTEXT NOT NULL,
            status ENUM('draft','review','scheduled','published','archived') NOT NULL DEFAULT 'draft',
            featured TINYINT(1) NOT NULL DEFAULT 0,
            allow_comments TINYINT(1) NOT NULL DEFAULT 1,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            reading_time SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            meta_title VARCHAR(200) NULL,
            meta_description VARCHAR(300) NULL,
            published_at DATETIME NULL,
            created_at {$ts},
            updated_at {$ts},
            PRIMARY KEY (id),
            UNIQUE KEY uq_slug (slug),
            KEY idx_status_date (status, published_at),
            KEY idx_author (author_id, status),
            KEY idx_category (category_id, status, published_at),
            KEY idx_cover (cover_id),
            CONSTRAINT `{$p}fk_posts_author` FOREIGN KEY (author_id) REFERENCES `{$p}users` (id),
            CONSTRAINT `{$p}fk_posts_category` FOREIGN KEY (category_id) REFERENCES `{$p}categories` (id) ON DELETE SET NULL,
            CONSTRAINT `{$p}fk_posts_cover` FOREIGN KEY (cover_id) REFERENCES `{$p}media` (id) ON DELETE SET NULL
        ){$opt}",

        "CREATE TABLE `{$p}post_revisions` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NULL,
            title VARCHAR(200) NOT NULL,
            excerpt VARCHAR(500) NULL,
            content MEDIUMTEXT NOT NULL,
            created_at {$ts},
            PRIMARY KEY (id),
            KEY idx_post (post_id, created_at),
            CONSTRAINT `{$p}fk_rev_post` FOREIGN KEY (post_id) REFERENCES `{$p}posts` (id) ON DELETE CASCADE,
            CONSTRAINT `{$p}fk_rev_user` FOREIGN KEY (user_id) REFERENCES `{$p}users` (id) ON DELETE SET NULL
        ){$opt}",

        "CREATE TABLE `{$p}post_tag` (
            post_id INT UNSIGNED NOT NULL,
            tag_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (post_id, tag_id),
            KEY idx_tag (tag_id),
            CONSTRAINT `{$p}fk_pt_post` FOREIGN KEY (post_id) REFERENCES `{$p}posts` (id) ON DELETE CASCADE,
            CONSTRAINT `{$p}fk_pt_tag` FOREIGN KEY (tag_id) REFERENCES `{$p}tags` (id) ON DELETE CASCADE
        ){$opt}",

        "CREATE TABLE `{$p}pages` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            author_id INT UNSIGNED NULL,
            title VARCHAR(200) NOT NULL,
            slug VARCHAR(190) NOT NULL,
            content MEDIUMTEXT NOT NULL,
            template ENUM('default','contact') NOT NULL DEFAULT 'default',
            status ENUM('draft','published') NOT NULL DEFAULT 'published',
            meta_title VARCHAR(200) NULL,
            meta_description VARCHAR(300) NULL,
            created_at {$ts},
            updated_at {$ts},
            PRIMARY KEY (id),
            UNIQUE KEY uq_slug (slug),
            CONSTRAINT `{$p}fk_pages_author` FOREIGN KEY (author_id) REFERENCES `{$p}users` (id) ON DELETE SET NULL
        ){$opt}",

        "CREATE TABLE `{$p}comments` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id INT UNSIGNED NOT NULL,
            parent_id INT UNSIGNED NULL,
            user_id INT UNSIGNED NULL,
            author_name VARCHAR(100) NOT NULL,
            author_email VARCHAR(190) NOT NULL,
            content TEXT NOT NULL,
            status ENUM('pending','approved','spam') NOT NULL DEFAULT 'pending',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at {$ts},
            PRIMARY KEY (id),
            KEY idx_post (post_id, status, created_at),
            KEY idx_status (status, created_at),
            KEY idx_parent (parent_id),
            KEY idx_user (user_id),
            CONSTRAINT `{$p}fk_cm_post` FOREIGN KEY (post_id) REFERENCES `{$p}posts` (id) ON DELETE CASCADE,
            CONSTRAINT `{$p}fk_cm_parent` FOREIGN KEY (parent_id) REFERENCES `{$p}comments` (id) ON DELETE CASCADE,
            CONSTRAINT `{$p}fk_cm_user` FOREIGN KEY (user_id) REFERENCES `{$p}users` (id) ON DELETE SET NULL
        ){$opt}",

        "CREATE TABLE `{$p}subscribers` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(190) NOT NULL,
            token CHAR(32) NOT NULL,
            status ENUM('active','unsubscribed') NOT NULL DEFAULT 'active',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at {$ts},
            PRIMARY KEY (id),
            UNIQUE KEY uq_email (email),
            KEY idx_token (token)
        ){$opt}",

        "CREATE TABLE `{$p}contact_messages` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(190) NOT NULL,
            subject VARCHAR(200) NOT NULL,
            message TEXT NOT NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at {$ts},
            PRIMARY KEY (id),
            KEY idx_read (is_read, created_at)
        ){$opt}",

        "CREATE TABLE `{$p}settings` (
            name VARCHAR(64) NOT NULL,
            value TEXT NULL,
            PRIMARY KEY (name)
        ){$opt}",

        "CREATE TABLE `{$p}menus` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            location ENUM('header','footer') NOT NULL DEFAULT 'header',
            label VARCHAR(60) NOT NULL,
            url VARCHAR(255) NOT NULL,
            new_tab TINYINT(1) NOT NULL DEFAULT 0,
            sort INT NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY idx_location (location, sort)
        ){$opt}",

        "CREATE TABLE `{$p}audit_log` (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NULL,
            action VARCHAR(60) NOT NULL,
            entity VARCHAR(40) NOT NULL DEFAULT '',
            entity_id INT UNSIGNED NULL,
            details VARCHAR(500) NULL,
            ip VARCHAR(45) NOT NULL DEFAULT '',
            created_at {$ts},
            PRIMARY KEY (id),
            KEY idx_created (created_at),
            KEY idx_user (user_id),
            CONSTRAINT `{$p}fk_audit_user` FOREIGN KEY (user_id) REFERENCES `{$p}users` (id) ON DELETE SET NULL
        ){$opt}",

        "CREATE TABLE `{$p}rate_limits` (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            bucket VARCHAR(40) NOT NULL,
            ident CHAR(64) NOT NULL,
            created_at INT UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            KEY idx_lookup (bucket, ident, created_at),
            KEY idx_created (created_at)
        ){$opt}",

        "CREATE TABLE `{$p}password_resets` (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL,
            created_at {$ts},
            PRIMARY KEY (id),
            UNIQUE KEY uq_token (token_hash),
            KEY idx_user (user_id),
            CONSTRAINT `{$p}fk_pr_user` FOREIGN KEY (user_id) REFERENCES `{$p}users` (id) ON DELETE CASCADE
        ){$opt}",

        "CREATE TABLE `{$p}post_views` (
            post_id INT UNSIGNED NOT NULL,
            day DATE NOT NULL,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (post_id, day),
            KEY idx_day (day),
            CONSTRAINT `{$p}fk_pv_post` FOREIGN KEY (post_id) REFERENCES `{$p}posts` (id) ON DELETE CASCADE
        ){$opt}",

        "CREATE TABLE `{$p}favorites` (
            user_id INT UNSIGNED NOT NULL,
            post_id INT UNSIGNED NOT NULL,
            created_at {$ts},
            PRIMARY KEY (user_id, post_id),
            KEY idx_post (post_id),
            CONSTRAINT `{$p}fk_fav_user` FOREIGN KEY (user_id) REFERENCES `{$p}users` (id) ON DELETE CASCADE,
            CONSTRAINT `{$p}fk_fav_post` FOREIGN KEY (post_id) REFERENCES `{$p}posts` (id) ON DELETE CASCADE
        ){$opt}",
    ];
}

function default_settings(string $siteName, string $adminEmail): array
{
    return [
        'site_name'         => $siteName,
        'tagline'           => 'Ideias sólidas, bem contadas.',
        'description'       => 'Artigos sobre tecnologia, design, produtividade e negócios, escritos para quem gosta de aprender com profundidade.',
        'posts_per_page'    => '9',
        'comments_enabled'  => '1',
        'comments_guest'    => '1',
        'comments_moderation' => '1',
        'registration_enabled' => '1',
        'author_can_publish' => '1',
        'brand_color'       => '#0F766E',
        'logo'              => '',
        'contact_email'     => $adminEmail,
        'mail_from'         => '',
        'smtp_host'         => '',
        'smtp_port'         => '465',
        'smtp_secure'       => 'ssl',
        'smtp_user'         => '',
        'smtp_pass'         => '',
        'upload_max_mb'     => '5',
        'social_instagram'  => '',
        'social_x'          => '',
        'social_linkedin'   => '',
        'social_facebook'   => '',
        'social_youtube'    => '',
        'analytics_code'    => '',
        'footer_text'       => '',
        'fulltext'          => '0',
        'force_https'       => '0',
    ];
}

/** Estrutura mínima: ajustes, administrador, categorias, páginas e menus. */
function seed_base(array $in): int
{
    foreach (default_settings($in['site_name'], $in['admin_email']) as $k => $v) {
        db_insert('settings', ['name' => $k, 'value' => $v]);
    }
    $adminId = db_insert('users', [
        'name' => $in['admin_name'], 'slug' => unique_slug('users', slugify($in['admin_name'])), 'email' => $in['admin_email'],
        'password_hash' => password_hash($in['admin_pass'], PASSWORD_DEFAULT), 'role' => 'admin',
        'bio' => 'Responsável pelo ' . $in['site_name'] . '.', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $cats = [
        ['Tecnologia', '#0F766E', 'Código, ferramentas e a web por dentro.'],
        ['Design', '#7C3AED', 'Interfaces, tipografia e experiência de uso.'],
        ['Produtividade', '#C2410C', 'Métodos e hábitos para trabalhar melhor.'],
        ['Negócios', '#1D4ED8', 'Estratégia, conteúdo e crescimento.'],
        ['Carreira', '#BE185D', 'Aprendizado contínuo e vida profissional.'],
    ];
    foreach ($cats as $i => $c) {
        db_insert('categories', ['name' => $c[0], 'slug' => slugify($c[0]), 'color' => $c[1], 'description' => $c[2], 'sort' => $i]);
    }

    $pages = [
        ['Sobre', 'sobre', 'default', '<p>O <strong>' . e($in['site_name']) . '</strong> nasceu de uma ideia simples: publicar conteúdo sólido, bem apurado e gostoso de ler. O nome vem de <em>itá</em>, palavra tupi para “pedra” — a base firme sobre a qual se constrói.</p><h2>O que você encontra aqui</h2><p>Artigos sobre tecnologia, design, produtividade, negócios e carreira. Sem pressa e sem clickbait: preferimos um bom texto por semana a dez textos rasos por dia.</p><h2>Quem escreve</h2><p>Uma equipe pequena de editores, autores e colaboradores convidados. Todo texto passa por revisão antes de ser publicado.</p><h2>Fale com a gente</h2><p>Sugestões de pauta, correções e parcerias são bem-vindas pela <a href="index.php?p=pagina&amp;slug=contato">página de contato</a>.</p>'],
        ['Contato', 'contato', 'contact', '<p>Tem uma sugestão de pauta, encontrou um erro ou quer propor uma parceria? Escreva para nós pelo formulário abaixo. Respondemos em até dois dias úteis.</p>'],
        ['Política de Privacidade', 'privacidade', 'default', '<p>Esta política explica quais dados coletamos e como eles são usados.</p><h2>Dados que coletamos</h2><ul><li><strong>Conta:</strong> nome, e-mail e senha (armazenada apenas como hash).</li><li><strong>Comentários e contato:</strong> nome, e-mail, mensagem e endereço IP, para prevenção de abuso.</li><li><strong>Newsletter:</strong> seu e-mail, até que você cancele a inscrição.</li></ul><h2>Cookies</h2><p>Usamos um cookie de sessão, estritamente necessário para login e segurança dos formulários. A preferência de tema claro ou escuro fica guardada apenas no seu navegador.</p><h2>Seus direitos</h2><p>Você pode solicitar a correção ou a exclusão dos seus dados a qualquer momento pela <a href="index.php?p=pagina&amp;slug=contato">página de contato</a>, conforme a LGPD.</p>'],
    ];
    foreach ($pages as $pg) {
        db_insert('pages', ['author_id' => $adminId, 'title' => $pg[0], 'slug' => $pg[1], 'template' => $pg[2], 'content' => $pg[3], 'created_at' => now(), 'updated_at' => now()]);
    }

    $menus = [
        ['header', 'Início', '/'], ['header', 'Tecnologia', 'index.php?p=categoria&slug=tecnologia'], ['header', 'Design', 'index.php?p=categoria&slug=design'],
        ['header', 'Produtividade', 'index.php?p=categoria&slug=produtividade'], ['header', 'Negócios', 'index.php?p=categoria&slug=negocios'],
        ['header', 'Sobre', 'index.php?p=pagina&slug=sobre'],
        ['footer', 'Sobre', 'index.php?p=pagina&slug=sobre'], ['footer', 'Contato', 'index.php?p=pagina&slug=contato'],
        ['footer', 'Privacidade', 'index.php?p=pagina&slug=privacidade'], ['footer', 'RSS', 'feed.php'],
    ];
    foreach ($menus as $i => $m) {
        db_insert('menus', ['location' => $m[0], 'label' => $m[1], 'url' => $m[2], 'sort' => $i]);
    }
    return $adminId;
}

/** Conteúdo de demonstração: um usuário por papel, posts, tags, comentários e visitas. */
function seed_demo(int $adminId, string $demoPass): void
{
    $hash = password_hash($demoPass, PASSWORD_DEFAULT);
    $people = [
        'editor'      => ['Marina Duarte', 'editor@example.com', 'Editora-chefe. Jornalista apaixonada por texto claro e boas histórias.'],
        'author'      => ['Rafael Nogueira', 'autor@example.com', 'Desenvolvedor web e autor. Escreve sobre código, performance e segurança.'],
        'contributor' => ['Bianca Lopes', 'colaborador@example.com', 'Designer de produto e colaboradora convidada.'],
        'reader'      => ['Leitor Demo', 'leitor@example.com', ''],
    ];
    $uid = ['admin' => $adminId];
    foreach ($people as $role => $p) {
        $uid[$role] = db_insert('users', [
            'name' => $p[0], 'slug' => unique_slug('users', slugify($p[0])), 'email' => $p[1], 'password_hash' => $hash,
            'role' => $role, 'bio' => $p[2], 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $catId = [];
    foreach (db_all('SELECT id, slug FROM #_categories') as $c) {
        $catId[$c['slug']] = (int) $c['id'];
    }
    $tagId = [];
    foreach (['Blog', 'SEO', 'PHP', 'Segurança', 'Tipografia', 'Acessibilidade', 'Hábitos', 'Escrita', 'Performance', 'Interface', 'Planejamento', 'Hospedagem'] as $t) {
        $tagId[$t] = db_insert('tags', ['name' => $t, 'slug' => slugify($t)]);
    }

    foreach (demo_posts() as $i => $d) {
        $when = date('Y-m-d H:i:s', strtotime($d['when']));
        $postId = db_insert('posts', [
            'author_id' => $uid[$d['by']], 'category_id' => $catId[$d['cat']], 'title' => $d['title'], 'slug' => unique_slug('posts', slugify($d['title'])),
            'excerpt' => $d['excerpt'], 'content' => $d['content'], 'status' => $d['status'], 'featured' => $i === 0 ? 1 : 0,
            'reading_time' => reading_time($d['content']), 'published_at' => $d['status'] === 'draft' || $d['status'] === 'review' ? null : $when,
            'created_at' => $d['status'] === 'published' ? $when : now(), 'updated_at' => $d['status'] === 'published' ? $when : now(),
        ]);
        foreach ($d['tags'] as $t) {
            q('INSERT INTO #_post_tag (post_id, tag_id) VALUES (?, ?)', [$postId, $tagId[$t]]);
        }
        if ($d['status'] !== 'published') {
            continue;
        }
        $total = 0;
        for ($day = 13; $day >= 0; $day--) {
            $date = date('Y-m-d', strtotime('-' . $day . ' days'));
            if ($date < substr($when, 0, 10)) {
                continue;
            }
            $v = 8 + ((crc32($postId . $date) % 46)) + ($i === 0 ? 30 : 0);
            $total += $v;
            q('INSERT INTO #_post_views (post_id, day, views) VALUES (?, ?, ?)', [$postId, $date, $v]);
        }
        q('UPDATE #_posts SET views = ? WHERE id = ?', [$total + 40 + $i * 7, $postId]);
    }

    $first = (int) db_val("SELECT id FROM #_posts WHERE status = 'published' ORDER BY published_at DESC LIMIT 1");
    $second = (int) db_val("SELECT id FROM #_posts WHERE status = 'published' ORDER BY published_at DESC LIMIT 1 OFFSET 1");
    $c1 = db_insert('comments', ['post_id' => $first, 'user_id' => $uid['reader'], 'author_name' => 'Leitor Demo', 'author_email' => 'leitor@example.com',
        'content' => 'Excelente guia! A parte sobre definir o público antes de escrever mudou a forma como penso minhas pautas.', 'status' => 'approved', 'created_at' => date('Y-m-d H:i:s', strtotime('-20 hours'))]);
    db_insert('comments', ['post_id' => $first, 'parent_id' => $c1, 'user_id' => $uid['editor'], 'author_name' => 'Marina Duarte', 'author_email' => 'editor@example.com',
        'content' => 'Que bom que ajudou! Em breve publicamos um modelo de calendário editorial para acompanhar.', 'status' => 'approved', 'created_at' => date('Y-m-d H:i:s', strtotime('-18 hours'))]);
    db_insert('comments', ['post_id' => $first, 'author_name' => 'Camila Reis', 'author_email' => 'camila@example.com',
        'content' => 'Vocês recomendam começar com quantos textos prontos antes de lançar?', 'status' => 'approved', 'created_at' => date('Y-m-d H:i:s', strtotime('-9 hours'))]);
    db_insert('comments', ['post_id' => $second, 'author_name' => 'João Pedro', 'author_email' => 'joao@example.com',
        'content' => 'A regra do comprimento de linha é ouro. Ajustei meu site e a leitura ficou muito mais confortável.', 'status' => 'approved', 'created_at' => date('Y-m-d H:i:s', strtotime('-2 days'))]);
    db_insert('comments', ['post_id' => $second, 'author_name' => 'Visitante', 'author_email' => 'visitante@example.com',
        'content' => 'Poderiam indicar fontes gratuitas que funcionam bem em português?', 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s', strtotime('-3 hours'))]);
    db_insert('comments', ['post_id' => $first, 'author_name' => 'Promo', 'author_email' => 'promo@example.com',
        'content' => 'Ganhe seguidores rápido, acesse meu perfil!', 'status' => 'pending', 'created_at' => date('Y-m-d H:i:s', strtotime('-1 hour'))]);
    q('INSERT INTO #_favorites (user_id, post_id, created_at) VALUES (?, ?, ?)', [$uid['reader'], $first, now()]);
}

function demo_posts(): array
{
    return [
        [
            'title' => 'Como planejar um blog profissional do zero', 'cat' => 'negocios', 'by' => 'admin', 'status' => 'published', 'when' => '-1 day',
            'tags' => ['Blog', 'Planejamento', 'Escrita'],
            'excerpt' => 'Antes de escolher tema e plugins, defina para quem você escreve e por quê. Um roteiro em cinco passos para começar com o pé direito.',
            'content' => '<p>Todo blog que dura começa com uma decisão pouco glamorosa: saber exatamente <strong>para quem</strong> ele existe. Layout, nome e ferramentas vêm depois. Sem um leitor em mente, cada texto vira uma aposta.</p><h2>1. Defina o leitor e a promessa</h2><p>Escreva em uma frase quem é a pessoa do outro lado da tela e o que ela ganha ao voltar. “Ajudo pequenos lojistas a vender mais pela internet” é uma promessa. “Falo sobre marketing” não é.</p><h2>2. Escolha de três a cinco pilares</h2><p>Pilares são os grandes temas do blog. Eles viram categorias, orientam a pauta e evitam que você se perca em assuntos aleatórios.</p><ul><li>Cada pilar deve render pelo menos vinte pautas.</li><li>Um deles precisa ser o seu assunto de maior domínio.</li><li>Evite sobreposição: se dois pilares se confundem, una os dois.</li></ul><h2>3. Monte um calendário realista</h2><p>Constância vence intensidade. Um bom texto por semana, durante um ano, constrói mais audiência do que trinta textos em um mês seguidos de silêncio.</p><blockquote><p>Publique no ritmo que você consegue manter nos dias ruins, não nos dias bons.</p></blockquote><h2>4. Crie um fluxo de revisão</h2><p>Mesmo que você escreva sozinho, separe as etapas: rascunho, revisão e publicação. Em equipe, papéis claros — colaborador, autor, editor — evitam que textos inacabados cheguem ao ar.</p><h2>5. Meça o que importa</h2><p>No começo, ignore métricas de vaidade. Observe três sinais: quais textos são lidos até o fim, quais trazem visitantes de busca e quais geram respostas. O resto é ruído.</p><h3>Resumo prático</h3><p>Leitor definido, pilares claros, calendário possível, revisão antes de publicar e poucas métricas. Com isso no lugar, a tecnologia deixa de ser obstáculo e vira apenas o meio.</p>',
        ],
        [
            'title' => 'Tipografia na web: 7 regras para textos mais legíveis', 'cat' => 'design', 'by' => 'editor', 'status' => 'published', 'when' => '-3 days',
            'tags' => ['Tipografia', 'Interface', 'Acessibilidade'],
            'excerpt' => 'Tamanho, entrelinha e comprimento de linha fazem mais pela leitura do que qualquer fonte da moda. Veja as regras que realmente importam.',
            'content' => '<p>A maior parte do que publicamos na web é texto. Ainda assim, tipografia costuma ser tratada como acabamento. Estas sete regras resolvem quase todos os problemas de leitura.</p><h2>1. Comece pelo corpo do texto</h2><p>Defina primeiro o parágrafo comum: entre 17 e 20 px em telas grandes. Títulos e legendas derivam dele, nunca o contrário.</p><h2>2. Controle o comprimento da linha</h2><p>Linhas com 60 a 75 caracteres são as mais confortáveis. Mais do que isso, o olho se perde ao voltar; menos, a leitura fica picotada.</p><h2>3. Dê ar entre as linhas</h2><p>Entrelinha de 1,6 a 1,75 funciona bem para texto corrido. Títulos pedem menos: algo entre 1,1 e 1,25.</p><h2>4. Use uma escala modular</h2><p>Em vez de escolher tamanhos no olho, multiplique por uma razão fixa, como 1,25. A hierarquia aparece sozinha.</p><h2>5. Limite as famílias</h2><p>Duas fontes bastam: uma para títulos, outra para texto. Variedade vem de peso e tamanho.</p><h2>6. Garanta contraste</h2><p>O mínimo recomendado para texto normal é 4,5:1. Cinza-claro sobre branco pode parecer elegante, mas exclui muita gente.</p><h2>7. Teste com conteúdo real</h2><p>Lorem ipsum esconde problemas. Use um texto de verdade, com palavras longas, acentos e números.</p><blockquote><p>Boa tipografia é aquela que ninguém nota — as pessoas apenas leem.</p></blockquote>',
        ],
        [
            'title' => 'PHP moderno em hospedagem compartilhada: boas práticas', 'cat' => 'tecnologia', 'by' => 'author', 'status' => 'published', 'when' => '-6 days',
            'tags' => ['PHP', 'Hospedagem', 'Performance'],
            'excerpt' => 'Sem acesso root, sem Composer no servidor e sem cron confiável? Ainda dá para escrever PHP limpo, rápido e seguro.',
            'content' => '<p>Hospedagem compartilhada tem limites, mas eles raramente impedem um bom projeto. O segredo é desenhar a aplicação já contando com as restrições.</p><h2>Use PDO com consultas preparadas</h2><p>Nada de concatenar variáveis em SQL. Consultas preparadas eliminam injeção de SQL e deixam o código mais legível:</p><pre><code>$stmt = $pdo-&gt;prepare(\'SELECT * FROM posts WHERE slug = ?\');
$stmt-&gt;execute([$slug]);</code></pre><h2>Proteja arquivos internos sem depender do servidor</h2><p>Quando não é possível configurar regras de acesso, cada arquivo interno deve se proteger sozinho: uma constante definida apenas nos pontos de entrada e uma verificação na primeira linha.</p><h2>Faça cache do que é caro</h2><p>Listas de “mais lidos” e contagens por categoria mudam pouco. Guardar o resultado em arquivo por alguns minutos reduz muito a carga no banco.</p><ul><li>Defina um tempo de vida curto e previsível.</li><li>Invalide o cache ao salvar conteúdo.</li><li>Nunca coloque dados de sessão em cache compartilhado.</li></ul><h2>Agende sem cron</h2><p>Publicação agendada pode ser resolvida na própria requisição: a cada acesso, o sistema verifica se há algo vencido e publica. Simples e suficiente para um blog.</p><h2>Trate imagens no upload</h2><p>Redimensione e recompacte as imagens assim que chegam. Além de economizar banda, recriar o arquivo remove metadados e conteúdo indesejado.</p>',
        ],
        [
            'title' => 'O método das três tarefas para dias mais produtivos', 'cat' => 'produtividade', 'by' => 'editor', 'status' => 'published', 'when' => '-9 days',
            'tags' => ['Hábitos', 'Planejamento'],
            'excerpt' => 'Listas enormes criam a sensação de fracasso diário. Escolher apenas três tarefas muda a relação com o trabalho.',
            'content' => '<p>A lista de tarefas infinita tem um efeito curioso: quanto mais itens você risca, mais itens aparecem. O dia termina e a sensação é de dívida.</p><h2>A regra</h2><p>Toda manhã, escolha <strong>três tarefas</strong> que, se concluídas, tornam o dia bem-sucedido. Só três. O restante é bônus.</p><h2>Como escolher</h2><ol><li><strong>Uma tarefa importante:</strong> a que faz um projeto avançar de verdade.</li><li><strong>Uma tarefa urgente:</strong> a que tem prazo ou destrava outra pessoa.</li><li><strong>Uma tarefa de manutenção:</strong> a que evita problemas futuros.</li></ol><h2>Proteja o primeiro bloco do dia</h2><p>Comece pela tarefa importante, antes de abrir e-mail e mensagens. Noventa minutos sem interrupção costumam render mais do que uma tarde fragmentada.</p><blockquote><p>Produtividade não é fazer mais coisas. É terminar as coisas certas.</p></blockquote><h2>O que fazer com o resto</h2><p>Mantenha uma lista de espera separada. Ela não é um compromisso para hoje — é apenas o lugar de onde sairão as três tarefas de amanhã.</p>',
        ],
        [
            'title' => 'SEO sem mistério: o essencial para ser encontrado', 'cat' => 'negocios', 'by' => 'admin', 'status' => 'published', 'when' => '-13 days',
            'tags' => ['SEO', 'Blog', 'Escrita'],
            'excerpt' => 'Esqueça truques. O que funciona em busca orgânica é responder bem a uma pergunta real, em uma página rápida e bem estruturada.',
            'content' => '<p>Otimização para buscadores ganhou fama de ciência oculta. Na prática, os fundamentos são poucos e estáveis há anos.</p><h2>Responda a uma pergunta real</h2><p>Cada texto deve resolver uma dúvida específica. Antes de escrever, formule a pergunta do leitor e confira se o seu título promete a resposta.</p><h2>Estruture o conteúdo</h2><ul><li>Um único título principal por página.</li><li>Subtítulos que façam sentido lidos sozinhos.</li><li>Parágrafos curtos e listas quando houver enumeração.</li></ul><h2>Cuide do básico técnico</h2><p>Título e descrição próprios por página, endereço canônico, mapa do site e dados estruturados. São detalhes invisíveis para o leitor, mas decisivos para os buscadores entenderem o conteúdo.</p><h2>Velocidade é parte da experiência</h2><p>Páginas leves são melhor ranqueadas e, mais importante, são lidas. Imagens dimensionadas, pouco JavaScript e fontes locais já resolvem a maior parte.</p><h2>Tenha paciência</h2><p>Resultado orgânico é acumulativo. Um bom texto pode levar meses para ganhar posição e continuar trazendo visitas por anos.</p>',
        ],
        [
            'title' => 'Modo escuro bem-feito: contraste, cor e conforto', 'cat' => 'design', 'by' => 'author', 'status' => 'published', 'when' => '-17 days',
            'tags' => ['Interface', 'Acessibilidade'],
            'excerpt' => 'Inverter as cores não é o suficiente. Um bom tema escuro exige superfícies, contraste e cores de destaque repensados.',
            'content' => '<p>Modo escuro deixou de ser tendência e virou expectativa. Mas trocar branco por preto costuma produzir telas cansativas e pouco legíveis.</p><h2>Evite o preto puro</h2><p>Fundo totalmente preto com texto totalmente branco gera contraste excessivo e o efeito de “halo” nas letras. Prefira um cinza bem escuro, levemente tingido pela cor da marca.</p><h2>Crie profundidade com superfícies</h2><p>No tema claro, sombras indicam elevação. No escuro, elas quase não aparecem: use superfícies progressivamente mais claras para cartões, menus e janelas.</p><h2>Ajuste as cores de destaque</h2><p>Cores saturadas vibram sobre fundos escuros. Clareie e dessature a cor principal até que mantenha contraste confortável, sem brilhar.</p><h2>Respeite a preferência do sistema</h2><p>Detecte a configuração do dispositivo, mas deixe o leitor escolher — e lembre a escolha na próxima visita.</p><blockquote><p>O objetivo do modo escuro não é ser escuro. É ser confortável.</p></blockquote>',
        ],
        [
            'title' => 'Segurança básica para quem publica na web', 'cat' => 'tecnologia', 'by' => 'author', 'status' => 'published', 'when' => '-22 days',
            'tags' => ['Segurança', 'PHP', 'Hospedagem'],
            'excerpt' => 'Você não precisa ser especialista para evitar os ataques mais comuns. Seis cuidados cobrem a maior parte dos riscos de um site de conteúdo.',
            'content' => '<p>A maioria das invasões a sites pequenos não envolve técnicas sofisticadas: explora senhas fracas, formulários sem proteção e arquivos enviados sem validação.</p><h2>1. Senhas com hash forte</h2><p>Nunca guarde senhas em texto puro. Use as funções nativas de hash da linguagem, que já aplicam sal e custo adequados.</p><h2>2. Proteção contra CSRF</h2><p>Todo formulário que altera dados deve carregar um token secreto ligado à sessão. Sem ele, a requisição é recusada.</p><h2>3. Escape na saída</h2><p>Tudo o que vem do usuário deve ser escapado ao ser exibido. É isso que impede a injeção de scripts nas páginas.</p><h2>4. Upload com lista de permissões</h2><ul><li>Aceite apenas os formatos necessários.</li><li>Verifique o tipo real do arquivo, não a extensão.</li><li>Gere um nome novo e aleatório.</li></ul><h2>5. Limite de tentativas</h2><p>Bloqueie temporariamente após várias senhas erradas. Isso torna ataques de força bruta inviáveis.</p><h2>6. Privilégio mínimo</h2><p>Cada pessoa deve ter apenas as permissões de que precisa. Nem todo colaborador precisa publicar; nem todo editor precisa gerenciar usuários.</p>',
        ],
        [
            'title' => 'Como escrever títulos que as pessoas querem ler', 'cat' => 'carreira', 'by' => 'editor', 'status' => 'published', 'when' => '-27 days',
            'tags' => ['Escrita', 'Blog'],
            'excerpt' => 'Um bom título promete algo específico e cumpre. Conheça quatro fórmulas honestas e os erros que afastam leitores.',
            'content' => '<p>O título é a única parte do texto que quase todo mundo lê. Ele decide se o restante terá uma chance.</p><h2>Seja específico</h2><p>“Dicas de escrita” é vago. “Quatro cortes que deixam qualquer texto mais claro” diz exatamente o que o leitor vai receber.</p><h2>Quatro fórmulas honestas</h2><ol><li><strong>Como fazer:</strong> “Como revisar o próprio texto em dez minutos”.</li><li><strong>Lista:</strong> “7 erros comuns em apresentações”.</li><li><strong>Pergunta:</strong> “Vale a pena ter um blog em 2026?”.</li><li><strong>Contraste:</strong> “Menos reuniões, mais entregas”.</li></ol><h2>Prometa só o que você entrega</h2><p>Exagero traz cliques hoje e desconfiança amanhã. O título é um contrato: quebrá-lo custa a credibilidade de todos os próximos textos.</p><h2>Escreva dez, escolha um</h2><p>A primeira ideia raramente é a melhor. Rascunhe dez opções, leia em voz alta e fique com a mais clara — não com a mais esperta.</p>',
        ],
        [
            'title' => 'Checklist de acessibilidade para blogs', 'cat' => 'design', 'by' => 'contributor', 'status' => 'review', 'when' => 'now',
            'tags' => ['Acessibilidade', 'Interface'],
            'excerpt' => 'Um roteiro rápido para conferir contraste, navegação por teclado e textos alternativos antes de publicar.',
            'content' => '<p>Acessibilidade não é um recurso extra: é o que permite que todas as pessoas leiam o que você publica.</p><h2>Antes de publicar, confira</h2><ul><li>As imagens têm texto alternativo descritivo?</li><li>É possível navegar por toda a página usando apenas o teclado?</li><li>O contraste entre texto e fundo é de pelo menos 4,5:1?</li><li>Os links fazem sentido fora de contexto?</li></ul><p>Este texto está aguardando revisão editorial.</p>',
        ],
        [
            'title' => 'Newsletter: por que seu blog precisa de uma', 'cat' => 'negocios', 'by' => 'editor', 'status' => 'scheduled', 'when' => '+2 days',
            'tags' => ['Blog', 'Planejamento'],
            'excerpt' => 'Redes sociais mudam as regras o tempo todo. Uma lista de e-mails é o único canal que realmente pertence a você.',
            'content' => '<p>Alcance em redes sociais depende de algoritmos que você não controla. Uma lista de e-mails é diferente: é um canal direto com quem escolheu ouvir você.</p><h2>Comece simples</h2><p>Um formulário na página inicial e um resumo semanal dos novos textos já são suficientes. O importante é a constância.</p><h2>Respeite a caixa de entrada</h2><p>Envie apenas o que prometeu e ofereça sempre uma forma fácil de sair da lista.</p>',
        ],
    ];
}
