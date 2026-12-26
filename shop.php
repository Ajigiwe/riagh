<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$collectionSlug = isset($_GET['collection']) ? (string) $_GET['collection'] : '';
$activeCol      = $collectionSlug !== '' ? collection_by_slug($collectionSlug) : null;
if ($collectionSlug !== '' && !$activeCol) {
    $collectionSlug = '';
}

$q    = trim((string) ($_GET['q'] ?? ''));
$sort = (string) ($_GET['sort'] ?? 'featured');
$sorts = [
    'featured'   => 'Featured',
    'price-asc'  => 'Price: low to high',
    'price-desc' => 'Price: high to low',
    'rating'     => 'Top rated',
    'name'       => 'Name: A to Z',
];
if (!isset($sorts[$sort])) {
    $sort = 'featured';
}

// Counts per collection (for chips).
$counts = ['all' => count($products)];
foreach ($collections as $col) {
    $counts[$col['slug']] = count(products_in_collection($col['slug']));
}

// Filter.
$list = $products;
if ($activeCol) {
    $list = array_values(array_filter($list, static fn(array $p): bool => in_array($activeCol['slug'], $p['collections'], true)));
}
if ($q !== '') {
    $terms = preg_split('/\s+/', strtolower($q)) ?: [];
    $list = array_values(array_filter($list, static function (array $p) use ($terms): bool {
        $hay = strtolower(implode(' ', [
            $p['name'], $p['subtitle'], $p['category'], $p['size'] ?? '', $p['badge'] ?? '', $p['short_description'],
            implode(' ', $p['collections']), implode(' ', array_column($p['includes'] ?? [], 'name')),
        ]));
        foreach ($terms as $term) {
            if (!str_contains($hay, $term)) {
                return false;
            }
        }
        return true;
    }));
}

