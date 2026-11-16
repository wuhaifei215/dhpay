<?php
//执行命令
//nohup /www/server/php/72/bin/php \
//  /www/wwwroot/dhpay/tools/export_pakistan_wttklist_types.php \
//  --config=/www/wwwroot/dhpay/api/Application/Common/Conf/db.php \
//  --from=2026-08-01 \
//  --to=2026-11-15 \
//  --output=/www/backup/pakistan-wttklist-export-20260801-20261115 \
//  --execute \
//  >/www/backup/wttklist-export.log 2>&1 &

//查看进度
//tail -f /www/backup/wttklist-export.log

//出现以下内容代表全部完成
//database extraction finished
//complete: ... CSV file(s)

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

umask(0077);

const DEFAULT_FROM = '2026-08-01';
const DEFAULT_TO = '2026-11-15';
const DEFAULT_ID_SPAN = 5000;
const DEFAULT_SLEEP_MS = 500;
const DEFAULT_QUERY_TIMEOUT_MS = 5000;
const DEFAULT_MAX_THREADS_RUNNING = 8;
const DEFAULT_MAX_PAUSE_SECONDS = 900;
const DEFAULT_MIN_FREE_GB = 20;
const DATA_ROWS_PER_FILE = 1048575;
const EXPORT_COLUMNS = ['cldatetime', 'userid', 'bankfullname', 'banknumber', 'type', 'tkmoney'];
const REQUIRED_COLUMNS = ['id', 'cldatetime', 'userid', 'bankfullname', 'banknumber', 'type', 'tkmoney'];
const EXPORT_TYPES = ['wallet'];

function logMessage(string $message): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL);
}

function fail(string $message, int $exitCode = 1): void
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit($exitCode);
}

function usage(): void
{
    echo <<<'TEXT'
Usage:
  php tools/export_pakistan_wttklist_types.php \
    --config=/www/wwwroot/dhpay/api/Application/Common/Conf/db.php \
    --from=2026-08-01 \
    --to=2026-11-15 \
    --output=/www/backup/pakistan-wttklist-export-20260801-20261115 \
    --execute

Options:
  --config=PATH              ThinkPHP db.php path
  --from=YYYY-MM-DD          First daily table (default: 2026-08-01)
  --to=YYYY-MM-DD            Last daily table (default: 2026-11-15)
  --output=PATH              Export directory; required
  --id-span=5000             Primary-key IDs per query
  --sleep-ms=500             Delay after each query
  --query-timeout-ms=5000    MySQL SELECT timeout
  --max-threads-running=8    Pause while server exceeds this value
  --max-pause-seconds=900    Stop if the server stays busy this long
  --min-free-gb=20           Minimum free disk space
  --resume                   Resume the same output directory
  --execute                  Required safety switch
  --help                     Show help
TEXT;
    echo PHP_EOL;
}

function intOption(array $options, string $name, int $default, int $min, int $max): int
{
    if (!isset($options[$name])) {
        return $default;
    }
    $raw = (string) $options[$name];
    if (!preg_match('/^\d+$/', $raw)) {
        fail("--{$name} must be an integer");
    }
    $value = (int) $raw;
    if ($value < $min || $value > $max) {
        fail("--{$name} must be between {$min} and {$max}");
    }
    return $value;
}

function dateOption(array $options, string $name, string $default): DateTimeImmutable
{
    $raw = isset($options[$name]) ? (string) $options[$name] : $default;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))) {
        fail("--{$name} must be a valid YYYY-MM-DD date");
    }
    return $date;
}

function dailyPartitions(DateTimeImmutable $from, DateTimeImmutable $to): array
{
    if ($to < $from) {
        fail('--to cannot be earlier than --from');
    }
    if ($from->format('Y') !== $to->format('Y')) {
        fail('the MMDD table suffix cannot cross a calendar year');
    }
    if ((int) $from->diff($to)->format('%a') > 366) {
        fail('date range is too large');
    }

    $partitions = [];
    for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
        $partitions[] = [
            'date' => $day->format('Y-m-d'),
            'month' => $day->format('Y-m'),
            'table' => 'pay_wttklist' . $day->format('md'),
        ];
    }
    return $partitions;
}

