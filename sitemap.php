<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'riahgh.com';
$baseAbs = $scheme . '://' . $host . rtrim(base_url(''), '/');

$urls = [
    ['loc' => $baseAbs . '/',              'changefreq' => 'daily',   'priority' => '1.0'],
    ['loc' => $baseAbs . '/shop.php',      'changefreq' => 'daily',   'priority' => '0.9'],
    ['loc' => $baseAbs . '/reviews.php',   'changefreq' => 'weekly',  'priority' => '0.8'],
    ['loc' => $baseAbs . '/story.php',     'changefreq' => 'monthly', 'priority' => '0.7'],
    ['loc' => $baseAbs . '/faq.php',       'changefreq' => 'monthly', 'priority' => '0.7'],
    ['loc' => $baseAbs . '/where-to-buy.php', 'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $baseAbs . '/wholesale.php', 'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $baseAbs . '/contact.php',   'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $baseAbs . '/policies.php',  'changefreq' => 'yearly',  'priority' => '0.4'],
];

foreach ($collections as $col) {
    $slug = (string) ($col['slug'] ?? '');
    if ($slug !== '') {
        $urls[] = [
            'loc'        => $baseAbs . '/shop.php?collection=' . rawurlencode($slug),
            'changefreq' => 'daily',
            'priority'   => '0.85',
        ];
    }
}

foreach ($products as $p) {
    $slug = (string) ($p['slug'] ?? '');
    if ($slug !== '') {
        $urls[] = [
            'loc'        => $baseAbs . '/product.php?slug=' . rawurlencode($slug),
            'changefreq' => 'weekly',
            'priority'   => '0.8',
            'lastmod'    => date('Y-m-d'),
        ];
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($urls as $u): ?>
  <url>
    <loc><?= htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') ?></loc>
    <?php if (!empty($u['lastmod'])): ?><lastmod><?= htmlspecialchars($u['lastmod'], ENT_XML1, 'UTF-8') ?></lastmod><?php endif; ?>
    <changefreq><?= $u['changefreq'] ?></changefreq>
    <priority><?= $u['priority'] ?></priority>
  </url>
<?php endforeach; ?>
</urlset>
