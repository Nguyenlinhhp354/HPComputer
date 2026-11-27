<?php
// =====================================================
// HP COMPUTER
// FILE: modules/inventory/index.php
// CHUC NANG: TONG QUAN QUAN LY KHO
// =====================================================

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('inventory.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('inventory_escape')) {
    function inventory_escape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('inventory_format_money')) {
    function inventory_format_money($value)
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

// =====================================================
// 2. LAY THONG KE TON KHO
// =====================================================

$sqlStats = "
    SELECT
        COUNT(sp.ma_san_pham) AS tong_san_pham,
        COALESCE(SUM(COALESCE(tk.so_luong, 0)), 0) AS tong_so_luong,
        SUM(
            CASE
                WHEN GREATEST(CAST(COALESCE(tk.so_luong, 0) AS SIGNED) - CAST(COALESCE(tk.so_luong_giu, 0) AS SIGNED), 0) > 0 THEN 1
                ELSE 0
            END
        ) AS san_pham_con_hang,
        SUM(
            CASE
                WHEN GREATEST(CAST(COALESCE(tk.so_luong, 0) AS SIGNED) - CAST(COALESCE(tk.so_luong_giu, 0) AS SIGNED), 0) = 0 THEN 1
                ELSE 0
            END
        ) AS san_pham_het_hang
    FROM san_pham sp
    LEFT JOIN ton_kho tk
        ON tk.ma_san_pham = sp.ma_san_pham
    WHERE sp.trang_thai = 'ACTIVE'
";

$stmtStats = $pdo->prepare($sqlStats);
$stmtStats->execute();
$inventoryStats = $stmtStats->fetch(PDO::FETCH_ASSOC);

$tongSanPham = (int)($inventoryStats['tong_san_pham'] ?? 0);
$tongSoLuong = (int)($inventoryStats['tong_so_luong'] ?? 0);
$sanPhamConHang = (int)($inventoryStats['san_pham_con_hang'] ?? 0);
$sanPhamHetHang = (int)($inventoryStats['san_pham_het_hang'] ?? 0);

// =====================================================
// 3. TIM KIEM VA LOC TON KHO
// =====================================================

$keyword = trim($_GET['keyword'] ?? '');
$stockFilter = $_GET['stock'] ?? 'ALL';

$allowedFilters = ['ALL', 'IN_STOCK', 'LOW_STOCK', 'OUT_OF_STOCK'];
$lowStockThreshold = 3; // Nguong canh bao tam thoi, co the thay doi

if (!in_array($stockFilter, $allowedFilters, true)) {
    $stockFilter = 'ALL';
}

$where = ["sp.trang_thai = 'ACTIVE'"];
$params = [];

if ($keyword !== '') {
    $where[] = "(
        sp.ten_san_pham LIKE :keyword_name
        OR sp.ma_sku LIKE :keyword_sku
    )";

    $params[':keyword_name'] = '%' . $keyword . '%';
    $params[':keyword_sku'] = '%' . $keyword . '%';
}

if ($stockFilter === 'IN_STOCK') {
    $where[] = "GREATEST(CAST(COALESCE(tk.so_luong, 0) AS SIGNED) - CAST(COALESCE(tk.so_luong_giu, 0) AS SIGNED), 0) > 0";
} elseif ($stockFilter === 'LOW_STOCK') {
    $where[] = "GREATEST(CAST(COALESCE(tk.so_luong, 0) AS SIGNED) - CAST(COALESCE(tk.so_luong_giu, 0) AS SIGNED), 0) BETWEEN 1 AND :low_threshold";
    $params[':low_threshold'] = $lowStockThreshold;
} elseif ($stockFilter === 'OUT_OF_STOCK') {
    $where[] = "GREATEST(CAST(COALESCE(tk.so_luong, 0) AS SIGNED) - CAST(COALESCE(tk.so_luong_giu, 0) AS SIGNED), 0) = 0";
}

$whereSql = implode(' AND ', $where);

// =====================================================
// 4. PHAN TRANG
// =====================================================

$perPage = 10;

$page = max(1, (int)($_GET['page'] ?? 1));

$sqlCount = "
    SELECT COUNT(*)
    FROM san_pham sp
    LEFT JOIN ton_kho tk
        ON tk.ma_san_pham = sp.ma_san_pham
    WHERE $whereSql
";

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);

$totalRows = (int)$stmtCount->fetchColumn();

