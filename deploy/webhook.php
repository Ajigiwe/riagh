<?php
declare(strict_types=1);

/**
 * riahgh — Secure Git Webhook Auto-Deploy Engine
 *
 * Supports GitHub (X-Hub-Signature-256) and GitLab (X-Gitlab-Token).
 * Fails closed if deploy/config.php is missing or secret is not configured.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function respond(int $code, array $payload): never
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit;
}

function deploy_log(string $logFile, array $entry): void
{
    $dir = dirname($logFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $entry['at'] = date('c');
    @file_put_contents(
        $logFile,
        json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

/**
 * Runs a command safely using an argument array (no shell interpolation).
 */
function run_cmd(array $cmd, string $cwd): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = @proc_open($cmd, $descriptors, $pipes, $cwd);
    if (!is_resource($proc)) {
        return ['code' => 1, 'stdout' => '', 'stderr' => 'proc_open failed'];
    }
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    return [
        'code'   => $code,
        'stdout' => trim($stdout),
        'stderr' => trim($stderr),
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Method not allowed']);
}

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    respond(503, ['ok' => false, 'error' => 'Deploy not configured']);
}

$cfg     = require $configPath;
$secret  = (string) ($cfg['secret'] ?? '');
$branch  = (string) ($cfg['branch'] ?? 'main');
$repoDir = (string) ($cfg['repo_dir'] ?? dirname(__DIR__));
$gitBin  = (string) ($cfg['git_bin'] ?? 'git');
$phpBin  = (string) ($cfg['php_bin'] ?? '');

if ($secret === '' || str_starts_with($secret, 'REPLACE_WITH_')) {
    respond(503, ['ok' => false, 'error' => 'Deploy secret not configured']);
}

$rawBody = (string) file_get_contents('php://input');
$logFile = $repoDir . '/storage/deploy.log';

/* Verify signature: GitHub HMAC-SHA256 or GitLab secret token */
$verified = false;
$provider = 'unknown';

$ghSig = (string) ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if ($ghSig !== '') {
    $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
    $verified = hash_equals($expected, $ghSig);
    $provider = 'github';
} else {
    $glToken = (string) ($_SERVER['HTTP_X_GITLAB_TOKEN'] ?? '');
    if ($glToken !== '') {
        $verified = hash_equals($secret, $glToken);
        $provider = 'gitlab';
    }
}

if (!$verified) {
    deploy_log($logFile, [
        'ok'       => false,
        'provider' => $provider,
        'ip'       => $_SERVER['REMOTE_ADDR'] ?? '',
        'error'    => 'Signature verification failed',
    ]);
    respond(403, ['ok' => false, 'error' => 'Invalid signature']);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    respond(400, ['ok' => false, 'error' => 'Invalid JSON payload']);
}

/* GitHub ping event */
if (($_SERVER['HTTP_X_GITHUB_EVENT'] ?? '') === 'ping') {
    respond(200, ['ok' => true, 'event' => 'ping']);
}

/* Check target branch */
$ref = (string) ($payload['ref'] ?? '');
$expectedRef = 'refs/heads/' . $branch;
if ($ref !== $expectedRef) {
    respond(200, [
        'ok'      => true,
        'ignored' => true,
        'reason'  => 'Ref ' . $ref . ' does not match ' . $expectedRef,
    ]);
}

if (!is_dir($repoDir . '/.git')) {
    deploy_log($logFile, ['ok' => false, 'error' => 'Not a git repository', 'repo_dir' => $repoDir]);
    respond(500, ['ok' => false, 'error' => 'Target directory is not a git repository']);
}

/* Acquire exclusive lock to prevent overlapping deploys */
$lockPath = $repoDir . '/storage/deploy.lock';
if (!is_dir(dirname($lockPath))) {
    @mkdir(dirname($lockPath), 0775, true);
}
$lock = @fopen($lockPath, 'c+');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    respond(409, ['ok' => false, 'error' => 'Another deployment is already in progress']);
}

try {
    $before = run_cmd([$gitBin, 'rev-parse', '--short', 'HEAD'], $repoDir);
    $fetch  = run_cmd([$gitBin, 'fetch', '--prune', 'origin', $branch], $repoDir);
    if ($fetch['code'] !== 0) {
        deploy_log($logFile, ['ok' => false, 'step' => 'fetch', 'stderr' => $fetch['stderr']]);
        respond(500, ['ok' => false, 'error' => 'git fetch failed', 'detail' => $fetch['stderr']]);
    }

    // Track changed PHP files before resetting so we can lint them after.
    $changed = run_cmd([$gitBin, 'diff', '--name-only', 'HEAD', 'origin/' . $branch], $repoDir);

    $reset = run_cmd([$gitBin, 'reset', '--hard', 'origin/' . $branch], $repoDir);
    if ($reset['code'] !== 0) {
        deploy_log($logFile, ['ok' => false, 'step' => 'reset', 'stderr' => $reset['stderr']]);
        respond(500, ['ok' => false, 'error' => 'git reset failed', 'detail' => $reset['stderr']]);
    }

    $after = run_cmd([$gitBin, 'rev-parse', '--short', 'HEAD'], $repoDir);

    // Optional PHP syntax verification on changed PHP files.
    $lintErrors = [];
    if ($phpBin !== '' && $changed['code'] === 0 && $changed['stdout'] !== '') {
        foreach (preg_split('/\R+/', $changed['stdout']) ?: [] as $rel) {
            if (!str_ends_with($rel, '.php')) {
                continue;
            }
            $full = $repoDir . '/' . $rel;
            if (!is_file($full)) {
                continue;
            }
            $lint = run_cmd([$phpBin, '-l', $full], $repoDir);
            if ($lint['code'] !== 0) {
                $lintErrors[] = $rel . ': ' . ($lint['stderr'] ?: $lint['stdout']);
            }
        }
    }

    $actor = (string) ($payload['pusher']['name'] ?? ($payload['user_name'] ?? 'webhook'));
    $result = [
        'ok'          => empty($lintErrors),
        'provider'    => $provider,
        'branch'      => $branch,
        'actor'       => $actor,
        'from'        => $before['stdout'],
        'to'          => $after['stdout'],
        'lint_errors' => $lintErrors,
    ];
    deploy_log($logFile, $result);

    respond(empty($lintErrors) ? 200 : 500, $result);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
