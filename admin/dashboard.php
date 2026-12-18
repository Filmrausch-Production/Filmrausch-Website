<?php
// admin/dashboard.php – Zentrale Steuerung, Service-Status-Monitor, Wartungs- & Pre-Launch-Dashboard
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/maintenance.php';
require_once __DIR__ . '/../includes/alerts.php';
require_once __DIR__ . '/../includes/analytics.php';
require_once __DIR__ . '/../includes/cms_page_loader.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

// Sicherstellen, dass alle Systemseiten inkl. Coming Soon vorhanden sind
ensureCmsSystemPagesExist($pdo);

// === AJAX HANDLER FÜR MAINTENANCE-DASHBOARD ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dash_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $act = (string)$_POST['dash_action'];

    if ($act === 'toggle_full_db') {
        $cfg = frGetMaintenanceConfig();
        $next = empty($cfg['full_db']);
        $cfg['full_db'] = $next;
        frSaveMaintenanceConfig($cfg);

        if ($pdo instanceof PDO) {
            try {
                $val = $next ? '1' : '0';
                $chk = $pdo->prepare("SELECT COUNT(*) FROM site_content WHERE section_key = 'site_maintenance_mode'");
                $chk->execute();
                if ((int)$chk->fetchColumn() > 0) {
                    $pdo->prepare("UPDATE site_content SET content_value = ? WHERE section_key = 'site_maintenance_mode'")->execute([$val]);
                } else {
                    $pdo->prepare("INSERT INTO site_content (section_key, content_value) VALUES ('site_maintenance_mode', ?)")->execute([$val]);
                }
                frRefreshAllStaticSnapshots($pdo);
            } catch (\Throwable $e) {
            }
        }
        frLogServiceEvent('maintenance_toggle', 'info', $next ? 'Gesamt-/DB-Wartungsmodus aktiviert' : 'Gesamt-/DB-Wartungsmodus deaktiviert');
        echo json_encode(['success' => true, 'full_db' => $next]);
        exit;
    }

    if ($act === 'toggle_scope') {
        $scope = (string)($_POST['scope'] ?? '');
        if (!in_array($scope, ['projects', 'contact', 'media'], true)) {
            echo json_encode(['success' => false, 'message' => 'Ungültiger Bereich.']);
            exit;
        }
        $cfg = frGetMaintenanceConfig();
        $cfg['scopes'][$scope] = empty($cfg['scopes'][$scope]);
        frSaveMaintenanceConfig($cfg);
        frLogServiceEvent('scope_toggle', 'info', "Modul-Wartung '{$scope}' " . ($cfg['scopes'][$scope] ? 'aktiviert' : 'deaktiviert'));
        echo json_encode(['success' => true, 'scope' => $scope, 'active' => $cfg['scopes'][$scope]]);
        exit;
    }

    if ($act === 'set_active_503') {
        $slug = trim((string)($_POST['slug'] ?? ''));
        if ($slug === '') {
            echo json_encode(['success' => false, 'message' => 'Keine Vorlage gewählt.']);
            exit;
        }
        $cfg = frGetMaintenanceConfig();
        $cfg['active_503_slug'] = $slug;
        frSaveMaintenanceConfig($cfg);
        $snapOk = ($pdo instanceof PDO) ? frGenerateStaticSnapshot($pdo, $slug, 'maintenance_snapshot.html') : false;
        echo json_encode(['success' => true, 'slug' => $slug, 'snapshot_updated' => $snapOk]);
        exit;
    }

    if ($act === 'refresh_snapshots') {
        $res = frRefreshAllStaticSnapshots($pdo);
        echo json_encode([
            'success'     => !empty($res['home']) || !empty($res['maintenance']),
            'home'        => !empty($res['home']),
            'maintenance' => !empty($res['maintenance']),
            'time'        => date('d.m.Y H:i:s'),
        ]);
        exit;
    }

    if ($act === 'generate_preview_token') {
        $cfg = frGetMaintenanceConfig();
        $cfg['preview_token']      = bin2hex(random_bytes(16));
        $cfg['preview_expires_at'] = 0; // gültig bis manuell widerrufen
        frSaveMaintenanceConfig($cfg);
        echo json_encode(['success' => true, 'token' => $cfg['preview_token']]);
        exit;
    }

    if ($act === 'revoke_preview_token') {
        $cfg = frGetMaintenanceConfig();
        $cfg['preview_token']      = '';
        $cfg['preview_expires_at'] = 0;
        frSaveMaintenanceConfig($cfg);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($act === 'save_alerts') {
        $email     = trim((string)($_POST['email'] ?? ''));
        $fromEmail = trim((string)($_POST['from_email'] ?? ''));
        $smtpHost  = trim((string)($_POST['smtp_host'] ?? ''));
        $smtpPort  = (int)($_POST['smtp_port'] ?? 587);
        $smtpUser  = trim((string)($_POST['smtp_user'] ?? ''));
        $smtpPass  = (string)($_POST['smtp_pass'] ?? '');
        $enabled   = !empty($_POST['enabled']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Bitte eine gültige Empfänger-E-Mail eingeben.']);
            exit;
        }
        if ($fromEmail !== '' && !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Bitte eine gültige Absender-E-Mail eingeben.']);
            exit;
        }
        $ok = frSaveAlertsConfig([
            'email'        => $email,
            'from_email'   => $fromEmail !== '' ? $fromEmail : $email,
            'smtp_host'    => $smtpHost,
            'smtp_port'    => $smtpPort,
            'smtp_user'    => $smtpUser,
            'smtp_pass'    => $smtpPass,
            'enabled'      => $enabled,
            'cooldown_sec' => 1800,
        ]);
        echo json_encode(['success' => $ok, 'message' => $ok ? 'E-Mail- & SMTP-Einstellungen gespeichert.' : 'Konnte nicht gespeichert werden.']);
        exit;
    }

    if ($act === 'send_test_alert') {
        $res = frSendServiceAlert(
            'test_alert',
            'Test-Benachrichtigung erfolgreich ausgelöst',
            'Diese Test-E-Mail bestätigt, dass der Filmrausch-Störungsmonitor E-Mails zuverlässig versenden kann.',
            true
        );
        $viaLabel = (($res['via'] ?? '') === 'smtp') ? 'per SMTP' : 'per Server-mail()';
        echo json_encode([
            'success' => !empty($res['sent']),
            'message' => !empty($res['sent'])
                ? 'Test-E-Mail wurde ' . $viaLabel . ' an ' . frGetAlertsConfig()['email'] . ' versendet.'
                : 'Versand fehlgeschlagen: ' . (!empty($res['detail']) ? $res['detail'] : ($res['reason'] ?? 'unbekannt')),
        ]);
        exit;
    }

    if ($act === 'reset_analytics' && $pdo instanceof PDO) {
        try {
            frEnsureAnalyticsTable($pdo);
            $pdo->exec("TRUNCATE TABLE page_analytics_daily");
            echo json_encode(['success' => true]);
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'Statistik konnte nicht zurückgesetzt werden.']);
        }
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion.']);
    exit;
}

