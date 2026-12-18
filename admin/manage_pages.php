<?php
// admin/manage_pages.php

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/cms_page_loader.php';
require_once __DIR__ . '/auth.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='dashboard.php' class='admin-btn'>Zurück</a></div>");
}

// === AJAX HANDLER: EINSTELLUNGEN SPEICHERN (Legacy-Support) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    header('Content-Type: application/json; charset=utf-8');
    $page_id       = (int)($_POST['page_id'] ?? 0);
    $settings_json = (string)($_POST['settings_json'] ?? '{}');

    $stmt = $pdo->prepare("UPDATE pages SET settings_json = ? WHERE id = ?");
    if ($stmt->execute([$settings_json, $page_id])) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler']);
    }
    exit;
}

// === AJAX HANDLER: SEITE ABRUFEN (GET) ===
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_page') {
    header('Content-Type: application/json; charset=utf-8');
    $stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ?");
    $stmt->execute([(int)($_GET['id'] ?? 0)]);
    $page = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($page) {
        $settingsArr = !empty($page['settings_json']) ? (json_decode((string)$page['settings_json'], true) ?: []) : [];
        $ogImageId   = isset($settingsArr['seo']['og_image_id']) ? (int)$settingsArr['seo']['og_image_id'] : 0;
        $ogFile      = '';
        if ($ogImageId > 0) {
            $ogMedia = get_media($pdo, $ogImageId);
            if ($ogMedia && !empty($ogMedia['filename'])) {
                $ogFile = (string)$ogMedia['filename'];
            }
        }
        $page['seo_og_image_filename'] = $ogFile;

        $navCheck = $pdo->prepare("SELECT COUNT(*) FROM navbar_items WHERE page_id = ? AND is_visible = 1");
        $navCheck->execute([(int)$page['id']]);
        $page['show_in_navbar'] = ((int)$navCheck->fetchColumn() > 0) ? 1 : 0;
    }

    echo json_encode($page ? ['success' => true, 'data' => $page] : ['success' => false, 'message' => 'Nicht gefunden'], JSON_UNESCAPED_UNICODE);
    exit;
}

