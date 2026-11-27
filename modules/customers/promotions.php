<?php
// =====================================================
// HP COMPUTER - CUSTOMER PROMOTIONS
// FILE: modules/customers/promotions.php
// CHUC NANG: TIM KIEM, LOC, SAP XEP VA PHAN TRANG KHUYEN MAI
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('customer_promotion_escape')) {
    function customer_promotion_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('customer_promotion_format_money')) {
    function customer_promotion_format_money($amount): string
    {
        return number_format((float)$amount, 0, ',', '.') . 'đ';
    }
}

// =====================================================
// 2. TINH GIA SAU KHI GIAM
// =====================================================

if (!function_exists('customer_promotion_calculate_price')) {
    function customer_promotion_calculate_price(
        float $originalPrice,
        string $discountType,
        float $discountValue,
        ?float $discountMaximum
    ): array {
        $discountAmount = 0;

        if ($discountType === 'PERCENT') {
            $discountAmount = $originalPrice * $discountValue / 100;

            if (
                $discountMaximum !== null &&
                $discountMaximum > 0
            ) {
                $discountAmount = min(
                    $discountAmount,
                    $discountMaximum
                );
            }
        } elseif ($discountType === 'FIXED_AMOUNT') {
            $discountAmount = $discountValue;
        }

        $discountAmount = min(
            max(0, $discountAmount),
            $originalPrice
        );

        $finalPrice = max(
            0,
            $originalPrice - $discountAmount
        );

        return [
            'original_price' => $originalPrice,
            'discount_amount' => $discountAmount,
            'final_price' => $finalPrice
        ];
    }
}

// =====================================================
// 3. NHAN THAM SO TIM KIEM, LOC, SAP XEP
// =====================================================

$keyword = trim($_GET['q'] ?? '');
$discountFilter = trim($_GET['discount_type'] ?? '');
$sort = trim($_GET['sort'] ?? 'ending_soon');

$allowedDiscountTypes = [
    '',
    'PERCENT',
    'FIXED_AMOUNT'
];

$allowedSorts = [
    'ending_soon',
    'ending_late',
    'discount_high',
    'discount_low'
];

if (!in_array($discountFilter, $allowedDiscountTypes, true)) {
    $discountFilter = '';
}

if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'ending_soon';
}

// =====================================================
// 4. LAY DANH SACH CHUONG TRINH KHUYEN MAI
// =====================================================

$promotions = [];
$pageError = '';