function loadDatabaseConfig(string $path): array
{
    if (!is_file($path)) {
        fail("database config not found: {$path}");
    }
    $loaded = include $path;
    if (!is_array($loaded)) {
        fail('database config must return an array');
    }

    $config = [
        'host' => $loaded['DB_HOST'] ?? null,
        'port' => $loaded['DB_PORT'] ?? 3306,
        'database' => $loaded['DB_NAME'] ?? null,
        'username' => $loaded['DB_USER'] ?? null,
        'password' => $loaded['DB_PWD'] ?? null,
    ];
    foreach (['host', 'database', 'username', 'password'] as $key) {
        if (!is_scalar($config[$key]) || (string) $config[$key] === '') {
            fail("database config is missing {$key}");
        }
    }
    if (!preg_match('/^\d+$/', (string) $config['port'])) {
        fail('database port is invalid');
    }
    return $config;
}

function connectDatabase(array $config): PDO
{
    $lastError = null;
    foreach (array_map('trim', explode(',', (string) $config['host'])) as $host) {
        if ($host === '') {
            continue;
        }
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $host,
            (int) $config['port'],
            $config['database']
        );
        try {
            $pdo = new PDO($dsn, (string) $config['username'], (string) $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
            ]);
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $pdo->exec('SET SESSION TRANSACTION READ ONLY');
            logMessage('connected to configured database host ' . $host);
            return $pdo;
        } catch (Throwable $e) {
            $lastError = $e;
        }
    }
    fail('database connection failed for every configured host' . ($lastError ? ': ' . $lastError->getMessage() : ''));
}
function fetchOne(PDO $pdo, string $sql): array
{
    $statement = $pdo->query($sql);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    $statement->closeCursor();
    return is_array($row) ? $row : [];
}

function quoteIdentifier(string $identifier): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
        fail('unsafe SQL identifier');
    }
    return '`' . $identifier . '`';
}

function validateTables(PDO $pdo, string $database, array $partitions): array
{
    $tableNames = array_column($partitions, 'table');
    $placeholders = implode(',', array_fill(0, count($tableNames), '?'));

    $statement = $pdo->prepare(
        'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS '
        . "WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ({$placeholders})"
    );
    $statement->execute(array_merge([$database], $tableNames));
    $columns = [];
    while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
        $columns[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
    }
    $statement->closeCursor();

    $statement = $pdo->prepare(
        'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.STATISTICS '
        . "WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ({$placeholders}) "
        . "AND INDEX_NAME = 'PRIMARY' ORDER BY TABLE_NAME, SEQ_IN_INDEX"
    );
    $statement->execute(array_merge([$database], $tableNames));
    $primaryKeys = [];
    while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
        $primaryKeys[$row['TABLE_NAME']][] = $row['COLUMN_NAME'];
    }
    $statement->closeCursor();

    $validated = [];
    foreach ($partitions as $partition) {
        $table = $partition['table'];
        if (!isset($columns[$table])) {
            fail("required table is missing: {$table}");
        }
        $missing = array_values(array_diff(REQUIRED_COLUMNS, $columns[$table]));
        if ($missing) {
            fail("{$table} is missing columns: " . implode(', ', $missing));
        }
        if (($primaryKeys[$table] ?? []) !== ['id']) {
            fail("{$table} must have PRIMARY KEY (id)");
        }

        $quotedTable = quoteIdentifier($table);
        $bounds = fetchOne(
            $pdo,
            "SELECT /*+ MAX_EXECUTION_TIME(5000) */ MIN(id) AS min_id, MAX(id) AS max_id FROM {$quotedTable}"
        );
        $partition['min_id'] = $bounds['min_id'] === null ? null : (int) $bounds['min_id'];
        $partition['max_id'] = $bounds['max_id'] === null ? null : (int) $bounds['max_id'];
        $validated[] = $partition;
    }
    return $validated;
}

