<?php
// includes/schema.php

/**
 * Strikte Server-Whitelist aller Tabellen, die im Page Builder (Query Loop / Magic Links)
 * sowie im Frontend-Renderer dynamisch abgefragt werden dürfen.
 * System- und Sicherheitstabellen (z. B. users, pages, components) dürfen hier niemals eingetragen werden.
 *
 * Format: 'tabellenname_in_db' => 'Lesbares Label im Editor'
 */
function getAllowedQueryTables(): array
{
    return [
        'projects' => 'Filmprojekte',
    ];
}

/**
 * Übersetzt einen MySQL-/MariaDB-Datentyp in einen logischen UI-Typ für Query-Builder & Renderer.
 */
function mapSqlTypeToUiType(string $dataType, string $columnType = ''): string
{
    $dt = strtolower(trim($dataType));
    $ct = strtolower(trim($columnType));

    if ($ct === 'tinyint(1)' || in_array($dt, ['tinyint', 'bit', 'bool', 'boolean'], true)) {
        return 'boolean';
    }

    if (in_array($dt, ['int', 'integer', 'smallint', 'mediumint', 'bigint', 'decimal', 'numeric', 'float', 'double'], true)) {
        return 'number';
    }

    if (in_array($dt, ['date', 'datetime', 'timestamp', 'time', 'year'], true)) {
        return 'date';
    }

    // varchar, char, tinytext, text, mediumtext, longtext, json, enum, ...
    return 'string';
}

/**
 * Ermittelt ein lesbares deutsches Label für eine Datenbank-Spalte.
 * Priorität: 1. Gepflegter MySQL COLUMN_COMMENT -> 2. Bekannte Standardbegriffe -> 3. Automatische Formatierung.
 */
function resolveColumnLabel(string $columnName, string $columnComment = ''): string
{
    $comment = trim($columnComment);
    if ($comment !== '') {
        return $comment;
    }

    $defaultLabels = [
        'id'             => 'ID',
        'title'          => 'Titel',
        'slug'           => 'URL-Slug',
        'description'    => 'Beschreibung',
        'credits'        => 'Credits',
        'video_url'      => 'Video-URL',
        'created_at'     => 'Erstellt am',
        'updated_at'     => 'Aktualisiert am',
        'is_visible'     => 'Sichtbar (Online)',
        'is_featured'    => 'Highlight (Featured)',
        'cover_image_id' => 'Cover-Bild ID',
        'gallery_json'   => 'Galerie-Daten (JSON)',
    ];

    if (isset($defaultLabels[$columnName])) {
        return $defaultLabels[$columnName];
    }

    return ucwords(str_replace('_', ' ', $columnName));
}

/**
 * Liest das Datenbank-Schema aller freigegebenen Tabellen einmalig pro PHP-Request aus INFORMATION_SCHEMA.
 */
function getAllowedDatabaseSchema(PDO $pdo): array
{
    static $cachedSchema = null;
    if ($cachedSchema !== null) {
        return $cachedSchema;
    }

    $allowedTables = getAllowedQueryTables();
    if (empty($allowedTables)) {
        $cachedSchema = [];
        return $cachedSchema;
    }

    $tableNames = array_keys($allowedTables);
    $placeholders = implode(',', array_fill(0, count($tableNames), '?'));

    $sql = "SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, COLUMN_COMMENT
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME IN ($placeholders)
            ORDER BY TABLE_NAME ASC, ORDINAL_POSITION ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($tableNames);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $schema = [];
    foreach ($allowedTables as $tableName => $tableLabel) {
        $schema[$tableName] = [
            'label'   => $tableLabel,
            'columns' => [],
        ];
    }

    foreach ($rows as $row) {
        $tableName = $row['TABLE_NAME'];
        $colName   = $row['COLUMN_NAME'];

        if (!isset($allowedTables[$tableName])) {
            continue;
        }

        $schema[$tableName]['columns'][$colName] = [
            'name'  => $colName,
            'label' => resolveColumnLabel($colName, (string)($row['COLUMN_COMMENT'] ?? '')),
            'type'  => mapSqlTypeToUiType((string)$row['DATA_TYPE'], (string)($row['COLUMN_TYPE'] ?? '')),
        ];
    }

    // Falls eine konfigurierte Tabelle in der DB noch nicht existiert, leeren Eintrag bereinigen
    foreach ($schema as $tableName => $tableInfo) {
        if (empty($tableInfo['columns'])) {
            unset($schema[$tableName]);
        }
    }

    $cachedSchema = $schema;
    return $cachedSchema;
}
