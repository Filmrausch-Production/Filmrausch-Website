<?php
// includes/renderer.php

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/schema.php';

/**
 * Löst einen einzelnen Platzhalter-Schlüssel (z. B. "title", "page.title" oder "project.title")
 * gegen den aktuellen Loop-Datensatz bzw. den globalen Seiten-Kontext auf.
 */
function resolveMagicToken(string $token, array $currentContext, array $pageContext, bool &$wasFound = false)
{
    $token    = trim($token);
    $wasFound = false;

    if ($token === '') {
        return null;
    }

    if (strpos($token, '.') !== false) {
        [$prefix, $field] = explode('.', $token, 2);
        if ($prefix === 'page' && array_key_exists($field, $pageContext)) {
            $wasFound = true;
            return $pageContext[$field];
        }
        if (array_key_exists($field, $currentContext)) {
            $wasFound = true;
            return $currentContext[$field];
        }
    }

    if (array_key_exists($token, $currentContext)) {
        $wasFound = true;
        return $currentContext[$token];
    }

    return null;
}

/**
 * Ersetzt alle {{...}}-Platzhalter in den Content-Feldern eines Blocks vor dem Rendern.
 * Schützt Rich-Text-HTML (wysiwyg) vor XSS und vermeidet doppeltes Escaping in normalen Feldern.
 */
function interpolateBlockContent(
    array $content,
    string $blockType,
    array $currentContext,
    array $pageContext,
    bool $isPreview = false
): array {
    $resolvedContent = $content;

    foreach ($resolvedContent as $key => $value) {
        // Verschachtelte Action-Router-Felder (z. B. URL oder PopUp-ID mit Magic Links im Query Loop) ebenfalls auflösen
        if ($key === 'action' && is_array($value)) {
            $resolvedContent[$key] = interpolateBlockContent($value, $blockType, $currentContext, $pageContext, $isPreview);
            continue;
        }

        if (!is_string($value) || strpos($value, '{{') === false) {
            continue;
        }

        $isHtmlField = ($blockType === 'text' && $key === 'html');
        $isIdField   = in_array($key, ['media_id', 'project_id'], true);

        $resolvedContent[$key] = preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/',
            function (array $matches) use ($currentContext, $pageContext, $isHtmlField, $isIdField, $key, $isPreview): string {
                $found    = false;
                $resolved = resolveMagicToken($matches[1], $currentContext, $pageContext, $found);

                if ($found) {
                    if ($resolved === null) {
                        return '';
                    }
                    $strVal = is_scalar($resolved)
                        ? (string)$resolved
                        : (json_encode($resolved, JSON_UNESCAPED_UNICODE) ?: '');

                    if ($isHtmlField) {
                        return nl2br(htmlspecialchars($strVal, ENT_QUOTES, 'UTF-8'));
                    }
                    return $strVal;
                }

                // Nicht aufgelöster Platzhalter: im Live-Frontend leer ausgeben, im Editor sichtbar markieren
                if ($isPreview) {
                    if ($isIdField) {
                        return '';
                    }
                    if ($key === 'url' || $key === 'video_url') {
                        return '#';
                    }
                    $badge = '[🔗 {{' . $matches[1] . '}}]';
                    return $isHtmlField ? htmlspecialchars($badge, ENT_QUOTES, 'UTF-8') : $badge;
                }

                return '';
            },
            $value
        );
    }

    return $resolvedContent;
}

/**
 * Bereinigt ein Array von CSS-Klassennamen sicher für die HTML-Ausgabe.
 */
function sanitizeBlockClasses(array $classesArray): array
{
    $safeClasses = [];
    foreach ($classesArray as $cls) {
        if (is_string($cls) && trim($cls) !== '') {
            $safeClasses[] = htmlspecialchars(trim($cls), ENT_QUOTES, 'UTF-8');
        }
    }
    return $safeClasses;
}

/**
 * Rendert das modulare Karussell (3D Coverflow oder Flacher Slider) inklusive
 * optionaler Überschrift, Dots und synchronisiertem Begleit-Datenfeld (Rechts / Links / Darunter).
 */
