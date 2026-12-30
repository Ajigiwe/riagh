<?php
declare(strict_types=1);

/**
 * riahgh — Admin Deploy Engine.
 *
 * Pulls the latest commit archive from GitHub and syncs it into the storefront
 * root. Runtime files (database configs, Paystack/SMS configs, SQLite/MySQL
 * data, logs, order JSON, deploy config and uploaded media) are preserved.
 *
 * This engine is intentionally dependency-light so it can run from Studio Admin
 * on cPanel without SSH, Git credentials or shell access.
 */

const RIAGH_DEPLOY_ENGINE    = 'riagh-admin-deploy-v1';
const RIAGH_DEPLOY_REPO      = 'Ajigiwe/riagh';
const RIAGH_DEPLOY_BRANCH    = 'main';
const RIAGH_DEPLOY_CACHE_TTL = 300;

function deploy_branch(): string
{
    $branch = RIAGH_DEPLOY_BRANCH;
    $configFile = RIAGH_ROOT . '/deploy/config.php';
    if (is_file($configFile)) {
        $cfg = @include $configFile;
        if (is_array($cfg) && trim((string) ($cfg['branch'] ?? '')) !== '') {
            $branch = trim((string) $cfg['branch']);
        }
    }
    return preg_match('/^[A-Za-z0-9._\/-]+$/', $branch) ? $branch : RIAGH_DEPLOY_BRANCH;
}

function deploy_atomic_write(string $file, string $contents): bool
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    $tmp = $file . '.tmp-' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $contents, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $file)) {
        @unlink($file);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return false;
        }
    }
    return true;
}

function deploy_log(string $root, array $entry): void
{
    $file = rtrim($root, '/\\') . '/storage/deploy.log';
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

function deploy_read_log(string $root, int $limit = 20): array
{
    $file = rtrim($root, '/\\') . '/storage/deploy.log';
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

function deploy_read_state(string $root): array
{
    $file = rtrim($root, '/\\') . '/storage/deploy-state.json';
    if (!is_file($file)) {
        return [];
    }
    $data = json_decode((string) @file_get_contents($file), true);
    return is_array($data) ? $data : [];
}

function deploy_write_state(string $root, array $state): bool
{
    $file = rtrim($root, '/\\') . '/storage/deploy-state.json';
    $json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return $json !== false && deploy_atomic_write($file, $json . PHP_EOL);
}

function deploy_http_get(string $url, array $headers = [], int $timeout = 30): array
{
    $ua = 'riagh-admin-deploy/1.0 (+https://riahgh.com)';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => $ua,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => array_merge(['User-Agent: ' . $ua], $headers),
        ];
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if (!is_string($body)) {
            return [
                'ok'     => false,
                'status' => $http,
                'body'   => '',
                'error'  => $err !== '' ? $err : 'HTTP ' . $http,
            ];
        }
        $ok = $err === '' && $http >= 200 && $http < 300;
        return [
            'ok'     => $ok,
            'status' => $http,
            'body'   => $body,
            'error'  => $ok ? '' : ($err !== '' ? $err : 'HTTP ' . $http),
        ];
    }

    $context = stream_context_create([
        'http' => [
            'method'          => 'GET',
            'header'          => implode("\r\n", array_merge(['User-Agent: ' . $ua], $headers)),
            'timeout'         => $timeout,
            'follow_location' => 1,
            'max_redirects'   => 5,
            'ignore_errors'   => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $header, $m)) {
                $status = (int) $m[1];
            }
        }
    }
    $ok = is_string($body) && $status >= 200 && $status < 300;
    return [
        'ok'     => $ok,
        'status' => $status,
        'body'   => is_string($body) ? $body : '',
        'error'  => $ok ? '' : 'HTTP ' . $status,
    ];
}

