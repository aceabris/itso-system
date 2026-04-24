<?php
/**
 * Table-by-table database sync between local and remote MySQL databases.
 */
class DatabaseSyncService
{
    private mysqli $localConnection;
    private array $config;
    private array $selectedColumnsByTable = [];
    private array $selectedTables = [];
    private $progressCallback = null;
    private int $progressEmitIntervalRows = 100;

    public function __construct(mysqli $localConnection, array $config)
    {
        $this->localConnection = $localConnection;
        $this->config = $config;
        $this->selectedColumnsByTable = $this->normalizeColumnSelection(
            $config['options']['selected_columns'] ?? []
        );
        $this->progressEmitIntervalRows = max(1, (int)($config['options']['progress_emit_interval_rows'] ?? 100));
        $this->ensureSyncStateTableExists();
    }

    public function setProgressCallback(?callable $callback): void
    {
        $this->progressCallback = $callback;
    }

    public function setSelectedColumns(array $selection): void
    {
        $this->selectedColumnsByTable = $this->normalizeColumnSelection($selection);
    }

    public function setSelectedTables(array $tables): void
    {
        $normalized = [];

        foreach ($tables as $tableName) {
            $tableName = trim((string)$tableName);
            if ($tableName !== '') {
                $normalized[] = $tableName;
            }
        }

        $this->selectedTables = array_values(array_unique($normalized));
    }

    public function getSelectableColumns(): array
    {
        $tables = $this->resolveTablesToSync($this->localConnection, $this->localConnection);
        $options = [];

        foreach ($tables as $tableName) {
            $columns = array_keys($this->getColumnMetadata($this->localConnection, $tableName));
            $primaryKeys = $this->getPrimaryKeyColumns($this->localConnection, $tableName);

            $options[] = [
                'table' => $tableName,
                'columns' => $columns,
                'primary_keys' => $primaryKeys
            ];
        }

        return $options;
    }

    public function syncToOnline(?string $triggeredBy = null): array
    {
        $onlineConnection = $this->createConnection('online');

        try {
            return $this->runSync($this->localConnection, $onlineConnection, 'local_to_online', $triggeredBy);
        } finally {
            $onlineConnection->close();
        }
    }

    public function syncToLocalFromOnline(?string $triggeredBy = null): array
    {
        $onlineConnection = $this->createConnection('online');

        try {
            return $this->runSync($onlineConnection, $this->localConnection, 'online_to_local', $triggeredBy);
        } finally {
            $onlineConnection->close();
        }
    }

    private function runSync(mysqli $source, mysqli $target, string $direction, ?string $triggeredBy = null): array
    {
        $summary = [
            'success' => true,
            'direction' => $direction,
            'started_at' => date('Y-m-d H:i:s'),
            'finished_at' => null,
            'triggered_by' => $triggeredBy,
            'selected_tables' => $this->selectedTables,
            'selected_columns' => $this->selectedColumnsByTable,
            'tables' => [],
            'totals' => [
                'inserted' => 0,
                'updated' => 0,
                'deleted' => 0,
                'skipped' => 0,
                'failed' => 0,
                'processed' => 0,
                'total_candidates' => 0
            ],
            'message' => ''
        ];

        $tables = $this->resolveTablesToSync($source, $target);
        $orderedTables = $this->sortTablesByDependencies($source, $tables);
        $tablePlans = [];

        foreach ($orderedTables as $tableName) {
            $schemaSyncResult = $this->synchronizeMissingColumns($source, $target, $tableName);
            $tablePlans[$tableName] = $this->buildTablePlan($source, $target, $tableName, $direction);
            $tablePlans[$tableName]['schema_sync_result'] = $schemaSyncResult;
            $summary['totals']['total_candidates'] += $tablePlans[$tableName]['candidate_count'];

            if (!(bool)($schemaSyncResult['success'] ?? true)) {
                $summary['success'] = false;
            }
        }

        $this->emitProgress([
            'phase' => 'starting',
            'message' => 'Preparing sync plan...',
            'percent' => 0,
            'processed' => 0,
            'total' => $summary['totals']['total_candidates']
        ]);

        foreach ($orderedTables as $tableIndex => $tableName) {
            $plan = $tablePlans[$tableName];

            $this->emitProgress([
                'phase' => 'table_start',
                'table' => $tableName,
                'message' => 'Syncing ' . $tableName . '...',
                'percent' => $this->calculatePercent(
                    $summary['totals']['processed'],
                    $summary['totals']['total_candidates'],
                    $tableIndex,
                    count($orderedTables)
                ),
                'processed' => $summary['totals']['processed'],
                'total' => $summary['totals']['total_candidates'],
                'table_total' => $plan['candidate_count'],
                'mode' => $plan['mode']
            ]);

            $tableResult = $this->syncTable(
                $source,
                $target,
                $tableName,
                $direction,
                $plan,
                $summary['totals']['processed'],
                $summary['totals']['total_candidates'],
                $tableIndex,
                count($orderedTables)
            );
            $summary['tables'][] = $tableResult;
            $summary['totals']['inserted'] += $tableResult['inserted'];
            $summary['totals']['updated'] += $tableResult['updated'];
            $summary['totals']['skipped'] += $tableResult['skipped'];
            $summary['totals']['failed'] += $tableResult['failed'];
            $summary['totals']['processed'] += $tableResult['processed'];

            if (!$tableResult['success']) {
                $summary['success'] = false;
            }
        }

        $summary['finished_at'] = date('Y-m-d H:i:s');
        $summary['message'] = $summary['success']
            ? 'Database sync finished successfully.'
            : 'Database sync finished with warnings or failed rows.';

        $this->emitProgress([
            'phase' => 'complete',
            'message' => $summary['message'],
            'percent' => 100,
            'processed' => $summary['totals']['processed'],
            'total' => $summary['totals']['total_candidates']
        ]);

        $this->writeLog($summary);

        return $summary;
    }

