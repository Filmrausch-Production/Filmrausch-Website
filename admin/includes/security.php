<?php
// admin/includes/security.php
// Zentrale Sicherheits-, Kryptographie-, Session-, CSRF- und Rate-Limiting-Funktionen für das Filmrausch CMS Backend.

const ADMIN_BCRYPT_COST           = 12;
const ADMIN_SESSION_IDLE_TIMEOUT  = 7200; // 2 Stunden Inaktivitäts-Timeout
const ADMIN_SESSION_ROTATE_PERIOD = 900;  // Session-ID alle 15 Minuten rotieren
const ADMIN_LOGIN_MAX_ATTEMPTS    = 5;    // Max. Fehlversuche pro IP im Zeitfenster
const ADMIN_LOGIN_WINDOW_MINUTES  = 15;   // Sperrfenster in Minuten

// Vorberechneter echter Bcrypt-Hash (Cost 12) für konstante Laufzeit bei unbekannten Benutzernamen (verhindert Timing-Angriffe)
const ADMIN_DUMMY_BCRYPT_HASH = '$2y$12$uyCOMC/8GHy5sVmm0QHsXerjsRrWLq1kl2s9gYCoS56GZB5PiscWy';

/**
 * Prüft zuverlässig, ob die aktuelle Anfrage über HTTPS läuft (inkl. Reverse-Proxy / KonsoleH).
 */
function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return false;
}

/**
 * Setzt strikte Sicherheits- und No-Cache-Header für alle Admin-Antworten.
 * X-Frame-Options steht bewusst auf SAMEORIGIN, damit die Live-Vorschau (preview.php) in edit_page.php funktioniert,
 * während fremde Websites das Backend niemals per Iframe einbetten können (Clickjacking-Schutz).
 */
function sendAdminSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

/**
 * Startet eine kryptographisch abgesicherte PHP-Session (Strict Mode, HttpOnly, SameSite=Strict, Secure unter HTTPS).
 */
