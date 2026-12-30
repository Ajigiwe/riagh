<?php
declare(strict_types=1);

/**
 * riagh — Backup, restore & data-wipe engine.
 *
 * Backups are portable ZIP archives stored under storage/backups/ (web-blocked):
 *   manifest.json  — metadata & row counts
 *   database.json  — all application tables (works across MySQL & SQLite)
 *   media/...      - uploaded product, review, popup & hero media
 *   config/...     — runtime config files (optional restore)
 *   data/...       — committed seed JSON snapshots (reference only)
 *   legacy/...     — legacy JSONL / SQL dump snapshots (reference only)
 *
 * Restores and wipes always create a safety backup first. A file lock prevents
 * overlapping backup, restore or wipe operations.
 */

const RIAGH_BACKUP_FORMAT      = 'riagh-backup-v1';
const RIAGH_BACKUP_KEEP        = 20;
const RIAGH_BACKUP_MAX_UPLOAD  = 52428800;   // 50 MB uploaded archive
const RIAGH_BACKUP_MAX_TOTAL   = 314572800;  // 300 MB uncompressed archive cap
const RIAGH_BACKUP_MAX_ENTRIES = 5000;

function backup_dir(string $root): string
{
    return rtrim($root, '/\\') . '/storage/backups';
}

/**
 * Known application tables. Column order is also the canonical backup order.
 *
 * @return array<string, array{label: string, columns: list<string>, order_by: list<string>}>
 */
function backup_table_defs(): array
{
    return [
        'settings' => [
            'label'    => 'Storefront content & settings',
            'columns'  => ['key', 'value_json', 'updated_at'],
            'order_by' => ['key'],
        ],
        'products' => [
            'label'    => 'Products',
            'columns'  => ['slug', 'name', 'category', 'price', 'compare_at_price', 'featured', 'featured_rank', 'sort_order', 'data_json', 'updated_at'],
            'order_by' => ['sort_order', 'slug'],
        ],
        'orders' => [
            'label'    => 'Orders',
            'columns'  => ['reference', 'customer_id', 'phone_key', 'status', 'total', 'data_json', 'created_at', 'updated_at'],
            'order_by' => ['id'],
        ],
        'customers' => [
            'label'    => 'Customer accounts',
            'columns'  => ['id', 'name', 'phone', 'phone_key', 'password_hash', 'created_at'],
            'order_by' => ['created_at', 'id'],
        ],
        'messages' => [
            'label'    => 'Contact messages',
            'columns'  => ['status', 'data_json', 'created_at'],
            'order_by' => ['id'],
        ],
        'wholesale' => [
            'label'    => 'Wholesale enquiries',
            'columns'  => ['status', 'data_json', 'created_at'],
            'order_by' => ['id'],
        ],
        'admins' => [
            'label'    => 'Admin accounts',
            'columns'  => ['username', 'display_name', 'password_hash', 'role', 'permissions_json', 'updated_at'],
            'order_by' => ['username'],
        ],
    ];
}

function backup_q(string $ident): string
{
    return db_is_mysql()
        ? '`' . str_replace('`', '``', $ident) . '`'
        : '"' . str_replace('"', '""', $ident) . '"';
}

function backup_table_counts(?PDO $pdo = null): array
{
    $pdo    = $pdo ?? db();
    $counts = [];
    foreach (array_keys(backup_table_defs()) as $table) {
        try {
            $counts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM ' . backup_q($table))->fetchColumn();
        } catch (Throwable $e) {
            $counts[$table] = 0;
        }
    }
    return $counts;
}

function backup_ensure_dir(string $root): array
{
    $dir = backup_dir($root);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Could not create storage/backups.'];
    }
    if (!is_writable($dir)) {
        return ['ok' => false, 'error' => 'storage/backups is not writable.'];
    }
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents(
            $ht,
            "# Block direct web access to backups.\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
        );
    }
    return ['ok' => true, 'dir' => $dir];
}

function backup_atomic_write(string $file, string $contents, int $mode = 0644): bool
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $contents, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, $mode);
    if (!@rename($tmp, $file)) {
        @unlink($file);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
    }
    return true;
}

function backup_log(string $root, array $entry): void
{
    $file = rtrim($root, '/\\') . '/storage/backup.log';
    $entry['at'] = (string) ($entry['at'] ?? date('c'));
    $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($line === false) {
        return;
    }
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function backup_read_log(string $root, int $limit = 15): array
{
    $file = rtrim($root, '/\\') . '/storage/backup.log';
    if (!is_file($file)) {
        return [];
    }
    $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return [];
    }
    $rows = [];
    foreach (array_reverse($lines) as $line) {
        $row = json_decode($line, true);
        if (!is_array($row)) {
            continue;
        }
        $rows[] = $row;
        if (count($rows) >= $limit) {
            break;
        }
    }
    return $rows;
}

function backup_acquire_lock(string $root)
{
    $storage = rtrim($root, '/\\') . '/storage';
    if (!is_dir($storage) && !@mkdir($storage, 0775, true) && !is_dir($storage)) {
        return null;
    }
    $fh = @fopen($storage . '/backup.lock', 'c+');
    if (!$fh) {
        return null;
    }
    if (!@flock($fh, LOCK_EX | LOCK_NB)) {
        @fclose($fh);
        return null;
    }
    return $fh;
}