try {
    $sql = "
        SELECT
            ctkm.ma_chuong_trinh,
            ctkm.ten_chuong_trinh,
            ctkm.mo_ta,
            ctkm.loai_giam_gia,
            ctkm.gia_tri_giam,
            ctkm.gia_tri_giam_toi_da,
            ctkm.ngay_bat_dau,
            ctkm.ngay_ket_thuc,

            spkm.loai_giam_gia AS loai_giam_gia_san_pham,
            spkm.gia_tri_giam AS gia_tri_giam_san_pham,
            spkm.gia_tri_giam_toi_da AS gia_tri_giam_toi_da_san_pham,

            sp.ma_san_pham,
            sp.ma_sku,
            sp.ten_san_pham,
            sp.mo_ta AS mo_ta_san_pham,
            sp.gia_ban

        FROM chuong_trinh_khuyen_mai ctkm

        INNER JOIN san_pham_khuyen_mai spkm
            ON ctkm.ma_chuong_trinh = spkm.ma_chuong_trinh

        INNER JOIN san_pham sp
            ON spkm.ma_san_pham = sp.ma_san_pham

        WHERE
            ctkm.trang_thai = 'ACTIVE'
            AND ctkm.ngay_bat_dau <= NOW()
            AND ctkm.ngay_ket_thuc >= NOW()
            AND sp.trang_thai = 'ACTIVE'

        ORDER BY
            ctkm.ngay_ket_thuc ASC,
            ctkm.ma_chuong_trinh DESC,
            sp.ten_san_pham ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $promotionId = (int)$row['ma_chuong_trinh'];

        // XAC DINH MUC GIAM AP DUNG
        $discountType = !empty($row['loai_giam_gia_san_pham'])
            ? $row['loai_giam_gia_san_pham']
            : $row['loai_giam_gia'];

        $discountValue = $row['gia_tri_giam_san_pham'] !== null
            ? (float)$row['gia_tri_giam_san_pham']
            : (float)$row['gia_tri_giam'];

        $discountMaximum = $row['gia_tri_giam_toi_da_san_pham'] !== null
            ? (float)$row['gia_tri_giam_toi_da_san_pham']
            : (
                $row['gia_tri_giam_toi_da'] !== null
                    ? (float)$row['gia_tri_giam_toi_da']
                    : null
            );

        // KHOI TAO CHUONG TRINH
        if (!isset($promotions[$promotionId])) {
            $promotions[$promotionId] = [
                'ma_chuong_trinh' => $promotionId,
                'ten_chuong_trinh' => $row['ten_chuong_trinh'],
                'mo_ta' => $row['mo_ta'],
                'loai_giam_gia' => $row['loai_giam_gia'],
                'gia_tri_giam' => (float)$row['gia_tri_giam'],
                'ngay_bat_dau' => $row['ngay_bat_dau'],
                'ngay_ket_thuc' => $row['ngay_ket_thuc'],
                'max_discount_amount' => 0,
                'products' => []
            ];
        }

        // TINH GIA SAN PHAM
        $originalPrice = (float)$row['gia_ban'];

        $priceInfo = customer_promotion_calculate_price(
            $originalPrice,
            $discountType,
            $discountValue,
            $discountMaximum
        );

        $discountPercent = $originalPrice > 0
            ? (
                $priceInfo['discount_amount'] /
                $originalPrice * 100
            )
            : 0;

        $promotions[$promotionId]['products'][] = [
            'ma_san_pham' => (int)$row['ma_san_pham'],
            'ma_sku' => $row['ma_sku'],
            'ten_san_pham' => $row['ten_san_pham'],
            'mo_ta' => $row['mo_ta_san_pham'],
            'gia_goc' => $priceInfo['original_price'],
            'tien_giam' => $priceInfo['discount_amount'],
            'gia_sau_giam' => $priceInfo['final_price'],
            'phan_tram_giam' => $discountPercent,
            'loai_giam_gia' => $discountType
        ];

        $promotions[$promotionId]['max_discount_amount'] = max(
            $promotions[$promotionId]['max_discount_amount'],
            $priceInfo['discount_amount']
        );
    }

} catch (PDOException $e) {
    error_log('Customer promotions error: ' . $e->getMessage());

    $pageError = 'Không thể tải danh sách khuyến mãi. Vui lòng thử lại sau.';
}

// =====================================================
// 5. LOC CHUONG TRINH
// =====================================================

$filteredPromotions = [];

foreach ($promotions as $promotion) {

    // TIM KIEM THEO TEN
    if (
        $keyword !== '' &&
        stripos($promotion['ten_chuong_trinh'], $keyword) === false
    ) {
        continue;
    }

    // LOC THEO LOAI GIAM GIA
    if ($discountFilter !== '') {
        $hasMatchingProduct = false;

        foreach ($promotion['products'] as $product) {
            if ($product['loai_giam_gia'] === $discountFilter) {
                $hasMatchingProduct = true;
                break;
            }
        }

        if (!$hasMatchingProduct) {
            continue;
        }

        $promotion['products'] = array_values(
            array_filter(
                $promotion['products'],
                function ($product) use ($discountFilter) {
                    return $product['loai_giam_gia'] === $discountFilter;
                }
            )
        );
    }

    $filteredPromotions[] = $promotion;
}

// =====================================================
// 6. SAP XEP CHUONG TRINH
// =====================================================

usort(
    $filteredPromotions,
    function ($a, $b) use ($sort) {

        switch ($sort) {

            case 'ending_late':
                return strtotime($b['ngay_ket_thuc'])
                    <=> strtotime($a['ngay_ket_thuc']);

            case 'discount_high':
                return $b['max_discount_amount']
                    <=> $a['max_discount_amount'];

            case 'discount_low':
                return $a['max_discount_amount']
                    <=> $b['max_discount_amount'];

            case 'ending_soon':
            default:
                return strtotime($a['ngay_ket_thuc'])
                    <=> strtotime($b['ngay_ket_thuc']);
        }
    }
);

// =====================================================
// 7. THONG KE SAU KHI LOC
// =====================================================

$totalPromotions = count($filteredPromotions);
$totalProducts = 0;

foreach ($filteredPromotions as $promotion) {
    $totalProducts += count($promotion['products']);
}

// =====================================================
// 8. PHAN TRANG
// =====================================================