    private function buildTablePlan(mysqli $source, mysqli $target, string $tableName, string $direction): array
    {
        $sourceColumns = $this->getColumnMetadata($source, $tableName);
        $targetColumns = $this->getColumnMetadata($target, $tableName);
        $commonColumns = array_values(array_intersect(array_keys($sourceColumns), array_keys($targetColumns)));
        $matchColumns = $this->resolveMatchColumns($source, $target, $tableName, $commonColumns);
        $updatedAtColumn = $this->findUpdatedAtColumn($commonColumns);
        $incrementalColumn = $this->findIncrementalColumn($commonColumns);
        $checkpoint = $incrementalColumn ? $this->getLastSyncCheckpoint($direction, $tableName) : null;
        $selectedColumns = $this->resolveSelectedColumns($tableName, $commonColumns, $matchColumns);
        $readColumns = $this->buildReadColumns($matchColumns, $selectedColumns, $updatedAtColumn, $incrementalColumn);
        $insertColumns = $this->buildInsertColumns($commonColumns, $matchColumns, $sourceColumns, $targetColumns);

        $plan = [
            'table' => $tableName,
            'common_columns' => $commonColumns,
            'match_columns' => $matchColumns,
            'selected_columns' => $selectedColumns,
            'read_columns' => $readColumns,
            'insert_columns' => $insertColumns,
            'target_row_map' => [],
            'updated_at_column' => $updatedAtColumn,
            'incremental_column' => $incrementalColumn,
            'checkpoint' => $checkpoint,
            'mode' => $incrementalColumn ? 'incremental' : 'full_compare',
            'candidate_count' => 0,
            'select_sql' => '',
            'select_params' => [],
            'count_sql' => '',
            'count_params' => []
        ];

        if (empty($matchColumns) || empty($commonColumns)) {
            return $plan;
        }

        $selectColumnsSql = implode(', ', array_map([$this, 'quoteIdentifier'], $readColumns));
        $orderBySql = implode(', ', array_map([$this, 'quoteIdentifier'], $matchColumns));
        $whereSql = '';
        $params = [];

        if ($incrementalColumn !== null && $checkpoint !== null && $checkpoint !== '') {
            $whereSql = ' WHERE ' . $this->quoteIdentifier($incrementalColumn) . ' > ?';
            $params[] = $checkpoint;
        }

        $plan['select_sql'] = "SELECT {$selectColumnsSql} FROM " . $this->quoteIdentifier($tableName) . $whereSql . " ORDER BY {$orderBySql}";
        $plan['select_params'] = $params;
        $plan['count_sql'] = "SELECT COUNT(*) AS total FROM " . $this->quoteIdentifier($tableName) . $whereSql;
        $plan['count_params'] = $params;
        $plan['candidate_count'] = $this->countCandidates($source, $plan['count_sql'], $plan['count_params']);
        $plan['target_row_map'] = $this->prefetchTargetRows($target, $tableName, $readColumns, $matchColumns);

        return $plan;
    }

