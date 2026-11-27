<?php
// =====================================================
// HP COMPUTER
// FILE: modules/inventory/serials/index.php
// CHUC NANG: DANH SACH SERIAL SAN PHAM
// =====================================================

require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../config/app.php';
require_once __DIR__ . '/../../../includes/permission_check.php';

yeu_cau_quyen('inventory.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('serial_index_escape')) {
    function serial_index_escape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('serial_index_status_label')) {
    function serial_index_status_label($status)
    {
        $labels = [
            'IN_STOCK' => 'Trong kho',
            'RESERVED' => 'Đã giữ hàng',
            'SOLD' => 'Đã bán',
            'WARRANTY' => 'Đang bảo hành',
            'RETURNED' => 'Đã trả hàng',
            'DAMAGED' => 'Hư hỏng',
            'EXPORTED' => 'Đã xuất nội bộ / khác',
            'MISSING' => 'Thiếu khi kiểm kê',
            'LIQUIDATED' => 'Đã thanh lý',
        ];

        return $labels[$status] ?? $status;
    }
}

if (!function_exists('serial_index_status_class')) {
    function serial_index_status_class($status)
    {
        $classes = [
            'IN_STOCK' => 'success',
            'RESERVED' => 'info',
            'SOLD' => 'primary',
            'WARRANTY' => 'warning',
            'RETURNED' => 'secondary',
            'DAMAGED' => 'danger',
            'EXPORTED' => 'secondary',
            'MISSING' => 'danger',
            'LIQUIDATED' => 'secondary',
        ];

        return $classes[$status] ?? 'secondary';
    }
}

// =====================================================
// 2. LAY DIEU KIEN TIM KIEM
// =====================================================

