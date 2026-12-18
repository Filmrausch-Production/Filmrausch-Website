<?php
// contact_submit.php – Serverseitiges Kontaktformular-Relay mit 5-Schicht-Spam-Schutz (100 % lokal, DSGVO-konform)
ob_start();
require_once __DIR__ . '/includes/maintenance.php';
if (frIsScopeInMaintenance('contact') && !frHasMaintenanceBypassAccess()) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'Das Kontaktformular wird gerade kurz gewartet. Bitte schreibe uns direkt an anfrage@filmrausch-production.com.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
require_once __DIR__ . '/includes/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

// Google Forms Ziel-URL bleibt ausschließlich serverseitig verborgen
const FR_GOOGLE_FORM_URL = 'https://docs.google.com/forms/d/e/1FAIpQLSedYJ_e9UqTNoj9rCAKrqa1C7Sy2_MDOCjOsuwSAx5wfAoC7g/formResponse';
const FR_POW_MAX_NUMBER  = 75000;
const FR_POW_TTL_SEC     = 600;   // 10 Minuten Gültigkeit pro Challenge
const FR_MIN_FILL_SEC    = 3;     // Mindest-Ausfüllzeit in Sekunden
const FR_RATE_WINDOW_SEC = 900;   // 15 Minuten Rate-Limit-Fenster
const FR_RATE_MAX_HITS   = 3;     // Max. 3 Anfragen pro 15 Minuten pro IP-Hash