/**
 * Parse the latest commit from the public GitHub commits Atom feed.
 * Used as a fallback when api.github.com is rate-limited or unreachable.
 *
 * @return array{sha:string,short:string,message:string,author:string,date:string,url:string}|null
 */
function deploy_parse_commit_feed(string $xml, string $repo, string $branch): ?array
{
    if ($xml === '' || !preg_match('#<entry\b[^>]*>(.*?)</entry>#s', $xml, $entryMatch)) {
        return null;
    }
    $entry = $entryMatch[1];
    $sha   = '';
    if (preg_match('#Grit::Commit/([0-9a-f]{40})#', $entry, $m)) {
        $sha = $m[1];
    } elseif (preg_match('#/commit/([0-9a-f]{40})#', $entry, $m)) {
        $sha = $m[1];
    }
    if ($sha === '') {
        return null;
    }
    $message = '';
    if (preg_match('#<title>\s*(.*?)\s*</title>#s', $entry, $m)) {
        $decoded = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $message = trim(strtok(trim($decoded), "\r\n") ?: trim($decoded));
    }
    $date = '';
    if (preg_match('#<updated>\s*([^<]+?)\s*</updated>#', $entry, $m)) {
        $date = trim($m[1]);
    }
    $author = '';
    if (preg_match('#<author>.*?<name>\s*([^<]*?)\s*</name>#s', $entry, $m)) {
        $author = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    return [
        'sha'     => $sha,
        'short'   => substr($sha, 0, 7),
        'message' => $message,
        'author'  => $author,
        'date'    => $date,
        'url'     => 'https://github.com/' . $repo . '/commit/' . $sha,
    ];
}

function deploy_remote_commit(string $root, string $branch, bool $force = false): array
{
    $cacheFile = rtrim($root, '/\\') . '/storage/deploy-remote.json';
    $cache = [];
    if (is_file($cacheFile)) {
        $decoded = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($decoded)) {
            $cache = $decoded;
        }
    }

    $cachedCommit = is_array($cache['commit'] ?? null) ? $cache['commit'] : null;
    if (!$force
        && ($cache['branch'] ?? '') === $branch
        && $cachedCommit !== null
        && (time() - (int) ($cache['fetched_at'] ?? 0)) < RIAGH_DEPLOY_CACHE_TTL
    ) {
        return ['ok' => true, 'cached' => true] + $cachedCommit;
    }

    $url = 'https://api.github.com/repos/' . RIAGH_DEPLOY_REPO . '/commits/' . rawurlencode($branch);
    $res = deploy_http_get($url, [
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
    ], 15);
    $data = json_decode($res['body'], true);

    if ($res['ok'] && is_array($data) && !empty($data['sha'])) {
        $sha    = (string) $data['sha'];
        $rawMsg = (string) ($data['commit']['message'] ?? '');
        $first  = trim(strtok($rawMsg, "\r\n") ?: $rawMsg);
        $commit = [
            'sha'     => $sha,
            'short'   => substr($sha, 0, 7),
            'message' => $first,
            'author'  => (string) ($data['commit']['author']['name'] ?? ''),
            'date'    => (string) ($data['commit']['author']['date'] ?? ''),
            'url'     => (string) ($data['html_url'] ?? ''),
        ];
        deploy_atomic_write($cacheFile, (string) json_encode([
            'branch'     => $branch,
            'fetched_at' => time(),
            'commit'     => $commit,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return ['ok' => true, 'cached' => false] + $commit;
    }

    $error = $res['error'] !== '' ? $res['error'] : 'Could not reach GitHub';
    if ($res['status'] === 403) {
        $error = 'GitHub API rate limit or access denied (' . $error . ')';
    }

    // Fallback: the public commits Atom feed is not subject to the GitHub API rate limit.
    $feedUrl = 'https://github.com/' . RIAGH_DEPLOY_REPO . '/commits/' . rawurlencode($branch) . '.atom';
    $feedRes = deploy_http_get($feedUrl, ['Accept: application/atom+xml, application/xml, text/xml'], 15);
    if (!empty($feedRes['ok'])) {
        $feedCommit = deploy_parse_commit_feed($feedRes['body'], RIAGH_DEPLOY_REPO, $branch);
        if ($feedCommit !== null) {
            deploy_atomic_write($cacheFile, (string) json_encode([
                'branch'     => $branch,
                'fetched_at' => time(),
                'commit'     => $feedCommit,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            return ['ok' => true, 'cached' => false, 'source' => 'atom'] + $feedCommit;
        }
    }

    // Only show a stale cached commit for display refreshes. Never let a deploy
    // silently run against an old cached commit.
    if (!$force && $cachedCommit !== null && ($cache['branch'] ?? '') === $branch) {
        return ['ok' => true, 'cached' => true, 'stale' => true, 'error' => $error] + $cachedCommit;
    }
    return ['ok' => false, 'error' => $error];
}

function deploy_safe_zip_name(string $name): bool
{
    if ($name === '' || str_contains($name, "\0")) {
        return false;
    }
    $normalized = str_replace('\\', '/', $name);
    if (str_starts_with($normalized, '/') || preg_match('#^[A-Za-z]:/#', $normalized)) {
        return false;
    }
    foreach (explode('/', $normalized) as $segment) {
        if ($segment === '..') {
            return false;
        }
    }
    return true;
}

function deploy_extract_archive(string $zipFile, string $destination): array
{
    if (!is_dir($destination) && !@mkdir($destination, 0700, true) && !is_dir($destination)) {
        return ['ok' => false, 'error' => 'Could not create the extraction folder.'];
    }

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            return ['ok' => false, 'error' => 'Could not open the downloaded release archive.'];
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (!is_string($name) || !deploy_safe_zip_name($name)) {
                $zip->close();
                return ['ok' => false, 'error' => 'The release archive contains an unsafe path.'];
            }
        }
        $extracted = $zip->extractTo($destination);
        $zip->close();
        return $extracted
            ? ['ok' => true]
            : ['ok' => false, 'error' => 'Could not extract the release archive.'];
    }

    if (class_exists('PharData')) {
        try {
            $phar = new PharData($zipFile);
            $phar->extractTo($destination, null, true);
            return ['ok' => true];
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => 'Could not extract the release archive: ' . $e->getMessage()];
        }
    }

    return ['ok' => false, 'error' => 'PHP ZipArchive is not available on this server.'];
}

function deploy_find_stage_root(string $extractDir): string
{
    $dirs = [];
    foreach (scandir($extractDir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        if (is_dir($extractDir . DIRECTORY_SEPARATOR . $item)) {
            $dirs[] = $item;
        }
    }
    if (count($dirs) === 1) {
        return $extractDir . DIRECTORY_SEPARATOR . $dirs[0];
    }
    if (is_file($extractDir . '/index.php')) {
        return $extractDir;
    }
    return '';
}

function deploy_validate_stage(string $stage): string
{
    foreach (['index.php', 'app/bootstrap.php', 'app/deploy.php', 'admin/index.php'] as $required) {
        if (!is_file($stage . '/' . $required)) {
            return $required;
        }
    }
    $engineSource = (string) @file_get_contents($stage . '/app/deploy.php');
    if (!str_contains($engineSource, 'RIAGH_DEPLOY_ENGINE')) {
        return 'the deploy engine marker in app/deploy.php';
    }
    return '';
}

/**
 * True when a path in the live storefront must never be overwritten or deleted
 * by a code deployment.
 */
function deploy_is_preserved_path(string $relPath): bool
{
    $rel   = trim(str_replace('\\', '/', $relPath), '/');
    if ($rel === '') {
        return false;
    }
    $lower = strtolower($rel);

    foreach (['.git', '.well-known', 'cgi-bin', '_autoindex'] as $dir) {
        if ($lower === $dir || str_starts_with($lower, $dir . '/')) {
            return true;
        }
    }
    foreach (['error_log', '.ftpquota', '.htpasswd', 'php.ini', '.user.ini'] as $file) {
        if ($lower === $file) {
            return true;
        }
    }
    if ($lower === 'deploy/config.php') {
        return true;
    }
    if ($lower === 'storage' || str_starts_with($lower, 'storage/')) {
        return !in_array($lower, ['storage/.htaccess', 'storage/db.config.example.php'], true);
    }
    foreach (['assets/img/products/uploads', 'assets/img/popup', 'assets/img/hero', 'assets/img/reviews', 'assets/img/reference'] as $dir) {
        if ($lower === $dir) {
            return true;
        }
        if (str_starts_with($lower, $dir . '/')) {
            return $lower !== $dir . '/.gitkeep';
        }
    }
    return false;
}

function deploy_rrmdir(string $dir): void
{
    if (!file_exists($dir) && !is_link($dir)) {
        return;
    }
    if (is_link($dir) || is_file($dir)) {
        @unlink($dir);
        return;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        deploy_rrmdir($dir . DIRECTORY_SEPARATOR . $item);
    }
    @rmdir($dir);
}

function deploy_prune_tree(string $dir, string $rel, array &$stats, array &$removed): void
{
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path    = $dir . DIRECTORY_SEPARATOR . $item;
        $relPath = ltrim($rel . '/' . $item, '/');
        if (deploy_is_preserved_path($relPath)) {
            continue;
        }
        if (is_dir($path) && !is_link($path)) {
            deploy_prune_tree($path, $relPath, $stats, $removed);
            @rmdir($path);
        } elseif (@unlink($path)) {
            $stats['removed']++;
            if (count($removed) < 80) {
                $removed[] = '- ' . $relPath;
            }
        }
    }
}

function deploy_copy_file(string $from, string $to, string $relPath, array &$stats, array &$changed): void
{
    $same = false;
    if (is_file($to)) {
        $fromSize = @filesize($from);
        $toSize   = @filesize($to);
        if ($fromSize !== false && $fromSize === $toSize) {
            $same = @md5_file($from) === @md5_file($to);
        }
    }
    if ($same) {
        $stats['unchanged']++;
        return;
    }

    $existed = is_file($to);
    $dir     = dirname($to);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Could not create directory for ' . $relPath);
    }

    $tmp = $to . '.riagh-tmp-' . bin2hex(random_bytes(4));
    if (!@copy($from, $tmp)) {
        @unlink($tmp);
        throw new RuntimeException('Could not copy ' . $relPath);
    }
    @chmod($tmp, 0644);
    if (!@rename($tmp, $to)) {
        @unlink($to);
        if (!@rename($tmp, $to)) {
            @unlink($tmp);
            throw new RuntimeException('Could not replace ' . $relPath);
        }
    }

    if (str_ends_with(strtolower($relPath), '.php') && function_exists('opcache_invalidate')) {
        @opcache_invalidate($to, true);
    }
    $stats[$existed ? 'updated' : 'new']++;
    if (count($changed) < 80) {
        $changed[] = ($existed ? '~ ' : '+ ') . $relPath;
    }
}

function deploy_apply_tree(string $srcDir, string $dstDir, string $rel, array &$stats, array &$changed, array &$removed): void
{
    $relLabel = $rel !== '' ? $rel : '.';
    if (!is_dir($dstDir) && !@mkdir($dstDir, 0755, true) && !is_dir($dstDir)) {
        throw new RuntimeException('Could not create directory ' . $relLabel);
    }

    $items = @scandir($srcDir);
    if (!is_array($items)) {
        throw new RuntimeException('Could not read staged release files.');
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $from    = $srcDir . DIRECTORY_SEPARATOR . $item;
        $to      = $dstDir . DIRECTORY_SEPARATOR . $item;
        $relPath = ltrim($rel . '/' . $item, '/');

        if (is_link($from)) {
            continue;
        }
        if (is_dir($from)) {
            if (file_exists($to) && !is_dir($to)) {
                if (deploy_is_preserved_path($relPath) || !@unlink($to)) {
                    throw new RuntimeException('Could not replace file with directory ' . $relPath);
                }
            }
            if (!is_dir($to) && !@mkdir($to, 0755, true) && !is_dir($to)) {
                throw new RuntimeException('Could not create directory ' . $relPath);
            }
            deploy_apply_tree($from, $to, $relPath, $stats, $changed, $removed);
            continue;
        }

        if (deploy_is_preserved_path($relPath)) {
            continue;
        }
        if (is_dir($to) && !is_link($to)) {
            deploy_prune_tree($to, $relPath, $stats, $removed);
            @rmdir($to);
            if (is_dir($to)) {
                throw new RuntimeException('Could not replace directory with file ' . $relPath);
            }
        }
        deploy_copy_file($from, $to, $relPath, $stats, $changed);
    }

    /* Remove files that no longer exist in the release (except preserved runtime data). */
    foreach (scandir($dstDir) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $relPath = ltrim($rel . '/' . $item, '/');
        if (deploy_is_preserved_path($relPath)) {
            continue;
        }
        $from = $srcDir . DIRECTORY_SEPARATOR . $item;
        $to   = $dstDir . DIRECTORY_SEPARATOR . $item;
        if (file_exists($from) || is_link($from)) {
            continue;
        }
        if (is_dir($to) && !is_link($to)) {
            deploy_prune_tree($to, $relPath, $stats, $removed);
            @rmdir($to);
        } elseif (@unlink($to)) {
            $stats['removed']++;
            if (count($removed) < 80) {
                $removed[] = '- ' . $relPath;
            }
            if (str_ends_with(strtolower($relPath), '.php') && function_exists('opcache_invalidate')) {
                @opcache_invalidate($to, true);
            }
        }
    }
}

function deploy_temp_dir(string $root): string
{
    $candidates = [];
    $sys = function_exists('sys_get_temp_dir') ? sys_get_temp_dir() : '';
    if ($sys !== '') {
        $candidates[] = $sys;
    }
    $candidates[] = rtrim($root, '/\\') . '/storage';

    foreach ($candidates as $base) {
        if (!is_dir($base) || !is_writable($base)) {
            continue;
        }
        $dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . 'riagh-deploy-' . bin2hex(random_bytes(5));
        if (@mkdir($dir, 0700, true)) {
            return $dir;
        }
    }
    return '';
}

/**
 * Run a full deployment from the latest GitHub commit.
 *
 * @return array{ok: bool, error?: string, ...}
 */
function deploy_run(string $root, string $trigger = 'admin', string $actor = ''): array
{
    $started = microtime(true);
    $root    = rtrim($root, '/\\');
    $branch  = deploy_branch();

    @set_time_limit(180);
    @ignore_user_abort(true);

    $baseLog = [
        'ok'       => false,
        'provider' => 'admin',
        'trigger'  => $trigger,
        'branch'   => $branch,
        'actor'    => $actor,
    ];

    if (!is_dir($root) || !is_writable($root)) {
        $result = ['ok' => false, 'error' => 'The storefront directory is not writable.'];
        deploy_log($root, $baseLog + $result);
        return $baseLog + $result;
    }

    $storageDir = $root . '/storage';
    if (!is_dir($storageDir)) {
        @mkdir($storageDir, 0775, true);
    }
    if (!is_dir($storageDir) || !is_writable($storageDir)) {
        $result = ['ok' => false, 'error' => 'The storage directory is not writable.'];
        deploy_log($root, $baseLog + $result);
        return $baseLog + $result;
    }

    $lockPath = $storageDir . '/deploy.lock';
    $lock = @fopen($lockPath, 'c+');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if (is_resource($lock)) {
            fclose($lock);
        }
        $result = ['ok' => false, 'error' => 'Another deployment is already in progress.'];
        deploy_log($root, $baseLog + $result);
        return $baseLog + $result;
    }

    $tmpDir = '';
    try {
        $stateBefore = deploy_read_state($root);
        $remote = deploy_remote_commit($root, $branch, true);
        if (empty($remote['ok'])) {
            throw new RuntimeException('Could not check GitHub: ' . (string) ($remote['error'] ?? 'unknown error'));
        }
        $sha = (string) ($remote['sha'] ?? '');
        if (!preg_match('/^[0-9a-f]{40}$/', $sha)) {
            throw new RuntimeException('GitHub returned an invalid commit SHA.');
        }
        $targetShort = substr($sha, 0, 7);

        $tmpDir = deploy_temp_dir($root);
        if ($tmpDir === '') {
            throw new RuntimeException('No writable temporary directory is available.');
        }
        $zipFile    = $tmpDir . '/release.zip';
        $extractDir = $tmpDir . '/extract';

        $archiveUrl = 'https://codeload.github.com/' . RIAGH_DEPLOY_REPO . '/zip/' . $sha;
        $download = deploy_http_get($archiveUrl, ['Accept: application/zip'], 90);
        if (empty($download['ok']) || !str_starts_with($download['body'], 'PK')) {
            throw new RuntimeException('Could not download the release archive (' . ($download['error'] ?: 'invalid response') . ').');
        }
        if (@file_put_contents($zipFile, $download['body'], LOCK_EX) === false) {
            throw new RuntimeException('Could not save the downloaded release archive.');
        }

        $extracted = deploy_extract_archive($zipFile, $extractDir);
        if (empty($extracted['ok'])) {
            throw new RuntimeException((string) ($extracted['error'] ?? 'Could not extract the release archive.'));
        }
        $stageDir = deploy_find_stage_root($extractDir);
        if ($stageDir === '') {
            throw new RuntimeException('Could not find the release folder inside the archive.');
        }
        $missing = deploy_validate_stage($stageDir);
        if ($missing !== '') {
            throw new RuntimeException('Release archive failed validation: missing ' . $missing . '.');
        }

        $stats   = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0];
        $changed = [];
        $removed = [];
        deploy_apply_tree($stageDir, $root, '', $stats, $changed, $removed);

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        $duration = (int) round((microtime(true) - $started) * 1000);
        $from     = (string) ($stateBefore['short'] ?? '');
        $from     = $from !== '' ? $from : 'unknown';
        $state    = [
            'sha'         => $sha,
            'short'       => $targetShort,
            'branch'      => $branch,
            'message'     => (string) ($remote['message'] ?? ''),
            'author'      => (string) ($remote['author'] ?? ''),
            'commit_date' => (string) ($remote['date'] ?? ''),
            'deployed_at' => date('c'),
            'deployed_by' => $actor !== '' ? $actor : 'admin',
            'trigger'     => $trigger,
            'changed'     => $stats['new'] + $stats['updated'] + $stats['removed'],
        ];
        deploy_write_state($root, $state);

        $result = [
            'ok'          => true,
            'provider'    => 'admin',
            'trigger'     => $trigger,
            'branch'      => $branch,
            'actor'       => $actor,
            'from'        => $from,
            'to'          => $targetShort,
            'sha'         => $sha,
            'message'     => (string) ($remote['message'] ?? ''),
            'stats'       => $stats,
            'changes'     => array_slice(array_merge($changed, $removed), 0, 80),
            'duration_ms' => $duration,
        ];
        deploy_log($root, $result);
        return $result;
    } catch (Throwable $e) {
        $result = $baseLog + [
            'ok'          => false,
            'error'       => $e->getMessage(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
        deploy_log($root, $result);
        return $result;
    } finally {
        if ($tmpDir !== '') {
            deploy_rrmdir($tmpDir);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
