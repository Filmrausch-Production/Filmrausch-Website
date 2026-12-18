<?php
// includes/maintenance.php – Datenbankunabhängiges Wartungs-, Bereichs- & Snapshot-System

function frMaintenanceCacheDir(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function frMaintenanceConfigPath(): string
{
    return frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'maintenance.json';
}

function frDefaultMaintenanceConfig(): array
{
    return [
        'full_db'         => false,
        'active_503_slug' => 'system-wartung',
        'scopes'          => [
            'projects' => false,
            'contact'  => false,
            'media'    => false,
        ],
        'preview_token'      => '',
        'preview_expires_at' => 0,
        'updated_at'         => null,
    ];
}

function frGetMaintenanceConfig(): array
{
    $defaults = frDefaultMaintenanceConfig();
    $path     = frMaintenanceConfigPath();
    if (!is_file($path)) {
        return $defaults;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || trim($raw) === '') {
        return $defaults;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return $defaults;
    }
    $cfg = array_merge($defaults, $decoded);
    $cfg['scopes'] = array_merge($defaults['scopes'], is_array($decoded['scopes'] ?? null) ? $decoded['scopes'] : []);
    $cfg['full_db'] = !empty($cfg['full_db']);
    $cfg['scopes']['projects'] = !empty($cfg['scopes']['projects']);
    $cfg['scopes']['contact']  = !empty($cfg['scopes']['contact']);
    $cfg['scopes']['media']    = !empty($cfg['scopes']['media']);
    return $cfg;
}

function frSaveMaintenanceConfig(array $cfg): bool
{
    $merged = array_merge(frDefaultMaintenanceConfig(), $cfg);
    $merged['updated_at'] = date('c');
    $path = frMaintenanceConfigPath();
    $tmp  = $path . '.tmp.' . getmypid();
    $json = json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    if (@file_put_contents($tmp, (string)$json, LOCK_EX) === false) {
        return false;
    }
    return @rename($tmp, $path);
}

function frIsScopeInMaintenance(string $scope): bool
{
    $cfg = frGetMaintenanceConfig();
    if (!empty($cfg['full_db'])) {
        return true;
    }
    return !empty($cfg['scopes'][$scope]);
}

/**
 * Prüft leichtgewichtig (ohne DB!), ob ein Admin-Session-Cookie oder gültiger Preview-Token vorliegt.
 */
function frHasMaintenanceBypassAccess(): bool
{
    // 1. Eingeloggter Backend-Admin
    if (!empty($_COOKIE['FR_ADMIN_SESS'])) {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_name('FR_ADMIN_SESS');
            @session_start();
        }
        if (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true && !empty($_SESSION['admin_user_id'])) {
            return true;
        }
    }

    // 2. Geheimer Kunden-Vorschau-Link (?preview_token=... oder Cookie FR_PREVIEW_TOKEN)
    $cfg   = frGetMaintenanceConfig();
    $token = trim((string)($cfg['preview_token'] ?? ''));
    $exp   = (int)($cfg['preview_expires_at'] ?? 0);
    if ($token !== '' && ($exp === 0 || $exp >= time())) {
        $reqToken = trim((string)($_GET['preview_token'] ?? ''));
        if ($reqToken !== '' && hash_equals($token, $reqToken)) {
            if (!headers_sent()) {
                $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
                setcookie('FR_PREVIEW_TOKEN', $token, [
                    'expires'  => $exp > 0 ? $exp : (time() + 86400 * 7),
                    'path'     => '/',
                    'secure'   => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            return true;
        }
        $cookieToken = trim((string)($_COOKIE['FR_PREVIEW_TOKEN'] ?? ''));
        if ($cookieToken !== '' && hash_equals($token, $cookieToken)) {
            return true;
        }
    }

    return false;
}

/**
 * Liefert den statischen Wartungs-Snapshot (komplett ohne DB) mit HTTP 503 aus.
 */
function frServeStaticMaintenanceSnapshot(int $httpCode = 503): void
{
    if (!headers_sent()) {
        http_response_code($httpCode);
        if ($httpCode === 503) {
            header('Retry-After: 3600');
        }
        header('Content-Type: text/html; charset=utf-8');
    }
    $snap = frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'maintenance_snapshot.html';
    if (is_file($snap) && filesize($snap) > 100) {
        readfile($snap);
        exit;
    }
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>Wartungsarbeiten | Filmrausch Production</title>'
        . '<style>*{margin:0;padding:0;box-sizing:border-box}body{min-height:100vh;background:#0a1118;color:#e8ecef;font-family:sans-serif;display:flex;align-items:center;justify-content:center;padding:32px;text-align:center}.box{max-width:540px;border:1px solid rgba(223,202,155,.28);border-radius:8px;padding:44px 28px}h1{color:#dfca9b;margin:12px 0 14px;font-size:1.9rem}p{opacity:.82;line-height:1.6}</style>'
        . '</head><body><div class="box"><div style="color:#dfca9b;letter-spacing:3px;font-size:.78rem;text-transform:uppercase;">Backstage · Wartung</div>'
        . '<h1>Wir schneiden gerade die nächste Szene.</h1>'
        . '<p>Unsere Website wird kurz gewartet und ist in wenigen Minuten wieder für dich da.</p></div></body></html>';
    exit;
}

/**
 * Liefert das statische Startseiten-HTML-Backup aus (z. B. bei ungeplantem DB-Ausfall).
 */
function frServeStaticHomeBackup(): bool
{
    $snap = frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'index_backup.html';
    if (!is_file($snap) || filesize($snap) < 200) {
        return false;
    }
    if (!headers_sent()) {
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Filmrausch-Fallback: static-snapshot');
    }
    readfile($snap);
    return true;
}

/**
 * Rendert eine CMS-Seite aus Besuchersicht (ohne Admin-Overlay) und speichert sie atomar als statischen HTML-Snapshot.
 */
function frGenerateStaticSnapshot(?PDO $pdo, string $slug, string $targetFilename): bool
{
    if (!($pdo instanceof PDO)) {
        return false;
    }
    try {
        require_once __DIR__ . '/helpers.php';
        require_once __DIR__ . '/renderer.php';

        $stmt = $pdo->prepare('SELECT * FROM pages WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $page = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$page) {
            return false;
        }

        $settings           = !empty($page['settings_json']) ? (json_decode((string)$page['settings_json'], true) ?: []) : [];
        $tree               = !empty($page['content_json']) ? (json_decode((string)$page['content_json'], true) ?: []) : [];
        $is_home            = !empty($settings['use_frames']);
        $hide_navbar_on_top = !empty($settings['hide_navbar_on_top']);
        $page_title_override = (string)($page['title'] ?? 'Filmrausch Production');
        $base_path          = '/';
        $page_seo           = (isset($settings['seo']) && is_array($settings['seo'])) ? $settings['seo'] : [];
        if (empty($page_seo['meta_description']) && !empty($settings['description'])) {
            $page_seo['meta_description'] = (string)$settings['description'];
        }
        if ($slug !== 'home') {
            $page_seo['noindex']           = 1;
            $page_seo['disable_canonical'] = true;
        }

        $pageContext = [
            'title'       => (string)($page['title'] ?? ''),
            'slug'        => (string)($page['slug'] ?? ''),
            'description' => (string)($settings['description'] ?? ''),
        ];

        // Admin-Edit-Button & Wartungs-Check während Snapshot-Erzeugung sauber unterdrücken
        $prevSnapMode = $GLOBALS['fr_snapshot_render_mode'] ?? false;
        $GLOBALS['fr_snapshot_render_mode'] = true;
        $prevCookie = $_COOKIE['FR_ADMIN_SESS'] ?? null;
        unset($_COOKIE['FR_ADMIN_SESS']);

        ob_start();
        include __DIR__ . '/header.php';
        echo '<main class="cms-page-content">';
        if (is_array($tree) && !empty($tree)) {
            echo renderPageTree($tree, $pageContext);
        }
        echo '</main>';
        include __DIR__ . '/footer.php';
        $html = (string)ob_get_clean();

        if ($prevCookie !== null) {
            $_COOKIE['FR_ADMIN_SESS'] = $prevCookie;
        }
        $GLOBALS['fr_snapshot_render_mode'] = $prevSnapMode;

        if (strlen(trim($html)) < 200) {
            return false;
        }

        $targetPath = frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . basename($targetFilename);
        $tmpPath    = $targetPath . '.tmp.' . getmypid();
        if (@file_put_contents($tmpPath, $html, LOCK_EX) === false) {
            return false;
        }
        return @rename($tmpPath, $targetPath);
    } catch (\Throwable $e) {
        error_log('frGenerateStaticSnapshot(' . $slug . ') error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Aktualisiert sowohl das Startseiten-Backup als auch den aktuellen 503-/Wartungs-Snapshot.
 */
function frRefreshAllStaticSnapshots(?PDO $pdo): array
{
    $cfg = frGetMaintenanceConfig();
    $active503 = trim((string)($cfg['active_503_slug'] ?? 'system-wartung')) ?: 'system-wartung';
    return [
        'home'        => frGenerateStaticSnapshot($pdo, 'home', 'index_backup.html'),
        'maintenance' => frGenerateStaticSnapshot($pdo, $active503, 'maintenance_snapshot.html'),
    ];
}