function backup_release_lock($fh): void
{
    if (is_resource($fh)) {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
}

function backup_walk_files(string $absDir, string $root, array &$out): void
{
    if (!is_dir($absDir) || is_link($absDir)) {
        return;
    }
    $rootLen = strlen(rtrim($root, '/\\')) + 1;
    foreach (@scandir($absDir) ?: [] as $item) {
        if ($item === '.' || $item === '..' || in_array($item, ['.gitkeep', '.DS_Store', 'Thumbs.db', 'desktop.ini'], true)) {
            continue;
        }
        $abs = $absDir . '/' . $item;
        if (is_link($abs)) {
            continue;
        }
        if (is_dir($abs)) {
            backup_walk_files($abs, $root, $out);
            continue;
        }
        if (is_file($abs)) {
            $rel = str_replace('\\', '/', substr($abs, $rootLen));
            if (backup_safe_rel($rel)) {
                $out[] = $rel;
            }
        }
    }
}

function backup_safe_rel(string $rel): bool
{
    if ($rel === '' || str_contains($rel, "\0") || str_contains($rel, '\\')) {
        return false;
    }
    if (str_starts_with($rel, '/') || preg_match('#^[A-Za-z]:/#', $rel)) {
        return false;
    }
    foreach (explode('/', $rel) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
    }
    return true;
}

function backup_collect_files(string $root): array
{
    $root = rtrim($root, '/\\');
    $files = ['media' => [], 'configs' => [], 'data' => [], 'legacy' => []];

    foreach (['assets/img/products/uploads', 'assets/img/popup', 'assets/img/hero', 'assets/img/reviews'] as $dir) {
        backup_walk_files($root . '/' . $dir, $root, $files['media']);
    }
    $files['media'] = array_values(array_unique($files['media']));
    sort($files['media']);

    foreach (['deploy/config.php', 'storage/db.config.php', 'storage/sms.config.php', 'storage/paystack.config.php', 'storage/admin.json'] as $rel) {
        if (is_file($root . '/' . $rel)) {
            $files['configs'][] = $rel;
        }
    }
    foreach (glob($root . '/data/*.json') ?: [] as $abs) {
        if (is_file($abs)) {
            $files['data'][] = 'data/' . basename($abs);
        }
    }
    sort($files['data']);
    foreach (['storage/orders.json', 'storage/customers.json', 'storage/messages.json', 'storage/wholesale.json', 'storage/seed-mysql.sql'] as $rel) {
        if (is_file($root . '/' . $rel)) {
            $files['legacy'][] = $rel;
        }
    }
    return $files;
}

function backup_default_file_data(string $root, string $key): array
{
    $path = rtrim($root, '/\\') . '/data/' . $key . '.json';
    if (!is_file($path)) {
        return [];
    }
    $data = json_decode((string) @file_get_contents($path), true);
    return is_array($data) ? $data : [];
}

function backup_sanitize_default(string $root, string $key, array $data): array
{
    if ($key === 'popup' && !empty($data['image']) && is_string($data['image']) && str_starts_with($data['image'], 'assets/img/popup/')) {
        if (!is_file(rtrim($root, '/\\') . '/' . $data['image'])) {
            $data['image'] = '';
        }
    }
    return $data;
}

function backup_snapshot_database(PDO $pdo = null): array
{
    $pdo    = $pdo ?? db();
    $tables = [];
    foreach (backup_table_defs() as $table => $def) {
        $cols = $def['columns'];
        $sql  = 'SELECT ' . implode(', ', array_map('backup_q', $cols)) . ' FROM ' . backup_q($table);
        if (!empty($def['order_by'])) {
            $sql .= ' ORDER BY ' . implode(', ', array_map('backup_q', $def['order_by']));
        }
        $rows  = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $clean = [];
        foreach ($rows as $row) {
            $item = [];
            foreach ($cols as $col) {
                $value = $row[$col] ?? null;
                $item[$col] = $value === null ? null : (string) $value;
            }
            $clean[] = $item;
        }
        $tables[$table] = ['columns' => $cols, 'rows' => $clean];
    }
    return ['driver' => db_driver(), 'tables' => $tables];
}

function backup_counts_summary(array $counts): string
{
    $labels = [
        'settings'  => 'settings rows',
        'products'  => 'products',
        'orders'    => 'orders',
        'customers' => 'customers',
        'messages'  => 'messages',
        'wholesale' => 'wholesale enquiries',
        'admins'    => 'admin accounts',
    ];
    $parts = [];
    foreach ($labels as $key => $label) {
        if (!array_key_exists($key, $counts)) {
            continue;
        }
        $n = (int) $counts[$key];
        $parts[] = $n . ' ' . $label;
    }
    return implode(', ', $parts);
}

function backup_format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

function backup_safe_entry_name(string $name): bool
{
    if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\')) {
        return false;
    }
    $check = rtrim($name, '/');
    if ($check === '' || str_starts_with($check, '/') || preg_match('#^[A-Za-z]:#', $check)) {
        return false;
    }
    foreach (explode('/', $check) as $segment) {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            return false;
        }
    }
    return true;
}

function backup_read_manifest(string $zipPath): array
{
    if (!is_file($zipPath) || !class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Backup archive is unreadable.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'error' => 'Could not open backup archive.'];
    }
    try {
        $stat = $zip->statName('manifest.json');
        if (!is_array($stat) || (int) ($stat['size'] ?? 0) > 1048576) {
            return ['ok' => false, 'error' => 'Backup manifest is missing.'];
        }
        $raw = $zip->getFromName('manifest.json');
        $manifest = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($manifest) || ($manifest['format'] ?? '') !== RIAGH_BACKUP_FORMAT) {
            return ['ok' => false, 'error' => 'Not a valid riagh backup archive.'];
        }
        return ['ok' => true, 'manifest' => $manifest];
    } finally {
        $zip->close();
    }
}

/**
 * Validate a backup archive and load its manifest + database snapshot.
 */
