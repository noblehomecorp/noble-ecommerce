<?php
// specialist-updateproduct.php
// Entry point: loads product, routes AJAX, handles form submit, renders wizard.

include ROOT_PATH . '/network/connect.php';
include ROOT_PATH . '/admin/authentication/index-authguard.php';
include ROOT_PATH . '/admin/authentication/index-roles.php';

$allowedRoles = [ROLE_PRODUCTSPECIALIST];
include ROOT_PATH . '/admin/authentication/index-roleguard.php';

include ROOT_PATH . '/admin/ui-productspecialist/backend/backend-page-2/specialist-updateproduct-helpers.php';

$success = '';
$error = '';

// ── Validate product ID ────────────────────────────────────────────────────
$productId = intval($_GET['id'] ?? $_POST['product_id'] ?? 0);
if (!$productId) {
    header('Location: ' . BASE_URL . '/ps-updateproduct');
    exit;
}

// ── Category AJAX (same as insert page) ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['category_action'])) {
    include ROOT_PATH . '/admin/ui-productspecialist/backend/backend-page-2/specialist-category-handler.php';
    exit;
}

// ── Product update ─────────────────────────────────────────────────────────
// Post/Redirect/Get + one-time form token:
//  - after a successful save we redirect to a normal GET page, so pressing Refresh
//    never re-sends the form (which used to overwrite stock with old values);
//  - a re-sent/old form (Back button, double click) is rejected by the token check.
$SELF = BASE_URL . '/ps-updateproductlist?id=' . $productId;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_product'])) {
    $postedToken = $_POST['form_token'] ?? '';
    $validToken = $_SESSION['ps_update_token'][$productId] ?? '';

    if ($postedToken === '' || $validToken === '' || !hash_equals($validToken, $postedToken)) {
        $error = 'This form was already submitted or is out of date. The latest product data has been reloaded — please review and save again.';
    } else {
        unset($_SESSION['ps_update_token'][$productId]); // one use only
        include ROOT_PATH . '/admin/ui-productspecialist/backend/backend-page-2/specialist-updateproduct-handler.php';

        if ($success) {
            $_SESSION['ps_update_flash'] = $success;
            header('Location: ' . $SELF);
            exit;
        }
    }
}

// Flash message from the redirect above
if (!empty($_SESSION['ps_update_flash'])) {
    $success = $_SESSION['ps_update_flash'];
    unset($_SESSION['ps_update_flash']);
}

// New one-time token for this form render
$_SESSION['ps_update_token'][$productId] = bin2hex(random_bytes(16));
$formToken = $_SESSION['ps_update_token'][$productId];

// ── Load fresh product data (after possible update) ───────────────────────
$product = loadProductById($conn, $productId);
if (!$product) {
    header('Location: ' . BASE_URL . '/ps-updateproduct');
    exit;
}

$dbColors = loadProductColors($conn, $productId);
$categories = loadCategories($conn);
$uploadUrl = BASE_URL . '/uploads/';

// ── Detect "simple product" pattern (1 color named "Default" with 1 variant
//    named "Default") — created via the Insert page's simple-product toggle.
//    We surface this as the same simplified UI instead of a confusing
//    editable "Default" color/size card. ─────────────────────────────────────
$isSimpleProduct = false;
$simpleColorId = '';
$simpleVariantId = '';
$simplePrice = 0;
$simpleDiscount = 0;
$simpleStock = 0;
$simpleWidth = 0;
$simpleHeight = 0;
$simpleLength = 0;
$simpleDimUnit = 'cm';
$simpleWeight = 0;
$simpleWeightUnit = 'kg';

