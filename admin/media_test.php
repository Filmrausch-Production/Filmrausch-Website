<?php
// admin/media_test.php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/auth.php';
include __DIR__ . '/includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header">
        <h1 class="admin-page-title">Media Manager Test</h1>
    </header>

    <div class="card mt-30">
        <p>Test 1: Einzelnes Bild auswählen (z.B. für ein Projekt-Cover oder einen Text-Bild-Split).</p>
        <div class="admin-form-group">
            <div style="display: flex; gap: 10px;">
                <input type="text" id="singleMediaId" class="admin-input" readonly placeholder="Gewählte ID">
                <button class="admin-btn" onclick="openMediaManager({
                    mode: 'single',
                    onSelect: function(id) {
                        document.getElementById('singleMediaId').value = id;
                    }
                })">1 Bild auswählen</button>
            </div>
        </div>

        <hr style="border-color: rgba(255,255,255,0.1); margin: 30px 0;">

        <p>Test 2: Mehrere Bilder auswählen (z.B. für die Media Gallery Komponente).</p>
        <div class="admin-form-group">
            <div style="display: flex; gap: 10px;">
                <input type="text" id="multiMediaIds" class="admin-input" readonly placeholder="Gewählte IDs (Array)">
                <button class="admin-btn-outline" onclick="openMediaManager({
                    mode: 'multiple',
                    onSelect: function(ids) {
                        // Da wir ein Array bekommen, wandeln wir es für das Textfeld in einen String um
                        document.getElementById('multiMediaIds').value = JSON.stringify(ids);
                    }
                })">Mehrere Bilder auswählen</button>
            </div>
        </div>
    </div>
</div>

<?php
include 'includes/admin_media_manager.php';
include 'includes/admin_footer.php';
?>