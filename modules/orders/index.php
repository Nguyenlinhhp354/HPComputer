<?php
// =====================================================
// HP COMPUTER
// FILE: modules/orders/index.php
// CHUC NANG: DANH SACH VA QUAN LY DON HANG
// =====================================================

// =====================================================
// 1. KIEM TRA QUYEN VA DATABASE
// =====================================================

require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('orders.view');

if (!isset($pdo) || !($pdo instanceof PDO)) {
    die('Không thể kết nối cơ sở dữ liệu.');
}

// =====================================================
// 2. HAM HO TRO
// =====================================================

if (!function_exists('formatOrderMoney')) {
    function formatOrderMoney($amount)
    {
        return number_format((float)$amount, 0, ',', '.') . 'đ';
    }
}

if (!function_exists('orderIndexEscape')) {
    function orderIndexEscape($value)
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

// =====================================================
// 3. KHAI BAO TRANG THAI
// =====================================================

$statuses = [
    'PENDING' => 'Chờ xác nhận',
    'CONFIRMED' => 'Đã xác nhận',
    'PROCESSING' => 'Đang xử lý',
    'SHIPPING' => 'Đang giao hàng',
    'COMPLETED' => 'Hoàn thành',
    'CANCELLED' => 'Đã hủy'
];

$statusColors = [
    'PENDING' => 'warning',
    'CONFIRMED' => 'info',
    'PROCESSING' => 'primary',
    'SHIPPING' => 'secondary',
    'COMPLETED' => 'success',
    'CANCELLED' => 'danger'
];

$paymentLabels = [
    'UNPAID' => 'Chưa thanh toán',
    'PARTIAL' => 'Thanh toán một phần',
    'PAID' => 'Đã thanh toán',
    'REFUNDED' => 'Đã hoàn tiền'
];

$paymentColors = [
    'UNPAID' => 'warning',
    'PARTIAL' => 'info',
    'PAID' => 'success',
    'REFUNDED' => 'secondary'
];

// =====================================================
// 4. NHAN GIA TRI LOC
// =====================================================

$keyword = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$employeeFilter = max(0, (int)($_GET['employee'] ?? 0));

if (!array_key_exists($statusFilter, $statuses)) {
    $statusFilter = '';
}

// Kiểm tra định dạng ngày
if (
    $dateFrom !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)
) {
    $dateFrom = '';
}

if (
    $dateTo !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)
) {
    $dateTo = '';
}

// Kiểm tra ngày hợp lệ
if ($dateFrom !== '') {
    $dateParts = explode('-', $dateFrom);

    if (!checkdate((int)$dateParts[1], (int)$dateParts[2], (int)$dateParts[0])) {
        $dateFrom = '';
    }
}

if ($dateTo !== '') {
    $dateParts = explode('-', $dateTo);

    if (!checkdate((int)$dateParts[1], (int)$dateParts[2], (int)$dateParts[0])) {
        $dateTo = '';
    }
}

// Ngày bắt đầu không được lớn hơn ngày kết thúc
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $dateFrom = '';
    $dateTo = '';
}

// Phân trang
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// =====================================================
// 5. DANH SACH NHAN VIEN DA XU LY DON HANG
// =====================================================

$sqlEmployees = "
    SELECT DISTINCT
        nd.ma_nguoi_dung,
        nd.ho_ten
    FROM lich_su_trang_thai_don_hang ls
    INNER JOIN nguoi_dung nd
        ON ls.ma_nguoi_thuc_hien = nd.ma_nguoi_dung
    WHERE ls.ma_nguoi_thuc_hien IS NOT NULL
    ORDER BY nd.ho_ten ASC
";

$stmtEmployees = $pdo->query($sqlEmployees);
$employees = $stmtEmployees->fetchAll(PDO::FETCH_ASSOC);

$validEmployeeIds = array_map(
    'intval',
    array_column($employees, 'ma_nguoi_dung')
);

