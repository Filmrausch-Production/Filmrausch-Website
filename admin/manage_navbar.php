<?php
// admin/manage_navbar.php – Dynamische Verwaltung der Frontend-Navigationsleiste (Navbar)
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die('Datenbankverbindung nicht verfügbar.');
}

// === AJAX: EINTRAG SPEICHERN (NEU / UPDATE) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_item') {
    header('Content-Type: application/json; charset=utf-8');
    $id          = (int)($_POST['id'] ?? 0);
    $parentId    = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
    $label       = trim((string)($_POST['label'] ?? ''));
    $actionType  = (string)($_POST['action_type'] ?? 'page');
    $pageId      = !empty($_POST['page_id']) ? (int)$_POST['page_id'] : null;
    $target      = trim((string)($_POST['target'] ?? ''));
    $isHighlight = isset($_POST['is_highlight']) ? 1 : 0;
    $openNewTab  = isset($_POST['open_new_tab']) ? 1 : 0;
    $isVisible   = isset($_POST['is_visible']) ? 1 : 0;

    if ($id > 0 && $parentId === $id) {
        $parentId = null;
    }

    if ($label === '' || !in_array($actionType, ['page', 'url', 'scroll', 'popup'], true)) {
        echo json_encode(['success' => false, 'message' => 'Bitte Bezeichnung und gültiges Klickverhalten angeben.']);
        exit;
    }

    // Zirkel- & Tiefenschutz (max. 3 Ebenen: Hauptpunkt -> Unterpunkt -> Unter-Unterpunkt)
    if ($parentId) {
        $depthCheck = 0;
        $curPid     = $parentId;
        while ($curPid && $depthCheck < 5) {
            if ($id > 0 && $curPid === $id) {
                echo json_encode(['success' => false, 'message' => 'Ein Menüpunkt kann nicht sich selbst untergeordnet werden.']);
                exit;
            }
            $chk = $pdo->prepare("SELECT parent_id FROM navbar_items WHERE id = ? LIMIT 1");
            $chk->execute([$curPid]);
            $curPid = (int)$chk->fetchColumn();
            $depthCheck++;
        }
        if ($depthCheck > 2) {
            echo json_encode(['success' => false, 'message' => 'Es werden maximal 3 Ebenen unterstützt (Hauptpunkt → Unterpunkt → Unter-Unterpunkt).']);
            exit;
        }
    }

    if ($actionType === 'page' && $pageId) {
        $pStmt = $pdo->prepare("SELECT slug FROM pages WHERE id = ? LIMIT 1");
        $pStmt->execute([$pageId]);
        $pSlug  = (string)$pStmt->fetchColumn();
        $target = ($pSlug === '' || $pSlug === 'home') ? '/' : ('/' . $pSlug);
    } else {
        $pageId = null;
        if ($actionType === 'scroll' && $target !== '' && $target[0] !== '#') {
            $target = '#' . $target;
        }
        if ($actionType === 'popup') {
            $target = preg_replace('/[^a-zA-Z0-9_-]/', '', ltrim($target, '#'));
        }
    }

    try {
        if ($id > 0) {
            $stmt = $pdo->prepare("
                UPDATE navbar_items
                SET parent_id = ?, label = ?, action_type = ?, target = ?, page_id = ?, is_highlight = ?, open_new_tab = ?, is_visible = ?
                WHERE id = ?
            ");
            $stmt->execute([$parentId, $label, $actionType, $target, $pageId, $isHighlight, $openNewTab, $isVisible, $id]);
        } else {
            $maxOrder = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM navbar_items")->fetchColumn();
            $stmt = $pdo->prepare("
                INSERT INTO navbar_items (parent_id, label, action_type, target, page_id, is_highlight, open_new_tab, sort_order, is_visible)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$parentId, $label, $actionType, $target, $pageId, $isHighlight, $openNewTab, $maxOrder + 10, $isVisible]);
        }
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        error_log('[Filmrausch manage_navbar save] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Speichern.']);
    }
    exit;
}

