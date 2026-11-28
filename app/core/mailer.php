<?php
if (!defined('ITABLOG')) { http_response_code(403); exit; }

/**
 * Envio de e-mail.
 *
 * Em hospedagem compartilhada, mail() sai do servidor web, que raramente está autorizado no SPF
 * do domínio: a mensagem é "aceita" e depois descartada pelo destinatário. Por isso o caminho
 * recomendado é SMTP autenticado na caixa de e-mail do próprio domínio (Configurações → E-mail).
 * Sem SMTP configurado, mail() continua sendo usado.
 */

/** Guarda (ou devolve) o motivo da última falha de envio, para mostrar ao administrador. */
function mail_last_error(?string $set = null): string
{
    static $error = '';
    if ($set !== null) {
        $error = $set;
    }
    return $error;
}

function mail_site_host(): string
{
    $host = strtolower((string) parse_url(site_origin(), PHP_URL_HOST));
    $host = (string) preg_replace('/^www\./', '', $host);
    return preg_match('/^[a-z0-9.\-]+\.[a-z]{2,}$/', $host) ? $host : 'localhost';
}

function smtp_settings(): array
{
    return [
        'host'   => strtolower(setting('smtp_host')),
        'port'   => (int) setting('smtp_port', '465'),
        'secure' => setting('smtp_secure', 'ssl') === 'tls' ? 'tls' : 'ssl',
        'user'   => setting('smtp_user'),
        'pass'   => secret_decrypt(setting('smtp_pass')),
    ];
}

function smtp_enabled(): bool
{
    return setting('smtp_host') !== '' && setting('smtp_user') !== '';
}

/** Remetente: o configurado; com SMTP, a própria caixa autenticada; por último, no-reply@dominio (sem "www."). */
function mail_from_address(): string
{
    $from = setting('mail_from');
    if (is_email($from)) {
        return $from;
    }
    if (smtp_enabled() && is_email(setting('smtp_user'))) {
        return setting('smtp_user');
    }
    return 'no-reply@' . mail_site_host();
}

/* ---------- Senha do SMTP cifrada com o segredo de app/config.php ---------- */

function secret_key(): string
{
    return hash('sha256', (string) config('secret', '') . '|settings', true);
}

