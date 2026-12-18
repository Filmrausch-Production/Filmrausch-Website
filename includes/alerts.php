<?php
// includes/alerts.php – Datenbankunabhängige E-Mail-Störungsmeldungen (SMTP SSL/STARTTLS + mail() Fallback, 30-Min-Cooldown)

require_once __DIR__ . '/maintenance.php';

function frAlertsConfigPath(): string
{
    return frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'alerts_config.json';
}

function frAlertsCooldownPath(): string
{
    return frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'alert_cooldowns.json';
}

function frServiceEventsPath(): string
{
    return frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'service_events.json';
}

function frGetAlertsConfig(): array
{
    $defaults = [
        'enabled'      => true,
        'email'        => 'anfrage@filmrausch-production.com',
        'from_email'   => 'anfrage@filmrausch-production.com',
        'smtp_host'    => '',
        'smtp_port'    => 587,
        'smtp_user'    => '',
        'smtp_pass'    => '',
        'cooldown_sec' => 1800, // 30 Minuten pro Fehlertyp
    ];
    $path = frAlertsConfigPath();
    if (!is_file($path)) {
        return $defaults;
    }
    $decoded = json_decode((string)@file_get_contents($path), true);
    if (!is_array($decoded)) {
        return $defaults;
    }
    return [
        'enabled'      => isset($decoded['enabled']) ? (bool)$decoded['enabled'] : true,
        'email'        => trim((string)($decoded['email'] ?? $defaults['email'])) ?: $defaults['email'],
        'from_email'   => trim((string)($decoded['from_email'] ?? $defaults['from_email'])) ?: $defaults['from_email'],
        'smtp_host'    => trim((string)($decoded['smtp_host'] ?? '')),
        'smtp_port'    => max(1, min(65535, (int)($decoded['smtp_port'] ?? 587))),
        'smtp_user'    => trim((string)($decoded['smtp_user'] ?? '')),
        'smtp_pass'    => (string)($decoded['smtp_pass'] ?? ''),
        'cooldown_sec' => max(60, (int)($decoded['cooldown_sec'] ?? 1800)),
    ];
}

