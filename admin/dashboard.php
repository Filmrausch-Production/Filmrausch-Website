<?php
// admin/dashboard.php

// 1. WÄCHTER: Das hier MUSS immer in Zeile 2 stehen! Es sichert die Seite ab.
require_once 'auth.php';

// 2. HEADER laden (inkl. Sidebar)
include 'includes/admin_header.php';
?>

<h1>Willkommen im Backend!</h1>

<div class="card">
    <h3>Hallo <?php echo htmlspecialchars($_SESSION['admin_user']); ?>,</h3>
    <p>dies ist deine Kommandozentrale. Von hier aus steuerst du alle dynamischen Inhalte deiner Website.</p>
    <p>Aktuell bauen wir noch an den Schnittstellen, aber das Design steht bereits.</p>
</div>

<div class="card" style="border-left: 3px solid var(--gold);">
    <h3>Was passiert als Nächstes?</h3>
    <p>Im nächsten Schritt (Phase 4.2) aktivieren wir den Bereich "Website-Texte". Dort integrieren wir einen Editor, mit dem du das Impressum, den About-Text und die Slogans direkt im Browser anpassen kannst.</p>
</div>

<?php
// 3. FOOTER laden
include 'includes/admin_footer.php';
?>