function globalStatus(PDO $pdo, string $name): int
{
    if (!preg_match('/^[A-Za-z_]+$/', $name)) {
        fail('invalid MySQL status name');
    }
    $row = fetchOne($pdo, "SHOW GLOBAL STATUS LIKE '{$name}'");
    if (!isset($row['Value'])) {
        fail("cannot read MySQL status {$name}");
    }
    return (int) $row['Value'];
}

function waitForLowLoad(PDO $pdo, int $maxThreads, int $maxPauseSeconds): void
{
    $started = time();
    $lastNotice = 0;
    while (true) {
        $threads = globalStatus($pdo, 'Threads_running');
        $lockWaits = globalStatus($pdo, 'Innodb_row_lock_current_waits');
        if ($threads <= $maxThreads && $lockWaits === 0) {
            return;
        }
        if (time() - $started >= $maxPauseSeconds) {
            fail("database stayed busy for {$maxPauseSeconds} seconds; export stopped safely");
        }
        if (time() - $lastNotice >= 30) {
            logMessage("database busy, paused: Threads_running={$threads}, row_lock_waits={$lockWaits}");
            $lastNotice = time();
        }
        sleep(5);
    }
}

function ensureDirectory(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
        fail("cannot create directory: {$path}");
    }
}

function assertFreeDisk(string $path, int $minimumGb): void
{
    $free = disk_free_space($path);
    if ($free === false || $free < $minimumGb * 1024 * 1024 * 1024) {
        fail("free disk space is below {$minimumGb} GB");
    }
}

function writeJsonAtomically(string $path, array $data): void
{
    $temporary = $path . '.tmp-' . getmypid();
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false || file_put_contents($temporary, $json . PHP_EOL, LOCK_EX) === false) {
        fail("cannot write {$path}");
    }
    if (is_file($path) && !unlink($path)) {
        fail("cannot replace {$path}");
    }
    if (!rename($temporary, $path)) {
        fail("cannot finalize {$path}");
    }
}

function loadManifest(string $path): ?array
{
    if (!is_file($path)) {
        return null;
    }
    $manifest = json_decode((string) file_get_contents($path), true);
    if (!is_array($manifest)) {
        fail('manifest.json is invalid');
    }
    return $manifest;
}

function chunkPath(string $outputRoot, array $partition, int $startId, int $endId): string
{
    return $outputRoot . DIRECTORY_SEPARATOR . 'chunks' . DIRECTORY_SEPARATOR
        . $partition['month'] . DIRECTORY_SEPARATOR . $partition['table'] . DIRECTORY_SEPARATOR
        . sprintf('%012d-%012d.jsonl.gz', $startId, $endId);
}

function validateChunk(string $path): int
{
    $gzip = gzopen($path, 'rb');
    if ($gzip === false) {
        fail("cannot read checkpoint: {$path}");
    }
    $rows = 0;
    while (!gzeof($gzip)) {
        $line = gzgets($gzip);
        if ($line === false || trim($line) === '') {
            continue;
        }
        $row = json_decode($line, true);
        if (!is_array($row) || count($row) !== count(EXPORT_COLUMNS)) {
            gzclose($gzip);
            fail("invalid checkpoint: {$path}");
        }
        ++$rows;
    }
    gzclose($gzip);
    return $rows;
}

