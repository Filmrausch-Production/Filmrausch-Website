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
