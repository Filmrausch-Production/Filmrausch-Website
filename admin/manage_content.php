<?php
// admin/manage_content.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'auth.php';
require_once '../includes/db.php';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_content (
        id INT AUTO_INCREMENT PRIMARY KEY,
        section_key VARCHAR(50) UNIQUE NOT NULL,
        content_value TEXT NOT NULL,
        description VARCHAR(255)
    )");

    $stmt = $pdo->query("SELECT COUNT(*) FROM site_content");
    if ($stmt->fetchColumn() == 0) {
        $defaults = [
            ['about_text', 'Hier kommt euer Text über Filmrausch Production und eure Vision hin...', 'Über uns - Haupttext'],
            ['imprint_text', 'Angaben gemäß § 5 TMG...', 'Impressum - Text'],
            ['footer_email', 'anfrage@filmrausch-production.com', 'Footer - Kontakt E-Mail']
        ];

        $insert = $pdo->prepare("INSERT INTO site_content (section_key, content_value, description) VALUES (?, ?, ?)");
        foreach ($defaults as $row) {
            $insert->execute($row);
        }
    }
} catch (PDOException $e) {
    die("<div class='admin-alert admin-alert-error'><strong>Datenbank-Fehler (Setup):</strong><br> " . $e->getMessage() . "</div>");
}

$success_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['content'])) {
    try {
        $updateStmt = $pdo->prepare("UPDATE site_content SET content_value = ? WHERE section_key = ?");
        foreach ($_POST['content'] as $key => $value) {
            $clean_value = trim($value);
            $updateStmt->execute([$clean_value, $key]);
        }
        $success_msg = "Alle Texte wurden erfolgreich aktualisiert!";
    } catch (PDOException $e) {
        die("<div class='admin-alert admin-alert-error'><strong>Datenbank-Fehler (Update):</strong><br> " . $e->getMessage() . "</div>");
    }
}

try {
    $contents = $pdo->query("SELECT * FROM site_content ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {
    die("<div class='admin-alert admin-alert-error'><strong>Datenbank-Fehler (Abruf):</strong><br> " . $e->getMessage() . "</div>");
}

include 'includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Website-Texte bearbeiten</h1>
            <p class="td-muted mt-10" style="margin-top: 5px;">Hier kannst du die globalen Texte deiner Website anpassen. Die Änderungen sind sofort live.</p>
        </div>
    </header>

    <?php if ($success_msg): ?>
        <div class="admin-alert admin-alert-success mt-30">
            <?php echo $success_msg; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="manage_content.php" class="card mt-30">
        <?php foreach ($contents as $row): ?>
            <div class="admin-form-group">
                <label class="admin-label">
                    <?php echo htmlspecialchars($row['description']); ?>
                </label>

                <?php if (strlen($row['content_value']) < 50 && strpos($row['section_key'], 'text') === false): ?>
                    <input type="text" name="content[<?php echo $row['section_key']; ?>]"
                        value="<?php echo htmlspecialchars($row['content_value']); ?>"
                        class="admin-input">
                <?php else: ?>
                    <textarea name="content[<?php echo $row['section_key']; ?>]" rows="5"
                        class="admin-input"><?php echo htmlspecialchars($row['content_value']); ?></textarea>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <div class="form-actions-right">
            <button type="submit" class="admin-btn">Änderungen speichern</button>
        </div>
    </form>
</div>
<?php include 'includes/admin_footer.php'; ?>