$keyword = trim($_GET['keyword'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowedStatuses = [
    'IN_STOCK',
    'RESERVED',
    'SOLD',
    'WARRANTY',
    'RETURNED',
    'DAMAGED',
    'EXPORTED',
    'MISSING',
    'LIQUIDATED'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

$error = '';

// =====================================================
// 3. THONG KE SERIAL
// =====================================================

$stats = [
    'total' => 0,
    'IN_STOCK' => 0,
    'RESERVED' => 0,
    'SOLD' => 0,
    'WARRANTY' => 0,
    'RETURNED' => 0,
    'DAMAGED' => 0,
    'EXPORTED' => 0,
    'MISSING' => 0,
    'LIQUIDATED' => 0
];

try {
    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN trang_thai = 'IN_STOCK' THEN 1 ELSE 0 END) AS in_stock,
            SUM(CASE WHEN trang_thai = 'RESERVED' THEN 1 ELSE 0 END) AS reserved_count,
            SUM(CASE WHEN trang_thai = 'SOLD' THEN 1 ELSE 0 END) AS sold_count,
            SUM(CASE WHEN trang_thai = 'WARRANTY' THEN 1 ELSE 0 END) AS warranty_count,
            SUM(CASE WHEN trang_thai = 'RETURNED' THEN 1 ELSE 0 END) AS returned_count,
            SUM(CASE WHEN trang_thai = 'DAMAGED' THEN 1 ELSE 0 END) AS damaged_count,
            SUM(CASE WHEN trang_thai = 'EXPORTED' THEN 1 ELSE 0 END) AS exported_count,
            SUM(CASE WHEN trang_thai = 'MISSING' THEN 1 ELSE 0 END) AS missing_count,
            SUM(CASE WHEN trang_thai = 'LIQUIDATED' THEN 1 ELSE 0 END) AS liquidated_count
        FROM serial_san_pham
    ");

    $rowStats = $stmtStats->fetch(PDO::FETCH_ASSOC);

    if ($rowStats) {
        $stats['total'] = (int)$rowStats['total'];
        $stats['IN_STOCK'] = (int)$rowStats['in_stock'];
        $stats['RESERVED'] = (int)$rowStats['reserved_count'];
        $stats['SOLD'] = (int)$rowStats['sold_count'];
        $stats['WARRANTY'] = (int)$rowStats['warranty_count'];
        $stats['RETURNED'] = (int)$rowStats['returned_count'];
        $stats['DAMAGED'] = (int)$rowStats['damaged_count'];
        $stats['EXPORTED'] = (int)$rowStats['exported_count'];
        $stats['MISSING'] = (int)$rowStats['missing_count'];
        $stats['LIQUIDATED'] = (int)$rowStats['liquidated_count'];
    }
} catch (PDOException $e) {
    $error = 'Không thể tải dữ liệu thống kê serial: ' . $e->getMessage();
}

// =====================================================
// 4. PHAN TRANG
// =====================================================

$limit = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$totalRecords = 0;
$totalPages = 1;
$offset = 0;
$serials = [];

try {
    // Đếm tổng số bản ghi theo điều kiện
    $countSql = "
        SELECT COUNT(*)
        FROM serial_san_pham ss
        INNER JOIN san_pham sp
            ON ss.ma_san_pham = sp.ma_san_pham
        WHERE 1 = 1
    ";

    $countParams = [];

    if ($keyword !== '') {
        $countSql .= "
            AND (
                ss.so_serial LIKE :keyword_serial
                OR sp.ma_sku LIKE :keyword_sku
                OR sp.ten_san_pham LIKE :keyword_name
            )
        ";

        $searchValue = '%' . $keyword . '%';

        $countParams[':keyword_serial'] = $searchValue;
        $countParams[':keyword_sku'] = $searchValue;
        $countParams[':keyword_name'] = $searchValue;
    }

    if ($status !== '') {
        $countSql .= " AND ss.trang_thai = :filter_status";
        $countParams[':filter_status'] = $status;
    }

    $stmtCount = $pdo->prepare($countSql);

    foreach ($countParams as $key => $value) {
        $stmtCount->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmtCount->execute();

    $totalRecords = (int)$stmtCount->fetchColumn();

    $totalPages = max(1, (int)ceil($totalRecords / $limit));

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $limit;

    // =================================================
    // 5. LAY DANH SACH SERIAL
    // =================================================

    $sql = "
        SELECT
            ss.ma_serial,
            ss.so_serial,
            ss.trang_thai,
            ss.ngay_tao,

            sp.ma_san_pham,
            sp.ma_sku,
            sp.ten_san_pham,

            ct.ma_chi_tiet_phieu_nhap,
            pn.ma_so_phieu

        FROM serial_san_pham ss

        INNER JOIN san_pham sp
            ON ss.ma_san_pham = sp.ma_san_pham

        LEFT JOIN chi_tiet_phieu_nhap ct
            ON ss.ma_chi_tiet_phieu_nhap = ct.ma_chi_tiet_phieu_nhap

        LEFT JOIN phieu_nhap pn
            ON ct.ma_phieu_nhap = pn.ma_phieu_nhap

        WHERE 1 = 1
    ";

    $params = [];

    if ($keyword !== '') {
        $sql .= "
            AND (
                ss.so_serial LIKE :keyword_serial
                OR sp.ma_sku LIKE :keyword_sku
                OR sp.ten_san_pham LIKE :keyword_name
            )
        ";

        $searchValue = '%' . $keyword . '%';

        $params[':keyword_serial'] = $searchValue;
        $params[':keyword_sku'] = $searchValue;
        $params[':keyword_name'] = $searchValue;
    }

    if ($status !== '') {
        $sql .= " AND ss.trang_thai = :filter_status";
        $params[':filter_status'] = $status;
    }

    $sql .= "
        ORDER BY ss.ma_serial DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $serials = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error = 'Không thể tải danh sách serial: ' . $e->getMessage();
}

// =====================================================
// 6. DUONG DAN PHAN TRANG
// =====================================================

$baseUrl = rtrim(BASE_URL, '/');

$queryParams = [];

if ($keyword !== '') {
    $queryParams['keyword'] = $keyword;
}

if ($status !== '') {
    $queryParams['status'] = $status;
}

?>

<div class="container-fluid py-4">

    <!-- TIÊU ĐỀ -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-upc-scan me-2"></i>
                Quản lý serial sản phẩm
            </h3>

            <p class="text-muted mb-0">
                Theo dõi mã serial và tình trạng từng sản phẩm trong kho.
            </p>
        </div>

        <a href="<?= serial_index_escape($baseUrl) ?>/inventory.php"
           class="btn btn-outline-secondary mt-2 mt-md-0">

            <i class="bi bi-arrow-left me-1"></i>
            Quay lại quản lý kho

        </a>

    </div>

    <!-- THÔNG BÁO LỖI -->
    <?php if (!empty($error)): ?>

        <div class="alert alert-danger">
            <?= serial_index_escape($error) ?>
        </div>

    <?php endif; ?>

    <!-- THỐNG KÊ -->
    <div class="row g-3 mb-4">

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Tổng serial</p>
                            <h3 class="fw-bold mb-0">
                                <?= number_format($stats['total']) ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-primary bg-opacity-10 p-3">
                            <i class="bi bi-upc-scan fs-3 text-primary"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Đang trong kho</p>
                            <h3 class="fw-bold text-success mb-0">
                                <?= number_format($stats['IN_STOCK']) ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-success bg-opacity-10 p-3">
                            <i class="bi bi-box-seam fs-3 text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Đang giữ hàng</p>
                            <h3 class="fw-bold text-info mb-0">
                                <?= number_format($stats['RESERVED']) ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-info bg-opacity-10 p-3">
                            <i class="bi bi-bookmark-check fs-3 text-info"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <p class="text-muted mb-1">Đã bán</p>
                    <h3 class="fw-bold text-primary mb-0">
                        <?= number_format($stats['SOLD']) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <p class="text-muted mb-1">Đang bảo hành</p>
                    <h3 class="fw-bold text-warning mb-0">
                        <?= number_format($stats['WARRANTY']) ?>
                    </h3>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <p class="text-muted mb-1">Hư hỏng</p>
                    <h3 class="fw-bold text-danger mb-0">
                        <?= number_format($stats['DAMAGED']) ?>
                    </h3>
                </div>
            </div>
        </div>

    </div>

    <div class="alert alert-secondary">Serial đã xuất nội bộ / khác: <?= number_format($stats['EXPORTED']) ?> · Serial thiếu khi kiểm kê: <?= number_format($stats['MISSING']) ?> · Đã thanh lý: <?= number_format($stats['LIQUIDATED']) ?></div>
    <!-- DANH SÁCH SERIAL -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">
            <h5 class="fw-bold mb-0">
                <i class="bi bi-list-ul me-2"></i>
                Danh sách serial
            </h5>
        </div>

        <div class="card-body">

            <!-- TÌM KIẾM VÀ LỌC -->
            <form method="GET"
                  action="<?= serial_index_escape($baseUrl) ?>/inventory_serials.php"
                  class="row g-2 mb-4">

                <div class="col-12 col-md-5">
                    <input type="text"
                           name="keyword"
                           class="form-control"
                           placeholder="Tìm serial, SKU hoặc tên sản phẩm..."
                           value="<?= serial_index_escape($keyword) ?>">
                </div>

                <div class="col-12 col-md-3">
                    <select name="status" class="form-select">
                        <option value="">Tất cả trạng thái</option>

                        <?php foreach ($allowedStatuses as $itemStatus): ?>
                            <option value="<?= serial_index_escape($itemStatus) ?>"
                                <?= $status === $itemStatus ? 'selected' : '' ?>>

                                <?= serial_index_escape(
                                    serial_index_status_label($itemStatus)
                                ) ?>

                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="col-6 col-md-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search me-1"></i>
                        Tìm kiếm
                    </button>
                </div>

                <div class="col-6 col-md-2">
                    <a href="<?= serial_index_escape($baseUrl) ?>/inventory_serials.php"
                       class="btn btn-outline-secondary w-100">

                        <i class="bi bi-arrow-counterclockwise me-1"></i>
                        Làm mới

                    </a>
                </div>

            </form>

            <!-- THÔNG TIN KẾT QUẢ -->
            <div class="d-flex justify-content-between align-items-center mb-3">

                <span class="text-muted small">
                    Tìm thấy
                    <strong><?= number_format($totalRecords) ?></strong>
                    serial
                </span>

                <span class="text-muted small">
                    Trang <?= $page ?> / <?= $totalPages ?>
                </span>

            </div>

            <!-- BẢNG DỮ LIỆU -->
            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>STT</th>
                            <th>Số serial</th>
                            <th>Sản phẩm</th>
                            <th>SKU</th>
                            <th>Phiếu nhập</th>
                            <th>Trạng thái</th>
                            <th>Ngày tạo</th>
                            <th class="text-center">Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($serials)): ?>

                            <tr>
                                <td colspan="8" class="text-center py-5">

                                    <i class="bi bi-inbox fs-1 text-muted"></i>

                                    <p class="text-muted mt-2 mb-0">
                                        Không tìm thấy serial nào.
                                    </p>

                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($serials as $index => $serial): ?>

                                <tr>

                                    <td>
                                        <?= $offset + $index + 1 ?>
                                    </td>

                                    <td>
                                        <span class="fw-semibold">
                                            <?= serial_index_escape($serial['so_serial']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= serial_index_escape($serial['ten_san_pham']) ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-light text-dark border">
                                            <?= serial_index_escape($serial['ma_sku']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= serial_index_escape(
                                            $serial['ma_so_phieu'] ?: 'Không có'
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-<?= serial_index_escape(
                                            serial_index_status_class($serial['trang_thai'])
                                        ) ?>">

                                            <?= serial_index_escape(
                                                serial_index_status_label($serial['trang_thai'])
                                            ) ?>

                                        </span>
                                    </td>

                                    <td>
                                        <?= !empty($serial['ngay_tao'])
                                            ? date(
                                                'd/m/Y H:i',
                                                strtotime($serial['ngay_tao'])
                                            )
                                            : '-' ?>
                                    </td>

                                    <td class="text-center">
                                        <a href="<?= serial_index_escape($baseUrl) ?>/inventory_serial_detail.php?id=<?= (int)$serial['ma_serial'] ?>"
                                           class="btn btn-sm btn-outline-primary">

                                            <i class="bi bi-eye me-1"></i>
                                            Chi tiết

                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- PHÂN TRANG -->
            <?php if ($totalPages > 1): ?>

                <nav class="mt-4">

                    <ul class="pagination justify-content-center flex-wrap">

                        <?php
                        $previousPage = max(1, $page - 1);
                        $nextPage = min($totalPages, $page + 1);
                        ?>

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="?<?= http_build_query(array_merge(
                                   $queryParams,
                                   ['page' => $previousPage]
                               )) ?>">
                                Trước
                            </a>
                        </li>

                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        ?>

                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                            <li class="page-item <?= $page === $i ? 'active' : '' ?>">
                                <a class="page-link"
                                   href="?<?= http_build_query(array_merge(
                                       $queryParams,
                                       ['page' => $i]
                                   )) ?>">
                                    <?= $i ?>
                                </a>
                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="?<?= http_build_query(array_merge(
                                   $queryParams,
                                   ['page' => $nextPage]
                               )) ?>">
                                Sau
                            </a>
                        </li>

                    </ul>

                </nav>

            <?php endif; ?>

        </div>

    </div>

</div>
