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
        $isIdField   = in_array($key, ['media_id', 'project_id', 'cover_media_id', 'bg_media_id'], true);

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
                    $badge = '[{{' . $matches[1] . '}}]';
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
 * Erkennt YouTube-, Vimeo- und direkte MP4/WebM-Video-URLs für den einheitlichen Filmrausch-Kino-Player.
 */
function parseVideoProvider(string $url): array
{
    $url = trim($url);
    if ($url === '' || $url === '#') {
        return ['provider' => 'none', 'id' => '', 'hash' => '', 'src' => ''];
    }

    // YouTube (watch?v=, youtu.be/, embed/, shorts/)
    if (preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|shorts/)|youtu\.be/)([a-zA-Z0-9_-]{11})~i', $url, $m)) {
        return ['provider' => 'youtube', 'id' => $m[1], 'hash' => '', 'src' => $url];
    }

    // Vimeo (vimeo.com/123456789 oder vimeo.com/123456789/hash oder player.vimeo.com/video/123456789)
    if (preg_match('~vimeo\.com/(?:video/|channels/[^/]+/|groups/[^/]+/videos/)?(\d+)(?:/([a-zA-Z0-9]+))?~i', $url, $m)) {
        $hash = $m[2] ?? '';
        if ($hash === '' && preg_match('~[?&]h=([a-zA-Z0-9]+)~', $url, $hm)) {
            $hash = $hm[1];
        }
        return ['provider' => 'vimeo', 'id' => $m[1], 'hash' => $hash, 'src' => $url];
    }

    // Direkte Video-Datei (MP4 / WebM / MOV / OGG)
    $cleanSrc = sanitize_url($url, '');
    if ($cleanSrc === '') {
        return ['provider' => 'none', 'id' => '', 'hash' => '', 'src' => ''];
    }
    return ['provider' => 'mp4', 'id' => '', 'hash' => '', 'src' => $cleanSrc];
}

/**
 * Injiziert ein data-*-Attribut sauber in das erste HTML-Tag eines gerenderten Blocks,
 * ohne einen zusätzlichen Wrapper-<div> zu erzeugen (schützt CSS Grid & Flex-Box Layouts).
 */
