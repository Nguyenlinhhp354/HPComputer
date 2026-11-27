<?php
// =====================================================
// HP COMPUTER
// FILE: modules/warranty/index.php
// CHUC NANG: DANH SACH VA TIM KIEM PHIEU BAO HANH
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =====================================================
// 1. KHAI BAO TRANG THAI
// =====================================================

$statuses = [
    'RECEIVED'     => 'Đã tiếp nhận',
    'CHECKING'     => 'Đang kiểm tra',
    'REPAIRING'    => 'Đang sửa chữa',
    'WAITING_PARTS'=> 'Chờ linh kiện',
    'COMPLETED'    => 'Đã xử lý xong',
    'REJECTED'     => 'Từ chối bảo hành',
    'RETURNED'     => 'Đã trả khách'
];

$statusColors = [
    'RECEIVED'      => 'secondary',
    'CHECKING'      => 'info',
    'REPAIRING'     => 'primary',
    'WAITING_PARTS' => 'warning',
    'COMPLETED'     => 'success',
    'REJECTED'      => 'danger',
    'RETURNED'      => 'dark'
];

// =====================================================
// 2. NHAN BO LOC
// =====================================================

$keyword = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');

if (!array_key_exists($status, $statuses)) {
    $status = '';
}

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;

// =====================================================
// 3. DIEU KIEN TIM KIEM
// =====================================================

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = "(
        pbh.ma_so_phieu LIKE :keyword1
        OR kh.ten_khach_hang LIKE :keyword2
        OR kh.so_dien_thoai LIKE :keyword3
        OR sp.ten_san_pham LIKE :keyword4
        OR dh.ma_so_don_hang LIKE :keyword5
    )";

    $search = '%' . $keyword . '%';

    $params[':keyword1'] = $search;
    $params[':keyword2'] = $search;
    $params[':keyword3'] = $search;
    $params[':keyword4'] = $search;
    $params[':keyword5'] = $search;
}

if ($status !== '') {
    $where[] = "pbh.trang_thai = :status";
    $params[':status'] = $status;
}

$whereSQL = !empty($where)
    ? ' WHERE ' . implode(' AND ', $where)
    : '';

// =====================================================
// 4. THONG KE TONG QUAN
// =====================================================

$sqlStats = "
    SELECT
        COUNT(*) AS tong_phieu,

        SUM(CASE
            WHEN trang_thai IN ('RECEIVED', 'CHECKING')
            THEN 1 ELSE 0
        END) AS cho_kiem_tra,

        SUM(CASE
            WHEN trang_thai IN ('REPAIRING', 'WAITING_PARTS')
            THEN 1 ELSE 0
        END) AS dang_xu_ly,

        SUM(CASE
            WHEN trang_thai IN ('COMPLETED', 'RETURNED')
            THEN 1 ELSE 0
        END) AS da_hoan_tat,

        SUM(CASE
            WHEN trang_thai = 'REJECTED'
            THEN 1 ELSE 0
        END) AS tu_choi

    FROM phieu_bao_hanh
";

$stmtStats = $pdo->query($sqlStats);
$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

// =====================================================
// 5. DEM SO LUONG KET QUA
// =====================================================

$sqlCount = "
    SELECT COUNT(*)
    FROM phieu_bao_hanh pbh

    LEFT JOIN khach_hang kh
        ON pbh.ma_khach_hang = kh.ma_khach_hang

    LEFT JOIN san_pham sp
        ON pbh.ma_san_pham = sp.ma_san_pham

    LEFT JOIN don_hang dh
        ON pbh.ma_don_hang = dh.ma_don_hang

    $whereSQL
";

$stmtCount = $pdo->prepare($sqlCount);

foreach ($params as $key => $value) {
    $stmtCount->bindValue($key, $value);
}

$stmtCount->execute();

$totalRecords = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRecords / $limit));

$page = min($page, $totalPages);
$offset = ($page - 1) * $limit;

// =====================================================
// 6. LAY DANH SACH PHIEU BAO HANH
// =====================================================

$sql = "
    SELECT
        pbh.ma_phieu_bao_hanh,
        pbh.ma_so_phieu,
        pbh.ngay_mua,
        pbh.ngay_bat_dau_bao_hanh,
        pbh.ngay_ket_thuc_bao_hanh,
        pbh.ngay_tiep_nhan,
        pbh.trang_thai,
        pbh.mo_ta_loi,

        kh.ten_khach_hang,
        kh.so_dien_thoai,

        sp.ten_san_pham,
        sp.ma_sku,

        dh.ma_so_don_hang

    FROM phieu_bao_hanh pbh

    LEFT JOIN khach_hang kh
        ON pbh.ma_khach_hang = kh.ma_khach_hang

    LEFT JOIN san_pham sp
        ON pbh.ma_san_pham = sp.ma_san_pham

    LEFT JOIN don_hang dh
        ON pbh.ma_don_hang = dh.ma_don_hang

    $whereSQL

    ORDER BY pbh.ngay_tiep_nhan DESC,
             pbh.ma_phieu_bao_hanh DESC

    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();