// Sort.
switch ($sort) {
    case 'price-asc':
        usort($list, static fn(array $a, array $b): int => $a['price'] <=> $b['price']);
        break;
    case 'price-desc':
        usort($list, static fn(array $a, array $b): int => $b['price'] <=> $a['price']);
        break;
    case 'rating':
        usort($list, static fn(array $a, array $b): int => [$b['rating'], $b['review_count']] <=> [$a['rating'], $a['review_count']]);
        break;
    case 'name':
        usort($list, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        break;
    default:
        usort($list, static fn(array $a, array $b): int => ($a['featured_rank'] ?? 99) <=> ($b['featured_rank'] ?? 99));
}

$query = array_filter([
    'collection' => $activeCol['slug'] ?? '',
    'q'          => $q,
    'sort'       => $sort !== 'featured' ? $sort : '',
], static fn(string $v): bool => $v !== '');
$clearUrl = base_url('shop.php') . ($query ? '?' . http_build_query($query) : '');

if ($activeCol) {
    $pageTitle = $activeCol['name'] . ' — Shop | riahgh';
    $pageDescription = $activeCol['tagline'] . ' ' . $activeCol['description'];
    $heroEyebrow = $activeCol['eyebrow'];
    $heroTitle = e($activeCol['name']);
    $heroLead = $activeCol['tagline'] . '. ' . $activeCol['description'];
} else {
    $pageTitle = 'Shop all supplements — riahgh';
    $pageDescription = 'Explore the full riahgh range: gut and wellness, skin and body, feminine care, and bundles. Small-batch, blended in Accra.';
    $heroEyebrow = 'The full range';
    $heroTitle = 'Every supplement, <em>in one place.</em>';
    $heroLead = 'Nine small-batch formulas for your gut, skin and whole self. Not sure where to begin? Start with a bestseller, or try the Moringa Glow Mini.';
}
if ($q !== '') {
    $pageTitle = 'Search: ' . $q . ' — riahgh';
}
$pageKey = ($activeCol && $activeCol['slug'] === 'bundles') ? 'bundles' : 'shop';
$bodyClass = 'page-shop';
render_partial('header');
?>

<section class="page-hero">
  <span class="page-hero__art" aria-hidden="true"></span>
  <div class="container">
    <nav class="breadcrumbs" aria-label="Breadcrumb">
      <a href="<?= e(base_url('index.php')) ?>">Home</a>
      <span class="sep" aria-hidden="true">/</span>
      <?php if ($activeCol): ?>
        <a href="<?= e(base_url('shop.php')) ?>">Shop</a>
        <span class="sep" aria-hidden="true">/</span>
        <span aria-current="page"><?= e($activeCol['name']) ?></span>
      <?php else: ?>
        <span aria-current="page">Shop</span>
      <?php endif; ?>
    </nav>
    <div class="page-hero__inner">
      <p class="eyebrow"><?= e($heroEyebrow) ?></p>
      <h1><?= $heroTitle ?></h1>
      <p class="page-hero__lead"><?= e($heroLead) ?></p>
    </div>
  </div>
</section>

<section class="section section--flush-top" style="padding-top:clamp(22px,3vw,36px)" aria-label="Product catalogue">
  <div class="container">
    <div class="shop-toolbar">
      <div class="shop-toolbar__row">
        <div class="filter-chips" aria-label="Filter by collection">
          <?php
          $allParams = array_filter(['q' => $q, 'sort' => $sort !== 'featured' ? $sort : ''], static fn(string $v): bool => $v !== '');
          ?>
          <a class="chip<?= !$activeCol ? ' is-active' : '' ?>" href="<?= e(base_url('shop.php') . ($allParams ? '?' . http_build_query($allParams) : '')) ?>">
            All supplements <small><?= (int) $counts['all'] ?></small>
          </a>
          <?php foreach ($collections as $col):
              $chipParams = array_filter([
                  'collection' => $col['slug'],
                  'q'          => $q,
                  'sort'       => $sort !== 'featured' ? $sort : '',
              ], static fn(string $v): bool => $v !== ''); ?>
            <a class="chip<?= $activeCol && $activeCol['slug'] === $col['slug'] ? ' is-active' : '' ?>" href="<?= e(base_url('shop.php') . '?' . http_build_query($chipParams)) ?>">
              <?= e($col['name']) ?> <small><?= (int) $counts[$col['slug']] ?></small>
            </a>
          <?php endforeach; ?>
        </div>

        <form class="shop-controls" method="get" action="<?= e(base_url('shop.php')) ?>" data-filter-form role="search">
          <?php if ($activeCol): ?><input type="hidden" name="collection" value="<?= e($activeCol['slug']) ?>"><?php endif; ?>
          <label class="input-pill">
            <span class="sr-only">Search supplements</span>
            <?= icon('search') ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search supplements…" autocomplete="off">
          </label>
          <button class="btn btn--primary btn--sm" type="submit">Search</button>
          <label class="select-pill">
            <span class="sr-only">Sort by</span>
            <select name="sort" aria-label="Sort products">
              <?php foreach ($sorts as $key => $label): ?>
                <option value="<?= e($key) ?>"<?= $sort === $key ? ' selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <?= icon('chevron-down') ?>
          </label>
          <noscript><button class="btn btn--outline btn--sm" type="submit">Apply</button></noscript>
        </form>
      </div>

      <div class="results-bar">
        <p>
          Showing <strong><?= count($list) ?></strong> of <?= count($products) ?> supplements
          <?php if ($activeCol): ?> in <strong><?= e($activeCol['name']) ?></strong><?php endif; ?>
          <?php if ($q !== ''): ?> for “<strong><?= e($q) ?></strong>”<?php endif; ?>
        </p>
        <?php if ($activeCol || $q !== '' || $sort !== 'featured'): ?>
          <a class="results-bar__clear" href="<?= e(base_url('shop.php')) ?>">Clear all filters</a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (empty($list)): ?>
      <div class="empty-state">
        <span class="empty-state__icon"><?= icon('search') ?></span>
        <h2>No supplements matched that search</h2>
        <p>Try a simpler word like “moringa”, “gut” or “bundle”, or browse the full range to find your supplement.</p>
        <a class="btn btn--primary" href="<?= e(base_url('shop.php')) ?>">View all supplements <?= icon('arrow-right', 'icon-xs') ?></a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($list as $i => $product): ?>
          <?php render_partial('product-card', ['product' => $product, 'cardIndex' => $i % 4]); ?>
        <?php endforeach; ?>
      </div>

      <div class="empty-state" style="margin-top:clamp(28px,4vw,48px); border-style:solid; border-color:var(--line); background:var(--olive-50)">
        <h2 style="font-size:clamp(1.6rem,2.6vw,2.1rem)">Not sure which supplement is right for you?</h2>
        <p>Tell us a little about your wellness goals and we’ll point you to the best women’s formula to start with — no pressure, just honest advice.</p>
        <div style="display:flex;flex-wrap:wrap;gap:10px;justify-content:center">
          <a class="btn btn--primary" href="<?= e(whatsapp_link('Hi riahgh! I’m not sure which supplement to start with. Can you help me choose?')) ?>" target="_blank" rel="noopener"><?= icon('whatsapp', 'icon-xs') ?> Ask on WhatsApp</a>
          <a class="btn btn--outline" href="<?= e(base_url('faq.php')) ?>">Read the FAQs</a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php render_partial('footer'); ?>