if (
    $employeeFilter > 0 &&
    !in_array($employeeFilter, $validEmployeeIds, true)
) {
    $employeeFilter = 0;
}

// =====================================================
// 6. THONG KE DON HANG
// =====================================================

$sqlStats = "
    SELECT
        trang_thai_don_hang,
        COUNT(*) AS tong_so
    FROM don_hang
    GROUP BY trang_thai_don_hang
";

$stmtStats = $pdo->query($sqlStats);
$statsData = $stmtStats->fetchAll(PDO::FETCH_KEY_PAIR);

$totalOrders = array_sum($statsData);

$stats = [];

foreach ($statuses as $code => $label) {
    $stats[$code] = (int)($statsData[$code] ?? 0);
}

// =====================================================
// 7. THONG KE YEU CAU HUY DANG CHO
// =====================================================

$sqlPendingCancelStats = "
    SELECT COUNT(*)
    FROM yeu_cau_huy_don_hang
    WHERE trang_thai = 'PENDING'
";

$stmtPendingCancelStats = $pdo->query($sqlPendingCancelStats);
$totalPendingCancelRequests = (int)$stmtPendingCancelStats->fetchColumn();

// =====================================================
// 8. XAY DUNG DIEU KIEN TIM KIEM
// =====================================================

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = "(
        dh.ma_so_don_hang LIKE :keyword_code
        OR dh.ten_nguoi_nhan LIKE :keyword_receiver
        OR dh.sdt_nguoi_nhan LIKE :keyword_phone
        OR kh.ten_khach_hang LIKE :keyword_customer
        OR kh.so_dien_thoai LIKE :keyword_customer_phone
    )";

    $searchValue = '%' . $keyword . '%';

    $params['keyword_code'] = $searchValue;
    $params['keyword_receiver'] = $searchValue;
    $params['keyword_phone'] = $searchValue;
    $params['keyword_customer'] = $searchValue;
    $params['keyword_customer_phone'] = $searchValue;
}

// Lọc trạng thái
if ($statusFilter !== '') {
    $where[] = "dh.trang_thai_don_hang = :status";
    $params['status'] = $statusFilter;
}

// Lọc từ ngày
if ($dateFrom !== '') {
    $where[] = "dh.ngay_dat >= :date_from";
    $params['date_from'] = $dateFrom . ' 00:00:00';
}

// Lọc đến hết ngày
if ($dateTo !== '') {
    $where[] = "dh.ngay_dat < :date_to";
    $params['date_to'] = date(
        'Y-m-d H:i:s',
        strtotime($dateTo . ' +1 day')
    );
}

// Lọc nhân viên đã tham gia xử lý đơn hàng
if ($employeeFilter > 0) {
    $where[] = "
        EXISTS (
            SELECT 1
            FROM lich_su_trang_thai_don_hang ls_filter
            WHERE ls_filter.ma_don_hang = dh.ma_don_hang
              AND ls_filter.ma_nguoi_thuc_hien = :employee_id
        )
    ";

    $params['employee_id'] = $employeeFilter;
}

$whereSql = '';

if (!empty($where)) {
    $whereSql = 'WHERE ' . implode(' AND ', $where);
}

// =====================================================
// 9. DEM TONG SO DON HANG SAU KHI LOC
// =====================================================

$sqlCount = "
    SELECT COUNT(*)
    FROM don_hang dh
    LEFT JOIN khach_hang kh
        ON dh.ma_khach_hang = kh.ma_khach_hang
    $whereSql
";

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);

$filteredOrders = (int)$stmtCount->fetchColumn();

$totalPages = max(1, (int)ceil($filteredOrders / $limit));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

// =====================================================
// 10. LAY DANH SACH DON HANG
// =====================================================