function exportChunk(
    PDO $pdo,
    string $path,
    string $table,
    int $startId,
    int $endId,
    int $queryTimeoutMs
): int {
    ensureDirectory(dirname($path));
    $temporary = $path . '.tmp-' . getmypid();
    $gzip = gzopen($temporary, 'wb6');
    if ($gzip === false) {
        fail("cannot create checkpoint: {$temporary}");
    }

    $typePlaceholders = implode(',', array_fill(0, count(EXPORT_TYPES), '?'));
    $sql = sprintf(
        'SELECT /*+ MAX_EXECUTION_TIME(%d) */ %s FROM %s FORCE INDEX (PRIMARY) '
        . 'WHERE id BETWEEN ? AND ? AND type IN (%s) ORDER BY id',
        $queryTimeoutMs,
        implode(',', array_map('quoteIdentifier', EXPORT_COLUMNS)),
        quoteIdentifier($table),
        $typePlaceholders
    );
    $statement = $pdo->prepare($sql);
    $rows = 0;
    try {
        $statement->execute(array_merge([$startId, $endId], EXPORT_TYPES));
        while (($row = $statement->fetch(PDO::FETCH_NUM)) !== false) {
            $json = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false || gzwrite($gzip, $json . "\n") === false) {
                throw new RuntimeException('failed writing checkpoint');
            }
            ++$rows;
        }
        $statement->closeCursor();
        gzclose($gzip);
        if (!rename($temporary, $path)) {
            throw new RuntimeException('failed finalizing checkpoint');
        }
    } catch (Throwable $e) {
        $statement->closeCursor();
        if (is_resource($gzip)) {
            gzclose($gzip);
        }
        if (is_file($temporary)) {
            unlink($temporary);
        }
        throw $e;
    }
    return $rows;
}

function csvLine(array $values): string
{
    $result = [];
    foreach ($values as $value) {
        $text = $value === null ? '' : (string) $value;
        $result[] = '"' . str_replace('"', '""', $text) . '"';
    }
    return implode(',', $result) . "\r\n";
}

function mergeMonthlyFiles(array $partitions, string $outputRoot, int $minimumFreeGb): array
{
    $months = [];
    foreach ($partitions as $partition) {
        $months[$partition['month']][] = $partition;
    }

    $finalRoot = $outputRoot . DIRECTORY_SEPARATOR . 'final';
    if (is_dir($finalRoot)) {
        fail('final output already exists; refusing to overwrite it');
    }
    $buildRoot = $outputRoot . DIRECTORY_SEPARATOR . 'final.build-' . getmypid();
    ensureDirectory($buildRoot);
    $results = [];

    foreach ($months as $month => $monthPartitions) {
        $partNumber = 1;
        $rowsInPart = 0;
        $handle = null;
        $path = '';

        $openPart = function () use (
            &$handle,
            &$path,
            &$rowsInPart,
            &$partNumber,
            $buildRoot,
            $month
        ): void {
            $path = $buildRoot . DIRECTORY_SEPARATOR
                . sprintf('pakistan_wttklist_types_%s_part%03d.csv', $month, $partNumber);
            $handle = fopen($path, 'xb');
            if ($handle === false) {
                fail("cannot create CSV: {$path}");
            }
            fwrite($handle, "\xEF\xBB\xBF");
            fwrite($handle, csvLine(['日期', '商户', '名字', '账号', '数据类型', '金额']));
            $rowsInPart = 0;
        };

        $closePart = function () use (
            &$handle,
            &$path,
            &$rowsInPart,
            &$partNumber,
            &$results,
            $month
        ): void {
            if (!is_resource($handle)) {
                return;
            }
            fflush($handle);
            fclose($handle);
            $hash = hash_file('sha256', $path);
            if ($hash === false) {
                fail("cannot hash CSV: {$path}");
            }
            $results[] = [
                'month' => $month,
                'part' => $partNumber,
                'rows' => $rowsInPart,
                'file' => 'final/' . basename($path),
                'sha256' => $hash,
            ];
            $handle = null;
            ++$partNumber;
        };

        $openPart();
        foreach ($monthPartitions as $partition) {
            $directory = $outputRoot . DIRECTORY_SEPARATOR . 'chunks' . DIRECTORY_SEPARATOR
                . $partition['month'] . DIRECTORY_SEPARATOR . $partition['table'];
            $chunks = glob($directory . DIRECTORY_SEPARATOR . '*.jsonl.gz') ?: [];
            sort($chunks, SORT_STRING);
            foreach ($chunks as $chunk) {
                assertFreeDisk($outputRoot, $minimumFreeGb);
                $gzip = gzopen($chunk, 'rb');
                if ($gzip === false) {
                    fail("cannot read checkpoint: {$chunk}");
                }
                while (!gzeof($gzip)) {
                    $line = gzgets($gzip);
                    if ($line === false || trim($line) === '') {
                        continue;
                    }
                    $row = json_decode($line, true);
                    if (!is_array($row) || count($row) !== count(EXPORT_COLUMNS)) {
                        gzclose($gzip);
                        fail("invalid checkpoint row: {$chunk}");
                    }
                    if ($rowsInPart >= DATA_ROWS_PER_FILE) {
                        $closePart();
                        $openPart();
                    }
                    if (fwrite($handle, csvLine($row)) === false) {
                        gzclose($gzip);
                        fail("cannot write CSV: {$path}");
                    }
                    ++$rowsInPart;
                }
                gzclose($gzip);
            }
        }
        $closePart();
    }

    if (!rename($buildRoot, $finalRoot)) {
        fail('cannot finalize monthly CSV directory');
    }
    return $results;
}