$itemsPerPage = 8;

// Nhan so trang tu URL
$currentPage = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

if ($currentPage === false || $currentPage === null) {
    $currentPage = 1;
}

$currentPage = max(1, (int)$currentPage);

// Tinh tong so trang
$totalPages = (int)ceil(
    $totalPromotions / $itemsPerPage
);

// Dam bao trang hien tai hop le
if ($totalPages > 0 && $currentPage > $totalPages) {
    $currentPage = $totalPages;
}

// Tinh vi tri bat dau
$offset = ($currentPage - 1) * $itemsPerPage;

// Lay du lieu cua trang hien tai
$paginatedPromotions = array_slice(
    $filteredPromotions,
    $offset,
    $itemsPerPage
);

// Khoang hien thi
$displayStart = $totalPromotions > 0
    ? $offset + 1
    : 0;

$displayEnd = min(
    $offset + $itemsPerPage,
    $totalPromotions
);

// Giu cac bo loc khi chuyen trang
$paginationParams = [
    'q' => $keyword,
    'discount_type' => $discountFilter,
    'sort' => $sort
];

// Loai bo tham so rong
$paginationParams = array_filter(
    $paginationParams,
    function ($value) {
        return $value !== '';
    }
);

// Tao URL phan trang
if (!function_exists('customer_promotion_page_url')) {
    function customer_promotion_page_url(
        int $page,
        array $params
    ): string {
        $params['page'] = $page;

        return rtrim(BASE_URL, '/') .
            '/modules/customers/promotions.php?' .
            http_build_query($params);
    }
}

// So trang dau va cuoi duoc hien thi
$paginationStart = max(1, $currentPage - 2);

$paginationEnd = min(
    $totalPages,
    $currentPage + 2
);

$pageTitle = 'Khuyến mãi - HP COMPUTER';

// =====================================================
// 9. GIAO DIEN KHACH HANG
// =====================================================

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<style>
.customer-promotion-page {
    background: #f5f7fb;
    min-height: 65vh;
    padding: 35px 0 55px;
}

