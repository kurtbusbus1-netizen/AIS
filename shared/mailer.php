<?php
// Mail senders: Google Apps Script web app (preferred) and SMTP (STARTTLS + AUTH LOGIN), with outbox fallback.

function apps_script_configured(array $mail): bool
{
    return trim((string)($mail['apps_script_url'] ?? '')) !== ''
        && trim((string)($mail['apps_script_key'] ?? '')) !== '';
}

function smtp_configured(array $mail): bool
{
    return trim((string)($mail['smtp_host'] ?? '')) !== ''
        && trim((string)($mail['smtp_user'] ?? '')) !== ''
        && (string)($mail['smtp_pass'] ?? '') !== '';
}

function mail_transport_configured(array $mail): bool
{
    return apps_script_configured($mail) || smtp_configured($mail);
}

function apps_script_send(array $mail, string $to, string $subject, string $body): void
{
    $url = trim((string)$mail['apps_script_url']);
    $payload = json_encode([
        'key'     => (string)$mail['apps_script_key'],
        'to'      => $to,
        'subject' => $subject,
        'body'    => $body,
        'name'    => trim((string)($mail['from_name'] ?: app_name())),
    ], JSON_UNESCAPED_UNICODE);
    if ($payload === false) throw new RuntimeException('Failed to encode mail payload.');

    $ctx = stream_context_create([
        'http' => [
            'method'          => 'POST',
            'header'          => "Content-Type: application/json\r\nAccept: application/json\r\n",
            'content'         => $payload,
            'timeout'         => 15,
            'follow_location' => 1,
            'max_redirects'   => 5,
            'ignore_errors'   => true,
        ],
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    $errText = '';
    set_error_handler(static function (int $no, string $str) use (&$errText): bool {
        $errText = $str;
        return true;
    });
    try {
        $raw = file_get_contents($url, false, $ctx);
    } finally {
        restore_error_handler();
    }

    if ($raw === false) {
        throw new RuntimeException('Apps Script request failed' . ($errText !== '' ? ": $errText" : '.'));
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || ($data['ok'] ?? false) !== true) {
        $statusLine = $http_response_header[0] ?? 'no HTTP status';
        $err = is_array($data) ? (string)($data['error'] ?? 'unexpected JSON response') : "invalid JSON ($statusLine)";
        throw new RuntimeException($err);
    }
}

function smtp_read($fp): array
{
    $text = '';
    $code = 0;
    while (($line = fgets($fp, 4096)) !== false) {
        $text .= $line;
        if (preg_match('/^(\d{3})([ \-])/', $line, $m)) {
            $code = (int)$m[1];
            if ($m[2] === ' ') break;
        } else {
            break;
        }
    }
    if ($code === 0) throw new RuntimeException('Empty SMTP response.');
    return [$code, $text];
}

function smtp_cmd($fp, string $cmd, array $expect): array
{
    fwrite($fp, $cmd . "\r\n");
    [$code, $text] = smtp_read($fp);
    if (!in_array($code, $expect, true)) {
        throw new RuntimeException("SMTP error ($code): " . trim($text));
    }
    return [$code, $text];
}

function smtp_send(array $mail, string $to, string $subject, string $body): void
{
    $host = trim((string)$mail['smtp_host']);
    $port = (int)($mail['smtp_port'] ?: 587);
    $user = trim((string)$mail['smtp_user']);
    $pass = (string)$mail['smtp_pass'];
    $from = trim((string)($mail['from'] ?: $user));
    $fromName = trim((string)($mail['from_name'] ?? ''));

    $fp = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 15);
    if (!$fp) throw new RuntimeException("SMTP connect failed ($errno): $errstr");
    stream_set_timeout($fp, 15);

    try {
        [$code, $msg] = smtp_read($fp);
        if ($code !== 220) throw new RuntimeException("SMTP greeting error ($code): " . trim($msg));

        $helo = preg_replace('/[^A-Za-z0-9.\-]/', '', $_SERVER['SERVER_NAME'] ?? 'localhost') ?: 'localhost';
        smtp_cmd($fp, "EHLO $helo", [250]);
        smtp_cmd($fp, 'STARTTLS', [220]);
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('STARTTLS handshake failed.');
        }
        smtp_cmd($fp, "EHLO $helo", [250]);
        smtp_cmd($fp, 'AUTH LOGIN', [334]);
        smtp_cmd($fp, base64_encode($user), [334]);
        smtp_cmd($fp, base64_encode($pass), [235]);

        smtp_cmd($fp, "MAIL FROM:<$from>", [250]);
        smtp_cmd($fp, "RCPT TO:<$to>", [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);

        $safeFromName = $fromName !== '' ? '=?UTF-8?B?' . base64_encode($fromName) . '?= ' : '';
        $safeSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = implode("\r\n", [
            "Date: " . date('r'),
            "From: {$safeFromName}<$from>",
            "To: <$to>",
            "Subject: $safeSubject",
            "MIME-Version: 1.0",
            "Content-Type: text/plain; charset=UTF-8",
            "Content-Transfer-Encoding: 8bit",
        ]);
        $normBody = str_replace(["\r\n", "\r"], "\n", $body);
        $normBody = preg_replace('/^\./m', '..', $normBody);
        $normBody = str_replace("\n", "\r\n", $normBody);

        fwrite($fp, $headers . "\r\n\r\n" . $normBody . "\r\n.\r\n");
        [$dCode, $dText] = smtp_read($fp);
        if ($dCode !== 250) throw new RuntimeException("SMTP DATA rejected ($dCode): " . trim($dText));
        @fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}