function injectDataAttributeOnFirstTag(string $html, string $attrName, string $attrValue): string
{
    if (trim($html) === '') {
        return $html;
    }
    $safeAttr = htmlspecialchars($attrValue, ENT_QUOTES, 'UTF-8');
    return (string)preg_replace('/^(\s*<[a-zA-Z][a-zA-Z0-9_-]*)/', '$1 ' . $attrName . '="' . $safeAttr . '"', $html, 1);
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
    bool $isPreview = false,
    array $slideFilterVals = []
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

        $slideFilterAttr = isset($slideFilterVals[$idx])
            ? ' data-filter-val="' . htmlspecialchars((string)$slideFilterVals[$idx], ENT_QUOTES, 'UTF-8') . '"'
            : '';
        $out .= '<div class="cms-carousel-slide ' . $stateClass . '" data-slide-index="' . $idx . '"' . $slideFilterAttr . '>'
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

    // Verknüpfte Presets (Synced Instances): lädt automatisch den aktuellsten Stand aus der Tabelle `presets`
    if (!empty($node['presetId']) && is_numeric($node['presetId']) && $pdoConn !== null && empty($render_options['_inside_preset_resolve'])) {
        static $presetCache = [];
        $pid = (int)$node['presetId'];
        if (!array_key_exists($pid, $presetCache)) {
            try {
                $pStmt = $pdoConn->prepare('SELECT tree_json FROM presets WHERE id = ? LIMIT 1');
                $pStmt->execute([$pid]);
                $rawPreset = $pStmt->fetchColumn();
                $decoded   = is_string($rawPreset) ? json_decode($rawPreset, true) : null;
                $presetCache[$pid] = is_array($decoded) ? $decoded : null;
            } catch (Throwable $e) {
                $presetCache[$pid] = null;
            }
        }
        if (is_array($presetCache[$pid])) {
            $resolvedNode = $presetCache[$pid];
            unset($resolvedNode['presetId'], $resolvedNode['presetName']);
            $childOpts = $render_options;
            $childOpts['_inside_preset_resolve'] = true;
            return renderBlock($resolvedNode, $current_context, $page_context, $childOpts);
        }
    }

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
            $secClasses   = $safeClasses;
            $secStyle     = '';
            $bgUrl        = '';
            $bgMediaId    = $content['bg_media_id'] ?? null;
            $rawBgVidUrl  = trim((string)($content['bg_video_url'] ?? ''));
            $bgVideoInfo  = $rawBgVidUrl !== '' ? parseVideoProvider($rawBgVidUrl) : ['provider' => 'none', 'id' => '', 'hash' => '', 'src' => ''];
            $bgVideoSound = !empty($content['bg_video_sound']) ? '1' : '0';

            if (!empty($bgMediaId) && is_numeric($bgMediaId) && $pdoConn !== null) {
                $bgMedia = get_media($pdoConn, (int)$bgMediaId);
                if ($bgMedia && !empty($bgMedia['filename'])) {
                    $bgUrl = '/uploads/media/' . $bgMedia['filename'];
                }
            }
            if ($bgUrl === '' && $bgVideoInfo['provider'] === 'youtube' && $bgVideoInfo['id'] !== '') {
                $bgUrl = 'https://i.ytimg.com/vi/' . $bgVideoInfo['id'] . '/hqdefault.jpg';
            }

            $hasBgMedia = ($bgUrl !== '' || $bgVideoInfo['provider'] !== 'none');
            if ($hasBgMedia) {
                $secClasses[] = 'has-bg-media';
                if ($bgUrl !== '') {
                    $secClasses[] = 'has-bg-image';
                    $secStyle     = ' style="--section-bg-img: url(\'' . htmlspecialchars($bgUrl, ENT_QUOTES, 'UTF-8') . '\');"';
                }
                if ($bgVideoInfo['provider'] !== 'none') {
                    $secClasses[] = 'has-bg-video';
                }
                $bgOverlay = trim((string)($content['bg_overlay'] ?? ''));
                if (in_array($bgOverlay, ['overlay-soft', 'overlay-medium', 'overlay-dark'], true)) {
                    $secClasses[] = $bgOverlay;
                }
            }

            $secClassAttr = !empty($secClasses) ? ' class="' . implode(' ', $secClasses) . '"' : '';
            $rawAnchorId  = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)($content['anchor_id'] ?? '')));
            $secIdAttr    = $rawAnchorId !== '' ? ' id="' . htmlspecialchars($rawAnchorId, ENT_QUOTES, 'UTF-8') . '"' : '';
            $secPrimAttr  = !empty($content['is_primary_section']) ? ' data-primary-section="1"' : '';
            $html .= '<section' . $secIdAttr . $secClassAttr . $secStyle . $secPrimAttr . '>';
            if ($bgVideoInfo['provider'] !== 'none' && !$isPreview) {
                $html .= '<div class="section-bg-video-layer"'
                    . ' data-fr-video="1"'
                    . ' data-provider="' . htmlspecialchars($bgVideoInfo['provider'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-video-id="' . htmlspecialchars($bgVideoInfo['id'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-video-hash="' . htmlspecialchars($bgVideoInfo['hash'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-video-src="' . htmlspecialchars($bgVideoInfo['src'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-mode="background"'
                    . ' data-show-sound="' . $bgVideoSound . '">'
                    . '<div class="fr-vp-media"></div>';
                if ($bgVideoSound === '1') {
                    $html .= '<button type="button" class="fr-vp-bg-sound-btn">'
                        . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path></svg>'
                        . '<span>[ Sound An ]</span>'
                        . '</button>';
                }
                $html .= '</div>';
            }
            if (!empty($content['bg_intro_mask']) && !$isPreview) {
                $html .= '<div class="logo-mask" id="intro-mask"></div>';
            }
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

            // Modul-Wartungsmodus für Projekte (z. B. während Tabellen-Wartung)
            if (
                ($queryConfig['table'] ?? '') === 'projects'
                && !$isPreview
                && empty($GLOBALS['fr_snapshot_render_mode'])
                && function_exists('frIsScopeInMaintenance')
                && frIsScopeInMaintenance('projects')
                && !frHasMaintenanceBypassAccess()
            ) {
                $html .= '<div style="padding: 36px 24px; text-align: center; border: 1px solid rgba(223, 202, 155, 0.28); background: rgba(255,255,255,0.025); border-radius: 8px; max-width: 560px; margin: 16px auto;">'
                    . '<strong style="color: var(--gold); display: block; margin-bottom: 8px; font-size: 1.05rem;">Portfolio wird gerade aktualisiert</strong>'
                    . '<p style="opacity: 0.8; font-size: 0.92rem; margin: 0;">Unsere Filmprojekte werden momentan gewartet und sind in wenigen Minuten wieder verfügbar.</p>'
                    . '</div></div>';
                break;
            }

            if (!empty($children) && $pdoConn !== null) {
                $rows               = executeQueryLoop($pdoConn, $queryConfig);
                $layoutWrapperTypes = ['flex_box', 'grid', 'section'];

                // PopUp-Vorlagen aus dem Loop separieren, damit sie niemals leere Grid-Zellen oder Karussell-Slides erzeugen
                $visualChildren = [];
                $popupTemplates = [];
                foreach ($children as $ch) {
                    if (!is_array($ch)) {
                        continue;
                    }
                    if (($ch['type'] ?? '') === 'popup') {
                        $popupTemplates[] = $ch;
                    } else {
                        $visualChildren[] = $ch;
                    }
                }

                // Optionale interaktive Besucher-Filter-Leiste (funktioniert für Grid, Flex-Box UND Karussell!)
                $showFilterBar = !empty($rawContent['show_filter_bar']);
                $rawFilterCol  = (string)($rawContent['filter_column'] ?? 'category');
                $filterCol     = in_array($rawFilterCol, ['category', 'release_year'], true)
                    ? $rawFilterCol
                    : 'category';
                $allLabel      = trim((string)($rawContent['filter_all_label'] ?? ''));
                if ($allLabel === '') {
                    $allLabel = 'Alle';
                }

                $filterCounts = [];
                if ($showFilterBar) {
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
                }

                $isFilterActive = ($showFilterBar && !empty($rows));
                if ($isFilterActive) {
                    $html .= '<div class="cms-filter-bar" data-cms-filter-bar="1" role="group" aria-label="Inhalte filtern">';
                    $html .= '<button type="button" class="cms-filter-pill active" data-filter-target="*" aria-pressed="true">'
                        . htmlspecialchars($allLabel, ENT_QUOTES, 'UTF-8')
                        . ' <span class="cms-filter-count">' . count($rows) . '</span></button>';
                    foreach ($filterCounts as $catLabel => $catCount) {
                        $safeCat = htmlspecialchars((string)$catLabel, ENT_QUOTES, 'UTF-8');
                        $html .= '<button type="button" class="cms-filter-pill" data-filter-target="' . $safeCat . '" aria-pressed="false">'
                            . $safeCat
                            . ' <span class="cms-filter-count">' . (int)$catCount . '</span></button>';
                    }
                    $html .= '</div>';
                }

                // Spezialfall 1: Karussell im Query Loop -> wiederholt Slide-Vorlage & Begleit-Datenfeld synchron
                if (
                    count($visualChildren) === 1
                    && ($visualChildren[0]['type'] ?? '') === 'carousel'
                ) {
                    $carouselNode   = $visualChildren[0];
                    $slideTemplates = [];
                    foreach ((isset($carouselNode['children']) && is_array($carouselNode['children'])) ? $carouselNode['children'] : [] as $sCh) {
                        if (!is_array($sCh)) {
                            continue;
                        }
                        if (($sCh['type'] ?? '') === 'popup') {
                            $popupTemplates[] = $sCh;
                        } else {
                            $slideTemplates[] = $sCh;
                        }
                    }
                    $infoTemplates = (isset($carouselNode['infoChildren']) && is_array($carouselNode['infoChildren']))
                        ? $carouselNode['infoChildren']
                        : [];

                    $slidesList      = [];
                    $infoList        = [];
                    $slideFilterVals = [];

                    foreach ($rows as $row) {
                        $slideItemHtml = '';
                        foreach ($slideTemplates as $sTpl) {
                            $slideItemHtml .= renderBlock($sTpl, $row, $page_context, $render_options);
                        }
                        $slidesList[] = $slideItemHtml;
                        if ($isFilterActive) {
                            $slideFilterVals[] = trim((string)($row[$filterCol] ?? ''));
                        }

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

                    $html .= renderCarouselComponent($carouselNode, $slidesList, $infoList, [], $page_context, $isPreview, $slideFilterVals);
                } else {
                    if (
                        // Spezialfall 2: Grid, Flex-Box oder Section als Anordnungs-Container um alle Einträge
                        count($visualChildren) === 1
                        && in_array($visualChildren[0]['type'] ?? '', $layoutWrapperTypes, true)
                    ) {
                        $wrapperNode   = $visualChildren[0];
                        $itemTemplates = [];
                        foreach ((isset($wrapperNode['children']) && is_array($wrapperNode['children'])) ? $wrapperNode['children'] : [] as $wCh) {
                            if (!is_array($wCh)) {
                                continue;
                            }
                            if (($wCh['type'] ?? '') === 'popup') {
                                $popupTemplates[] = $wCh;
                            } else {
                                $itemTemplates[] = $wCh;
                            }
                        }
                        $repeatedHtml = '';

                        foreach ($rows as $row) {
                            $rowFilterVal = $isFilterActive ? trim((string)($row[$filterCol] ?? '')) : '';
                            foreach ($itemTemplates as $tplChild) {
                                $renderedItem = renderBlock($tplChild, $row, $page_context, $render_options);
                                if ($isFilterActive) {
                                    $renderedItem = injectDataAttributeOnFirstTag($renderedItem, 'data-filter-val', $rowFilterVal);
                                }
                                $repeatedHtml .= $renderedItem;
                            }
                        }

                        $html .= wrapInLayoutContainer($wrapperNode, $repeatedHtml);
                    } else {
                        foreach ($rows as $row) {
                            $rowFilterVal = $isFilterActive ? trim((string)($row[$filterCol] ?? '')) : '';
                            foreach ($visualChildren as $child) {
                                $renderedItem = renderBlock($child, $row, $page_context, $render_options);
                                if ($isFilterActive) {
                                    $renderedItem = injectDataAttributeOnFirstTag($renderedItem, 'data-filter-val', $rowFilterVal);
                                }
                                $html .= $renderedItem;
                            }
                        }
                    }
                }

                // Alle gesammelten PopUp-Vorlagen sauber pro Datensatz (mit aufgelöster ID wie projekt-5) nach dem Layout rendern
                if (!empty($popupTemplates)) {
                    foreach ($rows as $row) {
                        foreach ($popupTemplates as $pTpl) {
                            $html .= renderBlock($pTpl, $row, $page_context, $render_options);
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
            $level = 1;
            if (isset($content['level']) && is_numeric($content['level'])) {
                $level = (int)$content['level'];
            } elseif (!empty($content['tag']) && preg_match('/^h([1-6])$/i', trim((string)$content['tag']), $tm)) {
                $level = (int)$tm[1];
            }
            if ($level < 1 || $level > 6) {
                $level = 1;
            }
            $text = htmlspecialchars((string)($content['text'] ?? ''), ENT_QUOTES, 'UTF-8');
            if ($text !== '') {
                $html .= '<h' . $level . $classString . '>' . $text . '</h' . $level . '>';
            }
            break;

        case 'text':
            $textHtml = sanitize_rich_text_html((string)($content['html'] ?? ''));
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
                $rawMode = (string)($action['mode'] ?? $action['type'] ?? 'internal');
                $modeMap = ['open_popup' => 'popup_open', 'close_popup' => 'popup_close', 'page' => 'internal', 'url' => 'external'];
                $mode    = $modeMap[$rawMode] ?? $rawMode;

                if ($mode === 'popup_open') {
                    $popupTarget = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($action['popupId'] ?? $action['popup_id'] ?? ''));
                    $clsAttr     = ' class="' . implode(' ', $btnClasses) . '"';
                    $html       .= '<a href="#" role="button" data-popup-open="' . htmlspecialchars($popupTarget, ENT_QUOTES, 'UTF-8') . '"' . $clsAttr . '>' . $text . '</a>';
                    break;
                }

                if ($mode === 'popup_close') {
                    $popupTarget = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($action['popupId'] ?? $action['popup_id'] ?? ''));
                    $targetAttr  = $popupTarget !== ''
                        ? ' data-popup-target="' . htmlspecialchars($popupTarget, ENT_QUOTES, 'UTF-8') . '"'
                        : '';
                    $clsAttr = ' class="' . implode(' ', $btnClasses) . '"';
                    $html   .= '<a href="#" role="button" data-popup-action="close"' . $targetAttr . $clsAttr . '>' . $text . '</a>';
                    break;
                }

                if ($mode === 'internal') {
                    $pageUrl = trim((string)($action['pageUrl'] ?? $action['url'] ?? '/'));
                    $anchor  = trim((string)($action['anchor'] ?? ''));
                    if ($anchor !== '' && $anchor[0] !== '#') {
                        $anchor = '#' . $anchor;
                    }
                    $safeHref    = sanitize_url(($pageUrl !== '' ? $pageUrl : '#') . $anchor, '#');
                    $finalHref   = htmlspecialchars($safeHref, ENT_QUOTES, 'UTF-8');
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
                $extUrl     = sanitize_url((string)($action['url'] ?? '#'), '#');
                $finalHref  = htmlspecialchars($extUrl, ENT_QUOTES, 'UTF-8');
                $targetAttr = !empty($action['newTab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
                $clsAttr    = ' class="' . implode(' ', $btnClasses) . '"';
                $html      .= '<a href="' . $finalHref . '"' . $clsAttr . $targetAttr . '>' . $text . '</a>';
                break;
            }

            // Abwärtskompatibilität für bestehende Buttons ohne action-Objekt
            $url     = htmlspecialchars(sanitize_url((string)($content['url'] ?? '#'), '#'), ENT_QUOTES, 'UTF-8');
            $target  = !empty($content['new_tab']) ? ' target="_blank" rel="noopener noreferrer"' : '';
            $clsAttr = ' class="' . implode(' ', $btnClasses) . '"';
            $html   .= '<a href="' . $url . '"' . $clsAttr . $target . '>' . $text . '</a>';
            break;

        case 'image':
            $media_id = $content['media_id'] ?? null;
            $image    = get_media($pdoConn, $media_id);
            if ($image) {
                $src          = htmlspecialchars('/uploads/media/' . $image['filename'], ENT_QUOTES, 'UTF-8');
                $alt          = htmlspecialchars((string)($image['alt_text'] ?? ''), ENT_QUOTES, 'UTF-8');
                $backdropTone = trim((string)($content['backdrop_tone'] ?? ''));
                $toneRgbMap   = [
                    'dark'  => '5, 8, 12',
                    'navy'  => '10, 17, 24',
                    'gray'  => '195, 202, 210',
                    'light' => '255, 255, 255',
                ];

                if ($backdropTone !== '' && isset($toneRgbMap[$backdropTone])) {
                    $rawOpacity = isset($content['backdrop_opacity']) && $content['backdrop_opacity'] !== ''
                        ? (int)$content['backdrop_opacity']
                        : 60;
                    $clampedOpacity = max(0, min(100, $rawOpacity));
                    $alpha          = number_format($clampedOpacity / 100, 2, '.', '');
                    $rgba           = 'rgba(' . $toneRgbMap[$backdropTone] . ', ' . $alpha . ')';
                    $backdropEdge   = ((string)($content['backdrop_edge'] ?? 'hard') === 'fade') ? 'fade' : 'hard';
                    $backdropBlur   = !empty($content['backdrop_blur']);

                    $wrapClasses = array_merge(['cms-img-backdrop', 'is-edge-' . $backdropEdge], $safeClasses);
                    if ($backdropBlur) {
                        $wrapClasses[] = 'has-backdrop-blur';
                    }
                    $html .= '<div class="' . implode(' ', $wrapClasses) . '" style="--img-backdrop-bg: ' . $rgba . ';">'
                        . '<img src="' . $src . '" alt="' . $alt . '" loading="lazy">'
                        . '</div>';
                } else {
                    $html .= '<img src="' . $src . '" alt="' . $alt . '"' . $classString . ' loading="lazy">';
                }
            } elseif ($isPreview && isset($rawContent['media_id']) && is_string($rawContent['media_id']) && strpos($rawContent['media_id'], '{{') !== false) {
                $html .= '<div style="padding: 22px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">Dynamisches Bild: <code>' . htmlspecialchars($rawContent['media_id'], ENT_QUOTES, 'UTF-8') . '</code></div>';
            }
            break;

        case 'video':
            $rawVideoUrl  = trim((string)($content['video_url'] ?? ''));
            $videoInfo    = parseVideoProvider($rawVideoUrl);
            $videoMode    = ((string)($content['mode'] ?? 'player') === 'background') ? 'background' : 'player';
            $showSoundBtn = !empty($content['show_sound_btn']) ? '1' : '0';
            $openInCinema = ($videoMode === 'player' && !empty($content['open_in_cinema'])) ? '1' : '0';
            $videoTitle   = trim((string)($content['title'] ?? ''));

            // Cover-Bild auflösen: 1. cover_media_id (Mediathek) -> 2. legacy poster_url -> 3. Auto-YouTube-Thumbnail
            $coverUrl = '';
            $coverId  = $content['cover_media_id'] ?? null;
            if (!empty($coverId) && is_numeric($coverId) && $pdoConn !== null) {
                $coverMedia = get_media($pdoConn, (int)$coverId);
                if ($coverMedia && !empty($coverMedia['filename'])) {
                    $coverUrl = '/uploads/media/' . $coverMedia['filename'];
                }
            } elseif (!empty($content['poster_url'])) {
                $coverUrl = trim((string)$content['poster_url']);
            }
            if ($coverUrl === '' && $videoInfo['provider'] === 'youtube' && $videoInfo['id'] !== '') {
                $coverUrl = 'https://i.ytimg.com/vi/' . $videoInfo['id'] . '/hqdefault.jpg';
            }

            if ($videoInfo['provider'] !== 'none') {
                $vpClasses = array_merge(['fr-video-player', 'is-' . $videoMode], $safeClasses);
                if ($openInCinema === '1') {
                    $vpClasses[] = 'is-cinema-trigger';
                }
                $posterBg  = $coverUrl !== ''
                    ? ' style="background-image: url(\'' . htmlspecialchars($coverUrl, ENT_QUOTES, 'UTF-8') . '\');"'
                    : '';
                $providerLabel = strtoupper($videoInfo['provider']);

                $html .= '<div class="' . implode(' ', $vpClasses) . '"'
                    . ' data-fr-video="1"'
                    . ' data-provider="' . htmlspecialchars($videoInfo['provider'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-video-id="' . htmlspecialchars($videoInfo['id'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-video-hash="' . htmlspecialchars($videoInfo['hash'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-video-src="' . htmlspecialchars($videoInfo['src'], ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-video-title="' . htmlspecialchars($videoTitle, ENT_QUOTES, 'UTF-8') . '"'
                    . ' data-mode="' . $videoMode . '"'
                    . ' data-show-sound="' . $showSoundBtn . '"'
                    . ' data-cinema-popup="' . $openInCinema . '"'
                    . ' tabindex="0">';

                $html .= '<div class="fr-vp-media"></div>';
                $html .= '<div class="fr-vp-clicklayer" aria-hidden="true"></div>';

                // Poster-Overlay (Klick-to-Play im Player-Modus, oder Vorschau im Editor)
                $html .= '<div class="fr-vp-poster"' . $posterBg . '>';
                $html .= '<div class="fr-vp-poster-scrim"></div>';
                if ($videoMode === 'player' || $isPreview) {
                    $playAria = $openInCinema === '1' ? 'Video im Cinema-Popup abspielen' : 'Video abspielen';
                    $html .= '<button type="button" class="fr-vp-big-play" aria-label="' . $playAria . '">'
                        . '<svg viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"></polygon></svg>'
                        . '</button>';
                }
                if ($videoTitle !== '') {
                    $html .= '<div class="fr-vp-title">' . htmlspecialchars($videoTitle, ENT_QUOTES, 'UTF-8') . '</div>';
                }
                if ($isPreview) {
                    $modeBadge = $videoMode === 'background'
                        ? 'HINTERGRUND-LOOP'
                        : ($openInCinema === '1' ? 'CINEMA-POPUP' : 'KINO-PLAYER');
                    $html .= '<div class="fr-vp-preview-badge">' . $providerLabel . ' · ' . $modeBadge . '</div>';
                }
                $html .= '</div>';

                // Eigene einheitliche Filmrausch-Steuerleiste (identisch für MP4, YouTube & Vimeo!)
                if ($videoMode === 'player') {
                    $html .= '<div class="fr-vp-controls">'
                        . '<div class="fr-vp-progress-wrap" role="slider" aria-label="Wiedergabeposition" tabindex="0">'
                        . '  <div class="fr-vp-progress-track">'
                        . '    <div class="fr-vp-progress-fill"></div>'
                        . '    <div class="fr-vp-progress-thumb"></div>'
                        . '  </div>'
                        . '</div>'
                        . '<div class="fr-vp-controls-row">'
                        . '  <div class="fr-vp-left">'
                        . '    <button type="button" class="fr-vp-btn fr-vp-play-btn" aria-label="Abspielen / Pause">'
                        . '      <svg class="icon-play" viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"></polygon></svg>'
                        . '      <svg class="icon-pause" viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="4" width="4" height="16"></rect><rect x="14" y="4" width="4" height="16"></rect></svg>'
                        . '    </button>'
                        . '    <span class="fr-vp-time">00:00 / 00:00</span>'
                        . '  </div>'
                        . '  <div class="fr-vp-right">'
                        . '    <div class="fr-vp-volume-wrap">'
                        . '      <button type="button" class="fr-vp-btn fr-vp-mute-btn" aria-label="Ton an / aus">'
                        . '        <svg class="icon-vol" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><path d="M15.54 8.46a5 5 0 0 1 0 7.07"></path><path d="M19.07 4.93a10 10 0 0 1 0 14.14"></path></svg>'
                        . '        <svg class="icon-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon><line x1="23" y1="9" x2="17" y2="15"></line><line x1="17" y1="9" x2="23" y2="15"></line></svg>'
                        . '      </button>'
                        . '      <input type="range" class="fr-vp-volume" min="0" max="1" step="0.05" value="1" aria-label="Lautstärke">'
                        . '    </div>'
                        . '    <button type="button" class="fr-vp-btn fr-vp-fs-btn" aria-label="Vollbild">'
                        . '      <svg class="icon-fs-enter" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 3 21 3 21 9"></polyline><polyline points="9 21 3 21 3 15"></polyline><line x1="21" y1="3" x2="14" y2="10"></line><line x1="3" y1="21" x2="10" y2="14"></line></svg>'
                        . '      <svg class="icon-fs-exit" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="4 14 10 14 10 20"></polyline><polyline points="20 10 14 10 14 4"></polyline><line x1="14" y1="10" x2="21" y2="3"></line><line x1="3" y1="21" x2="10" y2="14"></line></svg>'
                        . '    </button>'
                        . '  </div>'
                        . '</div>'
                        . '</div>';
                } elseif ($showSoundBtn === '1') {
                    $html .= '<button type="button" class="fr-vp-bg-sound-btn">[ Sound An ]</button>';
                }

                $html .= '</div>';
            } elseif ($isPreview) {
                $html .= '<div style="padding: 28px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">Filmrausch Video-Player (YouTube-, Vimeo- oder MP4-URL eingeben oder per Magic Link <code>{{video_url}}</code> verbinden)</div>';
            }
            break;

        case 'gallery':
            $rawImages = $content['images'] ?? '';
            $mediaIds  = [];
            if (is_array($rawImages)) {
                $mediaIds = $rawImages;
            } elseif (is_string($rawImages) && trim($rawImages) !== '') {
                $trimmed = trim($rawImages);
                if ($trimmed[0] === '[') {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded)) {
                        $mediaIds = $decoded;
                    }
                } else {
                    $mediaIds = array_map('trim', explode(',', $trimmed));
                }
            }

            $galleryItems = !empty($mediaIds) ? get_media_multiple($pdoConn, $mediaIds) : [];
            if (!empty($galleryItems)) {
                $galClasses = array_merge(['fr-gallery'], $safeClasses);
                if (!in_array('gallery-cols-2', $galClasses, true) && !in_array('gallery-cols-3', $galClasses, true) && !in_array('gallery-cols-4', $galClasses, true)) {
                    $galClasses[] = 'gallery-cols-3';
                }
                $groupId = 'gal_' . substr(md5(json_encode($mediaIds) . uniqid('', true)), 0, 8);
                $html   .= '<div class="' . implode(' ', $galClasses) . '" data-fr-gallery="' . $groupId . '">';
                foreach ($galleryItems as $idx => $gItem) {
                    $src = htmlspecialchars('/uploads/media/' . $gItem['filename'], ENT_QUOTES, 'UTF-8');
                    $alt = htmlspecialchars((string)($gItem['alt_text'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $html .= '<button type="button" class="fr-gallery-item"'
                        . ' data-lightbox-group="' . $groupId . '"'
                        . ' data-lightbox-index="' . (int)$idx . '"'
                        . ' data-lightbox-src="' . $src . '"'
                        . ' data-lightbox-alt="' . $alt . '"'
                        . ' aria-label="Szenenbild vergrößern">'
                        . '<img src="' . $src . '" alt="' . $alt . '" loading="lazy">'
                        . '<span class="fr-gallery-zoom-hint" aria-hidden="true">⤢</span>'
                        . '</button>';
                }
                $html .= '</div>';
            } elseif ($isPreview) {
                $html .= '<div style="padding: 24px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">Szenenbilder-Galerie (Bilder wählen oder per Magic Link <code>{{gallery_json}}</code> verbinden)</div>';
            }
            break;

        case 'scrollIndicator':
            $indLabel = trim((string)($content['label'] ?? 'Next Frame'));
            if ($indLabel === '') {
                $indLabel = 'Next Frame';
            }
            $indDir      = ((string)($content['direction'] ?? 'down') === 'up') ? 'up' : 'down';
            $arrowClass  = $indDir === 'up' ? 'arrow-up' : 'arrow-down';
            $previewCls  = $isPreview ? ' is-editor-preview' : '';
            $displayText = '[ ' . htmlspecialchars($indLabel, ENT_QUOTES, 'UTF-8') . ' ]';
            $html .= '<button type="button" class="scroll-indicator ' . $arrowClass . ' cms-scroll-indicator' . $previewCls . '" data-scroll-dir="' . $indDir . '">'
                . $displayText
                . '</button>';
            break;

        case 'spacer':
            $spacerClasses = array_merge(['cms-spacer'], $safeClasses);
            if (!in_array('spacer-sm', $spacerClasses, true) && !in_array('spacer-md', $spacerClasses, true) && !in_array('spacer-lg', $spacerClasses, true) && !in_array('spacer-xl', $spacerClasses, true)) {
                $spacerClasses[] = 'spacer-md';
            }
            if ($isPreview) {
                $spacerClasses[] = 'is-editor-preview';
                $sizeLabel = '40px';
                if (in_array('spacer-sm', $spacerClasses, true)) $sizeLabel = '20px';
                elseif (in_array('spacer-lg', $spacerClasses, true)) $sizeLabel = '80px';
                elseif (in_array('spacer-xl', $spacerClasses, true)) $sizeLabel = '120px';
                $hasDivider = in_array('spacer-divider', $spacerClasses, true);
                $labelText  = $hasDivider ? ('↕ Abstandshalter (' . $sizeLabel . ' · Trennlinie)') : ('↕ Abstandshalter (' . $sizeLabel . ')');
                $html .= '<div class="' . implode(' ', $spacerClasses) . '" aria-hidden="true">'
                    . '<span class="cms-spacer-line"></span>'
                    . '<span class="cms-spacer-label">' . $labelText . '</span>'
                    . '</div>';
            } else {
                $html .= '<div class="' . implode(' ', $spacerClasses) . '" aria-hidden="true"><span class="cms-spacer-line"></span></div>';
            }
            break;

        case 'customHtml':
            $embedCode  = trim((string)($content['html'] ?? $content['code'] ?? ''));
            $embedLabel = trim((string)($content['label'] ?? ''));
            $embedCls   = implode(' ', array_merge(['cms-custom-html'], $safeClasses));

            if ($embedCode !== '') {
                if ($isPreview) {
                    // Im Editor-Canvas keine <script>-Tags ausführen, damit der Page Builder stabil bleibt
                    $hasScript   = (bool)preg_match('/<script\b/i', $embedCode);
                    $previewCode = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $embedCode);
                    $badgeTitle  = $embedLabel !== '' ? $embedLabel : 'Custom HTML / Embed';
                    $html .= '<div class="' . $embedCls . '">'
                        . '<div style="font-size: 0.72rem; color: var(--gold); opacity: 0.85; margin-bottom: 6px; letter-spacing: 0.6px; text-transform: uppercase;">&lt;/&gt; '
                        . htmlspecialchars($badgeTitle, ENT_QUOTES, 'UTF-8')
                        . ($hasScript ? ' · Script wird in der Live-Vorschau ausgeführt' : '')
                        . '</div>'
                        . $previewCode
                        . '</div>';
                } else {
                    $html .= '<div class="' . $embedCls . '">' . $embedCode . '</div>';
                }
            } elseif ($isPreview) {
                $placeholderTitle = $embedLabel !== '' ? $embedLabel : 'Custom HTML / Embed';
                $html .= '<div style="padding: 22px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">&lt;/&gt; '
                    . htmlspecialchars($placeholderTitle, ENT_QUOTES, 'UTF-8')
                    . ' (HTML-, SVG- oder Iframe-Code im Panel rechts einfügen)</div>';
            }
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
                $project_link         = !empty($projectRow['slug'])
                    ? '/screening-room.php?project=' . rawurlencode((string)$projectRow['slug'])
                    : '#';
                $project_extra_attrs  = '';
                $project_disable_link = false;
                $project_use_aperture = true;

                // Action-Router auf der Projekt-Karte auswerten (PopUp öffnen, interne Seite, externe URL oder keine Aktion)
                $cardAction = (isset($content['action']) && is_array($content['action'])) ? $content['action'] : null;
                if ($cardAction !== null) {
                    $rawCMode = (string)($cardAction['mode'] ?? $cardAction['type'] ?? 'internal');
                    $cModeMap = ['open_popup' => 'popup_open', 'close_popup' => 'popup_close', 'page' => 'internal', 'url' => 'external'];
                    $cMode    = $cModeMap[$rawCMode] ?? $rawCMode;
                    if ($cMode === 'none') {
                        $project_disable_link = true;
                        $project_use_aperture = false;
                    } elseif ($cMode === 'popup_open') {
                        $popupTarget          = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($cardAction['popupId'] ?? $cardAction['popup_id'] ?? ''));
                        $project_link         = '#';
                        $project_use_aperture = false;
                        $project_extra_attrs  = ' role="button" data-popup-open="' . htmlspecialchars($popupTarget, ENT_QUOTES, 'UTF-8') . '"';
                    } elseif ($cMode === 'popup_close') {
                        $popupTarget          = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($cardAction['popupId'] ?? $cardAction['popup_id'] ?? ''));
                        $project_link         = '#';
                        $project_use_aperture = false;
                        $project_extra_attrs  = ' role="button" data-popup-action="close"'
                            . ($popupTarget !== '' ? ' data-popup-target="' . htmlspecialchars($popupTarget, ENT_QUOTES, 'UTF-8') . '"' : '');
                    } elseif ($cMode === 'internal') {
                        $pageUrl = trim((string)($cardAction['pageUrl'] ?? $cardAction['url'] ?? '/screening-room'));
                        $anchor  = trim((string)($cardAction['anchor'] ?? ''));
                        if ($anchor !== '' && $anchor[0] !== '#') {
                            $anchor = '#' . $anchor;
                        }
                        $project_link         = sanitize_url(($pageUrl !== '' ? $pageUrl : '#') . $anchor, '#');
                        $newTab               = !empty($cardAction['newTab']);
                        $project_use_aperture = !$newTab && !empty($cardAction['useAperture']) && $anchor === '';
                        if ($newTab) {
                            $project_extra_attrs = ' target="_blank" rel="noopener noreferrer"';
                        }
                    } elseif ($cMode === 'external') {
                        $extUrl               = sanitize_url((string)($cardAction['url'] ?? '#'), '#');
                        $project_link         = $extUrl;
                        $project_use_aperture = false;
                        if (!empty($cardAction['newTab'])) {
                            $project_extra_attrs = ' target="_blank" rel="noopener noreferrer"';
                        }
                    }
                }

                $extra_card_classes = implode(' ', $safeClasses);
                include __DIR__ . '/components/project_card.php';
                $html .= ob_get_clean();
            } elseif ($isPreview) {
                $html .= '<div style="padding: 22px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.9rem;">Projekt-Karte (Projekt-ID angeben oder in Query Loop ziehen)</div>';
            }
            break;

        case 'projectCredits':
            $creditsData = null;
            $rawSource   = trim((string)($rawContent['credits_source'] ?? $rawContent['credits_data'] ?? ''));
            $projectId   = $content['project_id'] ?? null;

            if ($rawSource !== '') {
                $creditsData = $content['credits_source'] ?? $content['credits_data'] ?? '';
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
                $html .= '<div style="padding: 16px; text-align: center; border: 1px dashed rgba(223,202,155,0.45); border-radius: 6px; background: rgba(223,202,155,0.04); color: var(--gold); font-size: 0.85rem;">Projekt-Credits (im Query Loop automatisch oder Projekt-ID wählen)</div>';
            }
            break;

        default:
            // Unbekannter Block (wird ignoriert, um Fehler zu vermeiden)
            break;
    }

    // Universelle Deep-Link-ID für beliebige Bausteine (Sections nutzen anchor_id, PopUps nutzen popup_id)
    if ($type !== 'section' && $type !== 'popup' && !empty($content['deeplink_id']) && trim($html) !== '') {
        $rawDl = trim((string)$content['deeplink_id']);
        $cleanDl = trim((string)preg_replace('/[^a-zA-Z0-9_-]/', '-', $rawDl), '-');
        if ($cleanDl !== '' && !preg_match('/^\s*<[a-zA-Z][a-zA-Z0-9_-]*[^>]*\bid\s*=/i', $html)) {
            $html = injectDataAttributeOnFirstTag($html, 'id', $cleanDl);
        }
    }

    return $html;
}
