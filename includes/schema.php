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
        'id'              => 'ID',
        'title'           => 'Titel',
        'slug'            => 'URL-Slug',
        'release_year'    => 'Entstehungsjahr',
        'duration'        => 'Laufzeit (Minuten)',
        'category'        => 'Kategorie / Format',
        'description'     => 'Beschreibung',
        'credits'         => 'Credits',
        'video_url'       => 'Video-URL',
        'created_at'      => 'Erstellt am',
        'updated_at'      => 'Aktualisiert am',
        'is_visible'      => 'Sichtbar (Online)',
        'is_featured'     => 'Highlight (Featured)',
        'cover_image_id'  => 'Cover-Bild ID (16:9)',
        'poster_image_id' => 'Poster-Bild ID (Hochformat)',
        'gallery_json'    => 'Galerie-Daten (JSON)',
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

/**
 * Liefert die strikte Operator-Whitelist passend zum logischen UI-Spaltentyp.
 */
function getAllowedOperatorsForUiType(string $uiType): array
{
    switch ($uiType) {
        case 'boolean':
            return ['='];
        case 'number':
        case 'date':
            return ['=', '!=', '<', '>'];
        case 'string':
        default:
            return ['=', '!=', 'LIKE'];
    }
}

/**
 * Führt eine Query-Loop-Konfiguration 100 % SQL-Injection-sicher über Whitelists
 * und PDO Prepared Statements aus.
 *
 * @param PDO      $pdo           Aktive Datenbankverbindung
 * @param array    $queryConfig   Konfiguration aus data.content.query_config
 * @param int|null $overrideLimit Optionales Limit (z. B. 1 für schnelle Editor-Einzelvorschau)
 * @return array                  Gefundene Datensätze als assoziatives Array
 */
function executeQueryLoop(PDO $pdo, array $queryConfig, ?int $overrideLimit = null): array
{
    $schema = getAllowedDatabaseSchema($pdo);

    $table = trim((string)($queryConfig['table'] ?? ''));
    if ($table === '' || !isset($schema[$table]['columns']) || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return [];
    }

    $allowedColumns = $schema[$table]['columns'];
    $whereClauses   = [];
    $bindings       = [];

    $rawFilters = is_array($queryConfig['filters'] ?? null) ? $queryConfig['filters'] : [];
    foreach ($rawFilters as $filter) {
        if (!is_array($filter)) {
            continue;
        }

        $col = trim((string)($filter['column'] ?? ''));
        if ($col === '' || !isset($allowedColumns[$col]) || !preg_match('/^[a-zA-Z0-9_]+$/', $col)) {
            continue;
        }

        $colType    = $allowedColumns[$col]['type'];
        $allowedOps = getAllowedOperatorsForUiType($colType);
        $op         = strtoupper(trim((string)($filter['operator'] ?? '=')));

        if (!in_array($op, $allowedOps, true)) {
            continue;
        }

        $rawVal = $filter['value'] ?? null;

        if ($colType === 'boolean') {
            $whereClauses[] = "`$col` = ?";
            $bindings[]     = [
                'value'   => ((int)$rawVal === 1) ? 1 : 0,
                'pdoType' => PDO::PARAM_INT,
            ];
        } elseif ($colType === 'number') {
            if ($rawVal === null || trim((string)$rawVal) === '' || !is_numeric($rawVal)) {
                continue;
            }
            $numStr = trim((string)$rawVal);
            $isInt  = ctype_digit(ltrim($numStr, '+-'));
            $whereClauses[] = "`$col` $op ?";
            $bindings[]     = [
                'value'   => $isInt ? (int)$numStr : (string)((float)$numStr),
                'pdoType' => $isInt ? PDO::PARAM_INT : PDO::PARAM_STR,
            ];
        } elseif ($colType === 'date') {
            $dateStr = trim((string)($rawVal ?? ''));
            if ($dateStr === '') {
                continue;
            }
            $whereClauses[] = "`$col` $op ?";
            $bindings[]     = [
                'value'   => $dateStr,
                'pdoType' => PDO::PARAM_STR,
            ];
        } else {
            // string
            $valStr = (string)($rawVal ?? '');
            if ($op === 'LIKE') {
                if (trim($valStr) === '') {
                    continue;
                }
                // Automatisch als Teilstring-Suche (%...%) binden, falls keine eigenen %-Wildcards angegeben wurden
                $likeVal = (strpos($valStr, '%') !== false) ? $valStr : ('%' . $valStr . '%');
                $whereClauses[] = "`$col` LIKE ?";
                $bindings[]     = [
                    'value'   => $likeVal,
                    'pdoType' => PDO::PARAM_STR,
                ];
            } else {
                $whereClauses[] = "`$col` $op ?";
                $bindings[]     = [
                    'value'   => $valStr,
                    'pdoType' => PDO::PARAM_STR,
                ];
            }
        }
    }

    // ORDER BY strikt gegen Spalten-Whitelist prüfen
    $orderBy = trim((string)($queryConfig['orderBy'] ?? ''));
    if ($orderBy === '' || !isset($allowedColumns[$orderBy]) || !preg_match('/^[a-zA-Z0-9_]+$/', $orderBy)) {
        if (isset($allowedColumns['created_at'])) {
            $orderBy = 'created_at';
        } elseif (isset($allowedColumns['id'])) {
            $orderBy = 'id';
        } else {
            $colKeys = array_keys($allowedColumns);
            $orderBy = $colKeys[0] ?? '';
        }
    }

    $orderDir = strtoupper(trim((string)($queryConfig['orderDir'] ?? 'DESC'))) === 'ASC' ? 'ASC' : 'DESC';

    // Optionales LIMIT bestimmen (leer / null = unbegrenzt)
    $limit = null;
    if ($overrideLimit !== null && $overrideLimit > 0) {
        $limit = $overrideLimit;
    } elseif (isset($queryConfig['limit']) && $queryConfig['limit'] !== null && trim((string)$queryConfig['limit']) !== '') {
        $parsedLimit = (int)$queryConfig['limit'];
        if ($parsedLimit > 0) {
            $limit = $parsedLimit;
        }
    }

    $sql = "SELECT * FROM `$table`";
    if (!empty($whereClauses)) {
        $sql .= ' WHERE ' . implode(' AND ', $whereClauses);
    }
    if ($orderBy !== '') {
        $sql .= " ORDER BY `$orderBy` $orderDir";
    }
    if ($limit !== null) {
        $sql .= ' LIMIT ?';
    }

    $stmt = $pdo->prepare($sql);
    $paramIdx = 1;
    foreach ($bindings as $binding) {
        $stmt->bindValue($paramIdx++, $binding['value'], $binding['pdoType']);
    }
    if ($limit !== null) {
        $stmt->bindValue($paramIdx++, $limit, PDO::PARAM_INT);
    }

    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
