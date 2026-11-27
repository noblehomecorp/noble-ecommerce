<?php
// shop-by-department.php
// Expects $conn from the including page (page.php)
// Bento gallery: grid layout with tiles of different sizes (big, wide, tall, normal).

// Images are used; an icon is shown only when the department has no uploaded image.
$NH_DEPT_USE_IMAGES = true;

$departments = [];
$deptResult = $conn->query("SELECT id, name, image FROM noblecategory ORDER BY name ASC");
while ($row = $deptResult->fetch_assoc())
    $departments[] = $row;

if (!function_exists('nhDeptName')) {
    // "DOOR AND WINDOW" -> "Door and Window", "BATHROOMFIXTURES" -> "Bathroom Fixtures"
    function nhDeptName(string $name): string
    {
        $name = mb_strtolower(trim($name));
        // Display patch for names saved without a space in the DB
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

if (!function_exists('nhDeptIcon')) {
    function nhDeptIcon(string $name): string
    {
        $n = mb_strtolower($name);
        $map = [
            'aac' => 'fa-cubes', 'block' => 'fa-cubes', 'cement' => 'fa-trowel-bricks', 'brick' => 'fa-trowel-bricks',
            'aircon' => 'fa-snowflake', 'cool' => 'fa-snowflake',
            'bath' => 'fa-bath', 'toilet' => 'fa-toilet',
            'door' => 'fa-door-open', 'window' => 'fa-door-open',
            'furniture' => 'fa-couch', 'kitchen' => 'fa-sink',
            'light' => 'fa-lightbulb', 'electric' => 'fa-plug',
            'tile' => 'fa-border-all', 'floor' => 'fa-border-all',
            'paint' => 'fa-paint-roller', 'tool' => 'fa-screwdriver-wrench', 'hardware' => 'fa-screwdriver-wrench',
            'plumb' => 'fa-faucet', 'roof' => 'fa-house-chimney', 'wood' => 'fa-tree', 'garden' => 'fa-seedling',
        ];
        foreach ($map as $kw => $icon) {
            if (str_contains($n, $kw)) return $icon;
        }
        return 'fa-layer-group';
    }
}

// Tile size pattern (repeats). grid-flow-dense fills any gaps.
//   big  = 2 columns x 2 rows   wide = 2 columns x 1 row
//   tall = 1 column  x 2 rows   norm = 1 column  x 1 row
$NH_BENTO_PATTERN = ['big', 'norm', 'tall', 'norm', 'wide', 'norm', 'norm', 'wide', 'tall', 'norm'];
$NH_BENTO_CLASS = [
    'big'  => 'col-span-2 row-span-2',
    'wide' => 'col-span-2',
    'tall' => 'row-span-2',
    'norm' => '',
];
?>

<?php if (!empty($departments)): ?>
    <section class="mb-6 md:mb-8">

        <!-- Header -->
        <div class="flex items-end justify-between gap-4 mb-4">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="w-1.5 h-5 bg-orange-500 rounded-sm"></span>
                    <h2 class="text-base md:text-lg font-extrabold text-gray-900">Shop by Department</h2>
                </div>
                <p class="mt-1 ml-4 text-xs md:text-sm text-gray-500">Find everything you need for your build</p>
            </div>
            <a href="<?= BASE_URL ?>/shop"
                class="shrink-0 text-xs md:text-sm font-semibold text-orange-500 hover:text-orange-600 transition-colors">
                View all →
            </a>
        </div>

        <!-- Bento grid: 2 columns on mobile, 4 on tablet, 6 on desktop -->
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 auto-rows-[120px] md:auto-rows-[150px] gap-2.5 md:gap-3 grid-flow-dense">
            <?php foreach ($departments as $i => $dept):
                $name    = nhDeptName($dept['name']);
                $showImg = $NH_DEPT_USE_IMAGES && !empty($dept['image']);
                $size    = $NH_BENTO_PATTERN[$i % count($NH_BENTO_PATTERN)];
                $isLarge = $size === 'big';
                ?>
                <a href="<?= BASE_URL ?>/productcategory?id=<?= (int) $dept['id'] ?>"
                    title="<?= htmlspecialchars($name) ?>"
                    class="group relative overflow-hidden rounded-xl bg-[#efece7]
                           ring-1 ring-black/5 hover:ring-2 hover:ring-orange-400 hover:shadow-lg transition-all duration-300
                           <?= $NH_BENTO_CLASS[$size] ?>">

                    <?php if ($showImg): ?>
                        <img src="<?= BASE_URL . '/' . htmlspecialchars($dept['image']) ?>"
                            alt="<?= htmlspecialchars($name) ?>" loading="lazy"
                            class="absolute inset-0 w-full h-full object-cover transition-transform duration-500 group-hover:scale-105"
                            onerror="this.remove()">
                    <?php else: ?>
                        <!-- No image: orange tile with icon -->
                        <span class="absolute inset-0 bg-gradient-to-br from-orange-50 to-orange-100 group-hover:from-orange-100 group-hover:to-orange-200 transition-colors"></span>
                        <i class="fa-solid <?= nhDeptIcon($dept['name']) ?> absolute right-3 top-3 opacity-60
                                  <?= $isLarge ? 'text-5xl md:text-6xl' : 'text-2xl md:text-3xl' ?>
                                  text-orange-300 group-hover:text-orange-500 transition-colors"></i>
                    <?php endif; ?>

                    <?php if ($showImg): ?>
                        <!-- Dark overlay over the whole photo (lighter on hover) -->
                        <span class="absolute inset-0 bg-black/45 group-hover:bg-black/30 transition-colors duration-300"></span>
                    <?php endif; ?>

                    <!-- Name in the center -->
                    <span class="absolute inset-0 flex flex-col items-center justify-center text-center p-3">
                        <span class="font-extrabold leading-tight line-clamp-2 drop-shadow-md
                                     <?= $isLarge ? 'text-xl md:text-3xl' : 'text-sm md:text-lg' ?>
                                     <?= $showImg ? 'text-white' : 'text-gray-900' ?>">
                            <?= htmlspecialchars($name) ?>
                        </span>
                        <!-- Short orange line, grows on hover -->
                        <span class="mt-2 h-0.5 rounded-full bg-orange-500 w-6 group-hover:w-12 transition-all duration-300"></span>
                        <span class="mt-2 text-[11px] md:text-xs font-semibold tracking-wide uppercase
                                     <?= $showImg ? 'text-white/90' : 'text-orange-600' ?>
                                     opacity-0 translate-y-1 group-hover:opacity-100 group-hover:translate-y-0 transition-all duration-300">
                            Shop now <i class="fa-solid fa-arrow-right text-[10px] ml-0.5"></i>
                        </span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>