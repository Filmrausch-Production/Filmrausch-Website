<?php
// admin/backup_db.php – Geschützter 1-Klick-SQL-Datenbank-Export für eingeloggte Admins (CSRF-gesichert per POST)
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !($pdo instanceof PDO)) {
    http_response_code(405);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Ungültige Anfrage.';
    exit;
}

$skipTables = ['login_attempts', 'contact_security'];
$filename   = 'filmrausch_backup_' . date('Ymd_His') . '.sql';

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

echo "-- Filmrausch Production CMS – Datenbank-Backup\n";
echo "-- Erstellt am: " . date('Y-m-d H:i:s') . "\n\n";
echo "SET NAMES utf8mb4;\n";
echo "SET FOREIGN_KEY_CHECKS = 0;\n\n";

$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    $tableName = (string)$table;
    if (in_array($tableName, $skipTables, true)) {
        continue;
    }
    $safeTable = '`' . str_replace('`', '``', $tableName) . '`';

    $createRow = $pdo->query("SHOW CREATE TABLE {$safeTable}")->fetch(PDO::FETCH_NUM);
    if (!$createRow || empty($createRow[1])) {
        continue;
    }

    echo "-- --------------------------------------------------------\n";
    echo "-- Tabelle: {$tableName}\n";
    echo "-- --------------------------------------------------------\n";
    echo "DROP TABLE IF EXISTS {$safeTable};\n";
    echo $createRow[1] . ";\n\n";

    $rows = $pdo->query("SELECT * FROM {$safeTable}")->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($rows)) {
        $cols    = array_keys($rows[0]);
        $colList = implode(', ', array_map(static fn($c) => '`' . str_replace('`', '``', (string)$c) . '`', $cols));
        foreach ($rows as $row) {
            $vals = [];
            foreach ($cols as $c) {
                $v = $row[$c];
                $vals[] = ($v === null) ? 'NULL' : $pdo->quote((string)$v);
            }
            echo "INSERT INTO {$safeTable} ({$colList}) VALUES (" . implode(', ', $vals) . ");\n";
        }
        echo "\n";
    }
}

echo "SET FOREIGN_KEY_CHECKS = 1;\n";
exit;