// === KENNZAHLEN & SERVICE-STATUS ERMITTELN ===
$pagesTotal       = 0;
$pagesOnline      = 0;
$pagesMaintenance = 0;
$projectsTotal    = 0;
$projectsCut      = 0;
$mediaTotal       = 0;
$unreadInquiries  = 0;
$failedRelays     = 0;
$dbOk             = false;
$dbLatencyMs      = null;
$templates503     = [];

$t0 = microtime(true);
if ($pdo instanceof PDO) {
    try {
        $pdo->query('SELECT 1');
        $dbOk        = true;
        $dbLatencyMs = round((microtime(true) - $t0) * 1000, 1);

        foreach ($pdo->query("SELECT id, title, slug, is_visible, settings_json FROM pages ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC) as $pg) {
            $s = !empty($pg['settings_json']) ? (json_decode((string)$pg['settings_json'], true) ?: []) : [];
            $role = (string)($s['system_role'] ?? '');
            if ($role === 'maintenance' || $role === 'coming_soon') {
                $templates503[] = $pg;
            }
            if ($role === '') {
                $pagesTotal++;
                if (!empty($pg['is_visible'])) {
                    if (!empty($s['maintenance_mode'])) {
                        $pagesMaintenance++;
                    } else {
                        $pagesOnline++;
                    }
                }
            }
        }

        $projectsTotal = (int)$pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
        $projectsCut   = (int)$pdo->query("SELECT COUNT(*) FROM projects WHERE is_featured = 1")->fetchColumn();
        $mediaTotal    = (int)$pdo->query("SELECT COUNT(*) FROM media")->fetchColumn();

        try {
            $unreadInquiries = (int)$pdo->query("SELECT COUNT(*) FROM contact_inquiries WHERE status = 'new'")->fetchColumn();
            $failedRelays    = (int)$pdo->query("SELECT COUNT(*) FROM contact_inquiries WHERE relay_status = 'failed'")->fetchColumn();
        } catch (\Throwable $e) {
        }
    } catch (\Throwable $e) {
        $dbOk = false;
    }
}

$maintCfg   = frGetMaintenanceConfig();
$alertsCfg  = frGetAlertsConfig();
$events     = frGetRecentServiceEvents(8);
$analytics  = frGetAnalyticsSummary($pdo);
$totalDev30 = max(1, (int)$analytics['devices']['desktop'] + (int)$analytics['devices']['mobile'] + (int)$analytics['devices']['tablet']);
$mobilePct  = (int)round((((int)$analytics['devices']['mobile'] + (int)$analytics['devices']['tablet']) / $totalDev30) * 100);
$desktopPct = ($analytics['last30'] > 0) ? (100 - $mobilePct) : 0;

$homeSnapPath  = frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'index_backup.html';
$maintSnapPath = frMaintenanceCacheDir() . DIRECTORY_SEPARATOR . 'maintenance_snapshot.html';
$homeSnapOk    = is_file($homeSnapPath) && filesize($homeSnapPath) > 200;
$maintSnapOk   = is_file($maintSnapPath) && filesize($maintSnapPath) > 100;
$homeSnapTime  = $homeSnapOk ? date('d.m.Y · H:i', (int)filemtime($homeSnapPath)) : 'Noch nicht erstellt';
$maintSnapTime = $maintSnapOk ? date('d.m.Y · H:i', (int)filemtime($maintSnapPath)) : 'Noch nicht erstellt';

$uploadsDir   = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'media';
$uploadsOk    = is_dir($uploadsDir) && is_writable($uploadsDir);
$uploadsBytes = 0;
if (is_dir($uploadsDir)) {
    foreach (glob($uploadsDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
        if (is_file($f) && basename($f) !== '.gitkeep') {
            $uploadsBytes += (int)filesize($f);
        }
    }
}
$uploadsMb = round($uploadsBytes / (1024 * 1024), 2);

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$siteOrigin = ($isHttps ? 'https://' : 'http://') . ((string)($_SERVER['HTTP_HOST'] ?? 'www.filmrausch-production.com'));
$previewUrl = !empty($maintCfg['preview_token'])
    ? ($siteOrigin . '/?preview_token=' . rawurlencode((string)$maintCfg['preview_token']))
    : '';

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Willkommen zurück, <?php echo htmlspecialchars(!empty($_SESSION['admin_display_name']) ? $_SESSION['admin_display_name'] : ($_SESSION['admin_user'] ?? 'Admin'), ENT_QUOTES, 'UTF-8'); ?></h1>
            <p class="td-muted" style="margin-top: 6px;">Zentrale Steuerung für Inhalte, Service-Status, Wartungsmodi und Pre-Launch-Vorschau.</p>
        </div>
        <a href="/" target="_blank" rel="noopener noreferrer" class="admin-btn-outline">↗ Live-Website ansehen</a>
    </header>

    <!-- KENNZAHLEN -->
    <div class="dashboard-stats-grid">
        <div class="stat-card">
            <span class="stat-value"><?php echo $pagesTotal; ?></span>
            <span class="stat-label">Inhaltsseiten (<?php echo $pagesOnline; ?> Online<?php echo $pagesMaintenance > 0 ? ', ' . $pagesMaintenance . ' Wartung' : ''; ?>)</span>
        </div>
        <div class="stat-card">
            <span class="stat-value"><?php echo $projectsTotal; ?></span>
            <span class="stat-label">Filmprojekte (<?php echo $projectsCut; ?> Selected Cuts)</span>
        </div>
        <div class="stat-card">
            <span class="stat-value"><?php echo $mediaTotal; ?></span>
            <span class="stat-label">Dateien in der Mediathek (<?php echo $uploadsMb; ?> MB)</span>
        </div>
        <div class="stat-card">
            <span class="stat-value"><?php echo $unreadInquiries; ?></span>
            <span class="stat-label">Ungelesene Kontaktanfragen</span>
        </div>
    </div>

    <!-- BESUCHER-STATISTIK (100 % LOKAL & DSGVO-FREI, OHNE COOKIES) -->
    <div class="card mt-30">
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px;">
            <div>
                <h2 style="font-size: 1.15rem; color: var(--gold); margin: 0;">Besucher-Statistik (30 Tage)</h2>
                <p class="td-muted" style="margin: 4px 0 0; font-size: 0.85rem;">100 % lokal &amp; DSGVO-frei – ohne Cookies, ohne IP-Speicherung, ohne Bots und ohne Admin-Aufrufe.</p>
            </div>
            <button type="button" class="admin-btn-outline admin-btn-small" onclick="dashResetAnalytics()">Statistik zurücksetzen</button>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 12px; margin-bottom: 20px;">
            <div style="padding: 14px 16px; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07);">
                <div style="font-size: 1.5rem; font-weight: 700; color: var(--gold);"><?php echo (int)$analytics['today']; ?></div>
                <div class="td-muted" style="font-size: 0.8rem;">Aufrufe heute</div>
            </div>
            <div style="padding: 14px 16px; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07);">
                <div style="font-size: 1.5rem; font-weight: 700; color: var(--white);"><?php echo (int)$analytics['last7']; ?></div>
                <div class="td-muted" style="font-size: 0.8rem;">Letzte 7 Tage</div>
            </div>
            <div style="padding: 14px 16px; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07);">
                <div style="font-size: 1.5rem; font-weight: 700; color: var(--white);"><?php echo (int)$analytics['last30']; ?></div>
                <div class="td-muted" style="font-size: 0.8rem;">Letzte 30 Tage</div>
            </div>
            <div style="padding: 14px 16px; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07);">
                <div style="font-size: 1.5rem; font-weight: 700; color: var(--white);"><?php echo (int)$analytics['all_time']; ?></div>
                <div class="td-muted" style="font-size: 0.8rem;">Gesamt erfasst</div>
            </div>
            <div style="padding: 14px 16px; border-radius: 8px; background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.07);">
                <div style="font-size: 1.5rem; font-weight: 700; color: var(--white);"><?php echo $analytics['last30'] > 0 ? ($mobilePct . '% / ' . $desktopPct . '%') : '—'; ?></div>
                <div class="td-muted" style="font-size: 0.8rem;">Mobil / Desktop</div>
            </div>
        </div>

        <!-- INTERAKTIVES VERLAUFS-DIAGRAMM (30 TAGE / 12 MONATE) -->
        <div style="padding: 16px 18px; border-radius: 8px; background: rgba(10,17,24,0.55); border: 1px solid rgba(255,255,255,0.07); margin-bottom: 22px;">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 14px;">
                <strong id="analyticsChartTitle" style="font-size: 0.88rem; color: var(--gold);">Verlauf: Letzte 30 Tage (pro Tag)</strong>
                <div class="table-action-group">
                    <button type="button" id="chartModeDailyBtn" class="admin-btn admin-btn-small" onclick="renderAnalyticsChart('daily')">30 Tage</button>
                    <button type="button" id="chartModeMonthlyBtn" class="admin-btn-outline admin-btn-small" onclick="renderAnalyticsChart('monthly')">12 Monate</button>
                </div>
            </div>
            <div id="analyticsChartBars" style="display: flex; align-items: flex-end; gap: 4px; height: 150px; padding-top: 18px; border-bottom: 1px solid rgba(255,255,255,0.1);"></div>
            <div id="analyticsChartLabels" style="display: flex; justify-content: space-between; gap: 4px; margin-top: 6px; font-size: 0.72rem; color: rgba(255,255,255,0.5);"></div>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px;">
            <div>
                <strong style="font-size: 0.86rem; color: rgba(255,255,255,0.8); display: block; margin-bottom: 10px;">Top-Seiten (30 Tage)</strong>
                <?php if (!empty($analytics['top_pages'])):
                    $maxPgViews = max(1, (int)$analytics['top_pages'][0]['cnt']);
                ?>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($analytics['top_pages'] as $tp):
                            $pct = max(4, (int)round(((int)$tp['cnt'] / $maxPgViews) * 100));
                            $lbl = ((string)$tp['page_slug'] === 'home') ? '/ (Startseite)' : ('/' . (string)$tp['page_slug']);
                        ?>
                            <div>
                                <div style="display:flex;justify-content:space-between;font-size:0.84rem;margin-bottom:3px;">
                                    <span><?php echo htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="td-muted"><?php echo (int)$tp['cnt']; ?></span>
                                </div>
                                <div style="height:5px;border-radius:999px;background:rgba(255,255,255,0.06);overflow:hidden;">
                                    <div style="height:100%;width:<?php echo $pct; ?>%;background:var(--gold);"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="td-muted" style="font-size: 0.84rem;">Noch keine öffentlichen Seitenaufrufe erfasst.</p>
                <?php endif; ?>
            </div>

            <div>
                <strong style="font-size: 0.86rem; color: rgba(255,255,255,0.8); display: block; margin-bottom: 10px;">Herkunft / Referrer (30 Tage)</strong>
                <?php if (!empty($analytics['top_refs'])):
                    $maxRefViews = max(1, (int)$analytics['top_refs'][0]['cnt']);
                ?>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <?php foreach ($analytics['top_refs'] as $tr):
                            $pct = max(4, (int)round(((int)$tr['cnt'] / $maxRefViews) * 100));
                            $lbl = ((string)$tr['referrer_host'] === 'direct') ? 'Direktaufruf' : (string)$tr['referrer_host'];
                        ?>
                            <div>
                                <div style="display:flex;justify-content:space-between;font-size:0.84rem;margin-bottom:3px;">
                                    <span><?php echo htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="td-muted"><?php echo (int)$tr['cnt']; ?></span>
                                </div>
                                <div style="height:5px;border-radius:999px;background:rgba(255,255,255,0.06);overflow:hidden;">
                                    <div style="height:100%;width:<?php echo $pct; ?>%;background:rgba(223,202,155,0.65);"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="td-muted" style="font-size: 0.84rem;">Noch keine Referrer-Daten vorhanden.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- SERVICE-STATUS & LIVE-MONITOR -->
    <div class="card mt-30">
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px;">
            <div>
                <h2 style="font-size: 1.15rem; color: var(--gold); margin: 0;">Service-Status &amp; System-Monitor</h2>
                <p class="td-muted" style="margin: 4px 0 0; font-size: 0.85rem;">Live-Zustand aller kritischen Dienste deiner Website.</p>
            </div>
            <div class="table-action-group">
                <button type="button" class="admin-btn-outline admin-btn-small" id="btnRefreshSnaps" onclick="dashRefreshSnapshots()">Snapshots aktualisieren</button>
                <form method="POST" action="backup_db.php" style="display:inline;margin:0;">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($admin_csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <button type="submit" class="admin-btn-outline admin-btn-small" title="Vollständige Datenbank-Sicherung als .sql herunterladen">SQL-Backup</button>
                </form>
                <a href="../health.php" target="_blank" rel="noopener noreferrer" class="admin-btn-outline admin-btn-small">↗ Health-JSON</a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Service</th>
                        <th>Status</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="td-bold">Datenbank (MariaDB)</td>
                        <td>
                            <?php if (!empty($maintCfg['full_db'])): ?>
                                <span class="admin-badge admin-badge-gold">Wartung aktiv</span>
                            <?php elseif ($dbOk): ?>
                                <span class="admin-badge admin-badge-online">Online</span>
                            <?php else: ?>
                                <span class="admin-badge" style="border:1px solid #ff4d4d;color:#ff7675;">Störung</span>
                            <?php endif; ?>
                        </td>
                        <td class="td-muted"><?php echo $dbOk ? ('Verbindung stabil · Antwortzeit ' . $dbLatencyMs . ' ms') : 'Keine Verbindung möglich'; ?></td>
                    </tr>
                    <tr>
                        <td class="td-bold">Startseiten-Backup (Notfall-Fallback)</td>
                        <td>
                            <span class="admin-badge <?php echo $homeSnapOk ? 'admin-badge-online' : 'admin-badge-draft'; ?>" id="homeSnapBadge">
                                <?php echo $homeSnapOk ? 'Bereit' : 'Fehlt'; ?>
                            </span>
                        </td>
                        <td class="td-muted" id="homeSnapMeta">Stand: <?php echo htmlspecialchars($homeSnapTime, ENT_QUOTES, 'UTF-8'); ?> · Springt bei DB-Ausfall automatisch auf <code>/</code> ein</td>
                    </tr>
                    <tr>
                        <td class="td-bold">503-/Wartungsseiten-Snapshot</td>
                        <td>
                            <span class="admin-badge <?php echo $maintSnapOk ? 'admin-badge-online' : 'admin-badge-draft'; ?>" id="maintSnapBadge">
                                <?php echo $maintSnapOk ? 'Bereit' : 'Fehlt'; ?>
                            </span>
                        </td>
                        <td class="td-muted" id="maintSnapMeta">Stand: <?php echo htmlspecialchars($maintSnapTime, ENT_QUOTES, 'UTF-8'); ?> · Aktive Vorlage: <code>/<?php echo htmlspecialchars((string)$maintCfg['active_503_slug'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                    </tr>
                    <tr>
                        <td class="td-bold">Kontaktformular &amp; Google-Forms-Relay</td>
                        <td>
                            <?php if (!empty($maintCfg['scopes']['contact'])): ?>
                                <span class="admin-badge admin-badge-gold">Wartung</span>
                            <?php elseif ($failedRelays > 0): ?>
                                <span class="admin-badge" style="border:1px solid var(--orange);color:var(--orange);">Hinweis</span>
                            <?php else: ?>
                                <span class="admin-badge admin-badge-online">Online</span>
                            <?php endif; ?>
                        </td>
                        <td class="td-muted">
                            5-Schicht-Spam-Schutz aktiv ·
                            <a href="manage_inquiries.php" style="color: var(--gold); text-decoration: none;"><?php echo $unreadInquiries; ?> ungelesen</a>
                            <?php if ($failedRelays > 0): ?>
                                · <?php echo $failedRelays; ?> nur lokal gesichert
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td class="td-bold">Medien-Speicher (<code>uploads/media/</code>)</td>
                        <td>
                            <?php if (!empty($maintCfg['scopes']['media'])): ?>
                                <span class="admin-badge admin-badge-gold">Uploads pausiert</span>
                            <?php elseif ($uploadsOk): ?>
                                <span class="admin-badge admin-badge-online">Online</span>
                            <?php else: ?>
                                <span class="admin-badge" style="border:1px solid #ff4d4d;color:#ff7675;">Nicht beschreibbar</span>
                            <?php endif; ?>
                        </td>
                        <td class="td-muted"><?php echo $uploadsOk ? ('Schreibrechte OK · ' . $uploadsMb . ' MB belegt') : 'Schreibrechte auf uploads/media/ prüfen!'; ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- WARTUNGS- & PRE-LAUNCH-STEUERUNG -->
    <div class="card mt-30">
        <h2 style="font-size: 1.15rem; color: var(--gold); margin: 0 0 6px;">Wartungs-, Modul- &amp; Pre-Launch-Steuerung</h2>
        <p class="td-muted" style="margin: 0 0 20px; font-size: 0.85rem;">Dateibasierte Steuerung (<code>cache/maintenance.json</code>) – greift auch bei vollständiger Datenbank-Wartung.</p>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-bottom: 22px;">
            <div style="border: 1px solid rgba(255,255,255,0.09); border-radius: 8px; padding: 16px; background: rgba(255,255,255,0.02); display:flex; flex-direction:column; justify-content:space-between; gap:12px;">
                <div>
                    <strong style="color: var(--white);">Gesamt- / Datenbank-Wartung</strong>
                    <p class="td-muted" style="font-size: 0.82rem; margin: 4px 0 0;">Sperrt die gesamte Website vor dem DB-Zugriff (HTTP 503). Admins &amp; Vorschau-Link bleiben frei.</p>
                </div>
                <button type="button" id="dashFullDbBtn" class="<?php echo !empty($maintCfg['full_db']) ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small" onclick="dashToggleFullDb()">
                    <?php echo !empty($maintCfg['full_db']) ? 'Aktiv · Jetzt beenden' : 'Aktivieren'; ?>
                </button>
            </div>

            <div style="border: 1px solid rgba(255,255,255,0.09); border-radius: 8px; padding: 16px; background: rgba(255,255,255,0.02); display:flex; flex-direction:column; justify-content:space-between; gap:12px;">
                <div>
                    <strong style="color: var(--white);">Modul: Projekte / Portfolio</strong>
                    <p class="td-muted" style="font-size: 0.82rem; margin: 4px 0 0;">Pausiert Projekt-Abfragen während Arbeiten an der <code>projects</code>-Tabelle.</p>
                </div>
                <button type="button" id="scopeBtn_projects" class="<?php echo !empty($maintCfg['scopes']['projects']) ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small" onclick="dashToggleScope('projects')">
                    <?php echo !empty($maintCfg['scopes']['projects']) ? 'Wartung aktiv' : 'In Wartung setzen'; ?>
                </button>
            </div>

            <div style="border: 1px solid rgba(255,255,255,0.09); border-radius: 8px; padding: 16px; background: rgba(255,255,255,0.02); display:flex; flex-direction:column; justify-content:space-between; gap:12px;">
                <div>
                    <strong style="color: var(--white);">Modul: Kontaktformular</strong>
                    <p class="td-muted" style="font-size: 0.82rem; margin: 4px 0 0;">Zeigt Besuchern direkten E-Mail-Hinweis statt Formular-Versand.</p>
                </div>
                <button type="button" id="scopeBtn_contact" class="<?php echo !empty($maintCfg['scopes']['contact']) ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small" onclick="dashToggleScope('contact')">
                    <?php echo !empty($maintCfg['scopes']['contact']) ? 'Wartung aktiv' : 'In Wartung setzen'; ?>
                </button>
            </div>

            <div style="border: 1px solid rgba(255,255,255,0.09); border-radius: 8px; padding: 16px; background: rgba(255,255,255,0.02); display:flex; flex-direction:column; justify-content:space-between; gap:12px;">
                <div>
                    <strong style="color: var(--white);">Modul: Medien-Uploads</strong>
                    <p class="td-muted" style="font-size: 0.82rem; margin: 4px 0 0;">Pausiert neue Uploads in der Medienbibliothek während Speicher-Wartung.</p>
                </div>
                <button type="button" id="scopeBtn_media" class="<?php echo !empty($maintCfg['scopes']['media']) ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small" onclick="dashToggleScope('media')">
                    <?php echo !empty($maintCfg['scopes']['media']) ? 'Wartung aktiv' : 'In Wartung setzen'; ?>
                </button>
            </div>
        </div>

        <!-- AUSWÄHLBARE 503-VORLAGE & GEHEIMER VORSCHAU-LINK -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 18px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.08);">
            <div>
                <label class="admin-label" for="dashActive503Select">Aktive 503- / Pre-Launch-Vorlage</label>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <select id="dashActive503Select" class="admin-input" onchange="dashChangeActive503(this.value)">
                        <?php foreach ($templates503 as $tpl): ?>
                            <option value="<?php echo htmlspecialchars((string)$tpl['slug'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo ((string)$tpl['slug'] === (string)$maintCfg['active_503_slug']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars((string)$tpl['title'], ENT_QUOTES, 'UTF-8'); ?> (/<?php echo htmlspecialchars((string)$tpl['slug'], ENT_QUOTES, 'UTF-8'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <a href="manage_pages.php" class="admin-btn-outline admin-btn-small" style="white-space: nowrap;">Im Builder</a>
                </div>
                <small class="form-help-text">Wähle zwischen „Wartungsmodus“ und „Coming Soon / Pre-Launch“ – der statische Snapshot wird sofort aktualisiert.</small>
            </div>

            <div>
                <label class="admin-label" for="dashPreviewLinkInput">Geheimer Kunden-Vorschau-Link (Pre-Launch)</label>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <input type="text" id="dashPreviewLinkInput" class="admin-input" readonly value="<?php echo htmlspecialchars($previewUrl, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Noch kein Vorschau-Link aktiv">
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="dashCopyPreviewLink()" style="white-space: nowrap;">Kopieren</button>
                    <button type="button" class="admin-btn admin-btn-small" onclick="dashGeneratePreviewLink()" style="white-space: nowrap;">Neu</button>
                    <button type="button" class="admin-btn-delete admin-btn-small" onclick="dashRevokePreviewLink()" style="white-space: nowrap;">Sperren</button>
                </div>
                <small class="form-help-text">Personen mit diesem Link können trotz aktivem Coming-Soon-/Wartungsmodus die echte Website ohne Admin-Login ansehen.</small>
            </div>
        </div>
    </div>

    <!-- STÖRUNGS-BENACHRICHTIGUNGEN (E-MAIL) & EREIGNIS-PROTOKOLL -->
    <div class="card mt-30">
        <h2 style="font-size: 1.15rem; color: var(--gold); margin: 0 0 6px;">Störungs-Benachrichtigungen (E-Mail)</h2>
        <p class="td-muted" style="margin: 0 0 18px; font-size: 0.85rem;">Automatische E-Mail bei unerwarteten Ausfällen (Datenbank, Google-Forms-Relay oder Medien-Speicher) mit 30-Minuten-Cooldown.</p>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 14px;">
            <div>
                <label class="admin-label" for="dashAlertEmail">Empfänger-E-Mail</label>
                <input type="email" id="dashAlertEmail" class="admin-input" value="<?php echo htmlspecialchars((string)$alertsCfg['email'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>
            <div>
                <label class="admin-label" for="dashAlertFromEmail">Absender-E-Mail</label>
                <input type="email" id="dashAlertFromEmail" class="admin-input" value="<?php echo htmlspecialchars((string)$alertsCfg['from_email'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="z. B. anfrage@filmrausch-production.com">
            </div>
            <div>
                <label class="admin-label" for="dashSmtpHost">SMTP-Server (empfohlen)</label>
                <input type="text" id="dashSmtpHost" class="admin-input" value="<?php echo htmlspecialchars((string)$alertsCfg['smtp_host'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="z. B. mail.your-server.de">
            </div>
            <div>
                <label class="admin-label" for="dashSmtpPort">SMTP-Port</label>
                <select id="dashSmtpPort" class="admin-input">
                    <option value="587" <?php echo ((int)$alertsCfg['smtp_port'] === 587) ? 'selected' : ''; ?>>587 (STARTTLS)</option>
                    <option value="465" <?php echo ((int)$alertsCfg['smtp_port'] === 465) ? 'selected' : ''; ?>>465 (SSL/TLS)</option>
                    <option value="25" <?php echo ((int)$alertsCfg['smtp_port'] === 25) ? 'selected' : ''; ?>>25 (Standard)</option>
                </select>
            </div>
            <div>
                <label class="admin-label" for="dashSmtpUser">SMTP-Benutzername</label>
                <input type="text" id="dashSmtpUser" class="admin-input" autocomplete="off" value="<?php echo htmlspecialchars((string)$alertsCfg['smtp_user'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="meist die Absender-E-Mail">
            </div>
            <div>
                <label class="admin-label" for="dashSmtpPass">SMTP-Passwort</label>
                <input type="password" id="dashSmtpPass" class="admin-input" autocomplete="new-password" value="" placeholder="<?php echo !empty($alertsCfg['smtp_pass']) ? 'Gespeichert (leer lassen zum Beibehalten)' : 'Passwort des Postfachs'; ?>">
            </div>
        </div>

        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; margin-bottom: 14px;">
            <label class="admin-toggle-label">
                <input type="checkbox" id="dashAlertEnabled" class="admin-toggle-checkbox" <?php echo !empty($alertsCfg['enabled']) ? 'checked' : ''; ?>>
                Benachrichtigungen aktiv
            </label>
            <button type="button" class="admin-btn admin-btn-small" onclick="dashSaveAlerts()">Speichern</button>
            <button type="button" class="admin-btn-outline admin-btn-small" onclick="dashSendTestAlert()">Test-E-Mail senden</button>
        </div>
        <div id="dashAlertFeedback" class="td-muted" style="font-size: 0.85rem; margin-bottom: 16px;"></div>

        <?php if (count($events) > 0): ?>
            <div style="border-top: 1px solid rgba(255,255,255,0.08); padding-top: 14px;">
                <strong style="font-size: 0.86rem; color: rgba(255,255,255,0.75); display: block; margin-bottom: 10px;">Letzte System-Ereignisse</strong>
                <div style="display: flex; flex-direction: column; gap: 6px; font-size: 0.84rem;">
                    <?php foreach ($events as $ev): ?>
                        <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: baseline; padding: 6px 10px; border-radius: 4px; background: rgba(255,255,255,0.02);">
                            <span class="td-muted" style="font-variant-numeric: tabular-nums;"><?php echo htmlspecialchars((string)($ev['time'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="admin-badge <?php echo ($ev['severity'] ?? '') === 'error' ? 'admin-badge-draft' : 'admin-badge-gold'; ?>" style="font-size:0.7rem;"><?php echo htmlspecialchars((string)($ev['type'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span style="color: var(--white);"><?php echo htmlspecialchars((string)($ev['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- SCHNELLZUGRIFFE -->
    <div class="dashboard-actions-grid mt-30">
        <div class="quick-card">
            <div>
                <h3>Seiten &amp; Page Builder</h3>
                <p>Gestalte Inhaltsseiten, Fehlerseiten und Coming-Soon-Layouts per Drag &amp; Drop.</p>
            </div>
            <div>
                <a href="manage_pages.php" class="admin-btn">Seiten verwalten</a>
            </div>
        </div>

        <div class="quick-card">
            <div>
                <h3>Projekte (Portfolio)</h3>
                <p>Pflege Filme mit Postern, Covern, Szenen-Galerien, Credits und Kategorien.</p>
            </div>
            <div>
                <a href="manage_projects.php" class="admin-btn">Projekte öffnen</a>
            </div>
        </div>

        <div class="quick-card">
            <div>
                <h3>Medienbibliothek</h3>
                <p>Lade Bilder, SVGs und Videos hoch und organisiere Stills zentral nach Projekt.</p>
            </div>
            <div>
                <button type="button" class="admin-btn-outline" onclick="openStandaloneMediaLibrary()">Mediathek öffnen</button>
            </div>
        </div>
    </div>
</div>

<script>
const DASH_ORIGIN = <?php echo json_encode($siteOrigin); ?>;
const ANALYTICS_SERIES = {
    daily: <?php echo json_encode($analytics['daily_series'], JSON_UNESCAPED_UNICODE); ?>,
    monthly: <?php echo json_encode($analytics['monthly_series'], JSON_UNESCAPED_UNICODE); ?>
};

function renderAnalyticsChart(mode) {
    const barsEl = document.getElementById('analyticsChartBars');
    const labelsEl = document.getElementById('analyticsChartLabels');
    const titleEl = document.getElementById('analyticsChartTitle');
    const btnDaily = document.getElementById('chartModeDailyBtn');
    const btnMonthly = document.getElementById('chartModeMonthlyBtn');
    if (!barsEl || !labelsEl) return;

    const series = (mode === 'monthly' ? ANALYTICS_SERIES.monthly : ANALYTICS_SERIES.daily) || [];
    const maxVal = Math.max(1, ...series.map((p) => Number(p.views) || 0));

    if (titleEl) {
        titleEl.textContent = mode === 'monthly'
            ? 'Verlauf: Letzte 12 Monate (Monatsverlauf)'
            : 'Verlauf: Letzte 30 Tage (Tagesverlauf)';
    }
    if (btnDaily && btnMonthly) {
        btnDaily.className = (mode === 'daily' ? 'admin-btn' : 'admin-btn-outline') + ' admin-btn-small';
        btnMonthly.className = (mode === 'monthly' ? 'admin-btn' : 'admin-btn-outline') + ' admin-btn-small';
    }

    barsEl.innerHTML = series.map((p) => {
        const v = Number(p.views) || 0;
        const hPct = v > 0 ? Math.max(6, Math.round((v / maxVal) * 100)) : 2;
        const barBg = v > 0 ? 'linear-gradient(180deg, var(--gold) 0%, rgba(223,202,155,0.45) 100%)' : 'rgba(255,255,255,0.08)';
        const tip = `${p.full}: ${v} Aufruf${v === 1 ? '' : 'e'}`;
        return `<div title="${tip}" style="flex:1;height:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;min-width:0;">
            ${mode === 'monthly' && v > 0 ? `<span style="font-size:0.68rem;color:var(--gold);margin-bottom:3px;">${v}</span>` : ''}
            <div style="width:100%;max-width:${mode === 'monthly' ? '38px' : '16px'};height:${hPct}%;background:${barBg};border-radius:3px 3px 0 0;transition:height 0.25s ease;"></div>
        </div>`;
    }).join('');

    const step = mode === 'monthly' ? 1 : 5;
    labelsEl.innerHTML = series.map((p, idx) => {
        const show = (idx % step === 0) || (idx === series.length - 1);
        return `<span style="flex:1;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${show ? p.label : ''}</span>`;
    }).join('');
}

document.addEventListener('DOMContentLoaded', () => renderAnalyticsChart('daily'));

async function dashPost(payload) {
    const fd = new FormData();
    Object.entries(payload).forEach(([k, v]) => fd.append(k, String(v)));
    const resp = await fetch('dashboard.php', { method: 'POST', body: fd });
    return await resp.json();
}

async function dashToggleFullDb() {
    const data = await dashPost({ dash_action: 'toggle_full_db' });
    if (data && data.success) window.location.reload();
}

async function dashToggleScope(scope) {
    const data = await dashPost({ dash_action: 'toggle_scope', scope });
    if (data && data.success) window.location.reload();
}

async function dashChangeActive503(slug) {
    const data = await dashPost({ dash_action: 'set_active_503', slug });
    if (data && data.success) window.location.reload();
}

async function dashRefreshSnapshots() {
    const btn = document.getElementById('btnRefreshSnaps');
    if (btn) { btn.disabled = true; btn.textContent = 'Aktualisiere…'; }
    try {
        const data = await dashPost({ dash_action: 'refresh_snapshots' });
        if (data && data.success) window.location.reload();
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = 'Snapshots jetzt aktualisieren'; }
    }
}

async function dashGeneratePreviewLink() {
    const data = await dashPost({ dash_action: 'generate_preview_token' });
    if (data && data.success && data.token) {
        const inp = document.getElementById('dashPreviewLinkInput');
        if (inp) inp.value = DASH_ORIGIN + '/?preview_token=' + encodeURIComponent(data.token);
    }
}

async function dashRevokePreviewLink() {
    const data = await dashPost({ dash_action: 'revoke_preview_token' });
    if (data && data.success) {
        const inp = document.getElementById('dashPreviewLinkInput');
        if (inp) inp.value = '';
    }
}

function dashCopyPreviewLink() {
    const inp = document.getElementById('dashPreviewLinkInput');
    if (!inp || !inp.value) return;
    navigator.clipboard?.writeText(inp.value);
    inp.select();
}

async function dashSaveAlerts() {
    const fb = document.getElementById('dashAlertFeedback');
    const data = await dashPost({
        dash_action: 'save_alerts',
        email: document.getElementById('dashAlertEmail')?.value || '',
        from_email: document.getElementById('dashAlertFromEmail')?.value || '',
        smtp_host: document.getElementById('dashSmtpHost')?.value || '',
        smtp_port: document.getElementById('dashSmtpPort')?.value || '587',
        smtp_user: document.getElementById('dashSmtpUser')?.value || '',
        smtp_pass: document.getElementById('dashSmtpPass')?.value || '',
        enabled: document.getElementById('dashAlertEnabled')?.checked ? '1' : ''
    });
    if (fb) fb.textContent = data?.message || '';
    const passEl = document.getElementById('dashSmtpPass');
    if (data?.success && passEl && passEl.value !== '') {
        passEl.value = '';
        passEl.placeholder = 'Gespeichert (leer lassen zum Beibehalten)';
    }
}

async function dashSendTestAlert() {
    const fb = document.getElementById('dashAlertFeedback');
    if (fb) fb.textContent = 'Sende Test-E-Mail…';
    const data = await dashPost({ dash_action: 'send_test_alert' });
    if (fb) fb.textContent = data?.message || '';
}

function dashResetAnalytics() {
    const run = async () => {
        const data = await dashPost({ dash_action: 'reset_analytics' });
        if (data && data.success) window.location.reload();
    };
    if (window.FilmrauschGuard?.confirmAction) {
        window.FilmrauschGuard.confirmAction({
            title: 'Besucher-Statistik zurücksetzen',
            message: 'Möchtest du alle bisher gesammelten Seitenaufrufe auf 0 zurücksetzen?',
            confirmLabel: 'Zurücksetzen',
            onConfirm: run
        });
    } else {
        run();
    }
}
</script>

<?php include 'includes/admin_footer.php'; ?>
