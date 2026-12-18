<?php
// includes/alerts.php – Datenbankunabhängige E-Mail-Störungsmeldungen mit 30-Minuten-Cooldown & Ereignis-Protokoll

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
        'cooldown_sec' => max(60, (int)($decoded['cooldown_sec'] ?? 1800)),
    ];
}

function frSaveAlertsConfig(array $cfg): bool
{
    $clean = [
        'enabled'      => !empty($cfg['enabled']),
        'email'        => trim((string)($cfg['email'] ?? 'anfrage@filmrausch-production.com')),
        'cooldown_sec' => max(60, (int)($cfg['cooldown_sec'] ?? 1800)),
        'updated_at'   => date('c'),
    ];
    if (!filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }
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
        'severity' => $severity, // error | warning | info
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
 * Sendet eine Störungs-E-Mail (mit 30-Minuten-Cooldown pro Fehlertyp, außer bei $forceSend = true für Test-Mails).
 */
function frSendServiceAlert(string $type, string $title, string $details = '', bool $forceSend = false): array
{
    $severity = ($type === 'test_alert') ? 'info' : 'error';
    frLogServiceEvent($type, $severity, $title, $details);

    $cfg = frGetAlertsConfig();
    if (!$forceSend && empty($cfg['enabled'])) {
        return ['sent' => false, 'reason' => 'disabled'];
    }

    $to = trim((string)($cfg['email'] ?? ''));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'reason' => 'invalid_email'];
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
        return ['sent' => false, 'reason' => 'cooldown'];
    }

    $host    = (string)($_SERVER['HTTP_HOST'] ?? 'www.filmrausch-production.com');
    $reqUri  = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $subject = '=?UTF-8?B?' . base64_encode('[Filmrausch Monitor] ' . $title) . '?=';
    $body    = "Automatische Meldung vom Filmrausch-Website-Monitor\n"
        . "===================================================\n\n"
        . "Ereignis:  {$title}\n"
        . "Typ:       {$type}\n"
        . "Zeitpunkt: " . date('d.m.Y H:i:s') . " (Serverzeit)\n"
        . "Domain:    {$host}\n"
        . "Pfad:      {$reqUri}\n\n"
        . "Details:\n" . ($details !== '' ? $details : 'Keine weiteren Details.') . "\n\n"
        . "--\nDiese Nachricht wird automatisch vom Filmrausch CMS (max. 1x pro 30 Min. je Störungstyp) versendet.\n";

    $headers = implode("\r\n", [
        'From: Filmrausch Monitor <noreply@filmrausch-production.com>',
        'Reply-To: ' . $to,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: Filmrausch-CMS-Monitor',
    ]);

    $ok = @mail($to, $subject, $body, $headers);
    if ($ok && !$forceSend) {
        $cooldowns[$type] = $now;
        @file_put_contents($cooldownPath, (string)json_encode($cooldowns, JSON_PRETTY_PRINT), LOCK_EX);
    }

    return ['sent' => (bool)$ok, 'reason' => $ok ? 'ok' : 'mail_failed'];
}
