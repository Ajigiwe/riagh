<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials/layout.php';
require_once dirname(__DIR__) . '/app/product_presets.php';
admin_require_perm('products');

$catalogue = json_read('products.json');
$colList   = json_read('collections.json');

/**
 * Validates and saves multiple uploaded product images.
 * Returns ['images' => [...], 'errors' => [...]].
 */
function handle_product_image_uploads(string $slug, string $altDefault): array
{
    $out = ['images' => [], 'errors' => []];
    if (empty($_FILES['images']) || !is_array($_FILES['images']['name'])) {
        return $out;
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    $maxBytes  = 5 * 1024 * 1024; // 5 MB per image
    $uploadDir = RIAGH_ROOT . '/assets/img/products/uploads';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
        $out['errors'][] = 'Could not create assets/img/products/uploads directory.';
        return $out;
    }

    $finfo = class_exists('finfo') ? new finfo(FILEINFO_MIME_TYPE) : null;
    $count = count($_FILES['images']['name']);
    for ($i = 0; $i < $count; $i++) {
        $err  = (int) ($_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        $name = (string) ($_FILES['images']['name'][$i] ?? 'image');
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($err !== UPLOAD_ERR_OK) {
            $out['errors'][] = "Upload failed for '{$name}' (error code {$err}).";
            continue;
        }
        $size = (int) ($_FILES['images']['size'][$i] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            $out['errors'][] = "'{$name}' exceeds the 5 MB limit.";
            continue;
        }
        $tmp  = (string) ($_FILES['images']['tmp_name'][$i] ?? '');
        $mime = $finfo ? (string) $finfo->file($tmp) : (string) (mime_content_type($tmp) ?: '');
        if (!isset($allowedMime[$mime])) {
            $out['errors'][] = "'{$name}' is not a supported image type (JPG, PNG, WEBP or GIF).";
            continue;
        }
        $ext      = $allowedMime[$mime];
        $filename = $slug . '-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        $dest     = $uploadDir . '/' . $filename;
        if (!move_uploaded_file($tmp, $dest)) {
            $out['errors'][] = "Could not save '{$name}'.";
            continue;
        }
        optimize_uploaded_product_image($dest, $mime);
        $out['images'][] = [
            'src' => 'assets/img/products/uploads/' . $filename,
            'alt' => $altDefault,
        ];
    }
    return $out;
}

/**
 * Resizes and compresses uploaded product images (max 1200px) when GD is available.
 */
function optimize_uploaded_product_image(string $path, string $mime): void
{
    optimize_product_image_file($path, $mime);
}

/* POST actions: save / delete / toggle_featured */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null)) {
        admin_flash('error', 'Session expired. Please try again.');
        admin_redirect('products.php');
    }
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'toggle_featured') {
        $slug = (string) ($_POST['slug'] ?? '');
        foreach ($catalogue as &$p) {
            if (($p['slug'] ?? '') === $slug) {
                $p['featured'] = empty($p['featured']);
                break;
            }
        }
        unset($p);
        if (data_write('products.json', $catalogue)) {
            admin_flash('success', 'Featured status updated.');
        } else {
            admin_flash('error', 'Could not save products.json.');
        }
        admin_redirect('products.php');
    }

    if ($action === 'delete') {
        $slug = (string) ($_POST['slug'] ?? '');
        $filtered = array_values(array_filter($catalogue, static fn(array $p): bool => ($p['slug'] ?? '') !== $slug));
        if (count($filtered) < count($catalogue) && data_write('products.json', $filtered)) {
            admin_flash('success', 'Product removed from catalogue.');
        } else {
            admin_flash('error', 'Could not delete product.');
        }
        admin_redirect('products.php');
    }

    if ($action === 'save') {
        $originalSlug = trim((string) ($_POST['original_slug'] ?? ''));
        $name         = trim((string) ($_POST['name'] ?? ''));
        $slug         = admin_slugify((string) ($_POST['slug'] ?? '') ?: $name);
        $shortName    = trim((string) ($_POST['short_name'] ?? '')) ?: $name;
        $subtitle     = trim((string) ($_POST['subtitle'] ?? ''));
        $price        = (float) ($_POST['price'] ?? 0);
        $compareRaw   = trim((string) ($_POST['compare_at_price'] ?? ''));
        $compareAt    = ($compareRaw !== '' && (float) $compareRaw > $price) ? (float) $compareRaw : null;
        $wholesaleRaw = trim((string) ($_POST['wholesale_price'] ?? ''));
        $wholesalePrice = ($wholesaleRaw !== '' && (float) $wholesaleRaw > 0) ? (float) $wholesaleRaw : null;
        $wholesaleMoqRaw = trim((string) ($_POST['wholesale_moq'] ?? ''));
        $wholesaleMoq = $wholesalePrice !== null ? max(1, (int) $wholesaleMoqRaw) : null;
        $badge        = trim((string) ($_POST['badge'] ?? ''));
        if ($badge === '' && $compareAt !== null) {
            $saveAmt = $compareAt - $price;
            $badge = 'Save ' . money($saveAmt);
        }
        $badge = $badge !== '' ? $badge : null;
        $category     = trim((string) ($_POST['category'] ?? 'Wellness'));
        $size         = trim((string) ($_POST['size'] ?? ''));
        $shortDesc    = trim((string) ($_POST['short_description'] ?? ''));
        $descText     = trim((string) ($_POST['description'] ?? ''));
        $benefitsRaw  = trim((string) ($_POST['benefits'] ?? ''));
        $howToUseRaw  = trim((string) ($_POST['how_to_use'] ?? ''));
        $ingredients  = trim((string) ($_POST['ingredients'] ?? ''));
        $allergens    = trim((string) ($_POST['allergens'] ?? ''));
        $important    = trim((string) ($_POST['important'] ?? ''));
        $featured     = !empty($_POST['featured']);
        $isBundle     = !empty($_POST['is_bundle']);
        $rating       = max(0.0, min(5.0, (float) ($_POST['rating'] ?? 4.8)));
        $reviewCount  = max(0, (int) ($_POST['review_count'] ?? 0));
        $selectedCols = array_values(array_intersect(
            array_map('strval', (array) ($_POST['collections'] ?? [])),
            array_column($colList, 'slug')
        ));
        if (empty($selectedCols)) {
            $selectedCols = [$colList[0]['slug'] ?? 'wellness'];
        }
        $paragraphs  = array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', $descText) ?: [])));
        $benefits    = array_values(array_filter(array_map(static fn(string $s): string => trim(ltrim($s, "-*• \t")), preg_split('/\R/', $benefitsRaw) ?: [])));
        $howToUse    = array_values(array_filter(array_map(static fn(string $s): string => trim(ltrim($s, "-*• \t")), preg_split('/\R/', $howToUseRaw) ?: [])));

        if ($name === '' || $slug === '') {
            admin_flash('error', 'Product name and slug are required.');
            admin_redirect($originalSlug !== '' ? 'products.php?edit=' . urlencode($originalSlug) : 'products.php?new=1');
        }
        if ($price <= 0) {
            admin_flash('error', 'Price must be greater than zero.');
            admin_redirect($originalSlug !== '' ? 'products.php?edit=' . urlencode($originalSlug) : 'products.php?new=1');
        }

        // Prevent duplicate slugs on create or rename.
        foreach ($catalogue as $existing) {
            if ($existing['slug'] === $slug && $existing['slug'] !== $originalSlug) {
                admin_flash('error', "Another product already uses the slug '{$slug}'.");
                admin_redirect($originalSlug !== '' ? 'products.php?edit=' . urlencode($originalSlug) : 'products.php?new=1');
            }
        }

        // Upload any newly selected images (multiple supported).
        $uploadResult = handle_product_image_uploads($slug, $name);
        $newImages    = $uploadResult['images'];
        foreach ($uploadResult['errors'] as $uploadErr) {
            admin_flash('error', $uploadErr);
        }

        $updated = false;
        if ($originalSlug !== '') {
            $removeList  = array_map('strval', (array) ($_POST['remove_images'] ?? []));
            $altMap      = (array) ($_POST['image_alts'] ?? []);
            $primarySrc  = (string) ($_POST['primary_image'] ?? '');

            foreach ($catalogue as &$p) {
                if (($p['slug'] ?? '') === $originalSlug) {
                    // Build kept existing images list.
                    $keptImages = [];
                    foreach ((array) ($p['images'] ?? []) as $idx => $img) {
                        $src = (string) ($img['src'] ?? '');
                        if ($src === '' || in_array($src, $removeList, true)) {
                            // Remove uploaded file from disk when deleted.
                            if (str_starts_with($src, 'assets/img/products/uploads/')) {
                                $full = RIAGH_ROOT . '/' . $src;
                                if (is_file($full)) {
                                    @unlink($full);
                                }
                            }
                            continue;
                        }
                        $alt = isset($altMap[$idx]) ? trim((string) $altMap[$idx]) : (string) ($img['alt'] ?? $name);
                        $keptImages[] = [
                            'src' => $src,
                            'alt' => $alt !== '' ? $alt : $name,
                        ];
                    }

                    $allImages = array_merge($keptImages, $newImages);
                    if ($primarySrc !== '' && count($allImages) > 1) {
                        usort($allImages, static function (array $a, array $b) use ($primarySrc): int {
                            return ($a['src'] === $primarySrc ? -1 : 0) <=> ($b['src'] === $primarySrc ? -1 : 0);
                        });
                    }
                    if (empty($allImages)) {
                        $fallbackCol = is_file(RIAGH_ROOT . '/assets/img/collections/' . $selectedCols[0] . '.svg') ? $selectedCols[0] : 'wellness';
                        $allImages = [
                            ['src' => 'assets/img/collections/' . $fallbackCol . '.svg', 'alt' => $name],
                        ];
                    }

                    $p['slug']              = $slug;
                    $p['name']              = $name;
                    $p['short_name']        = $shortName;
                    $p['subtitle']          = $subtitle;
                    $p['price']             = $price;
                    $p['compare_at_price']  = $compareAt;
                    $p['wholesale_price']   = $wholesalePrice;
                    $p['wholesale_moq']     = $wholesaleMoq;
                    $p['badge']             = $badge;
                    $p['category']          = $category;
                    $p['size']              = $size;
                    $p['collections']       = $selectedCols;
                    $p['featured']          = $featured;
                    $p['is_bundle']         = $isBundle;
                    $p['rating']            = $rating;
                    $p['review_count']      = $reviewCount;
                    $p['images']            = $allImages;
                    $p['short_description'] = $shortDesc;
                    if (!empty($paragraphs)) {
                        $p['description'] = $paragraphs;
                    }
                    $p['benefits']          = $benefits;
                    $p['how_to_use']        = $howToUse;
                    $p['ingredients']       = $ingredients;
                    $p['allergens']         = $allergens;
                    $p['important']         = $important;
                    $updated = true;
                    break;
                }
            }
            unset($p);
        }

        if (!$updated) {
            $initialImages = !empty($newImages)
                ? $newImages
                : [['src' => 'assets/img/collections/' . $selectedCols[0] . '.svg', 'alt' => $name]];

            $catalogue[] = [
                'slug'              => $slug,
                'name'              => $name,
                'short_name'        => $shortName,
                'subtitle'          => $subtitle,
                'price'             => $price,
                'compare_at_price'  => $compareAt,
                'wholesale_price'   => $wholesalePrice,
                'wholesale_moq'     => $wholesaleMoq,
                'badge'             => $badge,
                'category'          => $category,
                'collections'       => $selectedCols,
                'featured'          => $featured,
                'featured_rank'     => count($catalogue) + 1,
                'is_bundle'         => $isBundle,
                'rating'            => $rating,
                'review_count'      => $reviewCount,
                'art'               => 'pouch',
                'art_tone'          => 'sage',
                'size'              => $size,
                'images'            => $initialImages,
                'short_description' => $shortDesc,
                'description'       => $paragraphs ?: [$shortDesc],
                'benefits'          => $benefits,
                'how_to_use'        => $howToUse,
                'ingredients'       => $ingredients,
                'allergens'         => $allergens,
                'faqs'              => [],
                'important'         => $important,
                'reviews'           => [],
                'pairs_with'        => [],
            ];
        }

        if (data_write('products.json', $catalogue)) {
            $imgNote = !empty($newImages) ? ' (' . count($newImages) . ' image' . (count($newImages) === 1 ? '' : 's') . ' uploaded)' : '';
            admin_flash('success', ($updated ? "Saved changes to '{$name}'" : "Added '{$name}' to the catalogue") . $imgNote . '.');
            admin_redirect('products.php');
        }
        admin_flash('error', 'Could not write data/products.json. Check permissions.');
        admin_redirect('products.php');
    }
}