function renderCarouselComponent(
    array $carouselNode,
    array $slidesHtmlList,
    array $infoHtmlList = [],
    array $currentContext = [],
    array $pageContext = [],
    bool $isPreview = false
): string {
    $rawContent = (isset($carouselNode['content']) && is_array($carouselNode['content']))
        ? $carouselNode['content']
        : [];
    $content = interpolateBlockContent($rawContent, 'carousel', $currentContext, $pageContext, $isPreview);

    $safeClasses = sanitizeBlockClasses(
        (isset($carouselNode['classes']) && is_array($carouselNode['classes'])) ? $carouselNode['classes'] : []
    );

    // Default-Stil falls noch keine Stil-Klasse gespeichert war
    if (!in_array('carousel-3d', $safeClasses, true) && !in_array('carousel-flat', $safeClasses, true)) {
        $safeClasses[] = 'carousel-3d';
    }

    $infoPos = (string)($content['info_position'] ?? 'none');
    if (!in_array($infoPos, ['none', 'right', 'left', 'bottom'], true)) {
        $infoPos = 'none';
    }

    $title       = trim((string)($content['title'] ?? ''));
    $autoplay    = (!isset($content['autoplay']) || !empty($content['autoplay'])) ? '1' : '0';
    $intervalSec = (isset($content['interval']) && is_numeric($content['interval']) && (int)$content['interval'] > 0)
        ? (int)$content['interval']
        : 4;
    $showDots    = (!isset($content['show_dots']) || !empty($content['show_dots']));
    $mobileSheet = (!isset($content['mobile_sheet']) || !empty($content['mobile_sheet']));

    $hasInfo = ($infoPos !== 'none' && !empty($infoHtmlList));
    $effPos  = $hasInfo ? $infoPos : 'none';

    $widgetClasses = array_merge(
        ['cms-carousel-widget', 'pos-' . $effPos],
        $safeClasses
    );
    if ($hasInfo && $mobileSheet && in_array($effPos, ['right', 'left'], true)) {
        $widgetClasses[] = 'has-mobile-sheet';
    }

    $slideCount = count($slidesHtmlList);

    $out  = '<div class="' . implode(' ', $widgetClasses) . '"'
        . ' data-cms-carousel="1"'
        . ' data-autoplay="' . $autoplay . '"'
        . ' data-interval="' . ($intervalSec * 1000) . '"'
        . ' data-mobile-sheet="' . ($mobileSheet ? '1' : '0') . '">';

    // 1. Hauptspalte: Optionaler Titel + Karussell-Bühne + Punkte-Navigation
    $out .= '<div class="cms-carousel-main">';

    if ($title !== '') {
        $out .= '<h2 class="cms-carousel-title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>';
    }

    $out .= '<div class="cms-carousel-stage"><div class="cms-carousel-track">';
    foreach ($slidesHtmlList as $idx => $slideHtml) {
        $stateClass = 'hidden';
        if ($idx === 0) {
            $stateClass = 'active';
        } elseif ($idx === 1) {
            $stateClass = 'next';
        } elseif ($idx === $slideCount - 1 && $slideCount > 2) {
            $stateClass = 'prev';
        }

        $out .= '<div class="cms-carousel-slide ' . $stateClass . '" data-slide-index="' . $idx . '">'
            . $slideHtml
            . '</div>';
    }
    $out .= '</div></div>';

    if ($showDots && $slideCount > 1) {
        $out .= '<div class="cms-carousel-dots">';
        for ($i = 0; $i < $slideCount; $i++) {
            $out .= '<button type="button" class="dot' . ($i === 0 ? ' active' : '') . '" data-slide-dot="' . $i . '" aria-label="Eintrag ' . ($i + 1) . '"></button>';
        }
        $out .= '</div>';
    }

    $out .= '</div>'; // .cms-carousel-main

    // 2. Optionale synchronisierte Begleit-Info-Spalte (Rechts / Links / Darunter)
    if ($hasInfo) {
        $out .= '<div class="cms-carousel-info">';
        if ($mobileSheet && in_array($effPos, ['right', 'left'], true)) {
            $out .= '<button type="button" class="cms-mobile-info-close" aria-label="Details schließen">×</button>';
        }
        $out .= '<div class="cms-carousel-info-panels">';
        foreach ($infoHtmlList as $idx => $infoHtml) {
            $out .= '<div class="cms-carousel-info-panel' . ($idx === 0 ? ' active' : '') . '" data-info-index="' . $idx . '">'
                . $infoHtml
                . '</div>';
        }
        $out .= '</div></div>';
    }

    $out .= '</div>'; // .cms-carousel-widget
    return $out;
}
/**
 * Umschließt wiederholte Query-Loop-Elemente einmalig mit einem Layout-Container (z. B. Flex-Box oder Grid),
 * sodass sämtliche Styling-Optionen des Containers (Spalten, Richtung, Ausrichtung, Gap) auf die Liste wirken.
 */