// === AJAX: EINTRAG LÖSCHEN (Unterpunkte werden eine Ebene nach oben gehoben) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_item') {
    header('Content-Type: application/json; charset=utf-8');
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("UPDATE navbar_items SET parent_id = NULL WHERE parent_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM navbar_items WHERE id = ?")->execute([$id]);
    echo json_encode(['success' => true]);
    exit;
}

// === AJAX: QUICK-TOGGLE (Sichtbar / Gold-Highlight) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_item') {
    header('Content-Type: application/json; charset=utf-8');
    $id    = (int)($_POST['id'] ?? 0);
    $field = (string)($_POST['field'] ?? '');
    if ($id <= 0 || !in_array($field, ['is_visible', 'is_highlight'], true)) {
        echo json_encode(['success' => false]);
        exit;
    }
    $pdo->prepare("UPDATE navbar_items SET $field = NOT $field WHERE id = ?")->execute([$id]);
    $valStmt = $pdo->prepare("SELECT $field FROM navbar_items WHERE id = ? LIMIT 1");
    $valStmt->execute([$id]);
    $val = (int)$valStmt->fetchColumn();
    echo json_encode(['success' => true, 'value' => $val]);
    exit;
}

// === AJAX: REIHENFOLGE SPEICHERN (DRAG & DROP) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reorder_items') {
    header('Content-Type: application/json; charset=utf-8');
    $ids = json_decode((string)($_POST['order'] ?? '[]'), true);
    if (is_array($ids)) {
        $upd = $pdo->prepare("UPDATE navbar_items SET sort_order = ? WHERE id = ?");
        $pos = 10;
        foreach ($ids as $itemId) {
            $upd->execute([$pos, (int)$itemId]);
            $pos += 10;
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

// === AJAX: GLOBALE FUSSZEILE (FOOTER) SPEICHERN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_footer') {
    header('Content-Type: application/json; charset=utf-8');
    $rawPayload = json_decode((string)($_POST['footer_json'] ?? '{}'), true);
    if (!is_array($rawPayload)) {
        echo json_encode(['success' => false, 'message' => 'Ungültige Footer-Daten.']);
        exit;
    }

    $sanitizeLinks = static function ($list): array {
        $out = [];
        if (!is_array($list)) return $out;
        foreach ($list as $row) {
            if (!is_array($row)) continue;
            $lbl = trim((string)($row['label'] ?? ''));
            $url = trim((string)($row['url'] ?? ''));
            if ($lbl === '') continue;
            $out[] = [
                'label'   => $lbl,
                'url'     => $url !== '' ? $url : '#',
                'new_tab' => !empty($row['new_tab']),
            ];
        }
        return $out;
    };

    $cleanFooter = [
        'brand_title' => trim((string)($rawPayload['brand_title'] ?? '')),
        'info_line_1' => trim((string)($rawPayload['info_line_1'] ?? '')),
        'info_line_2' => trim((string)($rawPayload['info_line_2'] ?? '')),
        'email'       => trim((string)($rawPayload['email'] ?? '')),
        'col2_title'  => trim((string)($rawPayload['col2_title'] ?? 'Rechtliches')),
        'col2_links'  => $sanitizeLinks($rawPayload['col2_links'] ?? []),
        'col3_title'  => trim((string)($rawPayload['col3_title'] ?? 'Social Media')),
        'col3_links'  => $sanitizeLinks($rawPayload['col3_links'] ?? []),
        'copyright'   => trim((string)($rawPayload['copyright'] ?? '')),
    ];

    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_content (
            id INT AUTO_INCREMENT PRIMARY KEY,
            section_key VARCHAR(50) UNIQUE NOT NULL,
            content_value TEXT NOT NULL,
            description VARCHAR(255)
        )");
        $jsonStr = json_encode($cleanFooter, JSON_UNESCAPED_UNICODE);
        $stmt = $pdo->prepare("
            INSERT INTO site_content (section_key, content_value, description)
            VALUES ('footer_config_json', ?, 'Globale Fußzeilen-Konfiguration (JSON)')
            ON DUPLICATE KEY UPDATE content_value = VALUES(content_value)
        ");
        $stmt->execute([$jsonStr]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        error_log('[Filmrausch save_footer] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Speichern der Fußzeile.']);
    }
    exit;
}

$itemsRaw = $pdo->query("
    SELECT n.*, p.title AS page_title, p.slug AS page_slug
    FROM navbar_items n
    LEFT JOIN pages p ON n.page_id = p.id
    ORDER BY n.sort_order ASC, n.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

function buildNavAdminTree(array $rows, ?int $parentId = null, int $depth = 0): array
{
    $out = [];
    foreach ($rows as $r) {
        $rPid = !empty($r['parent_id']) ? (int)$r['parent_id'] : null;
        if ($rPid === $parentId) {
            $r['_depth'] = $depth;
            $out[]       = $r;
            if ($depth < 2) {
                $out = array_merge($out, buildNavAdminTree($rows, (int)$r['id'], $depth + 1));
            }
        }
    }
    return $out;
}
$items = buildNavAdminTree($itemsRaw);

$allPages = $pdo->query("SELECT id, title, slug FROM pages ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);

$footerConfig = [
    'brand_title' => 'Filmrausch Production',
    'info_line_1' => 'Shiva & Kaya',
    'info_line_2' => 'Rostock, Mecklenburg-Vorpommern',
    'email'       => 'anfrage@filmrausch-production.com',
    'col2_title'  => 'Rechtliches',
    'col2_links'  => [
        ['label' => 'Impressum',   'url' => '/impressum',   'new_tab' => false],
        ['label' => 'Datenschutz', 'url' => '/datenschutz', 'new_tab' => false],
        ['label' => 'AGB',         'url' => '/agb',         'new_tab' => false],
    ],
    'col3_title'  => 'Social Media',
    'col3_links'  => [
        ['label' => 'Instagram', 'url' => 'https://instagram.com/filmrausch_production', 'new_tab' => true],
        ['label' => 'YouTube',   'url' => 'https://youtube.com/@filmrauschproduction',   'new_tab' => true],
        ['label' => 'Vimeo',     'url' => 'https://vimeo.com/user255892985',             'new_tab' => true],
    ],
    'copyright'   => '© {{year}} Filmrausch Production. Alle Rechte vorbehalten.',
];
try {
    $fcStmt = $pdo->prepare("SELECT content_value FROM site_content WHERE section_key = 'footer_config_json' LIMIT 1");
    $fcStmt->execute();
    $fcRaw = $fcStmt->fetchColumn();
    if (is_string($fcRaw) && $fcRaw !== '') {
        $fcDec = json_decode($fcRaw, true);
        if (is_array($fcDec)) {
            $footerConfig = array_merge($footerConfig, $fcDec);
        }
    }
} catch (Throwable $e) {
    // Default nutzen
}

$actionLabels = [
    'page'   => 'CMS-Seite',
    'url'    => 'Externe / eigene URL',
    'scroll' => '↓ Zu Section scrollen',
    'popup'  => 'PopUp / Modal öffnen',
];

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Navigation &amp; Fußzeile</h1>
            <p class="td-muted" style="margin-top: 6px;">Verwalte zentral die obere Navigationsleiste (Navbar) und die globale Fußzeile (Footer) deiner gesamten Website.</p>
        </div>
        <button type="button" class="admin-btn" id="btnAddNavItemTop" onclick="openNavModal(null)">+ Neuer Menüpunkt</button>
    </header>

    <div class="admin-modal-tabs" style="margin-top: 20px; margin-bottom: 0;">
        <button type="button" class="admin-modal-tab active" id="tabBtnNavbar" onclick="switchNavFooterTab('navbar')">Navigationsleiste (Navbar)</button>
        <button type="button" class="admin-modal-tab" id="tabBtnFooter" onclick="switchNavFooterTab('footer')">Globale Fußzeile (Footer)</button>
    </div>

    <div class="card mt-20" id="panelNavbar">
        <?php if (!empty($items)): ?>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th style="width: 36px;"></th>
                            <th>Bezeichnung</th>
                            <th>Klickverhalten</th>
                            <th>Ziel</th>
                            <th>Highlight</th>
                            <th>Status</th>
                            <th class="td-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody id="navbarSortableBody">
                        <?php foreach ($items as $it): ?>
                            <?php
                            $itemJson = htmlspecialchars(json_encode($it, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            $typeKey  = (string)$it['action_type'];
                            ?>
                            <tr data-item-id="<?php echo (int)$it['id']; ?>">
                                <td class="nav-drag-handle" style="cursor: grab; color: var(--gold); opacity: 0.7; font-size: 1.1rem;" title="Ziehen zum Sortieren">⋮⋮</td>
                                <td class="td-bold" style="<?php echo !empty($it['is_highlight']) ? 'color: var(--gold);' : ''; ?>">
                                    <?php
                                    $depth = (int)($it['_depth'] ?? 0);
                                    if ($depth === 1) {
                                        echo '<span style="opacity: 0.45; margin-right: 6px; padding-left: 14px;">↳</span>';
                                    } elseif ($depth >= 2) {
                                        echo '<span style="opacity: 0.45; margin-right: 6px; padding-left: 32px;">↳↳</span>';
                                    }
                                    echo htmlspecialchars($it['label'], ENT_QUOTES, 'UTF-8');
                                    ?>
                                </td>
                                <td class="text-sm"><?php echo $actionLabels[$typeKey] ?? $typeKey; ?></td>
                                <td class="td-muted text-sm">
                                    <code><?php echo htmlspecialchars((string)$it['target'], ENT_QUOTES, 'UTF-8'); ?></code>
                                    <?php if (!empty($it['open_new_tab'])): ?>
                                        <span style="opacity: 0.65; margin-left: 4px;" title="Öffnet in neuem Tab">↗</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="admin-badge <?php echo !empty($it['is_highlight']) ? 'admin-badge-gold' : 'admin-badge-draft'; ?>"
                                          style="cursor: pointer;"
                                          onclick="toggleNavField(<?php echo (int)$it['id']; ?>, 'is_highlight', this)">
                                        <?php echo !empty($it['is_highlight']) ? '★ Gold' : 'Normal'; ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="admin-badge <?php echo !empty($it['is_visible']) ? 'admin-badge-online' : 'admin-badge-draft'; ?>"
                                          style="cursor: pointer;"
                                          onclick="toggleNavField(<?php echo (int)$it['id']; ?>, 'is_visible', this)">
                                        <?php echo !empty($it['is_visible']) ? 'Sichtbar' : 'Ausgeblendet'; ?>
                                    </span>
                                </td>
                                <td class="td-right">
                                    <div class="table-action-group">
                                        <button type="button" class="admin-btn-outline admin-btn-small" onclick='openNavModal(<?php echo $itemJson; ?>)'>Bearbeiten</button>
                                        <button type="button" class="admin-btn-delete admin-btn-small" onclick="deleteNavItem(<?php echo (int)$it['id']; ?>, <?php echo htmlspecialchars(json_encode($it['label']), ENT_QUOTES, 'UTF-8'); ?>)">Löschen</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="empty-state-text">Noch keine Menüpunkte vorhanden.</p>
        <?php endif; ?>
    </div>

    <!-- TAB 2: GLOBALE FUSSZEILE (FOOTER) -->
    <div class="card mt-20" id="panelFooter" style="display: none;">
        <div id="footerSaveAlert" class="alert-success" style="display: none; margin-bottom: 18px;">✓ Globale Fußzeile wurde erfolgreich gespeichert und ist sofort live!</div>

        <form id="footerConfigForm" onsubmit="event.preventDefault(); saveFooterConfig();">
            <h3 style="color: var(--gold); margin-top: 0; margin-bottom: 14px; font-size: 1rem;">Spalte 1 · Studio &amp; Kontakt</h3>
            <div class="admin-form-row">
                <div class="admin-form-col">
                    <div class="admin-form-group">
                        <label class="admin-label" for="ftBrandTitle">Markenname / Überschrift</label>
                        <input type="text" id="ftBrandTitle" class="admin-input" value="<?php echo htmlspecialchars((string)$footerConfig['brand_title'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>
                <div class="admin-form-col">
                    <div class="admin-form-group">
                        <label class="admin-label" for="ftEmail">Kontakt E-Mail</label>
                        <input type="email" id="ftEmail" class="admin-input" value="<?php echo htmlspecialchars((string)$footerConfig['email'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>
            </div>
            <div class="admin-form-row">
                <div class="admin-form-col">
                    <div class="admin-form-group">
                        <label class="admin-label" for="ftLine1">Zeile 1 (z. B. Team)</label>
                        <input type="text" id="ftLine1" class="admin-input" value="<?php echo htmlspecialchars((string)$footerConfig['info_line_1'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>
                <div class="admin-form-col">
                    <div class="admin-form-group">
                        <label class="admin-label" for="ftLine2">Zeile 2 (z. B. Standort)</label>
                        <input type="text" id="ftLine2" class="admin-input" value="<?php echo htmlspecialchars((string)$footerConfig['info_line_2'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>
            </div>

            <hr style="border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 22px 0;">

            <div class="admin-form-row">
                <div class="admin-form-col">
                    <h3 style="color: var(--gold); margin-top: 0; margin-bottom: 12px; font-size: 1rem;">Spalte 2 · Links (z. B. Rechtliches)</h3>
                    <div class="admin-form-group">
                        <label class="admin-label" for="ftCol2Title">Spalten-Überschrift</label>
                        <input type="text" id="ftCol2Title" class="admin-input" value="<?php echo htmlspecialchars((string)$footerConfig['col2_title'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div id="ftCol2LinksList" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;"></div>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="addFooterLinkRow('ftCol2LinksList')">+ Link hinzufügen</button>
                </div>

                <div class="admin-form-col">
                    <h3 style="color: var(--gold); margin-top: 0; margin-bottom: 12px; font-size: 1rem;">Spalte 3 · Links (z. B. Social Media)</h3>
                    <div class="admin-form-group">
                        <label class="admin-label" for="ftCol3Title">Spalten-Überschrift</label>
                        <input type="text" id="ftCol3Title" class="admin-input" value="<?php echo htmlspecialchars((string)$footerConfig['col3_title'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div id="ftCol3LinksList" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;"></div>
                    <button type="button" class="admin-btn-outline admin-btn-small" onclick="addFooterLinkRow('ftCol3LinksList')">+ Link hinzufügen</button>
                </div>
            </div>

            <hr style="border: none; border-top: 1px solid rgba(255,255,255,0.08); margin: 22px 0;">

            <div class="admin-form-group">
                <label class="admin-label" for="ftCopyright">Copyright-Zeile (unten)</label>
                <input type="text" id="ftCopyright" class="admin-input" value="<?php echo htmlspecialchars((string)$footerConfig['copyright'], ENT_QUOTES, 'UTF-8'); ?>">
                <small class="form-help-text">Tipp: Nutze <code>{{year}}</code> als Platzhalter für das automatisch aktualisierte Jahr (<?php echo date('Y'); ?>).</small>
            </div>

            <div class="form-actions-right mt-20">
                <button type="submit" class="admin-btn" id="ftSaveBtn">Fußzeile speichern</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: MENÜPUNKT ANLEGEN / BEARBEITEN -->
<div class="admin-modal" id="navItemModal" role="dialog" aria-modal="true" aria-labelledby="navModalTitle">
    <div class="modal-content modal-sm">
        <button type="button" class="modal-close" onclick="closeNavModal()" aria-label="Schließen">✕</button>
        <h2 id="navModalTitle" class="admin-page-title">Menüpunkt</h2>

        <form id="navItemForm" class="mt-20" onsubmit="event.preventDefault(); saveNavItem();">
            <input type="hidden" name="action" value="save_item">
            <input type="hidden" name="id" id="navId" value="0">

            <div class="admin-form-group">
                <label class="admin-label" for="navLabel">Anzeigetext in der Navbar *</label>
                <input type="text" name="label" id="navLabel" class="admin-input" placeholder="z. B. Kontakt, Projekte, Termin buchen" required>
            </div>

            <div class="admin-form-group">
                <label class="admin-label" for="navParentId">Ebene / Übergeordneter Menüpunkt</label>
                <select name="parent_id" id="navParentId" class="admin-input">
                    <option value="">— Hauptmenü (Ebene 1) —</option>
                    <?php foreach ($items as $pOpt): ?>
                        <?php if ((int)($pOpt['_depth'] ?? 0) < 2): ?>
                            <option value="<?php echo (int)$pOpt['id']; ?>">
                                <?php echo ((int)$pOpt['_depth'] === 1 ? '↳ ' : '') . htmlspecialchars($pOpt['label'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <small class="form-help-text">Unterstützt Hauptpunkte, Unterpunkte (Dropdown) und Unter-Unterpunkte (Flyout).</small>
            </div>

            <div class="admin-form-group">
                <label class="admin-label" for="navActionType">Klickverhalten</label>
                <select name="action_type" id="navActionType" class="admin-input" onchange="updateNavTargetFields()">
                    <option value="page">CMS-Seite öffnen</option>
                    <option value="scroll">↓ Zu Section / Anker scrollen (z. B. #frame-5 / #kontakt)</option>
                    <option value="popup">PopUp / Modal öffnen (Popup-ID)</option>
                    <option value="url">Externe oder eigene URL öffnen</option>
                </select>
            </div>

            <div class="admin-form-group" id="navPageSelectWrap">
                <label class="admin-label" for="navPageId">Ziel-Seite</label>
                <select name="page_id" id="navPageId" class="admin-input">
                    <option value="">— Seite wählen —</option>
                    <?php foreach ($allPages as $pg): ?>
                        <option value="<?php echo (int)$pg['id']; ?>">
                            <?php echo htmlspecialchars($pg['title'] . ' (/' . $pg['slug'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="admin-form-group" id="navTargetInputWrap" style="display: none;">
                <label class="admin-label" id="navTargetLabel" for="navTarget">Ziel</label>
                <input type="text" name="target" id="navTarget" class="admin-input" placeholder="">
                <small class="form-help-text" id="navTargetHelp"></small>
            </div>

            <div class="admin-form-row" style="margin-top: 14px;">
                <div class="admin-form-col">
                    <label class="admin-toggle-label">
                        <input type="checkbox" name="is_visible" id="navVisible" value="1" class="admin-toggle-checkbox" checked>
                        <span>Sichtbar</span>
                    </label>
                </div>
                <div class="admin-form-col">
                    <label class="admin-toggle-label">
                        <input type="checkbox" name="is_highlight" id="navHighlight" value="1" class="admin-toggle-checkbox">
                        <span>Gold hervorheben</span>
                    </label>
                </div>
            </div>

            <div class="admin-form-group" id="navNewTabWrap" style="margin-top: 12px;">
                <label class="admin-toggle-label">
                    <input type="checkbox" name="open_new_tab" id="navNewTab" value="1" class="admin-toggle-checkbox">
                    <span>In neuem Tab öffnen</span>
                </label>
            </div>

            <div class="form-actions-right mt-30">
                <button type="button" class="admin-btn-secondary" onclick="closeNavModal()">Abbrechen</button>
                <button type="submit" class="admin-btn" id="navSaveBtn">Speichern</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
<script>
const navModal = document.getElementById('navItemModal');

function updateNavTargetFields() {
    const type = document.getElementById('navActionType').value;
    const pageWrap = document.getElementById('navPageSelectWrap');
    const targetWrap = document.getElementById('navTargetInputWrap');
    const targetLabel = document.getElementById('navTargetLabel');
    const targetInput = document.getElementById('navTarget');
    const targetHelp = document.getElementById('navTargetHelp');
    const newTabWrap = document.getElementById('navNewTabWrap');

    if (type === 'page') {
        pageWrap.style.display = 'block';
        targetWrap.style.display = 'none';
        newTabWrap.style.display = 'block';
    } else {
        pageWrap.style.display = 'none';
        targetWrap.style.display = 'block';
        newTabWrap.style.display = (type === 'url') ? 'block' : 'none';
        if (type === 'scroll') {
            targetLabel.innerText = 'Section-Anker (ID)';
            targetInput.placeholder = '#kontakt oder #frame-5';
            targetHelp.innerText = 'Scrollt sanft zur Section mit dieser Anker-ID (oder zum Kontaktformular auf der Startseite).';
        } else if (type === 'popup') {
            targetLabel.innerText = 'PopUp / Modal-ID';
            targetInput.placeholder = 'z. B. kontakt-modal';
            targetHelp.innerText = 'Öffnet den PopUp-Baustein mit exakt dieser ID (muss auf der Seite vorhanden sein).';
        } else {
            targetLabel.innerText = 'URL / Link-Adresse';
            targetInput.placeholder = 'https://... oder /mein-pfad';
            targetHelp.innerText = 'Vollständige externe URL oder interner Pfad.';
        }
    }
}

function openNavModal(item) {
    document.getElementById('navItemForm').reset();
    if (item) {
        document.getElementById('navModalTitle').innerText = 'Menüpunkt bearbeiten';
        document.getElementById('navId').value = item.id || 0;
        document.getElementById('navParentId').value = item.parent_id || '';
        document.getElementById('navLabel').value = item.label || '';
        document.getElementById('navActionType').value = item.action_type || 'page';
        document.getElementById('navPageId').value = item.page_id || '';
        document.getElementById('navTarget').value = item.target || '';
        document.getElementById('navVisible').checked = Number(item.is_visible) === 1;
        document.getElementById('navHighlight').checked = Number(item.is_highlight) === 1;
        document.getElementById('navNewTab').checked = Number(item.open_new_tab) === 1;
    } else {
        document.getElementById('navModalTitle').innerText = 'Neuer Menüpunkt';
        document.getElementById('navId').value = 0;
        document.getElementById('navVisible').checked = true;
    }
    updateNavTargetFields();
    navModal.classList.add('active');
}

function closeNavModal() {
    navModal.classList.remove('active');
}

if (navModal) {
    navModal.addEventListener('click', (e) => {
        if (e.target === navModal) closeNavModal();
    });
}

async function saveNavItem() {
    const form = document.getElementById('navItemForm');
    const res = await fetch('manage_navbar.php', { method: 'POST', body: new FormData(form) });
    const json = await res.json();
    if (json.success) {
        location.reload();
    } else {
        alert(json.message || 'Fehler beim Speichern.');
    }
}

async function toggleNavField(id, field, el) {
    const fd = new FormData();
    fd.append('action', 'toggle_item');
    fd.append('id', id);
    fd.append('field', field);
    const res = await fetch('manage_navbar.php', { method: 'POST', body: fd });
    const json = await res.json();
    if (json.success) {
        const active = Number(json.value) === 1;
        if (field === 'is_visible') {
            el.className = 'admin-badge ' + (active ? 'admin-badge-online' : 'admin-badge-draft');
            el.innerText = active ? 'Sichtbar' : 'Ausgeblendet';
        } else {
            el.className = 'admin-badge ' + (active ? 'admin-badge-gold' : 'admin-badge-draft');
            el.innerText = active ? '★ Gold' : 'Normal';
        }
    }
}

function deleteNavItem(id, label) {
    const doDel = async () => {
        const fd = new FormData();
        fd.append('action', 'delete_item');
        fd.append('id', id);
        const res = await fetch('manage_navbar.php', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) location.reload();
    };
    if (window.FilmrauschGuard) {
        window.FilmrauschGuard.confirmAction({
            title: 'Menüpunkt löschen',
            message: `Möchtest du „${label}“ wirklich aus der Navigationsleiste entfernen?`,
            confirmLabel: 'Entfernen',
            onConfirm: doDel,
        });
    } else {
        doDel();
    }
}

const sortBody = document.getElementById('navbarSortableBody');
if (sortBody && typeof Sortable !== 'undefined') {
    new Sortable(sortBody, {
        handle: '.nav-drag-handle',
        animation: 150,
        onEnd: async () => {
            const ids = Array.from(sortBody.querySelectorAll('tr[data-item-id]')).map((tr) => tr.dataset.itemId);
            const fd = new FormData();
            fd.append('action', 'reorder_items');
            fd.append('order', JSON.stringify(ids));
            await fetch('manage_navbar.php', { method: 'POST', body: fd });
        },
    });
}

// === TAB-UMSCHALTUNG & FOOTER-EDITOR ===
const initialFooterCfg = <?php echo json_encode($footerConfig, JSON_UNESCAPED_UNICODE); ?>;

function switchNavFooterTab(tab) {
    const isFooter = tab === 'footer';
    document.getElementById('panelNavbar').style.display = isFooter ? 'none' : 'block';
    document.getElementById('panelFooter').style.display = isFooter ? 'block' : 'none';
    document.getElementById('btnAddNavItemTop').style.display = isFooter ? 'none' : '';
    document.getElementById('tabBtnNavbar').classList.toggle('active', !isFooter);
    document.getElementById('tabBtnFooter').classList.toggle('active', isFooter);
}

function addFooterLinkRow(containerId, link = { label: '', url: '', new_tab: false }) {
    const box = document.getElementById(containerId);
    if (!box) return;
    const row = document.createElement('div');
    row.className = 'footer-link-row';
    row.style.cssText = 'display: grid; grid-template-columns: 1fr 1.2fr auto auto; gap: 6px; align-items: center;';
    row.innerHTML = `
        <input type="text" class="admin-input fl-label" placeholder="Text" style="margin:0;">
        <input type="text" class="admin-input fl-url" placeholder="/slug oder https://..." style="margin:0;">
        <label style="display:inline-flex; align-items:center; gap:4px; font-size:0.75rem; color:rgba(255,255,255,0.7); white-space:nowrap;" title="In neuem Tab öffnen">
            <input type="checkbox" class="admin-toggle-checkbox fl-newtab"> ↗
        </label>
        <button type="button" class="admin-btn-delete admin-btn-small" onclick="this.parentElement.remove()" title="Link entfernen">✕</button>
    `;
    row.querySelector('.fl-label').value = link.label || '';
    row.querySelector('.fl-url').value = link.url || '';
    row.querySelector('.fl-newtab').checked = Boolean(link.new_tab);
    box.appendChild(row);
}

function collectFooterLinks(containerId) {
    const box = document.getElementById(containerId);
    if (!box) return [];
    return Array.from(box.querySelectorAll('.footer-link-row')).map((row) => ({
        label: row.querySelector('.fl-label').value.trim(),
        url: row.querySelector('.fl-url').value.trim(),
        new_tab: row.querySelector('.fl-newtab').checked,
    })).filter((item) => item.label !== '');
}

async function saveFooterConfig() {
    const btn = document.getElementById('ftSaveBtn');
    const alertBox = document.getElementById('footerSaveAlert');
    btn.disabled = true;
    btn.innerText = 'Speichert…';

    const payload = {
        brand_title: document.getElementById('ftBrandTitle').value.trim(),
        info_line_1: document.getElementById('ftLine1').value.trim(),
        info_line_2: document.getElementById('ftLine2').value.trim(),
        email: document.getElementById('ftEmail').value.trim(),
        col2_title: document.getElementById('ftCol2Title').value.trim(),
        col2_links: collectFooterLinks('ftCol2LinksList'),
        col3_title: document.getElementById('ftCol3Title').value.trim(),
        col3_links: collectFooterLinks('ftCol3LinksList'),
        copyright: document.getElementById('ftCopyright').value.trim(),
    };

    const fd = new FormData();
    fd.append('action', 'save_footer');
    fd.append('footer_json', JSON.stringify(payload));

    try {
        const res = await fetch('manage_navbar.php', { method: 'POST', body: fd });
        const json = await res.json();
        if (json.success) {
            alertBox.style.display = 'block';
            setTimeout(() => { alertBox.style.display = 'none'; }, 3500);
        } else {
            alert(json.message || 'Fehler beim Speichern der Fußzeile.');
        }
    } catch (e) {
        alert('Verbindungsfehler beim Speichern.');
    } finally {
        btn.disabled = false;
        btn.innerText = 'Fußzeile speichern';
    }
}

(initialFooterCfg.col2_links || []).forEach((l) => addFooterLinkRow('ftCol2LinksList', l));
(initialFooterCfg.col3_links || []).forEach((l) => addFooterLinkRow('ftCol3LinksList', l));
</script>

<?php include 'includes/admin_footer.php'; ?>