    private function syncTable(
        mysqli $source,
        mysqli $target,
        string $tableName,
        string $direction,
        array $plan,
        int $processedBeforeTable,
        int $totalCandidates,
        int $tableIndex,
        int $totalTables
    ): array
    {
        $result = [
            'table' => $tableName,
            'success' => true,
            'inserted' => 0,
            'updated' => 0,
            'deleted' => 0,
            'skipped' => 0,
            'failed' => 0,
            'processed' => 0,
            'candidate_count' => $plan['candidate_count'],
            'mode' => $plan['mode'],
            'checkpoint_used' => $plan['checkpoint'],
            'match_columns' => $plan['match_columns'],
            'selected_columns' => $plan['selected_columns'],
            'updated_at_column' => $plan['updated_at_column'],
            'incremental_column' => $plan['incremental_column'],
            'notes' => [],
            'errors' => []
        ];

        $schemaSyncResult = $plan['schema_sync_result'] ?? null;
        if (is_array($schemaSyncResult)) {
            foreach ((array)($schemaSyncResult['notes'] ?? []) as $note) {
                $result['notes'][] = $note;
            }

            foreach ((array)($schemaSyncResult['errors'] ?? []) as $error) {
                $result['errors'][] = $error;
            }

            if (!(bool)($schemaSyncResult['success'] ?? true)) {
                $result['success'] = false;
            }
        }

        if (empty($plan['match_columns'])) {
            $result['success'] = false;
            $result['notes'][] = 'Skipped because no primary or unique match key was found.';
            return $result;
        }

        if (empty($plan['common_columns'])) {
            $result['success'] = false;
            $result['notes'][] = 'Skipped because there are no common columns between source and target.';
            return $result;
        }

        $result['notes'][] = 'Matching by ' . implode(', ', $plan['match_columns']) . '.';

        if ($plan['mode'] === 'incremental') {
            $result['notes'][] = 'Incremental sync using ' . $plan['incremental_column'] . '.';
        } else {
            $result['notes'][] = 'Full compare fallback because no update timestamp column exists.';
        }

        $lastEmittedPercent = $this->calculatePercent($processedBeforeTable, $totalCandidates, $tableIndex, $totalTables);
        $targetRowMap = $plan['target_row_map'] ?? [];

        try {
            $sourceResult = $this->executeSelect($source, $plan['select_sql'], $plan['select_params']);
            $maxCheckpointValue = $plan['checkpoint'];

            while ($row = $sourceResult->fetch_assoc()) {
                $result['processed']++;

                try {
                    if (!$this->rowHasUsableMatchValues($row, $plan['match_columns'])) {
                        $result['skipped']++;
                        continue;
                    }

                    $rowKey = $this->buildRowKey($row, $plan['match_columns']);
                    $targetRow = $targetRowMap[$rowKey] ?? null;

                    if ($targetRow === null) {
                        $insertColumns = $this->resolveInsertColumnsForRow($plan['insert_columns'], $plan['match_columns'], $row);

                        if (empty($insertColumns)) {
                            $result['skipped']++;
                        } else {
                            $this->insertRow($target, $tableName, $insertColumns, $row);
                            $targetRowMap[$rowKey] = $row;
                            $result['inserted']++;
                        }
                    } else {
                        $changedColumns = $this->getChangedColumns(
                            $row,
                            $targetRow,
                            $plan['selected_columns'],
                            $plan['updated_at_column']
                        );

                        if (empty($changedColumns)) {
                            $result['skipped']++;
                        } else {
                            $this->updateRow($target, $tableName, $changedColumns, $plan['match_columns'], $row);
                            foreach ($changedColumns as $changedColumn) {
                                $targetRow[$changedColumn] = $row[$changedColumn] ?? null;
                            }
                            $targetRowMap[$rowKey] = $targetRow;
                            $result['updated']++;
                        }
                    }

                    if ($plan['incremental_column'] !== null && isset($row[$plan['incremental_column']])) {
                        $maxCheckpointValue = $this->maxTimestampValue($maxCheckpointValue, $row[$plan['incremental_column']]);
                    }
                } catch (Throwable $rowError) {
                    $result['failed']++;
                    $result['success'] = false;
                    $result['errors'][] = $rowError->getMessage();
                }

                $currentPercent = $this->calculatePercent(
                    $processedBeforeTable + $result['processed'],
                    $totalCandidates,
                    $tableIndex,
                    $totalTables
                );

                if (
                    $result['processed'] === 1 ||
                    $result['processed'] === $result['candidate_count'] ||
                    $currentPercent > $lastEmittedPercent
                ) {
                    $this->emitProgress([
                        'phase' => 'table_progress',
                        'table' => $tableName,
                        'message' => 'Syncing ' . $tableName . ' (' . $result['processed'] . '/' . $result['candidate_count'] . ')',
                        'percent' => $currentPercent,
                        'processed' => $processedBeforeTable + $result['processed'],
                        'total' => $totalCandidates,
                        'table_processed' => $result['processed'],
                        'table_total' => $result['candidate_count'],
                        'inserted' => $result['inserted'],
                        'updated' => $result['updated'],
                        'skipped' => $result['skipped'],
                        'failed' => $result['failed']
                    ]);

                    $lastEmittedPercent = $currentPercent;
                }
            }

            if ($plan['incremental_column'] !== null && $result['failed'] === 0) {
                $this->saveLastSyncCheckpoint(
                    $direction,
                    $tableName,
                    $plan['incremental_column'],
                    $maxCheckpointValue ?: date('Y-m-d H:i:s')
                );
            }
        } catch (Throwable $tableError) {
            $result['success'] = false;
            $result['notes'][] = $tableError->getMessage();
        }

        return $result;
    }

    private function synchronizeMissingColumns(mysqli $source, mysqli $target, string $tableName): array
    {
        $schemaSyncEnabled = (bool)($this->config['options']['sync_missing_columns'] ?? true);
        $result = [
            'success' => true,
            'columns_added' => [],
            'notes' => [],
            'errors' => []
        ];

        if (!$schemaSyncEnabled) {
            $result['notes'][] = 'Schema sync for missing columns is disabled.';
            return $result;
        }

        $sourceColumns = $this->getColumnMetadata($source, $tableName);
        $targetColumns = $this->getColumnMetadata($target, $tableName);
        $missingColumnNames = array_values(array_diff(array_keys($sourceColumns), array_keys($targetColumns)));

        foreach ($missingColumnNames as $columnName) {
            $columnMeta = $sourceColumns[$columnName] ?? null;
            if (!is_array($columnMeta)) {
                continue;
            }

            if ($this->isUnsupportedColumnForSchemaSync($columnMeta)) {
                $result['success'] = false;
                $result['errors'][] = 'Skipped unsupported column ' . $tableName . '.' . $columnName . '.';
                continue;
            }

            try {
                $columnDefinitionSql = $this->buildAddColumnDefinitionSql($columnName, $columnMeta);
                $sql = "ALTER TABLE " . $this->quoteIdentifier($tableName) . " ADD COLUMN " . $columnDefinitionSql;

                if (!$target->query($sql)) {
                    throw new RuntimeException($target->error);
                }

                $result['columns_added'][] = $columnName;
            } catch (Throwable $columnError) {
                $result['success'] = false;
                $result['errors'][] = 'Failed to add column ' . $tableName . '.' . $columnName . ': ' . $columnError->getMessage();
            }
        }

        if (!empty($result['columns_added'])) {
            $result['notes'][] = 'Added missing columns on target: ' . implode(', ', $result['columns_added']) . '.';
        }

        return $result;
    }