function backup_load_archive(string $zipPath): array
{
    if (!is_file($zipPath) || !is_readable($zipPath)) {
        return ['ok' => false, 'error' => 'Backup file not found.'];
    }
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'PHP ZipArchive is not available on this server.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        return ['ok' => false, 'error' => 'Could not open backup archive.'];
    }
    try {
        $total = 0;
        $count = $zip->numFiles;
        if ($count < 2 || $count > RIAGH_BACKUP_MAX_ENTRIES) {
            return ['ok' => false, 'error' => 'Backup archive has an unsupported number of files.'];
        }
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat) || !isset($stat['name'])) {
                return ['ok' => false, 'error' => 'Backup archive contains an unreadable entry.'];
            }
            $name = (string) $stat['name'];
            if (!backup_safe_entry_name($name)) {
                return ['ok' => false, 'error' => 'Backup archive contains an unsafe file path.'];
            }
            $size  = max(0, (int) ($stat['size'] ?? 0));
            $total += $size;
            if ($total > RIAGH_BACKUP_MAX_TOTAL) {
                return ['ok' => false, 'error' => 'Backup archive is too large when uncompressed.'];
            }
            $entries[] = $name;
        }

        $manifestRaw = $zip->getFromName('manifest.json');
        $manifest    = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
        if (!is_array($manifest) || ($manifest['format'] ?? '') !== RIAGH_BACKUP_FORMAT || (int) ($manifest['version'] ?? 0) !== 1) {
            return ['ok' => false, 'error' => 'Unsupported or invalid backup manifest.'];
        }

        $dbRaw = $zip->getFromName('database.json');
        $db    = is_string($dbRaw) ? json_decode($dbRaw, true) : null;
        if (!is_array($db) || !is_array($db['tables'] ?? null)) {
            return ['ok' => false, 'error' => 'Backup database snapshot is missing or invalid.'];
        }

        $validTables = [];
        $defs        = backup_table_defs();
        foreach ($defs as $table => $def) {
            if (!array_key_exists($table, $db['tables'])) {
                continue;
            }
            $t = $db['tables'][$table];
            if (!is_array($t) || !is_array($t['rows'] ?? null) || !is_array($t['columns'] ?? null)) {
                return ['ok' => false, 'error' => 'Backup table "' . $table . '" is malformed.'];
            }
            $cols = array_values(array_map('strval', $t['columns']));
            if ($cols !== $def['columns']) {
                return ['ok' => false, 'error' => 'Backup table "' . $table . '" has incompatible columns.'];
            }
            $rows = [];
            foreach ($t['rows'] as $row) {
                if (!is_array($row) || count($row) !== count($cols)) {
                    return ['ok' => false, 'error' => 'Backup table "' . $table . '" has an invalid row.'];
                }
                $clean = [];
                foreach ($cols as $col) {
                    if (!array_key_exists($col, $row)) {
                        return ['ok' => false, 'error' => 'Backup table "' . $table . '" is missing a column value.'];
                    }
                    $value = $row[$col];
                    if ($value !== null && !is_scalar($value)) {
                        return ['ok' => false, 'error' => 'Backup table "' . $table . '" contains an invalid value.'];
                    }
                    $clean[$col] = $value === null ? null : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);
                }
                $rows[] = $clean;
            }
            $validTables[$table] = ['columns' => $cols, 'rows' => $rows];
        }
        if (empty($validTables)) {
            return ['ok' => false, 'error' => 'Backup does not contain any recognised tables.'];
        }

        $mediaEntries = [];
        foreach ($entries as $entry) {
            if (str_starts_with($entry, 'media/') && !str_ends_with($entry, '/')) {
                $mediaEntries[] = $entry;
            }
        }
        $counts = [];
        foreach ($validTables as $table => $t) {
            $counts[$table] = count($t['rows']);
        }

        return [
            'ok'            => true,
            'manifest'      => $manifest,
            'database'      => ['tables' => $validTables],
            'counts'        => $counts,
            'entries'       => $entries,
            'media_entries' => $mediaEntries,
            'size'          => (int) filesize($zipPath),
        ];
    } finally {
        $zip->close();
    }
}