function frContactJson(array $payload, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function frContactHmacSecret(): string
{
    $dbPass = isset($GLOBALS['password']) ? (string)$GLOBALS['password'] : '';
    $dbName = isset($GLOBALS['dbname']) ? (string)$GLOBALS['dbname'] : '';
    return hash('sha256', 'fr_contact_pow_v1|' . $dbPass . '|' . $dbName . '|' . __DIR__);
}

function frEnsureContactSecurityTable(?PDO $pdo): void
{
    if (!($pdo instanceof PDO)) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS contact_security (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entry_type ENUM('nonce','rate') NOT NULL,
            entry_hash CHAR(64) NOT NULL,
            created_at INT UNSIGNED NOT NULL,
            INDEX idx_type_hash (entry_type, entry_hash),
            INDEX idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS contact_inquiries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            salutation VARCHAR(40) NOT NULL DEFAULT '',
            name VARCHAR(160) NOT NULL,
            company VARCHAR(160) NOT NULL DEFAULT '',
            email VARCHAR(200) NOT NULL,
            phone VARCHAR(80) NOT NULL DEFAULT '',
            project_type VARCHAR(80) NOT NULL DEFAULT '',
            message TEXT NOT NULL,
            status ENUM('new','read','done') NOT NULL DEFAULT 'new',
            relay_status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
            relay_http_code INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status_created (status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    // Abgelaufene Einträge (> 24h) periodisch bereinigen
    $cutoff = time() - 86400;
    $del = $pdo->prepare("DELETE FROM contact_security WHERE created_at < ?");
    $del->execute([$cutoff]);
}

function frGetClientIpHash(string $secret): string
{
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    return hash_hmac('sha256', 'ip|' . $ip, $secret);
}

$secret = frContactHmacSecret();
$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

// === 1. PROOF-OF-WORK CHALLENGE AUSSTELLEN ===
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'challenge') {
    $salt         = bin2hex(random_bytes(16));
    $secretNumber = random_int(12000, 58000);
    $challenge    = hash('sha256', $salt . ':' . $secretNumber);
    $ts           = time();
    $exp          = $ts + FR_POW_TTL_SEC;
    $sig          = hash_hmac('sha256', "{$salt}|{$challenge}|{$ts}|{$exp}", $secret);

    frContactJson([
        'success'    => true,
        'salt'       => $salt,
        'challenge'  => $challenge,
        'ts'         => $ts,
        'exp'        => $exp,
        'max_number' => FR_POW_MAX_NUMBER,
        'sig'        => $sig,
    ]);
}

// === 2. KONTAKTANFRAGE PRÜFEN & AN GOOGLE FORMS WEITERLEITEN ===
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    frContactJson(['success' => false, 'message' => 'Ungültige Anfragemethode.'], 405);
}

// JSON- oder FormData-Body lesen
$rawBody = (string)file_get_contents('php://input');
$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
if (strpos($contentType, 'application/json') !== false && $rawBody !== '') {
    $data = json_decode($rawBody, true);
    if (!is_array($data)) {
        frContactJson(['success' => false, 'message' => 'Ungültiges Anfrageformat.'], 400);
    }
} else {
    $data = $_POST;
}

// Schicht 1: Unsichtbares Honeypot-Feld (Bots füllen es aus -> still verwerfen)
$honeypot = trim((string)($data['website_url'] ?? ''));
if ($honeypot !== '') {
    frContactJson(['success' => true, 'message' => 'Vielen Dank für deine Anfrage!']);
}

// Schicht 2: Signierter Formular-Zeitstempel & Mindest-Ausfüllzeit
$formTs    = (int)($data['form_ts'] ?? 0);
$formTsSig = (string)($data['form_ts_sig'] ?? '');
$expectedFormSig = hash_hmac('sha256', 'form_ts|' . $formTs, $secret);
$now = time();

if ($formTs <= 0 || !hash_equals($expectedFormSig, $formTsSig)) {
    frContactJson(['success' => false, 'message' => 'Sicherheitsprüfung fehlgeschlagen. Bitte lade die Seite kurz neu.'], 400);
}
if (($now - $formTs) < FR_MIN_FILL_SEC) {
    frContactJson(['success' => false, 'message' => 'Das Formular wurde zu schnell abgesendet. Bitte prüfe deine Eingaben und versuche es erneut.'], 429);
}
if (($now - $formTs) > 86400) {
    frContactJson(['success' => false, 'message' => 'Die Formular-Sitzung ist abgelaufen. Bitte lade die Seite kurz neu.'], 400);
}

// Schicht 3: Kryptografische Proof-of-Work-Verifizierung
$powRaw = $data['pow_payload'] ?? '';
$pow = is_array($powRaw) ? $powRaw : json_decode((string)$powRaw, true);
if (!is_array($pow)) {
    frContactJson(['success' => false, 'message' => 'Bitte bestätige zuerst das Sicherheitsfeld („Ich bin kein Roboter“).'], 400);
}

$salt      = (string)($pow['salt'] ?? '');
$challenge = (string)($pow['challenge'] ?? '');
$powTs     = (int)($pow['ts'] ?? 0);
$powExp    = (int)($pow['exp'] ?? 0);
$powSig    = (string)($pow['sig'] ?? '');
$solution  = $pow['solution'] ?? null;

if ($salt === '' || $challenge === '' || $powSig === '' || !is_numeric($solution)) {
    frContactJson(['success' => false, 'message' => 'Unvollständige Sicherheitsprüfung. Bitte bestätige das Sicherheitsfeld erneut.'], 400);
}
if ($powExp < $now) {
    frContactJson(['success' => false, 'message' => 'Die Sicherheitsprüfung ist abgelaufen. Bitte klicke das Sicherheitsfeld erneut an.'], 400);
}

$expectedPowSig = hash_hmac('sha256', "{$salt}|{$challenge}|{$powTs}|{$powExp}", $secret);
if (!hash_equals($expectedPowSig, $powSig)) {
    frContactJson(['success' => false, 'message' => 'Ungültige Signatur der Sicherheitsprüfung. Bitte lade die Seite neu.'], 400);
}

$solInt = (int)$solution;
if ($solInt < 0 || $solInt > FR_POW_MAX_NUMBER || !hash_equals($challenge, hash('sha256', $salt . ':' . $solInt))) {
    frContactJson(['success' => false, 'message' => 'Sicherheitsprüfung nicht bestanden. Bitte versuche es erneut.'], 400);
}

// Schicht 3b & 4: Replay-Schutz (Einmal-Nonce) & IP-Rate-Limit in MariaDB
try {
    frEnsureContactSecurityTable($pdo);
    if ($pdo instanceof PDO) {
        $nonceHash = hash('sha256', $challenge);
        $chkNonce  = $pdo->prepare("SELECT COUNT(*) FROM contact_security WHERE entry_type = 'nonce' AND entry_hash = ?");
        $chkNonce->execute([$nonceHash]);
        if ((int)$chkNonce->fetchColumn() > 0) {
            frContactJson(['success' => false, 'message' => 'Diese Sicherheitsprüfung wurde bereits verwendet. Bitte klicke das Sicherheitsfeld erneut an.'], 400);
        }

        $ipHash = frGetClientIpHash($secret);
        $windowStart = $now - FR_RATE_WINDOW_SEC;
        $chkRate = $pdo->prepare("SELECT COUNT(*) FROM contact_security WHERE entry_type = 'rate' AND entry_hash = ? AND created_at >= ?");
        $chkRate->execute([$ipHash, $windowStart]);
        if ((int)$chkRate->fetchColumn() >= FR_RATE_MAX_HITS) {
            frContactJson(['success' => false, 'message' => 'Zu viele Anfragen in kurzer Zeit. Bitte warte einige Minuten und versuche es erneut.'], 429);
        }

        // Nonce als verbraucht markieren
        $insNonce = $pdo->prepare("INSERT INTO contact_security (entry_type, entry_hash, created_at) VALUES ('nonce', ?, ?)");
        $insNonce->execute([$nonceHash, $now]);
    }
} catch (\Throwable $e) {
    error_log('contact_submit.php security DB error: ' . $e->getMessage());
}

// Schicht 5: Serverseitige Feld-Validierung
$salutation = trim((string)($data['salutation'] ?? ''));
$name       = trim((string)($data['name'] ?? ''));
$company    = trim((string)($data['company'] ?? ''));
$email      = trim((string)($data['email'] ?? ''));
$phone      = trim((string)($data['phone'] ?? ''));
$type       = trim((string)($data['type'] ?? ''));
$message    = trim((string)($data['message'] ?? ''));
$privacy    = !empty($data['privacy']);

$allowedSalutations = ['Keine Angabe', 'Frau', 'Herr', 'Divers'];
$allowedTypes       = ['Kultur', 'Event', 'Start-up', 'Imagefilm', 'Spielfilm', 'Dokumentarfilm', 'Kunstfilm', 'Andere'];

if (!in_array($salutation, $allowedSalutations, true)) {
    frContactJson(['success' => false, 'message' => 'Bitte wähle eine gültige Anrede aus.'], 400);
}
if ($name === '' || mb_strlen($name) > 150) {
    frContactJson(['success' => false, 'message' => 'Bitte gib deinen Vor- und Nachnamen an.'], 400);
}
if (mb_strlen($company) > 150) {
    $company = mb_substr($company, 0, 150);
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 200) {
    frContactJson(['success' => false, 'message' => 'Bitte gib eine gültige E-Mail-Adresse an.'], 400);
}
if ($phone === '' || mb_strlen($phone) > 60) {
    frContactJson(['success' => false, 'message' => 'Bitte gib eine Telefonnummer an.'], 400);
}
if (!in_array($type, $allowedTypes, true)) {
    frContactJson(['success' => false, 'message' => 'Bitte wähle eine gültige Projektart aus.'], 400);
}
if ($message === '' || mb_strlen($message) > 5000) {
    frContactJson(['success' => false, 'message' => 'Bitte beschreibe uns kurz deine Vision (max. 5.000 Zeichen).'], 400);
}
if (!$privacy) {
    frContactJson(['success' => false, 'message' => 'Bitte stimme der Datenschutzerklärung zu.'], 400);
}

// Lokales Backup der Anfrage in MariaDB speichern, bevor an Google Forms weitergeleitet wird
$savedInquiryId = 0;
try {
    if ($pdo instanceof PDO) {
        $insInq = $pdo->prepare("
            INSERT INTO contact_inquiries (salutation, name, company, email, phone, project_type, message, status, relay_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'new', 'pending')
        ");
        $insInq->execute([$salutation, $name, $company, $email, $phone, $type, $message]);
        $savedInquiryId = (int)$pdo->lastInsertId();
    }
} catch (\Throwable $e) {
    error_log('contact_submit.php inquiry backup error: ' . $e->getMessage());
}

// Serverseitige Weiterleitung an Google Forms per cURL
$relayOk  = false;
$httpCode = 0;
$curlErr  = '';

if (function_exists('curl_init')) {
    $postFields = http_build_query([
        'entry.205965098'  => $salutation,
        'entry.1803228710' => $name,
        'entry.263733472'  => $company,
        'entry.124849558'  => $email,
        'entry.1891578847' => $phone,
        'entry.1003662696' => $type,
        'entry.1984743621' => $message,
    ]);

    $ch = curl_init(FR_GOOGLE_FORM_URL);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/x-www-form-urlencoded; charset=utf-8',
        ],
    ]);
    curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    if (PHP_VERSION_ID < 80500 && function_exists('curl_close')) {
        @curl_close($ch);
    }
    $relayOk = ($curlErr === '' && $httpCode >= 200 && $httpCode < 400);
} else {
    $curlErr = 'cURL extension missing';
}