    private function isUnsupportedColumnForSchemaSync(array $columnMeta): bool
    {
        $extra = strtolower((string)($columnMeta['extra'] ?? ''));

        if (strpos($extra, 'auto_increment') !== false) {
            return true;
        }

        if (strpos($extra, 'generated') !== false) {
            return true;
        }

        return false;
    }

    private function buildAddColumnDefinitionSql(string $columnName, array $columnMeta): string
    {
        $parts = [
            $this->quoteIdentifier($columnName),
            (string)($columnMeta['column_type'] ?? '')
        ];

        $characterSetName = (string)($columnMeta['character_set_name'] ?? '');
        if ($characterSetName !== '') {
            $parts[] = 'CHARACTER SET ' . $characterSetName;
        }

        $collationName = (string)($columnMeta['collation_name'] ?? '');
        if ($collationName !== '') {
            $parts[] = 'COLLATE ' . $collationName;
        }

        $isNullable = strtoupper((string)($columnMeta['is_nullable'] ?? 'YES')) === 'YES';
        $parts[] = $isNullable ? 'NULL' : 'NOT NULL';

        if (array_key_exists('column_default', $columnMeta)) {
            $defaultClause = $this->buildColumnDefaultSql($columnMeta['column_default']);
            if ($defaultClause !== null) {
                $parts[] = 'DEFAULT ' . $defaultClause;
            }
        }

        $extraSql = $this->sanitizeColumnExtraSql((string)($columnMeta['extra'] ?? ''));
        if ($extraSql !== '') {
            $parts[] = $extraSql;
        }

        $comment = (string)($columnMeta['column_comment'] ?? '');
        if ($comment !== '') {
            $parts[] = "COMMENT '" . $this->escapeSqlString($comment) . "'";
        }

        return implode(' ', array_filter($parts, static fn($part) => $part !== ''));
    }

    private function buildColumnDefaultSql($defaultValue): ?string
    {
        if ($defaultValue === null) {
            return null;
        }

        $defaultValue = (string)$defaultValue;
        if (strlen($defaultValue) >= 2 && $defaultValue[0] === "'" && substr($defaultValue, -1) === "'") {
            $defaultValue = substr($defaultValue, 1, -1);
        }

        $upperValue = strtoupper($defaultValue);

        if (
            $upperValue === 'CURRENT_TIMESTAMP'
            || $upperValue === 'CURRENT_TIMESTAMP()'
            || $upperValue === 'NULL'
        ) {
            return $upperValue === 'NULL' ? 'NULL' : $defaultValue;
        }

        if (preg_match('/^CURRENT_TIMESTAMP(?:\(\))?(?:\(\d+\))?$/i', $defaultValue) === 1) {
            return $defaultValue;
        }

        return "'" . $this->escapeSqlString($defaultValue) . "'";
    }

    private function sanitizeColumnExtraSql(string $extra): string
    {
        $normalized = trim(str_ireplace('DEFAULT_GENERATED', '', $extra));
        return preg_replace('/\s+/', ' ', $normalized) ?? '';
    }

    private function escapeSqlString(string $value): string
    {
        return str_replace("'", "''", $value);
    }

    private function resolveTablesToSync(mysqli $source, mysqli $target): array
    {
        $options = $this->config['options'] ?? [];
        $includeTables = $options['include_tables'] ?? [];
        $excludeTables = $options['exclude_tables'] ?? [];

        $sourceTables = $this->getTableNames($source);
        $targetTables = $this->getTableNames($target);
        $sharedTables = array_values(array_intersect($sourceTables, $targetTables));

        if (!empty($includeTables)) {
            $sharedTables = array_values(array_intersect($sharedTables, $includeTables));
        }

        if (!empty($excludeTables)) {
            $sharedTables = array_values(array_diff($sharedTables, $excludeTables));
        }

        if (!empty($this->selectedTables)) {
            $sharedTables = array_values(array_intersect($sharedTables, $this->selectedTables));
        }

        sort($sharedTables);

        return $sharedTables;
    }

