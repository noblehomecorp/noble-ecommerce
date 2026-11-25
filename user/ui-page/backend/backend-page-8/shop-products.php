<?php
// user/ui-page/page-8/shop-products.php

// When shop.php includes this file (NH_SHOP_EMBED), it only builds the HTML
// so the first page of products is in the page source for Google.
// When called by AJAX (/shop-products), it returns JSON as before.
if (!defined('NH_SHOP_EMBED')) {
    header('Content-Type: application/json');
}

include_once ROOT_PATH . '/network/connect.php';

$uploadUrl = BASE_URL . '/uploads/';

// ── Read filters ─────────────────────────────────────────────────────────────
$searchQuery       = trim($_GET['search']    ?? '');
$saleOnly          = isset($_GET['sale_only']) && $_GET['sale_only'] === '1';
$newOnly           = isset($_GET['new_only']) && $_GET['new_only'] === '1';
$popularOnly       = isset($_GET['popular_only']) && $_GET['popular_only'] === '1';
$selectedCategories = array_filter(array_map('trim', (array)($_GET['categories'] ?? [])));
$selectedColors     = array_filter(array_map('trim', (array)($_GET['colors']     ?? [])));
$selectedSizes      = array_filter(array_map('trim', (array)($_GET['sizes']      ?? [])));
$minPriceFilter    = isset($_GET['min_price']) && $_GET['min_price'] !== '' ? floatval($_GET['min_price']) : null;
$maxPriceFilter    = isset($_GET['max_price']) && $_GET['max_price'] !== '' ? floatval($_GET['max_price']) : null;

$selectedCategoriesLower = array_map('mb_strtolower', $selectedCategories);
$selectedColorsLower     = array_map('mb_strtolower', $selectedColors);
$selectedSizesLower      = array_map('mb_strtolower', $selectedSizes);

$perPage = 8;
$page    = max(1, intval($_GET['page'] ?? 1));

// Gaano katagal "NEW" ang product (dapat kapareho ng new-arrivals.php)
$NEW_ARRIVAL_DAYS = 30;

if (!function_exists('formatSoldCount')) {
function formatSoldCount($n) {
    $n = intval($n);
    if ($n >= 1000) {
        return rtrim(rtrim(number_format($n / 1000, 1), '0'), '.') . 'K';
    }
    return number_format($n);
}
}


$savedIds = [];
if (isset($_SESSION['user_id'])) {
    $uid = (int) $_SESSION['user_id'];
    $savedResult = $conn->query("SELECT product_id FROM noblesavedproduct WHERE user_id = $uid");
    if ($savedResult) {
        while ($row = $savedResult->fetch_assoc()) {
            $savedIds[] = (int) $row['product_id'];
        }
    } else {
        error_log('Saved query FAILED: ' . $conn->error); // ← check kung may SQL error
    }
} else {
    error_log('user_id NOT in session'); // ← check kung naka-login ka talaga
}


// ── Build WHERE clause ───────────────────────────────────────────────────────
$where  = [];
$params = [];
$types  = '';

