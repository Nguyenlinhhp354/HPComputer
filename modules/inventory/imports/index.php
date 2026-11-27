<?php

// =====================================================
// HP COMPUTER
// FILE: modules/inventory/imports/index.php
// CHUC NANG: DANH SACH PHIEU NHAP KHO
// =====================================================

require_once __DIR__ . '/../../../includes/permission_check.php';

yeu_cau_quyen('inventory.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('import_escape')) {
    function import_escape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('import_status_label')) {
    function import_status_label($status)
    {
        $labels = [
            'DRAFT' => 'Bản nháp',
            'PENDING' => 'Chờ xử lý',
            'CONFIRMED' => 'Đã xác nhận',
            'CANCELLED' => 'Đã hủy'
        ];

        return $labels[$status] ?? $status;
    }
}

if (!function_exists('import_status_class')) {
    function import_status_class($status)
    {
        $classes = [
            'DRAFT' => 'secondary',
            'PENDING' => 'warning',
            'CONFIRMED' => 'success',
            'CANCELLED' => 'danger'
        ];

        return $classes[$status] ?? 'secondary';
    }
}

// =====================================================
// 2. TIM KIEM VA LOC
// =====================================================

$keyword = trim($_GET['keyword'] ?? '');
$status = $_GET['status'] ?? 'ALL';

$allowedStatuses = [
    'ALL',
    'DRAFT',
    'PENDING',
    'CONFIRMED',
    'CANCELLED'
];

if (!in_array($status, $allowedStatuses, true)) {
    $status = 'ALL';
}

$where = [];
$params = [];

if ($keyword !== '') {

    $where[] = "(
        pn.ma_so_phieu LIKE :keyword_code
        OR ncc.ten_nha_cung_cap LIKE :keyword_supplier
    )";

    $params[':keyword_code'] = '%' . $keyword . '%';
    $params[':keyword_supplier'] = '%' . $keyword . '%';
}

if ($status !== 'ALL') {

    $where[] = "pn.trang_thai = :status";

    $params[':status'] = $status;
}

$whereSql = !empty($where)
    ? 'WHERE ' . implode(' AND ', $where)
    : '';

// =====================================================
// 3. THONG KE PHIEU NHAP
// =====================================================

$sqlStats = "
    SELECT
        COUNT(*) AS tong_phieu,

        SUM(
            CASE
                WHEN trang_thai = 'DRAFT' THEN 1
                ELSE 0
            END
        ) AS phieu_nhap_nhap,

        SUM(
            CASE
                WHEN trang_thai = 'CONFIRMED' THEN 1
                ELSE 0
            END
        ) AS phieu_da_xac_nhan,

        SUM(
            CASE
                WHEN trang_thai = 'CANCELLED' THEN 1
                ELSE 0
            END
        ) AS phieu_da_huy

    FROM phieu_nhap
";

$stmtStats = $pdo->prepare($sqlStats);
$stmtStats->execute();

$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

// =====================================================
// 4. PHAN TRANG
// =====================================================

$perPage = 10;

$page = max(1, (int)($_GET['page'] ?? 1));

$sqlCount = "
    SELECT COUNT(*)

    FROM phieu_nhap pn

    LEFT JOIN nha_cung_cap ncc
        ON pn.ma_nha_cung_cap = ncc.ma_nha_cung_cap

    $whereSql
";

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);

$totalRows = (int)$stmtCount->fetchColumn();

$totalPages = max(1, (int)ceil($totalRows / $perPage));

$page = min($page, $totalPages);

$offset = ($page - 1) * $perPage;

// =====================================================
// 5. LAY DANH SACH PHIEU NHAP
// =====================================================

