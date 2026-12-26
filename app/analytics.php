<?php
declare(strict_types=1);

/**
 * Lightweight, privacy-friendly storefront traffic & live visitor analytics.
 * Uses the active PDO database (MySQL or SQLite) with daily-rotating anonymous hashes.
 */

function analytics_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $flag = RIAGH_ROOT . '/storage/.analytics_ready_v1';
    if (is_file($flag)) {
        return;
    }

    try {
        if (db_is_mysql()) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `analytics_live` (
                `visitor_id` VARCHAR(64) PRIMARY KEY,
                `page` VARCHAR(180) NOT NULL DEFAULT '',
                `updated_at` INT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `analytics_daily` (
                `day` CHAR(10) PRIMARY KEY,
                `views` INT NOT NULL DEFAULT 0,
                `visitors` INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $pdo->exec("CREATE TABLE IF NOT EXISTS `analytics_pages` (
                `path` VARCHAR(180) PRIMARY KEY,
                `label` VARCHAR(180) NOT NULL DEFAULT '',
                `views` INT NOT NULL DEFAULT 0,
                `updated_at` VARCHAR(32) NOT NULL DEFAULT ''
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS analytics_live (
                visitor_id TEXT PRIMARY KEY,
                page TEXT NOT NULL DEFAULT '',
                updated_at INTEGER NOT NULL
            )");
            $pdo->exec("CREATE TABLE IF NOT EXISTS analytics_daily (
                day TEXT PRIMARY KEY,
                views INTEGER NOT NULL DEFAULT 0,
                visitors INTEGER NOT NULL DEFAULT 0
            )");
            $pdo->exec("CREATE TABLE IF NOT EXISTS analytics_pages (
                path TEXT PRIMARY KEY,
                label TEXT NOT NULL DEFAULT '',
                views INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT NOT NULL DEFAULT ''
            )");
        }
        @file_put_contents($flag, date('c'));
    } catch (Throwable $e) {
        // Non-fatal; never break storefront rendering.
    }
}

function analytics_is_bot(): bool
{
    $ua = strtolower((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        return true;
    }
    return (bool) preg_match('/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|whatsapp|telegrambot|curl|wget|python|httpclient|headless|lighthouse|gtmetrix/i', $ua);
}

function analytics_track_visit(string $path, string $label = ''): void
{
    if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    if (analytics_is_bot()) {
        return;
    }
    $path = substr(trim($path), 0, 180);
    if ($path === '' || str_contains($path, '/admin/')) {
        return;
    }

    try {
        $pdo = db();
        analytics_ensure_tables($pdo);

        $now       = time();
        $today     = date('Y-m-d');
        $ip        = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $ua        = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $visitorId = hash('sha256', $ip . '|' . $ua . '|' . $today);

        // 1. Update active live visitor (5-minute window) & prune stale rows occasionally.
        if (db_is_mysql()) {
            $stmt = $pdo->prepare('INSERT INTO `analytics_live` (`visitor_id`, `page`, `updated_at`) VALUES (:v, :p, :t)
                ON DUPLICATE KEY UPDATE `page` = VALUES(`page`), `updated_at` = VALUES(`updated_at`)');
        } else {
            $stmt = $pdo->prepare('INSERT INTO analytics_live (visitor_id, page, updated_at) VALUES (:v, :p, :t)
                ON CONFLICT(visitor_id) DO UPDATE SET page = excluded.page, updated_at = excluded.updated_at');
        }
        $stmt->execute([':v' => $visitorId, ':p' => $path, ':t' => $now]);

        if (random_int(1, 20) === 1) {
            $pdo->prepare('DELETE FROM analytics_live WHERE updated_at < :cutoff')->execute([':cutoff' => $now - 300]);
        }

        // 2. Daily page views & unique daily visitors.
        $isNewVisitor = (($_SESSION['_analytics_day'] ?? '') !== $today);
        if ($isNewVisitor) {
            $_SESSION['_analytics_day'] = $today;
        }
        $visInc = $isNewVisitor ? 1 : 0;

        if (db_is_mysql()) {
            $dStmt = $pdo->prepare('INSERT INTO `analytics_daily` (`day`, `views`, `visitors`) VALUES (:d, 1, :vi)
                ON DUPLICATE KEY UPDATE `views` = `views` + 1, `visitors` = `visitors` + VALUES(`visitors`)');
        } else {
            $dStmt = $pdo->prepare('INSERT INTO analytics_daily (day, views, visitors) VALUES (:d, 1, :vi)
                ON CONFLICT(day) DO UPDATE SET views = views + 1, visitors = visitors + excluded.visitors');
        }
        $dStmt->execute([':d' => $today, ':vi' => $visInc]);

        // 3. Top pages / products counter.
        $cleanLabel = substr(trim($label !== '' ? $label : $path), 0, 180);
        if (db_is_mysql()) {
            $pStmt = $pdo->prepare('INSERT INTO `analytics_pages` (`path`, `label`, `views`, `updated_at`) VALUES (:p, :l, 1, :u)
                ON DUPLICATE KEY UPDATE `label` = VALUES(`label`), `views` = `views` + 1, `updated_at` = VALUES(`updated_at`)');
        } else {
            $pStmt = $pdo->prepare('INSERT INTO analytics_pages (path, label, views, updated_at) VALUES (:p, :l, 1, :u)
                ON CONFLICT(path) DO UPDATE SET label = excluded.label, views = views + 1, updated_at = excluded.updated_at');
        }
        $pStmt->execute([':p' => $path, ':l' => $cleanLabel, ':u' => date('c', $now)]);
    } catch (Throwable $e) {
        // Non-fatal; never break page rendering.
    }
}

function analytics_summary(): array
{
    $out = [
        'live_now'       => 0,
        'today_views'    => 0,
        'today_visitors' => 0,
        'week_views'     => 0,
        'week_visitors'  => 0,
        'total_views'    => 0,
        'daily_series'   => [],
        'top_pages'      => [],
    ];

    try {
        $pdo = db();
        analytics_ensure_tables($pdo);

        $cutoff = time() - 300;
        $liveStmt = $pdo->prepare('SELECT COUNT(*) FROM analytics_live WHERE updated_at >= :c');
        $liveStmt->execute([':c' => $cutoff]);
        $out['live_now'] = (int) $liveStmt->fetchColumn();

        $today = date('Y-m-d');
        $tStmt = $pdo->prepare('SELECT views, visitors FROM analytics_daily WHERE day = :d LIMIT 1');
        $tStmt->execute([':d' => $today]);
        if ($row = $tStmt->fetch()) {
            $out['today_views']    = (int) ($row['views'] ?? 0);
            $out['today_visitors'] = (int) ($row['visitors'] ?? 0);
        }

        $out['total_views'] = (int) $pdo->query('SELECT COALESCE(SUM(views), 0) FROM analytics_daily')->fetchColumn();

        // Build last 7 days series (oldest -> newest)
        $daysMap = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $daysMap[$d] = ['day' => $d, 'label' => date('D', strtotime($d)), 'views' => 0, 'visitors' => 0];
        }
        $since = date('Y-m-d', strtotime('-6 days'));
        $wStmt = $pdo->prepare('SELECT day, views, visitors FROM analytics_daily WHERE day >= :s');
        $wStmt->execute([':s' => $since]);
        foreach ($wStmt->fetchAll() as $r) {
            $d = (string) ($r['day'] ?? '');
            if (isset($daysMap[$d])) {
                $daysMap[$d]['views']    = (int) ($r['views'] ?? 0);
                $daysMap[$d]['visitors'] = (int) ($r['visitors'] ?? 0);
                $out['week_views']      += $daysMap[$d]['views'];
                $out['week_visitors']   += $daysMap[$d]['visitors'];
            }
        }
        $out['daily_series'] = array_values($daysMap);

        $topStmt = $pdo->query('SELECT path, label, views FROM analytics_pages ORDER BY views DESC LIMIT 6');
        $out['top_pages'] = $topStmt ? ($topStmt->fetchAll() ?: []) : [];
    } catch (Throwable $e) {
        // Fallback zeros.
    }

    return $out;
}