if (!empty($selectedCategories)) {
    $ph = implode(',', array_fill(0, count($selectedCategories), '?'));
    $where[] = "LOWER(p.category) IN ($ph)";
    foreach ($selectedCategoriesLower as $v) { $params[] = $v; $types .= 's'; }
}
if (!empty($selectedColors)) {
    $ph = implode(',', array_fill(0, count($selectedColors), '?'));
    $where[] = "LOWER(c.colorname) IN ($ph)";
    foreach ($selectedColorsLower as $v) { $params[] = $v; $types .= 's'; }
}
if (!empty($selectedSizes)) {
    $ph = implode(',', array_fill(0, count($selectedSizes), '?'));
    $where[] = "LOWER(v.sizename) IN ($ph)";
    foreach ($selectedSizesLower as $v) { $params[] = $v; $types .= 's'; }
}
if ($minPriceFilter !== null) { $where[] = "v.pricesize >= ?"; $params[] = $minPriceFilter; $types .= 'd'; }
if ($maxPriceFilter !== null) { $where[] = "v.pricesize <= ?"; $params[] = $maxPriceFilter; $types .= 'd'; }
if ($searchQuery !== '') {
    $where[] = "(p.name LIKE ? OR p.category LIKE ? OR p.description LIKE ?)";
    $like = '%' . $searchQuery . '%';
    $params[] = $like; $params[] = $like; $params[] = $like;
    $types .= 'sss';
}
if ($saleOnly) {
    $where[] = "p.id IN (
        SELECT c2.product_id FROM nobleproductcolor c2
        INNER JOIN nobleproductvariant v2 ON v2.color_id = c2.id
        WHERE v2.discountvariant > 0
    )";
}
// New arrivals only — created sa loob ng $NEW_ARRIVAL_DAYS araw
if ($newOnly) {
    $where[] = "p.created_at >= (NOW() - INTERVAL " . (int) $NEW_ARRIVAL_DAYS . " DAY)";
}
// Most popular only — minarkahan ng product specialist bilang popular
if ($popularOnly) {
    $where[] = "p.is_popular = 1";
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

// ── Count ────────────────────────────────────────────────────────────────────
$countSql = "
    SELECT COUNT(*) AS total FROM (
        SELECT p.id FROM nobleproduct p
        INNER JOIN nobleproductcolor c ON c.product_id = p.id
        INNER JOIN nobleproductvariant v ON v.color_id = c.id
        $whereSql GROUP BY p.id
    ) AS t";
$countStmt = $conn->prepare($countSql);
if (!empty($params)) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$totalProducts = $countStmt->get_result()->fetch_assoc()['total'] ?? 0;
$countStmt->close();

$totalPages = max(1, (int) ceil($totalProducts / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

// ── Active promos for products (date-based, per-color/size or general) ───────
$activePromos = []; // product_id => [ {color_id, sizename, discount_percent, end_date}, ... ]
$promoRes = $conn->query("
    SELECT product_id, color_id, sizename, discount_percent, end_date
    FROM nobleproductpromo
    WHERE NOW() BETWEEN start_date AND end_date
");
while ($row = $promoRes->fetch_assoc()) {
    $activePromos[$row['product_id']][] = [
        'color_id'         => $row['color_id'] !== null ? intval($row['color_id']) : null,
        'sizename'         => $row['sizename'],
        'discount_percent' => floatval($row['discount_percent']),
        'end_date'         => $row['end_date'],
    ];
}

// Resolve best applicable promo para sa isang specific variant (color+size).
// Ibinabalik ang buong promo array (may discount_percent at end_date) o null
// kung walang applicable na promo — kailangan ang end_date para magamit sa
// Add-to-Cart modal timer (shop.php), hindi lang sa card badge.
if (!function_exists('resolveCardPromo')) {
function resolveCardPromo(array $activePromos, $productId, $colorId, $sizeName) {
    $best = null;
    foreach ($activePromos[$productId] ?? [] as $promo) {
        $colorMatches = $promo['color_id'] === null || $promo['color_id'] === intval($colorId);
        $sizeMatches  = $promo['sizename'] === null || $promo['sizename'] === $sizeName;
        if ($colorMatches && $sizeMatches && (!$best || $promo['discount_percent'] > $best['discount_percent'])) {
            $best = $promo;
        }
    }
    return $best;
}
}


// ── Fetch products ───────────────────────────────────────────────────────────
$sql = "
    SELECT p.id, p.name, p.imageproduct, p.description, p.category,
           p.is_popular, p.created_at,
           MIN(v.pricesize) AS min_price, MAX(v.pricesize) AS max_price,
           AVG(r.rating) AS avg_rating,
           COUNT(DISTINCT r.id) AS review_count,
           (
               SELECT COALESCE(SUM(v2.sold), 0)
               FROM nobleproductvariant v2
               JOIN nobleproductcolor c2 ON c2.id = v2.color_id
               WHERE c2.product_id = p.id
           ) AS total_sold
    FROM nobleproduct p
    INNER JOIN nobleproductcolor c ON c.product_id = p.id
    INNER JOIN nobleproductvariant v ON v.color_id = c.id
    LEFT JOIN noblereview r ON r.product_id = p.id
    $whereSql
    GROUP BY p.id ORDER BY p.created_at DESC LIMIT ? OFFSET ?";

$pagedParams = array_merge($params, [$perPage, $offset]);
$pagedTypes  = $types . 'ii';
$stmt = $conn->prepare($sql);
$stmt->bind_param($pagedTypes, ...$pagedParams);
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── Color + variant data for shown products ──────────────────────────────────
$productColorData = [];
$productIds = array_column($products, 'id');

if (!empty($productIds)) {
    $idPh    = implode(',', array_fill(0, count($productIds), '?'));
    $idTypes = str_repeat('i', count($productIds));

    // NOTE: naka-order by c.id ASC, v.pricesize ASC — kaparehong-kapareho ng
    // pagkaka-order sa mainproductview.php, para tugma ang "default variant"
    // na napipili sa card at sa product page.
    $detailStmt = $conn->prepare("
        SELECT c.id AS color_id, c.product_id, c.colorname, c.imagecolor,
               v.id AS variant_id, v.sizename, v.pricesize, v.discountvariant, v.stock
        FROM nobleproductcolor c
        INNER JOIN nobleproductvariant v ON v.color_id = c.id
        WHERE c.product_id IN ($idPh)
        ORDER BY c.id ASC, v.pricesize ASC");
    $detailStmt->bind_param($idTypes, ...$productIds);
    $detailStmt->execute();

    foreach ($detailStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $pid = $row['product_id'];
        $cid = $row['color_id'];
        $matchedPromo = resolveCardPromo($activePromos, $pid, $cid, $row['sizename']);
        $promoDiscount = $matchedPromo ? $matchedPromo['discount_percent'] : 0;
        $effectiveDiscount = max(floatval($row['discountvariant']), $promoDiscount);
        // Timer end_date lang ipapakita kung ang PROMO (may petsa) mismo ang
        // may pinakamataas na discount — kung galing lang sa variant['s own
        // discountvariant] (walang petsa/hindi date-based), walang dapat timer.
        $promoEnd = ($matchedPromo && $promoDiscount >= floatval($row['discountvariant']))
            ? $matchedPromo['end_date']
            : null;
        if (!isset($productColorData[$pid][$cid])) {
            $productColorData[$pid][$cid] = [
                'id'        => $cid,
                'colorname' => $row['colorname'],
                'imagecolor'=> $row['imagecolor'],
                'variants'  => [],
            ];
        }
          $productColorData[$pid][$cid]['variants'][] = [
            'id'         => $row['variant_id'],
            'sizename'   => $row['sizename'],
            'price'      => floatval($row['pricesize']),
            'discount'   => $effectiveDiscount,
            'stock'      => intval($row['stock']),
            'promo_end'  => $promoEnd, // null kung walang timer/promo — 'yung modal ang bahalang magpakita
        ];
    }
    $detailStmt->close();
    foreach ($productColorData as $pid => $cols) {
        $productColorData[$pid] = array_values($cols);
    }
}

// ── JS product data blob ─────────────────────────────────────────────────────
$productDataForJs = [];
$MAX_SWATCHES = 4;

foreach ($products as $p) {
    $pid    = $p['id'];
    $colors = $productColorData[$pid] ?? [];
    $stock  = 0;
    foreach ($colors as $col) foreach ($col['variants'] as $v) $stock += $v['stock'];
    $productDataForJs[$pid] = [
        'id'          => $pid,
        'name'        => $p['name'],
        'image'       => !empty($p['imageproduct']) ? $uploadUrl . $p['imageproduct'] : null,
        'colors'      => $colors,
        'total_stock' => $stock,
    ];
}

// ── Helper: build URL preserving current filters ─────────────────────────────
if (!function_exists('buildPageUrl')) {
function buildPageUrl(array $base, int $pageNum): string {
    unset($base['page']);
    if ($pageNum > 1) $base['page'] = $pageNum;
    $qs = http_build_query($base);
    return BASE_URL . '/shop' . ($qs !== '' ? '?' . $qs : '');
}
}
// Current filters (without page) — used for crawlable pagination links
$pageBaseQuery = $_GET;
unset($pageBaseQuery['page']);

// ── Render HTML ──────────────────────────────────────────────────────────────
ob_start();
?>


<?php if (empty($products)): ?>
    <div class="col-span-full flex flex-col items-center justify-center py-20 text-gray-400">
        <i class="fa-solid fa-box-open text-5xl mb-4"></i>
        <p class="text-lg">No products match your filters.</p>
    </div>
<?php else: ?>
    <?php foreach ($products as $p):
        $cardColors = $productColorData[$p['id']] ?? [];

        // Totals, sale flag, cheapest final price
        $cardTotalStock = 0;
        $hasSale        = false;
        $sizeNames      = [];
        $bestFinal      = null;   // lowest price after discount
        $bestOriginal   = null;   // original price of that same variant
        $bestDiscount   = 0;
        $highestPrice   = 0;
        foreach ($cardColors as $col) foreach ($col['variants'] as $v) {
            $cardTotalStock += $v['stock'];
            if ($v['discount'] > 0) $hasSale = true;
            if ($v['sizename'] !== '' && $v['sizename'] !== 'Default') $sizeNames[$v['sizename']] = true;
            if ($v['price'] <= 0) continue;
            $final = $v['discount'] > 0 ? $v['price'] * (1 - $v['discount'] / 100) : $v['price'];
            if ($bestFinal === null || $final < $bestFinal) {
                $bestFinal    = $final;
                $bestOriginal = $v['price'];
                $bestDiscount = $v['discount'];
            }
            $highestPrice = max($highestPrice, $final);
        }
        $hasPrice   = $bestFinal !== null;
        $priceVaries = $hasPrice && round($highestPrice, 2) > round($bestFinal, 2);

        // Real colors only (the hidden "Default" color is for simple / sizes-only products)
        $realColors   = array_values(array_filter($cardColors, fn($c) => $c['colorname'] !== 'Default'));
        $swatches     = array_slice($realColors, 0, $MAX_SWATCHES);
        $sizeList     = array_keys($sizeNames);

        $cardIsNew   = !empty($p['created_at']) && strtotime($p['created_at']) >= strtotime('-' . (int) $NEW_ARRIVAL_DAYS . ' days');
        $cardIsHot   = !empty($p['is_popular']);
        $isSaved     = in_array((int) $p['id'], $savedIds, true);
        $canBuy      = $hasPrice && $cardTotalStock > 0;
    ?>
    <a href="<?= BASE_URL ?>/mainproductview?id=<?= $p['id'] ?>"
       class="nh-card group flex flex-col bg-white rounded-2xl overflow-hidden border border-gray-100
              hover:border-orange-200 hover:shadow-xl hover:shadow-gray-900/10 transition duration-200">

        <!-- Image -->
        <div class="relative aspect-square overflow-hidden bg-gray-50">
            <?php if (!empty($p['imageproduct'])): ?>
                <img src="<?= $uploadUrl . htmlspecialchars($p['imageproduct']) ?>"
                     alt="<?= htmlspecialchars($p['name']) ?>" loading="lazy"
                     class="w-full h-full object-cover <?= $hasPrice ? '' : 'grayscale opacity-75' ?>">
            <?php else: ?>
                <div class="w-full h-full flex items-center justify-center text-gray-300">
                    <i class="fa-regular fa-image text-3xl md:text-5xl"></i>
                </div>
            <?php endif; ?>

            <!-- Save -->
            <button type="button"
                class="save-btn absolute top-2 right-2 z-20 w-8 h-8 md:w-9 md:h-9 rounded-full bg-white/90 shadow
                       flex items-center justify-center transition"
                data-product-id="<?= $p['id'] ?>" aria-label="Save to favorites">
                <i class="<?= $isSaved ? 'fa-solid text-red-500' : 'fa-regular text-gray-500' ?> fa-heart text-sm md:text-base"></i>
            </button>

            <?php if (!$hasPrice): ?>
                <div class="absolute inset-x-0 bottom-0 bg-gray-900/75 text-white text-[11px] md:text-xs font-medium text-center py-1.5">
                    Coming soon
                </div>
            <?php endif; ?>

            <?php if ($canBuy): ?>
                <!-- Floating add button -->
                <button type="button"
                    onclick="event.preventDefault(); event.stopPropagation(); openAddToCart(<?= (int) $p['id'] ?>)"
                    aria-label="Add to cart" title="Add to cart"
                    class="absolute bottom-2.5 right-2.5 z-20 w-10 h-10 md:w-11 md:h-11 rounded-full bg-white text-gray-900
                           shadow-lg shadow-black/15 flex items-center justify-center
                           hover:bg-orange-500 hover:text-white transition">
                    <i class="fa-solid fa-plus text-sm md:text-base"></i>
                </button>
            <?php endif; ?>
        </div>

        <!-- Body -->
        <div class="flex flex-col flex-1 p-3 md:p-3.5">
            <?php if (!empty($p['category'])): ?>
                <p class="text-[10px] md:text-[11px] font-semibold uppercase tracking-wider text-gray-400 truncate">
                    <?= htmlspecialchars($p['category']) ?>
                </p>
            <?php endif; ?>

            <!-- Name + badges beside it -->
            <div class="flex items-center gap-1.5 mt-0.5 min-w-0">
                <h3 class="text-[13px] md:text-sm font-semibold text-gray-900 leading-snug truncate min-w-0"
                    title="<?= htmlspecialchars($p['name']) ?>">
                    <?= htmlspecialchars($p['name']) ?>
                </h3>
                <?php if ($hasSale): ?>
                    <span class="shrink-0 bg-red-600 text-white text-[9px] md:text-[10px] font-bold uppercase px-1.5 py-0.5 rounded">Sale</span>
                <?php endif; ?>
                <?php if ($cardIsNew): ?>
                    <span class="shrink-0 bg-emerald-600 text-white text-[9px] md:text-[10px] font-bold uppercase px-1.5 py-0.5 rounded">New</span>
                <?php endif; ?>
                <?php if ($cardIsHot): ?>
                    <span class="shrink-0 bg-orange-500 text-white text-[9px] md:text-[10px] font-bold uppercase px-1.5 py-0.5 rounded">Hot</span>
                <?php endif; ?>
            </div>

            <!-- Colors (photo swatches) or size -->
            <div class="flex items-center mt-2 h-5 min-w-0">
                <?php if (!empty($realColors)): ?>
                    <div class="flex items-center -space-x-1.5 shrink-0">
                        <?php foreach ($swatches as $col): ?>
                            <?php if (!empty($col['imagecolor'])): ?>
                                <span class="w-5 h-5 rounded-full border-2 border-white ring-1 ring-gray-200 bg-gray-100"
                                      style="background-image:url('<?= htmlspecialchars($uploadUrl . $col['imagecolor'], ENT_QUOTES) ?>');background-size:cover;background-position:center"
                                      title="<?= htmlspecialchars($col['colorname']) ?>"></span>
                            <?php else: ?>
                                <span class="w-5 h-5 rounded-full border-2 border-white ring-1 ring-gray-200 bg-gray-200"
                                      title="<?= htmlspecialchars($col['colorname']) ?>"></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                    <span class="ml-2 text-[11px] md:text-xs text-gray-500 whitespace-nowrap">
                        <?= count($realColors) ?> <?= count($realColors) === 1 ? 'color' : 'colors' ?>
                    </span>
                <?php elseif (count($sizeList) === 1): ?>
                    <span class="text-[11px] md:text-xs text-gray-500 truncate"><?= htmlspecialchars($sizeList[0]) ?></span>
                <?php elseif (count($sizeList) > 1): ?>
                    <span class="text-[11px] md:text-xs text-gray-500"><?= count($sizeList) ?> sizes</span>
                <?php endif; ?>
            </div>

            <!-- Rating + sold -->
            <?php if ((!empty($p['review_count']) && $p['review_count'] > 0) || (!empty($p['total_sold']) && $p['total_sold'] > 0)): ?>
                <div class="flex items-center gap-2 mt-1.5 text-[10px] md:text-[11px] text-gray-400">
                    <?php if (!empty($p['review_count']) && $p['review_count'] > 0): ?>
                        <span class="inline-flex items-center gap-1">
                            <i class="fa-solid fa-star text-amber-400"></i>
                            <span class="font-semibold text-gray-700"><?= number_format($p['avg_rating'], 1) ?></span>
                            (<?= (int) $p['review_count'] ?>)
                        </span>
                    <?php endif; ?>
                    <?php if (!empty($p['total_sold']) && $p['total_sold'] > 0): ?>
                        <span><?= formatSoldCount($p['total_sold']) ?> sold</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Price + stock -->
            <div class="mt-auto pt-3">
                <?php if ($hasPrice): ?>
                    <?php if ($priceVaries): ?>
                        <p class="text-[10px] md:text-[11px] text-gray-400 leading-none mb-1">From</p>
                    <?php endif; ?>
                    <p class="flex flex-wrap items-baseline gap-x-1.5 leading-tight">
                        <span class="text-base md:text-lg font-bold tracking-tight <?= $bestDiscount > 0 ? 'text-red-600' : 'text-gray-900' ?>">
                            ₱<?= number_format($bestFinal, 2) ?>
                        </span>
                        <?php if ($bestDiscount > 0): ?>
                            <span class="text-[11px] md:text-xs text-gray-400 line-through">₱<?= number_format($bestOriginal, 2) ?></span>
                        <?php endif; ?>
                    </p>
                    <p class="mt-1 inline-flex items-center gap-1.5 text-[11px] md:text-xs
                              <?= $cardTotalStock <= 0 ? 'text-gray-400' : ($cardTotalStock <= 5 ? 'text-amber-600' : 'text-emerald-600') ?>">
                        <span class="w-1.5 h-1.5 rounded-full
                              <?= $cardTotalStock <= 0 ? 'bg-gray-400' : ($cardTotalStock <= 5 ? 'bg-amber-500' : 'bg-emerald-500') ?>"></span>
                        <?php if ($cardTotalStock <= 0): ?>
                            Out of stock
                        <?php elseif ($cardTotalStock <= 5): ?>
                            Only <?= $cardTotalStock ?> left
                        <?php else: ?>
                            In stock
                        <?php endif; ?>
                    </p>
                <?php else: ?>
                    <p class="text-sm font-semibold text-gray-400">Price not yet available</p>
                <?php endif; ?>
            </div>
        </div>
    </a>
    <?php endforeach; ?>
<?php endif; ?>

<?php
$html = ob_get_clean();

// ── Render pagination separately ─────────────────────────────────────────────
ob_start();
if ($totalPages > 1): ?>
    <nav class="flex items-center justify-center gap-1.5 mt-8" aria-label="Pagination">
        <?php if ($page > 1): ?>
            <a href="<?= htmlspecialchars(buildPageUrl($pageBaseQuery, $page - 1)) ?>" data-page="<?= $page - 1 ?>" rel="prev" aria-label="Previous page"
                class="page-btn w-8 h-8 flex items-center justify-center rounded-lg border text-xs transition border-gray-200 text-gray-500 hover:bg-amber-50 hover:border-amber-300">
                <i class="fa-solid fa-chevron-left"></i>
            </a>
        <?php else: ?>
            <span class="w-8 h-8 flex items-center justify-center rounded-lg border text-xs border-gray-100 text-gray-300" aria-hidden="true">
                <i class="fa-solid fa-chevron-left"></i>
            </span>
        <?php endif; ?>

        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
            <?php if ($i === $page): ?>
                <span class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold bg-amber-500 text-white" aria-current="page"><?= $i ?></span>
            <?php else: ?>
                <a href="<?= htmlspecialchars(buildPageUrl($pageBaseQuery, $i)) ?>" data-page="<?= $i ?>"
                    class="page-btn w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold transition border border-gray-200 text-gray-500 hover:bg-amber-50 hover:border-amber-300"><?= $i ?></a>
            <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
            <a href="<?= htmlspecialchars(buildPageUrl($pageBaseQuery, $page + 1)) ?>" data-page="<?= $page + 1 ?>" rel="next" aria-label="Next page"
                class="page-btn w-8 h-8 flex items-center justify-center rounded-lg border text-xs transition border-gray-200 text-gray-500 hover:bg-amber-50 hover:border-amber-300">
                <i class="fa-solid fa-chevron-right"></i>
            </a>
        <?php else: ?>
            <span class="w-8 h-8 flex items-center justify-center rounded-lg border text-xs border-gray-100 text-gray-300" aria-hidden="true">
                <i class="fa-solid fa-chevron-right"></i>
            </span>
        <?php endif; ?>
    </nav>
<?php endif;
$paginationHtml = ob_get_clean();

if (!defined('NH_SHOP_EMBED')) {
    echo json_encode([
        'html'         => $html,
        'pagination'   => $paginationHtml,
        'total'        => $totalProducts,
        'product_data' => $productDataForJs,
    ]);
}