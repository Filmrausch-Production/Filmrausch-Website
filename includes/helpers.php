<?php
// includes/helpers.php

require_once __DIR__ . '/db.php';

function get_media(?PDO $pdo, $media_id): ?array
{
    if (!($pdo instanceof PDO) || $media_id === null || $media_id === '' || !is_numeric($media_id)) {
        return null;
    }

    $id = (int)$media_id;
    if ($id <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT * FROM media WHERE id = ?");
    $stmt->execute([$id]);
    $media = $stmt->fetch(PDO::FETCH_ASSOC);

    return $media ?: null;
}

/**
 * Holt die Medien-Daten für ein Array von IDs (z.B. für Galerien)
 */
function get_media_multiple(?PDO $pdo, $media_ids): array
{
    if (!($pdo instanceof PDO) || empty($media_ids) || !is_array($media_ids)) {
        return [];
    }

    $clean_ids = [];
    foreach ($media_ids as $id) {
        if (is_numeric($id) && (int)$id > 0) {
            $clean_ids[] = (int)$id;
        }
    }

    if (empty($clean_ids)) {
        return [];
    }

    // Platzhalter für SQL IN-Klausel (z.B. "?, ?, ?") generieren
    $placeholders = implode(',', array_fill(0, count($clean_ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM media WHERE id IN ($placeholders)");
    $stmt->execute($clean_ids);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Um die Sortierung des JSON-Arrays beizubehalten, sortieren wir die SQL-Ergebnisse passend
    $sorted_media = [];
    foreach ($clean_ids as $id) {
        foreach ($results as $row) {
            if ((int)$row['id'] === $id) {
                $sorted_media[] = $row;
                break;
            }
        }
    }

    return $sorted_media;
}

/**
 * UTF-8-sicheres Kürzen von Texten – nutzt natives mb_strimwidth (falls ext-mbstring geladen ist)
 * und fällt andernfalls speichersparend auf PCRE UTF-8 (/us) zurück, damit Umlaute nie zerschnitten werden.
 */
function truncate_text(?string $text, int $width = 80, string $trimMarker = '...'): string
{
    $str = (string)($text ?? '');
    if ($str === '' || $width <= 0) {
        return '';
    }

    if (extension_loaded('mbstring')) {
        return mb_strimwidth($str, 0, $width, $trimMarker, 'UTF-8');
    }

    $charCount = preg_match_all('/./us', $str);
    if ($charCount === false) {
        return strlen($str) > $width
            ? substr($str, 0, max(0, $width - strlen($trimMarker))) . $trimMarker
            : $str;
    }

    if ($charCount <= $width) {
        return $str;
    }

    $markerLen = (int)preg_match_all('/./us', $trimMarker);
    $sliceLen  = max(0, $width - $markerLen);

    if ($sliceLen === 0) {
        return $trimMarker;
    }

    if (preg_match('/^.{0,' . $sliceLen . '}/us', $str, $matches)) {
        return $matches[0] . $trimMarker;
    }

    return substr($str, 0, $sliceLen) . $trimMarker;
}

/**
 * Prüft und bereinigt eine URL gegen XSS-Schemata (javascript:, vbscript:, data:).
 * Erlaubt http(s)://, mailto:, tel:, relative Pfade (/...) und Anker (#...).
 */
function sanitize_url(?string $url, string $fallback = '#'): string
{
    $u = trim((string)($url ?? ''));
    if ($u === '') {
        return $fallback;
    }
    // Steuerzeichen & Leerzeichen im Schema-Präfix entfernen, um Verschleierungen (z. B. "java\tscript:") zu erkennen
    $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($u));
    if (preg_match('/^(javascript|vbscript|data):/i', (string)$normalized)) {
        return $fallback;
    }
    return $u;
}

/**
 * Bereinigt WYSIWYG-HTML aus Text-Blöcken gegen eingeschleuste Skripte und Inline-Event-Handler,
 * während alle normalen Textformatierungen (p, strong, em, u, s, ul, ol, li, h1-h6, a, span, br, blockquote) erhalten bleiben.
 */
function sanitize_rich_text_html(?string $html): string
{
    $clean = (string)($html ?? '');
    if ($clean === '') {
        return '';
    }
    // Gefährliche aktive Container-Tags entfernen
    $clean = (string)preg_replace('#<(script|iframe|object|embed|applet|meta|link|style|form)\b[^>]*>.*?</\1>#is', '', $clean);
    $clean = (string)preg_replace('#<(script|iframe|object|embed|applet|meta|link|style|form|input|button)\b[^>]*/?>#is', '', $clean);
    // Inline-Event-Handler (onclick=, onerror=, onload= usw.) entfernen
    $clean = (string)preg_replace('/\s+on[a-zA-Z0-9_-]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
    // Gefährliche Protokolle in href/src entschärfen
    $clean = (string)preg_replace('/\b(href|src)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data):[^"\'>\s]*\2/i', '$1="#"', $clean);
    return $clean;
}

/**
 * Liefert eine Asset-URL mit automatischem Cache-Busting (?v=<filemtime>),
 * sodass Browser nach Updates sofort die neueste CSS/JS-Datei laden.
 */
function asset_url(string $relativePath, string $prefix = ''): string
{
    $cleanRel = ltrim(str_replace('\\', '/', $relativePath), '/');
    $absPath  = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel);
    $ver      = is_file($absPath) ? (string)@filemtime($absPath) : '1';
    return $prefix . $cleanRel . '?v=' . $ver;
}
