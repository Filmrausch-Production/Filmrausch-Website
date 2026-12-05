<?php
// includes/helpers.php

include '../includes/db.php';

function get_media($pdo, $media_id)
{
    if (empty($media_id)) return null;

    $stmt = $pdo->prepare("SELECT * FROM media WHERE id = ?");
    $stmt->execute([(int)$media_id]);
    $media = $stmt->fetch(PDO::FETCH_ASSOC);

    return $media ? $media : null;
}

/**
 * Holt die Medien-Daten für ein Array von IDs (z.B. für Galerien)
 */
function get_media_multiple($pdo, $media_ids)
{
    if (empty($media_ids) || !is_array($media_ids)) return [];

    // Platzhalter für SQL IN-Klausel (z.B. "?, ?, ?") generieren
    $placeholders = str_repeat('?,', count($media_ids) - 1) . '?';
    $stmt = $pdo->prepare("SELECT * FROM media WHERE id IN ($placeholders)");
    $stmt->execute($media_ids);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Um die Sortierung des JSON-Arrays beizubehalten, sortieren wir die SQL-Ergebnisse passend
    $sorted_media = [];
    foreach ($media_ids as $id) {
        foreach ($results as $row) {
            if ($row['id'] == $id) {
                $sorted_media[] = $row;
                break;
            }
        }
    }

    return $sorted_media;
}
