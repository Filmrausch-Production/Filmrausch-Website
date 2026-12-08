<?php
// admin/manage_pages.php

require_once '../includes/db.php';
require_once 'auth.php';
if (!isset($pdo)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

// === AJAX HANDLER: EINSTELLUNGEN SPEICHERN (POST) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
    header('Content-Type: application/json');
    $page_id = (int)$_POST['page_id'];
    $settings_json = $_POST['settings_json'];
    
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
    header('Content-Type: application/json');
    $stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ?");
    $stmt->execute([(int)$_GET['id']]);
    $page = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode($page ? ['success' => true, 'data' => $page] : ['success' => false, 'message' => 'Nicht gefunden']);
    exit;
}

// === AJAX HANDLER: SEITE SPEICHERN (POST) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_page') {
    header('Content-Type: application/json');
    $title = trim($_POST['title']);
    $slug = trim($_POST['slug']);
    $is_visible = isset($_POST['is_visible']) ? 1 : 0;
    $parent_id = !empty($_POST['parent_id']) ? (int)$_POST['parent_id'] : null;
    $page_id = !empty($_POST['page_id']) ? (int)$_POST['page_id'] : null;

    if ($page_id && $parent_id) {
        $check_id = $parent_id;
        $is_circular = false;

        while ($check_id) {
            if ($check_id === $page_id) {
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
        if (!empty($_POST['page_id'])) {
            $stmt = $pdo->prepare("UPDATE pages SET title = ?, slug = ?, is_visible = ?, parent_id = ? WHERE id = ?");
            $stmt->execute([$title, $slug, $is_visible, $parent_id, (int)$_POST['page_id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO pages (title, slug, is_visible, parent_id) VALUES (?, ?, ?, ?)");
            $stmt->execute([$title, $slug, $is_visible, $parent_id]);
        }
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        $msg = ($e->getCode() == 23000) ? 'Diese URL (Slug) existiert bereits!' : 'Datenbankfehler.';
        echo json_encode(['success' => false, 'message' => $msg]);
    }
    exit;
}

// === AJAX HANDLER: SEITE LÖSCHEN (POST) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_page') {
    header('Content-Type: application/json');
    $pdo->prepare("DELETE FROM pages WHERE id = ?")->execute([(int)$_POST['id']]);
    echo json_encode(['success' => true]);
    exit;
}

// Alle Seiten laden und als Baumstruktur (Hierarchie) sortieren
$all_pages = $pdo->query("SELECT * FROM pages ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);

function buildPageTree($elements, $parentId = null, $prefix = '')
{
    $branch = array();
    foreach ($elements as $element) {
        if ($element['parent_id'] == $parentId) {
            $element['title_display'] = $prefix . $element['title'];
            $branch[] = $element;
            $children = buildPageTree($elements, $element['id'], $prefix . '— ');
            if ($children) {
                $branch = array_merge($branch, $children);
            }
        }
    }
    return $branch;
}
$pages_tree = buildPageTree($all_pages);

include 'includes/admin_header.php';

?>
<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Seiten</h1>
            <p class="td-muted" style="margin-top: 5px;">Hier verwaltest du deine Seiten. Klicke auf eine Seite, um sie zu bearbeiten, oder auf das Plus, um eine neue zu starten.</p>
        </div>
    </header>
    <div class="card mt-30">
        <?php if (count($pages_tree) > 0): ?>
            <div class="table-responsive">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Titel</th>
                            <th>URL (Slug)</th>
                            <th>Status</th>
                            <th class="td-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pages_tree as $p): ?>
                            <tr class="clickable-row" onclick="window.location.href='edit_page.php?id=<?php echo $p['id']; ?>'">

                                <td class="td-bold"><?php echo htmlspecialchars($p['title_display']); ?></td>
                                <td class="td-muted">/<?php echo htmlspecialchars($p['slug']); ?></td>
                                <td class="status">
                                    <?php if ($p['is_visible']): ?>
                                        <span class="admin-badge admin-badge-online">Online</span>
                                    <?php else: ?>
                                        <span class="admin-badge admin-badge-draft">Entwurf</span>
                                    <?php endif; ?>
                                </td>
                                <td class="actions td-right">
                                    <a href="edit_page.php?id=<?php echo (int)$p['id']; ?>&preview=1" class="admin-btn-outline admin-btn-small" style="text-decoration: none; display: inline-block;" onclick="event.stopPropagation();" title="Seite direkt in der interaktiven Live-Vorschau testen">👁️ Vorschau</a>
                                    <button class="admin-btn-outline admin-btn-small" onclick="event.stopPropagation(); openPageModal(<?php echo $p['id']; ?>)">Grundeinstellungen</button>
                                    <button class="admin-btn-delete" onclick="event.stopPropagation(); deletePage(<?php echo $p['id']; ?>)">Löschen</button>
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
</div>


<!-- FLOATING ACTION BUTTON -->
<div class="fab-button" onclick="openPageModal('new')">+</div>

<!-- Modal Formular -->
<div class="admin-modal" id="pageModal">
    <div class="modal-content modal-sm">
        <span class="modal-close" onclick="closePageModal()">✕</span>
        <h2 id="pageModalTitle" class="admin-page-title">Seite bearbeiten</h2>

        <form id="pageForm" onsubmit="event.preventDefault(); savePage();">
            <input type="hidden" name="page_id" id="pageId">

            <div class="admin-form-group">
                <label class="admin-label">Verzeichnis / Übergeordnete Seite</label>
                <select name="parent_id" id="pageParent" class="admin-input">
                    <option value="">-- ROOT --</option>
                    <?php foreach ($pages_tree as $pt): ?>
                        <option value="<?php echo $pt['id']; ?>" data-parent="<?php echo $pt['parent_id'] ? $pt['parent_id'] : 'root'; ?>">
                            <?php echo htmlspecialchars($pt['title_display']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="admin-form-group">
                <label class="admin-label">Seitentitel</label>
                <input type="text" name="title" id="pageTitle" class="admin-input" required>
            </div>

            <div class="admin-form-group">
                <label class="admin-label">URL (Slug)</label>
                <input type="text" name="slug" id="pageSlug" class="admin-input" placeholder="z-b-ueber-mich" required>
                <small class="form-help-text">Dies wird die Adresse der Seite: deine-website.de/<b>slug</b></small>
            </div>

            <div class="admin-form-group admin-toggle-group">
                <label class="admin-toggle-label">
                    <input type="checkbox" name="is_visible" id="pageVisible" value="1" class="admin-toggle-checkbox">
                    Seite veröffentlichen (Online)
                </label>
            </div>

            <div class="form-actions-right">
                <button type="button" class="admin-btn admin-btn-secondary" onclick="closePageModal()">Abbrechen</button>
                <button type="submit" class="admin-btn ml-10" id="savePageBtn">Speichern</button>
            </div>
        </form>
    </div>
</div>
<script src="../assets/js/pages.js"></script>
<?php include 'includes/admin_footer.php'; ?>