$sql = "
    SELECT
        pn.ma_phieu_nhap,
        pn.ma_so_phieu,
        pn.ngay_nhap,
        pn.tong_tien,
        pn.trang_thai,
        pn.ghi_chu,

        ncc.ten_nha_cung_cap,

        nd.ho_ten AS ten_nguoi_tao,

        (
            SELECT COUNT(*)
            FROM chi_tiet_phieu_nhap ct
            WHERE ct.ma_phieu_nhap = pn.ma_phieu_nhap
        ) AS so_mat_hang

    FROM phieu_nhap pn

    LEFT JOIN nha_cung_cap ncc
        ON pn.ma_nha_cung_cap = ncc.ma_nha_cung_cap

    LEFT JOIN nguoi_dung nd
        ON pn.ma_nguoi_dung = nd.ma_nguoi_dung

    $whereSql

    ORDER BY pn.ngay_tao DESC, pn.ma_phieu_nhap DESC

    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {

    $stmt->bindValue(
        $key,
        $value,
        PDO::PARAM_STR
    );
}

$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();

$imports = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 6. DUONG DAN PHAN TRANG
// =====================================================

$baseQuery = [
    'keyword' => $keyword,
    'status' => $status
];

?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <h3 class="fw-bold mb-1">
                <i class="bi bi-box-arrow-in-down text-success me-2"></i>
                Phiếu nhập kho
            </h3>

            <p class="text-muted mb-0">
                Quản lý các phiếu nhập hàng từ nhà cung cấp
            </p>

        </div>

        <a href="<?= import_escape(BASE_URL . '/inventory.php') ?>"
           class="btn btn-outline-secondary">

            <i class="bi bi-arrow-left me-1"></i>
            Quay lại kho

        </a>

    </div>

    <!-- THONG KE -->

    <div class="row g-3 mb-4">

        <div class="col-12 col-sm-6 col-xl-3">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="text-muted mb-1">
                        Tổng phiếu nhập
                    </div>

                    <h3 class="fw-bold mb-0">
                        <?= number_format((int)$stats['tong_phieu']) ?>
                    </h3>

                </div>

            </div>

        </div>

        <div class="col-12 col-sm-6 col-xl-3">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="text-muted mb-1">
                        Phiếu bản nháp
                    </div>

                    <h3 class="fw-bold text-secondary mb-0">
                        <?= number_format((int)$stats['phieu_nhap_nhap']) ?>
                    </h3>

                </div>

            </div>

        </div>

        <div class="col-12 col-sm-6 col-xl-3">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="text-muted mb-1">
                        Đã xác nhận
                    </div>

                    <h3 class="fw-bold text-success mb-0">
                        <?= number_format((int)$stats['phieu_da_xac_nhan']) ?>
                    </h3>

                </div>

            </div>

        </div>

        <div class="col-12 col-sm-6 col-xl-3">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="text-muted mb-1">
                        Đã hủy
                    </div>

                    <h3 class="fw-bold text-danger mb-0">
                        <?= number_format((int)$stats['phieu_da_huy']) ?>
                    </h3>

                </div>

            </div>

        </div>

    </div>

    <!-- DANH SACH -->

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <h5 class="fw-bold mb-0">
                    Danh sách phiếu nhập
                </h5>

                <span class="text-muted small">
                    <?= number_format($totalRows) ?> phiếu
                </span>

            </div>

        </div>

        <div class="card-body">

            <!-- BO LOC -->

            <form method="GET"
                  action="<?= import_escape(BASE_URL . '/inventory_imports.php') ?>"
                  class="row g-2 mb-4">

                <div class="col-12 col-md-6">

                    <input
                        type="text"
                        name="keyword"
                        class="form-control"
                        placeholder="Tìm mã phiếu hoặc nhà cung cấp..."
                        value="<?= import_escape($keyword) ?>"
                    >

                </div>

                <div class="col-12 col-md-3">

                    <select name="status" class="form-select">

                        <option value="ALL" <?= $status === 'ALL' ? 'selected' : '' ?>>
                            Tất cả trạng thái
                        </option>

                        <option value="DRAFT" <?= $status === 'DRAFT' ? 'selected' : '' ?>>
                            Bản nháp
                        </option>

                        <option value="PENDING" <?= $status === 'PENDING' ? 'selected' : '' ?>>
                            Chờ xử lý
                        </option>

                        <option value="CONFIRMED" <?= $status === 'CONFIRMED' ? 'selected' : '' ?>>
                            Đã xác nhận
                        </option>

                        <option value="CANCELLED" <?= $status === 'CANCELLED' ? 'selected' : '' ?>>
                            Đã hủy
                        </option>

                    </select>

                </div>

                <div class="col-12 col-md-3 d-flex gap-2">

                    <button type="submit"
                            class="btn btn-primary flex-fill">

                        <i class="bi bi-search me-1"></i>
                        Tìm kiếm

                    </button>

                    <a href="<?= import_escape(BASE_URL . '/inventory_imports.php') ?>"
                       class="btn btn-outline-secondary">

                        <i class="bi bi-arrow-counterclockwise"></i>

                    </a>

                </div>

            </form>

            <!-- BANG PHIEU NHAP -->

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">

                        <tr>

                            <th>STT</th>

                            <th>Mã phiếu</th>

                            <th>Nhà cung cấp</th>

                            <th>Người tạo</th>

                            <th>Ngày nhập</th>

                            <th class="text-center">
                                Mặt hàng
                            </th>

                            <th class="text-end">
                                Tổng tiền
                            </th>

                            <th class="text-center">
                                Trạng thái
                            </th>

                            <th class="text-center">
                                Thao tác
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($imports)): ?>

                            <tr>

                                <td colspan="9"
                                    class="text-center py-5 text-muted">

                                    <i class="bi bi-inbox fs-1 d-block mb-2"></i>

                                    Chưa có phiếu nhập kho

                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($imports as $index => $import): ?>

                                <tr>

                                    <td>
                                        <?= $offset + $index + 1 ?>
                                    </td>

                                    <td>

                                        <span class="fw-semibold">
                                            <?= import_escape($import['ma_so_phieu']) ?>
                                        </span>

                                    </td>

                                    <td>
                                        <?= import_escape(
                                            $import['ten_nha_cung_cap'] ?? 'Không xác định'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= import_escape(
                                            $import['ten_nguoi_tao'] ?? 'Không xác định'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= !empty($import['ngay_nhap'])
                                            ? date('d/m/Y H:i', strtotime($import['ngay_nhap']))
                                            : '--' ?>
                                    </td>

                                    <td class="text-center">
                                        <?= number_format((int)$import['so_mat_hang']) ?>
                                    </td>

                                    <td class="text-end fw-semibold">

                                        <?= number_format(
                                            (float)$import['tong_tien'],
                                            0,
                                            ',',
                                            '.'
                                        ) ?>đ

                                    </td>

                                    <td class="text-center">

                                        <span class="badge bg-<?= import_status_class($import['trang_thai']) ?>">

                                            <?= import_status_label($import['trang_thai']) ?>

                                        </span>

                                    </td>

                                    <td class="text-center">

                                        <a
                                            href="<?= import_escape(
                                                BASE_URL . '/inventory_import_detail.php?id=' . (int)$import['ma_phieu_nhap']
                                            ) ?>"
                                            class="btn btn-sm btn-outline-primary"
                                            title="Xem chi tiết phiếu nhập"
                                        >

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
                               href="?<?= http_build_query(array_merge($baseQuery, ['page' => $previousPage])) ?>">

                                Trước

                            </a>

                        </li>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                <a class="page-link"
                                   href="?<?= http_build_query(array_merge($baseQuery, ['page' => $i])) ?>">

                                    <?= $i ?>

                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="?<?= http_build_query(array_merge($baseQuery, ['page' => $nextPage])) ?>">

                                Sau

                            </a>

                        </li>

                    </ul>

                </nav>

            <?php endif; ?>

        </div>

    </div>

</div>