$options = getopt('', [
    'help', 'config:', 'from:', 'to:', 'output:', 'id-span:', 'sleep-ms:',
    'query-timeout-ms:', 'max-threads-running:', 'max-pause-seconds:',
    'min-free-gb:', 'resume', 'execute',
]);

if (isset($options['help'])) {
    usage();
    exit(0);
}
if (!isset($options['execute'])) {
    usage();
    fail('--execute is required');
}
if (!isset($options['output']) || trim((string) $options['output']) === '') {
    fail('--output is required');
}

$projectRoot = dirname(__DIR__);
$configPath = isset($options['config'])
    ? (string) $options['config']
    : $projectRoot . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR
    . 'Application' . DIRECTORY_SEPARATOR . 'Common' . DIRECTORY_SEPARATOR . 'Conf'
    . DIRECTORY_SEPARATOR . 'db.php';
$from = dateOption($options, 'from', DEFAULT_FROM);
$to = dateOption($options, 'to', DEFAULT_TO);
$partitions = dailyPartitions($from, $to);
$outputRoot = rtrim((string) $options['output'], "\\/");
$idSpan = intOption($options, 'id-span', DEFAULT_ID_SPAN, 100, 100000);
$sleepMs = intOption($options, 'sleep-ms', DEFAULT_SLEEP_MS, 0, 60000);
$queryTimeoutMs = intOption($options, 'query-timeout-ms', DEFAULT_QUERY_TIMEOUT_MS, 1000, 60000);
$maxThreads = intOption($options, 'max-threads-running', DEFAULT_MAX_THREADS_RUNNING, 1, 1000);
$maxPauseSeconds = intOption($options, 'max-pause-seconds', DEFAULT_MAX_PAUSE_SECONDS, 30, 86400);
$minimumFreeGb = intOption($options, 'min-free-gb', DEFAULT_MIN_FREE_GB, 1, 10000);
$resume = isset($options['resume']);

ensureDirectory($outputRoot);
assertFreeDisk($outputRoot, $minimumFreeGb);
$manifestPath = $outputRoot . DIRECTORY_SEPARATOR . 'manifest.json';
$manifest = loadManifest($manifestPath);
if ($manifest !== null && !$resume) {
    fail('manifest already exists; add --resume or use a new output directory');
}
if ($manifest === null) {
    $existing = array_values(array_diff(scandir($outputRoot) ?: [], ['.', '..']));
    if ($existing) {
        fail('new export output directory must be empty');
    }
}

$lock = fopen($outputRoot . DIRECTORY_SEPARATOR . '.export.lock', 'c+');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fail('another export process is using this output directory');
}

