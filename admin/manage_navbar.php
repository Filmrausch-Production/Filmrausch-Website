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
    $label       = trim((string)($_POST['label'] ?? ''));
    $actionType  = (string)($_POST['action_type'] ?? 'page');
    $pageId      = !empty($_POST['page_id']) ? (int)$_POST['page_id'] : null;
    $target      = trim((string)($_POST['target'] ?? ''));
    $isHighlight = isset($_POST['is_highlight']) ? 1 : 0;
    $openNewTab  = isset($_POST['open_new_tab']) ? 1 : 0;
    $isVisible   = isset($_POST['is_visible']) ? 1 : 0;

    if ($label === '' || !in_array($actionType, ['page', 'url', 'scroll', 'popup'], true)) {
        echo json_encode(['success' => false, 'message' => 'Bitte Bezeichnung und gültiges Klickverhalten angeben.']);
        exit;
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
                SET label = ?, action_type = ?, target = ?, page_id = ?, is_highlight = ?, open_new_tab = ?, is_visible = ?
                WHERE id = ?
            ");
            $stmt->execute([$label, $actionType, $target, $pageId, $isHighlight, $openNewTab, $isVisible, $id]);
        } else {
            $maxOrder = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM navbar_items")->fetchColumn();
            $stmt = $pdo->prepare("
                INSERT INTO navbar_items (label, action_type, target, page_id, is_highlight, open_new_tab, sort_order, is_visible)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$label, $actionType, $target, $pageId, $isHighlight, $openNewTab, $maxOrder + 10, $isVisible]);
        }
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        error_log('[Filmrausch manage_navbar save] ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Datenbankfehler beim Speichern.']);
    }
    exit;
}

// === AJAX: EINTRAG LÖSCHEN ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_item') {
    header('Content-Type: application/json; charset=utf-8');
    $id = (int)($_POST['id'] ?? 0);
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
    $val = (int)$pdo->query("SELECT $field FROM navbar_items WHERE id = " . $id)->fetchColumn();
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

$items = $pdo->query("
    SELECT n.*, p.title AS page_title, p.slug AS page_slug
    FROM navbar_items n
    LEFT JOIN pages p ON n.page_id = p.id
    ORDER BY n.sort_order ASC, n.id ASC
")->fetchAll(PDO::FETCH_ASSOC);

$allPages = $pdo->query("SELECT id, title, slug FROM pages ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);

$actionLabels = [
    'page'   => '📄 CMS-Seite',
    'url'    => '🔗 Externe / eigene URL',
    'scroll' => '↓ Zu Section scrollen',
    'popup'  => '🪟 PopUp / Modal öffnen',
];

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Navigation (Navbar)</h1>
            <p class="td-muted" style="margin-top: 6px;">Lege Menüpunkte, Reihenfolge (per Drag &amp; Drop) und Klickverhalten (Seite, Scroll-Anker, PopUp-Modal oder Link) frei fest.</p>
        </div>
        <button type="button" class="admin-btn" onclick="openNavModal(null)">+ Neuer Menüpunkt</button>
    </header>

    <div class="card mt-30">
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
                                    <?php echo htmlspecialchars($it['label'], ENT_QUOTES, 'UTF-8'); ?>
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
                <label class="admin-label" for="navActionType">Klickverhalten</label>
                <select name="action_type" id="navActionType" class="admin-input" onchange="updateNavTargetFields()">
                    <option value="page">📄 CMS-Seite öffnen</option>
                    <option value="scroll">↓ Zu Section / Anker scrollen (z. B. #frame-5 / #kontakt)</option>
                    <option value="popup">🪟 PopUp / Modal öffnen (Popup-ID)</option>
                    <option value="url">🔗 Externe oder eigene URL öffnen</option>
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
</script>

<?php include 'includes/admin_footer.php'; ?>
