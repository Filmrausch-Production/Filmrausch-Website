<?php
// admin/manage_content.php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;
if (!($pdo instanceof PDO)) {
    die("<div class='admin-container'><h1>Fehler</h1><p>Datenbankverbindung nicht verfügbar.</p><a href='dashboard.php' class='admin-btn'>Zurück</a></div>");
}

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
    error_log('[Filmrausch manage_content setup] ' . $e->getMessage());
    die("<div class='admin-alert admin-alert-error'><strong>Datenbank-Fehler:</strong> Die Inhalte konnten nicht initialisiert werden.</div>");
}

$success_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['content']) && is_array($_POST['content'])) {
    try {
        $updateStmt = $pdo->prepare("UPDATE site_content SET content_value = ? WHERE section_key = ?");
        foreach ($_POST['content'] as $key => $value) {
            $clean_value = trim((string)$value);
            $updateStmt->execute([$clean_value, (string)$key]);
        }
        $success_msg = "Alle Texte wurden erfolgreich aktualisiert!";
    } catch (PDOException $e) {
        error_log('[Filmrausch manage_content update] ' . $e->getMessage());
        die("<div class='admin-alert admin-alert-error'><strong>Datenbank-Fehler:</strong> Die Änderungen konnten nicht gespeichert werden.</div>");
    }
}

try {
    $contents = $pdo->query("SELECT * FROM site_content WHERE section_key != 'footer_config_json' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[Filmrausch manage_content fetch] ' . $e->getMessage());
    die("<div class='admin-alert admin-alert-error'><strong>Datenbank-Fehler:</strong> Die Inhalte konnten nicht geladen werden.</div>");
}

include __DIR__ . '/includes/admin_header.php';
?>

<div class="admin-container">
    <header class="admin-header admin-header-flex">
        <div>
            <h1 class="admin-page-title">Website-Texte bearbeiten</h1>
            <p class="td-muted mt-10" style="margin-top: 5px;">Hier kannst du die globalen Texte deiner Website anpassen. Die Änderungen sind sofort live.</p>
        </div>
    </header>

    <?php if ($success_msg !== ''): ?>
        <div class="admin-alert admin-alert-success mt-30">
            <?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="manage_content.php" class="card mt-30">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($admin_csrf_token ?? '', ENT_QUOTES, 'UTF-8'); ?>">
        <?php foreach ($contents as $row): ?>
            <?php $safeKey = htmlspecialchars((string)$row['section_key'], ENT_QUOTES, 'UTF-8'); ?>
            <div class="admin-form-group">
                <label class="admin-label">
                    <?php echo htmlspecialchars((string)$row['description'], ENT_QUOTES, 'UTF-8'); ?>
                </label>

                <?php if (strlen((string)$row['content_value']) < 50 && strpos((string)$row['section_key'], 'text') === false): ?>
                    <input type="text" name="content[<?php echo $safeKey; ?>]"
                        value="<?php echo htmlspecialchars((string)$row['content_value'], ENT_QUOTES, 'UTF-8'); ?>"
                        class="admin-input">
                <?php else: ?>
                    <textarea name="content[<?php echo $safeKey; ?>]" rows="5"
                        class="admin-input"><?php echo htmlspecialchars((string)$row['content_value'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <div class="form-actions-right">
            <button type="submit" class="admin-btn">Änderungen speichern</button>
        </div>
    </form>
</div>
<?php include __DIR__ . '/includes/admin_footer.php'; ?>