function wrapInLayoutContainer(array $wrapperNode, string $innerHtml): string
{
    $wType        = $wrapperNode['type'] ?? 'flex_box';
    $wSafeClasses = sanitizeBlockClasses(
        (isset($wrapperNode['classes']) && is_array($wrapperNode['classes'])) ? $wrapperNode['classes'] : []
    );
    $wClassStr = !empty($wSafeClasses) ? ' class="' . implode(' ', $wSafeClasses) . '"' : '';

    switch ($wType) {
        case 'section':
            return '<section' . $wClassStr . '>' . $innerHtml . '</section>';
        case 'carousel':
            $carouselClasses = implode(' ', array_merge(['carousel-container'], $wSafeClasses));
            return '<div class="' . $carouselClasses . '"><div class="carousel-track">' . $innerHtml . '</div></div>';
        case 'flex_box':
        case 'grid':
        default:
            return '<div' . $wClassStr . '>' . $innerHtml . '</div>';
    }
}

/**
 * Hilfsfunktion zum Rendern eines kompletten Seiten-Block-Baums inkl. Seiten-Kontext.
 */
function renderPageTree(array $tree, array $pageContext = []): string
{
    $html = '';
    foreach ($tree as $node) {
        if (is_array($node)) {
            $html .= renderBlock($node, [], $pageContext);
        }
    }
    return $html;
}

/**
 * Rendert einen einzelnen Block und alle seine Unterelemente (rekursiv).
 *
 * @param array $node            Block-Daten aus dem JSON-Baum
 * @param array $current_context Aktueller Datensatz aus einem übergeordneten queryLoop
 * @param array $page_context    Globale Metadaten der aktuellen Seite (z. B. title, slug)
 * @param array $render_options  Optionale Flags (z. B. ['is_preview' => true] für den Editor)
 */