if ($savedInquiryId > 0 && $pdo instanceof PDO) {
    try {
        $updInq = $pdo->prepare("UPDATE contact_inquiries SET relay_status = ?, relay_http_code = ? WHERE id = ?");
        $updInq->execute([$relayOk ? 'sent' : 'failed', $httpCode > 0 ? $httpCode : null, $savedInquiryId]);
    } catch (\Throwable $e) {
        error_log('contact_submit.php inquiry status update error: ' . $e->getMessage());
    }
}

if (!$relayOk) {
    error_log("contact_submit.php Google Forms relay failed: HTTP {$httpCode} | {$curlErr}");
    if (is_file(__DIR__ . '/includes/alerts.php')) {
        require_once __DIR__ . '/includes/alerts.php';
        frSendServiceAlert(
            'contact_relay_failed',
            'Kontaktformular: Google-Forms-Weiterleitung fehlgeschlagen',
            "HTTP-Status: {$httpCode}\ncURL-Fehler: {$curlErr}\nHinweis: Die Anfrage (#{$savedInquiryId}) wurde lokal im CMS unter Anfragen gesichert."
        );
    }
    // Wenn die Anfrage zumindest lokal im CMS-Backup sicher gelandet ist, Nutzer trotzdem erfolgreich bestätigen
    if ($savedInquiryId <= 0) {
        frContactJson([
            'success' => false,
            'message' => 'Die Anfrage konnte momentan nicht übermittelt werden. Bitte versuche es in Kürze erneut oder schreibe direkt an anfrage@filmrausch-production.com.',
        ], 502);
    }
}

// Erfolgreichen Versand im Rate-Limit zählen
try {
    if ($pdo instanceof PDO) {
        $ipHash  = frGetClientIpHash($secret);
        $insRate = $pdo->prepare("INSERT INTO contact_security (entry_type, entry_hash, created_at) VALUES ('rate', ?, ?)");
        $insRate->execute([$ipHash, $now]);
    }
} catch (\Throwable $e) {
    error_log('contact_submit.php rate log error: ' . $e->getMessage());
}

frContactJson(['success' => true, 'message' => 'Vielen Dank für deine Anfrage!']);