    private function sortTablesByDependencies(mysqli $connection, array $tables): array
    {
        $dependencies = [];
        $dependents = [];
        $inDegree = [];

        foreach ($tables as $table) {
            $dependencies[$table] = [];
            $dependents[$table] = [];
            $inDegree[$table] = 0;
        }

        $sql = "SELECT TABLE_NAME, REFERENCED_TABLE_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = DATABASE()
                  AND REFERENCED_TABLE_NAME IS NOT NULL";
        $query = $connection->query($sql);

        if ($query) {
            while ($row = $query->fetch_assoc()) {
                $tableName = $row['TABLE_NAME'];
                $referencedTable = $row['REFERENCED_TABLE_NAME'];

                if (!isset($dependencies[$tableName]) || !isset($dependencies[$referencedTable])) {
                    continue;
                }

                if (!in_array($referencedTable, $dependencies[$tableName], true)) {
                    $dependencies[$tableName][] = $referencedTable;
                    $dependents[$referencedTable][] = $tableName;
                    $inDegree[$tableName]++;
                }
            }
        }

        $queue = [];
        foreach ($inDegree as $tableName => $degree) {
            if ($degree === 0) {
                $queue[] = $tableName;
            }
        }

        sort($queue);
        $ordered = [];

        while (!empty($queue)) {
            $current = array_shift($queue);
            $ordered[] = $current;

            foreach ($dependents[$current] as $dependent) {
                $inDegree[$dependent]--;
                if ($inDegree[$dependent] === 0) {
                    $queue[] = $dependent;
                    sort($queue);
                }
            }
        }

        if (count($ordered) !== count($tables)) {
            $remaining = array_values(array_diff($tables, $ordered));
            sort($remaining);
            $ordered = array_merge($ordered, $remaining);
        }

        return $ordered;
    }

    private function getTableNames(mysqli $connection): array
    {
        $tables = [];
        $query = $connection->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()");

        if ($query) {
            while ($row = $query->fetch_assoc()) {
                $tables[] = $row['TABLE_NAME'];
            }
        }

        return $tables;
    }

    private function getColumnMetadata(mysqli $connection, string $tableName): array
    {
        $sql = "SELECT COLUMN_NAME, COLUMN_KEY, EXTRA, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT,
                       COLUMN_COMMENT, CHARACTER_SET_NAME, COLLATION_NAME
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                ORDER BY ORDINAL_POSITION";

        $stmt = $connection->prepare($sql);
        $stmt->bind_param('s', $tableName);
        $stmt->execute();
        $query = $stmt->get_result();

        $columns = [];
        while ($row = $query->fetch_assoc()) {
            $columns[$row['COLUMN_NAME']] = [
                'column_key' => $row['COLUMN_KEY'],
                'extra' => $row['EXTRA'],
                'column_type' => $row['COLUMN_TYPE'] ?? '',
                'is_nullable' => $row['IS_NULLABLE'] ?? 'YES',
                'column_default' => $row['COLUMN_DEFAULT'],
                'column_comment' => $row['COLUMN_COMMENT'] ?? '',
                'character_set_name' => $row['CHARACTER_SET_NAME'] ?? null,
                'collation_name' => $row['COLLATION_NAME'] ?? null
            ];
        }

        $stmt->close();

        return $columns;
    }

    private function getPrimaryKeyColumns(mysqli $connection, string $tableName): array
    {
        $sql = "SELECT COLUMN_NAME
                FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND COLUMN_KEY = 'PRI'
                ORDER BY ORDINAL_POSITION";

        $stmt = $connection->prepare($sql);
        $stmt->bind_param('s', $tableName);
        $stmt->execute();
        $query = $stmt->get_result();

        $primaryKeys = [];
        while ($row = $query->fetch_assoc()) {
            $primaryKeys[] = $row['COLUMN_NAME'];
        }

        $stmt->close();

        return $primaryKeys;
    }

    private function getUniqueKeyColumns(mysqli $connection, string $tableName): array
    {
        $sql = "SELECT INDEX_NAME, COLUMN_NAME, SEQ_IN_INDEX
                FROM information_schema.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = ?
                  AND NON_UNIQUE = 0
                  AND INDEX_NAME <> 'PRIMARY'
                ORDER BY INDEX_NAME, SEQ_IN_INDEX";

        $stmt = $connection->prepare($sql);
        $stmt->bind_param('s', $tableName);
        $stmt->execute();
        $query = $stmt->get_result();

        $uniqueIndexes = [];
        while ($row = $query->fetch_assoc()) {
            $indexName = $row['INDEX_NAME'];
            if (!isset($uniqueIndexes[$indexName])) {
                $uniqueIndexes[$indexName] = [];
            }

            $uniqueIndexes[$indexName][] = $row['COLUMN_NAME'];
        }

        $stmt->close();

        foreach ($uniqueIndexes as $columns) {
            if (!empty($columns)) {
                return $columns;
            }
        }

        return [];
    }

    private function resolveMatchColumns(
        mysqli $source,
        mysqli $target,
        string $tableName,
        array $commonColumns
    ): array {
        $sourcePrimaryKeys = $this->getPrimaryKeyColumns($source, $tableName);
        $targetPrimaryKeys = $this->getPrimaryKeyColumns($target, $tableName);
        $primaryKeys = array_values(array_intersect($sourcePrimaryKeys, $targetPrimaryKeys, $commonColumns));

        if (!empty($primaryKeys)) {
            return $primaryKeys;
        }

        $sourceUniqueKeys = $this->getUniqueKeyColumns($source, $tableName);
        $targetUniqueKeys = $this->getUniqueKeyColumns($target, $tableName);
        $uniqueKeys = array_values(array_intersect($sourceUniqueKeys, $targetUniqueKeys, $commonColumns));

        return $uniqueKeys;
    }