.promotion-banner {
    background: linear-gradient(135deg, #0d47a1, #1976d2);
    color: #fff;
    border-radius: 16px;
    padding: 35px;
    margin-bottom: 30px;
}

.promotion-banner h1 {
    font-size: 30px;
    font-weight: 800;
    margin-bottom: 12px;
}

.promotion-banner p {
    margin-bottom: 0;
    opacity: .9;
}

.promotion-stat {
    background: #fff;
    border-radius: 12px;
    padding: 18px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
    height: 100%;
}

.promotion-stat .stat-number {
    font-size: 25px;
    font-weight: 800;
    color: #0d6efd;
}

.promotion-filter {
    background: #fff;
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 28px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.promotion-filter label {
    font-weight: 600;
    font-size: 14px;
    margin-bottom: 7px;
}

.promotion-section {
    background: #fff;
    border-radius: 14px;
    padding: 24px;
    margin-bottom: 28px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.promotion-section-title {
    font-size: 21px;
    font-weight: 750;
    color: #212529;
}

.promotion-time {
    color: #6c757d;
    font-size: 13px;
}

.promotion-product {
    height: 100%;
    border: 1px solid #e9ecef;
    border-radius: 12px;
    overflow: hidden;
    transition: .2s;
    background: #fff;
}

.promotion-product:hover {
    transform: translateY(-4px);
    box-shadow: 0 8px 22px rgba(0,0,0,.08);
}

.promotion-product-icon {
    height: 145px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f3f6fb;
    color: #0d6efd;
    font-size: 65px;
    position: relative;
}

.promotion-discount {
    position: absolute;
    top: 12px;
    right: 12px;
    background: #dc3545;
    color: #fff;
    padding: 6px 10px;
    border-radius: 6px;
    font-weight: 700;
    font-size: 13px;
}

.promotion-product-body {
    padding: 16px;
}

.promotion-product-name {
    min-height: 45px;
    font-size: 15px;
    font-weight: 700;
    color: #212529;
}

.promotion-sku {
    color: #8a8f98;
    font-size: 12px;
    margin-bottom: 10px;
}

.promotion-original-price {
    color: #8a8f98;
    text-decoration: line-through;
    font-size: 13px;
}

.promotion-final-price {
    color: #dc3545;
    font-size: 20px;
    font-weight: 800;
}

.promotion-saving {
    color: #198754;
    font-size: 12px;
    margin-bottom: 12px;
}

.promotion-empty {
    text-align: center;
    padding: 65px 20px;
    color: #6c757d;
}

.promotion-empty i {
    font-size: 65px;
    color: #adb5bd;
}

/* PHAN TRANG */
.promotion-pagination {
    background: #fff;
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 28px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.promotion-pagination .page-link {
    color: #0d6efd;
    border-radius: 7px;
    margin: 0 3px;
    min-width: 38px;
    text-align: center;
    font-weight: 600;
}

.promotion-pagination .page-item.active .page-link {
    background: #0d6efd;
    border-color: #0d6efd;
    color: #fff;
}

.promotion-pagination .page-item.disabled .page-link {
    color: #adb5bd;
    background: #f8f9fa;
}

.promotion-pagination-info {
    color: #6c757d;
    font-size: 14px;
}

@media (max-width: 576px) {
    .promotion-banner {
        padding: 25px 20px;
    }

    .promotion-banner h1 {
        font-size: 24px;
    }

    .promotion-section {
        padding: 16px;
    }

    .promotion-filter {
        padding: 16px;
    }

    .promotion-pagination {
        padding: 16px 10px;
    }

    .promotion-pagination .page-link {
        min-width: 32px;
        padding: 7px 9px;
        margin: 0 1px;
    }
}
</style>

<main class="customer-promotion-page">

    <div class="container">

        <!-- BANNER -->
        <section class="promotion-banner">

            <div class="row align-items-center">

                <div class="col-lg-8">

                    <h1>
                        <i class="bi bi-tags-fill me-2"></i>
                        Ưu đãi đặc biệt tại HP COMPUTER
                    </h1>

                    <p>
                        Khám phá các chương trình khuyến mãi
                        và sở hữu sản phẩm công nghệ với mức giá tốt nhất.
                    </p>

                </div>

                <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">

                    <i class="bi bi-gift-fill"
                       style="font-size: 85px; opacity: .85;"></i>

                </div>

            </div>

        </section>

        <!-- BO LOC -->
        <section class="promotion-filter">

            <form method="GET"
                  action="<?= rtrim(BASE_URL, '/') ?>/modules/customers/promotions.php">

                <div class="row g-3 align-items-end">

                    <div class="col-12 col-lg-4">

                        <label for="promotionSearch">
                            Tìm kiếm chương trình
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="promotionSearch"
                            name="q"
                            value="<?= customer_promotion_escape($keyword) ?>"
                            placeholder="Nhập tên chương trình..."
                        >

                    </div>

                    <div class="col-12 col-md-6 col-lg-3">

                        <label for="discountType">
                            Loại khuyến mãi
                        </label>

                        <select
                            class="form-select"
                            id="discountType"
                            name="discount_type">

                            <option value=""
                                <?= $discountFilter === '' ? 'selected' : '' ?>>
                                Tất cả loại giảm
                            </option>

                            <option value="PERCENT"
                                <?= $discountFilter === 'PERCENT' ? 'selected' : '' ?>>
                                Giảm theo phần trăm
                            </option>

                            <option value="FIXED_AMOUNT"
                                <?= $discountFilter === 'FIXED_AMOUNT' ? 'selected' : '' ?>>
                                Giảm tiền cố định
                            </option>

                        </select>

                    </div>

                    <div class="col-12 col-md-6 col-lg-3">

                        <label for="promotionSort">
                            Sắp xếp
                        </label>

                        <select
                            class="form-select"
                            id="promotionSort"
                            name="sort">

                            <option value="ending_soon"
                                <?= $sort === 'ending_soon' ? 'selected' : '' ?>>
                                Sắp kết thúc trước
                            </option>

                            <option value="ending_late"
                                <?= $sort === 'ending_late' ? 'selected' : '' ?>>
                                Kết thúc sau
                            </option>

                            <option value="discount_high"
                                <?= $sort === 'discount_high' ? 'selected' : '' ?>>
                                Mức giảm cao nhất
                            </option>

                            <option value="discount_low"
                                <?= $sort === 'discount_low' ? 'selected' : '' ?>>
                                Mức giảm thấp nhất
                            </option>

                        </select>

                    </div>

                    <div class="col-12 col-lg-2 d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary flex-grow-1">

                            <i class="bi bi-search me-1"></i>
                            Lọc

                        </button>

                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/promotions.php"
                           class="btn btn-outline-secondary"
                           title="Xóa bộ lọc">

                            <i class="bi bi-arrow-counterclockwise"></i>

                        </a>

                    </div>

                </div>

            </form>

        </section>

        <!-- THONG KE -->
        <div class="row g-3 mb-4">

            <div class="col-md-6">

                <div class="promotion-stat">

                    <div class="text-muted small">
                        Chương trình tìm thấy
                    </div>

                    <div class="stat-number">
                        <?= $totalPromotions ?>
                    </div>

                    <div class="small text-muted">
                        Chương trình khuyến mãi
                    </div>

                </div>

            </div>

            <div class="col-md-6">

                <div class="promotion-stat">

                    <div class="text-muted small">
                        Sản phẩm được ưu đãi
                    </div>

                    <div class="stat-number">
                        <?= $totalProducts ?>
                    </div>

                    <div class="small text-muted">
                        Sản phẩm phù hợp với bộ lọc
                    </div>

                </div>

            </div>

        </div>

        <!-- THONG TIN PHAN TRANG -->
        <?php if ($totalPromotions > 0): ?>

            <div class="d-flex justify-content-between
                        align-items-center flex-wrap gap-2 mb-3">

                <div class="promotion-pagination-info">

                    Đang hiển thị
                    <strong><?= $displayStart ?></strong>
                    -
                    <strong><?= $displayEnd ?></strong>
                    trong tổng số
                    <strong><?= $totalPromotions ?></strong>
                    chương trình

                </div>

                <div class="promotion-pagination-info">

                    Trang
                    <strong><?= $currentPage ?></strong>
                    /
                    <strong><?= $totalPages ?></strong>

                </div>

            </div>

        <?php endif; ?>

        <!-- DANH SACH KHUYEN MAI -->
        <?php if ($pageError !== ''): ?>

            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle me-2"></i>
                <?= customer_promotion_escape($pageError) ?>
            </div>

        <?php elseif (empty($filteredPromotions)): ?>

            <section class="promotion-section promotion-empty">

                <i class="bi bi-search"></i>

                <h4 class="mt-3">
                    Không tìm thấy chương trình khuyến mãi
                </h4>

                <p>
                    Không có chương trình phù hợp với điều kiện tìm kiếm hiện tại.
                </p>

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/promotions.php"
                   class="btn btn-primary mt-2">

                    <i class="bi bi-arrow-counterclockwise me-1"></i>
                    Xóa bộ lọc

                </a>

            </section>

        <?php else: ?>

            <?php foreach ($paginatedPromotions as $promotion): ?>

                <section class="promotion-section">

                    <!-- THONG TIN CHUONG TRINH -->
                    <div class="d-flex flex-wrap justify-content-between
                                align-items-start gap-3 mb-4">

                        <div>

                            <h2 class="promotion-section-title mb-2">

                                <i class="bi bi-fire text-danger me-2"></i>

                                <?= customer_promotion_escape(
                                    $promotion['ten_chuong_trinh']
                                ) ?>

                            </h2>

                            <?php if (!empty($promotion['mo_ta'])): ?>

                                <p class="text-muted mb-2">
                                    <?= nl2br(customer_promotion_escape(
                                        $promotion['mo_ta']
                                    )) ?>
                                </p>

                            <?php endif; ?>

                            <div class="promotion-time">

                                <i class="bi bi-calendar-event me-1"></i>

                                Áp dụng từ
                                <?= date(
                                    'd/m/Y',
                                    strtotime($promotion['ngay_bat_dau'])
                                ) ?>

                                đến

                                <?= date(
                                    'd/m/Y',
                                    strtotime($promotion['ngay_ket_thuc'])
                                ) ?>

                            </div>

                        </div>

                        <div class="text-end">

                            <?php if ($promotion['loai_giam_gia'] === 'PERCENT'): ?>

                                <span class="badge bg-danger fs-6 px-3 py-2">

                                    Giảm
                                    <?= rtrim(
                                        rtrim(
                                            number_format(
                                                $promotion['gia_tri_giam'],
                                                2,
                                                '.',
                                                ''
                                            ),
                                            '0'
                                        ),
                                        '.'
                                    ) ?>%

                                </span>

                            <?php else: ?>

                                <span class="badge bg-danger fs-6 px-3 py-2">

                                    Giảm
                                    <?= customer_promotion_format_money(
                                        $promotion['gia_tri_giam']
                                    ) ?>

                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                    <!-- SAN PHAM KHUYEN MAI -->
                    <div class="row g-3">

                        <?php foreach ($promotion['products'] as $product): ?>

                            <div class="col-12 col-sm-6 col-lg-4 col-xl-3">

                                <div class="promotion-product">

                                    <div class="promotion-product-icon">

                                        <i class="bi bi-pc-display"></i>

                                        <span class="promotion-discount">

                                            -<?= round(
                                                $product['phan_tram_giam']
                                            ) ?>%

                                        </span>

                                    </div>

                                    <div class="promotion-product-body">

                                        <div class="promotion-sku">

                                            SKU:
                                            <?= customer_promotion_escape(
                                                $product['ma_sku']
                                            ) ?>

                                        </div>

                                        <div class="promotion-product-name">

                                            <?= customer_promotion_escape(
                                                $product['ten_san_pham']
                                            ) ?>

                                        </div>

                                        <div class="mt-3">

                                            <div class="promotion-original-price">

                                                <?= customer_promotion_format_money(
                                                    $product['gia_goc']
                                                ) ?>

                                            </div>

                                            <div class="promotion-final-price">

                                                <?= customer_promotion_format_money(
                                                    $product['gia_sau_giam']
                                                ) ?>

                                            </div>

                                            <div class="promotion-saving">

                                                <i class="bi bi-check-circle-fill me-1"></i>

                                                Tiết kiệm
                                                <?= customer_promotion_format_money(
                                                    $product['tien_giam']
                                                ) ?>

                                            </div>

                                        </div>

                                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/product_detail.php?ma_san_pham=<?= (int)$product['ma_san_pham'] ?>"
                                           class="btn btn-outline-primary w-100">

                                            <i class="bi bi-eye me-1"></i>
                                            Xem sản phẩm

                                        </a>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </section>

            <?php endforeach; ?>

            <!-- DIEU HUONG PHAN TRANG -->
            <?php if ($totalPages > 1): ?>

                <div class="promotion-pagination">

                    <nav aria-label="Phân trang khuyến mãi">

                        <ul class="pagination justify-content-center
                                   flex-wrap mb-0">

                            <!-- TRANG DAU -->
                            <li class="page-item
                                <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= customer_promotion_escape(
                                       customer_promotion_page_url(
                                           1,
                                           $paginationParams
                                       )
                                   ) ?>"
                                   aria-label="Trang đầu">

                                    <i class="bi bi-chevron-double-left"></i>

                                </a>

                            </li>

                            <!-- TRANG TRUOC -->
                            <li class="page-item
                                <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= customer_promotion_escape(
                                       customer_promotion_page_url(
                                           max(1, $currentPage - 1),
                                           $paginationParams
                                       )
                                   ) ?>"
                                   aria-label="Trang trước">

                                    <i class="bi bi-chevron-left"></i>

                                </a>

                            </li>

                            <!-- CAC SO TRANG -->
                            <?php for (
                                $pageNumber = $paginationStart;
                                $pageNumber <= $paginationEnd;
                                $pageNumber++
                            ): ?>

                                <li class="page-item
                                    <?= $pageNumber === $currentPage ? 'active' : '' ?>">

                                    <a class="page-link"
                                       href="<?= customer_promotion_escape(
                                           customer_promotion_page_url(
                                               $pageNumber,
                                               $paginationParams
                                           )
                                       ) ?>">

                                        <?= $pageNumber ?>

                                    </a>

                                </li>

                            <?php endfor; ?>

                            <!-- TRANG SAU -->
                            <li class="page-item
                                <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= customer_promotion_escape(
                                       customer_promotion_page_url(
                                           min($totalPages, $currentPage + 1),
                                           $paginationParams
                                       )
                                   ) ?>"
                                   aria-label="Trang sau">

                                    <i class="bi bi-chevron-right"></i>

                                </a>

                            </li>

                            <!-- TRANG CUOI -->
                            <li class="page-item
                                <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= customer_promotion_escape(
                                       customer_promotion_page_url(
                                           $totalPages,
                                           $paginationParams
                                       )
                                   ) ?>"
                                   aria-label="Trang cuối">

                                    <i class="bi bi-chevron-double-right"></i>

                                </a>

                            </li>

                        </ul>

                    </nav>

                </div>

            <?php endif; ?>

        <?php endif; ?>

    </div>

</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
