<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';
require ITB_APP . '/core/schema.php';

$user = admin_guard('backup.export');
$prefix = db_prefix();

if (is_post() && in_array(post('do'), ['sql', 'json'], true)) {
    // O backup contém dados pessoais e hashes de senha: exige a senha do administrador.
    if (!password_verify(post_raw('password'), $user['password_hash'])) {
        audit('access_denied', 'backup', 0, 'senha incorreta');
        flash('danger', 'Senha incorreta. O backup não foi gerado.');
        redirect(self_url());
    }
    $kind = post('do');
    audit('backup_export', 'system', 0, strtoupper($kind));
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    if ($kind === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="itablog-posts-' . date('Y-m-d') . '.json"');
        $posts = db_all(
            'SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.status, p.published_at, p.created_at, p.updated_at, u.name AS author, c.name AS category
             FROM #_posts p JOIN #_users u ON u.id = p.author_id LEFT JOIN #_categories c ON c.id = p.category_id ORDER BY p.id'
        );
        foreach ($posts as &$p) {
            $p['tags'] = array_column(post_tags((int) $p['id']), 'name');
        }
        unset($p);
        echo json_encode(['site' => setting('site_name'), 'exported_at' => date('c'), 'posts' => $posts], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="itablog-backup-' . date('Y-m-d-His') . '.sql"');
    $pdo = db();
    echo "-- ITABLOG " . ITB_VERSION . " — backup de " . date('Y-m-d H:i:s') . "\n-- Restaure pelo phpMyAdmin (aba Importar).\n\n";
    echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
    foreach (schema_table_names() as $name) {
        $table = $prefix . $name;
        // Tabelas de controle de tentativas e tokens não fazem sentido em um backup.
        $skipData = in_array($name, ['rate_limits', 'password_resets'], true);
        $create = $pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM);
        echo "DROP TABLE IF EXISTS `{$table}`;\n" . $create[1] . ";\n\n";
        if ($skipData) {
            continue;
        }
        $stmt = $pdo->query('SELECT * FROM `' . $table . '`');
        $batch = [];
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $vals = [];
            foreach ($row as $val) {
                $vals[] = $val === null ? 'NULL' : (is_int($val) || is_float($val) ? (string) $val : $pdo->quote((string) $val));
            }
            $batch[] = '(' . implode(', ', $vals) . ')';
            if (count($batch) >= 50) {
                echo "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n";
                $batch = [];
                flush();
            }
        }
        if ($batch) {
            echo "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS = 1;\n";
    exit;
}

$tables = [];
foreach (schema_table_names() as $name) {
    $tables[$name] = (int) db_val('SELECT COUNT(*) FROM `' . $prefix . $name . '`');
}
$uploads = 0;
$files = 0;
if (is_dir(ITB_UPLOADS)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ITB_UPLOADS, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile() && $f->getFilename() !== 'index.html') {
            $uploads += $f->getSize();
            $files++;
        }
    }
}

admin_header('Backup', 'backup', ['subtitle' => 'Exporte o banco de dados e o conteúdo. Guarde os arquivos em local seguro: eles contêm dados pessoais.']);
?>
<div class="split split--even">
  <form method="post" class="card box">
    <?= csrf_field() ?>
    <h2 class="box__title"><?= icon('database', 20) ?> Exportar</h2>
    <p class="muted">Confirme sua senha para gerar o arquivo. Cada exportação fica registrada na auditoria.</p>
    <div class="field"><label class="label" for="password">Sua senha</label><input class="input" id="password" type="password" name="password" autocomplete="current-password" required></div>
    <div class="box__actions">
      <button class="btn btn--primary btn--block" type="submit" name="do" value="sql"><?= icon('download', 18) ?> Backup completo do banco (.sql)</button>
      <button class="btn btn--block" type="submit" name="do" value="json"><?= icon('download', 18) ?> Somente os posts (.json)</button>
    </div>
    <p class="hint">O arquivo .sql restaura todo o site pelo phpMyAdmin do cPanel.</p>
  </form>

  <section class="card box">
    <h2 class="box__title"><?= icon('image', 20) ?> Imagens</h2>
    <p><strong><?= $files ?></strong> <?= $files === 1 ? 'arquivo' : 'arquivos' ?> em <code>uploads/</code>, ocupando <strong><?= e(fmt_bytes($uploads)) ?></strong>.</p>
    <p class="muted">As imagens não entram no arquivo .sql. Para um backup completo, baixe também a pasta <code>uploads/</code> pelo Gerenciador de Arquivos do cPanel (botão “Compactar”) ou por FTP.</p>
    <h2 class="box__title box__title--spaced">Registros no banco</h2>
    <ul class="mini-list mini-list--tight">
      <?php foreach (['posts' => 'Posts', 'pages' => 'Páginas', 'comments' => 'Comentários', 'users' => 'Usuários', 'media' => 'Imagens', 'subscribers' => 'Assinantes', 'audit_log' => 'Registros de auditoria'] as $t => $label): ?>
      <li><span><?= e($label) ?></span><span class="mini-list__meta"><?= number_format($tables[$t], 0, ',', '.') ?></span></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<?php
admin_footer();