try {
    $databaseConfig = loadDatabaseConfig($configPath);
    logMessage('connecting to Pakistan database with a read-only session');
    $pdo = connectDatabase($databaseConfig);
    $server = fetchOne(
        $pdo,
        'SELECT @@hostname AS hostname, @@port AS port, @@version AS version, CONNECTION_ID() AS connection_id'
    );
    logMessage(sprintf(
        'connected: %s:%s MySQL %s, connection_id=%s',
        $server['hostname'] ?? '?',
        $server['port'] ?? '?',
        $server['version'] ?? '?',
        $server['connection_id'] ?? '?'
    ));

    logMessage('validating  daily tables, columns, primary keys, and ID bounds');
    $currentPartitions = validateTables($pdo, (string) $databaseConfig['database'], $partitions);

    if ($manifest === null) {
        $manifest = [
            'format_version' => 1,
            'state' => 'extracting',
            'created_at' => gmdate('c'),
            'completed_at' => null,
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'id_span' => $idSpan,
            'types' => EXPORT_TYPES,
            'partitions' => $currentPartitions,
            'progress' => [],
            'final_files' => [],
        ];
        writeJsonAtomically($manifestPath, $manifest);
        $partitions = $currentPartitions;
    } else {
        if (($manifest['from'] ?? null) !== $from->format('Y-m-d')
            || ($manifest['to'] ?? null) !== $to->format('Y-m-d')
            || (int) ($manifest['id_span'] ?? 0) !== $idSpan) {
            fail('resume parameters do not match manifest.json');
        }
        if (($manifest['state'] ?? null) === 'complete') {
            logMessage('export is already complete');
            exit(0);
        }
        $partitions = $manifest['partitions'];
    }

    foreach ($partitions as $partition) {
        if ($partition['min_id'] === null || $partition['max_id'] === null) {
            logMessage($partition['table'] . ': empty');
            continue;
        }
        $lastCompleted = isset($manifest['progress'][$partition['table']])
            ? (int) $manifest['progress'][$partition['table']]
            : ((int) $partition['min_id'] - 1);

        for ($startId = (int) $partition['min_id']; $startId <= (int) $partition['max_id']; $startId += $idSpan) {
            $endId = min($startId + $idSpan - 1, (int) $partition['max_id']);
            $checkpoint = chunkPath($outputRoot, $partition, $startId, $endId);
            if ($lastCompleted >= $endId) {
                if (!is_file($checkpoint)) {
                    fail("checkpoint required by manifest is missing: {$checkpoint}");
                }
                continue;
            }

            if (is_file($checkpoint)) {
                $rowCount = validateChunk($checkpoint);
                logMessage("recovered checkpoint {$partition['table']} IDs {$startId}-{$endId}: {$rowCount} rows");
            } else {
                assertFreeDisk($outputRoot, $minimumFreeGb);
                waitForLowLoad($pdo, $maxThreads, $maxPauseSeconds);
                $startedAt = microtime(true);
                $rowCount = exportChunk(
                    $pdo,
                    $checkpoint,
                    $partition['table'],
                    $startId,
                    $endId,
                    $queryTimeoutMs
                );
                logMessage(sprintf(
                    '%s IDs %d-%d: %d rows in %.2fs',
                    $partition['table'],
                    $startId,
                    $endId,
                    $rowCount,
                    microtime(true) - $startedAt
                ));
            }

            $manifest['progress'][$partition['table']] = $endId;
            writeJsonAtomically($manifestPath, $manifest);
            $lastCompleted = $endId;
            if ($sleepMs > 0) {
                usleep($sleepMs * 1000);
            }
        }
    }

    $manifest['state'] = 'merging';
    writeJsonAtomically($manifestPath, $manifest);
    $pdo = null;
    logMessage('database extraction finished; database connection closed; merging monthly CSV files');
    $manifest['final_files'] = mergeMonthlyFiles($partitions, $outputRoot, $minimumFreeGb);
    $manifest['state'] = 'complete';
    $manifest['completed_at'] = gmdate('c');
    writeJsonAtomically($manifestPath, $manifest);
    logMessage('complete: ' . count($manifest['final_files']) . ' CSV file(s)');
} catch (Throwable $e) {
    fail('export stopped safely and can be resumed: ' . $e->getMessage());
} finally {
    if (is_resource($lock)) {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}