$sqlOrders = "
    SELECT
        dh.ma_don_hang,
        dh.ma_so_don_hang,
        dh.ngay_dat,
        dh.ten_nguoi_nhan,
        dh.sdt_nguoi_nhan,
        dh.dia_chi_giao_hang,
        dh.tong_tien,
        dh.trang_thai_don_hang,
        dh.trang_thai_thanh_toan,

        kh.ten_khach_hang,

        (
            SELECT COALESCE(SUM(ct.so_luong), 0)
            FROM chi_tiet_don_hang ct
            WHERE ct.ma_don_hang = dh.ma_don_hang
        ) AS tong_san_pham,

        (
            SELECT nd.ho_ten
            FROM lich_su_trang_thai_don_hang ls
            INNER JOIN nguoi_dung nd
                ON ls.ma_nguoi_thuc_hien = nd.ma_nguoi_dung
            WHERE ls.ma_don_hang = dh.ma_don_hang
              AND ls.ma_nguoi_thuc_hien IS NOT NULL
            ORDER BY
                ls.ngay_thay_doi DESC,
                ls.ma_lich_su_trang_thai DESC
            LIMIT 1
        ) AS nhan_vien_xu_ly,

        (
            SELECT COUNT(*)
            FROM yeu_cau_huy_don_hang yc
            WHERE yc.ma_don_hang = dh.ma_don_hang
              AND yc.trang_thai = 'PENDING'
        ) AS so_yeu_cau_huy_cho

    FROM don_hang dh

    LEFT JOIN khach_hang kh
        ON dh.ma_khach_hang = kh.ma_khach_hang

    $whereSql

    ORDER BY dh.ngay_dat DESC, dh.ma_don_hang DESC

    LIMIT $limit OFFSET $offset
";

$stmtOrders = $pdo->prepare($sqlOrders);
$stmtOrders->execute($params);

$orders = $stmtOrders->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 11. THONG TIN GIU LAI KHI PHAN TRANG
// =====================================================

$queryParams = [
    'q' => $keyword,
    'status' => $statusFilter,
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'employee' => $employeeFilter
];

?>