function secret_encrypt(string $plain): string
{
    if ($plain === '' || !function_exists('openssl_encrypt')) {
        return '';
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return $cipher === false ? '' : 'enc:' . base64_encode($iv . $tag . $cipher);
}

function secret_decrypt(string $stored): string
{
    if (strncmp($stored, 'enc:', 4) !== 0 || !function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = base64_decode(substr($stored, 4), true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

/* ---------- Montagem da mensagem ---------- */

function mail_text_version(string $html): string
{
    $text = (string) preg_replace_callback('~<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', function ($m) {
        $label = trim(strip_tags($m[2]));
        $url = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return $label === '' || $label === $url ? $url : $label . ' (' . $url . ')';
    }, $html);
    $text = (string) preg_replace('~<(br|/p|/div|/h[1-6]|/li|hr)\b[^>]*>~i', "\n", $text);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = (string) preg_replace("/[ \t]+/", ' ', $text);
    return trim((string) preg_replace("/\n\s*\n\s*/", "\n\n", $text));
}

/**
 * Monta cabeçalhos e corpo (texto + HTML, em base64). Devolve [cabeçalhos, corpo].
 * "To" e "Subject" ficam de fora: mail() os recebe à parte e o SMTP os acrescenta.
 */
function mail_build(string $from, string $fromName, string $html): array
{
    $name = trim((string) preg_replace('/[\r\n"<>]+/', ' ', $fromName));
    $boundary = 'itb-' . bin2hex(random_bytes(12));
    $page = '<!doctype html><html lang="pt-BR"><body style="margin:0;padding:24px;background:#FAFAF7">'
        . '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1C1A17;max-width:560px;margin:0 auto">' . $html
        . '<hr style="border:0;border-top:1px solid #E5E3DC;margin:24px 0"><p style="color:#6B665E;font-size:13px">' . e($name) . '</p></div></body></html>';
    $headers = [
        'Date: ' . date('r'),
        'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>',
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . mail_site_host() . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'Auto-Submitted: auto-generated',
    ];
    $part = function (string $type, string $content) use ($boundary): string {
        return '--' . $boundary . "\r\nContent-Type: " . $type . "; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($content), 76, "\r\n");
    };
    $body = $part('text/plain', mail_text_version($html) . "\n\n-- \n" . $name) . $part('text/html', $page) . '--' . $boundary . "--\r\n";
    return [$headers, $body];
}

function send_mail(string $to, string $subject, string $html): bool
{
    mail_last_error('');
    if (!is_email($to)) {
        mail_last_error('Endereço de destino inválido.');
        return false;
    }
    $from = mail_from_address();
    $subject = trim((string) preg_replace('/[\r\n]+/', ' ', $subject));
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    [$headers, $body] = mail_build($from, setting('site_name', 'ITABLOG'), $html);

    if (is_debug()) {
        app_log('mail', 'Para ' . $to . ' | ' . $subject . ' | ' . plain_text($html));
    }

    if (smtp_enabled()) {
        $data = implode("\r\n", array_merge(['To: <' . $to . '>', 'Subject: ' . $encodedSubject], $headers)) . "\r\n\r\n" . $body;
        $error = smtp_send(smtp_settings(), $from, $to, $data);
        $via = 'SMTP ' . setting('smtp_host');
    } else {
        // Remetente de envelope (-f) alinha o Return-Path ao domínio; só com endereço de formato simples.
        $extra = preg_match('/^[A-Za-z0-9._+\-]+@[A-Za-z0-9.\-]+$/', $from) ? '-f' . $from : '';
        $ok = $extra !== '' && @mail($to, $encodedSubject, $body, implode("\r\n", $headers), $extra);
        if (!$ok) {
            $ok = @mail($to, $encodedSubject, $body, implode("\r\n", $headers));
        }
        $error = $ok ? '' : 'A função mail() do PHP recusou a mensagem. Configure o envio por SMTP.';
        $via = 'mail()';
    }

    if ($error !== '') {
        mail_last_error($error);
        app_log('mail', 'Falha ao enviar para ' . $to . ' (' . $subject . ') via ' . $via . ': ' . $error);
        return false;
    }
    return true;
}

/* ---------- Cliente SMTP mínimo (TLS obrigatório) ---------- */

/** Lê a resposta do servidor (pode ter várias linhas). Devolve [código, texto]. */
function smtp_read($fp): array
{
    $text = '';
    $code = 0;
    for ($i = 0; $i < 50; $i++) {
        $line = fgets($fp, 2048);
        if ($line === false) {
            break;
        }
        $text .= $line;
        $code = (int) substr($line, 0, 3);
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;
        }
    }
    return [$code, trim($text)];
}

function smtp_cmd($fp, string $command): array
{
    fwrite($fp, $command . "\r\n");
    return smtp_read($fp);
}

/** Envia a mensagem já montada. Devolve "" em caso de sucesso ou a descrição do erro. */
function smtp_send(array $cfg, string $from, string $to, string $data): string
{
    if (!extension_loaded('openssl')) {
        return 'A extensão openssl do PHP não está ativa; sem ela não há conexão segura com o servidor SMTP.';
    }
    $host = (string) $cfg['host'];
    $port = (int) $cfg['port'];
    if (!preg_match('/^[a-z0-9.\-]+$/i', $host) || $port < 1 || $port > 65535) {
        return 'Servidor ou porta SMTP inválidos.';
    }
    if ((string) $cfg['pass'] === '') {
        return 'A senha do SMTP não está definida (ou não pôde ser lida). Informe-a de novo em Configurações → E-mail.';
    }
    $implicit = $cfg['secure'] === 'ssl';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]]);
    $errno = 0;
    $errstr = '';
    // Falhas de TLS/certificado chegam como avisos do PHP (o texto de $errstr é genérico): guarda todos.
    $warnings = [];
    set_error_handler(function ($no, $message) use (&$warnings) {
        $warnings[] = (string) preg_replace('/^stream_socket_(client|enable_crypto)\(\):\s*/', '', $message);
        return true;
    });
    $fp = stream_socket_client(($implicit ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    restore_error_handler();
    if (!$fp) {
        $specific = preg_grep('/certificate|verify|CN=|SSL|crypto/i', $warnings);
        $detail = (string) ($specific ? reset($specific) : ($warnings ? end($warnings) : $errstr));
        $detail = str_limit(trim((string) preg_replace('/\s+/', ' ', $detail)), 200);
        return 'Não foi possível conectar a ' . $host . ':' . $port . ($detail !== '' ? ' (' . $detail . ')' : '')
            . '. Confira servidor, porta e tipo de segurança; se persistir, a hospedagem pode estar bloqueando a porta (tente 587 com STARTTLS ou 465 com SSL).';
    }
    stream_set_timeout($fp, 15);
    $fail = function (string $step, array $res) use ($fp): string {
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        return $step . ($res[1] !== '' ? ': ' . str_limit((string) preg_replace('/\s+/', ' ', $res[1]), 220) : ' (sem resposta do servidor).');
    };

    $res = smtp_read($fp);
    if ($res[0] !== 220) {
        return $fail('O servidor SMTP não respondeu como esperado', $res);
    }
    $hello = 'EHLO ' . mail_site_host();
    $res = smtp_cmd($fp, $hello);
    if ($res[0] !== 250) {
        return $fail('O servidor recusou a apresentação (EHLO)', $res);
    }
    if (!$implicit) {
        $res = smtp_cmd($fp, 'STARTTLS');
        if ($res[0] !== 220) {
            return $fail('O servidor não aceitou STARTTLS', $res);
        }
        $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
        foreach (['STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT', 'STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT'] as $const) {
            if (defined($const)) {
                $method |= constant($const);
            }
        }
        $warnings = [];
        set_error_handler(function ($no, $message) use (&$warnings) {
            $warnings[] = (string) preg_replace('/^stream_socket_(client|enable_crypto)\(\):\s*/', '', $message);
            return true;
        });
        $secured = stream_socket_enable_crypto($fp, true, $method);
        restore_error_handler();
        if ($secured !== true) {
            @fclose($fp);
            return 'Falha ao negociar a conexão segura (STARTTLS)' . ($warnings ? ': ' . str_limit(trim((string) preg_replace('/\s+/', ' ', (string) reset($warnings))), 200) : '') . '.';
        }
        $res = smtp_cmd($fp, $hello);
        if ($res[0] !== 250) {
            return $fail('O servidor recusou a apresentação após o STARTTLS', $res);
        }
    }

    if (stripos($res[1], 'LOGIN') !== false || stripos($res[1], 'AUTH') === false) {
        $res = smtp_cmd($fp, 'AUTH LOGIN');
        if ($res[0] === 334) {
            $res = smtp_cmd($fp, base64_encode((string) $cfg['user']));
        }
        if ($res[0] === 334) {
            $res = smtp_cmd($fp, base64_encode((string) $cfg['pass']));
        }
    } else {
        $res = smtp_cmd($fp, 'AUTH PLAIN ' . base64_encode("\0" . $cfg['user'] . "\0" . $cfg['pass']));
    }
    if ($res[0] !== 235) {
        return $fail('Usuário ou senha do SMTP recusados', $res);
    }

    $res = smtp_cmd($fp, 'MAIL FROM:<' . $from . '>');
    if ($res[0] !== 250) {
        return $fail('O servidor recusou o remetente ' . $from, $res);
    }
    $res = smtp_cmd($fp, 'RCPT TO:<' . $to . '>');
    if ($res[0] !== 250 && $res[0] !== 251) {
        return $fail('O servidor recusou o destinatário ' . $to, $res);
    }
    $res = smtp_cmd($fp, 'DATA');
    if ($res[0] !== 354) {
        return $fail('O servidor não aceitou o conteúdo da mensagem', $res);
    }
    // Normaliza as quebras de linha e duplica o ponto no início de linha, como o protocolo exige.
    $data = (string) preg_replace('/\r\n|\r|\n/', "\r\n", $data);
    $data = (string) preg_replace('/^\./m', '..', $data);
    fwrite($fp, $data . (substr($data, -2) === "\r\n" ? '' : "\r\n") . ".\r\n");
    $res = smtp_read($fp);
    if ($res[0] !== 250) {
        return $fail('O servidor rejeitou a mensagem', $res);
    }
    @fwrite($fp, "QUIT\r\n");
    @fclose($fp);
    return '';
}
