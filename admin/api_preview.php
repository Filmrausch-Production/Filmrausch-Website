<?php
// admin/api_preview.php

require_once 'auth.php';
require_once '../includes/db.php';
require_once '../includes/renderer.php';

// JSON-Payload vom JavaScript empfangen
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !is_array($data)) {
    echo '<div style="color:var(--gold); padding: 10px;">Lade...</div>';
    exit;
}

// 1. Optionalen Seiten-Kontext ({{page.title}}, {{page.slug}}) für die Vorschau auflösen
$page_context = [];
$page_id      = isset($data['page_id']) ? (int)$data['page_id'] : 0;
if ($page_id > 0 && isset($pdo) && $pdo instanceof PDO) {
    $stmt = $pdo->prepare('SELECT title, slug FROM pages WHERE id = ? LIMIT 1');
    $stmt->execute([$page_id]);
    $pageRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($pageRow) {
        $page_context = $pageRow;
    }
}

// 2. Optionalen Query-Loop-Kontext auflösen (lädt 1 echten Beispiel-Datensatz aus dem übergeordneten Loop)
$current_context = [];
if (!empty($data['loop_query_config']) && is_array($data['loop_query_config']) && isset($pdo) && $pdo instanceof PDO) {
    try {
        $sampleRows = executeQueryLoop($pdo, $data['loop_query_config'], 1);
        if (!empty($sampleRows)) {
            $current_context = $sampleRows[0];
        }
    } catch (Throwable $e) {
        $current_context = [];
    }
}

// 3. Node für renderBlock() aufbauen
$node = [
    'type'     => $data['type'] ?? 'text',
    'classes'  => (isset($data['classes']) && is_array($data['classes'])) ? $data['classes'] : [],
    'content'  => (isset($data['content']) && is_array($data['content'])) ? $data['content'] : [],
    'children' => [], // Kinder rendert der Editor separat über das SortableJS Drop-Zone UI
];

// 4. Das echte Frontend-HTML mit Kontext & Preview-Modus rendern
$html = renderBlock($node, $current_context, $page_context, ['is_preview' => true]);

// 5. Fallback für leere Atome (damit sie im Editor nicht unsichtbar werden)
$clean_html   = trim(strip_tags($html, '<img><video><hr>'));
$is_container = in_array($node['type'], ['section', 'flex_box', 'grid', 'carousel', 'queryLoop'], true);

if ($clean_html === '' && !$is_container && $node['type'] !== 'spacer') {
    $html = '<div style="opacity: 0.4; font-style: italic; padding: 10px; border: 1px dashed rgba(255,255,255,0.1);">Leerer Block: '
        . htmlspecialchars(ucfirst((string)$node['type']), ENT_QUOTES, 'UTF-8')
        . '</div>' . $html;
}

if ($is_container) {
    $html = preg_replace('/>$/', ' style="min-height: 20px;">', $html, 1);
}

// 6. HTML an den Baukasten zurücksenden
echo $html;
