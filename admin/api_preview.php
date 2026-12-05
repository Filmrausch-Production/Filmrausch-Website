<?php
// admin/api_preview.php

require_once '../includes/db.php';
require_once 'auth.php';
// Wir laden unsere neue Render-Engine aus Phase 2!
require_once '../includes/renderer.php'; 

// JSON-Payload vom JavaScript empfangen
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo '<div style="color:var(--gold); padding: 10px;">Lade...</div>';
    exit;
}

// 1. Wir bauen den Node genau so auf, wie renderBlock() ihn erwartet
$node = [
    'type'    => $data['type'] ?? 'text',
    'classes' => $data['classes'] ?? [],
    'content' => $data['content'] ?? [],
    'children'=> [] // Kinder rendert der Editor separat über das SortableJS Drop-Zone UI
];

// 2. Die Magie: Wir rendern das echte Frontend-HTML!
$html = renderBlock($node);

// 3. Fallback für leere Atome (damit sie im Editor nicht unsichtbar werden)
// Wenn z.B. eine Überschrift hinzugefügt wird, aber noch kein Text eingetippt wurde.
$clean_html = trim(strip_tags($html, '<img><video><hr>')); // Schauen, ob physischer Inhalt da ist
$is_container = in_array($node['type'], ['section', 'flex_box', 'grid', 'carousel', 'queryLoop']);

if (empty($clean_html) && !$is_container && $node['type'] !== 'spacer') {
    // Ein dezenter Platzhalter, bis du anfängst zu tippen
    $html = '<div style="opacity: 0.4; font-style: italic; padding: 10px; border: 1px dashed rgba(255,255,255,0.1);">Leerer Block: ' . htmlspecialchars(ucfirst($node['type'])) . '</div>' . $html;
}

// Bei Containern generiert renderBlock() z.B. <div class="flex_box"></div>. 
// Da die Kinder im Editor in einer separaten Drop-Zone darunter liegen,
// geben wir dem leeren Container-HTML eine winzige Höhe, damit die Hintergrundfarbe sichtbar wird (falls gesetzt).
if ($is_container) {
    $html = preg_replace('/>$/', ' style="min-height: 20px;">', $html, 1);
}

// 4. HTML an den Baukasten zurücksenden
echo $html;