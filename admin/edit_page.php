<?php
// admin/edit_page.php
require_once 'auth.php';
require_once '../includes/db.php';

if (!isset($pdo)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

$page_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$page_id) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Keine Seiten-ID übergeben.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

$stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ?");
$stmt->execute([$page_id]);
$page = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$page) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Seite nicht gefunden.</p><a href='manage_pages.php' class='admin-btn'>Zurück</a></div>");
}

$stmt = $pdo->query("SELECT * FROM components ORDER BY name ASC");
$allComponents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$containers = [];
$atoms = [];
$smartBlocks = [];

foreach ($allComponents as $comp) {
    $schema = json_decode($comp['schema_json'], true);
    $type = $schema['type'] ?? 'text';

    if (in_array($type, ['section', 'flex_box', 'grid', 'carousel', 'queryLoop'])) {
        $containers[] = $comp;
    } elseif (in_array($type, ['contactForm', 'projectCard', 'projectCredits'])) {
        $smartBlocks[] = $comp;
    } else {
        $atoms[] = $comp;
    }
}

function renderSidebarButtons($components)
{
    foreach ($components as $comp) {
        echo '<div class="component-add-btn" data-component-id="' . $comp['id'] . '" data-schema="' . htmlspecialchars($comp['schema_json']) . '">';
        echo '<span>+</span> ' . htmlspecialchars($comp['name']);
        echo '</div>';
    }
}

include 'includes/admin_header.php';
?>

<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/pageBuilder.css">

<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>

<div class="editor-wrapper">

    <div class="editor-topbar">
        <div style="display: flex; align-items: center; gap: 15px;">
            <a href="manage_pages.php" class="admin-btn-outline">← Zurück</a>
            <h2 style="margin: 0; font-size: 1.2rem; color: var(--gold);">
                Bearbeite: <?php echo htmlspecialchars($page['title']); ?>
                <span style="color: rgba(255,255,255,0.3); font-size: 0.9rem; margin-left: 10px;">/<?php echo htmlspecialchars($page['slug']); ?></span>
            </h2>
        </div>
        <div>
            <button class="admin-btn-outline" onclick="openPageSettingsModal()">⚙️ Seiteneinstellungen</button>
            <button class="admin-btn" id="savePageContentBtn" onclick="savePageBlocks()">Seite speichern</button>
        </div>
    </div>

    <div class="editor-main">
        <div class="editor-canvas-container">
            <div class="canvas-frame-header">
                <?php include __DIR__ . '/../includes/components/navbar.php'; ?>
            </div>
            <div class="editor-canvas is-empty" id="editor-canvas">
            </div>
            <div class="canvas-frame-footer">
                <?php include __DIR__ . '/../includes/components/footer_ui.php'; ?>
            </div>
        </div>

        <!-- RECHTE SEITENLEISTE (Immer sichtbar) -->
        <div class="editor-properties-panel" id="propertiesPanel">

            <!-- VIEW 1: BAUSTEINE AUSWÄHLEN -->
            <div id="panelViewComponents" style="display: flex; flex-direction: column; height: 100%;">
                <div class="properties-header">
                    <h3 style="margin: 0; color: var(--gold); font-size: 1.1rem;">Bausteine</h3>
                </div>
                <div class="properties-body" id="componentsList">
                    <div class="category-header">Layout & Container</div>
                    <?php renderSidebarButtons($containers); ?>

                    <div class="category-header">Basis-Atome</div>
                    <?php renderSidebarButtons($atoms); ?>

                    <div class="category-header">Smart Blocks</div>
                    <?php renderSidebarButtons($smartBlocks); ?>

                    <div class="category-header" style="margin-top: 40px; color: var(--gold);">Deine Presets</div>

                </div>
            </div>

            <!-- VIEW 2: BLOCK BEARBEITEN -->
            <div id="panelViewEditor" style="display: none; flex-direction: column; height: 100%;">
                <div class="properties-header">
                    <h3 id="blockEditorTitle" style="margin: 0; color: var(--gold); font-size: 1.1rem;">Block-Details</h3>
                    <button class="admin-btn-delete" style="background: transparent; color: white;" onclick="closeBlockEditor()">✕</button>
                </div>

                <div class="properties-body">
                    <input type="hidden" id="currentEditBlockId">
                    <div id="blockEditorFormArea"></div>
                </div>

                <!-- Die neue gestapelte Footer-Struktur -->
                <div class="properties-footer" style="display: flex; flex-direction: column; gap: 10px;">
                    <button type="button" class="admin-btn" style="width: 100%;" onclick="saveBlockData()">Vorschau aktualisieren</button>
                    <button type="button" class="admin-btn-outline" style="width: 100%;" onclick="closeBlockEditor()">+ Weiteren Block</button>
                </div>
            </div>

        </div>

    </div>
</div>

<?php
// JSON-Einstellungen der Seite decodieren
$page_settings = !empty($page['settings_json']) ? json_decode($page['settings_json'], true) : [];
$use_frames = isset($page_settings['use_frames']) ? (int)$page_settings['use_frames'] : 0;
?>

<!-- MODAL: Seiteneinstellungen -->
<div class="admin-modal" id="pageSettingsModal">
    <div class="modal-content modal-sm">
        <span class="modal-close" onclick="closePageSettingsModal()">✕</span>
        <h2 class="admin-page-title">Seiteneinstellungen</h2>

        <div class="admin-form-group admin-toggle-group mt-30">
            <label class="admin-toggle-label">
                <input type="checkbox" id="settingUseFrames" value="1" class="admin-toggle-checkbox" <?php echo $use_frames ? 'checked' : ''; ?>>
                <strong>Cinematic Frame-Scrolling aktivieren</strong>
            </label>
            <small class="form-help-text" style="display: block; margin-top: 5px; margin-left: 50px;">
                Zwingt die Seite in das Vollbild-Scroll-Verhalten (Snapping). Ideal für die Startseite. Deaktivieren für klassische Textseiten wie Impressum oder Über uns.
            </small>
        </div>

        <div class="form-actions-right mt-30">
            <button type="button" class="admin-btn" onclick="savePageSettings()">Einstellungen speichern</button>
        </div>
    </div>
</div>
<!-- SortableJS, Media Manager und eigene Skripte einbinden -->
<?php include 'includes/admin_media_manager.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
<script>
    const PAGE_ID = <?php echo $page_id; ?>;
</script>
<script src="../assets/js/pageBuilder.js"></script>

<?php include 'includes/admin_footer.php'; ?>