<?php
// navproductscategory.php
// "Shop by Category" mega menu — modern layout.
// Included inside top.php's category bar. The panel is anchored to the sticky
// #site-header, so it always sits right below the header even when it shrinks on scroll.
//
// Layout:  [ Categories with photos ] [ Subcategory chips + product cards ] [ Featured category tile ]
// - Hover/focus a category     -> middle + right side switch to that category
// - Hover/focus a subcategory  -> product cards switch to that subcategory
// - Subcategories are always shown as chips (even when there is only one)

$categories = [];
$cat_result = $conn->query("SELECT id, name, image FROM noblecategory ORDER BY name ASC");
while ($cat = $cat_result->fetch_assoc()) {
    $categories[$cat['id']] = ['name' => $cat['name'], 'image' => $cat['image'] ?? '', 'subcategories' => []];
}

$sub_result = $conn->query("SELECT id, category_id, name FROM noblesubcategory ORDER BY name ASC");
while ($sub = $sub_result->fetch_assoc()) {
    $cid = $sub['category_id'];
    if (isset($categories[$cid])) {
        $categories[$cid]['subcategories'][$sub['id']] = ['name' => $sub['name'], 'products' => []];
    }
}

// Products WITH price + discount
$prod_result = $conn->query("
    SELECT
        p.id, p.name, p.imageproduct, p.description, ps.subcategory_id,
        MIN(v.pricesize) AS min_price,
        MAX(v.pricesize) AS max_price,
        MAX(v.discountvariant) AS max_discount,
        MIN(v.pricesize - (v.pricesize * v.discountvariant / 100)) AS min_discounted_price,
        MAX(v.pricesize - (v.pricesize * v.discountvariant / 100)) AS max_discounted_price
    FROM nobleproduct p
    INNER JOIN nobleproduct_subcategory ps ON ps.product_id = p.id
    LEFT JOIN nobleproductcolor c ON c.product_id = p.id
    LEFT JOIN nobleproductvariant v ON v.color_id = c.id
    GROUP BY p.id, ps.subcategory_id
    ORDER BY p.name ASC
");
while ($prod = $prod_result->fetch_assoc()) {
    $sid = $prod['subcategory_id'];
    foreach ($categories as $cid => &$cat) {
        if (isset($cat['subcategories'][$sid])) {
            $cat['subcategories'][$sid]['products'][] = $prod;
            break;
        }
    }
    unset($cat);
}

// Only show categories that have subcategories
$menuCats = array_filter($categories, fn($c) => !empty($c['subcategories']));
$firstCid = array_key_first($menuCats);
$productsTriggerActive = !empty($isShopActive);

if (!function_exists('nhMenuName')) {
    // "BATHROOMFIXTURES" -> "Bathroom Fixtures", "AAC BLOCK" -> "AAC Block"
    function nhMenuName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        $name = preg_replace('/(?<=[a-z])(fixtures?|materials?|supplies|accessories)$/u', ' $1', $name);
        $small = ['and', 'or', 'of', 'the', 'for', 'in', 'on', '&'];
        $acronyms = ['aac', 'pvc', 'wpc', 'led', 'gi', 'upvc', 'diy'];
        $words = explode(' ', $name);
        foreach ($words as $i => $w) {
            if (in_array($w, $acronyms, true)) {
                $words[$i] = mb_strtoupper($w);
            } elseif ($i === 0 || !in_array($w, $small, true)) {
                $words[$i] = mb_strtoupper(mb_substr($w, 0, 1)) . mb_substr($w, 1);
            }
        }
        return implode(' ', $words);
    }
}

if (!function_exists('nhMenuIcon')) {
    function nhMenuIcon(string $name): string
    {
        $n = mb_strtolower($name);
        $map = [
            'aac' => 'fa-cubes', 'block' => 'fa-cubes', 'cement' => 'fa-trowel-bricks', 'brick' => 'fa-trowel-bricks',
            'bath' => 'fa-bath', 'toilet' => 'fa-toilet', 'door' => 'fa-door-open', 'window' => 'fa-door-open',
            'furniture' => 'fa-couch', 'kitchen' => 'fa-sink', 'light' => 'fa-lightbulb', 'electric' => 'fa-plug',
            'tile' => 'fa-border-all', 'floor' => 'fa-border-all', 'paint' => 'fa-paint-roller',
            'tool' => 'fa-screwdriver-wrench', 'hardware' => 'fa-screwdriver-wrench', 'material' => 'fa-screwdriver-wrench',
            'plumb' => 'fa-faucet', 'roof' => 'fa-house-chimney', 'wood' => 'fa-tree', 'board' => 'fa-layer-group',
            'cladding' => 'fa-grip-lines-vertical',
        ];
        foreach ($map as $kw => $icon) {
            if (str_contains($n, $kw)) return $icon;
        }
        return 'fa-layer-group';
    }
}

