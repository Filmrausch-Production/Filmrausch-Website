<?php
// includes/renderer.php

require_once __DIR__ . '/helpers.php';
/**
 * Rendert einen einzelnen Block und alle seine Unterelemente (rekursiv).
 */
function renderBlock($node)
{
    // 1. Basis-Daten extrahieren
    $type = $node['type'] ?? 'unknown';
    $classesArray = $node['classes'] ?? [];
    $content = $node['content'] ?? [];
    $children = $node['children'] ?? [];

    // 2. CSS-Klassen sicher zusammenbauen (ohne Inline-Styles!)
    $classString = '';
    if (!empty($classesArray) && is_array($classesArray)) {
        // Schützt vor schädlichen Eingaben und baut einen String mit Leerzeichen
        $safeClasses = array_map('htmlspecialchars', $classesArray);
        $classString = ' class="' . implode(' ', $safeClasses) . '"';
    }

    $html = '';

    // 3. Den Block-Typ verarbeiten
    switch ($type) {

        // ==========================================
        // CONTAINER (Layout-Blöcke)
        // ==========================================
        case 'section':
            $html .= '<section' . $classString . '>';
            foreach ($children as $child) {
                $html .= renderBlock($child);
            }
            $html .= '</section>';
            break;

        case 'flex_box':
        case 'grid':
            $html .= '<div' . $classString . '>';
            foreach ($children as $child) {
                $html .= renderBlock($child);
            }
            $html .= '</div>';
            break;

        case 'carousel':
            // Ein Karussell braucht oft einen inneren Wrapper für die Slides
            $html .= '<div class="carousel-container"' . $classString . '><div class="carousel-track">';
            foreach ($children as $child) {
                $html .= renderBlock($child);
            }
            $html .= '</div></div>';
            break;

        case 'queryLoop':
            // PHASE 4 PLATZHALTER: Hier wird später die DB-Abfrage laufen 
            // und das erste Kind-Element (z.B. ProjectCard) für jeden Treffer wiederholt.
            $html .= '<div class="query-loop-wrapper" data-query-type="' . htmlspecialchars($content['query'] ?? 'all') . '">';
            foreach ($children as $child) {
                $html .= renderBlock($child);
            }
            $html .= '</div>';
            break;

        // ==========================================
        // ATOME (Inhalts-Blöcke)
        // ==========================================
        case 'headline':
            $level = isset($content['level']) ? (int)$content['level'] : 2;
            if ($level < 1 || $level > 6) $level = 2;
            $text = htmlspecialchars($content['text'] ?? '');
            if (!empty($text)) {
                $html .= '<h' . $level . $classString . '>' . $text . '</h' . $level . '>';
            }
            break;

        case 'text':
            $textHtml = $content['html'] ?? '';
            if (!empty($textHtml)) {
                $html .= '<div' . $classString . '>' . $textHtml . '</div>';
            }
            break;

        case 'button':
            $text = htmlspecialchars($content['text'] ?? 'Klicken');
            $url = htmlspecialchars($content['url'] ?? '#');
            $target = !empty($content['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
            $html .= '<a href="' . $url . '"' . $classString . $target . '>' . $text . '</a>';
            break;

        case 'image':
            global $pdo;
            $media_id = $content['media_id'] ?? null;
            $image = get_media($pdo, $media_id);
            if ($image) {
                $src = htmlspecialchars('/uploads/media/' . $image['filename']);
                $alt = htmlspecialchars($image['alt_text'] ?? '');
                $html .= '<img src="' . $src . '" alt="' . $alt . '"' . $classString . ' loading="lazy">';
            }
            break;

        case 'video':
            $video_url = htmlspecialchars($content['video_url'] ?? '');
            $poster = htmlspecialchars($content['poster_url'] ?? '');
            if (!empty($video_url)) {
                // Ein simples HTML5 Video. YouTube/Vimeo iframes können hier später ergänzt werden.
                $html .= '<div class="video-container"' . $classString . '>';
                $html .= '<video autoplay loop muted playsinline' . ($poster ? ' poster="' . $poster . '"' : '') . '>';
                $html .= '<source src="' . $video_url . '" type="video/mp4">';
                $html .= '</video></div>';
            }
            break;

        case 'spacer':
            $html .= '<div' . $classString . ' aria-hidden="true"></div>';
            break;

        // ==========================================
        // SMART BLOCKS (Komplexe Komponenten)
        // ==========================================
        case 'contactForm':
            // Wir binden dein fertiges Formular-Snippet ein. 
            // ob_start() fängt das HTML ab, anstatt es direkt auf den Bildschirm zu drucken.
            ob_start();
            $title = $content['title'] ?? '';
            $subTitle = $content['subtitle'] ?? '';
            include __DIR__ . '/../components/contact_form.php';
            $html .= ob_get_clean();
            break;

        case 'projectCard':
            // PHASE 4 PLATZHALTER: Hier rendern wir später eine Karte, 
            // die entweder per ID oder aus dem übergeordneten QueryLoop mit Daten gefüttert wird.
            $project_id = $content['project_id'] ?? null;
            $html .= '<a href="#" class="project-card placeholder"' . $classString . '>Project ' . htmlspecialchars($project_id) . ' Placeholder</a>';
            break;

        default:
            // Unbekannter Block (wird ignoriert, um Fehler zu vermeiden)
            break;
    }

    return $html;
}
