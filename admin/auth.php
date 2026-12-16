<?php
// admin/auth.php
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

startSecureAdminSession();

/**
 * Beendet unautorisierte Anfragen sauber: bei Fetch/AJAX-Aufrufen als JSON (HTTP 401), sonst per Redirect zum Login.
 */
function denyAdminAccess(string $reason = ''): void
{
    destroyAdminSession();

    $acceptHeader = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    $contentType  = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    $scriptName   = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $isJsonApi    = strpos($scriptName, 'api_') === 0
        || strpos($acceptHeader, 'application/json') !== false
        || strpos($contentType, 'application/json') !== false;

    if ($isJsonApi) {
        if (!headers_sent()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'message' => 'Sitzung abgelaufen. Bitte neu anmelden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $target = 'login.php' . ($reason !== '' ? '?reason=' . rawurlencode($reason) : '');
    if (!headers_sent()) {
        header('Location: ' . $target);
    }
    exit;
}

// 1. Basis-Prüfung der Login-Session
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true || empty($_SESSION['admin_user_id'])) {
    denyAdminAccess();
}

// 2. Automatischer Inaktivitäts-Timeout (2 Stunden)
if (isset($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > ADMIN_SESSION_IDLE_TIMEOUT) {
    denyAdminAccess('timeout');
}
$_SESSION['last_activity'] = time();

// 3. Periodische Rotation der Session-ID (alle 15 Minuten) gegen Session-Hijacking
if (!headers_sent()) {
    if (!isset($_SESSION['last_regenerated']) || (time() - (int)$_SESSION['last_regenerated']) > ADMIN_SESSION_ROTATE_PERIOD) {
        session_regenerate_id(true);
        $_SESSION['last_regenerated'] = time();
    }
}

// 4. Live-Abgleich gegen die Datenbank: Existiert das Konto noch & stimmt der Passwort-Hash noch überein?
//    Wird ein Konto gelöscht oder sein Passwort auf einem anderen Gerät geändert, greift die Sperre sofort!
if ($pdo instanceof PDO) {
    $authStmt = $pdo->prepare("SELECT id, username, display_name, password FROM users WHERE id = ? LIMIT 1");
    $authStmt->execute([(int)$_SESSION['admin_user_id']]);
    $activeAdmin = $authStmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$activeAdmin
        || empty($_SESSION['admin_auth_hash'])
        || !hash_equals((string)$_SESSION['admin_auth_hash'], computeSessionAuthHash((string)$activeAdmin['password']))
    ) {
        denyAdminAccess('expired');
    }

    // Aktuellen Benutzernamen & Anzeigenamen in der Session synchron halten
    $_SESSION['admin_user']         = (string)$activeAdmin['username'];
    $_SESSION['admin_display_name'] = trim((string)($activeAdmin['display_name'] ?? ''));
}

// CSRF-Token für geschützte Formulare und den Logout-Link bereitstellen
$admin_csrf_token = getAdminCsrfToken();

// 5. Zentraler CSRF-Schutz für alle zustandsverändernden Admin-POST-Anfragen
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $submittedCsrf = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
    if (!verifyAdminCsrfToken($submittedCsrf)) {
        $acceptHeader = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        $contentType  = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        $scriptName   = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $isAjaxOrApi  = strpos($scriptName, 'api_') === 0
            || isset($_SERVER['HTTP_X_CSRF_TOKEN'])
            || strpos($acceptHeader, 'application/json') !== false
            || strpos($contentType, 'application/json') !== false
            || isset($_POST['action']);

        if (!headers_sent()) {
            http_response_code(403);
            if ($isAjaxOrApi) {
                header('Content-Type: application/json; charset=utf-8');
            }
        }
        if ($isAjaxOrApi) {
            echo json_encode([
                'success' => false,
                'message' => 'Ungültiges Sicherheits-Token (CSRF). Bitte lade die Seite einmal neu.',
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo 'Ungültiges Sicherheits-Token (CSRF). Bitte lade die Seite neu.';
        }
        exit;
    }
}
