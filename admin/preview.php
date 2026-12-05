<?php
// preview.php (Die isolierte Leinwand)
?>
<!-- Lade den echten Header (öffnet html, body und den Scroll-Container) -->
<?php include __DIR__ . '/../includes/header.php'; ?>

<!-- Lade nur das Nötigste an Baukasten-CSS für den iframe -->
<link rel="stylesheet" href="../assets/css/pageBuilder.css">

<!-- Das ist unsere isolierte Leinwand -->
<div class="editor-canvas is-empty" id="editor-canvas" style="min-height: 100vh; padding: 20px;">
    <!-- Hier rendert das JS später die Blöcke hinein -->
</div>

<!-- Lade den echten Footer (schließt die Container und den Body) -->
<?php include __DIR__ . '/../includes/footer.php'; ?>