if (!function_exists('nhMenuIsSale')) {
    function nhMenuIsSale(array $prod): bool
    {
        return !empty($prod['max_discount']) && $prod['max_discount'] > 0;
    }
}

if (!function_exists('nhMenuProductCard')) {
    // Product card: full photo, name, price (sale price in red with old price crossed out)
    function nhMenuProductCard(array $prod): string
    {
        $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        $min = floatval($prod['min_price'] ?? 0);
        $max = floatval($prod['max_price'] ?? 0);
        $isSale = nhMenuIsSale($prod);
        $priceNow = $isSale ? floatval($prod['min_discounted_price'] ?? 0) : $min;
        $discPct = $isSale ? rtrim(rtrim(number_format($prod['max_discount'], 2), '0'), '.') : '';
        $img = !empty($prod['imageproduct']) ? BASE_URL . '/uploads/' . $prod['imageproduct'] : '';

        ob_start(); ?>
        <a href="<?= BASE_URL ?>/mainproductview?id=<?= (int) $prod['id'] ?>" class="nh-menu-card group/card block">
            <div class="relative aspect-square rounded-xl overflow-hidden bg-gray-100 ring-1 ring-black/5
                        group-hover/card:ring-2 group-hover/card:ring-orange-400 transition-all">
                <?php if ($img): ?>
                    <img src="<?= $e($img) ?>" alt="<?= $e($prod['name']) ?>" loading="lazy"
                        class="w-full h-full object-cover group-hover/card:scale-105 transition-transform duration-500"
                        onerror="this.style.display='none'">
                <?php else: ?>
                    <div class="w-full h-full grid place-items-center"><i class="fa-regular fa-image text-2xl text-gray-300"></i></div>
                <?php endif; ?>
                <?php if ($isSale): ?>
                    <span class="absolute top-2 left-2 bg-red-500 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-md">-<?= $e($discPct) ?>%</span>
                <?php endif; ?>
            </div>
            <p class="mt-2 text-[13px] font-medium text-gray-800 leading-snug line-clamp-2 min-h-[2.25rem]
                      group-hover/card:text-orange-600 transition-colors">
                <?= $e($prod['name']) ?>
            </p>
            <div class="mt-0.5 flex items-baseline gap-1.5">
                <?php if ($priceNow > 0): ?>
                    <?php if ($min !== $max): ?><span class="text-[10px] text-gray-400">From</span><?php endif; ?>
                    <span class="text-sm font-bold <?= $isSale ? 'text-red-500' : 'text-gray-900' ?>">₱<?= number_format($priceNow, 2) ?></span>
                    <?php if ($isSale): ?><span class="text-[11px] text-gray-400 line-through">₱<?= number_format($min, 2) ?></span><?php endif; ?>
                <?php else: ?>
                    <span class="text-[11px] text-gray-400">Coming soon</span>
                <?php endif; ?>
            </div>
        </a>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('nhMenuProductGrid')) {
    function nhMenuProductGrid(array $products, string $gridKey, bool $hidden): string
    {
        ob_start(); ?>
        <div data-grid="<?= htmlspecialchars($gridKey, ENT_QUOTES) ?>" class="<?= $hidden ? 'hidden' : '' ?>">
            <?php if (empty($products)): ?>
                <div class="h-48 flex flex-col items-center justify-center text-center rounded-xl border border-dashed border-gray-200">
                    <i class="fa-solid fa-box-open text-xl text-gray-300"></i>
                    <p class="text-xs text-gray-400 mt-2">No products yet.</p>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-4 gap-4">
                    <?php foreach ($products as $p) echo nhMenuProductCard($p); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
?>

<style>
    /* Panel height: fixed, but never taller than the screen */
    .nh-mega-body { height: min(460px, calc(100vh - 180px)); }

    .nh-thin-scroll { scrollbar-width: thin; scrollbar-color: #e5e7eb transparent; }
    .nh-thin-scroll::-webkit-scrollbar { width: 6px; }
    .nh-thin-scroll::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 9999px; }

    /* Category list */
    .nh-cat-item[data-active="true"] { background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
    .nh-cat-item[data-active="true"] .nh-cat-name { color: #ea580c; font-weight: 700; }
    .nh-cat-item[data-active="true"] .nh-cat-thumb { box-shadow: 0 0 0 2px #f97316; }
    .nh-cat-item[data-active="true"] .nh-cat-chev { opacity: 1; transform: translateX(0); color: #f97316; }

    /* Subcategory chips */
    .nh-sub-item[data-active="true"] { background: #111827; color: #fff; border-color: #111827; }
    .nh-sub-item[data-active="true"] .nh-sub-count { background: rgba(255,255,255,.2); color: #fff; }

    /* Dim the page while the mega menu is open */
    #site-header:has(#desktop-products-dropdown:hover) #page-dim-backdrop { display: block; }
</style>

<!-- Page dim: OUTSIDE the hover group, so touching it closes the menu -->
<div id="page-dim-backdrop" class="hidden absolute left-0 right-0 top-full h-screen bg-gray-900/40 z-40"></div>

<!-- No `relative` here on purpose: the panel is anchored to the sticky #site-header -->
<div class="group h-full flex items-center" id="desktop-products-dropdown">

    <a href="<?= BASE_URL ?>/shop"
        class="flex items-center gap-2 h-full text-sm font-semibold transition-colors duration-150 focus:outline-none
               <?= $productsTriggerActive ? 'text-orange-500' : 'text-gray-900 hover:text-orange-500 group-hover:text-orange-500' ?>">
        <i class="fa-solid fa-bars text-xs"></i>
        Shop by Category
        <i class="fa-solid fa-caret-down text-xs transition-transform duration-200 group-hover:rotate-180"></i>
    </a>

    <!-- Mega panel -->
    <div class="absolute left-0 right-0 top-full bg-white border-t-2 border-orange-500 shadow-2xl
                opacity-0 invisible -translate-y-1 group-hover:opacity-100 group-hover:visible group-hover:translate-y-0
                transition-all duration-200 z-50">

        <?php if (empty($menuCats)): ?>
            <div class="max-w-screen-xl mx-auto px-4 py-10 text-center text-sm text-gray-400">No categories yet.</div>
        <?php else: ?>
            <div class="nh-mega-body max-w-screen-xl mx-auto flex">

                <!-- LEFT: categories with photos -->
                <div class="w-64 shrink-0 bg-gray-50 flex flex-col">
                    <p class="px-5 pt-5 pb-2 text-[10px] font-bold uppercase tracking-widest text-gray-400">Categories</p>
                    <nav class="flex-1 overflow-y-auto nh-thin-scroll px-3 pb-2 space-y-1">
                        <?php foreach ($menuCats as $cid => $cat):
                            $catImg = !empty($cat['image']) ? BASE_URL . '/' . $cat['image'] : '';
                            ?>
                            <a href="<?= BASE_URL ?>/productcategory?id=<?= (int) $cid ?>"
                                class="nh-cat-item flex items-center gap-3 px-2.5 py-2 rounded-xl hover:bg-white transition-all"
                                data-cat-item="<?= (int) $cid ?>" data-active="<?= $cid === $firstCid ? 'true' : 'false' ?>">
                                <span class="nh-cat-thumb w-10 h-10 rounded-lg overflow-hidden bg-orange-50 grid place-items-center shrink-0 transition-shadow">
                                    <?php if ($catImg): ?>
                                        <img src="<?= htmlspecialchars($catImg) ?>" alt="" loading="lazy" class="w-full h-full object-cover"
                                            onerror="this.replaceWith(Object.assign(document.createElement('i'),{className:'fa-solid <?= nhMenuIcon($cat['name']) ?> text-orange-500'}))">
                                    <?php else: ?>
                                        <i class="fa-solid <?= nhMenuIcon($cat['name']) ?> text-orange-500"></i>
                                    <?php endif; ?>
                                </span>
                                <span class="nh-cat-name flex-1 truncate text-sm font-medium text-gray-700"><?= htmlspecialchars(nhMenuName($cat['name'])) ?></span>
                                <i class="nh-cat-chev fa-solid fa-chevron-right text-[10px] opacity-0 -translate-x-1 transition-all"></i>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                    <a href="<?= BASE_URL ?>/shop"
                        class="flex items-center justify-center gap-2 m-3 py-2.5 rounded-xl bg-gray-900 text-white text-xs font-semibold hover:bg-orange-500 transition-colors">
                        <i class="fa-solid fa-store"></i> View All Products
                    </a>
                </div>

                <!-- RIGHT: one pane per category -->
                <div class="flex-1 min-w-0">
                    <?php foreach ($menuCats as $cid => $cat):
                        // Default grid: first 4 products across all subcategories
                        $catProducts = [];
                        $seen = [];
                        foreach ($cat['subcategories'] as $sub) {
                            foreach ($sub['products'] as $p) {
                                if (isset($seen[$p['id']])) continue;
                                $seen[$p['id']] = true;
                                $catProducts[] = $p;
                            }
                        }
                        $totalProducts = count($catProducts);
                        $catProducts = array_slice($catProducts, 0, 4);
                        $catNameNice = nhMenuName($cat['name']);
                        $catImg = !empty($cat['image']) ? BASE_URL . '/' . $cat['image'] : '';
                        $showChips = !empty($cat['subcategories']); // always show subcategories
                        ?>
                        <div class="nh-cat-pane h-full <?= $cid === $firstCid ? 'flex' : 'hidden' ?>" data-cat-pane="<?= (int) $cid ?>">

                            <!-- Middle: header, chips, products -->
                            <div class="flex-1 min-w-0 overflow-y-auto nh-thin-scroll px-7 py-5">
                                <div class="flex items-end justify-between gap-4">
                                    <div>
                                        <h3 class="text-xl font-extrabold text-gray-900 leading-tight"><?= htmlspecialchars($catNameNice) ?></h3>
                                        <p class="text-xs text-gray-500 mt-0.5"><?= $totalProducts ?> product<?= $totalProducts === 1 ? '' : 's' ?></p>
                                    </div>
                                    <a href="<?= BASE_URL ?>/productcategory?id=<?= (int) $cid ?>"
                                        class="shrink-0 text-xs font-semibold text-orange-500 hover:text-orange-600 transition-colors">
                                        See all →
                                    </a>
                                </div>

                                <?php if ($showChips): ?>
                                    <!-- Subcategory chips -->
                                    <div class="flex flex-wrap gap-2 mt-4">
                                        <a href="<?= BASE_URL ?>/productcategory?id=<?= (int) $cid ?>"
                                            class="nh-sub-item inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-gray-200 text-xs font-semibold text-gray-700 hover:border-gray-900 transition-colors"
                                            data-sub-item="cat" data-sub-name="" data-active="true">
                                            All
                                        </a>
                                        <?php foreach ($cat['subcategories'] as $sid => $sub): ?>
                                            <a href="<?= BASE_URL ?>/productcategory?id=<?= (int) $cid ?>&sub=<?= (int) $sid ?>"
                                                class="nh-sub-item inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-gray-200 text-xs font-semibold text-gray-700 hover:border-gray-900 transition-colors"
                                                data-sub-item="<?= (int) $sid ?>" data-sub-name="<?= htmlspecialchars(nhMenuName($sub['name'])) ?>">
                                                <?= htmlspecialchars(nhMenuName($sub['name'])) ?>
                                                <span class="nh-sub-count text-[10px] px-1.5 rounded-full bg-gray-100 text-gray-500"><?= count($sub['products']) ?></span>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="mt-5">
                                    <?= nhMenuProductGrid($catProducts, 'cat', false) ?>
                                    <?php if ($showChips):
                                        foreach ($cat['subcategories'] as $sid => $sub) {
                                            echo nhMenuProductGrid(array_slice($sub['products'], 0, 4), 'sub-' . (int) $sid, true);
                                        }
                                    endif; ?>
                                </div>
                            </div>

                            <!-- Right: featured category tile (photo + dark overlay, centered name) -->
                            <a href="<?= BASE_URL ?>/productcategory?id=<?= (int) $cid ?>"
                                class="group/feat relative w-64 shrink-0 m-4 ml-0 rounded-2xl overflow-hidden bg-gray-900">
                                <?php if ($catImg): ?>
                                    <img src="<?= htmlspecialchars($catImg) ?>" alt="<?= htmlspecialchars($catNameNice) ?>" loading="lazy"
                                        class="absolute inset-0 w-full h-full object-cover group-hover/feat:scale-105 transition-transform duration-700"
                                        onerror="this.remove()">
                                <?php else: ?>
                                    <i class="fa-solid <?= nhMenuIcon($cat['name']) ?> absolute -right-4 -bottom-4 text-[9rem] text-white/10"></i>
                                <?php endif; ?>
                                <span class="absolute inset-0 bg-black/50 group-hover/feat:bg-black/40 transition-colors"></span>
                                <span class="absolute inset-0 flex flex-col items-center justify-center text-center p-5">
                                    <span class="text-[10px] font-bold uppercase tracking-widest text-orange-300">Explore</span>
                                    <span class="mt-1 text-2xl font-extrabold text-white leading-tight drop-shadow"><?= htmlspecialchars($catNameNice) ?></span>
                                    <span class="mt-3 h-0.5 w-8 rounded-full bg-orange-500 group-hover/feat:w-14 transition-all duration-300"></span>
                                    <span class="mt-4 inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-xs font-bold text-gray-900
                                                 group-hover/feat:bg-orange-500 group-hover/feat:text-white transition-colors">
                                        Shop now <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                    </span>
                                </span>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
    (function () {
        const root = document.getElementById('desktop-products-dropdown');
        if (!root) return;

        const catItems = root.querySelectorAll('[data-cat-item]');
        const panes = root.querySelectorAll('[data-cat-pane]');
        if (!catItems.length) return;

        const firstCid = catItems[0].dataset.catItem;
        let hoverTimer = null;

        function showGrid(pane, key) {
            pane.querySelectorAll('[data-grid]').forEach(g => g.classList.toggle('hidden', g.dataset.grid !== key));
        }

        function resetSubs(pane) {
            pane.querySelectorAll('[data-sub-item]').forEach(s => s.dataset.active = String(s.dataset.subItem === 'cat'));
            showGrid(pane, 'cat');
        }

        function activateCat(cid) {
            catItems.forEach(i => i.dataset.active = String(i.dataset.catItem === cid));
            panes.forEach(p => {
                const on = p.dataset.catPane === cid;
                p.classList.toggle('hidden', !on);
                p.classList.toggle('flex', on);
                if (on) resetSubs(p);
            });
        }

        // Category hover with a small delay so diagonal mouse movement doesn't switch categories
        catItems.forEach(item => {
            item.addEventListener('mouseenter', () => {
                clearTimeout(hoverTimer);
                hoverTimer = setTimeout(() => activateCat(item.dataset.catItem), 90);
            });
            item.addEventListener('mouseleave', () => clearTimeout(hoverTimer));
            item.addEventListener('focus', () => activateCat(item.dataset.catItem));
        });

        // Subcategory chip hover -> switch product cards
        panes.forEach(pane => {
            pane.querySelectorAll('[data-sub-item]').forEach(sub => {
                const activate = () => {
                    pane.querySelectorAll('[data-sub-item]').forEach(s => s.dataset.active = String(s === sub));
                    showGrid(pane, sub.dataset.subItem === 'cat' ? 'cat' : 'sub-' + sub.dataset.subItem);
                };
                sub.addEventListener('mouseenter', activate);
                sub.addEventListener('focus', activate);
            });
        });

        // When the menu closes, go back to the first category
        root.addEventListener('mouseleave', () => {
            clearTimeout(hoverTimer);
            setTimeout(() => {
                if (!root.matches(':hover')) activateCat(firstCid);
            }, 200);
        });
    })();

    // ---- Mobile toggles (kept for pages that render mobile product menus) ----
    document.querySelectorAll('.mobile-sub-toggle').forEach(btn => {
        btn.addEventListener('click', function () {
            const target = document.getElementById(this.dataset.target);
            const chevron = this.querySelector('.mobile-chevron');
            if (!target) return;
            target.classList.toggle('hidden');
            chevron?.classList.toggle('rotate-180');
        });
    });

    (function () {
        const toggle = document.getElementById('mobile-products-toggle');
        const menu = document.getElementById('mobile-products-menu');
        const chevron = document.getElementById('products-chevron');
        if (toggle) {
            toggle.addEventListener('click', () => {
                menu?.classList.toggle('hidden');
                chevron?.classList.toggle('rotate-180');
            });
        }
    })();
</script>