function startSecureAdminSession(): void
{
    sendAdminSecurityHeaders();

    if (session_status() === PHP_SESSION_NONE) {
        if (!headers_sent()) {
            @ini_set('session.use_strict_mode', '1');
            @ini_set('session.use_only_cookies', '1');
            @ini_set('session.use_trans_sid', '0');
            @ini_set('session.cookie_httponly', '1');

            session_name('FR_ADMIN_SESS');
            session_set_cookie_params([
                'lifetime' => 0,
                'path'     => '/',
                'domain'   => '',
                'secure'   => isHttpsRequest(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
        session_start();
    }
}

/**
 * Vernichtet die aktuelle Admin-Session vollständig inklusive Session-Cookie im Browser.
 */
function destroyAdminSession(): void
{
    $_SESSION = [];

    if (!headers_sent() && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'] ?: '',
            'secure'   => (bool)$params['secure'],
            'httponly' => (bool)$params['httponly'],
            'samesite' => $params['samesite'] ?: 'Strict',
        ]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Liefert das 256-Bit CSRF-Token der aktuellen Session (oder erzeugt es per CSPRNG random_bytes).
 */
function getAdminCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || strlen($_SESSION['csrf_token']) < 64) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Prüft ein übergebenes CSRF-Token zeitkonstant via hash_equals().
 */
function verifyAdminCsrfToken(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Berechnet einen Einweg-Fingerabdruck des aktuellen Passwort-Hashes für die sofortige Session-Invalidierung
 * auf anderen Geräten, sobald ein Passwort geändert wird.
 */
function computeSessionAuthHash(string $passwordHash): string
{
    return hash_hmac('sha256', $passwordHash, 'filmrausch_cms_session_binding_v1');
}

/**
 * Hasht ein Klartext-Passwort kryptographisch sicher mit Bcrypt (Cost 12 + 128-Bit CSPRNG-Salt).
 */
function hashAdminPassword(string $plainPassword): string
{
    return password_hash($plainPassword, PASSWORD_BCRYPT, ['cost' => ADMIN_BCRYPT_COST]);
}

/**
 * Prüft, ob ein gespeicherter Passwort-Hash auf stärkere Kostenparameter aktualisiert werden sollte.
 */
function needsAdminPasswordRehash(string $storedHash): bool
{
    return password_needs_rehash($storedHash, PASSWORD_BCRYPT, ['cost' => ADMIN_BCRYPT_COST]);
}

/**
 * Zeitkonstante Passwort-Prüfung: Führt auch bei nicht existierendem Benutzer garantiert eine echte
 * Bcrypt-Berechnung (Cost 12) durch, damit Angreifer anhand der Antwortzeit keine Benutzernamen erraten können.
 */
function verifyPasswordConstantTime(string $plainPassword, ?string $storedHash): bool
{
    $targetHash = ($storedHash !== null && $storedHash !== '') ? $storedHash : ADMIN_DUMMY_BCRYPT_HASH;
    $valid      = password_verify($plainPassword, $targetHash);
    return ($storedHash !== null && $storedHash !== '') ? $valid : false;
}

/**
 * Validiert ein neues Passwort gegen moderne Sicherheitsanforderungen (OWASP / NIST):
 * - Mindestens 12 Zeichen (bis max. 128 Zeichen)
 * - Entweder lange Passphrase (>= 16 Zeichen) ODER Kombination aus Groß-/Kleinbuchstaben + Zahl/Sonderzeichen.
 *
 * @return string|null Fehlermeldung auf Deutsch oder null, wenn das Passwort stark genug ist.
 */
function validateAdminPasswordStrength(string $password): ?string
{
    $charLen = preg_match_all('/./us', $password);
    if ($charLen === false) {
        return 'Passwort enthält ungültige Zeichen.';
    }
    if ($charLen < 12) {
        return 'Das Passwort muss mindestens 12 Zeichen lang sein.';
    }
    if ($charLen > 128) {
        return 'Das Passwort darf maximal 128 Zeichen lang sein.';
    }

    // Lange Passphrasen ab 16 Zeichen sind nach NIST SP 800-63B direkt zulässig, sofern sie nicht nur aus 1 Zeichen bestehen
    if ($charLen < 16) {
        $hasLower   = (bool)preg_match('/[a-zäöüß]/u', $password);
        $hasUpper   = (bool)preg_match('/[A-ZÄÖÜ]/u', $password);
        $hasNumSpec = (bool)preg_match('/[0-9\W_]/u', $password);

        if (!$hasLower || !$hasUpper || !$hasNumSpec) {
            return 'Bitte verwende Groß- und Kleinbuchstaben sowie mindestens eine Zahl oder ein Sonderzeichen (oder wähle eine Passphrase ab 16 Zeichen).';
        }
    }

    return null;
}

/**
 * Validiert einen Admin-Benutzernamen (3–50 Zeichen, nur Buchstaben, Zahlen, Punkt, Unterstrich, Bindestrich).
 */
function validateAdminUsername(string $username): ?string
{
    $len = strlen($username);
    if ($len < 3 || $len > 50) {
        return 'Der Benutzername muss zwischen 3 und 50 Zeichen lang sein.';
    }
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
        return 'Der Benutzername darf nur Buchstaben (a–z), Zahlen, Punkte, Bindestriche und Unterstriche enthalten.';
    }
    return null;
}

/**
 * Ermittelt die Client-IP-Adresse für das Login-Rate-Limiting.
 */
function getClientIpAddress(): string
{
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
    }
    return '0.0.0.0';
}

/**
 * Stellt sicher, dass die Tabelle login_attempts existiert (Selbstheilungs-Fallback bei frischem Deployment).
 */
function ensureLoginAttemptsTable(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            username VARCHAR(50) NOT NULL DEFAULT '',
            attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ip_time (ip_address, attempted_at),
            INDEX idx_user_time (username, attempted_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $checked = true;
}

/**
 * Prüft, ob die aktuelle IP wegen zu vieler Fehlversuche vorübergehend gesperrt ist.
 *
 * @return int Verbleibende Sperrzeit in Minuten (0 = nicht gesperrt).
 */
function checkLoginRateLimitMinutes(PDO $pdo, string $ip): int
{
    ensureLoginAttemptsTable($pdo);

    // Alte Einträge (> 24 Stunden) schlank bereinigen
    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");

    $windowMin = ADMIN_LOGIN_WINDOW_MINUTES;
    $stmt      = $pdo->prepare("
        SELECT COUNT(*) AS fail_count,
               TIMESTAMPDIFF(SECOND, MIN(attempted_at), NOW()) AS elapsed_sec
        FROM login_attempts
        WHERE ip_address = ?
          AND attempted_at >= (NOW() - INTERVAL {$windowMin} MINUTE)
    ");
    $stmt->execute([$ip]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $failCount = (int)($row['fail_count'] ?? 0);
    if ($failCount < ADMIN_LOGIN_MAX_ATTEMPTS) {
        return 0;
    }

    $elapsedSec   = max(0, (int)($row['elapsed_sec'] ?? 0));
    $remainingSec = max(60, ($windowMin * 60) - $elapsedSec);
    return (int)ceil($remainingSec / 60);
}

/**
 * Protokolliert einen fehlgeschlagenen Login-Versuch für das Rate-Limiting.
 */
function recordFailedLoginAttempt(PDO $pdo, string $ip, string $username): void
{
    ensureLoginAttemptsTable($pdo);
    $cleanUser = substr(trim($username), 0, 50);
    $stmt      = $pdo->prepare("INSERT INTO login_attempts (ip_address, username, attempted_at) VALUES (?, ?, NOW())");
    $stmt->execute([$ip, $cleanUser]);
}

/**
 * Löscht fehlgeschlagene Login-Versuche einer IP nach erfolgreicher Anmeldung.
 */
function clearFailedLoginAttempts(PDO $pdo, string $ip): void
{
    ensureLoginAttemptsTable($pdo);
    $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ?");
    $stmt->execute([$ip]);
}
