<?php
// admin/api_preview.php

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/renderer.php';

/** @var PDO|null $pdo */
$pdo = $pdo ?? null;

// JSON-Payload vom JavaScript empfangen
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !is_array($data)) {
    echo '<div style="color:var(--gold); padding: 10px;">Lade...</div>';
    exit;
}

// 1. Optionalen Seiten-Kontext ({{page.title}}, {{page.description}}, {{page.slug}}) für die Vorschau auflösen
$page_context = [];
$page_id      = isset($data['page_id']) ? (int)$data['page_id'] : 0;
if ($page_id > 0 && isset($pdo) && $pdo instanceof PDO) {
    $stmt = $pdo->prepare('SELECT title, slug, settings_json FROM pages WHERE id = ? LIMIT 1');
    $stmt->execute([$page_id]);
    $pageRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($pageRow) {
        $pSettings    = !empty($pageRow['settings_json']) ? (json_decode((string)$pageRow['settings_json'], true) ?: []) : [];
        $page_context = [
            'title'       => (string)($pageRow['title'] ?? ''),
            'slug'        => (string)($pageRow['slug'] ?? ''),
            'description' => (string)($pSettings['description'] ?? ''),
        ];
    }
}

// =========================================================================
// SPEZIAL-MODUS: SECTION-HINTERGRUND (BILD / VIDEO) FÜR DEN CANVAS AUFLÖSEN
// =========================================================================
if (($data['action'] ?? '') === 'resolve_section_bg') {
    header('Content-Type: application/json; charset=utf-8');
    $bgMediaId   = $data['bg_media_id'] ?? null;
    $rawVideoUrl = trim((string)($data['bg_video_url'] ?? ''));
    $bgImageUrl  = '';

    if (!empty($bgMediaId) && is_numeric($bgMediaId) && isset($pdo) && $pdo instanceof PDO) {
        $bgMedia = get_media($pdo, (int)$bgMediaId);
        if ($bgMedia && !empty($bgMedia['filename'])) {
            $bgImageUrl = '/uploads/media/' . $bgMedia['filename'];
        }
    }

    $videoInfo = $rawVideoUrl !== ''
        ? parseVideoProvider($rawVideoUrl)
        : ['provider' => 'none', 'id' => '', 'hash' => '', 'src' => ''];

    if ($bgImageUrl === '' && $videoInfo['provider'] === 'youtube' && $videoInfo['id'] !== '') {
        $bgImageUrl = 'https://i.ytimg.com/vi/' . $videoInfo['id'] . '/hqdefault.jpg';
    }

    echo json_encode([
        'success'        => true,
        'bg_image_url'   => $bgImageUrl,
        'video_provider' => $videoInfo['provider'],
        'video_src'      => $videoInfo['src'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// SPEZIAL-MODUS: QUERY-LOOP MEHRFACH-VORSCHAU (Datensätze #2 bis #N rendern)
// =========================================================================
if (($data['action'] ?? '') === 'preview_query_loop') {
    header('Content-Type: application/json; charset=utf-8');

    $queryConfig = (isset($data['query_config']) && is_array($data['query_config']))
        ? $data['query_config']
        : [];
    $children = (isset($data['children']) && is_array($data['children']))
        ? $data['children']
        : [];

    $rows = [];
    if (isset($pdo) && $pdo instanceof PDO) {
        try {
            $rows = executeQueryLoop($pdo, $queryConfig);
        } catch (Throwable $e) {
            $rows = [];
        }
    }

    $isCarousel = !empty($data['is_carousel']);
    $totalCount = count($rows);
    $clonesHtml = '';

    // Datensatz Index 0 wird direkt in den bearbeitbaren Vorlagen-Blöcken gerendert.
    // Alle weiteren Treffer (Index 1 .. N-1) rendern wir als Live-Wiederholungen für den Canvas!
    if ($totalCount > 1 && !empty($children)) {
        for ($i = 1; $i < $totalCount; $i++) {
            $row        = $rows[$i];
            $itemNumber = $i + 1;

            if ($isCarousel) {
                $slideInner = '';
                foreach ($children as $child) {
                    if (is_array($child)) {
                        $slideInner .= renderBlock($child, $row, $page_context, ['is_preview' => true]);
                    }
                }

                // Im 3D-Karussell: #2 rechts dahinter, letzter Eintrag links dahinter, mittlere ausgeblendet
                $posClass = 'is-hidden-slide';
                if ($i === 1) {
                    $posClass = 'is-next-slide';
                } elseif ($i === $totalCount - 1 && $totalCount > 2) {
                    $posClass = 'is-prev-slide';
                }

                $clonesHtml .= '<div class="query-loop-ghost-item carousel-ghost-slide ' . $posClass . '" data-loop-index="#' . $itemNumber . '" title="Karussell-Slide #' . $itemNumber . ' – Vorlage in der Mitte bearbeiten">'
                    . $slideInner
                    . '</div>';
                continue;
            }

            foreach ($children as $child) {
                if (!is_array($child)) {
                    continue;
                }
                $childType        = (string)($child['type'] ?? '');
                $isChildContainer = in_array($childType, ['section', 'flex_box', 'grid', 'carousel', 'queryLoop', 'popup'], true);
                $renderedChild    = renderBlock($child, $row, $page_context, ['is_preview' => true]);
                $extraCloneClass  = $isChildContainer ? ' is-container-clone' : '';

                $clonesHtml .= '<div class="query-loop-ghost-item' . $extraCloneClass . '" data-loop-index="#' . $itemNumber . '" title="Automatische Wiederholung #' . $itemNumber . ' – zum Bearbeiten das 1. Vorlagen-Element nutzen">'
                    . $renderedChild
                    . '</div>';
            }
        }
    }

    // Optionale Filter-Leisten-Vorschau für den Editor-Canvas generieren
    $filterBarHtml = '';
    if (!empty($data['show_filter_bar']) && $totalCount > 0) {
        $filterCol = in_array((string)($data['filter_column'] ?? 'category'), ['category', 'release_year'], true)
            ? (string)$data['filter_column']
            : 'category';
        $allLabel  = trim((string)($data['filter_all_label'] ?? ''));
        if ($allLabel === '') {
            $allLabel = 'Alle';
        }
        $filterCounts = [];
        foreach ($rows as $row) {
            $fVal = trim((string)($row[$filterCol] ?? ''));
            if ($fVal !== '') {
                $filterCounts[$fVal] = ($filterCounts[$fVal] ?? 0) + 1;
            }
        }
        if ($filterCol === 'release_year') {
            krsort($filterCounts, SORT_NUMERIC);
        } else {
            uksort($filterCounts, 'strnatcasecmp');
        }

        $filterBarHtml .= '<div class="cms-filter-bar query-loop-filter-preview" style="pointer-events: none; margin-bottom: 18px;">';
        $filterBarHtml .= '<span class="cms-filter-pill active">' . htmlspecialchars($allLabel, ENT_QUOTES, 'UTF-8') . ' <span class="cms-filter-count">' . $totalCount . '</span></span>';
        foreach ($filterCounts as $catLabel => $catCount) {
            $filterBarHtml .= '<span class="cms-filter-pill">' . htmlspecialchars((string)$catLabel, ENT_QUOTES, 'UTF-8') . ' <span class="cms-filter-count">' . (int)$catCount . '</span></span>';
        }
        $filterBarHtml .= '</div>';
    }

    echo json_encode([
        'success'         => true,
        'count'           => $totalCount,
        'clones_html'     => $clonesHtml,
        'filter_bar_html' => $filterBarHtml,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// =========================================================================
// STANDARD-MODUS: EINZELBLOCK-VORSCHAU (inkl. Datensatz #1 im Query Loop)
// =========================================================================

// 2. Optionalen Query-Loop-Kontext auflösen (lädt den 1. echten Treffer für das Vorlagen-Element)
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
$is_container = in_array($node['type'], ['section', 'flex_box', 'grid', 'carousel', 'queryLoop', 'popup'], true);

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