function backup_prune(string $root, int $keep, string $protect = ''): void
{
    $dir   = backup_dir($root);
    $files = glob($dir . '/*.zip') ?: [];
    $items = [];
    foreach ($files as $path) {
        if (is_file($path)) {
            $items[] = ['path' => $path, 'name' => basename($path), 'mtime' => (int) @filemtime($path)];
        }
    }
    usort($items, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
    $kept = 0;
    foreach ($items as $item) {
        if ($item['name'] === $protect) {
            $kept++;
            continue;
        }
        if ($kept < $keep) {
            $kept++;
            continue;
        }
        @unlink($item['path']);
    }
    foreach (glob($dir . '/.tmp-*.zip') ?: [] as $tmp) {
        if (is_file($tmp) && (time() - (int) @filemtime($tmp)) > 3600) {
            @unlink($tmp);
        }
    }
}

function backup_list(string $root, int $limit = 30): array
{
    $dir = backup_dir($root);
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/*.zip') ?: [];
    usort($files, static fn(string $a, string $b): int => (int) @filemtime($b) <=> (int) @filemtime($a));
    $items = [];
    foreach (array_slice($files, 0, $limit) as $path) {
        if (!is_file($path)) {
            continue;
        }
        $meta = backup_read_manifest($path);
        $mtime = (int) @filemtime($path);
        $items[] = [
            'file'        => basename($path),
            'bytes'       => (int) @filesize($path),
            'modified_at' => date('c', $mtime),
            'mtime'       => $mtime,
            'valid'       => !empty($meta['ok']),
            'manifest'    => $meta['manifest'] ?? null,
            'error'       => (string) ($meta['error'] ?? ''),
        ];
    }
    return $items;
}

function backup_create_unlocked(string $root, string $actor = 'admin', string $label = 'Manual backup', string $trigger = 'manual'): array
{
    $started = microtime(true);
    $root    = rtrim($root, '/\\');
    try {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP ZipArchive is not available on this server.');
        }
        $dirCheck = backup_ensure_dir($root);
        if (empty($dirCheck['ok'])) {
            throw new RuntimeException((string) ($dirCheck['error'] ?? 'Backup folder is not writable.'));
        }
        $dir = (string) $dirCheck['dir'];

        $snapshot = backup_snapshot_database();
        $counts   = [];
        foreach ($snapshot['tables'] as $table => $t) {
            $counts[$table] = count($t['rows']);
        }
        $files = backup_collect_files($root);
        $state = [];
        if (function_exists('deploy_read_state')) {
            $state = deploy_read_state($root);
        } elseif (is_file($root . '/storage/deploy-state.json')) {
            $decoded = json_decode((string) @file_get_contents($root . '/storage/deploy-state.json'), true);
            $state   = is_array($decoded) ? $decoded : [];
        }
        $created = date('c');
        $manifest = [
            'format'       => RIAGH_BACKUP_FORMAT,
            'version'      => 1,
            'created_at'   => $created,
            'created_by'   => $actor !== '' ? $actor : 'admin',
            'label'        => $label,
            'trigger'      => $trigger,
            'app_commit'   => (string) ($state['short'] ?? ''),
            'db_driver'    => $snapshot['driver'],
            'counts'       => $counts,
            'media_count'  => count($files['media']),
            'config_count' => count($files['configs']),
            'data_count'   => count($files['data']),
            'legacy_count' => count($files['legacy']),
        ];
        $database = [
            'format' => RIAGH_BACKUP_FORMAT,
            'driver' => $snapshot['driver'],
            'tables' => $snapshot['tables'],
        ];
        $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $dbJson       = json_encode($database, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($manifestJson === false || $dbJson === false) {
            throw new RuntimeException('Could not encode the backup snapshot.');
        }

        $filename = 'riagh-backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
        $final    = $dir . '/' . $filename;
        $tmp      = $dir . '/.tmp-' . $filename;

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the backup archive.');
        }
        try {
            if (!$zip->addFromString('manifest.json', $manifestJson)) {
                throw new RuntimeException('Could not write the backup manifest.');
            }
            if (!$zip->addFromString('database.json', $dbJson)) {
                throw new RuntimeException('Could not write the database snapshot.');
            }
            foreach ($files['data'] as $rel) {
                if (!$zip->addFile($root . '/' . $rel, $rel)) {
                    throw new RuntimeException('Could not add ' . $rel . ' to the backup.');
                }
            }
            foreach ($files['configs'] as $rel) {
                if (!$zip->addFile($root . '/' . $rel, 'config/' . $rel)) {
                    throw new RuntimeException('Could not add ' . $rel . ' to the backup.');
                }
            }
            foreach ($files['legacy'] as $rel) {
                if (!$zip->addFile($root . '/' . $rel, 'legacy/' . basename($rel))) {
                    throw new RuntimeException('Could not add legacy data file ' . basename($rel) . ' to the backup.');
                }
            }
            foreach ($files['media'] as $rel) {
                if (!$zip->addFile($root . '/' . $rel, 'media/' . $rel)) {
                    throw new RuntimeException('Could not add media file ' . $rel . ' to the backup.');
                }
            }
            if (!$zip->close()) {
                throw new RuntimeException('Could not finish the backup archive.');
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($tmp);
            throw $e;
        }

        if (!is_file($tmp) || (int) @filesize($tmp) < 100) {
            @unlink($tmp);
            throw new RuntimeException('The backup archive was created but is empty.');
        }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $final)) {
            @unlink($tmp);
            throw new RuntimeException('Could not save the backup archive.');
        }

        backup_prune($root, RIAGH_BACKUP_KEEP, $filename);
        $duration = (int) round((microtime(true) - $started) * 1000);
        $result = [
            'ok'           => true,
            'file'         => $filename,
            'bytes'        => (int) @filesize($final),
            'counts'       => $counts,
            'media_count'  => count($files['media']),
            'config_count' => count($files['configs']),
            'data_count'   => count($files['data']),
            'legacy_count' => count($files['legacy']),
            'created_at'   => $created,
            'label'        => $label,
            'trigger'      => $trigger,
            'duration_ms'  => $duration,
        ];
        backup_log($root, [
            'action'       => 'backup',
            'ok'           => true,
            'actor'        => $actor,
            'file'         => $filename,
            'label'        => $label,
            'trigger'      => $trigger,
            'bytes'        => $result['bytes'],
            'counts'       => $counts,
            'media_count'  => count($files['media']),
            'duration_ms'  => $duration,
        ]);
        return $result;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        backup_log($root, [
            'action' => 'backup',
            'ok'     => false,
            'actor'  => $actor,
            'label'  => $label,
            'trigger'=> $trigger,
            'error'  => $error,
        ]);
        return ['ok' => false, 'error' => $error];
    }
}

function backup_create(string $root, string $actor = 'admin', string $label = 'Manual backup', string $trigger = 'manual'): array
{
    $lock = backup_acquire_lock($root);
    if (!$lock) {
        $error = 'Another backup, restore or wipe operation is already running.';
        backup_log($root, [
            'action'  => 'backup',
            'ok'      => false,
            'actor'   => $actor,
            'label'   => $label,
            'trigger' => $trigger,
            'error'   => $error,
        ]);
        return ['ok' => false, 'error' => $error];
    }
    try {
        return backup_create_unlocked($root, $actor, $label, $trigger);
    } finally {
        backup_release_lock($lock);
    }
}

function backup_store_upload(string $root, array $file, string $actor = 'admin'): array
{
    $root = rtrim($root, '/\\');
    $code = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE  => 'The uploaded backup exceeds the server upload limit.',
            UPLOAD_ERR_FORM_SIZE => 'The uploaded backup is too large.',
            UPLOAD_ERR_PARTIAL   => 'The upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE   => 'Choose a backup .zip file to upload.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary upload folder.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension blocked the upload.',
        ];
        return ['ok' => false, 'error' => $messages[$code] ?? 'The upload failed (code ' . $code . ').'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'No uploaded backup file was received.'];
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'The uploaded backup file is empty.'];
    }
    if ($size > RIAGH_BACKUP_MAX_UPLOAD) {
        return ['ok' => false, 'error' => 'Backups must be 50 MB or smaller.'];
    }
    $name = (string) ($file['name'] ?? '');
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') {
        return ['ok' => false, 'error' => 'Only .zip backup files can be uploaded.'];
    }
    $dirCheck = backup_ensure_dir($root);
    if (empty($dirCheck['ok'])) {
        return ['ok' => false, 'error' => (string) ($dirCheck['error'] ?? 'Backup folder is not writable.')];
    }
    $lock = backup_acquire_lock($root);
    if (!$lock) {
        return ['ok' => false, 'error' => 'Another backup, restore or wipe operation is already running.'];
    }
    try {
        $loaded = backup_load_archive($tmp);
        if (empty($loaded['ok'])) {
            return ['ok' => false, 'error' => (string) ($loaded['error'] ?? 'That file is not a valid riagh backup.')];
        }
        $filename = 'riagh-backup-upload-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
        $dest     = (string) $dirCheck['dir'] . '/' . $filename;
        if (!@move_uploaded_file($tmp, $dest)) {
            return ['ok' => false, 'error' => 'Could not save the uploaded backup. Check storage/backups permissions.'];
        }
        @chmod($dest, 0640);
        backup_prune($root, RIAGH_BACKUP_KEEP, $filename);
        $counts = $loaded['counts'];
        backup_log($root, [
            'action' => 'upload_backup',
            'ok'     => true,
            'actor'  => $actor,
            'file'   => $filename,
            'bytes'  => (int) @filesize($dest),
            'counts' => $counts,
        ]);
        return [
            'ok'     => true,
            'file'   => $filename,
            'bytes'  => (int) @filesize($dest),
            'counts' => $counts,
        ];
    } finally {
        backup_release_lock($lock);
    }
}

function backup_delete(string $root, string $file, string $actor = 'admin'): array
{
    $file = basename($file);
    if ($file === '' || !preg_match('/^riagh-backup-[A-Za-z0-9._-]+\\.zip$/', $file)) {
        return ['ok' => false, 'error' => 'Invalid backup filename.'];
    }
    $dir      = backup_dir($root);
    $realDir  = realpath($dir);
    $realPath = realpath($dir . '/' . $file);
    if ($realDir === false || $realPath === false || dirname($realPath) !== $realDir || !is_file($realPath)) {
        return ['ok' => false, 'error' => 'Backup file not found.'];
    }
    $lock = backup_acquire_lock($root);
    if (!$lock) {
        return ['ok' => false, 'error' => 'Another backup, restore or wipe operation is already running.'];
    }
    try {
        if (!@unlink($realPath)) {
            return ['ok' => false, 'error' => 'Could not delete the backup file.'];
        }
        backup_log($root, ['action' => 'delete_backup', 'ok' => true, 'actor' => $actor, 'file' => $file]);
        return ['ok' => true, 'file' => $file];
    } finally {
        backup_release_lock($lock);
    }
}

function backup_is_allowed_media_path(string $rel): bool
{
    if (!backup_safe_rel($rel)) {
        return false;
    }
    $base = basename($rel);
    if ($base === '' || $base[0] === '.' || str_contains($base, "\0")) {
        return false;
    }
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
        return false;
    }
    foreach (['assets/img/products/uploads/', 'assets/img/popup/', 'assets/img/hero/', 'assets/img/reviews/'] as $prefix) {
        if (str_starts_with($rel, $prefix)) {
            return true;
        }
    }
    return false;
}

/**
 * Restore selected tables, media and/or runtime configs from a stored backup.
 *
 * @param array{tables?: array, media?: bool, replace_media?: bool, configs?: bool, allow_sensitive?: bool} $options
 */
function backup_restore(string $root, string $file, array $options, string $actor = 'admin'): array
{
    $started = microtime(true);
    $root    = rtrim($root, '/\\');
    $file    = basename($file);
    $defs    = backup_table_defs();

    $requestedTables = array_values(array_unique(array_map('strval', (array) ($options['tables'] ?? []))));
    $tables          = array_values(array_intersect($requestedTables, array_keys($defs)));
    $media           = !empty($options['media']);
    $replaceMedia    = !empty($options['replace_media']);
    $configs         = !empty($options['configs']);
    $allowSensitive  = !empty($options['allow_sensitive']);

    $baseLog = ['action' => 'restore', 'actor' => $actor, 'file' => $file];
    if (!$allowSensitive && (in_array('admins', $tables, true) || $configs)) {
        $error = 'Only the Super Admin can restore admin accounts or runtime config files.';
        backup_log($root, $baseLog + ['ok' => false, 'error' => $error]);
        return ['ok' => false, 'error' => $error];
    }
    if ($file === '' || !preg_match('/^riagh-backup-[A-Za-z0-9._-]+\\.zip$/', $file)) {
        return ['ok' => false, 'error' => 'Invalid backup filename.'];
    }
    $dir      = backup_dir($root);
    $realDir  = realpath($dir);
    $realPath = realpath($dir . '/' . $file);
    if ($realDir === false || $realPath === false || dirname($realPath) !== $realDir || !is_file($realPath)) {
        $error = 'Backup file not found.';
        backup_log($root, $baseLog + ['ok' => false, 'error' => $error]);
        return ['ok' => false, 'error' => $error];
    }
    if (empty($tables) && !$media && !$configs) {
        return ['ok' => false, 'error' => 'Choose at least one thing to restore (tables, media or runtime configs).'];
    }

    $lock = backup_acquire_lock($root);
    if (!$lock) {
        $error = 'Another backup, restore or wipe operation is already running.';
        backup_log($root, $baseLog + ['ok' => false, 'error' => $error]);
        return ['ok' => false, 'error' => $error];
    }
    $safetyFile = '';
    try {
        $loaded = backup_load_archive($realPath);
        if (empty($loaded['ok'])) {
            throw new RuntimeException((string) ($loaded['error'] ?? 'Backup archive is invalid.'));
        }
        $dbTables = $loaded['database']['tables'];
        foreach ($tables as $table) {
            if (!isset($dbTables[$table])) {
                throw new RuntimeException('The backup does not contain the "' . $table . '" table.');
            }
        }
        if (in_array('admins', $tables, true)) {
            $hasSuper = false;
            foreach ($dbTables['admins']['rows'] as $row) {
                if (($row['role'] ?? '') === 'super_admin' && trim((string) ($row['username'] ?? '')) !== '' && trim((string) ($row['password_hash'] ?? '')) !== '') {
                    $hasSuper = true;
                    break;
                }
            }
            if (!$hasSuper) {
                throw new RuntimeException('The backup has no usable Super Admin account, so admin accounts cannot be restored safely.');
            }
        }

        $safety = backup_create_unlocked($root, $actor, 'Before restore: ' . $file, 'pre-restore');
        if (empty($safety['ok'])) {
            throw new RuntimeException('Could not create a safety backup before restoring: ' . (string) ($safety['error'] ?? 'unknown error'));
        }
        $safetyFile = (string) ($safety['file'] ?? '');

        $restored = [];
        if (!empty($tables)) {
            $pdo    = db();
            $sqlite = !db_is_mysql();
            $open   = false;
            try {
                if ($sqlite) {
                    $pdo->exec('BEGIN IMMEDIATE');
                } else {
                    $pdo->beginTransaction();
                }
                $open = true;
                foreach ($tables as $table) {
                    $cols = $defs[$table]['columns'];
                    $pdo->exec('DELETE FROM ' . backup_q($table));
                    $rows = $dbTables[$table]['rows'];
                    if (!empty($rows)) {
                        $sql = 'INSERT INTO ' . backup_q($table)
                            . ' (' . implode(', ', array_map('backup_q', $cols)) . ')'
                            . ' VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
                        $stmt = $pdo->prepare($sql);
                        foreach ($rows as $row) {
                            $vals = [];
                            foreach ($cols as $col) {
                                $vals[] = $row[$col] ?? null;
                            }
                            $stmt->execute($vals);
                        }
                    }
                    $restored[$table] = count($rows);
                }
                db_mark_seeded_with_pdo($pdo);
                if ($sqlite) {
                    $pdo->exec('COMMIT');
                } else {
                    $pdo->commit();
                }
                $open = false;
            } catch (Throwable $e) {
                if ($open) {
                    try {
                        if ($sqlite) {
                            $pdo->exec('ROLLBACK');
                        } elseif ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                    } catch (Throwable $ignored) {
                    }
                }
                throw new RuntimeException('Could not restore database tables: ' . $e->getMessage());
            }
        }

        $mediaWritten = 0;
        $mediaRemoved = 0;
        if ($media) {
            $zip = new ZipArchive();
            if ($zip->open($realPath) !== true) {
                throw new RuntimeException('Could not open the backup archive for media restore.');
            }
            try {
                $restoredRel = [];
                foreach ($loaded['media_entries'] as $entry) {
                    $rel = substr($entry, strlen('media/'));
                    if (!backup_is_allowed_media_path($rel)) {
                        continue;
                    }
                    $data = $zip->getFromName($entry);
                    if ($data === false) {
                        throw new RuntimeException('Could not read media file "' . $rel . '" from the archive.');
                    }
                    $dest = $root . '/' . $rel;
                    if (!backup_atomic_write($dest, $data, 0644)) {
                        throw new RuntimeException('Could not restore media file "' . $rel . '".');
                    }
                    $restoredRel[$rel] = true;
                    $mediaWritten++;
                }
                if ($replaceMedia) {
                    foreach (['assets/img/products/uploads', 'assets/img/popup', 'assets/img/hero', 'assets/img/reviews'] as $d) {
                        $existing = [];
                        backup_walk_files($root . '/' . $d, $root, $existing);
                        foreach ($existing as $rel) {
                            if (isset($restoredRel[$rel])) {
                                continue;
                            }
                            if (backup_is_allowed_media_path($rel) && @unlink($root . '/' . $rel)) {
                                $mediaRemoved++;
                            }
                        }
                    }
                }
            } finally {
                $zip->close();
            }
        }

        $configsWritten = 0;
        if ($configs) {
            $allowedConfigs = ['deploy/config.php', 'storage/db.config.php', 'storage/sms.config.php', 'storage/paystack.config.php', 'storage/admin.json'];
            $zip = new ZipArchive();
            if ($zip->open($realPath) !== true) {
                throw new RuntimeException('Could not open the backup archive for config restore.');
            }
            try {
                foreach ($allowedConfigs as $rel) {
                    $data = $zip->getFromName('config/' . $rel);
                    if ($data === false) {
                        continue;
                    }
                    $dest = $root . '/' . $rel;
                    if (!backup_atomic_write($dest, $data, 0600)) {
                        throw new RuntimeException('Could not restore config file "' . $rel . '".');
                    }
                    if (str_ends_with(strtolower($rel), '.php') && function_exists('opcache_invalidate')) {
                        @opcache_invalidate($dest, true);
                    }
                    $configsWritten++;
                }
            } finally {
                $zip->close();
            }
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $result = [
            'ok'            => true,
            'file'          => $file,
            'tables'        => $restored,
            'media'         => $mediaWritten,
            'media_removed' => $mediaRemoved,
            'configs'       => $configsWritten,
            'safety_backup' => $safetyFile,
            'duration_ms'   => $duration,
        ];
        backup_log($root, [
            'action'        => 'restore',
            'ok'            => true,
            'actor'         => $actor,
            'file'          => $file,
            'tables'        => $restored,
            'media'         => $mediaWritten,
            'media_removed' => $mediaRemoved,
            'configs'       => $configsWritten,
            'safety_backup' => $safetyFile,
            'duration_ms'   => $duration,
        ]);
        return $result;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        backup_log($root, $baseLog + ['ok' => false, 'error' => $error, 'safety_backup' => $safetyFile]);
        return ['ok' => false, 'error' => $error, 'safety_backup' => $safetyFile];
    } finally {
        backup_release_lock($lock);
    }
}

/**
 * Available wipe scopes. Every scope creates a safety backup before changing data.
 *
 * @return array<string, array<string, mixed>>
 */
function backup_wipe_types(): array
{
    return [
        'orders' => [
            'label'          => 'Orders',
            'description'    => 'Deletes every order, its status history and receipt record. Customer accounts, inbox, products and storefront settings are untouched.',
            'warning'        => 'Order history and receipts cannot be recovered without restoring a backup.',
            'clear_tables'   => ['orders'],
            'delete_files'   => ['storage/orders.json'],
        ],
        'inbox' => [
            'label'          => 'Inbox enquiries',
            'description'    => 'Deletes all contact messages and wholesale enquiries. Orders, customers, products and settings are untouched.',
            'warning'        => 'All read and unread enquiries will be removed.',
            'clear_tables'   => ['messages', 'wholesale'],
            'delete_files'   => ['storage/messages.json', 'storage/wholesale.json'],
        ],
        'customers' => [
            'label'          => 'Customer accounts',
            'description'    => 'Deletes every customer account and login. Existing orders stay in order history.',
            'warning'        => 'Customers will need to create new accounts to sign in again.',
            'clear_tables'   => ['customers'],
            'delete_files'   => ['storage/customers.json'],
        ],
        'products' => [
            'label'          => 'Products & product images',
            'description'    => 'Deletes every product from the catalogue and clears uploaded product photos. Orders stay in history, and settings such as delivery fees are kept.',
            'warning'        => 'The shop will show no products until you add them or restore a backup.',
            'clear_tables'   => ['products'],
            'clear_dirs'     => ['assets/img/products/uploads', 'assets/img/reviews'],
        ],
        'content' => [
            'label'          => 'Storefront content reset',
            'description'    => 'Resets site settings, collections, stockists, FAQs, hero slider and popup to the built-in defaults in /data, and clears uploaded hero and popup images. Products, orders, customers and inbox are untouched.',
            'warning'        => 'Custom announcements, promo codes, delivery settings, FAQs, hero slides and popup edits are reset to defaults.',
            'reset_settings' => ['site', 'collections', 'stockists', 'faqs', 'popup', 'hero'],
            'clear_dirs'     => ['assets/img/hero', 'assets/img/popup'],
        ],
        'promos' => [
            'label'          => 'Promo codes',
            'description'    => 'Removes every promo code from store settings. All other storefront settings, products, orders and customers are untouched.',
            'warning'        => 'Active discount codes will stop working immediately.',
            'reset_coupons'  => true,
        ],
        'logs' => [
            'label'          => 'SMS & Paystack logs',
            'description'    => 'Empties storage/sms.log and storage/paystack.log. Backup history and deploy history are kept.',
            'warning'        => 'SMS and payment diagnostics history will be cleared.',
            'truncate_files' => ['storage/sms.log', 'storage/paystack.log'],
        ],
        'all' => [
            'label'          => 'Full data wipe (factory reset)',
            'description'    => 'Deletes all orders, customers, enquiries and products, clears every upload folder, resets storefront content and the product catalogue to repository defaults, removes legacy JSONL/SQL data files, and empties SMS & Paystack logs.',
            'warning'        => 'This is a fresh-install reset of business data. Admin accounts, runtime configs, backups and deploy history are kept.',
            'clear_tables'   => ['orders', 'customers', 'messages', 'wholesale', 'products'],
            'delete_files'   => ['storage/orders.json', 'storage/customers.json', 'storage/messages.json', 'storage/wholesale.json', 'storage/seed-mysql.sql'],
            'clear_dirs'     => ['assets/img/products/uploads', 'assets/img/popup', 'assets/img/hero', 'assets/img/reviews'],
            'reset_settings' => ['site', 'collections', 'stockists', 'faqs', 'popup', 'hero'],
            'reset_products' => true,
            'truncate_files' => ['storage/sms.log', 'storage/paystack.log'],
        ],
    ];
}

function backup_clear_tables(array $tables): void
{
    if (empty($tables)) {
        return;
    }
    $pdo    = db();
    $sqlite = !db_is_mysql();
    $open   = false;
    try {
        if ($sqlite) {
            $pdo->exec('BEGIN IMMEDIATE');
        } else {
            $pdo->beginTransaction();
        }
        $open = true;
        foreach ($tables as $table) {
            if (!isset(backup_table_defs()[$table])) {
                throw new RuntimeException('Unknown table "' . $table . '".');
            }
            $pdo->exec('DELETE FROM ' . backup_q($table));
        }
        if ($sqlite) {
            $pdo->exec('COMMIT');
        } else {
            $pdo->commit();
        }
        $open = false;
    } catch (Throwable $e) {
        if ($open) {
            try {
                if ($sqlite) {
                    $pdo->exec('ROLLBACK');
                } elseif ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (Throwable $ignored) {
            }
        }
        throw new RuntimeException('Could not clear data: ' . $e->getMessage());
    }
}

function backup_unlink_rel(string $root, string $rel): bool
{
    if (!backup_safe_rel($rel)) {
        return false;
    }
    $abs = rtrim($root, '/\\') . '/' . $rel;
    if ((is_file($abs) || is_link($abs)) && @unlink($abs)) {
        return true;
    }
    return false;
}

function backup_truncate_rel(string $root, string $rel): bool
{
    if (!backup_safe_rel($rel)) {
        return false;
    }
    $abs = rtrim($root, '/\\') . '/' . $rel;
    if (!is_file($abs)) {
        return false;
    }
    return @file_put_contents($abs, '', LOCK_EX) !== false;
}

function backup_clear_dir_files(string $root, string $relDir): int
{
    $relDir = trim(str_replace('\\', '/', $relDir), '/');
    if (!backup_safe_rel($relDir)) {
        return 0;
    }
    $abs = rtrim($root, '/\\') . '/' . $relDir;
    if (!is_dir($abs) || is_link($abs)) {
        return 0;
    }
    $removed = 0;
    foreach (@scandir($abs) ?: [] as $item) {
        if ($item === '.' || $item === '..' || $item === '.gitkeep') {
            continue;
        }
        $path = $abs . '/' . $item;
        if (is_link($path)) {
            if (@unlink($path)) {
                $removed++;
            }
            continue;
        }
        if (is_dir($path)) {
            $removed += backup_clear_dir_files($root, $relDir . '/' . $item);
            @rmdir($path);
            continue;
        }
        if (is_file($path) && @unlink($path)) {
            $removed++;
        }
    }
    return $removed;
}

/**
 * Wipe one data category. A safety backup is always created first.
 */
function backup_wipe(string $root, string $scope, string $actor = 'admin'): array
{
    $started = microtime(true);
    $root    = rtrim($root, '/\\');
    $types   = backup_wipe_types();
    if (!isset($types[$scope])) {
        return ['ok' => false, 'error' => 'Unknown wipe type.'];
    }
    $spec  = $types[$scope];
    $label = (string) $spec['label'];
    $lock  = backup_acquire_lock($root);
    if (!$lock) {
        $error = 'Another backup, restore or wipe operation is already running.';
        backup_log($root, [
            'action' => 'wipe',
            'ok'     => false,
            'actor'  => $actor,
            'scope'  => $scope,
            'label'  => $label,
            'error'  => $error,
        ]);
        return ['ok' => false, 'error' => $error];
    }
    $safetyFile = '';
    try {
        $defaults = [];
        foreach ((array) ($spec['reset_settings'] ?? []) as $key) {
            $data = backup_default_file_data($root, (string) $key);
            if (empty($data)) {
                throw new RuntimeException('Default data file data/' . $key . '.json is missing or invalid.');
            }
            $defaults[(string) $key] = backup_sanitize_default($root, (string) $key, $data);
        }
        $defaultProducts = [];
        if (!empty($spec['reset_products'])) {
            $defaultProducts = backup_default_file_data($root, 'products');
            if (empty($defaultProducts)) {
                throw new RuntimeException('Default product file data/products.json is missing or invalid.');
            }
        }

        $safety = backup_create_unlocked($root, $actor, 'Before wipe: ' . $label, 'pre-wipe');
        if (empty($safety['ok'])) {
            throw new RuntimeException('Could not create a safety backup before wiping: ' . (string) ($safety['error'] ?? 'unknown error'));
        }
        $safetyFile = (string) ($safety['file'] ?? '');

        $before       = backup_table_counts();
        $deleted      = [];
        $reset        = [];
        $filesRemoved = 0;
        $logsCleared  = 0;

        $clearTables = array_values(array_map('strval', (array) ($spec['clear_tables'] ?? [])));
        if (!empty($clearTables)) {
            backup_clear_tables($clearTables);
            foreach ($clearTables as $table) {
                $deleted[$table] = (int) ($before[$table] ?? 0);
            }
        }
        foreach ((array) ($spec['delete_files'] ?? []) as $rel) {
            if (backup_unlink_rel($root, (string) $rel)) {
                $filesRemoved++;
            }
        }
        foreach ((array) ($spec['clear_dirs'] ?? []) as $dir) {
            $filesRemoved += backup_clear_dir_files($root, (string) $dir);
        }
        foreach ((array) ($spec['truncate_files'] ?? []) as $rel) {
            if (backup_truncate_rel($root, (string) $rel)) {
                $logsCleared++;
            }
        }
        foreach ($defaults as $key => $data) {
            if (db_set_setting($key, $data)) {
                $reset[] = $key;
            }
        }
        if (!empty($spec['reset_coupons'])) {
            $site = db_get_setting('site');
            if (empty($site)) {
                $site = backup_sanitize_default($root, 'site', backup_default_file_data($root, 'site'));
            }
            if (!is_array($site) || empty($site)) {
                throw new RuntimeException('Site settings are missing, so promo codes could not be reset.');
            }
            $site['coupons'] = [];
            if (!db_set_setting('site', $site)) {
                throw new RuntimeException('Could not update promo codes.');
            }
            $reset[] = 'site.coupons';
        }
        if (!empty($spec['reset_products'])) {
            if (!db_save_products($defaultProducts)) {
                throw new RuntimeException('Could not reset the product catalogue to defaults.');
            }
            $reset[] = 'products.defaults';
        }
        db_seed_mark_done();

        $after    = backup_table_counts();
        $duration = (int) round((microtime(true) - $started) * 1000);
        $result = [
            'ok'            => true,
            'scope'         => $scope,
            'label'         => $label,
            'deleted'       => $deleted,
            'reset'         => $reset,
            'files_removed' => $filesRemoved,
            'logs_cleared'  => $logsCleared,
            'safety_backup' => $safetyFile,
            'counts_after'  => $after,
            'duration_ms'   => $duration,
        ];
        backup_log($root, [
            'action'        => 'wipe',
            'ok'            => true,
            'actor'         => $actor,
            'scope'         => $scope,
            'label'         => $label,
            'deleted'       => $deleted,
            'reset'         => $reset,
            'files_removed' => $filesRemoved,
            'logs_cleared'  => $logsCleared,
            'safety_backup' => $safetyFile,
            'duration_ms'   => $duration,
        ]);
        return $result;
    } catch (Throwable $e) {
        $error = $e->getMessage();
        backup_log($root, [
            'action'        => 'wipe',
            'ok'            => false,
            'actor'         => $actor,
            'scope'         => $scope,
            'label'         => $label,
            'error'         => $error,
            'safety_backup' => $safetyFile,
        ]);
        return ['ok' => false, 'error' => $error, 'safety_backup' => $safetyFile];
    } finally {
        backup_release_lock($lock);
    }
}