// === AJAX HANDLER: SEITE EINHEITLICH SPEICHERN (POST – Grunddaten + Darstellungs- & SEO-Settings) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_page') {
    header('Content-Type: application/json; charset=utf-8');
    $title      = trim($_POST['title'] ?? '');
    $slug       = trim($_POST['slug'] ?? '');
    $description = trim((string)($_POST['description'] ?? ''));
    $is_visible        = isset($_POST['is_visible']) ? 1 : 0;
    $use_frames        = isset($_POST['use_frames']) ? 1 : 0;
    $hide_navbar_on_top = isset($_POST['hide_navbar_on_top']) ? 1 : 0;
    $show_in_navbar    = isset($_POST['show_in_navbar']) ? 1 : 0;
    $parent_id         = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
    $page_id    = !empty($_POST['page_id']) ? (int)$_POST['page_id'] : null;

    // SEO- & OpenGraph-Metadaten (Phase 5)
    $seoMetaTitle = truncate_text(trim((string)($_POST['seo_meta_title'] ?? '')), 120, '');
    $seoMetaDesc  = truncate_text(trim((string)($_POST['seo_meta_description'] ?? '')), 320, '');
    $seoOgImageId = (!empty($_POST['seo_og_image_id']) && is_numeric($_POST['seo_og_image_id']) && (int)$_POST['seo_og_image_id'] > 0)
        ? (int)$_POST['seo_og_image_id']
        : null;
    $seoNoindex   = isset($_POST['seo_noindex']) ? 1 : 0;

    $seoPayload = [
        'meta_title'       => $seoMetaTitle,
        'meta_description' => $seoMetaDesc,
        'og_image_id'      => $seoOgImageId,
        'noindex'          => $seoNoindex,
    ];

    if ($title === '' || $slug === '') {
        echo json_encode(['success' => false, 'message' => 'Bitte Titel und URL-Slug ausfüllen.']);
        exit;
    }

    if ($page_id && $parent_id) {
        $check_id    = $parent_id;
        $is_circular = false;

        while ($check_id) {
            if ((int)$check_id === $page_id) {
                $is_circular = true;
                break;
            }
            $stmt = $pdo->prepare("SELECT parent_id FROM pages WHERE id = ?");
            $stmt->execute([$check_id]);
            $check_id = $stmt->fetchColumn();
        }

        if ($is_circular) {
            echo json_encode(['success' => false, 'message' => 'Fehler: Zirkuläre Referenz! Eine Seite kann nicht ihrem eigenen Unterverzeichnis zugeordnet werden.']);
            exit;
        }
    }

    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug));
    $slug = preg_replace('/-+/', '-', $slug);
    $slug = trim($slug, '-');

    try {
        if ($page_id) {
            // Vorhandenes settings_json laden und zusammenführen, damit künftige Schlüssel erhalten bleiben
            $existingStmt = $pdo->prepare("SELECT settings_json FROM pages WHERE id = ?");
            $existingStmt->execute([$page_id]);
            $existingRaw  = $existingStmt->fetchColumn();
            $settingsArr  = $existingRaw ? (json_decode($existingRaw, true) ?: []) : [];
            $isSystemPage = !empty($settingsArr['system_role']);
            if ($isSystemPage) {
                $seoPayload['noindex'] = 1;
                $show_in_navbar        = 0;
                $parent_id             = null;
            }
            $settingsArr['description']        = $description;
            $settingsArr['use_frames']         = $use_frames;
            $settingsArr['hide_navbar_on_top'] = $hide_navbar_on_top;
            $settingsArr['seo']                = $seoPayload;
            $settingsJson = json_encode($settingsArr, JSON_UNESCAPED_UNICODE);

            $stmt = $pdo->prepare("UPDATE pages SET title = ?, slug = ?, is_visible = ?, parent_id = ?, settings_json = ? WHERE id = ?");
            $stmt->execute([$title, $slug, $is_visible, $parent_id, $settingsJson, $page_id]);
            $savedId = $page_id;
        } else {
            $settingsJson = json_encode([
                'description'        => $description,
                'use_frames'         => $use_frames,
                'hide_navbar_on_top' => $hide_navbar_on_top,
                'seo'                => $seoPayload,
            ], JSON_UNESCAPED_UNICODE);
            $stmt = $pdo->prepare("INSERT INTO pages (title, slug, is_visible, parent_id, settings_json) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$title, $slug, $is_visible, $parent_id, $settingsJson]);
            $savedId = (int)$pdo->lastInsertId();
        }

        // Navbar-Eintrag automatisch synchronisieren (Checkbox "In Navigationsleiste anzeigen")
        $navTarget = ($slug === 'home') ? '/' : ('/' . $slug);
        $navExistStmt = $pdo->prepare("SELECT id FROM navbar_items WHERE page_id = ? LIMIT 1");
        $navExistStmt->execute([$savedId]);
        $existingNavId = $navExistStmt->fetchColumn();

        if ($show_in_navbar === 1) {
            if ($existingNavId) {
                $pdo->prepare("UPDATE navbar_items SET target = ?, is_visible = 1 WHERE id = ?")
                    ->execute([$navTarget, (int)$existingNavId]);
            } else {
                $maxOrder = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM navbar_items")->fetchColumn();
                $pdo->prepare("INSERT INTO navbar_items (label, action_type, target, page_id, is_highlight, open_new_tab, sort_order, is_visible) VALUES (?, 'page', ?, ?, 0, 0, ?, 1)")
                    ->execute([$title, $navTarget, $savedId, $maxOrder + 10]);
            }
        } elseif ($existingNavId) {
            $pdo->prepare("DELETE FROM navbar_items WHERE id = ?")->execute([(int)$existingNavId]);
        }

        echo json_encode([
            'success' => true,
            'page'    => [
                'id'                 => $savedId,
                'title'              => $title,
                'slug'               => $slug,
                'description'        => $description,
                'is_visible'         => $is_visible,
                'use_frames'         => $use_frames,
                'hide_navbar_on_top' => $hide_navbar_on_top,
            ],
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        $msg = ($e->getCode() == 23000) ? 'Diese URL (Slug) existiert bereits!' : 'Datenbankfehler.';
        echo json_encode(['success' => false, 'message' => $msg]);
    }
    exit;
}

// === AJAX HANDLER: SEITE DUPLIZIEREN (POST) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'duplicate_page') {
    header('Content-Type: application/json; charset=utf-8');
    $srcId = (int)($_POST['id'] ?? 0);
    try {
        $stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ? LIMIT 1");
        $stmt->execute([$srcId]);
        $src = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$src) {
            echo json_encode(['success' => false, 'message' => 'Quellseite nicht gefunden.']);
            exit;
        }
        $srcSettings = !empty($src['settings_json']) ? (json_decode((string)$src['settings_json'], true) ?: []) : [];
        unset($srcSettings['system_role'], $srcSettings['maintenance_mode']);

        $baseSlug = trim((string)$src['slug']) . '-kopie';
        $newSlug  = $baseSlug;
        $suffix   = 2;
        $chkSlug  = $pdo->prepare("SELECT COUNT(*) FROM pages WHERE slug = ?");
        while (true) {
            $chkSlug->execute([$newSlug]);
            if ((int)$chkSlug->fetchColumn() === 0) {
                break;
            }
            $newSlug = $baseSlug . '-' . $suffix++;
        }

        $newTitle = trim((string)$src['title']) . ' (Kopie)';
        $ins = $pdo->prepare("INSERT INTO pages (title, slug, is_visible, parent_id, settings_json, content_json) VALUES (?, ?, 0, ?, ?, ?)");
        $ins->execute([
            $newTitle,
            $newSlug,
            $src['parent_id'] ?: null,
            json_encode($srcSettings, JSON_UNESCAPED_UNICODE),
            $src['content_json'],
        ]);
        echo json_encode(['success' => true, 'new_id' => (int)$pdo->lastInsertId(), 'slug' => $newSlug], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Duplizieren.']);
    }
    exit;
}

// === AJAX HANDLER: SEITE LÖSCHEN (POST) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_page') {
    header('Content-Type: application/json; charset=utf-8');
    $delId = (int)($_POST['id'] ?? 0);
    $chk   = $pdo->prepare("SELECT settings_json FROM pages WHERE id = ? LIMIT 1");
    $chk->execute([$delId]);
    $rawS = $chk->fetchColumn();
    $arrS = $rawS ? json_decode((string)$rawS, true) : [];
    if (is_array($arrS) && !empty($arrS['system_role'])) {
        echo json_encode(['success' => false, 'message' => 'Technische Systemseiten können nicht gelöscht werden.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $pdo->prepare("DELETE FROM pages WHERE id = ?")->execute([$delId]);
    echo json_encode(['success' => true]);
    exit;
}

// === AJAX HANDLER: 301-WEITERLEITUNG SPEICHERN / LÖSCHEN (POST) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['save_redirect', 'delete_redirect'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS redirects (
                id INT AUTO_INCREMENT PRIMARY KEY,
                source_slug VARCHAR(255) NOT NULL UNIQUE,
                target_url VARCHAR(500) NOT NULL,
                status_code SMALLINT NOT NULL DEFAULT 301,
                hits INT UNSIGNED NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        if ($_POST['action'] === 'delete_redirect') {
            $pdo->prepare("DELETE FROM redirects WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
            echo json_encode(['success' => true]);
            exit;
        }

        $src = strtolower(trim((string)($_POST['source_slug'] ?? ''), "/ \t\n\r\0\x0B"));
        $tgt = trim((string)($_POST['target_url'] ?? ''));
        if ($src === '' || $tgt === '') {
            echo json_encode(['success' => false, 'message' => 'Bitte alte URL und Ziel-URL angeben.']);
            exit;
        }
        $safeTgt = sanitize_url($tgt, '');
        if ($safeTgt === '') {
            echo json_encode(['success' => false, 'message' => 'Ungültige Ziel-URL.']);
            exit;
        }
        if (!preg_match('/^https?:\/\//i', $safeTgt) && $safeTgt[0] !== '/') {
            $safeTgt = '/' . $safeTgt;
        }
        $stmt = $pdo->prepare("INSERT INTO redirects (source_slug, target_url, status_code) VALUES (?, ?, 301) ON DUPLICATE KEY UPDATE target_url = VALUES(target_url)");
        $stmt->execute([$src, $safeTgt]);
        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler bei Weiterleitungen.']);
    }
    exit;
}

// === AJAX HANDLER: WARTUNGSMODUS UMSCHALTEN (POST – synchronisiert Datei cache/maintenance.json + DB + Snapshots) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_maintenance_mode') {
    header('Content-Type: application/json; charset=utf-8');
    $current = isSiteMaintenanceModeActive($pdo) ? 1 : 0;
    $nextVal = $current ? '0' : '1';
    try {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM site_content WHERE section_key = 'site_maintenance_mode'");
        $chk->execute();
        if ((int)$chk->fetchColumn() > 0) {
            $pdo->prepare("UPDATE site_content SET content_value = ? WHERE section_key = 'site_maintenance_mode'")->execute([$nextVal]);
        } else {
            $pdo->prepare("INSERT INTO site_content (section_key, content_value) VALUES ('site_maintenance_mode', ?)")->execute([$nextVal]);
        }
        $mCfg = frGetMaintenanceConfig();
        $mCfg['full_db'] = ($nextVal === '1');
        frSaveMaintenanceConfig($mCfg);
        frRefreshAllStaticSnapshots($pdo);
        echo json_encode(['success' => true, 'active' => $nextVal === '1'], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Umschalten des Wartungsmodus.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// === AJAX HANDLER: QUICK-ACTION TOGGLE (Online/Entwurf & Frame-Scrolling) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_page_setting') {
    header('Content-Type: application/json; charset=utf-8');
    $id    = (int)($_POST['id'] ?? 0);
    $field = (string)($_POST['field'] ?? '');

    if ($id <= 0 || !in_array($field, ['is_visible', 'use_frames'], true)) {
        echo json_encode(['success' => false, 'message' => 'Ungültige Parameter.']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT id, slug, is_visible, settings_json FROM pages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            echo json_encode(['success' => false, 'message' => 'Seite nicht gefunden.']);
            exit;
        }

        if ($field === 'is_visible') {
            $settings = !empty($row['settings_json']) ? (json_decode((string)$row['settings_json'], true) ?: []) : [];
            if (!is_array($settings)) {
                $settings = [];
            }
            $wasVisible     = !empty($row['is_visible']);
            $wasMaintenance = !empty($settings['maintenance_mode']);

            // 3-Stufen-Zyklus: Online -> Wartung (Bereich) -> Entwurf -> Online
            if ($wasVisible && !$wasMaintenance) {
                $newVisible             = 1;
                $settings['maintenance_mode'] = 1;
                $stateKey               = 'maintenance';
            } elseif ($wasVisible && $wasMaintenance) {
                $newVisible             = 0;
                $settings['maintenance_mode'] = 0;
                $stateKey               = 'draft';
            } else {
                $newVisible             = 1;
                $settings['maintenance_mode'] = 0;
                $stateKey               = 'online';
            }

            $newSettingsJson = json_encode($settings, JSON_UNESCAPED_UNICODE);
            $pdo->prepare("UPDATE pages SET is_visible = ?, settings_json = ? WHERE id = ?")
                ->execute([$newVisible, $newSettingsJson, $id]);

            if ((string)$row['slug'] === 'home' && function_exists('frGenerateStaticSnapshot')) {
                frGenerateStaticSnapshot($pdo, 'home', 'index_backup.html');
            }

            echo json_encode([
                'success' => true,
                'field'   => 'is_visible',
                'value'   => $newVisible,
                'state'   => $stateKey,
                'slug'    => (string)$row['slug'],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $settings = !empty($row['settings_json']) ? (json_decode((string)$row['settings_json'], true) ?: []) : [];
        if (!is_array($settings)) {
            $settings = [];
        }
        $newVal                 = empty($settings['use_frames']) ? 1 : 0;
        $settings['use_frames'] = $newVal;
        $newSettingsJson        = json_encode($settings, JSON_UNESCAPED_UNICODE);

        $pdo->prepare("UPDATE pages SET settings_json = ? WHERE id = ?")->execute([$newSettingsJson, $id]);
        echo json_encode([
            'success' => true,
            'field'   => 'use_frames',
            'value'   => $newVal,
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler.']);
    }
    exit;
}

// Sicherstellen, dass alle technischen Systemseiten (404, 403, 500, Wartung, Coming Soon) existieren
ensureCmsSystemPagesExist($pdo);
$maintenance_active = isSiteMaintenanceModeActive($pdo);
$system_page_defs   = getCmsSystemPageDefinitions();
$all_redirects      = [];
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS redirects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            source_slug VARCHAR(255) NOT NULL UNIQUE,
            target_url VARCHAR(500) NOT NULL,
            status_code SMALLINT NOT NULL DEFAULT 301,
            hits INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $all_redirects = $pdo->query("SELECT * FROM redirects ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

// Alle Seiten laden und sauber in Inhaltsseiten vs. technische Systemseiten aufteilen
$all_pages_raw = $pdo->query("SELECT * FROM pages ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);
$content_pages = [];
$system_pages  = [];
$roleOrder     = ['404' => 1, '403' => 2, '500' => 3, 'maintenance' => 4, 'coming_soon' => 5];

foreach ($all_pages_raw as $pgRow) {
    $sArr = !empty($pgRow['settings_json']) ? json_decode((string)$pgRow['settings_json'], true) : [];
    $role = (is_array($sArr) && !empty($sArr['system_role'])) ? (string)$sArr['system_role'] : '';
    if ($role !== '') {
        $pgRow['system_role'] = $role;
        $system_pages[]       = $pgRow;
    } else {
        $content_pages[] = $pgRow;
    }
}

usort($system_pages, static function ($a, $b) use ($roleOrder) {
    $oa = $roleOrder[$a['system_role']] ?? 99;
    $ob = $roleOrder[$b['system_role']] ?? 99;
    return $oa <=> $ob;
});

function buildPageTree($elements, $parentId = null, $prefix = '')
{
    $branch = [];
    foreach ($elements as $element) {
        if ($element['parent_id'] == $parentId) {
            $element['title_display'] = $prefix . $element['title'];
            $branch[]                 = $element;
            $children                 = buildPageTree($elements, $element['id'], $prefix . '— ');
            if ($children) {
                $branch = array_merge($branch, $children);
            }
        }
    }
    return $branch;
}

$pages_tree           = buildPageTree($content_pages);
$pages_tree_for_modal = $pages_tree;

include 'includes/admin_header.php';
?>
<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Seiten</h1>
            <p class="td-muted" style="margin-top: 6px;">Klicke auf eine Zeile, um die Seite im Page Builder zu gestalten, oder verwalte ihre Seiteneinstellungen.</p>
        </div>
        <button type="button" class="admin-btn" onclick="openUnifiedPageModal('new')">+ Neue Seite</button>
    </header>

    <div class="card mt-30">
        <?php if (count($pages_tree) > 0): ?>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Titel</th>
                            <th>URL (Slug)</th>
                            <th>Darstellung</th>
                            <th>Status</th>
                            <th class="td-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pages_tree as $p): ?>
                            <?php
                            $pSettings    = !empty($p['settings_json']) ? json_decode($p['settings_json'], true) : [];
                            $pUseFrames   = !empty($pSettings['use_frames']);
                            $pNoindex     = !empty($pSettings['seo']['noindex']);
                            $pMaintenance = !empty($p['is_visible']) && !empty($pSettings['maintenance_mode']);
                            $pStatusClass = $pMaintenance ? 'admin-badge-gold' : ($p['is_visible'] ? 'admin-badge-online' : 'admin-badge-draft');
                            $pStatusLabel = $pMaintenance ? 'Wartung' : ($p['is_visible'] ? 'Online' : 'Entwurf');
                            ?>
                            <tr class="clickable-row" onclick="window.location.href='edit_page.php?id=<?php echo (int)$p['id']; ?>'">
                                <td class="td-bold"><?php echo htmlspecialchars($p['title_display']); ?></td>
                                <td class="td-muted">/<?php echo htmlspecialchars($p['slug']); ?></td>
                                <td>
                                    <span class="admin-badge <?php echo $pUseFrames ? 'admin-badge-gold' : 'admin-badge-draft'; ?>"
                                          style="cursor: pointer; transition: 0.2s;"
                                          onclick="event.stopPropagation(); togglePageQuickAction(<?php echo (int)$p['id']; ?>, 'use_frames', this)"
                                          title="Cinematic Frame-Scrolling umschalten">
                                        <?php echo $pUseFrames ? 'Frame-Scroll' : 'Standard'; ?>
                                    </span>
                                </td>
                                <td class="status">
                                    <span class="admin-badge <?php echo $pStatusClass; ?>"
                                          style="cursor: pointer; transition: 0.2s;"
                                          onclick="event.stopPropagation(); togglePageQuickAction(<?php echo (int)$p['id']; ?>, 'is_visible', this)"
                                          title="Status wechseln: Online -> Wartung (Bereich) -> Entwurf">
                                        <?php echo $pStatusLabel; ?>
                                    </span>
                                    <?php if ($pNoindex): ?>
                                        <span class="admin-badge" style="border: 1px solid rgba(255,255,255,0.2); color: rgba(255,255,255,0.6); margin-left: 4px;" title="Von Suchmaschinen ausgeschlossen (noindex)">noindex</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions td-right">
                                    <div class="table-action-group">
                                        <?php $liveHref = ($p['slug'] === 'home') ? '../' : ('../' . rawurlencode((string)$p['slug'])); ?>
                                        <a href="<?php echo htmlspecialchars($liveHref, ENT_QUOTES, 'UTF-8'); ?>"
                                           target="_blank"
                                           rel="noopener noreferrer"
                                           class="admin-btn-outline admin-btn-small"
                                           data-live-btn="<?php echo (int)$p['id']; ?>"
                                           style="<?php echo $p['is_visible'] ? '' : 'display: none;'; ?>"
                                           onclick="event.stopPropagation();"
                                           title="Veröffentlichte Live-Seite im neuen Tab öffnen">↗ Live</a>
                                        <a href="edit_page.php?id=<?php echo (int)$p['id']; ?>&amp;preview=1" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation();" title="Seite in der Live-Vorschau testen">Vorschau</a>
                                        <button type="button" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation(); duplicatePage(<?php echo (int)$p['id']; ?>)" title="Vollständige Kopie als Entwurf erstellen">Duplizieren</button>
                                        <button type="button" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation(); openUnifiedPageModal(<?php echo (int)$p['id']; ?>)">Einstellungen</button>
                                        <button type="button" class="admin-btn-delete admin-btn-small" onclick="event.stopPropagation(); deletePage(<?php echo (int)$p['id']; ?>)">Löschen</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="empty-state-text">Noch keine Seiten vorhanden.</p>
        <?php endif; ?>
    </div>

    <!-- EINKLAPPBARE SEKTION: TECHNISCHE & SYSTEM-SEITEN -->
    <div class="card mt-30" style="padding: 0; overflow: hidden;">
        <details id="systemPagesDetails" <?php echo $maintenance_active ? 'open' : ''; ?>>
            <summary style="list-style: none; cursor: pointer; padding: 18px 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; user-select: none;">
                <div>
                    <strong style="color: var(--gold); font-size: 0.98rem; letter-spacing: 0.02em;">Technische &amp; System-Seiten (<?php echo count($system_pages); ?>)</strong>
                    <p class="td-muted" style="margin: 4px 0 0; font-size: 0.84rem;">Fehlerseiten (404, 403, 500) und Wartungsseite frei im Page Builder gestalten. Immer automatisch noindex.</p>
                </div>
                <span class="admin-badge <?php echo $maintenance_active ? 'admin-badge-gold' : 'admin-badge-draft'; ?>" id="maintenanceHeaderBadge">
                    <?php echo $maintenance_active ? 'Wartungsmodus: Aktiv' : 'Aufklappen'; ?>
                </span>
            </summary>

            <div style="padding: 0 24px 24px; border-top: 1px solid rgba(255,255,255,0.08);">
                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 0;">
                    <div>
                        <strong style="font-size: 0.92rem; color: var(--white);">Globaler Wartungsmodus</strong>
                        <p class="td-muted" style="margin: 3px 0 0; font-size: 0.82rem;">Wenn aktiv, sehen normale Besucher automatisch die Wartungsseite (HTTP 503). Eingeloggte Admins sehen weiterhin die normale Website.</p>
                    </div>
                    <button type="button"
                            id="maintenanceToggleBtn"
                            class="<?php echo $maintenance_active ? 'admin-btn' : 'admin-btn-outline'; ?> admin-btn-small"
                            onclick="toggleSiteMaintenanceMode()">
                        <?php echo $maintenance_active ? 'Wartungsmodus deaktivieren' : 'Wartungsmodus aktivieren'; ?>
                    </button>
                </div>

                <?php if (count($system_pages) > 0): ?>
                    <div class="table-responsive">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Rolle</th>
                                    <th>Titel</th>
                                    <th>Zweck</th>
                                    <th class="td-right">Aktionen</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($system_pages as $sp):
                                    $spRole = (string)$sp['system_role'];
                                    $spDef  = $system_page_defs[$spRole] ?? null;
                                    $spBadge = ($spRole === 'maintenance')
                                        ? '503 · Wartung'
                                        : (($spRole === 'coming_soon') ? '503 · Coming Soon' : ('HTTP ' . strtoupper($spRole)));
                                    $spDesc  = $spDef ? $spDef['description'] : 'Technische Systemseite';
                                ?>
                                    <tr class="clickable-row" onclick="window.location.href='edit_page.php?id=<?php echo (int)$sp['id']; ?>'">
                                        <td>
                                            <span class="admin-badge admin-badge-gold"><?php echo htmlspecialchars($spBadge, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </td>
                                        <td class="td-bold"><?php echo htmlspecialchars((string)$sp['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="td-muted" style="font-size: 0.85rem;"><?php echo htmlspecialchars($spDesc, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="actions td-right">
                                            <div class="table-action-group">
                                                <a href="edit_page.php?id=<?php echo (int)$sp['id']; ?>" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation();">Im Builder bearbeiten</a>
                                                <a href="edit_page.php?id=<?php echo (int)$sp['id']; ?>&amp;preview=1" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation();">Vorschau</a>
                                                <button type="button" class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation(); openUnifiedPageModal(<?php echo (int)$sp['id']; ?>)">Einstellungen</button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- 301-WEITERLEITUNGEN -->
                <div style="margin-top: 24px; padding-top: 20px; border-top: 1px solid rgba(255,255,255,0.08);">
                    <strong style="font-size: 0.94rem; color: var(--gold); display: block; margin-bottom: 4px;">301-Weiterleitungen (<?php echo count($all_redirects); ?>)</strong>
                    <p class="td-muted" style="margin: 0 0 14px; font-size: 0.82rem;">Leitet alte oder umbenannte URLs dauerhaft (HTTP 301) an ein neues Ziel weiter, damit keine Links oder Google-Rankings verloren gehen.</p>

                    <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;">
                        <input type="text" id="newRedirSource" class="admin-input" style="flex:1;min-width:180px;" placeholder="Alte URL (z. B. alte-projekte)">
                        <input type="text" id="newRedirTarget" class="admin-input" style="flex:1;min-width:220px;" placeholder="Neues Ziel (z. B. /screening-room)">
                        <button type="button" class="admin-btn admin-btn-small" onclick="saveNewRedirect()">+ Weiterleitung anlegen</button>
                    </div>

                    <?php if (count($all_redirects) > 0): ?>
                        <div class="table-responsive">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Alte URL</th>
                                        <th>Ziel-URL</th>
                                        <th>Aufrufe</th>
                                        <th class="td-right">Aktion</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($all_redirects as $rd): ?>
                                        <tr>
                                            <td class="td-bold">/<?php echo htmlspecialchars((string)$rd['source_slug'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="td-muted"><?php echo htmlspecialchars((string)$rd['target_url'], ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td class="td-muted"><?php echo (int)$rd['hits']; ?></td>
                                            <td class="td-right">
                                                <button type="button" class="admin-btn-delete admin-btn-small" onclick="deleteRedirectRow(<?php echo (int)$rd['id']; ?>)">Entfernen</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </details>
    </div>
</div>

<script>
async function saveNewRedirect() {
    const src = document.getElementById('newRedirSource')?.value || '';
    const tgt = document.getElementById('newRedirTarget')?.value || '';
    const fd = new FormData();
    fd.append('action', 'save_redirect');
    fd.append('source_slug', src);
    fd.append('target_url', tgt);
    const resp = await fetch('manage_pages.php', { method: 'POST', body: fd });
    const data = await resp.json();
    if (data && data.success) {
        window.location.reload();
    } else if (window.FilmrauschGuard?.showNotice) {
        window.FilmrauschGuard.showNotice({ title: 'Hinweis', message: data?.message || 'Fehler beim Speichern.', buttonLabel: 'OK' });
    }
}

async function deleteRedirectRow(id) {
    const fd = new FormData();
    fd.append('action', 'delete_redirect');
    fd.append('id', String(id));
    const resp = await fetch('manage_pages.php', { method: 'POST', body: fd });
    const data = await resp.json();
    if (data && data.success) window.location.reload();
}

async function toggleSiteMaintenanceMode() {
    const btn = document.getElementById('maintenanceToggleBtn');
    const badge = document.getElementById('maintenanceHeaderBadge');
    if (btn) btn.disabled = true;
    try {
        const fd = new FormData();
        fd.append('action', 'toggle_maintenance_mode');
        const resp = await fetch('manage_pages.php', { method: 'POST', body: fd });
        const data = await resp.json();
        if (data && data.success) {
            const active = Boolean(data.active);
            if (btn) {
                btn.className = (active ? 'admin-btn' : 'admin-btn-outline') + ' admin-btn-small';
                btn.textContent = active ? 'Wartungsmodus deaktivieren' : 'Wartungsmodus aktivieren';
            }
            if (badge) {
                badge.className = 'admin-badge ' + (active ? 'admin-badge-gold' : 'admin-badge-draft');
                badge.textContent = active ? 'Wartungsmodus: Aktiv' : 'Aufklappen';
            }
        }
    } catch (e) {
        console.error(e);
    } finally {
        if (btn) btn.disabled = false;
    }
}
</script>

<?php include 'includes/page_settings_modal.php'; ?>
<script src="<?php echo htmlspecialchars(asset_url('assets/js/pages.js', '../'), ENT_QUOTES, 'UTF-8'); ?>"></script>
<?php include 'includes/admin_footer.php'; ?>