/* Edit / New form */
$editSlug = isset($_GET['edit']) ? trim((string) $_GET['edit']) : '';
$isNew    = isset($_GET['new']);
if ($isNew || $editSlug !== '') {
    $product = null;
    if ($editSlug !== '') {
        foreach ($catalogue as $p) {
            if (($p['slug'] ?? '') === $editSlug) {
                $product = $p;
                break;
            }
        }
    }
    if ($editSlug !== '' && !$product) {
        admin_flash('error', 'Product not found.');
        admin_redirect('products.php');
    }
    $v = static fn(string $k, mixed $d = ''): mixed => $product[$k] ?? $d;
    $descJoined     = $product ? implode("\n\n", (array) ($product['description'] ?? [])) : '';
    $benefitsJoined = $product ? implode("\n", (array) ($product['benefits'] ?? [])) : '';
    $howToUseJoined = $product ? implode("\n", (array) ($product['how_to_use'] ?? [])) : '';
    $selectedCols   = $product ? (array) ($product['collections'] ?? []) : ['wellness'];
    $presets        = riahgh_product_presets();

    admin_header($product ? 'Edit ' . $product['name'] : 'Add product', 'products');
    ?>
    <div class="adm-head">
      <div>
        <p style="margin-bottom:6px"><a href="<?= e(admin_url('products.php')) ?>" class="muted" style="font-size:.86rem">← All products</a></p>
        <h1><?= $product ? 'Edit ' . e($product['name']) : 'Add new product' ?></h1>
      </div>
      <?php if ($product): ?>
        <a class="btn btn--outline" href="<?= e(store_url('product.php?slug=' . urlencode($product['slug']))) ?>" target="_blank" rel="noopener"><?= icon('arrow-up-right', 'icon-sm') ?> View on storefront</a>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card__body">
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="original_slug" value="<?= e($product['slug'] ?? '') ?>">

          <div class="field field--full" style="margin-bottom:16px;padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--olive-50)">
            <label for="pPreset">Quick-fill from product writeup (<?= count($presets) ?> products &amp; combos)</label>
            <div class="preset-row" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:4px">
              <select id="pPreset" style="flex:1 1 220px;min-width:0;max-width:100%">
                <option value="">— Choose a product writeup to auto-fill details —</option>
                <?php foreach ($presets as $idx => $pr): ?>
                  <option value="<?= (int) $idx ?>"><?= ($idx + 1) . '. ' . e((string) $pr['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn--outline btn--sm" type="button" id="applyPresetBtn">Fill details</button>
            </div>
            <span class="field__hint">Fills Name, Pack Size, Description, Key Benefits, How to Use, Ingredients, Allergens &amp; Storage/Caution. Price &amp; images stay yours.</span>
          </div>

          <div class="form-grid">
            <div class="field">
              <label for="pName">Product name *</label>
              <input id="pName" type="text" name="name" value="<?= e((string) $v('name')) ?>" required>
            </div>
            <div class="field">
              <label for="pShort">Short name</label>
              <input id="pShort" type="text" name="short_name" value="<?= e((string) $v('short_name')) ?>">
            </div>
            <div class="field">
              <label for="pSlug">URL slug *</label>
              <input id="pSlug" type="text" name="slug" value="<?= e((string) $v('slug')) ?>" placeholder="auto-generated-from-name">
              <span class="field__hint">Lowercase letters, numbers and hyphens.</span>
            </div>
            <div class="field">
              <label for="pSubtitle">Subtitle</label>
              <input id="pSubtitle" type="text" name="subtitle" value="<?= e((string) $v('subtitle')) ?>" placeholder="e.g. Daily gut &amp; glow drink · 30 servings">
            </div>
            <div class="field">
              <label for="pPrice">Price (GH₵) *</label>
              <input id="pPrice" type="number" step="0.01" min="1" name="price" value="<?= e((string) $v('price')) ?>" required>
            </div>
            <div class="field">
              <label for="pWholesale">Wholesale price (GH₵)</label>
              <input id="pWholesale" type="number" step="0.01" min="0" name="wholesale_price" value="<?= e((string) ($v('wholesale_price') ?? '')) ?>" placeholder="e.g. 50">
              <span class="field__hint">Optional. Shown as a wholesale offer on the product page.</span>
            </div>
            <div class="field">
              <label for="pWholesaleMoq">Wholesale minimum order (units)</label>
              <input id="pWholesaleMoq" type="number" min="1" step="1" name="wholesale_moq" value="<?= e((string) ($v('wholesale_moq') ?? '')) ?>" placeholder="e.g. 12">
              <span class="field__hint">Minimum units per wholesale order.</span>
            </div>
            <div class="field">
              <label for="pCompare">Original price (slashed-out sale, GH₵)</label>
              <input id="pCompare" type="number" step="0.01" min="0" name="compare_at_price" value="<?= e((string) ($v('compare_at_price') ?? '')) ?>" placeholder="Higher than sale price, e.g. 300">
              <span class="field__hint">Leave blank if not on sale. If higher than Price, it shows slashed out and auto-adds a “Save GH₵…” badge.</span>
            </div>
            <div class="field">
              <label for="pCategory">Category</label>
              <?php
                $curCat = (string) $v('category', 'Wellness');
                $mainCats = ['Wellness', 'Weight Management', 'Feminine Products', 'Supplements'];
              ?>
              <select id="pCategory" name="category">
                <?php foreach ($mainCats as $catOpt): ?>
                  <option value="<?= e($catOpt) ?>"<?= $curCat === $catOpt ? ' selected' : '' ?>><?= e($catOpt) ?></option>
                <?php endforeach; ?>
                <?php if (!in_array($curCat, $mainCats, true) && $curCat !== ''): ?>
                  <option value="<?= e($curCat) ?>" selected><?= e($curCat) ?></option>
                <?php endif; ?>
              </select>
            </div>
            <div class="field">
              <label for="pSize">Size / pack details</label>
              <input id="pSize" type="text" name="size" value="<?= e((string) $v('size')) ?>" placeholder="e.g. 330g pouch · 30 servings">
            </div>
            <div class="field">
              <label for="pBadge">Badge (optional)</label>
              <input id="pBadge" type="text" name="badge" value="<?= e((string) ($v('badge') ?? '')) ?>" placeholder="e.g. Bestseller, New, Save 15%">
            </div>
            <div class="field">
              <label>Collections</label>
              <div class="check-row">
                <?php foreach ($colList as $c): ?>
                  <label class="check-item">
                    <input type="checkbox" name="collections[]" value="<?= e($c['slug']) ?>"<?= in_array($c['slug'], $selectedCols, true) ? ' checked' : '' ?>>
                    <span><?= e($c['name']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>
            <div class="field">
              <label for="pRating">Rating (0–5)</label>
              <input id="pRating" type="number" step="0.1" min="0" max="5" name="rating" value="<?= e((string) $v('rating', 4.8)) ?>">
            </div>
            <div class="field">
              <label for="pReviews">Review count</label>
              <input id="pReviews" type="number" min="0" name="review_count" value="<?= e((string) $v('review_count', 0)) ?>">
            </div>
            <div class="field field--full">
              <div class="check-row">
                <label class="check-item">
                  <input type="checkbox" name="featured" value="1"<?= !empty($v('featured', false)) ? ' checked' : '' ?>>
                  <span><strong>Featured</strong> (show on homepage bestsellers)</span>
                </label>
                <label class="check-item">
                  <input type="checkbox" name="is_bundle" value="1"<?= !empty($v('is_bundle', false)) ? ' checked' : '' ?>>
                  <span><strong>Bundle</strong></span>
                </label>
              </div>
            </div>
            <div class="field field--full">
              <label for="pImages">Product images</label>
              <?php if ($product && !empty($product['images'])): ?>
                <div class="img-gallery">
                  <?php foreach ((array) $product['images'] as $idx => $img):
                      $src = (string) ($img['src'] ?? '');
                      $alt = (string) ($img['alt'] ?? '');
                      $isFirst = $idx === 0; ?>
                    <div class="img-tile<?= $isFirst ? ' is-primary' : '' ?>">
                      <div class="img-tile__media">
                        <img src="<?= e(store_url($src)) ?>" alt="<?= e($alt) ?>" loading="lazy">
                        <?php if ($isFirst): ?><span class="img-tile__badge">Primary</span><?php endif; ?>
                      </div>
                      <div class="img-tile__body">
                        <input type="text" name="image_alts[<?= (int) $idx ?>]" value="<?= e($alt) ?>" placeholder="Alt text">
                        <div class="img-tile__controls">
                          <label class="check-item" style="font-size:.76rem">
                            <input type="radio" name="primary_image" value="<?= e($src) ?>"<?= $isFirst ? ' checked' : '' ?>>
                            <span>Primary</span>
                          </label>
                          <label class="check-item" style="font-size:.76rem;color:var(--danger);padding:3px 8px;border:1px solid rgba(180,67,44,.25);border-radius:99px;background:rgba(180,67,44,.06)">
                            <input type="checkbox" name="remove_images[]" value="<?= e($src) ?>" data-remove-img>
                            <span>Remove</span>
                          </label>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <div class="upload-zone" id="uploadZone">
                <input id="pImages" type="file" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
                <span class="field__hint"><?= $product ? '<strong>Add more images:</strong> pick one or more files (you can tap again to queue extra photos; existing images are kept unless marked Remove).' : 'Select one or multiple images (JPG, PNG, WEBP, GIF — max 5 MB each).' ?> Auto-optimized on upload.</span>
                <div class="preview-strip" id="uploadPreview" hidden></div>
              </div>
            </div>

            <div class="field field--full">
              <label for="pShortDesc">Short description</label>
              <textarea id="pShortDesc" name="short_description" style="min-height:74px"><?= e((string) $v('short_description')) ?></textarea>
            </div>
            <div class="field field--full">
              <label for="pDesc">Full description</label>
              <textarea id="pDesc" name="description" style="min-height:130px"><?= e($descJoined) ?></textarea>
              <span class="field__hint">Separate paragraphs with a blank line.</span>
            </div>
            <div class="field field--full">
              <label for="pBenefits">Key benefits (one per line)</label>
              <textarea id="pBenefits" name="benefits" style="min-height:95px" placeholder="Supports smooth, nourished skin&#10;Supports women’s hormonal balance"><?= e($benefitsJoined) ?></textarea>
            </div>
            <div class="field field--full">
              <label for="pHowToUse">How to use (one step per line)</label>
              <textarea id="pHowToUse" name="how_to_use" style="min-height:85px" placeholder="Take 1–2 capsules daily with water."><?= e($howToUseJoined) ?></textarea>
            </div>
            <div class="field field--full">
              <label for="pIng">Contents &amp; key ingredients</label>
              <textarea id="pIng" name="ingredients" style="min-height:85px"><?= e((string) $v('ingredients')) ?></textarea>
            </div>
            <div class="field field--full">
              <label for="pAllergens">Dietary info / free from / allergens</label>
              <textarea id="pAllergens" name="allergens" style="min-height:65px" placeholder="e.g. Vegan-friendly, dairy-free, soy-free. Contains Fish."><?= e((string) $v('allergens')) ?></textarea>
            </div>
            <div class="field field--full">
              <label for="pImportant">Storage &amp; caution (important information)</label>
              <textarea id="pImportant" name="important" style="min-height:80px" placeholder="Store in a cool, dry place away from direct sunlight..."><?= e((string) $v('important')) ?></textarea>
            </div>
          </div>

          <div class="form-actions">
            <a class="btn btn--outline" href="<?= e(admin_url('products.php')) ?>">Cancel</a>
            <button class="btn btn--primary" type="submit"><?= $product ? 'Save changes' : 'Create product' ?></button>
          </div>
        </form>
      </div>
    </div>
    <script>
    (() => {
      const presets = <?= json_encode($presets, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
      const sel = document.getElementById('pPreset');
      const btn = document.getElementById('applyPresetBtn');
      const isEdit = <?= $product ? 'true' : 'false' ?>;
      if (sel && btn) {
        btn.addEventListener('click', () => {
          const idx = sel.value;
          if (idx === '' || !presets[idx]) return;
          const p = presets[idx];
          const setVal = (id, val) => { const el = document.getElementById(id); if (el && val !== undefined) el.value = val; };
          setVal('pName', p.name || '');
          setVal('pShort', p.short_name || '');
          if (!isEdit || !document.getElementById('pSlug')?.value.trim()) {
            setVal('pSlug', p.slug || '');
          }
          setVal('pSubtitle', p.subtitle || '');
          if (p.price !== undefined && p.price !== null && p.price !== '') {
            setVal('pPrice', p.price);
          }
          setVal('pWholesale', (p.wholesale_price !== undefined && p.wholesale_price !== null) ? p.wholesale_price : '');
          setVal('pWholesaleMoq', (p.wholesale_moq !== undefined && p.wholesale_moq !== null) ? p.wholesale_moq : '');
          setVal('pCategory', p.category || '');
          setVal('pSize', p.size || '');
          setVal('pShortDesc', p.short_description || '');
          setVal('pDesc', Array.isArray(p.description) ? p.description.join('\n\n') : (p.description || ''));
          setVal('pBenefits', Array.isArray(p.benefits) ? p.benefits.join('\n') : '');
          setVal('pHowToUse', Array.isArray(p.how_to_use) ? p.how_to_use.join('\n') : '');
          setVal('pIng', p.ingredients || '');
          setVal('pAllergens', p.allergens || '');
          setVal('pImportant', p.important || '');
          const bundleCb = document.querySelector('input[name="is_bundle"]');
          if (bundleCb && typeof p.is_bundle === 'boolean') {
            bundleCb.checked = p.is_bundle;
          }
          if (Array.isArray(p.collections)) {
            document.querySelectorAll('input[name="collections[]"]').forEach((cb) => {
              cb.checked = p.collections.includes(cb.value);
            });
          }
        });
      }

      document.querySelectorAll('[data-remove-img]').forEach((cb) => {
        cb.addEventListener('change', () => {
          const tile = cb.closest('.img-tile');
          const lbl = cb.nextElementSibling;
          if (tile) tile.style.opacity = cb.checked ? '0.42' : '';
          if (lbl) lbl.textContent = cb.checked ? 'Removing on save' : 'Remove';
        });
      });

      const input = document.getElementById('pImages');
      const strip = document.getElementById('uploadPreview');
      if (!input || !strip) return;
      const dt = typeof DataTransfer !== 'undefined' ? new DataTransfer() : null;

      const renderPreviews = () => {
        strip.innerHTML = '';
        const files = Array.from(input.files || []);
        if (!files.length) { strip.hidden = true; return; }
        strip.hidden = false;
        files.forEach((file, idx) => {
          if (!file.type.startsWith('image/')) return;
          const wrap = document.createElement('div');
          wrap.style.cssText = 'position:relative;display:inline-block';
          const img = document.createElement('img');
          img.alt = file.name;
          img.title = file.name;
          img.src = URL.createObjectURL(file);
          img.onload = () => URL.revokeObjectURL(img.src);
          wrap.appendChild(img);
          if (dt) {
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.textContent = '×';
            rm.title = 'Remove from upload queue';
            rm.style.cssText = 'position:absolute;top:-6px;right:-6px;width:20px;height:20px;border-radius:50%;border:0;background:#b4432c;color:#fff;font-size:13px;line-height:1;cursor:pointer;display:grid;place-items:center';
            rm.addEventListener('click', () => {
              const next = new DataTransfer();
              Array.from(dt.files).forEach((f, i) => { if (i !== idx) next.items.add(f); });
              dt.items.clear();
              Array.from(next.files).forEach((f) => dt.items.add(f));
              input.files = dt.files;
              renderPreviews();
            });
            wrap.appendChild(rm);
          }
          strip.appendChild(wrap);
        });
      };

      input.addEventListener('change', () => {
        if (dt) {
          Array.from(input.files || []).forEach((f) => dt.items.add(f));
          input.files = dt.files;
        }
        renderPreviews();
      });
    })();
    </script>
    <?php
    admin_footer();
    exit;
}

/* Catalogue list */
$qFilter      = trim((string) ($_GET['q'] ?? ''));
$catFilter    = trim((string) ($_GET['cat'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$sortBy       = trim((string) ($_GET['sort'] ?? 'default'));

$allCategories = ['Wellness', 'Weight Management', 'Feminine Products', 'Supplements'];
foreach ($catalogue as $item) {
    $c = trim((string) ($item['category'] ?? ''));
    if ($c !== '' && !in_array($c, $allCategories, true)) {
        $allCategories[] = $c;
    }
}

$filtered = array_values(array_filter($catalogue, static function (array $p) use ($qFilter, $catFilter, $statusFilter): bool {
    if ($catFilter !== '' && strcasecmp((string) ($p['category'] ?? ''), $catFilter) !== 0) {
        return false;
    }
    if ($statusFilter === 'featured' && empty($p['featured'])) {
        return false;
    }
    if ($statusFilter === 'standard' && !empty($p['featured'])) {
        return false;
    }
    if ($statusFilter === 'sale') {
        $price   = (float) ($p['price'] ?? 0);
        $compare = (float) ($p['compare_at_price'] ?? 0);
        if ($compare <= $price) {
            return false;
        }
    }
    if ($qFilter !== '') {
        $haystack = implode(' ', [
            (string) ($p['name'] ?? ''),
            (string) ($p['slug'] ?? ''),
            (string) ($p['category'] ?? ''),
            (string) ($p['size'] ?? ''),
            (string) ($p['subtitle'] ?? ''),
        ]);
        if (stripos($haystack, $qFilter) === false) {
            return false;
        }
    }
    return true;
}));

if ($sortBy !== '' && $sortBy !== 'default') {
    if ($sortBy === 'newest') {
        // Catalogue order is oldest first (new products are appended); reverse it for newest first.
        $catalogueOrder = array_flip(array_map(static fn(array $p): string => (string) ($p['slug'] ?? ''), $catalogue));
        usort($filtered, static function (array $a, array $b) use ($catalogueOrder): int {
            $ia = $catalogueOrder[(string) ($a['slug'] ?? '')] ?? -1;
            $ib = $catalogueOrder[(string) ($b['slug'] ?? '')] ?? -1;
            return $ib <=> $ia;
        });
    } else {
    usort($filtered, static function (array $a, array $b) use ($sortBy): int {
        return match ($sortBy) {
            'name_asc'    => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')),
            'name_desc'   => strcasecmp((string) ($b['name'] ?? ''), (string) ($a['name'] ?? '')),
            'price_asc'   => ((float) ($a['price'] ?? 0)) <=> ((float) ($b['price'] ?? 0)),
            'price_desc'  => ((float) ($b['price'] ?? 0)) <=> ((float) ($a['price'] ?? 0)),
            'rating_desc' => ((float) ($b['rating'] ?? 0)) <=> ((float) ($a['rating'] ?? 0)),
            default       => 0,
        };
    });
    }
}
$hasActiveFilter = ($qFilter !== '' || $catFilter !== '' || $statusFilter !== '' || ($sortBy !== '' && $sortBy !== 'default'));

admin_header('Products', 'products');
?>
<div class="adm-head">
  <div>
    <h1>Products</h1>
    <p class="adm-head__sub">
      <?= $hasActiveFilter
          ? 'Showing ' . count($filtered) . ' of ' . count($catalogue) . ' products'
          : count($catalogue) . ' products in catalogue' ?>.
    </p>
  </div>
  <div class="adm-head__actions">
    <a class="btn btn--primary" href="<?= e(admin_url('products.php?new=1')) ?>"><?= icon('plus', 'icon-sm') ?> Add product</a>
  </div>
</div>

<form class="adm-filter-bar" method="get" action="<?= e(admin_url('products.php')) ?>" id="prodFilterForm">
  <input class="search-input" type="search" name="q" value="<?= e($qFilter) ?>" placeholder="Search name, category, size…" aria-label="Search products">
  <select class="adm-filter-select" name="cat" aria-label="Filter by category" onchange="this.form.submit()">
    <option value="">All categories</option>
    <?php foreach ($allCategories as $catOpt): ?>
      <option value="<?= e($catOpt) ?>"<?= $catFilter === $catOpt ? ' selected' : '' ?>><?= e($catOpt) ?></option>
    <?php endforeach; ?>
  </select>
  <select class="adm-filter-select" name="status" aria-label="Filter by status" onchange="this.form.submit()">
    <option value="">All statuses</option>
    <option value="featured"<?= $statusFilter === 'featured' ? ' selected' : '' ?>>Featured only</option>
    <option value="standard"<?= $statusFilter === 'standard' ? ' selected' : '' ?>>Standard only</option>
    <option value="sale"<?= $statusFilter === 'sale' ? ' selected' : '' ?>>On sale</option>
  </select>
  <select class="adm-filter-select" name="sort" aria-label="Sort products" onchange="this.form.submit()">
    <option value="default"<?= $sortBy === 'default' ? ' selected' : '' ?>>Sort: Default</option>
    <option value="newest"<?= $sortBy === 'newest' ? ' selected' : '' ?>>Newest to oldest</option>
    <option value="name_asc"<?= $sortBy === 'name_asc' ? ' selected' : '' ?>>Name (A → Z)</option>
    <option value="name_desc"<?= $sortBy === 'name_desc' ? ' selected' : '' ?>>Name (Z → A)</option>
    <option value="price_asc"<?= $sortBy === 'price_asc' ? ' selected' : '' ?>>Price (Low → High)</option>
    <option value="price_desc"<?= $sortBy === 'price_desc' ? ' selected' : '' ?>>Price (High → Low)</option>
    <option value="rating_desc"<?= $sortBy === 'rating_desc' ? ' selected' : '' ?>>Rating (High → Low)</option>
  </select>
  <button class="btn btn--outline btn--sm" type="submit">Apply</button>
  <?php if ($hasActiveFilter): ?>
    <a class="btn btn--ghost btn--sm" href="<?= e(admin_url('products.php')) ?>">Reset</a>
  <?php endif; ?>
</form>

<div class="card">
  <div class="table-wrap">
    <table class="adm-table adm-table--cards">
      <thead>
        <tr>
          <th>Product</th>
          <th>Category</th>
          <th class="cell-num">Price</th>
          <th>Featured</th>
          <th>Rating</th>
          <th class="cell-actions">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($filtered)): ?>
          <tr>
            <td colspan="6" class="muted" style="text-align:center;padding:28px 16px">
              No products match your current filter. <a href="<?= e(admin_url('products.php')) ?>">Reset filters</a>
            </td>
          </tr>
        <?php else: ?>
        <?php foreach ($filtered as $p):
            $imgSrc = $p['images'][0]['src'] ?? ''; ?>
          <tr>
            <td class="cell-primary">
              <div class="prod-cell">
                <?php if ($imgSrc !== ''): ?>
                  <img class="prod-thumb" src="<?= e(store_url($imgSrc)) ?>" alt="" width="44" height="54">
                <?php endif; ?>
                <div>
                  <strong><?= e($p['name'] ?? '') ?></strong>
                  <small><?= e($p['size'] ?? ($p['subtitle'] ?? '')) ?></small>
                </div>
              </div>
            </td>
            <td data-label="Category">
              <div>
                <?= e($p['category'] ?? '') ?>
                <?php if (!empty($p['badge'])): ?>
                  <div style="margin-top:3px"><span class="pill pill--olive"><?= e($p['badge']) ?></span></div>
                <?php endif; ?>
              </div>
            </td>
            <td class="cell-num" data-label="Price">
              <div>
                <strong><?= e(money((float) ($p['price'] ?? 0))) ?></strong>
                <?php if (!empty($p['compare_at_price'])): ?>
                  <div class="muted" style="text-decoration:line-through;font-size:.76rem"><?= e(money((float) $p['compare_at_price'])) ?></div>
                <?php endif; ?>
              </div>
            </td>
            <td data-label="Featured">
              <form method="post" style="display:inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="toggle_featured">
                <input type="hidden" name="slug" value="<?= e($p['slug'] ?? '') ?>">
                <button type="submit" class="pill pill--<?= !empty($p['featured']) ? 'green' : 'muted' ?>" title="Click to toggle">
                  <?= !empty($p['featured']) ? 'Featured' : 'Standard' ?>
                </button>
              </form>
            </td>
            <td class="muted" data-label="Rating"><?= e(number_format((float) ($p['rating'] ?? 0), 1)) ?> ★ (<?= (int) ($p['review_count'] ?? 0) ?>)</td>
            <td class="cell-actions">
              <div style="display:inline-flex;gap:6px">
                <a class="btn btn--outline btn--sm" href="<?= e(admin_url('products.php?edit=' . urlencode($p['slug'] ?? ''))) ?>">Edit</a>
                <form method="post" style="display:inline" onsubmit="return confirm('Delete <?= e($p['name'] ?? 'this product') ?>?');">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="slug" value="<?= e($p['slug'] ?? '') ?>">
                  <button class="btn btn--danger btn--sm" type="submit" aria-label="Delete"><?= icon('trash', 'icon-xs') ?></button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php admin_footer(); ?>