<div class="container-fluid py-3">

    <!-- TIEU DE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h4 class="fw-bold mb-1">
                <i class="bi bi-receipt me-2"></i>
                Quản lý đơn hàng
            </h4>

            <p class="text-muted mb-0">
                Tiếp nhận và theo dõi đơn hàng của khách hàng.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">

            <span class="badge bg-dark fs-6">
                Tổng đơn hàng: <?= number_format($totalOrders) ?>
            </span>

            <?php if ($totalPendingCancelRequests > 0): ?>

                <span class="badge bg-danger fs-6">
                    <i class="bi bi-exclamation-circle me-1"></i>
                    <?= number_format($totalPendingCancelRequests) ?>
                    yêu cầu hủy chờ xử lý
                </span>

            <?php endif; ?>

        </div>

    </div>

    <!-- THONG KE -->
    <div class="row g-3 mb-4">

        <?php foreach ($statuses as $code => $label): ?>

            <div class="col-6 col-md-4 col-xl-2">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="text-muted small">
                            <?= orderIndexEscape($label) ?>
                        </div>

                        <div class="fs-3 fw-bold text-<?= $statusColors[$code] ?>">
                            <?= number_format($stats[$code]) ?>
                        </div>
                    </div>
                </div>
            </div>

        <?php endforeach; ?>

    </div>

    <!-- TIM KIEM VA LOC -->
    <div class="card border-0 shadow-sm mb-4">

        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold">
                <i class="bi bi-funnel me-2"></i>
                Tìm kiếm và lọc đơn hàng
            </h5>
        </div>

        <div class="card-body">

            <form method="GET" action="orders.php">

                <div class="row g-3 align-items-end">

                    <!-- TU KHOA -->
                    <div class="col-md-6 col-lg-4">
                        <label class="form-label fw-semibold">
                            Tìm kiếm
                        </label>

                        <input
                            type="text"
                            name="q"
                            class="form-control"
                            value="<?= orderIndexEscape($keyword) ?>"
                            placeholder="Mã đơn, tên khách hàng, số điện thoại..."
                        >
                    </div>

                    <!-- TRANG THAI -->
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold">
                            Trạng thái đơn hàng
                        </label>

                        <select name="status" class="form-select">
                            <option value="">Tất cả trạng thái</option>

                            <?php foreach ($statuses as $code => $label): ?>
                                <option
                                    value="<?= orderIndexEscape($code) ?>"
                                    <?= $statusFilter === $code ? 'selected' : '' ?>
                                >
                                    <?= orderIndexEscape($label) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- NHAN VIEN -->
                    <div class="col-md-6 col-lg-5">
                        <label class="form-label fw-semibold">
                            Nhân viên đã xử lý
                        </label>

                        <select name="employee" class="form-select">
                            <option value="0">Tất cả nhân viên</option>

                            <?php foreach ($employees as $employee): ?>
                                <option
                                    value="<?= (int)$employee['ma_nguoi_dung'] ?>"
                                    <?= $employeeFilter === (int)$employee['ma_nguoi_dung'] ? 'selected' : '' ?>
                                >
                                    <?= orderIndexEscape($employee['ho_ten']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <!-- TU NGAY -->
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold">
                            Từ ngày
                        </label>

                        <input
                            type="date"
                            name="date_from"
                            class="form-control"
                            value="<?= orderIndexEscape($dateFrom) ?>"
                        >
                    </div>

                    <!-- DEN NGAY -->
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label fw-semibold">
                            Đến ngày
                        </label>

                        <input
                            type="date"
                            name="date_to"
                            class="form-control"
                            value="<?= orderIndexEscape($dateTo) ?>"
                        >
                    </div>

                    <!-- NUT TIM KIEM -->
                    <div class="col-md-6 col-lg-3">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search me-1"></i>
                            Tìm kiếm
                        </button>
                    </div>

                    <!-- NUT LAM MOI -->
                    <div class="col-md-6 col-lg-3">
                        <a href="orders.php" class="btn btn-outline-secondary w-100">
                            <i class="bi bi-arrow-clockwise me-1"></i>
                            Làm mới
                        </a>
                    </div>

                </div>

            </form>

        </div>
    </div>

    <!-- DANH SACH DON HANG -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <h5 class="mb-0 fw-bold">
                    Danh sách đơn hàng
                </h5>

                <span class="text-muted small">
                    Tìm thấy <?= number_format($filteredOrders) ?> đơn hàng
                </span>

            </div>

        </div>

        <div class="card-body p-0">

            <?php if (empty($orders)): ?>

                <div class="text-center py-5">

                    <i class="bi bi-inbox display-4 text-muted"></i>

                    <h6 class="mt-3 text-muted">
                        Không tìm thấy đơn hàng
                    </h6>

                    <p class="text-muted mb-0">
                        Chưa có đơn hàng phù hợp với điều kiện tìm kiếm.
                    </p>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">

                            <tr>
                                <th class="ps-3">Mã đơn hàng</th>
                                <th>Khách hàng</th>
                                <th>Ngày đặt</th>
                                <th>Sản phẩm</th>
                                <th>Tổng tiền</th>
                                <th>Thanh toán</th>
                                <th>Trạng thái</th>
                                <th>Nhân viên xử lý gần nhất</th>
                                <th class="text-center">Thao tác</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($orders as $order): ?>

                                <?php
                                $orderStatus = $order['trang_thai_don_hang'];

                                $statusLabel = $statuses[$orderStatus] ?? $orderStatus;
                                $statusColor = $statusColors[$orderStatus] ?? 'secondary';

                                $paymentStatus = $order['trang_thai_thanh_toan'];
                                $pendingCancelCount = (int)$order['so_yeu_cau_huy_cho'];
                                ?>

                                <tr>

                                    <td class="ps-3">
                                        <div class="fw-bold text-primary">
                                            <?= orderIndexEscape($order['ma_so_don_hang']) ?>
                                        </div>

                                        <small class="text-muted">
                                            ID: <?= (int)$order['ma_don_hang'] ?>
                                        </small>
                                    </td>

                                    <td>
                                        <div class="fw-semibold">
                                            <?= orderIndexEscape(
                                                $order['ten_khach_hang'] ?: $order['ten_nguoi_nhan']
                                            ) ?>
                                        </div>

                                        <small class="text-muted">
                                            <i class="bi bi-telephone me-1"></i>
                                            <?= orderIndexEscape($order['sdt_nguoi_nhan']) ?>
                                        </small>
                                    </td>

                                    <td>
                                        <?= date('d/m/Y', strtotime($order['ngay_dat'])) ?>
                                        <br>

                                        <small class="text-muted">
                                            <?= date('H:i', strtotime($order['ngay_dat'])) ?>
                                        </small>
                                    </td>

                                    <td>
                                        <?= number_format((int)$order['tong_san_pham']) ?>
                                    </td>

                                    <td class="fw-bold text-danger">
                                        <?= formatOrderMoney($order['tong_tien']) ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-<?= $paymentColors[$paymentStatus] ?? 'secondary' ?>">
                                            <?= orderIndexEscape(
                                                $paymentLabels[$paymentStatus] ?? $paymentStatus
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="badge bg-<?= $statusColor ?>">
                                            <?= orderIndexEscape($statusLabel) ?>
                                        </span>

                                        <?php if ($pendingCancelCount > 0): ?>

                                            <div class="mt-2">
                                                <span class="badge bg-danger">
                                                    <i class="bi bi-exclamation-circle me-1"></i>
                                                    <?= $pendingCancelCount ?>
                                                    yêu cầu hủy chờ xử lý
                                                </span>
                                            </div>

                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if (!empty($order['nhan_vien_xu_ly'])): ?>

                                            <span class="fw-semibold">
                                                <i class="bi bi-person-check me-1 text-success"></i>
                                                <?= orderIndexEscape($order['nhan_vien_xu_ly']) ?>
                                            </span>

                                        <?php else: ?>

                                            <span class="text-muted small">
                                                Chưa có thông tin
                                            </span>

                                        <?php endif; ?>
                                    </td>

                                    <td class="text-center">

                                        <div class="d-inline-flex flex-wrap justify-content-center gap-1">
                                            <a
                                                href="order_detail.php?id=<?= (int)$order['ma_don_hang'] ?>"
                                                class="btn btn-sm <?= $pendingCancelCount > 0 ? 'btn-danger' : 'btn-outline-primary' ?>"
                                                title="Xem chi tiết"
                                            >
                                                <i class="bi bi-eye"></i>
                                                Chi tiết
                                            </a>

                                            <a
                                                href="order_invoice.php?id=<?= (int)$order['ma_don_hang'] ?>"
                                                target="_blank"
                                                rel="noopener"
                                                class="btn btn-sm btn-outline-secondary"
                                                title="In hóa đơn"
                                            >
                                                <i class="bi bi-printer"></i>
                                            </a>
                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

        <!-- PHAN TRANG -->
        <?php if ($totalPages > 1): ?>

            <div class="card-footer bg-white">

                <nav aria-label="Phân trang đơn hàng">

                    <ul class="pagination justify-content-end mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="?<?= http_build_query(array_merge(
                                    $queryParams,
                                    ['page' => max(1, $page - 1)]
                                )) ?>"
                            >
                                Trước
                            </a>

                        </li>

                        <?php for (
                            $i = max(1, $page - 2);
                            $i <= min($totalPages, $page + 2);
                            $i++
                        ): ?>

                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                <a
                                    class="page-link"
                                    href="?<?= http_build_query(array_merge(
                                        $queryParams,
                                        ['page' => $i]
                                    )) ?>"
                                >
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="?<?= http_build_query(array_merge(
                                    $queryParams,
                                    ['page' => min($totalPages, $page + 1)]
                                )) ?>"
                            >
                                Sau
                            </a>

                        </li>

                    </ul>

                </nav>

            </div>

        <?php endif; ?>

    </div>

</div>