$warranties = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 7. HAM DINH DANG NGAY
// =====================================================

function warranty_format_date($date)
{
    if (empty($date)) {
        return '—';
    }

    return date('d/m/Y', strtotime($date));
}

// =====================================================
// 8. DUONG DAN PHAN TRANG
// =====================================================

$queryParams = [];

if ($keyword !== '') {
    $queryParams['q'] = $keyword;
}

if ($status !== '') {
    $queryParams['status'] = $status;
}

function warranty_page_url($page, $queryParams)
{
    $queryParams['page'] = $page;

    return 'warranty.php?' . http_build_query($queryParams);
}

?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-shield-check me-2"></i>
                Quản lý bảo hành
            </h3>

            <p class="text-muted mb-0">
                Theo dõi và xử lý yêu cầu bảo hành của khách hàng
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a
                href="<?= htmlspecialchars(rtrim(BASE_URL, '/') . '/warranty_lookup.php') ?>"
                class="btn btn-outline-primary"
            >
                <i class="bi bi-search me-1"></i>
                Tra cứu bảo hành
            </a>

            <?php if (function_exists('co_quyen') && co_quyen('warranty.update')): ?>
                <a
                    href="<?= htmlspecialchars(rtrim(BASE_URL, '/') . '/warranty_create.php') ?>"
                    class="btn btn-primary"
                >
                    <i class="bi bi-clipboard-plus me-1"></i>
                    Lập phiếu tiếp nhận BH
                </a>
            <?php endif; ?>
        </div>

    </div>

    <!-- THONG KE -->
    <div class="row g-3 mb-4">

        <div class="col-xl col-md-4 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Tổng phiếu</div>
                    <h3 class="fw-bold mb-0">
                        <?= number_format((int)$stats['tong_phieu']) ?>
                    </h3>
                    <i class="bi bi-clipboard-data text-primary fs-4"></i>
                </div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Chờ kiểm tra</div>
                    <h3 class="fw-bold text-info mb-0">
                        <?= number_format((int)$stats['cho_kiem_tra']) ?>
                    </h3>
                    <i class="bi bi-hourglass-split text-info fs-4"></i>
                </div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Đang xử lý</div>
                    <h3 class="fw-bold text-warning mb-0">
                        <?= number_format((int)$stats['dang_xu_ly']) ?>
                    </h3>
                    <i class="bi bi-tools text-warning fs-4"></i>
                </div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Đã hoàn tất</div>
                    <h3 class="fw-bold text-success mb-0">
                        <?= number_format((int)$stats['da_hoan_tat']) ?>
                    </h3>
                    <i class="bi bi-check-circle text-success fs-4"></i>
                </div>
            </div>
        </div>

        <div class="col-xl col-md-4 col-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Từ chối</div>
                    <h3 class="fw-bold text-danger mb-0">
                        <?= number_format((int)$stats['tu_choi']) ?>
                    </h3>
                    <i class="bi bi-x-circle text-danger fs-4"></i>
                </div>
            </div>
        </div>

    </div>

    <!-- TIM KIEM VA LOC -->
    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <form method="GET" action="warranty.php">

                <div class="row g-3 align-items-end">

                    <div class="col-lg-6">

                        <label class="form-label fw-semibold">
                            Tìm kiếm
                        </label>

                        <input
                            type="text"
                            name="q"
                            class="form-control"
                            placeholder="Mã phiếu, tên khách hàng, SĐT, sản phẩm, mã đơn hàng..."
                            value="<?= htmlspecialchars($keyword) ?>"
                        >

                    </div>

                    <div class="col-lg-3">

                        <label class="form-label fw-semibold">
                            Trạng thái
                        </label>

                        <select name="status" class="form-select">

                            <option value="">Tất cả trạng thái</option>

                            <?php foreach ($statuses as $key => $label): ?>

                                <option
                                    value="<?= htmlspecialchars($key) ?>"
                                    <?= $status === $key ? 'selected' : '' ?>
                                >
                                    <?= htmlspecialchars($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-3 d-flex gap-2">

                        <button type="submit" class="btn btn-primary flex-fill">
                            <i class="bi bi-search me-1"></i>
                            Tìm kiếm
                        </button>

                        <a href="warranty.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- DANH SACH -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <h5 class="fw-bold mb-0">
                    Danh sách phiếu bảo hành
                </h5>

                <span class="badge bg-primary">
                    <?= number_format($totalRecords) ?> phiếu
                </span>

            </div>

        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">

                        <tr>
                            <th class="ps-3">Mã phiếu</th>
                            <th>Khách hàng</th>
                            <th>Sản phẩm</th>
                            <th>Đơn hàng</th>
                            <th>Ngày tiếp nhận</th>
                            <th>Hạn bảo hành</th>
                            <th>Trạng thái</th>
                            <th class="text-center">Thao tác</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($warranties)): ?>

                            <tr>
                                <td colspan="8" class="text-center py-5">

                                    <i class="bi bi-inbox fs-1 text-muted"></i>

                                    <p class="text-muted mt-2 mb-0">
                                        Không tìm thấy phiếu bảo hành phù hợp
                                    </p>

                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($warranties as $item): ?>

                                <?php
                                $currentStatus = $item['trang_thai'];
                                $statusLabel = $statuses[$currentStatus] ?? $currentStatus;
                                $statusColor = $statusColors[$currentStatus] ?? 'secondary';
                                ?>

                                <tr>

                                    <td class="ps-3">

                                        <span class="fw-bold text-primary">
                                            <?= htmlspecialchars($item['ma_so_phieu']) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <div class="fw-semibold">
                                            <?= htmlspecialchars($item['ten_khach_hang'] ?? 'Không xác định') ?>
                                        </div>

                                        <small class="text-muted">
                                            <?= htmlspecialchars($item['so_dien_thoai'] ?? '') ?>
                                        </small>

                                    </td>

                                    <td>

                                        <div class="fw-semibold">
                                            <?= htmlspecialchars($item['ten_san_pham'] ?? 'Không xác định') ?>
                                        </div>

                                        <small class="text-muted">
                                            <?= htmlspecialchars($item['ma_sku'] ?? '') ?>
                                        </small>

                                    </td>

                                    <td>
                                        <?= htmlspecialchars($item['ma_so_don_hang'] ?? '—') ?>
                                    </td>

                                    <td>
                                        <?= warranty_format_date($item['ngay_tiep_nhan']) ?>
                                    </td>

                                    <td>
                                        <?= warranty_format_date($item['ngay_ket_thuc_bao_hanh']) ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-<?= $statusColor ?>">
                                            <?= htmlspecialchars($statusLabel) ?>
                                        </span>
                                    </td>

                                    <td class="text-center">

                                        <div class="d-inline-flex flex-wrap justify-content-center gap-1">
                                            <a
                                                href="<?= htmlspecialchars(rtrim(BASE_URL, '/') . '/warranty_detail.php?id=' . (int)$item['ma_phieu_bao_hanh']) ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Xem chi tiết"
                                            >
                                                <i class="bi bi-eye"></i>
                                                Chi tiết
                                            </a>

                                            <a
                                                href="<?= htmlspecialchars(rtrim(BASE_URL, '/') . '/warranty_print.php?id=' . (int)$item['ma_phieu_bao_hanh'] . '&type=receive') ?>"
                                                target="_blank"
                                                rel="noopener"
                                                class="btn btn-sm btn-outline-secondary"
                                                title="In phiếu tiếp nhận BH"
                                            >
                                                <i class="bi bi-printer"></i>
                                            </a>

                                            <?php if (in_array($item['trang_thai'], ['COMPLETED', 'REJECTED', 'RETURNED'], true)): ?>
                                                <a
                                                    href="<?= htmlspecialchars(rtrim(BASE_URL, '/') . '/warranty_print.php?id=' . (int)$item['ma_phieu_bao_hanh'] . '&type=release') ?>"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="btn btn-sm btn-outline-success"
                                                    title="In phiếu xuất bảo hành"
                                                >
                                                    <i class="bi bi-box-arrow-up"></i>
                                                </a>
                                            <?php endif; ?>
                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- PHAN TRANG -->
        <?php if ($totalPages > 1): ?>

            <div class="card-footer bg-white">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <small class="text-muted">
                        Trang <?= $page ?> / <?= $totalPages ?>
                        — Tổng <?= number_format($totalRecords) ?> phiếu
                    </small>

                    <nav>

                        <ul class="pagination pagination-sm mb-0">

                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= htmlspecialchars(warranty_page_url(1, $queryParams)) ?>"
                                >
                                    Đầu
                                </a>

                            </li>

                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= htmlspecialchars(warranty_page_url(max(1, $page - 1), $queryParams)) ?>"
                                >
                                    Trước
                                </a>

                            </li>

                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            ?>

                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                    <a
                                        class="page-link"
                                        href="<?= htmlspecialchars(warranty_page_url($i, $queryParams)) ?>"
                                    >
                                        <?= $i ?>
                                    </a>

                                </li>

                            <?php endfor; ?>

                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= htmlspecialchars(warranty_page_url(min($totalPages, $page + 1), $queryParams)) ?>"
                                >
                                    Sau
                                </a>

                            </li>

                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= htmlspecialchars(warranty_page_url($totalPages, $queryParams)) ?>"
                                >
                                    Cuối
                                </a>

                            </li>

                        </ul>

                    </nav>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>