function frSaveAlertsConfig(array $cfg): bool
{
    $existing = frGetAlertsConfig();
    $toEmail   = trim((string)($cfg['email'] ?? $existing['email']));
    $fromEmail = trim((string)($cfg['from_email'] ?? $existing['from_email']));
    if ($fromEmail === '') {
        $fromEmail = $toEmail;
    }
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL) || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Passwort nur überschreiben, wenn ein neues eingegeben wurde (oder explizit geleert werden soll)
    $newPass = array_key_exists('smtp_pass', $cfg) && (string)$cfg['smtp_pass'] !== ''
        ? (string)$cfg['smtp_pass']
        : $existing['smtp_pass'];

    $clean = [
        'enabled'      => !empty($cfg['enabled']),
        'email'        => $toEmail,
        'from_email'   => $fromEmail,
        'smtp_host'    => trim((string)($cfg['smtp_host'] ?? $existing['smtp_host'])),
        'smtp_port'    => max(1, min(65535, (int)($cfg['smtp_port'] ?? $existing['smtp_port']))),
        'smtp_user'    => trim((string)($cfg['smtp_user'] ?? $existing['smtp_user'])),
        'smtp_pass'    => $newPass,
        'cooldown_sec' => max(60, (int)($cfg['cooldown_sec'] ?? 1800)),
        'updated_at'   => date('c'),
    ];

    $path = frAlertsConfigPath();
    $tmp  = $path . '.tmp.' . getmypid();
    if (@file_put_contents($tmp, (string)json_encode($clean, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
        return false;
    }
    return @rename($tmp, $path);
}

function frLogServiceEvent(string $type, string $severity, string $title, string $details = ''): void
{
    $path   = frServiceEventsPath();
    $events = [];
    if (is_file($path)) {
        $decoded = json_decode((string)@file_get_contents($path), true);
        if (is_array($decoded)) {
            $events = $decoded;
        }
    }
    array_unshift($events, [
        'time'     => date('Y-m-d H:i:s'),
        'type'     => $type,
        'severity' => $severity,
        'title'    => $title,
        'details'  => mb_substr($details, 0, 500),
    ]);
    $events = array_slice($events, 0, 30);
    @file_put_contents($path, (string)json_encode($events, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function frGetRecentServiceEvents(int $limit = 15): array
{
    $path = frServiceEventsPath();
    if (!is_file($path)) {
        return [];
    }
    $decoded = json_decode((string)@file_get_contents($path), true);
    if (!is_array($decoded)) {
        return [];
    }
    return array_slice($decoded, 0, max(1, $limit));
}

/**
 * Nativer PHP-Socket-SMTP-Client (SSL Port 465 / STARTTLS Port 587) ohne externe Abhängigkeiten.
 */
function frSendViaSmtp(array $cfg, string $to, string $subjectPlain, string $body): array
{
    $host = trim((string)($cfg['smtp_host'] ?? ''));
    $port = (int)($cfg['smtp_port'] ?? 587);
    $user = trim((string)($cfg['smtp_user'] ?? ''));
    $pass = (string)($cfg['smtp_pass'] ?? '');
    $from = trim((string)($cfg['from_email'] ?? $to));

    if ($host === '') {
        return ['ok' => false, 'error' => 'Kein SMTP-Server konfiguriert.'];
    }

    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx    = stream_context_create([
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
        ],
    ]);

    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return ['ok' => false, 'error' => "SMTP-Verbindung zu {$host}:{$port} fehlgeschlagen ({$errno}: {$errstr})."];
    }
    stream_set_timeout($fp, 12);

    $readResp = static function () use ($fp): array {
        $lines = [];
        $code  = 0;
        while (!feof($fp)) {
            $line = fgets($fp, 1024);
            if ($line === false) {
                break;
            }
            $lines[] = rtrim($line, "\r\n");
            if (preg_match('/^(\d{3})([\s-])/', $line, $m)) {
                $code = (int)$m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return ['code' => $code, 'text' => implode(' | ', $lines)];
    };

    $sendCmd = static function (string $cmd, array $expectCodes) use ($fp, $readResp): array {
        fwrite($fp, $cmd . "\r\n");
        $r = $readResp();
        if (!in_array($r['code'], $expectCodes, true)) {
            return ['ok' => false, 'error' => "SMTP-Fehler ({$r['code']}): {$r['text']}"];
        }
        return ['ok' => true, 'resp' => $r];
    };

    $greet = $readResp();
    if ($greet['code'] !== 220) {
        fclose($fp);
        return ['ok' => false, 'error' => "Unerwartete SMTP-Begrüßung ({$greet['code']}): {$greet['text']}"];
    }

    $ehloDomain = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'filmrausch-production.com')) ?: 'filmrausch-production.com';
    $r = $sendCmd('EHLO ' . $ehloDomain, [250]);
    if (!$r['ok']) {
        fclose($fp);
        return $r;
    }

    // Bei Port 587 (oder wenn STARTTLS angeboten wird und nicht schon SSL) auf TLS upgraden
    if ($port !== 465 && stripos((string)($r['resp']['text'] ?? ''), 'STARTTLS') !== false) {
        $r = $sendCmd('STARTTLS', [220]);
        if (!$r['ok']) {
            fclose($fp);
            return $r;
        }
        $cryptoOk = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        if (!$cryptoOk) {
            fclose($fp);
            return ['ok' => false, 'error' => 'STARTTLS-Verschlüsselung konnte nicht ausgehandelt werden.'];
        }
        $r = $sendCmd('EHLO ' . $ehloDomain, [250]);
        if (!$r['ok']) {
            fclose($fp);
            return $r;
        }
    }

    // AUTH LOGIN
    if ($user !== '') {
        $r = $sendCmd('AUTH LOGIN', [334]);
        if (!$r['ok']) {
            fclose($fp);
            return ['ok' => false, 'error' => 'SMTP-Authentifizierung abgelehnt: ' . $r['error']];
        }
        $r = $sendCmd(base64_encode($user), [334]);
        if (!$r['ok']) {
            fclose($fp);
            return ['ok' => false, 'error' => 'SMTP-Benutzername abgelehnt: ' . $r['error']];
        }
        $r = $sendCmd(base64_encode($pass), [235]);
        if (!$r['ok']) {
            fclose($fp);
            return ['ok' => false, 'error' => 'SMTP-Passwort/Login fehlgeschlagen: ' . $r['error']];
        }
    }

    $r = $sendCmd("MAIL FROM:<{$from}>", [250]);
    if (!$r['ok']) {
        fclose($fp);
        return $r;
    }

    $r = $sendCmd("RCPT TO:<{$to}>", [250, 251]);
    if (!$r['ok']) {
        fclose($fp);
        return $r;
    }

    $r = $sendCmd('DATA', [354]);
    if (!$r['ok']) {
        fclose($fp);
        return $r;
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subjectPlain) . '?=';
    $msgId          = '<' . bin2hex(random_bytes(8)) . '@' . $ehloDomain . '>';
    $normBody       = str_replace(["\r\n", "\r"], "\n", $body);
    $normBody       = preg_replace('/^\./m', '..', $normBody);
    $normBody       = str_replace("\n", "\r\n", (string)$normBody);

    $rawMail = "Date: " . date('r') . "\r\n"
        . "Message-ID: {$msgId}\r\n"
        . "From: Filmrausch Monitor <{$from}>\r\n"
        . "To: <{$to}>\r\n"
        . "Reply-To: <{$from}>\r\n"
        . "Subject: {$encodedSubject}\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: 8bit\r\n"
        . "\r\n"
        . $normBody . "\r\n.";

    $r = $sendCmd($rawMail, [250]);
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);

    return $r['ok'] ? ['ok' => true, 'error' => ''] : $r;
}

/**
 * Sendet eine Störungs-E-Mail (bevorzugt per SMTP, sonst per mail() mit -f Envelope-Sender).
 */
function frSendServiceAlert(string $type, string $title, string $details = '', bool $forceSend = false): array
{
    $severity = ($type === 'test_alert') ? 'info' : 'error';
    frLogServiceEvent($type, $severity, $title, $details);

    $cfg = frGetAlertsConfig();
    if (!$forceSend && empty($cfg['enabled'])) {
        return ['sent' => false, 'reason' => 'disabled', 'detail' => 'Benachrichtigungen sind deaktiviert.'];
    }

    $to   = trim((string)($cfg['email'] ?? ''));
    $from = trim((string)($cfg['from_email'] ?? $to)) ?: $to;
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'reason' => 'invalid_email', 'detail' => 'Ungültige Empfänger-E-Mail.'];
    }

    // Cooldown-Prüfung (verhindert Mail-Flut)
    $cooldownPath = frAlertsCooldownPath();
    $cooldowns    = [];
    if (is_file($cooldownPath)) {
        $dec = json_decode((string)@file_get_contents($cooldownPath), true);
        if (is_array($dec)) {
            $cooldowns = $dec;
        }
    }
    $now = time();
    if (!$forceSend && isset($cooldowns[$type]) && ($now - (int)$cooldowns[$type]) < (int)$cfg['cooldown_sec']) {
        return ['sent' => false, 'reason' => 'cooldown', 'detail' => 'Cooldown aktiv (max. 1x pro 30 Min.).'];
    }

    $host         = (string)($_SERVER['HTTP_HOST'] ?? 'www.filmrausch-production.com');
    $reqUri       = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $subjectPlain = '[Filmrausch Monitor] ' . $title;
    $body         = "Automatische Meldung vom Filmrausch-Website-Monitor\n"
        . "===================================================\n\n"
        . "Ereignis:  {$title}\n"
        . "Typ:       {$type}\n"
        . "Zeitpunkt: " . date('d.m.Y H:i:s') . " (Serverzeit)\n"
        . "Domain:    {$host}\n"
        . "Pfad:      {$reqUri}\n\n"
        . "Details:\n" . ($details !== '' ? $details : 'Keine weiteren Details.') . "\n\n"
        . "--\nDiese Nachricht wird automatisch vom Filmrausch CMS (max. 1x pro 30 Min. je Störungstyp) versendet.\n";

    $ok     = false;
    $detail = '';
    $via    = 'mail';

    if (!empty($cfg['smtp_host'])) {
        $via = 'smtp';
        $res = frSendViaSmtp($cfg, $to, $subjectPlain, $body);
        $ok     = !empty($res['ok']);
        $detail = (string)($res['error'] ?? '');
    } else {
        $subject = '=?UTF-8?B?' . base64_encode($subjectPlain) . '?=';
        $headers = implode("\r\n", [
            "From: Filmrausch Monitor <{$from}>",
            "Reply-To: {$from}",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'X-Mailer: Filmrausch-CMS-Monitor',
        ]);
        $extraParam = '-f' . escapeshellarg($from);
        $ok = @mail($to, $subject, $body, $headers, $extraParam);
        if (!$ok) {
            $detail = 'PHP mail() wurde vom Server abgelehnt. Bitte konfiguriere einen SMTP-Server (z. B. mail.your-server.de, Port 587).';
        }
    }

    if ($ok && !$forceSend) {
        $cooldowns[$type] = $now;
        @file_put_contents($cooldownPath, (string)json_encode($cooldowns, JSON_PRETTY_PRINT), LOCK_EX);
    }

    return [
        'sent'   => (bool)$ok,
        'via'    => $via,
        'reason' => $ok ? 'ok' : ($via . '_failed'),
        'detail' => $detail,
    ];
}
