<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

define('ITB_VERSION', '1.0.0');
define('ITB_ROOT', dirname(__DIR__));
define('ITB_APP', __DIR__);
define('ITB_UPLOADS', ITB_ROOT . '/uploads');

error_reporting(E_ALL);
@ini_set('display_errors', '0');
@ini_set('log_errors', '0');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

$GLOBALS['itb_config'] = null;
if (is_file(ITB_APP . '/config.php')) {
    $itbCfg = require ITB_APP . '/config.php';
    if (is_array($itbCfg)) {
        $GLOBALS['itb_config'] = $itbCfg;
    }
    unset($itbCfg);
}

require ITB_APP . '/core/helpers.php';
require ITB_APP . '/core/mailer.php';
require ITB_APP . '/core/db.php';
require ITB_APP . '/core/auth.php';
require ITB_APP . '/core/users.php';
require ITB_APP . '/core/sanitizer.php';
require ITB_APP . '/core/media.php';
require ITB_APP . '/core/content.php';
require ITB_APP . '/core/icons.php';

date_default_timezone_set((string) config('timezone', 'America/Sao_Paulo'));
set_error_handler('itb_error_handler');
set_exception_handler('itb_exception_handler');
register_shutdown_function('itb_shutdown_handler');

if (!is_installed()) {
    if (!defined('ITABLOG_INSTALLER')) {
        header('Location: ' . base_path() . '/install.php', true, 302);
        exit;
    }
    return;
}

if (defined('ITABLOG_INSTALLER')) {
    return;
}

enforce_https();

// Compressão feita pelo PHP: sem .htaccess não há como ligar o mod_deflate.
if (!ini_get('zlib.output_compression') && function_exists('ob_gzhandler')) {
    ob_start('ob_gzhandler');
} else {
    ob_start();
}

if (!defined('ITABLOG_LIGHT')) {
    session_boot();
}
send_security_headers();
publish_scheduled_posts();