$totalPages = max(1, (int)ceil($totalRows / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

// =====================================================
// 5. LAY DANH SACH SAN PHAM TON KHO
// =====================================================

$sqlProducts = "
    SELECT
        sp.ma_san_pham,
        sp.ma_sku,
        sp.ten_san_pham,
        sp.gia_ban,
        COALESCE(tk.so_luong, 0) AS so_luong_ton,
        COALESCE(tk.so_luong_giu, 0) AS so_luong_giu,
        GREATEST(CAST(COALESCE(tk.so_luong, 0) AS SIGNED) - CAST(COALESCE(tk.so_luong_giu, 0) AS SIGNED), 0) AS so_luong_kha_dung,
        tk.ngay_cap_nhat
    FROM san_pham sp
    LEFT JOIN ton_kho tk
        ON tk.ma_san_pham = sp.ma_san_pham
    WHERE $whereSql
    ORDER BY
        GREATEST(CAST(COALESCE(tk.so_luong, 0) AS SIGNED) - CAST(COALESCE(tk.so_luong_giu, 0) AS SIGNED), 0) ASC,
        sp.ten_san_pham ASC
    LIMIT :limit OFFSET :offset
";

$stmtProducts = $pdo->prepare($sqlProducts);

foreach ($params as $key => $value) {
    $stmtProducts->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
}

$stmtProducts->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtProducts->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmtProducts->execute();

$inventoryProducts = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 6. HAM TAO URL PHAN TRANG
// =====================================================

$queryParams = [
    'keyword' => $keyword,
    'stock' => $stockFilter
];

?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-boxes text-primary"></i>
                Quản lý kho
            </h3>

            <p class="text-muted mb-0">
                Theo dõi số lượng tồn kho sản phẩm HP Computer
            </p>
        </div>

        <div class="d-flex gap-2 flex-wrap">

            <?php if (co_quyen('inventory.import')): ?>
                <a href="<?= BASE_URL ?>/inventory_import_create.php"
                   class="btn btn-success">
                    <i class="bi bi-box-arrow-in-down me-1"></i>
                    Nhập kho
                </a>
            <?php endif; ?>

            <a href="<?= inventory_escape(BASE_URL . '/inventory_imports.php') ?>" class="btn btn-outline-primary">
                <i class="bi bi-list-ul me-1"></i> Phiếu nhập kho
            </a>
            <a href="<?= inventory_escape(BASE_URL . '/inventory_serials.php') ?>" class="btn btn-outline-primary">
                <i class="bi bi-upc-scan me-1"></i> Quản lý serial
            </a>
            <a href="<?= inventory_escape(BASE_URL . '/inventory_history.php') ?>" class="btn btn-outline-secondary">
                <i class="bi bi-clock-history me-1"></i> Lịch sử kho
            </a>
            <a href="<?= inventory_escape(BASE_URL . '/inventory_exports.php') ?>" class="btn btn-outline-primary">
                <i class="bi bi-box-arrow-up me-1"></i> Phiếu xuất kho
            </a>
            <a href="<?= inventory_escape(BASE_URL . '/inventory_stocktakes.php') ?>" class="btn btn-outline-primary">
                <i class="bi bi-clipboard-check me-1"></i> Kiểm kê kho
            </a>
            <?php if (co_quyen('return.view')): ?>
            <a href="<?= inventory_escape(BASE_URL . '/returns.php') ?>" class="btn btn-outline-primary"><i class="bi bi-arrow-left-right me-1"></i> Đổi trả hàng</a>
            <?php endif; ?>
            <?php if (co_quyen('inventory.report.view')): ?>
            <a href="<?= inventory_escape(BASE_URL . '/inventory_reports.php') ?>" class="btn btn-outline-primary">
                <i class="bi bi-bar-chart me-1"></i> Báo cáo kho
            </a>
            <?php endif; ?>
            <?php if (co_quyen('inventory.liquidation.create') || co_quyen('inventory.liquidation.approve')): ?>
            <a href="<?= inventory_escape(BASE_URL . '/inventory_liquidations.php') ?>" class="btn btn-outline-danger">
                <i class="bi bi-clipboard-x me-1"></i> Thanh lý hàng hóa
            </a>
            <?php endif; ?>

        </div>

    </div>

    <!-- THONG KE -->
    <div class="row g-3 mb-4">

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Tổng sản phẩm</p>
                            <h3 class="fw-bold mb-0">
                                <?= number_format($tongSanPham) ?>
                            </h3>
                        </div>
                        <div class="rounded-circle bg-primary bg-opacity-10 p-3">
                            <i class="bi bi-box-seam text-primary fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Tổng hàng tồn</p>
                            <h3 class="fw-bold mb-0">
                                <?= number_format($tongSoLuong) ?>
                            </h3>
                        </div>
                        <div class="rounded-circle bg-info bg-opacity-10 p-3">
                            <i class="bi bi-boxes text-info fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Sản phẩm còn khả dụng</p>
                            <h3 class="fw-bold text-success mb-0">
                                <?= number_format($sanPhamConHang) ?>
                            </h3>
                        </div>
                        <div class="rounded-circle bg-success bg-opacity-10 p-3">
                            <i class="bi bi-check-circle text-success fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Sản phẩm hết khả dụng</p>
                            <h3 class="fw-bold text-danger mb-0">
                                <?= number_format($sanPhamHetHang) ?>
                            </h3>
                        </div>
                        <div class="rounded-circle bg-danger bg-opacity-10 p-3">
                            <i class="bi bi-exclamation-circle text-danger fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- DANH SACH TON KHO -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">

                <h5 class="fw-bold mb-0">
                    <i class="bi bi-list-ul me-2"></i>
                    Danh sách tồn kho
                </h5>

                <span class="text-muted small">
                    Tổng <?= number_format($totalRows) ?> sản phẩm
                </span>

            </div>

        </div>

        <div class="card-body">

            <!-- TIM KIEM -->
            <form method="GET" action="<?= inventory_escape(BASE_URL . '/inventory.php') ?>"
                  class="row g-2 mb-4">

                <div class="col-12 col-md-6">
                    <input
                        type="text"
                        name="keyword"
                        class="form-control"
                        placeholder="Nhập tên sản phẩm hoặc mã SKU..."
                        value="<?= inventory_escape($keyword) ?>"
                    >
                </div>

                <div class="col-12 col-md-3">
                    <select name="stock" class="form-select">
                        <option value="ALL" <?= $stockFilter === 'ALL' ? 'selected' : '' ?>>
                            Tất cả tình trạng
                        </option>

                        <option value="IN_STOCK" <?= $stockFilter === 'IN_STOCK' ? 'selected' : '' ?>>
                            Còn hàng
                        </option>

                        <option value="LOW_STOCK" <?= $stockFilter === 'LOW_STOCK' ? 'selected' : '' ?>>
                            Sắp hết hàng (1–<?= $lowStockThreshold ?>)
                        </option>
                        <option value="OUT_OF_STOCK" <?= $stockFilter === 'OUT_OF_STOCK' ? 'selected' : '' ?>>
                            Hết hàng
                        </option>
                    </select>
                </div>

                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-fill">
                        <i class="bi bi-search me-1"></i>
                        Tìm kiếm
                    </button>

                    <a href="<?= inventory_escape(BASE_URL . '/inventory.php') ?>"
                       class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>

            </form>

            <!-- BANG SAN PHAM -->
            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th style="width: 60px;">STT</th>
                            <th>Mã SKU</th>
                            <th>Tên sản phẩm</th>
                            <th class="text-end">Giá bán</th>
                            <th class="text-center">Tồn thực tế</th>
                            <th class="text-center">Đang giữ</th>
                            <th class="text-center">Khả dụng</th>
                            <th class="text-center">Tình trạng</th>
                            <th>Ngày cập nhật</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($inventoryProducts)): ?>

                            <tr>
                                <td colspan="9" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                    Không tìm thấy sản phẩm phù hợp
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($inventoryProducts as $index => $product): ?>

                                <?php
                                $stockQuantity = (int)$product['so_luong_ton'];
                                $heldQuantity = (int)$product['so_luong_giu'];
                                $availableQuantity = (int)$product['so_luong_kha_dung'];
                                ?>

                                <tr>

                                    <td>
                                        <?= $offset + $index + 1 ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-light text-dark border">
                                            <?= inventory_escape($product['ma_sku']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div class="fw-semibold">
                                            <?= inventory_escape($product['ten_san_pham']) ?>
                                        </div>

                                        <small class="text-muted">
                                            ID: <?= (int)$product['ma_san_pham'] ?>
                                        </small>
                                    </td>

                                    <td class="text-end">
                                        <?= inventory_format_money($product['gia_ban']) ?>
                                    </td>

                                    <td class="text-center">
                                        <span class="fw-bold <?= $stockQuantity > 0 ? 'text-success' : 'text-danger' ?>">
                                            <?= number_format($stockQuantity) ?>
                                        </span>
                                    </td>

                                    <td class="text-center"><?= number_format($heldQuantity) ?></td>
                                    <td class="text-center fw-bold"><?= number_format($availableQuantity) ?></td>
                                    <td class="text-center">
                                        <?php if ($heldQuantity > $stockQuantity): ?>
                                            <span class="badge bg-danger">Sai lệch tồn</span>
                                        <?php elseif ($availableQuantity > 0 && $availableQuantity <= $lowStockThreshold): ?>
                                            <span class="badge bg-warning text-dark">Sắp hết hàng</span>
                                        <?php elseif ($availableQuantity > 0): ?>

                                            <span class="badge bg-success">
                                                Còn hàng
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-danger">
                                                <?= $stockQuantity > 0 ? 'Hết khả dụng' : 'Hết hàng' ?>
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>
                                        <?php if (!empty($product['ngay_cap_nhat'])): ?>
                                            <?= date('d/m/Y H:i', strtotime($product['ngay_cap_nhat'])) ?>
                                        <?php else: ?>
                                            <span class="text-muted">Chưa cập nhật</span>
                                        <?php endif; ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- PHAN TRANG -->
            <?php if ($totalPages > 1): ?>

                <nav class="mt-3">

                    <ul class="pagination justify-content-end mb-0">

                        <?php
                        $previousPage = max(1, $page - 1);
                        $nextPage = min($totalPages, $page + 1);
                        ?>

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="?<?= http_build_query(array_merge($queryParams, ['page' => $previousPage])) ?>">
                                Trước
                            </a>
                        </li>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link"
                                   href="?<?= http_build_query(array_merge($queryParams, ['page' => $i])) ?>">
                                    <?= $i ?>
                                </a>
                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="?<?= http_build_query(array_merge($queryParams, ['page' => $nextPage])) ?>">
                                Sau
                            </a>
                        </li>

                    </ul>

                </nav>

            <?php endif; ?>

        </div>

    </div>

</div>