if (
    count($dbColors) === 1
    && ($dbColors[0]['colorname'] ?? '') === 'Default'
    && count($dbColors[0]['variants'] ?? []) === 1
    && ($dbColors[0]['variants'][0]['sizename'] ?? '') === 'Default'
) {
    $isSimpleProduct = true;
    $simpleColorId = $dbColors[0]['id'];
    $v = $dbColors[0]['variants'][0];
    $simpleVariantId = $v['id'];
    $simplePrice = $v['pricesize'];
    $simpleDiscount = $v['discountvariant'];
    $simpleStock = $v['stock'];
    $simpleWidth = $v['width'];
    $simpleHeight = $v['height'];
    $simpleLength = $v['leght'];
    $simpleDimUnit = $v['dimension_unit'];
    $simpleWeight = $v['weight'];
    $simpleWeightUnit = $v['weight_unit'];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Product — NobleHome</title>
    <?php include ROOT_PATH . '/link/top.php'; ?>
</head>

<body class="bg-gray-50 text-gray-900">
    <?php include ROOT_PATH . '/admin/navigation/navbar.php'; ?>

    <div class="ml-60 min-h-screen bg-gray-50 px-8 py-7">

        <!-- Header -->
        <div class="flex items-center gap-4 mb-6">
            <a href="<?= BASE_URL ?>/ps-updateproduct" title="Back to products"
                class="w-9 h-9 rounded-md border border-gray-300 bg-white flex items-center justify-center text-gray-500 hover:text-gray-900 hover:bg-gray-50 transition">
                <i class="fa-solid fa-arrow-left text-xs"></i>
            </a>
            <div class="min-w-0">
                <nav class="flex items-center gap-1.5 text-[11px] text-gray-500 mb-1" aria-label="Breadcrumb">
                    <span>Product Specialist</span>
                    <span class="text-gray-300">/</span>
                    <a href="<?= BASE_URL ?>/ps-updateproduct" class="hover:text-gray-900">Products</a>
                    <span class="text-gray-300">/</span>
                    <span class="text-gray-900 font-medium">Edit</span>
                </nav>
                <h1 class="text-xl font-bold tracking-tight text-gray-900 truncate">
                    <?= htmlspecialchars($product['name']) ?>
                </h1>
            </div>
        </div>

        <!-- Alerts -->
        <?php if ($success): ?>
            <div
                class="flex items-center gap-3 bg-green-50 border border-green-200 text-green-800 text-xs font-medium rounded-md px-4 py-3 mb-6">
                <i class="fa-solid fa-circle-check text-green-500"></i>
                <?= $success ?>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div
                class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-700 text-xs font-medium rounded-md px-4 py-3 mb-6">
                <i class="fa-solid fa-circle-exclamation text-red-500"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Step Progress Bar -->
        <div class="flex items-center gap-0 mb-6 select-none bg-white border border-gray-200 rounded-lg px-5 py-4"
            id="step-bar">
            <?php
            $steps = ['Product Info', 'Colors', 'Variants', 'Specifications', 'Gallery', 'Review'];
            foreach ($steps as $si => $sLabel):
                $num = $si + 1;
                ?>
                <div class="flex items-center <?= $si < count($steps) - 1 ? 'flex-1' : '' ?>">
                    <div class="step-indicator flex items-center gap-2 cursor-pointer" data-step="<?= $num ?>">
                        <div id="step-circle-<?= $num ?>"
                            class="w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold transition-all duration-200
                                <?= $num === 1 ? 'bg-orange-600 text-white ring-4 ring-orange-100' : 'bg-white border border-gray-300 text-gray-500' ?>">
                            <?= $num ?>
                        </div>
                        <span id="step-label-<?= $num ?>"
                            class="text-xs font-medium <?= $num === 1 ? 'text-gray-900 font-semibold' : 'text-gray-500' ?>">
                            <?= $sLabel ?>
                        </span>
                    </div>
                    <?php if ($si < count($steps) - 1): ?>
                        <div class="flex-1 h-px mx-3 transition-all duration-300 bg-gray-200" id="step-line-<?= $num ?>"></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <form method="POST" enctype="multipart/form-data" id="productForm" novalidate
            action="<?= htmlspecialchars($SELF) ?>">
            <input type="hidden" name="product_id" value="<?= $productId ?>">
            <input type="hidden" name="form_token" value="<?= htmlspecialchars($formToken) ?>">
            <!-- Always posted, even when the form is submitted from JS after compressing images -->
            <input type="hidden" name="submit_product" value="1">

            <!-- ░░ STEP 1 — Product Info ░░ -->
            <div id="step-panel-1" class="step-panel">
                <div class="bg-white rounded-lg border border-gray-200 p-6 mb-4">
                    <div class="flex items-center gap-3 mb-5 pb-4 border-b border-gray-100">
                        <div class="w-9 h-9 rounded-md bg-gray-100 flex items-center justify-center">
                            <i class="fa-solid fa-box text-gray-700 text-sm"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900">Step 1 — Product Information</h2>
                            <p class="text-xs text-gray-500">Edit the basic details of this product.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-5">

                        <!-- Product Name -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                                Product Name <span class="text-red-400">*</span>
                            </label>
                            <input type="text" name="product_name" required
                                value="<?= htmlspecialchars($product['name']) ?>"
                                placeholder="e.g. Classic Oak Dining Table"
                                class="w-full px-3 h-10 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                        </div>

                        <!-- Category -->
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                                Category <span class="text-red-400">*</span>
                            </label>
                            <div class="flex items-center gap-2">
                                <select name="product_category" id="category-select" required
                                    class="flex-1 px-3 h-10 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    <option value="">Select category…</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= htmlspecialchars($cat['name']) ?>"
                                            <?= $cat['name'] === $product['category'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" onclick="openCatPanel()" title="Manage categories"
                                    class="w-10 h-10 shrink-0 flex items-center justify-center rounded-md border border-gray-300 bg-white text-gray-500 hover:bg-gray-50 hover:text-gray-900 transition">
                                    <i class="fa-solid fa-gear text-sm"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Description -->
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                                Description
                            </label>
                            <textarea name="product_description" rows="4" placeholder="Describe the product…"
                                class="w-full px-3 py-2.5 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition resize-none"><?= htmlspecialchars($product['description'] ?? '') ?></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                                Unit <span class="text-red-400">*</span>
                            </label>
                            <input type="text" name="product_unit" required
                                value="<?= htmlspecialchars($product['unit'] ?? '') ?>" placeholder="e.g. pcs, set, box"
                                class="w-full px-3 h-10 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                        </div>

                        <!-- Product Image -->
                        <div class="col-span-2">
                            <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                                Product Image
                                <span class="text-xs text-gray-400 normal-case font-normal">(leave blank to keep
                                    current)</span>
                            </label>
                            <div class="flex items-start gap-4">
                                <label
                                    class="flex flex-col items-center justify-center w-32 h-32 border-2 border-dashed border-gray-300 rounded-md cursor-pointer hover:border-gray-900 transition overflow-hidden bg-gray-50"
                                    id="product-img-label">
                                    <?php if (!empty($product['imageproduct'])): ?>
                                        <img id="product-img-preview"
                                            src="<?= $uploadUrl . htmlspecialchars($product['imageproduct']) ?>" alt=""
                                            class="w-full h-full object-cover rounded-lg">
                                        <div id="product-img-placeholder"
                                            class="hidden flex-col items-center justify-center gap-1 text-gray-400">
                                            <i class="fa-solid fa-image text-2xl"></i>
                                            <span class="text-[10px]">Upload image</span>
                                        </div>
                                    <?php else: ?>
                                        <img id="product-img-preview" src="" alt=""
                                            class="hidden w-full h-full object-cover rounded-lg">
                                        <div id="product-img-placeholder"
                                            class="flex flex-col items-center justify-center gap-1 text-gray-400">
                                            <i class="fa-solid fa-image text-2xl"></i>
                                            <span class="text-[10px]">Upload image</span>
                                        </div>
                                    <?php endif; ?>
                                    <input type="file" name="product_image" accept="image/*" class="hidden"
                                        id="product-img-input">
                                </label>
                                <p class="text-xs text-gray-400 mt-2">Accepted: JPG, PNG, GIF, WebP.<br>Auto-converted
                                    to <strong>.webp</strong>.<br>Leave empty to keep existing image.</p>
                            </div>
                        </div>

                        <!-- Simple product toggle -->
                        <div class="col-span-2 pt-2 border-t border-gray-100">
                            <?php
                            $nhInitialType = $isSimpleProduct ? 'simple'
                                : ((count($dbColors) === 1 && ($dbColors[0]['colorname'] ?? '') === 'Default') ? 'sizes' : 'variants');
                            ?>
                            <!-- Hidden: ang radio buttons sa ibaba ang kumokontrol dito -->
                            <input type="checkbox" id="simple-product-toggle" class="hidden" <?= $isSimpleProduct ? 'checked' : '' ?> onchange="onToggleSimpleProduct(this)">
                            <p class="text-xs font-semibold text-gray-700 mb-2">Product type</p>
                            <div class="grid grid-cols-3 gap-3 max-w-2xl" id="product-type-group">
                                <label
                                    class="nh-type-card cursor-pointer flex items-start gap-3 p-3 rounded-md border bg-white transition"
                                    data-type="variants">
                                    <input type="radio" name="nh_product_type" value="variants"
                                        class="mt-0.5 text-orange-600 focus:ring-orange-500"
                                        onchange="setProductType(this.value)" <?= ($nhInitialType) === 'variants' ? 'checked' : '' ?>>
                                    <span class="min-w-0">
                                        <span class="flex items-center gap-1.5 text-xs font-semibold text-gray-900">
                                            <i class="fa-solid fa-palette text-[11px] text-gray-500"></i> Colors &amp;
                                            sizes
                                        </span>
                                        <span class="block text-[11px] text-gray-500 mt-0.5">Multiple colors and
                                            sizes</span>
                                    </span>
                                </label>
                                <label
                                    class="nh-type-card cursor-pointer flex items-start gap-3 p-3 rounded-md border bg-white transition"
                                    data-type="sizes">
                                    <input type="radio" name="nh_product_type" value="sizes"
                                        class="mt-0.5 text-orange-600 focus:ring-orange-500"
                                        onchange="setProductType(this.value)" <?= ($nhInitialType) === 'sizes' ? 'checked' : '' ?>>
                                    <span class="min-w-0">
                                        <span class="flex items-center gap-1.5 text-xs font-semibold text-gray-900">
                                            <i class="fa-solid fa-ruler-combined text-[11px] text-gray-500"></i> Sizes
                                            only
                                        </span>
                                        <span class="block text-[11px] text-gray-500 mt-0.5">No colors, multiple
                                            sizes</span>
                                    </span>
                                </label>
                                <label
                                    class="nh-type-card cursor-pointer flex items-start gap-3 p-3 rounded-md border bg-white transition"
                                    data-type="simple">
                                    <input type="radio" name="nh_product_type" value="simple"
                                        class="mt-0.5 text-orange-600 focus:ring-orange-500"
                                        onchange="setProductType(this.value)" <?= ($nhInitialType) === 'simple' ? 'checked' : '' ?>>
                                    <span class="min-w-0">
                                        <span class="flex items-center gap-1.5 text-xs font-semibold text-gray-900">
                                            <i class="fa-solid fa-box text-[11px] text-gray-500"></i> Simple product
                                        </span>
                                        <span class="block text-[11px] text-gray-500 mt-0.5">Single item (one
                                            SKU)</span>
                                    </span>
                                </label>
                            </div>
                            <p id="simple-toggle-hint" class="text-[11px] text-amber-700 mt-1 hidden">
                                Switching this will replace this product's existing colors/sizes when you save.
                            </p>

                            <div id="simple-fields" class="<?= $isSimpleProduct ? '' : 'hidden' ?> mt-4 space-y-4">
                                <!-- Same field names the update handler already expects for colors/variants —
                                     no handler changes needed. Disabled when hidden so they don't get posted
                                     alongside a real color-card #0 when the toggle is off. -->
                                <input type="hidden" name="color_id[0]" id="simple-color-id"
                                    value="<?= htmlspecialchars((string) $simpleColorId) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>>
                                <input type="hidden" name="color_name[0]" value="Default" <?= $isSimpleProduct ? '' : 'disabled' ?>>
                                <input type="hidden" name="color_price[0]" value="0" <?= $isSimpleProduct ? '' : 'disabled' ?>>
                                <input type="hidden" name="variant_id[0][0]" id="simple-variant-id"
                                    value="<?= htmlspecialchars((string) $simpleVariantId) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>>
                                <input type="hidden" name="size_name[0][0]" value="Default" <?= $isSimpleProduct ? '' : 'disabled' ?>>
                                <!-- Stock shown when the page loaded — the handler only applies the CHANGE,
                                     so orders placed while this page was open are not undone. -->
                                <input type="hidden" name="size_stock_original[0][0]"
                                    value="<?= $simpleVariantId ? htmlspecialchars((string) $simpleStock) : '' ?>"
                                    <?= $isSimpleProduct ? '' : 'disabled' ?>>

                                <div class="grid grid-cols-7 gap-3">
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Price
                                            (₱)</label>
                                        <input type="number" name="size_price[0][0]" min="0" step="0.01"
                                            value="<?= htmlspecialchars((string) $simplePrice) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Discount
                                            (%)</label>
                                        <input type="number" name="size_discount[0][0]" min="0" max="100" step="0.01"
                                            value="<?= htmlspecialchars((string) $simpleDiscount) ?>"
                                            <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Stock</label>
                                        <input type="number" name="size_stock[0][0]" min="0" step="1"
                                            value="<?= htmlspecialchars((string) $simpleStock) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Width</label>
                                        <input type="number" name="size_width[0][0]" min="0" step="0.01"
                                            value="<?= htmlspecialchars((string) $simpleWidth) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Height</label>
                                        <input type="number" name="size_height[0][0]" min="0" step="0.01"
                                            value="<?= htmlspecialchars((string) $simpleHeight) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Length</label>
                                        <input type="number" name="size_length[0][0]" min="0" step="0.01"
                                            value="<?= htmlspecialchars((string) $simpleLength) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Unit</label>
                                        <select name="size_dimension_unit[0][0]" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                            <?php foreach (['mm', 'cm', 'm', 'inches'] as $u): ?>
                                                <option value="<?= $u ?>" <?= $simpleDimUnit === $u ? 'selected' : '' ?>>
                                                    <?= $u ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-7 gap-3">
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">Weight</label>
                                        <input type="number" name="size_weight[0][0]" min="0" step="0.01"
                                            value="<?= htmlspecialchars((string) $simpleWeight) ?>" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] text-gray-600 font-semibold mb-1">W.
                                            Unit</label>
                                        <select name="size_weight_unit[0][0]" <?= $isSimpleProduct ? '' : 'disabled' ?>
                                            class="w-full px-2 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                                            <?php foreach (['kg', 'g', 'lbs', 'oz'] as $u): ?>
                                                <option value="<?= $u ?>" <?= $simpleWeightUnit === $u ? 'selected' : '' ?>>
                                                    <?= $u ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="submit"
                        class="h-10 px-5 bg-orange-600 hover:bg-orange-700 text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                        <i class="fa-solid fa-floppy-disk"></i> Save
                    </button>
                    <button type="button" onclick="goNextFromStep1()"
                        class="h-10 px-5 bg-gray-900 hover:bg-black text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                        Next <i class="fa-solid fa-arrow-right text-xs"></i>
                    </button>
                </div>
            </div>

            <!-- ░░ STEP 2 — Colors ░░ -->
            <div id="step-panel-2" class="step-panel hidden">
                <div class="bg-white rounded-lg border border-gray-200 p-6 mb-4">
                    <div class="flex items-center justify-between mb-5 pb-4 border-b border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-md bg-gray-100 flex items-center justify-center">
                                <i class="fa-solid fa-palette text-gray-700 text-sm"></i>
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900">Step 2 — Colors</h2>
                                <p class="text-xs text-gray-500">Edit, remove, or add color variants.</p>
                            </div>
                        </div>
                        <button type="button" onclick="addColor()"
                            class="flex items-center gap-2 h-9 px-3.5 text-xs font-semibold text-gray-800 bg-white border border-gray-300 hover:bg-gray-50 rounded-md transition">
                            <i class="fa-solid fa-plus"></i> Add Color
                        </button>
                    </div>
                    <div id="color-list" class="space-y-4"></div>
                </div>
                <div class="flex justify-between">
                    <button type="button" onclick="goToStep(1)"
                        class="h-10 px-4 border border-gray-300 bg-white text-gray-700 text-xs font-semibold rounded-md hover:bg-gray-50 transition flex items-center gap-2">
                        <i class="fa-solid fa-arrow-left text-xs"></i> Back
                    </button>
                    <div class="flex gap-2">
                        <button type="submit"
                            class="h-10 px-5 bg-orange-600 hover:bg-orange-700 text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            <i class="fa-solid fa-floppy-disk"></i> Save
                        </button>
                        <button type="button" onclick="goToStep(3)"
                            class="h-10 px-5 bg-gray-900 hover:bg-black text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            Next: Variants <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ░░ STEP 3 — Variants ░░ -->
            <div id="step-panel-3" class="step-panel hidden">
                <div id="variants-wrapper" class="space-y-5 mb-4"></div>
                <div class="flex justify-between">
                    <button type="button" onclick="goPrevFromStep3()"
                        class="h-10 px-4 border border-gray-300 bg-white text-gray-700 text-xs font-semibold rounded-md hover:bg-gray-50 transition flex items-center gap-2">
                        <i class="fa-solid fa-arrow-left text-xs"></i> Back
                    </button>
                    <div class="flex gap-2">
                        <button type="submit"
                            class="h-10 px-5 bg-orange-600 hover:bg-orange-700 text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            <i class="fa-solid fa-floppy-disk"></i> Save
                        </button>
                        <button type="button" onclick="goToStep(4)"
                            class="h-10 px-5 bg-gray-900 hover:bg-black text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            Next: Specifications <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ░░ STEP 4 — Specifications ░░ -->
            <div id="step-panel-4" class="step-panel hidden">
                <div class="bg-white rounded-lg border border-gray-200 p-6 mb-4">
                    <div class="flex items-center justify-between mb-5 pb-4 border-b border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-md bg-gray-100 flex items-center justify-center">
                                <i class="fa-solid fa-list-check text-gray-700 text-sm"></i>
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900">Step 4 — Specifications</h2>
                                <p class="text-xs text-gray-500">Edit key-value product specs (e.g. Material, Weight).
                                </p>
                            </div>
                        </div>
                        <button type="button" onclick="addSpec()"
                            class="flex items-center gap-2 h-9 px-3.5 text-xs font-semibold text-gray-800 bg-white border border-gray-300 hover:bg-gray-50 rounded-md transition">
                            <i class="fa-solid fa-plus"></i> Add Spec
                        </button>
                    </div>
                    <div id="spec-list" class="space-y-3"></div>
                    <p id="spec-empty" class="text-xs text-gray-400 text-center py-6">No specifications yet. Click "Add
                        Spec" to begin.</p>
                </div>
                <div class="flex justify-between">
                    <button type="button" onclick="goPrevFromStep4()"
                        class="h-10 px-4 border border-gray-300 bg-white text-gray-700 text-xs font-semibold rounded-md hover:bg-gray-50 transition flex items-center gap-2">
                        <i class="fa-solid fa-arrow-left text-xs"></i> Back
                    </button>
                    <div class="flex gap-2">
                        <button type="submit"
                            class="h-10 px-5 bg-orange-600 hover:bg-orange-700 text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            <i class="fa-solid fa-floppy-disk"></i> Save
                        </button>
                        <button type="button" onclick="goToStep(5)"
                            class="h-10 px-5 bg-gray-900 hover:bg-black text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            Next: Gallery <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ░░ STEP 5 — Gallery ░░ -->
            <div id="step-panel-5" class="step-panel hidden">
                <div class="bg-white rounded-lg border border-gray-200 p-6 mb-4">
                    <div class="flex items-center justify-between mb-5 pb-4 border-b border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-md bg-gray-100 flex items-center justify-center">
                                <i class="fa-solid fa-images text-gray-700 text-sm"></i>
                            </div>
                            <div>
                                <h2 class="text-sm font-semibold text-gray-900">Step 5 — Gallery</h2>
                                <p class="text-xs text-gray-500">Manage additional product photos (saved as .webp).</p>
                            </div>
                        </div>
                        <label
                            class="flex items-center gap-2 h-9 px-3.5 text-xs font-semibold text-gray-800 bg-white border border-gray-300 hover:bg-gray-50 rounded-md transition cursor-pointer">
                            <i class="fa-solid fa-plus"></i> Add Photos
                            <input type="file" id="gallery-file-input" name="gallery_images[]" accept="image/*" multiple
                                class="hidden" onchange="handleGalleryAdd(this)">
                        </label>
                    </div>
                    <!-- Existing gallery from DB -->
                    <div id="gallery-existing" class="mb-4"></div>
                    <!-- Newly added files preview -->
                    <div id="gallery-grid" class="grid grid-cols-4 gap-3"></div>
                    <p id="gallery-empty" class="text-xs text-gray-400 text-center py-6 hidden">No gallery photos yet.
                    </p>
                </div>
                <div class="flex justify-between">
                    <button type="button" onclick="goToStep(4)"
                        class="h-10 px-4 border border-gray-300 bg-white text-gray-700 text-xs font-semibold rounded-md hover:bg-gray-50 transition flex items-center gap-2">
                        <i class="fa-solid fa-arrow-left text-xs"></i> Back
                    </button>
                    <div class="flex gap-2">
                        <button type="submit"
                            class="h-10 px-5 bg-orange-600 hover:bg-orange-700 text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            <i class="fa-solid fa-floppy-disk"></i> Save
                        </button>
                        <button type="button" onclick="goToStep(6)"
                            class="h-10 px-5 bg-gray-900 hover:bg-black text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                            Next: Review <i class="fa-solid fa-arrow-right text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- ░░ STEP 6 — Review ░░ -->
            <div id="step-panel-6" class="step-panel hidden">
                <div class="bg-white rounded-lg border border-gray-200 p-6 mb-4">
                    <div class="flex items-center gap-3 mb-5 pb-4 border-b border-gray-100">
                        <div class="w-9 h-9 rounded-md bg-gray-100 flex items-center justify-center">
                            <i class="fa-solid fa-clipboard-check text-gray-700 text-sm"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900">Step 6 — Review &amp; Submit</h2>
                            <p class="text-xs text-gray-500">Check your entries before saving.</p>
                        </div>
                    </div>
                    <div id="review-content" class="text-sm text-gray-700 space-y-4"></div>
                </div>
                <div class="flex justify-between">
                    <button type="button" onclick="goToStep(5)"
                        class="h-10 px-4 border border-gray-300 bg-white text-gray-700 text-xs font-semibold rounded-md hover:bg-gray-50 transition flex items-center gap-2">
                        <i class="fa-solid fa-arrow-left text-xs"></i> Back
                    </button>
                    <button type="submit" name="submit_product"
                        class="h-10 px-6 bg-orange-600 hover:bg-orange-700 text-white text-xs font-semibold rounded-md transition flex items-center gap-2">
                        <i class="fa-solid fa-floppy-disk"></i> Save Changes
                    </button>
                </div>
            </div>

        </form>
    </div>


    <!-- ╔══════════════════════════════════════════════════════╗ -->
    <!-- ║         CATEGORY SETTINGS SLIDE-OVER PANEL          ║ -->
    <!-- ╚══════════════════════════════════════════════════════╝ -->
    <div id="cat-backdrop" onclick="closeCatPanel()"
        class="fixed inset-0 bg-gray-900/40 z-40 hidden transition-opacity duration-200"></div>

    <div id="cat-panel"
        class="fixed top-0 right-0 h-screen w-80 bg-white shadow-xl z-50 flex flex-col translate-x-full transition-transform duration-300">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 shrink-0">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-gear text-gray-500"></i>
                <span class="text-sm font-semibold text-gray-800">Manage Categories</span>
            </div>
            <button onclick="closeCatPanel()"
                class="w-7 h-7 rounded-full bg-gray-100 hover:bg-gray-200 flex items-center justify-center text-gray-500 transition">
                <i class="fa-solid fa-xmark text-xs"></i>
            </button>
        </div>
        <div class="px-5 py-4 border-b border-gray-100 shrink-0">
            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest mb-2">Add New Category</p>
            <div class="flex gap-2">
                <input type="text" id="cat-new-input" placeholder="Category name…" maxlength="100"
                    class="flex-1 px-3 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                <button onclick="catAdd()"
                    class="h-9 px-3 bg-gray-900 hover:bg-black text-white text-xs font-semibold rounded-md transition flex items-center gap-1.5">
                    <i class="fa-solid fa-plus"></i> Add
                </button>
            </div>
            <p id="cat-error" class="text-xs text-red-500 mt-1.5 hidden"></p>
        </div>
        <div class="flex-1 overflow-y-auto px-5 py-3">
            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest mb-3">Existing Categories</p>
            <ul id="cat-list" class="space-y-2">
                <?php foreach ($categories as $cat): ?>
                    <li id="cat-item-<?= $cat['id'] ?>"
                        class="flex items-center gap-2 group px-3 py-2 rounded-md border border-gray-200 bg-white hover:border-gray-300 transition">
                        <span class="flex-1 text-xs text-gray-800 cat-display"><?= htmlspecialchars($cat['name']) ?></span>
                        <input type="text" value="<?= htmlspecialchars($cat['name']) ?>"
                            class="cat-edit-input hidden flex-1 text-xs px-2 py-0.5 border border-gray-400 rounded focus:outline-none bg-white"
                            onkeydown="if(event.key==='Enter') catSaveEdit(<?= $cat['id'] ?>, this)">
                        <button type="button" onclick="catStartEdit(<?= $cat['id'] ?>)"
                            class="cat-edit-btn w-6 h-6 rounded flex items-center justify-center text-gray-300 hover:text-gray-900 transition opacity-0 group-hover:opacity-100">
                            <i class="fa-solid fa-pen text-[10px]"></i>
                        </button>
                        <button type="button" onclick="catSaveEdit(<?= $cat['id'] ?>)"
                            class="cat-save-btn hidden w-6 h-6 rounded flex items-center justify-center text-green-500 hover:text-green-600 transition">
                            <i class="fa-solid fa-check text-[10px]"></i>
                        </button>
                        <button type="button" onclick="catCancelEdit(<?= $cat['id'] ?>)"
                            class="cat-cancel-btn hidden w-6 h-6 rounded flex items-center justify-center text-gray-400 hover:text-gray-600 transition">
                            <i class="fa-solid fa-xmark text-[10px]"></i>
                        </button>
                        <button type="button" onclick="catDelete(<?= $cat['id'] ?>)"
                            class="cat-del-btn w-6 h-6 rounded flex items-center justify-center text-gray-300 hover:text-red-500 transition opacity-0 group-hover:opacity-100">
                            <i class="fa-solid fa-trash text-[10px]"></i>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>


    <script>
        /* ═══════════════════════════════════════════════════════
           SEED DATA from PHP (existing DB records)
        ═══════════════════════════════════════════════════════ */
        const DB_COLORS = <?= json_encode(array_values($dbColors), JSON_HEX_TAG) ?>;
        const UPLOAD_URL = <?= json_encode($uploadUrl) ?>;

        /* ═══════════════════════════════════════════════════════
           STEP WIZARD
        ═══════════════════════════════════════════════════════ */
        let currentStep = 1;
        let colorCount = 0;
        const variantCount = {};
        const UNITS = ['mm', 'cm', 'm', 'inches'];

        /* ═══════════════════════════════════════════════════════
           SIMPLE PRODUCT (no colors / no sizes)
        ═══════════════════════════════════════════════════════ */
        let isSimpleProduct = <?= json_encode($isSimpleProduct) ?>;
        const WAS_SIMPLE_PRODUCT = <?= json_encode($isSimpleProduct) ?>; // original DB state, for warning logic

        function onToggleSimpleProduct(checkbox) {
            const checked = checkbox.checked;

            // Warn if this flips the product's structural type — switching
            // will replace existing colors/sizes (or the Default record) on save.
            if (checked !== WAS_SIMPLE_PRODUCT) {
                document.getElementById('simple-toggle-hint').classList.remove('hidden');
            } else {
                document.getElementById('simple-toggle-hint').classList.add('hidden');
            }

            toggleSimpleProduct(checked);
        }

        function toggleSimpleProduct(checked) {
            isSimpleProduct = checked;
            const panel = document.getElementById('simple-fields');
            panel.classList.toggle('hidden', !checked);
            panel.querySelectorAll('input, select').forEach(el => el.disabled = !checked);

            if (checked) {
                // Clear out any color/variant cards — they won't be submitted/used.
                document.getElementById('color-list').innerHTML = '';
                colorCount = 0;
                Object.keys(variantCount).forEach(k => delete variantCount[k]);
            } else if (!document.querySelectorAll('[id^="color-card-"]').length) {
                // Restore a default color card if none exist (e.g. switching
                // a simple product back to multi-color/size for the first time).
                addColor();
            }
        }

        function goNextFromStep1() {
            goToStep(isSimpleProduct ? 4 : (isSizesOnly ? 3 : 2));
        }
        /* ═══════════════════════════════════════════════════════
           PRODUCT TYPE: Colors & sizes / Sizes only / Simple
           "Sizes only" = isang nakatagong color na "Default" + maraming sizes.
           Walang binago sa backend — parehong color/variant fields ang ipinapasa.
        ═══════════════════════════════════════════════════════ */
        let isSizesOnly = false;

        function syncTypeCards(type) {
            document.querySelectorAll('.nh-type-card').forEach(card => {
                const on = card.dataset.type === type;
                card.classList.toggle('border-gray-900', on);
                card.classList.toggle('ring-1', on);
                card.classList.toggle('ring-gray-900', on);
                card.classList.toggle('border-gray-300', !on);
            });
        }

        function applySizesOnly() {
            const cards = Array.from(document.querySelectorAll('[id^="color-card-"]'));
            if (isSizesOnly) {
                if (!cards.length) { addColor(); return applySizesOnly(); }
                cards.slice(1).forEach(c => c.remove());
                const first = cards[0];
                const nameInp = first.querySelector('input[name^="color_name"]');
                if (nameInp) nameInp.value = 'Default';
                first.classList.add('hidden');
            } else {
                cards.forEach(c => {
                    c.classList.remove('hidden');
                    const n = c.querySelector('input[name^="color_name"]');
                    if (n && n.value === 'Default') n.value = '';
                });
            }
        }

        function setProductType(type) {
            // Kapag lilipat sa "Sizes only" at may ilang kulay na, magtanong muna
            if (type === 'sizes' && document.querySelectorAll('[id^="color-card-"]').length > 1 &&
                !confirm('"Sizes only" uses a single set of sizes. Other colors will be removed. Continue?')) {
                const prev = isSimpleProduct ? 'simple' : (isSizesOnly ? 'sizes' : 'variants');
                const r = document.querySelector(`input[name="nh_product_type"][value="${prev}"]`);
                if (r) r.checked = true;
                return;
            }

            const cb = document.getElementById('simple-product-toggle');
            const wantSimple = type === 'simple';
            if (cb && cb.checked !== wantSimple) {
                cb.checked = wantSimple;
                if (typeof onToggleSimpleProduct === 'function') onToggleSimpleProduct(cb);
                else toggleSimpleProduct(wantSimple);
            }
            isSizesOnly = type === 'sizes';
            if (!wantSimple) applySizesOnly();
            syncTypeCards(type);
        }

        function goPrevFromStep3() {
            goToStep(isSizesOnly ? 1 : 2);
        }


        function goPrevFromStep4() {
            goToStep(isSimpleProduct ? 1 : 3);
        }

        function goToStep(n) {
            document.querySelectorAll('.step-panel').forEach(p => p.classList.add('hidden'));
            document.getElementById('step-panel-' + n).classList.remove('hidden');

            for (let i = 1; i <= 6; i++) {
                const circle = document.getElementById('step-circle-' + i);
                const label = document.getElementById('step-label-' + i);
                const line = document.getElementById('step-line-' + i);

                if (i < n) {
                    circle.className = 'w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold bg-gray-900 text-white transition-all duration-200';
                    circle.innerHTML = '<i class="fa-solid fa-check text-xs"></i>';
                    label.className = 'text-xs font-medium text-gray-900';
                } else if (i === n) {
                    circle.className = 'w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold bg-orange-600 text-white ring-4 ring-orange-100 transition-all duration-200';
                    circle.innerHTML = i;
                    label.className = 'text-xs font-semibold text-gray-900';
                } else {
                    circle.className = 'w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold bg-white border border-gray-300 text-gray-500 transition-all duration-200';
                    circle.innerHTML = i;
                    label.className = 'text-xs font-medium text-gray-500';
                }
                if (line) {
                    const bg = i < n ? 'bg-gray-900' : 'bg-gray-200';
                    line.className = line.className.replace(/bg-\S+/, bg);
                }
            }

            currentStep = n;
            if (n === 3 && !isSimpleProduct) renderVariantsWrapper();
            if (n === 6) renderReview();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        /* ═══════════════════════════════════════════════════════
           PRODUCT IMAGE PREVIEW
        ═══════════════════════════════════════════════════════ */
        document.getElementById('product-img-input').addEventListener('change', function () {
            const preview = document.getElementById('product-img-preview');
            const holder = document.getElementById('product-img-placeholder');
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = e => {
                    preview.src = e.target.result;
                    preview.classList.remove('hidden');
                    holder.classList.add('hidden');
                };
                reader.readAsDataURL(this.files[0]);
            }
        });

        /* ═══════════════════════════════════════════════════════
           COLORS — add card (new or pre-populated)
        ═══════════════════════════════════════════════════════ */
        function addColor(dbColor = null) {
            const ci = colorCount++;
            variantCount[ci] = 0;

            const dbId = dbColor ? dbColor.id : '';
            const dbName = dbColor ? dbColor.colorname : '';
            const dbPrice = dbColor ? dbColor.pricecolor : '';
            const dbImg = dbColor && dbColor.imagecolor
                ? UPLOAD_URL + dbColor.imagecolor : '';

            const list = document.getElementById('color-list');
            const card = document.createElement('div');
            card.id = 'color-card-' + ci;
            card.className = 'border border-gray-200 rounded-lg p-5 bg-white relative';

            const imgPreviewHtml = dbImg
                ? `<img id="color-img-preview-${ci}" src="${escHtml(dbImg)}" alt="" class="w-8 h-8 rounded object-cover shrink-0">`
                : `<img id="color-img-preview-${ci}" src="" alt="" class="hidden w-8 h-8 rounded object-cover shrink-0">`;
            const imgTextHtml = dbImg
                ? `<span id="color-img-text-${ci}" class="text-gray-500 text-xs truncate">Current image</span>`
                : `<span id="color-img-text-${ci}" class="text-gray-400 text-xs truncate">Upload image</span>`;

            const badgeHtml = dbId
                ? `<span class="text-[10px] text-blue-400 font-medium bg-blue-50 px-2 py-0.5 rounded-full ml-1">existing</span>`
                : `<span class="text-[10px] text-green-500 font-medium bg-green-50 px-2 py-0.5 rounded-full ml-1">new</span>`;

            card.innerHTML = `
            <!-- Hidden DB id: empty = new -->
            <input type="hidden" name="color_id[${ci}]" value="${escHtml(String(dbId))}">
            <button type="button" onclick="removeColor(${ci})"
                class="absolute top-3 right-3 w-7 h-7 rounded-md border border-gray-200 bg-white text-gray-400 hover:text-red-600 hover:border-red-200 flex items-center justify-center transition text-xs">
                <i class="fa-solid fa-xmark"></i>
            </button>
            <p class="text-xs font-semibold text-gray-900 mb-4">
                Color #${ci + 1} ${badgeHtml}
            </p>
            <div class="grid grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Color Name <span class="text-red-400">*</span></label>
                    <input type="text" name="color_name[${ci}]" value="${escHtml(dbName)}" placeholder="e.g. Walnut Brown" required
                        class="w-full px-3 h-10 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition"
                        oninput="syncColorName(${ci}, this.value)">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">Base Price (₱)</label>
                    <input type="number" name="color_price[${ci}]" value="${escHtml(String(dbPrice))}" placeholder="0.00" min="0" step="0.01"
                        class="w-full px-3 h-10 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700 mb-1.5">
                        Color Image <span class="text-[10px] text-gray-400 normal-case font-normal">(.webp)</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer w-full px-3 py-2 text-sm border border-dashed border-gray-300 rounded-md bg-white hover:border-gray-900 transition overflow-hidden">
                        ${imgPreviewHtml}
                        ${imgTextHtml}
                        <input type="file" name="color_image[${ci}]" accept="image/*" class="hidden"
                            onchange="previewColorImg(${ci}, this)">
                    </label>
                    ${dbImg ? `<p class="text-[10px] text-gray-400 mt-1">Upload to replace current image.</p>` : ''}
                </div>
            </div>`;
            list.appendChild(card);

            // Seed variants for this color slot
            if (dbColor && dbColor.variants && dbColor.variants.length) {
                variantCount[ci] = dbColor.variants.length;
                // Store variants for later use when Step 3 renders
                card.dataset.dbVariants = JSON.stringify(dbColor.variants);
            }
        }

        function removeColor(ci) { document.getElementById('color-card-' + ci)?.remove(); }

        function previewColorImg(ci, input) {
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = e => {
                    const img = document.getElementById('color-img-preview-' + ci);
                    const text = document.getElementById('color-img-text-' + ci);
                    img.src = e.target.result;
                    img.classList.remove('hidden');
                    text.textContent = input.files[0].name;
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function syncColorName(ci, val) {
            const h = document.getElementById('variant-color-header-' + ci);
            if (h) h.textContent = val || ('Color #' + (ci + 1));
        }

        /* ═══════════════════════════════════════════════════════
           VARIANTS
        ═══════════════════════════════════════════════════════ */
        function getActiveColorIndices() {
            return Array.from(document.querySelectorAll('[id^="color-card-"]'))
                .map(c => parseInt(c.id.replace('color-card-', '')));
        }

        function renderVariantsWrapper() {
            const wrapper = document.getElementById('variants-wrapper');
            wrapper.innerHTML = '';
            const indices = getActiveColorIndices();

            if (!indices.length) {
                wrapper.innerHTML = '<p class="text-sm text-gray-400 text-center py-8">No colors added yet. Go back to Step 2.</p>';
                return;
            }

            indices.forEach(ci => {
                const colorName = document.querySelector(`input[name="color_name[${ci}]"]`)?.value || ('Color #' + (ci + 1));
                const section = document.createElement('div');
                section.className = 'bg-white rounded-lg border border-gray-200 p-6';
                section.innerHTML = `
                <div class="flex items-center justify-between mb-4 pb-4 border-b border-gray-100">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-md bg-gray-100 flex items-center justify-center">
                            <i class="fa-solid fa-tag text-gray-700 text-sm"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-semibold text-gray-900">Variants for:
                                <span id="variant-color-header-${ci}" class="text-orange-600">${escHtml(colorName)}</span>
                            </h2>
                            <p class="text-xs text-gray-500">Edit, remove, or add sizes.</p>
                        </div>
                    </div>
                    <button type="button" onclick="addVariant(${ci})"
                        class="flex items-center gap-2 h-8 px-3 text-xs font-semibold text-gray-800 bg-white border border-gray-300 hover:bg-gray-50 rounded-md transition">
                        <i class="fa-solid fa-plus"></i> Add Size
                    </button>
                </div>
                <div id="variant-list-${ci}" class="space-y-3"></div>`;
                wrapper.appendChild(section);
                if (isSizesOnly) {
                    const h = section.querySelector('h2');
                    if (h) h.textContent = 'Sizes';
                    const sub = section.querySelector('h2 + p');
                    if (sub) sub.textContent = 'Add each size with its price, stock and dimensions.';
                }

                // Seed existing variants
                const card = document.getElementById('color-card-' + ci);
                const dbVariants = card && card.dataset.dbVariants
                    ? JSON.parse(card.dataset.dbVariants) : [];

                if (dbVariants.length) {
                    dbVariants.forEach((v, vi) => _insertVariantRow(ci, vi, v));
                    variantCount[ci] = dbVariants.length;
                } else {
                    if (!variantCount[ci]) variantCount[ci] = 0;
                    for (let i = 0; i < variantCount[ci]; i++) _insertVariantRow(ci, i);
                    if (variantCount[ci] === 0) addVariant(ci);
                }
            });
        }

        function addVariant(ci) {
            const vi = variantCount[ci] ?? 0;
            variantCount[ci] = vi + 1;
            _insertVariantRow(ci, vi, null);
        }

        function _insertVariantRow(ci, vi, dbVariant) {
            const list = document.getElementById('variant-list-' + ci);
            if (!list) return;

            const dbVarId = dbVariant ? dbVariant.id : '';
            const dbSName = dbVariant ? dbVariant.sizename : '';
            const dbPrice = dbVariant ? dbVariant.pricesize : '';
            const dbDisc = dbVariant ? dbVariant.discountvariant : '';
            const dbStock = dbVariant ? dbVariant.stock : '';
            const dbW = dbVariant ? dbVariant.width : '';
            const dbH = dbVariant ? dbVariant.height : '';
            const dbL = dbVariant ? dbVariant.leght : '';
            const dbUnit = dbVariant ? dbVariant.dimension_unit : 'cm';
            const dbWeight = dbVariant ? dbVariant.weight : '';
            const dbWUnit = dbVariant ? dbVariant.weight_unit : 'kg';

            const badgeHtml = dbVarId
                ? `<span class="text-[10px] text-blue-400 font-medium">existing</span>`
                : `<span class="text-[10px] text-green-500 font-medium">new</span>`;

            const row = document.createElement('div');
            row.id = `variant-row-${ci}-${vi}`;
            row.className = 'grid grid-cols-9 gap-3 items-end border border-gray-200 rounded-md p-3 bg-gray-50/70';
            const unitOpts = UNITS.map(u =>
                `<option value="${u}" ${u === dbUnit ? 'selected' : ''}>${u}</option>`
            ).join('');

            row.innerHTML = `
            <!-- Hidden DB id: empty = new variant -->
            <input type="hidden" name="variant_id[${ci}][${vi}]" value="${escHtml(String(dbVarId))}">
            <!-- Stock when the page loaded (handler applies only the change) -->
            <input type="hidden" name="size_stock_original[${ci}][${vi}]" value="${dbVarId ? escHtml(String(dbStock)) : ''}">
            <div class="col-span-2">
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">
                    Size Name <span class="text-red-400">*</span> ${badgeHtml}
                </label>
                <input type="text" name="size_name[${ci}][${vi}]" value="${escHtml(dbSName)}" placeholder="e.g. 60x120cm" required
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div>
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">Price (₱)</label>
                <input type="number" name="size_price[${ci}][${vi}]" value="${escHtml(String(dbPrice))}" placeholder="0.00" min="0" step="0.01"
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div>
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">Discount (%)</label>
                <input type="number" name="size_discount[${ci}][${vi}]" value="${escHtml(String(dbDisc))}" placeholder="0" min="0" max="100" step="0.01"
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div>
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">Stock</label>
                <input type="number" name="size_stock[${ci}][${vi}]" value="${escHtml(String(dbStock))}" placeholder="0" min="0" step="1"
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div>
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">Width</label>
                <input type="number" name="size_width[${ci}][${vi}]" value="${escHtml(String(dbW))}" placeholder="0" min="0" step="0.01"
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div>
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">Height</label>
                <input type="number" name="size_height[${ci}][${vi}]" value="${escHtml(String(dbH))}" placeholder="0" min="0" step="0.01"
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div>
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">Length</label>
                <input type="number" name="size_length[${ci}][${vi}]" value="${escHtml(String(dbL))}" placeholder="0" min="0" step="0.01"
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div class="flex items-end gap-1.5">
                <div class="flex-1">
                    <label class="block text-[11px] text-gray-600 font-semibold mb-1">Unit</label>
                    <select name="size_dimension_unit[${ci}][${vi}]"
                        class="w-full px-2 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                        ${unitOpts}
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-[11px] text-gray-600 font-semibold mb-1">Weight</label>
                <input type="number" name="size_weight[${ci}][${vi}]" value="${escHtml(String(dbWeight))}" placeholder="0" min="0" step="0.01"
                    class="w-full px-2.5 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
            </div>
            <div class="flex items-end gap-1.5">
                <div class="flex-1">
                    <label class="block text-[11px] text-gray-600 font-semibold mb-1">W. Unit</label>
                    <select name="size_weight_unit[${ci}][${vi}]"
                        class="w-full px-2 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                        <option value="kg" ${dbWUnit === 'kg' ? 'selected' : ''}>kg</option>
                        <option value="g"  ${dbWUnit === 'g' ? 'selected' : ''}>g</option>
                        <option value="lbs"${dbWUnit === 'lbs' ? 'selected' : ''}>lbs</option>
                        <option value="oz" ${dbWUnit === 'oz' ? 'selected' : ''}>oz</option>
                    </select>
                </div>
                <button type="button" onclick="removeVariant(${ci}, ${vi})"
                    class="w-7 h-7 shrink-0 rounded-md border border-gray-200 bg-white text-gray-400 hover:text-red-600 hover:border-red-200 flex items-center justify-center transition text-xs mb-0.5">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>`;
            list.appendChild(row);
        }

        function removeVariant(ci, vi) { document.getElementById(`variant-row-${ci}-${vi}`)?.remove(); }

        /* ═══════════════════════════════════════════════════════
           REVIEW
        ═══════════════════════════════════════════════════════ */
        function renderReview() {
            const el = document.getElementById('review-content');
            const pName = document.querySelector('[name="product_name"]')?.value || '—';
            const pCat = document.querySelector('[name="product_category"]')?.value || '—';
            const pDesc = document.querySelector('[name="product_description"]')?.value || '—';
            const pUnit = document.querySelector('[name="product_unit"]')?.value || '—';
            const pImg = document.getElementById('product-img-preview');

            let html = `
            <div class="rounded-lg border border-gray-100 p-4 bg-gray-50">
                <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">Product Info</p>
                <div class="flex gap-4 items-start">
                    ${pImg && pImg.src && !pImg.classList.contains('hidden')
                    ? `<img src="${pImg.src}" class="w-20 h-20 rounded-lg object-cover shrink-0 border border-gray-200">`
                    : '<div class="w-20 h-20 rounded-lg bg-gray-200 flex items-center justify-center text-gray-400 shrink-0"><i class="fa-solid fa-image text-2xl"></i></div>'}
                    <div class="space-y-1">
                        <p><span class="text-gray-400 text-xs">Name:</span> <strong>${escHtml(pName)}</strong></p>
                        <p><span class="text-gray-400 text-xs">Category:</span> ${escHtml(pCat)}</p>
                        <p><span class="text-gray-400 text-xs">Unit:</span> ${escHtml(pUnit)}</p>
                        <p class="text-xs text-gray-500">${escHtml(pDesc) || '<em>No description</em>'}</p>
                    </div>
                </div>
            </div>`;

            if (isSimpleProduct) {
                const price = parseFloat(document.querySelector('[name="size_price[0][0]"]')?.value || 0);
                const stock = parseInt(document.querySelector('[name="size_stock[0][0]"]')?.value || 0, 10);
                const discount = parseFloat(document.querySelector('[name="size_discount[0][0]"]')?.value || 0);
                const width = parseFloat(document.querySelector('[name="size_width[0][0]"]')?.value || 0);
                const height = parseFloat(document.querySelector('[name="size_height[0][0]"]')?.value || 0);
                const length = parseFloat(document.querySelector('[name="size_length[0][0]"]')?.value || 0);
                const dimUnit = document.querySelector('[name="size_dimension_unit[0][0]"]')?.value || 'cm';
                const weight = parseFloat(document.querySelector('[name="size_weight[0][0]"]')?.value || 0);
                const weightUnit = document.querySelector('[name="size_weight_unit[0][0]"]')?.value || 'kg';
                const isNew = !WAS_SIMPLE_PRODUCT;
                const badge = isNew
                    ? `<span class="text-[10px] text-green-500 bg-green-50 px-1.5 py-0.5 rounded-full">new</span>`
                    : `<span class="text-[10px] text-blue-400 bg-blue-50 px-1.5 py-0.5 rounded-full">existing</span>`;
                html += `
                <div class="rounded-lg border border-gray-100 p-4">
                    <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest mb-3">Simple Product (no colors/sizes) ${badge}</p>
                    <div class="grid grid-cols-3 gap-4 text-xs mb-3">
                        <p><span class="text-gray-400">Price:</span> <strong>₱${price.toFixed(2)}</strong></p>
                        <p><span class="text-gray-400">Stock:</span> <strong>${stock}</strong></p>
                        <p><span class="text-gray-400">Discount:</span> <strong>${discount.toFixed(2)}%</strong></p>
                    </div>
                    <div class="grid grid-cols-3 gap-4 text-xs">
                        <p><span class="text-gray-400">Dimensions (W×H×L):</span> <strong>${width} × ${height} × ${length} ${dimUnit}</strong></p>
                        <p><span class="text-gray-400">Weight:</span> <strong>${weight.toFixed(2)} ${weightUnit}</strong></p>
                    </div>
                </div>`;
                el.innerHTML = html;
                return;
            }

            getActiveColorIndices().forEach(ci => {
                const cName = isSizesOnly ? 'Sizes' : (document.querySelector(`input[name="color_name[${ci}]"]`)?.value || '—');
                const cPrice = document.querySelector(`input[name="color_price[${ci}]"]`)?.value || '0';
                const cImg = document.getElementById('color-img-preview-' + ci);
                const cId = document.querySelector(`input[name="color_id[${ci}]"]`)?.value;
                const badge = cId
                    ? `<span class="text-[10px] text-blue-400 bg-blue-50 px-1.5 py-0.5 rounded-full">existing</span>`
                    : `<span class="text-[10px] text-green-500 bg-green-50 px-1.5 py-0.5 rounded-full">new</span>`;
                html += `
                <div class="rounded-lg border border-gray-100 p-4">
                    <div class="flex items-center gap-3 mb-3">
                        ${cImg && cImg.src && !cImg.classList.contains('hidden')
                        ? `<img src="${cImg.src}" class="w-10 h-10 rounded-lg object-cover shrink-0 border border-gray-200">`
                        : '<div class="w-10 h-10 rounded-md bg-gray-100 flex items-center justify-center text-gray-500 shrink-0"><i class="fa-solid fa-palette text-sm"></i></div>'}
                        <div>
                            <p class="font-semibold text-gray-800">${escHtml(cName)} ${badge}</p>
                            <p class="text-xs text-gray-500">Base price: ₱${parseFloat(cPrice || 0).toFixed(2)}</p>
                        </div>
                    </div>
                    <table class="w-full text-xs text-gray-700 border-collapse">
                        <thead>
                            <tr class="bg-gray-50 text-gray-400 uppercase tracking-wider">
                                <th class="text-left px-3 py-2 border-b border-gray-100">Size</th>
                                <th class="text-right px-3 py-2 border-b border-gray-100">Price</th>
                                <th class="text-right px-3 py-2 border-b border-gray-100">Discount</th>
                                <th class="text-right px-3 py-2 border-b border-gray-100">Stock</th>
                                <th class="text-right px-3 py-2 border-b border-gray-100">W × H × L</th>
                                <th class="text-center px-3 py-2 border-b border-gray-100">Unit</th>
                                <th class="text-center px-3 py-2 border-b border-gray-100"></th>
                            </tr>
                        </thead>
                        <tbody id="review-variants-${ci}"></tbody>
                    </table>
                </div>`;
            });

            el.innerHTML = html;

            getActiveColorIndices().forEach(ci => {
                const tbody = document.getElementById('review-variants-' + ci);
                if (!tbody) return;
                const rows = document.querySelectorAll(`[id^="variant-row-${ci}-"]`);
                rows.forEach(row => {
                    const get = sel => row.querySelector(sel)?.value || '0';
                    const vId = row.querySelector('[name^="variant_id"]')?.value;
                    const vBadge = vId
                        ? `<span class="text-[10px] text-blue-400 bg-blue-50 px-1.5 py-0.5 rounded-full">existing</span>`
                        : `<span class="text-[10px] text-green-500 bg-green-50 px-1.5 py-0.5 rounded-full">new</span>`;
                    tbody.insertAdjacentHTML('beforeend', `
                    <tr class="border-b border-gray-50 hover:bg-gray-50 transition">
                        <td class="px-3 py-2 font-medium">${escHtml(row.querySelector('[name^="size_name"]')?.value || '—')}</td>
                        <td class="px-3 py-2 text-right">₱${parseFloat(get('[name^="size_price"]')).toFixed(2)}</td>
                        <td class="px-3 py-2 text-right">${parseFloat(get('[name^="size_discount"]')).toFixed(2)}%</td>
                        <td class="px-3 py-2 text-right">${parseInt(get('[name^="size_stock"]'), 10)}</td>
                        <td class="px-3 py-2 text-right">${get('[name^="size_width"]')} × ${get('[name^="size_height"]')} × ${get('[name^="size_length"]')}</td>
                        <td class="px-3 py-2 text-center">${row.querySelector('[name^="size_dimension_unit"]')?.value || 'cm'}</td>
                        <td class="px-3 py-2 text-center">${vBadge}</td>
                    </tr>`);
                });
                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="7" class="px-3 py-3 text-center text-gray-400 italic">No variants added.</td></tr>';
                }
            });
        }

        /* ═══════════════════════════════════════════════════════
           CATEGORY PANEL  (same as insert page)
        ═══════════════════════════════════════════════════════ */
        const SELF = window.location.pathname + window.location.search;

        function openCatPanel() {
            document.getElementById('cat-panel').classList.remove('translate-x-full');
            document.getElementById('cat-backdrop').classList.remove('hidden');
        }
        function closeCatPanel() {
            document.getElementById('cat-panel').classList.add('translate-x-full');
            document.getElementById('cat-backdrop').classList.add('hidden');
        }
        function showCatError(msg) {
            const el = document.getElementById('cat-error');
            el.textContent = msg;
            el.classList.remove('hidden');
            setTimeout(() => el.classList.add('hidden'), 3000);
        }

        async function catAdd() {
            const input = document.getElementById('cat-new-input');
            const name = input.value.trim();
            if (!name) return showCatError('Please enter a category name.');
            const fd = new FormData();
            fd.append('category_action', 'add');
            fd.append('cat_name', name);
            const res = await fetch(SELF, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) return showCatError(data.msg);

            const sel = document.getElementById('category-select');
            const opt = new Option(data.name, data.name);
            sel.appendChild(opt);
            sel.value = data.name;

            const li = document.createElement('li');
            li.id = 'cat-item-' + data.id;
            li.className = 'flex items-center gap-2 group px-3 py-2 rounded-md border border-gray-200 bg-white hover:border-gray-300 transition';
            li.innerHTML = `
            <span class="flex-1 text-xs text-gray-800 cat-display">${escHtml(data.name)}</span>
            <input type="text" value="${escHtml(data.name)}"
                class="cat-edit-input hidden flex-1 text-xs px-2 py-0.5 border border-gray-400 rounded focus:outline-none bg-white"
                onkeydown="if(event.key==='Enter') catSaveEdit(${data.id}, this)">
            <button type="button" onclick="catStartEdit(${data.id})" class="cat-edit-btn w-6 h-6 rounded flex items-center justify-center text-gray-300 hover:text-gray-900 transition opacity-0 group-hover:opacity-100"><i class="fa-solid fa-pen text-[10px]"></i></button>
            <button type="button" onclick="catSaveEdit(${data.id})" class="cat-save-btn hidden w-6 h-6 rounded flex items-center justify-center text-green-500 hover:text-green-600 transition"><i class="fa-solid fa-check text-[10px]"></i></button>
            <button type="button" onclick="catCancelEdit(${data.id})" class="cat-cancel-btn hidden w-6 h-6 rounded flex items-center justify-center text-gray-400 hover:text-gray-600 transition"><i class="fa-solid fa-xmark text-[10px]"></i></button>
            <button type="button" onclick="catDelete(${data.id})" class="cat-del-btn w-6 h-6 rounded flex items-center justify-center text-gray-300 hover:text-red-500 transition opacity-0 group-hover:opacity-100"><i class="fa-solid fa-trash text-[10px]"></i></button>`;
            document.getElementById('cat-list').appendChild(li);
            input.value = '';
        }

        function catStartEdit(id) {
            const li = document.getElementById('cat-item-' + id);
            li.querySelector('.cat-display').classList.add('hidden');
            li.querySelector('.cat-edit-input').classList.remove('hidden');
            li.querySelector('.cat-edit-btn').classList.add('hidden');
            li.querySelector('.cat-del-btn').classList.add('hidden');
            li.querySelector('.cat-save-btn').classList.remove('hidden');
            li.querySelector('.cat-cancel-btn').classList.remove('hidden');
            li.querySelector('.cat-edit-input').focus();
        }
        function catCancelEdit(id) {
            const li = document.getElementById('cat-item-' + id);
            li.querySelector('.cat-edit-input').value = li.querySelector('.cat-display').textContent;
            li.querySelector('.cat-display').classList.remove('hidden');
            li.querySelector('.cat-edit-input').classList.add('hidden');
            li.querySelector('.cat-edit-btn').classList.remove('hidden');
            li.querySelector('.cat-del-btn').classList.remove('hidden');
            li.querySelector('.cat-save-btn').classList.add('hidden');
            li.querySelector('.cat-cancel-btn').classList.add('hidden');
        }
        async function catSaveEdit(id, inputEl) {
            const li = document.getElementById('cat-item-' + id);
            const inp = inputEl || li.querySelector('.cat-edit-input');
            const name = inp.value.trim();
            if (!name) return;
            const fd = new FormData();
            fd.append('category_action', 'update');
            fd.append('cat_id', id);
            fd.append('cat_name', name);
            const res = await fetch(SELF, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) return showCatError(data.msg || 'Update failed.');
            li.querySelector('.cat-display').textContent = data.name;
            const sel = document.getElementById('category-select');
            Array.from(sel.options).forEach(opt => {
                if (opt.value === li.querySelector('.cat-edit-input').defaultValue) {
                    opt.value = data.name; opt.textContent = data.name;
                }
            });
            catCancelEdit(id);
        }
        async function catDelete(id) {
            if (!confirm('Delete this category? Products using it will not be affected.')) return;
            const fd = new FormData();
            fd.append('category_action', 'delete');
            fd.append('cat_id', id);
            const res = await fetch(SELF, { method: 'POST', body: fd });
            const data = await res.json();
            if (!data.ok) return showCatError(data.msg || 'Delete failed.');
            document.getElementById('cat-item-' + id)?.remove();
            const sel = document.getElementById('category-select');
            Array.from(sel.options).forEach(opt => { if (opt.dataset.catId == id) opt.remove(); });
        }

        function escHtml(str) {
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        /* ═══════════════════════════════════════════════════════
           INIT — seed existing colors from DB
        ═══════════════════════════════════════════════════════ */

        /* ═══════════════════════════════════════════════════════
          SPECIFICATIONS
       ═══════════════════════════════════════════════════════ */
        let specCount = 0;

        // Seed existing specs from DB JSON
        const DB_SPECS = <?= json_encode(
            !empty($product['specifications'])
            ? json_decode($product['specifications'], true)
            : new stdClass(),
            JSON_HEX_TAG
        ) ?>;

        function seedSpecs() {
            if (typeof DB_SPECS === 'object' && DB_SPECS !== null) {
                Object.entries(DB_SPECS).forEach(([k, v]) => addSpec(k, v));
            }
        }

        function addSpec(defaultKey = '', defaultVal = '') {
            const si = specCount++;
            const list = document.getElementById('spec-list');
            document.getElementById('spec-empty').classList.add('hidden');

            const row = document.createElement('div');
            row.id = 'spec-row-' + si;
            row.className = 'flex items-center gap-3';
            row.innerHTML = `
                <input type="text" name="spec_key[]" placeholder="e.g. Material" maxlength="100"
                    value="${escHtml(defaultKey)}"
                    class="w-40 px-3 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition shrink-0">
                <span class="text-gray-300 text-sm">:</span>
                <input type="text" name="spec_value[]" placeholder="e.g. Solid Oak" maxlength="255"
                    value="${escHtml(defaultVal)}"
                    class="flex-1 px-3 h-9 text-xs border border-gray-300 rounded-md bg-white focus:outline-none focus:border-gray-900 focus:ring-2 focus:ring-gray-900/5 transition">
                <button type="button" onclick="removeSpec(${si})"
                    class="w-7 h-7 shrink-0 rounded-md border border-gray-200 bg-white text-gray-400 hover:text-red-600 hover:border-red-200 flex items-center justify-center transition text-xs">
                    <i class="fa-solid fa-xmark"></i>
                </button>`;
            list.appendChild(row);
        }

        function removeSpec(si) {
            document.getElementById('spec-row-' + si)?.remove();
            if (!document.querySelectorAll('[id^="spec-row-"]').length) {
                document.getElementById('spec-empty').classList.remove('hidden');
            }
        }

        /* ═══════════════════════════════════════════════════════
           GALLERY
        ═══════════════════════════════════════════════════════ */
        // Track which existing gallery filenames the user wants to DELETE
        const galleryDeleteSet = new Set();
        const DB_GALLERY = <?= json_encode(
            !empty($product['gallery'])
            ? json_decode($product['gallery'], true)
            : [],
            JSON_HEX_TAG
        ) ?>;
        const galleryDT = new DataTransfer();

        function seedGallery() {
            const container = document.getElementById('gallery-existing');
            if (!DB_GALLERY.length) {
                document.getElementById('gallery-empty').classList.remove('hidden');
                return;
            }
            container.innerHTML = `
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-widest mb-2">Current Photos</p>
                <div class="grid grid-cols-4 gap-3 mb-4" id="gallery-existing-grid"></div>`;
            const grid = document.getElementById('gallery-existing-grid');
            DB_GALLERY.forEach(filename => {
                const card = document.createElement('div');
                card.id = 'gex-' + filename;
                card.className = 'relative group rounded-lg overflow-hidden border border-gray-100 bg-gray-50 aspect-square';
                card.innerHTML = `
                    <img src="${escHtml(UPLOAD_URL + filename)}" class="w-full h-full object-cover">
                    <button type="button" onclick="toggleDeleteGallery('${escHtml(filename)}', this)"
                        class="absolute top-1.5 right-1.5 w-6 h-6 rounded-full bg-black/50 text-white flex items-center justify-center text-[10px]
                               opacity-0 group-hover:opacity-100 transition hover:bg-red-500">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                    <p class="absolute bottom-0 left-0 right-0 bg-black/40 text-white text-[9px] px-2 py-1 truncate">${escHtml(filename)}</p>`;
                grid.appendChild(card);
            });
        }

        function toggleDeleteGallery(filename, btn) {
            const card = document.getElementById('gex-' + filename);
            if (galleryDeleteSet.has(filename)) {
                galleryDeleteSet.delete(filename);
                card.classList.remove('opacity-40', 'ring-2', 'ring-red-400');
                btn.innerHTML = '<i class="fa-solid fa-xmark"></i>';
            } else {
                galleryDeleteSet.add(filename);
                card.classList.add('opacity-40', 'ring-2', 'ring-red-400');
                btn.innerHTML = '<i class="fa-solid fa-undo"></i>';
            }
            // Sync hidden inputs for deletions
            document.querySelectorAll('input[name="gallery_delete[]"]').forEach(el => el.remove());
            galleryDeleteSet.forEach(f => {
                const inp = document.createElement('input');
                inp.type = 'hidden';
                inp.name = 'gallery_delete[]';
                inp.value = f;
                document.getElementById('productForm').appendChild(inp);
            });
        }

        function handleGalleryAdd(input) {
            Array.from(input.files).forEach(file => {
                const exists = Array.from(galleryDT.files).some(f => f.name === file.name && f.size === file.size);
                if (!exists) galleryDT.items.add(file);
            });
            input.files = galleryDT.files;
            renderGalleryGrid();

        }

        function renderGalleryGrid() {
            const grid = document.getElementById('gallery-grid');
            const files = Array.from(galleryDT.files);
            grid.innerHTML = '';
            files.forEach((file, idx) => {
                const reader = new FileReader();
                reader.onload = e => {
                    const card = document.createElement('div');
                    card.className = 'relative group rounded-lg overflow-hidden border border-gray-100 bg-gray-50 aspect-square';
                    card.innerHTML = `
                        <img src="${e.target.result}" class="w-full h-full object-cover">
                        <button type="button" onclick="removeGalleryItem(${idx})"
                            class="absolute top-1.5 right-1.5 w-6 h-6 rounded-full bg-black/50 text-white flex items-center justify-center text-[10px]
                                   opacity-0 group-hover:opacity-100 transition hover:bg-red-500">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                        <p class="absolute bottom-0 left-0 right-0 bg-black/40 text-white text-[9px] px-2 py-1 truncate">${escHtml(file.name)}</p>`;
                    grid.appendChild(card);
                };
                reader.readAsDataURL(file);
            });
        }

        function removeGalleryItem(idx) {
            const newDT = new DataTransfer();
            Array.from(galleryDT.files).forEach((f, i) => { if (i !== idx) newDT.items.add(f); });
            while (galleryDT.items.length) galleryDT.items.remove(0);
            Array.from(newDT.files).forEach(f => galleryDT.items.add(f));
            document.getElementById('gallery-file-input').files = galleryDT.files;
            renderGalleryGrid();
        }

        // I-add ito kahit saan sa JS, isang beses lang
        document.getElementById('productForm').addEventListener('submit', function () {
            document.getElementById('gallery-file-input').files = galleryDT.files;
        });

        /* ═══════════════════════════════════════════════════════
   MANUAL VALIDATION (multi-step safe)
═══════════════════════════════════════════════════════ */
        function validateAllSteps() {
            // Step number → array of required fields inside that panel
            for (let step = 1; step <= 6; step++) {
                const panel = document.getElementById('step-panel-' + step);
                if (!panel) continue;

                const invalidField = panel.querySelector(':invalid');
                if (invalidField) {
                    // Jump to the step that has the problem, THEN validate (so it's visible/focusable)
                    goToStep(step);
                    // Let the panel actually render as visible before focusing
                    requestAnimationFrame(() => {
                        invalidField.reportValidity();
                        invalidField.focus();
                    });
                    return false;
                }
            }
            return true;
        }

        document.getElementById('productForm').addEventListener('submit', function (e) {
            // Buuin muna ang variant rows kung hindi pa napupuntahan ang Step 3
            if (!isSimpleProduct && !document.querySelector('[id^="variant-row-"]')) {
                renderVariantsWrapper();
            }
            if (!validateAllSteps()) {
                e.preventDefault();
            }
        });

        // Only seed the multi-color/size UI when this isn't the simple-product
        // view — avoids creating a stray "Default" color-card #0 that would
        // collide with the simple-fields hidden inputs which already use index 0.
        if (!isSimpleProduct) {
            if (DB_COLORS.length) {
                DB_COLORS.forEach(dbColor => addColor(dbColor));
            } else {
                addColor();
            }
        }
        seedSpecs();
        seedGallery();

        // Product type sa simula (galing sa DB)
        (function () {
            const r = document.querySelector('input[name="nh_product_type"]:checked');
            const type = r ? r.value : 'variants';
            isSizesOnly = type === 'sizes';
            if (isSizesOnly) applySizesOnly();
            syncTypeCards(type);
        })();


    </script>

    <!-- Saving overlay -->
    <div id="nh-saving" class="hidden fixed inset-0 z-[90] bg-gray-900/40 items-center justify-center p-4">
        <div class="bg-white rounded-lg shadow-xl w-full max-w-sm p-6 text-center">
            <i class="fa-solid fa-spinner fa-spin text-2xl text-gray-700"></i>
            <p class="text-sm font-bold text-gray-900 mt-3" id="nh-saving-title">Saving changes…</p>
            <p class="text-xs text-gray-500 mt-1" id="nh-saving-text">Please don't close or refresh this page.</p>
        </div>
    </div>

    <script>
        /* ═══════════════════════════════════════════════════════
           FASTER SAVE: shrink photos in the browser before upload
           Phone photos are often 3–8 MB / 4000px. Uploading them to the server
           and converting them there was what made "Save" so slow.
           Each image is resized to max 1600px and re-encoded (~150–400 KB).
        ═══════════════════════════════════════════════════════ */
        const NH_MAX_DIM = 1600;
        const NH_QUALITY = 0.85;
        const NH_SKIP_UNDER = 350 * 1024; // already small → upload as-is

        async function nhCompressImage(file) {
            if (!file || !file.type.startsWith('image/') || file.type === 'image/gif') return file;
            try {
                const bmp = await createImageBitmap(file);
                const scale = Math.min(1, NH_MAX_DIM / Math.max(bmp.width, bmp.height));
                if (scale === 1 && file.size <= NH_SKIP_UNDER) { bmp.close?.(); return file; }

                const w = Math.round(bmp.width * scale), h = Math.round(bmp.height * scale);
                const canvas = document.createElement('canvas');
                canvas.width = w; canvas.height = h;
                canvas.getContext('2d').drawImage(bmp, 0, 0, w, h);
                bmp.close?.();

                let blob = await new Promise(r => canvas.toBlob(r, 'image/webp', NH_QUALITY));
                let type = 'image/webp', ext = 'webp';
                if (!blob || blob.type !== 'image/webp') { // old browser without WebP encoding
                    blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', NH_QUALITY));
                    type = 'image/jpeg'; ext = 'jpg';
                }
                if (!blob || blob.size >= file.size) return file; // no gain → keep original
                const base = file.name.replace(/\.[^.]+$/, '') || 'image';
                return new File([blob], base + '.' + ext, { type, lastModified: Date.now() });
            } catch (err) {
                return file; // can't decode (e.g. HEIC) → let the server handle it
            }
        }

        async function nhCompressAllFileInputs(form) {
            const inputs = Array.from(form.querySelectorAll('input[type="file"]')).filter(i => !i.disabled && i.files && i.files.length);
            let total = 0, done = 0;
            inputs.forEach(i => total += i.files.length);
            for (const input of inputs) {
                const dt = new DataTransfer();
                for (const f of Array.from(input.files)) {
                    document.getElementById('nh-saving-text').textContent =
                        `Optimizing images… (${++done} of ${total})`;
                    dt.items.add(await nhCompressImage(f));
                }
                input.files = dt.files;
            }
        }

        (function () {
            const form = document.getElementById('productForm');
            let busy = false;
            // Registered last → runs after the gallery + validation submit handlers
            form.addEventListener('submit', async function (e) {
                if (e.defaultPrevented) return;      // validation failed
                e.preventDefault();
                if (busy) return;                     // ignore double clicks
                busy = true;

                const overlay = document.getElementById('nh-saving');
                overlay.classList.remove('hidden'); overlay.classList.add('flex');
                form.querySelectorAll('button[type="submit"]').forEach(b => b.disabled = true);

                await nhCompressAllFileInputs(form);

                document.getElementById('nh-saving-text').textContent = "Uploading… please don't close or refresh this page.";
                HTMLFormElement.prototype.submit.call(form); // native submit (no second submit event)
            });

            // Back/forward cache: make sure the overlay is gone if the user comes back
            window.addEventListener('pageshow', () => {
                busy = false;
                const overlay = document.getElementById('nh-saving');
                overlay.classList.add('hidden'); overlay.classList.remove('flex');
                form.querySelectorAll('button[type="submit"]').forEach(b => b.disabled = false);
            });
        })();
    </script>

</body>

</html>