function renderBlock(array $node, array $current_context = [], array $page_context = [], array $render_options = []): string
{
    global $pdo;
    /** @var PDO|null $pdo */
    $pdoConn = (isset($pdo) && $pdo instanceof PDO) ? $pdo : null;

    // 1. Basis-Daten extrahieren
    $type         = $node['type'] ?? 'unknown';
    $classesArray = (isset($node['classes']) && is_array($node['classes'])) ? $node['classes'] : [];
    $rawContent   = (isset($node['content']) && is_array($node['content'])) ? $node['content'] : [];
    $children     = (isset($node['children']) && is_array($node['children'])) ? $node['children'] : [];
    $isPreview    = !empty($render_options['is_preview']);

    // Magic-Link-Platzhalter ({{...}}) für Nicht-QueryLoop-Blöcke vor dem Rendern interpolieren
    $content = ($type === 'queryLoop')
        ? $rawContent
        : interpolateBlockContent($rawContent, $type, $current_context, $page_context, $isPreview);

    // 2. CSS-Klassen sicher zusammenbauen (ohne Inline-Styles!)
    $safeClasses = sanitizeBlockClasses($classesArray);
    $classString = !empty($safeClasses) ? ' class="' . implode(' ', $safeClasses) . '"' : '';

    $html = '';

    // 3. Den Block-Typ verarbeiten
    switch ($type) {

        // ==========================================
        // CONTAINER (Layout-Blöcke)
        // ==========================================
        case 'section':
            $html .= '<section' . $classString . '>';
            foreach ($children as $child) {
                if (is_array($child)) {
                    $html .= renderBlock($child, $current_context, $page_context, $render_options);
                }
            }
            $html .= '</section>';
            break;

        case 'flex_box':
        case 'grid':
            $html .= '<div' . $classString . '>';
            foreach ($children as $child) {
                if (is_array($child)) {
                    $html .= renderBlock($child, $current_context, $page_context, $render_options);
                }
            }
            $html .= '</div>';
            break;

        case 'popup':
            $rawPopupId = trim((string)($content['popup_id'] ?? ''));
            $popupId    = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawPopupId);
            if ($popupId === '') {
                $popupId = 'popup_default';
            }
            $popupTitle  = trim((string)($content['title'] ?? ''));
            $dialogClass = implode(' ', array_merge(['cms-popup-dialog'], $safeClasses));

            $html .= '<div class="cms-popup-overlay" id="cms-popup-' . htmlspecialchars($popupId, ENT_QUOTES, 'UTF-8') . '" data-popup-id="' . htmlspecialchars($popupId, ENT_QUOTES, 'UTF-8') . '" aria-hidden="true" role="dialog" aria-modal="true">';
            $html .= '<div class="' . $dialogClass . '">';
            $html .= '<button type="button" class="cms-popup-close" data-popup-action="close" aria-label="PopUp schließen">✕</button>';
            if ($popupTitle !== '') {
                $html .= '<h3 class="cms-popup-title">' . htmlspecialchars($popupTitle, ENT_QUOTES, 'UTF-8') . '</h3>';
            }
            $html .= '<div class="cms-popup-body">';
            foreach ($children as $child) {
                if (is_array($child)) {
                    $html .= renderBlock($child, $current_context, $page_context, $render_options);
                }
            }
            $html .= '</div></div></div>';
            break;

        case 'carousel':
            $slidesList   = [];
            $infoList     = [];
            $infoChildren = (isset($node['infoChildren']) && is_array($node['infoChildren']))
                ? $node['infoChildren']
                : [];

            foreach ($children as $child) {
                if (is_array($child)) {
                    $renderedSlide = renderBlock($child, $current_context, $page_context, $render_options);
                    if ($renderedSlide !== '') {
                        $slidesList[] = $renderedSlide;
                    }
                }
            }

            if (!empty($infoChildren)) {
                if (count($infoChildren) === count($slidesList) && count($slidesList) > 1) {
                    foreach ($infoChildren as $infoChild) {
                        $infoList[] = is_array($infoChild)
                            ? renderBlock($infoChild, $current_context, $page_context, $render_options)
                            : '';
                    }
                } else {
                    $combinedInfo = '';
                    foreach ($infoChildren as $infoChild) {
                        if (is_array($infoChild)) {
                            $combinedInfo .= renderBlock($infoChild, $current_context, $page_context, $render_options);
                        }
                    }
                    if ($combinedInfo !== '') {
                        // Statischer Begleit-Block bleibt für alle Slides sichtbar
                        $countForFill = max(1, count($slidesList));
                        for ($i = 0; $i < $countForFill; $i++) {
                            $infoList[] = $combinedInfo;
                        }
                    }
                }
            }

            $html .= renderCarouselComponent($node, $slidesList, $infoList, $current_context, $page_context, $isPreview);
            break;

        case 'queryLoop':
            $queryConfig = (isset($rawContent['query_config']) && is_array($rawContent['query_config']))
                ? $rawContent['query_config']
                : [];
            $loopTable   = htmlspecialchars((string)($queryConfig['table'] ?? ''), ENT_QUOTES, 'UTF-8');
            $loopClasses = implode(' ', array_merge(['query-loop-wrapper'], $safeClasses));

            $html .= '<div class="' . $loopClasses . '"' . ($loopTable !== '' ? ' data-query-table="' . $loopTable . '"' : '') . '>';

            if (!empty($children) && $pdoConn !== null) {
                $rows               = executeQueryLoop($pdoConn, $queryConfig);
                $layoutWrapperTypes = ['flex_box', 'grid', 'section'];

                // Spezialfall 1: Karussell im Query Loop -> wiederholt sowohl Slide-Vorlage als auch Begleit-Datenfeld synchron!
                if (
                    count($children) === 1
                    && is_array($children[0])
                    && ($children[0]['type'] ?? '') === 'carousel'
                ) {
                    $carouselNode   = $children[0];
                    $slideTemplates = (isset($carouselNode['children']) && is_array($carouselNode['children']))
                        ? $carouselNode['children']
                        : [];
                    $infoTemplates  = (isset($carouselNode['infoChildren']) && is_array($carouselNode['infoChildren']))
                        ? $carouselNode['infoChildren']
                        : [];

                    $slidesList = [];
                    $infoList   = [];

                    foreach ($rows as $row) {
                        $slideItemHtml = '';
                        foreach ($slideTemplates as $sTpl) {
                            if (is_array($sTpl)) {
                                $slideItemHtml .= renderBlock($sTpl, $row, $page_context, $render_options);
                            }
                        }
                        $slidesList[] = $slideItemHtml;

                        if (!empty($infoTemplates)) {
                            $infoItemHtml = '';
                            foreach ($infoTemplates as $iTpl) {
                                if (is_array($iTpl)) {
                                    $infoItemHtml .= renderBlock($iTpl, $row, $page_context, $render_options);
                                }
                            }
                            $infoList[] = $infoItemHtml;
                        }
                    }

                    $html .= renderCarouselComponent($carouselNode, $slidesList, $infoList, [], $page_context, $isPreview);
                } elseif (
                    // Spezialfall 2: Grid, Flex-Box oder Section als Anordnungs-Container um alle Einträge
                    count($children) === 1
                    && is_array($children[0])
                    && in_array($children[0]['type'] ?? '', $layoutWrapperTypes, true)
                ) {
                    $wrapperNode   = $children[0];
                    $itemTemplates = (isset($wrapperNode['children']) && is_array($wrapperNode['children']))
                        ? $wrapperNode['children']
                        : [];
                    $repeatedHtml  = '';

                    foreach ($rows as $row) {
                        foreach ($itemTemplates as $tplChild) {
                            if (is_array($tplChild)) {
                                $repeatedHtml .= renderBlock($tplChild, $row, $page_context, $render_options);
                            }
                        }
                    }

                    $html .= wrapInLayoutContainer($wrapperNode, $repeatedHtml);
                } else {
                    foreach ($rows as $row) {
                        foreach ($children as $child) {
                            if (is_array($child)) {
                                $html .= renderBlock($child, $row, $page_context, $render_options);
                            }
                        }
                    }
                }
            }

            $html .= '</div>';
            break;

        // ==========================================
        // ATOME (Inhalts-Blöcke)
        // ==========================================
        case 'headline':
            $level = isset($content['level']) ? (int)$content['level'] : 2;
            if ($level < 1 || $level > 6) {
                $level = 2;
            }
            $text = htmlspecialchars((string)($content['text'] ?? ''), ENT_QUOTES, 'UTF-8');
            if ($text !== '') {
                $html .= '<h' . $level . $classString . '>' . $text . '</h' . $level . '>';
            }
            break;

        case 'text':
            $textHtml = (string)($content['html'] ?? '');
            if ($textHtml !== '') {
                // Falls der Text-Block direkt per Magic Link (z. B. {{description}}) ohne <p>-Tags befüllt wurde,
                // umschließen wir ihn sauber mit <p>, damit Zeilenhöhe & Typografie identisch zu Quill sind.
                $rawHtmlField = (string)($rawContent['html'] ?? '');
                if ($rawHtmlField !== '' && strpos($rawHtmlField, '<') === false) {
                    $textHtml = '<p>' . $textHtml . '</p>';
                }
                $html .= '<div' . $classString . '>' . $textHtml . '</div>';
            }
            break;

        case 'button':
            $rawBtnText = trim((string)($content['text'] ?? ''));
            $text       = htmlspecialchars($rawBtnText !== '' ? $rawBtnText : 'Klicken', ENT_QUOTES, 'UTF-8');
            $btnClasses = !empty($safeClasses) ? $safeClasses : ['btn'];

            $action = (isset($content['action']) && is_array($content['action'])) ? $content['action'] : null;

            if ($action !== null) {
                $mode = (string)($action['mode'] ?? 'internal');

                if ($mode === 'popup_open') {
                    $popupTarget = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($action['popupId'] ?? ''));
                    $clsAttr     = ' class="' . implode(' ', $btnClasses) . '"';
                    $html       .= '<a href="#" role="button" data-popup-open="' . htmlspecialchars($popupTarget, ENT_QUOTES, 'UTF-8') . '"' . $clsAttr . '>' . $text . '</a>';
                    break;
                }

                if ($mode === 'popup_close') {
                    $popupTarget = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($action['popupId'] ?? ''));
                    $targetAttr  = $popupTarget !== ''
                        ? ' data-popup-target="' . htmlspecialchars($popupTarget, ENT_QUOTES, 'UTF-8') . '"'
                        : '';
                    $clsAttr = ' class="' . implode(' ', $btnClasses) . '"';
                    $html   .= '<a href="#" role="button" data-popup-action="close"' . $targetAttr . $clsAttr . '>' . $text . '</a>';
                    break;
                }

                if ($mode === 'internal') {
                    $pageUrl = trim((string)($action['pageUrl'] ?? '/index.php'));
                    $anchor  = trim((string)($action['anchor'] ?? ''));
                    if ($anchor !== '' && $anchor[0] !== '#') {
                        $anchor = '#' . $anchor;
                    }
                    $finalHref   = htmlspecialchars(($pageUrl !== '' ? $pageUrl : '#') . $anchor, ENT_QUOTES, 'UTF-8');
                    $newTab      = !empty($action['newTab']);
                    $useAperture = !$newTab && !empty($action['useAperture']) && $anchor === '';

                    if ($useAperture && !in_array('trigger-aperture', $btnClasses, true)) {
                        $btnClasses[] = 'trigger-aperture';
                    }
                    $clsAttr    = ' class="' . implode(' ', $btnClasses) . '"';
                    $targetAttr = $newTab ? ' target="_blank" rel="noopener noreferrer"' : '';
                    $html      .= '<a href="' . $finalHref . '"' . $clsAttr . $targetAttr . '>' . $text . '</a>';
                    break;
                }

                // mode === 'external'
                $extUrl     = trim((string)($action['url'] ?? '#'));
                $finalHref  = htmlspecialchars($extUrl !== '' ? $extUrl : '#', ENT_QUOTES, 'UTF-8');
                $targetAttr = !empty($action['newTab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
                $clsAttr    = ' class="' . implode(' ', $btnClasses) . '"';
                $html      .= '<a href="' . $finalHref . '"' . $clsAttr . $targetAttr . '>' . $text . '</a>';
                break;
            }

            // Abwärtskompatibilität für bestehende Buttons ohne action-Objekt
            $url     = htmlspecialchars((string)($content['url'] ?? '#'), ENT_QUOTES, 'UTF-8');
            $target  = !empty($content['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
            $clsAttr = ' class="' . implode(' ', $btnClasses) . '"';
            $html   .= '<a href="' . ($url !== '' ? $url : '#') . '"' . $clsAttr . $target . '>' . $text . '</a>';
            break;

        case 'image':
            $media_id = $content['media_id'] ?? null;
            $image    = get_media($pdoConn, $media_id);
            if ($image) {
                $src   = htmlspecialchars('/uploads/media/' . $image['filename'], ENT_QUOTES, 'UTF-8');
                $alt   = htmlspecialchars((string)($image['alt_text'] ?? ''), ENT_QUOTES, 'UTF-8');
                $html .= '<img src="' . $src . '" alt="' . $alt . '"' . $classString . ' loading="lazy">';
            } elseif ($isPreview && isset($rawContent['media_id']) && is_string($rawContent['media_id']) && strpos($rawContent['media_id'], '{{') !== false) {
                $html .= '<div style="padding: 22px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">🖼️ Dynamisches Bild: <code>' . htmlspecialchars($rawContent['media_id'], ENT_QUOTES, 'UTF-8') . '</code></div>';
            }
            break;

        case 'video':
            $video_url = htmlspecialchars((string)($content['video_url'] ?? ''), ENT_QUOTES, 'UTF-8');
            $poster    = htmlspecialchars((string)($content['poster_url'] ?? ''), ENT_QUOTES, 'UTF-8');
            if ($video_url !== '' && $video_url !== '#') {
                $videoClasses = implode(' ', array_merge(['video-container'], $safeClasses));
                $html .= '<div class="' . $videoClasses . '">';
                $html .= '<video autoplay loop muted playsinline' . ($poster !== '' ? ' poster="' . $poster . '"' : '') . '>';
                $html .= '<source src="' . $video_url . '" type="video/mp4">';
                $html .= '</video></div>';
            } elseif ($isPreview && isset($rawContent['video_url']) && is_string($rawContent['video_url']) && strpos($rawContent['video_url'], '{{') !== false) {
                $html .= '<div style="padding: 22px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">🎞️ Dynamisches Video: <code>' . htmlspecialchars($rawContent['video_url'], ENT_QUOTES, 'UTF-8') . '</code></div>';
            }
            break;

        case 'spacer':
            $html .= '<div' . $classString . ' aria-hidden="true"></div>';
            break;

        // ==========================================
        // SMART BLOCKS (Komplexe Komponenten)
        // ==========================================
        case 'contactForm':
            ob_start();
            $title    = $content['title'] ?? '';
            $subTitle = $content['subtitle'] ?? '';
            include __DIR__ . '/components/contact_form.php';
            $html .= ob_get_clean();
            break;

        case 'projectCard':
            $projectRow = null;
            $projectId  = $content['project_id'] ?? null;

            if ($projectId !== null && $projectId !== '' && is_numeric($projectId) && (int)$projectId > 0) {
                if (!empty($current_context['id']) && (int)$current_context['id'] === (int)$projectId && isset($current_context['title'])) {
                    $projectRow = $current_context;
                } elseif ($pdoConn !== null) {
                    $stmt = $pdoConn->prepare('SELECT * FROM `projects` WHERE `id` = ? LIMIT 1');
                    $stmt->execute([(int)$projectId]);
                    $projectRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
                }
            } elseif (empty($rawContent['project_id']) && !empty($current_context) && isset($current_context['title'])) {
                // Automatische Kontext-Übernahme, wenn eine Projekt-Karte in einem projects-QueryLoop liegt
                $projectRow = $current_context;
            }

            if ($projectRow) {
                ob_start();
                $project_title      = (string)($projectRow['title'] ?? '');
                $project_desc       = (string)($projectRow['description'] ?? '');
                $poster_image_id    = $projectRow['poster_image_id'] ?? null;
                $cover_image_id     = $projectRow['cover_image_id'] ?? null;
                $image_url          = $poster_image_id ?: $cover_image_id;
                $release_year       = $projectRow['release_year'] ?? null;
                $duration           = $projectRow['duration'] ?? null;
                $category           = $projectRow['category'] ?? null;
                $gallery_json       = $projectRow['gallery_json'] ?? null;
                $project_link       = !empty($projectRow['slug'])
                    ? '/screening-room.php?project=' . rawurlencode((string)$projectRow['slug'])
                    : '#';
                $extra_card_classes = implode(' ', $safeClasses);
                include __DIR__ . '/components/project_card.php';
                $html .= ob_get_clean();
            } elseif ($isPreview) {
                $html .= '<div style="padding: 22px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">🎬 Projekt-Karte (Projekt-ID angeben oder in Query Loop ziehen)</div>';
            }
            break;

        case 'projectCredits':
            $creditsData = null;
            $rawSource   = trim((string)($rawContent['credits_source'] ?? ''));
            $projectId   = $content['project_id'] ?? null;

            if ($rawSource !== '') {
                $creditsData = $content['credits_source'] ?? '';
            } elseif ($projectId !== null && $projectId !== '' && is_numeric($projectId) && (int)$projectId > 0) {
                if (!empty($current_context['id']) && (int)$current_context['id'] === (int)$projectId && array_key_exists('credits', $current_context)) {
                    $creditsData = $current_context['credits'];
                } elseif ($pdoConn !== null) {
                    $stmt = $pdoConn->prepare('SELECT `credits` FROM `projects` WHERE `id` = ? LIMIT 1');
                    $stmt->execute([(int)$projectId]);
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    $creditsData = $row['credits'] ?? null;
                }
            } elseif (array_key_exists('credits', $current_context)) {
                // Automatische Übernahme aus dem aktuellen Query-Loop-Datensatz
                $creditsData = $current_context['credits'];
            }

            $renderedCredits = '';
            if ($creditsData !== null && $creditsData !== '') {
                ob_start();
                $credits_data          = $creditsData;
                $extra_credits_classes = implode(' ', $safeClasses);
                include __DIR__ . '/components/project_credits.php';
                $renderedCredits = ob_get_clean();
            }

            if ($renderedCredits !== '') {
                $html .= $renderedCredits;
            } elseif ($isPreview) {
                $html .= '<div style="padding: 16px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.85rem;">🎬 Projekt-Credits (im Query Loop automatisch oder Projekt-ID wählen)</div>';
            }
            break;

        default:
            // Unbekannter Block (wird ignoriert, um Fehler zu vermeiden)
            break;
    }

    return $html;
}
