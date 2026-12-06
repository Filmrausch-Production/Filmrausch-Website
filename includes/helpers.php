<?php
// includes/helpers.php

require_once __DIR__ . '/db.php';

function get_media($pdo, $media_id)
{
    if ($pdo === null || $media_id === null || $media_id === '' || !is_numeric($media_id)) {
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
function get_media_multiple($pdo, $media_ids)
{
    if ($pdo === null || empty($media_ids) || !is_array($media_ids)) {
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

if (!extension_loaded('mbstring') && !function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $string, int $start, int $width, string $trim_marker = '', ?string $encoding = null): string
    {
        $sub = $string;
        if ($start > 0 && preg_match('/^.{' . $start . '}(.*)$/us', $string, $m)) {
            $sub = $m[1];
        }
        return truncate_text($sub, $width, $trim_marker);
    }
}