    private function fetchTargetRow(
        mysqli $target,
        string $tableName,
        array $columns,
        array $primaryKeys,
        array $row
    ): ?array {
        $selectSql = implode(', ', array_map([$this, 'quoteIdentifier'], $columns));
        $whereSql = [];
        $params = [];

        foreach ($primaryKeys as $primaryKey) {
            $whereSql[] = $this->quoteIdentifier($primaryKey) . ' = ?';
            $params[] = $row[$primaryKey] ?? null;
        }

        $sql = "SELECT {$selectSql} FROM " . $this->quoteIdentifier($tableName)
            . " WHERE " . implode(' AND ', $whereSql)
            . " LIMIT 1";

        $stmt = $target->prepare($sql);
        $this->bindParams($stmt, $params);
        $stmt->execute();
        $query = $stmt->get_result();
        $targetRow = $query->fetch_assoc() ?: null;
        $stmt->close();

        return $targetRow;
    }

    private function prefetchTargetRows(
        mysqli $target,
        string $tableName,
        array $columns,
        array $matchColumns
    ): array {
        if (empty($columns) || empty($matchColumns)) {
            return [];
        }

        $selectSql = implode(', ', array_map([$this, 'quoteIdentifier'], $columns));
        $query = $target->query(
            "SELECT {$selectSql} FROM " . $this->quoteIdentifier($tableName)
        );

        if (!$query) {
            throw new RuntimeException("Unable to preload target rows for {$tableName}: " . $target->error);
        }

        $rowMap = [];
        while ($row = $query->fetch_assoc()) {
            if (!$this->rowHasUsableMatchValues($row, $matchColumns)) {
                continue;
            }

            $rowMap[$this->buildRowKey($row, $matchColumns)] = $row;
        }

        return $rowMap;
    }

    private function insertRow(mysqli $target, string $tableName, array $columns, array $row): void
    {
        $columnSql = implode(', ', array_map([$this, 'quoteIdentifier'], $columns));
        $placeholderSql = implode(', ', array_fill(0, count($columns), '?'));
        $sql = "INSERT INTO " . $this->quoteIdentifier($tableName) . " ({$columnSql}) VALUES ({$placeholderSql})";

        $params = [];
        foreach ($columns as $columnName) {
            $params[] = $row[$columnName] ?? null;
        }

        $stmt = $target->prepare($sql);
        $this->bindParams($stmt, $params);

        if (!$stmt->execute()) {
            throw new RuntimeException("Insert failed for {$tableName}: " . $stmt->error);
        }

        $stmt->close();
    }

    private function updateRow(
        mysqli $target,
        string $tableName,
        array $columnsToUpdate,
        array $matchColumns,
        array $row
    ): void {
        $setSql = [];
        $whereSql = [];
        $params = [];

        foreach ($columnsToUpdate as $columnName) {
            $setSql[] = $this->quoteIdentifier($columnName) . ' = ?';
            $params[] = $row[$columnName] ?? null;
        }

        foreach ($matchColumns as $matchColumn) {
            $whereSql[] = $this->quoteIdentifier($matchColumn) . ' = ?';
            $params[] = $row[$matchColumn] ?? null;
        }

        $sql = "UPDATE " . $this->quoteIdentifier($tableName)
            . " SET " . implode(', ', $setSql)
            . " WHERE " . implode(' AND ', $whereSql);

        $stmt = $target->prepare($sql);
        $this->bindParams($stmt, $params);

        if (!$stmt->execute()) {
            throw new RuntimeException("Update failed for {$tableName}: " . $stmt->error);
        }

        $stmt->close();
    }

    private function getChangedColumns(
        array $sourceRow,
        array $targetRow,
        array $columnsToCompare,
        ?string $updatedAtColumn
    ): array {
        if (empty($columnsToCompare)) {
            return [];
        }

        if ($updatedAtColumn !== null && in_array($updatedAtColumn, $columnsToCompare, true)) {
            $sourceTimestamp = $this->toTimestamp($sourceRow[$updatedAtColumn] ?? null);
            $targetTimestamp = $this->toTimestamp($targetRow[$updatedAtColumn] ?? null);

            if ($sourceTimestamp !== null && $targetTimestamp !== null) {
                if ($sourceTimestamp < $targetTimestamp) {
                    return [];
                }
            }
        }

        $changedColumns = [];
        foreach ($columnsToCompare as $columnName) {
            $sourceValue = $sourceRow[$columnName] ?? null;

            if ($this->shouldSkipIncomingValue($sourceValue)) {
                continue;
            }

            if (!$this->valuesMatch($sourceValue, $targetRow[$columnName] ?? null)) {
                $changedColumns[] = $columnName;
            }
        }

        return $changedColumns;
    }

    private function valuesMatch($sourceValue, $targetValue): bool
    {
        if ($sourceValue === null && $targetValue === null) {
            return true;
        }

        return (string)$sourceValue === (string)$targetValue;
    }

