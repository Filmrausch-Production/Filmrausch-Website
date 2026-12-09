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

// Alle Seiten für den Schnellwechsler in der Live-Vorschau laden
$all_cms_pages = $pdo->query("SELECT id, title, slug, is_visible FROM pages ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->query("SELECT * FROM components ORDER BY name ASC");
$allComponents = $stmt->fetchAll(PDO::FETCH_ASSOC);

$containers  = [];
$atoms       = [];
$smartBlocks = [];

foreach ($allComponents as $comp) {
    $schema = json_decode($comp['schema_json'], true);
    $type   = $schema['type'] ?? 'text';

    if (in_array($type, ['section', 'flex_box', 'grid', 'carousel', 'queryLoop', 'popup'])) {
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

$page_settings = !empty($page['settings_json']) ? json_decode($page['settings_json'], true) : [];
$use_frames    = isset($page_settings['use_frames']) ? (int)$page_settings['use_frames'] : 0;
$start_preview = !empty($_GET['preview']) ? 1 : 0;

include 'includes/admin_header.php';
?>

<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/responsive.css">
<link rel="stylesheet" href="../assets/css/pageBuilder.css">

<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
<script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>

<div class="editor-wrapper" id="editorWrapper">

    <div class="editor-topbar">
        <div class="topbar-left">
            <a href="manage_pages.php" class="admin-btn-outline admin-btn-small" style="padding: 8px 14px; text-decoration: none;">← Zurück</a>
            <h2 class="topbar-page-title">
                <span id="topbarModeLabel">Bearbeite:</span> <?php echo htmlspecialchars($page['title']); ?>
                <span class="topbar-slug">/<?php echo htmlspecialchars($page['slug']); ?></span>
            </h2>
        </div>

        <!-- ZENTRALER LIVE-PREVIEW TOGGLE + KONTEXT-WERKZEUGE -->
        <div class="topbar-center">
            <label class="live-preview-toggle-pill" title="Zwischen Editor und echter, schreibgeschützter Website-Vorschau umschalten">
                <input type="checkbox" id="livePreviewToggle" class="admin-toggle-slider" onchange="toggleLivePreviewMode(this.checked)">
                <span class="live-preview-toggle-text">👁️ Live-Vorschau</span>
            </label>

            <div class="live-preview-toolbar" id="livePreviewToolbar" style="display: none;">
                <select id="livePreviewPageSelect" class="admin-input live-preview-select" onchange="switchLivePreviewTarget(this.value)" title="Zwischen Seiten der Website wechseln">
                    <option value="__current__">✏️ Aktuelle Editor-Seite (Live-Stand)</option>
                    <optgroup label="Statische Systemseiten">
                        <option value="../index.php">🏠 Startseite (index.php)</option>
                        <option value="../screening-room.php">🎬 Screening Room</option>
                        <option value="../ueber-uns.php">👥 Über uns</option>
                    </optgroup>
                    <optgroup label="CMS-Seiten (Datenbank)">
                        <?php foreach ($all_cms_pages as $cp): ?>
                            <option value="preview.php?page_id=<?php echo (int)$cp['id']; ?>">
                                📄 <?php echo htmlspecialchars($cp['title']); ?> (/<?php echo htmlspecialchars($cp['slug']); ?>)<?php echo !$cp['is_visible'] ? ' [Entwurf]' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>

                <div class="viewport-btn-group">
                    <button type="button" class="viewport-btn active" id="vpBtnDesktop" onclick="setPreviewViewport('desktop')" title="Desktop-Ansicht (100%)">🖥️ Desktop</button>
                    <button type="button" class="viewport-btn" id="vpBtnMobile" onclick="setPreviewViewport('mobile')" title="Smartphone-Ansicht (390 × 844 px)">📱 Mobile</button>
                </div>

                <button type="button" class="admin-btn-outline admin-btn-small" onclick="openPreviewInNewTab()" title="Vorschau in eigenem Browser-Tab öffnen">↗ Tab</button>
            </div>
        </div>

        <div class="topbar-right" id="editorActionButtons">
            <button class="admin-btn-outline" onclick="openPageSettingsModal()">⚙️ Seiteneinstellungen</button>
            <button class="admin-btn" id="savePageContentBtn" onclick="savePageBlocks()">Seite speichern</button>
        </div>
    </div>

    <!-- MODUS 1: VISUELLER PAGE BUILDER (BEARBEITEN) -->
    <div class="editor-main" id="editorMainWorkspace">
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

        <!-- RECHTE SEITENLEISTE -->
        <div class="editor-properties-panel" id="propertiesPanel">

            <!-- VIEW 1: BAUSTEINE AUSWÄHLEN -->
            <div id="panelViewComponents" style="display: flex; flex-direction: column; height: 100%;">
                <div class="properties-header">
                    <h3 style="margin: 0; color: var(--gold); font-size: 1.1rem;">Bausteine</h3>
                </div>
                <div class="properties-body" id="componentsList">
                    <div class="category-header">Layout &amp; Container</div>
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

                <div class="properties-footer" style="display: flex; flex-direction: column; gap: 10px;">
                    <button type="button" class="admin-btn" style="width: 100%;" onclick="saveBlockData()">Vorschau aktualisieren</button>
                    <button type="button" class="admin-btn-outline" style="width: 100%;" onclick="closeBlockEditor()">+ Weiteren Block</button>
                </div>
            </div>

        </div>
    </div>

    <!-- MODUS 2: ECHTE INTERAKTIVE LIVE-PREVIEW (SCHREIBGESCHÜTZT) -->
    <div class="live-preview-stage" id="livePreviewStage" style="display: none;">
        <div class="live-preview-frame-holder is-desktop" id="livePreviewFrameHolder">
            <iframe id="livePreviewFrame" name="livePreviewFrame" class="live-preview-iframe" title="Filmrausch Live-Vorschau"></iframe>
        </div>
    </div>

    <!-- Verstecktes Formular zum Übertragen des aktuellen (auch ungespeicherten) Block-Baums an preview.php -->
    <form id="livePreviewPostForm" action="preview.php" method="POST" target="livePreviewFrame" style="display: none;">
        <input type="hidden" name="page_id" value="<?php echo (int)$page_id; ?>">
        <input type="hidden" name="use_frames" id="previewInputUseFrames" value="<?php echo $use_frames; ?>">
        <input type="hidden" name="tree_json" id="previewInputTreeJson" value="[]">
    </form>

</div>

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
    const PAGE_ID = <?php echo (int)$page_id; ?>;
    const START_IN_LIVE_PREVIEW = <?php echo $start_preview; ?>;
</script>
<script src="../assets/js/pageBuilder.js"></script>

<?php include 'includes/admin_footer.php'; ?>