    private function shouldSkipIncomingValue($value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value) && trim($value) === '') {
            return true;
        }

        return false;
    }

    private function findIncrementalColumn(array $columns): ?string
    {
        $preferredColumns = $this->config['options']['preferred_incremental_columns'] ?? [];

        foreach ($preferredColumns as $columnName) {
            if (in_array($columnName, $columns, true)) {
                return $columnName;
            }
        }

        return null;
    }

    private function findUpdatedAtColumn(array $columns): ?string
    {
        $preferredColumns = $this->config['options']['preferred_updated_at_columns'] ?? [];

        foreach ($preferredColumns as $columnName) {
            if (in_array($columnName, $columns, true)) {
                return $columnName;
            }
        }

        return null;
    }

    private function executeSelect(mysqli $connection, string $sql, array $params): mysqli_result
    {
        if (empty($params)) {
            $result = $connection->query($sql);
            if (!$result) {
                throw new RuntimeException('Query failed: ' . $connection->error);
            }
            return $result;
        }

        $stmt = $connection->prepare($sql);
        $this->bindParams($stmt, $params);
        $stmt->execute();

        return $stmt->get_result();
    }

    private function countCandidates(mysqli $connection, string $sql, array $params): int
    {
        if ($sql === '') {
            return 0;
        }

        if (empty($params)) {
            $query = $connection->query($sql);
            if (!$query) {
                return 0;
            }
            $row = $query->fetch_assoc();
            return (int)($row['total'] ?? 0);
        }

        $stmt = $connection->prepare($sql);
        $this->bindParams($stmt, $params);
        $stmt->execute();
        $query = $stmt->get_result();
        $row = $query->fetch_assoc();
        $stmt->close();

        return (int)($row['total'] ?? 0);
    }

    private function toTimestamp(?string $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : $timestamp;
    }

    private function createConnection(string $connectionName): mysqli
    {
        $connectionConfig = $this->config['connections'][$connectionName] ?? null;

        if (!$connectionConfig) {
            throw new RuntimeException("Missing sync connection config for {$connectionName}.");
        }

        foreach (['host', 'username', 'database'] as $requiredKey) {
            $value = trim((string)($connectionConfig[$requiredKey] ?? ''));
            if ($value === '' || stripos($value, 'YOUR_') === 0) {
                throw new RuntimeException(
                    "Please update config/sync_config.php with valid {$connectionName} database credentials first."
                );
            }
        }

        $mysqli = mysqli_init();
        $timeout = (int)($this->config['options']['connect_timeout'] ?? 10);
        $mysqli->options(MYSQLI_OPT_CONNECT_TIMEOUT, $timeout);

        $connected = $mysqli->real_connect(
            $connectionConfig['host'],
            $connectionConfig['username'],
            (string)($connectionConfig['password'] ?? ''),
            $connectionConfig['database'],
            (int)($connectionConfig['port'] ?? 3306)
        );

        if (!$connected) {
            throw new RuntimeException("Unable to connect to {$connectionName} database: " . mysqli_connect_error());
        }

        $mysqli->set_charset($connectionConfig['charset'] ?? 'utf8mb4');

        return $mysqli;
    }

    private function bindParams(mysqli_stmt $stmt, array $params): void
    {
        if (empty($params)) {
            return;
        }

        $types = str_repeat('s', count($params));
        $refs = [];

        foreach ($params as $index => $value) {
            $refs[$index] = &$params[$index];
        }

        $stmt->bind_param($types, ...$refs);
    }

    private function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    private function ensureSyncStateTableExists(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS `db_sync_state` (
            `direction` VARCHAR(50) NOT NULL,
            `table_name` VARCHAR(100) NOT NULL,
            `checkpoint_column` VARCHAR(100) NOT NULL,
            `last_synced_value` DATETIME DEFAULT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`direction`, `table_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        $this->localConnection->query($sql);
    }

    private function getLastSyncCheckpoint(string $direction, string $tableName): ?string
    {
        $stmt = $this->localConnection->prepare(
            "SELECT last_synced_value FROM db_sync_state WHERE direction = ? AND table_name = ? LIMIT 1"
        );
        $stmt->bind_param('ss', $direction, $tableName);
        $stmt->execute();
        $query = $stmt->get_result();
        $row = $query->fetch_assoc();
        $stmt->close();

        return $row['last_synced_value'] ?? null;
    }

    private function saveLastSyncCheckpoint(string $direction, string $tableName, string $columnName, string $checkpointValue): void
    {
        $stmt = $this->localConnection->prepare(
            "INSERT INTO db_sync_state (direction, table_name, checkpoint_column, last_synced_value)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE checkpoint_column = VALUES(checkpoint_column), last_synced_value = VALUES(last_synced_value)"
        );
        $stmt->bind_param('ssss', $direction, $tableName, $columnName, $checkpointValue);
        $stmt->execute();
        $stmt->close();
    }

    private function emitProgress(array $payload): void
    {
        if (is_callable($this->progressCallback)) {
            call_user_func($this->progressCallback, $payload);
        }
    }

    private function calculatePercent(int $processed, int $total, int $tableIndex, int $tableCount): int
    {
        if ($total > 0) {
            return max(0, min(100, (int)floor(($processed / $total) * 100)));
        }

        if ($tableCount > 0) {
            return max(0, min(100, (int)floor(($tableIndex / $tableCount) * 100)));
        }

        return 0;
    }

    private function maxTimestampValue(?string $current, ?string $candidate): ?string
    {
        if ($candidate === null || $candidate === '') {
            return $current;
        }

        if ($current === null || $current === '') {
            return $candidate;
        }

        return strtotime($candidate) > strtotime($current) ? $candidate : $current;
    }

    private function normalizeColumnSelection(array $selection): array
    {
        $normalized = [];

        foreach ($selection as $tableName => $columns) {
            $tableName = trim((string)$tableName);
            if ($tableName === '') {
                continue;
            }

            $normalized[$tableName] = [];

            if (!is_array($columns)) {
                continue;
            }

            foreach ($columns as $columnName) {
                $columnName = trim((string)$columnName);
                if ($columnName === '') {
                    continue;
                }

                $normalized[$tableName][] = $columnName;
            }

            $normalized[$tableName] = array_values(array_unique($normalized[$tableName]));
        }

        return $normalized;
    }

    private function resolveSelectedColumns(string $tableName, array $commonColumns, array $primaryKeys): array
    {
        if (!array_key_exists($tableName, $this->selectedColumnsByTable)) {
            return array_values(array_diff($commonColumns, $primaryKeys));
        }

        return array_values(array_intersect($commonColumns, $this->selectedColumnsByTable[$tableName]));
    }

    private function buildReadColumns(
        array $primaryKeys,
        array $selectedColumns,
        ?string $updatedAtColumn,
        ?string $incrementalColumn
    ): array {
        $readColumns = array_values(array_unique(array_merge($primaryKeys, $selectedColumns)));

        if ($updatedAtColumn !== null) {
            $readColumns[] = $updatedAtColumn;
        }

        if ($incrementalColumn !== null) {
            $readColumns[] = $incrementalColumn;
        }

        return array_values(array_unique($readColumns));
    }

    private function buildInsertColumns(
        array $commonColumns,
        array $matchColumns,
        array $sourceColumns,
        array $targetColumns
    ): array {
        $insertColumns = [];

        foreach ($commonColumns as $columnName) {
            if (!isset($sourceColumns[$columnName], $targetColumns[$columnName])) {
                continue;
            }

            $sourceExtra = strtolower((string)($sourceColumns[$columnName]['extra'] ?? ''));
            $targetExtra = strtolower((string)($targetColumns[$columnName]['extra'] ?? ''));
            $isMatchColumn = in_array($columnName, $matchColumns, true);

            if (!$isMatchColumn && (str_contains($sourceExtra, 'auto_increment') || str_contains($targetExtra, 'auto_increment'))) {
                continue;
            }

            $insertColumns[] = $columnName;
        }

        return $insertColumns;
    }

    private function resolveInsertColumnsForRow(array $insertColumns, array $matchColumns, array $row): array
    {
        $resolvedColumns = [];

        foreach ($insertColumns as $columnName) {
            $isMatchColumn = in_array($columnName, $matchColumns, true);
            $value = $row[$columnName] ?? null;

            if ($isMatchColumn || !$this->shouldSkipIncomingValue($value)) {
                $resolvedColumns[] = $columnName;
            }
        }

        return $resolvedColumns;
    }

    private function rowHasUsableMatchValues(array $row, array $matchColumns): bool
    {
        if (empty($matchColumns)) {
            return false;
        }

        foreach ($matchColumns as $columnName) {
            if ($this->shouldSkipIncomingValue($row[$columnName] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function buildRowKey(array $row, array $matchColumns): string
    {
        $parts = [];

        foreach ($matchColumns as $columnName) {
            $value = $row[$columnName] ?? null;
            $parts[] = $value === null ? '__NULL__' : (string)$value;
        }

        return implode("\x1F", $parts);
    }

    private function writeLog(array $summary): void
    {
        $logFile = $this->config['options']['log_file'] ?? null;

        if (!$logFile) {
            return;
        }

        $lines = [];
        $lines[] = str_repeat('=', 80);
        $lines[] = '[' . date('Y-m-d H:i:s') . '] ' . strtoupper($summary['direction']) . ' triggered by ' . ($summary['triggered_by'] ?: 'unknown');
        $lines[] = 'Started: ' . $summary['started_at'];
        $lines[] = 'Finished: ' . $summary['finished_at'];
        $lines[] = 'Summary: inserted=' . $summary['totals']['inserted']
            . ', updated=' . $summary['totals']['updated']
            . ', skipped=' . $summary['totals']['skipped']
            . ', failed=' . $summary['totals']['failed']
            . ', processed=' . ($summary['totals']['processed'] ?? 0)
            . ', total_candidates=' . ($summary['totals']['total_candidates'] ?? 0);

        foreach ($summary['tables'] as $table) {
            $lines[] = 'Table ' . $table['table']
                . ': mode=' . ($table['mode'] ?? 'unknown')
                . ': inserted=' . $table['inserted']
                . ', updated=' . $table['updated']
                . ', skipped=' . $table['skipped']
                . ', failed=' . $table['failed']
                . ', processed=' . ($table['processed'] ?? 0)
                . ', candidate_count=' . ($table['candidate_count'] ?? 0);

            foreach ($table['notes'] as $note) {
                $lines[] = '  note: ' . $note;
            }

            foreach (array_slice($table['errors'], 0, 5) as $error) {
                $lines[] = '  error: ' . $error;
            }
        }

        $lines[] = '';

        $logDirectory = dirname($logFile);
        if (!is_dir($logDirectory)) {
            mkdir($logDirectory, 0777, true);
        }

        file_put_contents($logFile, implode(PHP_EOL, $lines) . PHP_EOL, FILE_APPEND);
    }
}
