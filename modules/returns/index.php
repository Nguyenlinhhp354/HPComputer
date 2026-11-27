<?php
// =====================================================
// HP COMPUTER
// FILE: modules/returns/index.php
// CHUC NANG: DANH SACH QUAN LY YEU CAU DOI TRA
// =====================================================

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('return_admin_escape')) {
    function return_admin_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('return_admin_money')) {
    function return_admin_money($value): string
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

if (!function_exists('return_admin_status')) {
    function return_admin_status($status): array
    {
        $statuses = [
            'PENDING' => [
                'label' => 'Chờ duyệt',
                'class' => 'warning'
            ],
            'APPROVED' => [
                'label' => 'Đã chấp thuận',
                'class' => 'primary'
            ],
            'REJECTED' => [
                'label' => 'Từ chối',
                'class' => 'danger'
            ],
            'RECEIVED' => [
                'label' => 'Đã nhận sản phẩm',
                'class' => 'info'
            ],
            'PROCESSING' => [
                'label' => 'Đang xử lý',
                'class' => 'primary'
            ],
            'EXCHANGED' => [
                'label' => 'Đã đổi sản phẩm',
                'class' => 'success'
            ],
            'REFUNDED' => [
                'label' => 'Đã hoàn tiền',
                'class' => 'success'
            ],
            'COMPLETED' => [
                'label' => 'Hoàn tất',
                'class' => 'success'
            ],
            'CANCELLED' => [
                'label' => 'Đã hủy',
                'class' => 'secondary'
            ]
        ];

        return $statuses[$status] ?? [
            'label' => 'Không xác định',
            'class' => 'secondary'
        ];
    }
}

// =====================================================
// 2. KHOI TAO BO LOC
// =====================================================

$keyword = trim($_GET['q'] ?? '');

$statusFilter = strtoupper(trim($_GET['status'] ?? ''));

$typeFilter = strtoupper(trim($_GET['type'] ?? ''));

$allowedStatuses = [
    'PENDING',
    'APPROVED',
    'REJECTED',
    'RECEIVED',
    'PROCESSING',
    'EXCHANGED',
    'REFUNDED',
    'COMPLETED',
    'CANCELLED'
];

$allowedTypes = [
    'EXCHANGE',
    'REFUND'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

if (!in_array($typeFilter, $allowedTypes, true)) {
    $typeFilter = '';
}

// =====================================================
// 3. PHAN TRANG
// =====================================================

$limit = 10;

$page = max(1, (int)($_GET['page'] ?? 1));

$totalRecords = 0;

$totalPages = 1;

$requests = [];

$stats = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'processing' => 0,
    'completed' => 0,
    'rejected' => 0
];

$pageError = '';

// =====================================================
// 4. THONG KE TONG QUAN
// =====================================================

try {

    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,

            SUM(
                CASE
                    WHEN trang_thai = 'PENDING'
                    THEN 1 ELSE 0
                END
            ) AS pending,

            SUM(
                CASE
                    WHEN trang_thai = 'APPROVED'
                    THEN 1 ELSE 0
                END
            ) AS approved,

            SUM(
                CASE
                    WHEN trang_thai IN ('RECEIVED', 'PROCESSING')
                    THEN 1 ELSE 0
                END
            ) AS processing,

            SUM(
                CASE
                    WHEN trang_thai IN (
                        'EXCHANGED',
                        'REFUNDED',
                        'COMPLETED'
                    )
                    THEN 1 ELSE 0
                END
            ) AS completed,

            SUM(
                CASE
                    WHEN trang_thai = 'REJECTED'
                    THEN 1 ELSE 0
                END
            ) AS rejected

        FROM yeu_cau_doi_tra
    ");

    $statsResult = $stmtStats->fetch(PDO::FETCH_ASSOC);

    if ($statsResult) {
        foreach ($stats as $key => $value) {
            $stats[$key] = (int)($statsResult[$key] ?? 0);
        }
    }

} catch (PDOException $e) {

    error_log('Return stats error: ' . $e->getMessage());

    $pageError = 'Không thể tải thống kê yêu cầu đổi trả.';
}

// =====================================================
// 5. DIEU KIEN TIM KIEM
// =====================================================

$where = [];

$params = [];

if ($keyword !== '') {

    $where[] = "(
        yc.ma_so_yeu_cau LIKE :keyword_code
        OR dh.ma_so_don_hang LIKE :keyword_order
        OR kh.ten_khach_hang LIKE :keyword_customer
        OR kh.so_dien_thoai LIKE :keyword_phone
        OR kh.email LIKE :keyword_email
        OR yc.mo_ta LIKE :keyword_description
    )";

    $searchValue = '%' . $keyword . '%';

    $params[':keyword_code'] = $searchValue;
    $params[':keyword_order'] = $searchValue;
    $params[':keyword_customer'] = $searchValue;
    $params[':keyword_phone'] = $searchValue;
    $params[':keyword_email'] = $searchValue;
    $params[':keyword_description'] = $searchValue;
}

if ($statusFilter !== '') {

    $where[] = 'yc.trang_thai = :status';

    $params[':status'] = $statusFilter;
}

if ($typeFilter !== '') {

    $where[] = 'yc.loai_yeu_cau = :type';

    $params[':type'] = $typeFilter;
}

$whereSql = '';

if (!empty($where)) {
    $whereSql = ' WHERE ' . implode(' AND ', $where);
}

// =====================================================
// 6. DEM TONG SO BAN GHI
// =====================================================

if ($pageError === '') {

    try {

        $sqlCount = "
            SELECT COUNT(*)

            FROM yeu_cau_doi_tra yc

            INNER JOIN don_hang dh
                ON yc.ma_don_hang = dh.ma_don_hang

            INNER JOIN khach_hang kh
                ON yc.ma_khach_hang = kh.ma_khach_hang

            $whereSql
        ";

        $stmtCount = $pdo->prepare($sqlCount);

        $stmtCount->execute($params);

        $totalRecords = (int)$stmtCount->fetchColumn();

        $totalPages = max(
            1,
            (int)ceil($totalRecords / $limit)
        );

        if ($page > $totalPages) {
            $page = $totalPages;
        }

    } catch (PDOException $e) {

        error_log('Return count error: ' . $e->getMessage());

        $pageError = 'Không thể đếm danh sách yêu cầu đổi trả.';
    }
}

// =====================================================
// 7. LAY DANH SACH YEU CAU
// =====================================================

if ($pageError === '') {

    try {

        $offset = ($page - 1) * $limit;

        $sql = "
            SELECT
                yc.ma_yeu_cau_doi_tra,
                yc.ma_so_yeu_cau,
                yc.ma_don_hang,
                yc.ma_khach_hang,
                yc.loai_yeu_cau,
                yc.ly_do,
                yc.mo_ta,
                yc.trang_thai,
                yc.so_tien_hoan,
                yc.ngay_tao,
                yc.ngay_cap_nhat,

                dh.ma_so_don_hang,

                kh.ten_khach_hang,
                kh.so_dien_thoai,
                kh.email,

                (
                    SELECT COUNT(*)
                    FROM chi_tiet_yeu_cau_doi_tra ct
                    WHERE ct.ma_yeu_cau_doi_tra = yc.ma_yeu_cau_doi_tra
                ) AS so_loai_san_pham,

                (
                    SELECT COALESCE(SUM(ct.so_luong), 0)
                    FROM chi_tiet_yeu_cau_doi_tra ct
                    WHERE ct.ma_yeu_cau_doi_tra = yc.ma_yeu_cau_doi_tra
                ) AS tong_so_luong,

                (
                    SELECT COALESCE(SUM(ct.tien_hoan), 0)
                    FROM chi_tiet_yeu_cau_doi_tra ct
                    WHERE ct.ma_yeu_cau_doi_tra = yc.ma_yeu_cau_doi_tra
                ) AS tien_hoan_du_kien

            FROM yeu_cau_doi_tra yc

            INNER JOIN don_hang dh
                ON yc.ma_don_hang = dh.ma_don_hang

            INNER JOIN khach_hang kh
                ON yc.ma_khach_hang = kh.ma_khach_hang

            $whereSql

            ORDER BY
                CASE
                    WHEN yc.trang_thai = 'PENDING'
                    THEN 0
                    ELSE 1
                END ASC,
                yc.ngay_tao DESC,
                yc.ma_yeu_cau_doi_tra DESC

            LIMIT :limit OFFSET :offset
        ";

        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        error_log('Return list error: ' . $e->getMessage());

        $pageError = 'Không thể tải danh sách yêu cầu đổi trả.';
    }
}

// =====================================================
// 8. HAM TAO URL PHAN TRANG
// =====================================================

$queryParams = [];

if ($keyword !== '') {
    $queryParams['q'] = $keyword;
}

if ($statusFilter !== '') {
    $queryParams['status'] = $statusFilter;
}

if ($typeFilter !== '') {
    $queryParams['type'] = $typeFilter;
}

$buildPageUrl = function (int $targetPage) use ($queryParams): string {

    $params = $queryParams;

    $params['page'] = $targetPage;

    return rtrim(BASE_URL, '/')
        . '/returns.php?'
        . http_build_query($params);
};

?>

<style>
.return-admin-page {
    padding-bottom: 35px;
}

.return-stat-card {
    background: #fff;
    border: 1px solid #edf0f4;
    border-radius: 12px;
    padding: 18px;
    height: 100%;
    box-shadow: 0 2px 8px rgba(0,0,0,.025);
}

.return-stat-label {
    color: #6c757d;
    font-size: 13px;
    margin-bottom: 7px;
}

.return-stat-value {
    font-size: 25px;
    font-weight: 800;
    color: #212529;
}

.return-stat-icon {
    width: 43px;
    height: 43px;
    border-radius: 11px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}

.return-filter-card {
    background: #fff;
    border: 1px solid #edf0f4;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
}

.return-table-card {
    background: #fff;
    border: 1px solid #edf0f4;
    border-radius: 12px;
    overflow: hidden;
}

.return-table {
    margin-bottom: 0;
    vertical-align: middle;
}

.return-table th {
    background: #f8f9fb;
    color: #495057;
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
    padding: 14px 12px;
}

.return-table td {
    padding: 14px 12px;
    font-size: 13px;
}

.return-code {
    color: #0d6efd;
    font-weight: 750;
    text-decoration: none;
}

.return-code:hover {
    text-decoration: underline;
}

.return-customer-name {
    font-weight: 700;
    color: #212529;
}

.return-sub-text {
    color: #6c757d;
    font-size: 12px;
    margin-top: 3px;
}

.return-empty {
    padding: 55px 15px;
    text-align: center;
    color: #6c757d;
}

.return-empty i {
    font-size: 42px;
    display: block;
    margin-bottom: 12px;
    color: #adb5bd;
}

.return-pagination {
    padding: 17px 20px;
    border-top: 1px solid #edf0f4;
}

@media (max-width: 768px) {
    .return-stat-value {
        font-size: 21px;
    }
}
</style>

<div class="container-fluid return-admin-page">

    <!-- TIEU DE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <h4 class="fw-bold mb-1">

                <i class="bi bi-arrow-left-right text-primary me-2"></i>

                Quản lý yêu cầu đổi trả

            </h4>

            <div class="text-muted small">
                Theo dõi và quản lý các yêu cầu đổi sản phẩm, trả hàng hoàn tiền.
            </div>

        </div>

    </div>

    <!-- LOI -->

    <?php if ($pageError !== ''): ?>

        <div class="alert alert-danger">

            <i class="bi bi-exclamation-triangle me-2"></i>

            <?= return_admin_escape($pageError) ?>

        </div>

    <?php else: ?>

        <!-- THONG KE -->

        <div class="row g-3 mb-4">

            <div class="col-6 col-md-4 col-xl-2">

                <div class="return-stat-card">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="return-stat-label">
                                Tổng yêu cầu
                            </div>

                            <div class="return-stat-value">
                                <?= number_format($stats['total']) ?>
                            </div>

                        </div>

                        <div class="return-stat-icon bg-primary-subtle text-primary">
                            <i class="bi bi-file-earmark-text"></i>
                        </div>

                    </div>

                </div>

            </div>

            <div class="col-6 col-md-4 col-xl-2">

                <div class="return-stat-card">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="return-stat-label">
                                Chờ duyệt
                            </div>

                            <div class="return-stat-value text-warning">
                                <?= number_format($stats['pending']) ?>
                            </div>

                        </div>

                        <div class="return-stat-icon bg-warning-subtle text-warning">
                            <i class="bi bi-hourglass-split"></i>
                        </div>

                    </div>

                </div>

            </div>

            <div class="col-6 col-md-4 col-xl-2">

                <div class="return-stat-card">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="return-stat-label">
                                Đã chấp thuận
                            </div>

                            <div class="return-stat-value text-primary">
                                <?= number_format($stats['approved']) ?>
                            </div>

                        </div>

                        <div class="return-stat-icon bg-primary-subtle text-primary">
                            <i class="bi bi-check-circle"></i>
                        </div>

                    </div>

                </div>

            </div>

            <div class="col-6 col-md-4 col-xl-2">

                <div class="return-stat-card">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="return-stat-label">
                                Đang xử lý
                            </div>

                            <div class="return-stat-value text-info">
                                <?= number_format($stats['processing']) ?>
                            </div>

                        </div>

                        <div class="return-stat-icon bg-info-subtle text-info">
                            <i class="bi bi-gear"></i>
                        </div>

                    </div>

                </div>

            </div>

            <div class="col-6 col-md-4 col-xl-2">

                <div class="return-stat-card">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="return-stat-label">
                                Hoàn tất
                            </div>

                            <div class="return-stat-value text-success">
                                <?= number_format($stats['completed']) ?>
                            </div>

                        </div>

                        <div class="return-stat-icon bg-success-subtle text-success">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>

                    </div>

                </div>

            </div>

            <div class="col-6 col-md-4 col-xl-2">

                <div class="return-stat-card">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="return-stat-label">
                                Bị từ chối
                            </div>

                            <div class="return-stat-value text-danger">
                                <?= number_format($stats['rejected']) ?>
                            </div>

                        </div>

                        <div class="return-stat-icon bg-danger-subtle text-danger">
                            <i class="bi bi-x-circle"></i>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- BO LOC -->

        <div class="return-filter-card">

            <form method="GET" action="<?= rtrim(BASE_URL, '/') ?>/returns.php">

                <div class="row g-3 align-items-end">

                    <div class="col-md-5">

                        <label class="form-label fw-semibold">
                            Tìm kiếm
                        </label>

                        <input
                            type="text"
                            name="q"
                            class="form-control"
                            placeholder="Mã yêu cầu, đơn hàng, khách hàng, SĐT..."
                            value="<?= return_admin_escape($keyword) ?>"
                        >

                    </div>

                    <div class="col-md-3">

                        <label class="form-label fw-semibold">
                            Loại yêu cầu
                        </label>

                        <select name="type" class="form-select">

                            <option value="">
                                Tất cả loại yêu cầu
                            </option>

                            <option value="EXCHANGE"
                                <?= $typeFilter === 'EXCHANGE' ? 'selected' : '' ?>>
                                Đổi sản phẩm
                            </option>

                            <option value="REFUND"
                                <?= $typeFilter === 'REFUND' ? 'selected' : '' ?>>
                                Trả hàng hoàn tiền
                            </option>

                        </select>

                    </div>

                    <div class="col-md-2">

                        <label class="form-label fw-semibold">
                            Trạng thái
                        </label>

                        <select name="status" class="form-select">

                            <option value="">
                                Tất cả trạng thái
                            </option>

                            <?php foreach ($allowedStatuses as $status): ?>

                                <?php $statusInfo = return_admin_status($status); ?>

                                <option
                                    value="<?= return_admin_escape($status) ?>"
                                    <?= $statusFilter === $status ? 'selected' : '' ?>
                                >
                                    <?= return_admin_escape($statusInfo['label']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-2">

                        <div class="d-flex gap-2">

                            <button type="submit" class="btn btn-primary flex-fill">

                                <i class="bi bi-search me-1"></i>
                                Lọc

                            </button>

                            <a href="<?= rtrim(BASE_URL, '/') ?>/returns.php"
                               class="btn btn-outline-secondary"
                               title="Xóa bộ lọc">

                                <i class="bi bi-arrow-counterclockwise"></i>

                            </a>

                        </div>

                    </div>

                </div>

            </form>

        </div>

        <!-- DANH SACH -->

        <div class="return-table-card">

            <div class="p-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">

                <div class="fw-bold">

                    <i class="bi bi-list-ul text-primary me-2"></i>

                    Danh sách yêu cầu đổi trả

                </div>

                <div class="text-muted small">

                    Tìm thấy
                    <strong><?= number_format($totalRecords) ?></strong>
                    yêu cầu

                </div>

            </div>

            <?php if (empty($requests)): ?>

                <div class="return-empty">

                    <i class="bi bi-inbox"></i>

                    <div class="fw-semibold">
                        Không tìm thấy yêu cầu đổi trả
                    </div>

                    <div class="small mt-1">
                        Hãy thử thay đổi từ khóa hoặc bộ lọc.
                    </div>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover return-table">

                        <thead>

                            <tr>

                                <th>Mã yêu cầu</th>

                                <th>Khách hàng</th>

                                <th>Đơn hàng</th>

                                <th>Loại yêu cầu</th>

                                <th>Sản phẩm</th>

                                <th>Tiền hoàn</th>

                                <th>Trạng thái</th>

                                <th>Ngày gửi</th>

                                <th class="text-center">Thao tác</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($requests as $item): ?>

                                <?php
                                $statusInfo = return_admin_status(
                                    $item['trang_thai']
                                );

                                $isExchange = $item['loai_yeu_cau'] === 'EXCHANGE';
                                ?>

                                <tr>

                                    <!-- MA YEU CAU -->

                                    <td>

                                        <a class="return-code"
                                           href="<?= rtrim(BASE_URL, '/') ?>/return_detail.php?id=<?= (int)$item['ma_yeu_cau_doi_tra'] ?>">

                                            <?= return_admin_escape($item['ma_so_yeu_cau']) ?>

                                        </a>

                                        <div class="return-sub-text">

                                            ID:
                                            #<?= (int)$item['ma_yeu_cau_doi_tra'] ?>

                                        </div>

                                    </td>

                                    <!-- KHACH HANG -->

                                    <td>

                                        <div class="return-customer-name">

                                            <?= return_admin_escape($item['ten_khach_hang']) ?>

                                        </div>

                                        <div class="return-sub-text">

                                            <?= return_admin_escape($item['so_dien_thoai']) ?>

                                        </div>

                                    </td>

                                    <!-- DON HANG -->

                                    <td>

                                        <span class="fw-semibold">

                                            <?= return_admin_escape($item['ma_so_don_hang']) ?>

                                        </span>

                                    </td>

                                    <!-- LOAI YEU CAU -->

                                    <td>

                                        <?php if ($isExchange): ?>

                                            <span class="badge bg-primary-subtle text-primary">
                                                <i class="bi bi-arrow-repeat me-1"></i>
                                                Đổi sản phẩm
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-success-subtle text-success">
                                                <i class="bi bi-cash-coin me-1"></i>
                                                Hoàn tiền
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <!-- SAN PHAM -->

                                    <td>

                                        <div class="fw-semibold">

                                            <?= (int)$item['so_loai_san_pham'] ?>
                                            loại sản phẩm

                                        </div>

                                        <div class="return-sub-text">

                                            Số lượng:
                                            <?= (int)$item['tong_so_luong'] ?>

                                        </div>

                                    </td>

                                    <!-- TIEN HOAN -->

                                    <td>

                                        <?php if (!$isExchange): ?>

                                            <div class="fw-bold text-success">

                                                <?= return_admin_money(
                                                    $item['so_tien_hoan'] > 0
                                                        ? $item['so_tien_hoan']
                                                        : $item['tien_hoan_du_kien']
                                                ) ?>

                                            </div>

                                            <div class="return-sub-text">
                                                Giá trị hoàn
                                            </div>

                                        <?php else: ?>

                                            <span class="text-muted">—</span>

                                        <?php endif; ?>

                                    </td>

                                    <!-- TRANG THAI -->

                                    <td>

                                        <span class="badge bg-<?= return_admin_escape($statusInfo['class']) ?>-subtle text-<?= return_admin_escape($statusInfo['class']) ?>">

                                            <?= return_admin_escape($statusInfo['label']) ?>

                                        </span>

                                    </td>

                                    <!-- NGAY TAO -->

                                    <td>

                                        <?= date(
                                            'd/m/Y',
                                            strtotime($item['ngay_tao'])
                                        ) ?>

                                        <div class="return-sub-text">

                                            <?= date(
                                                'H:i',
                                                strtotime($item['ngay_tao'])
                                            ) ?>

                                        </div>

                                    </td>

                                    <!-- THAO TAC -->

                                    <td class="text-center">

                                        <a href="<?= rtrim(BASE_URL, '/') ?>/return_detail.php?id=<?= (int)$item['ma_yeu_cau_doi_tra'] ?>"
                                           class="btn btn-sm btn-outline-primary"
                                           title="Xem chi tiết">

                                            <i class="bi bi-eye"></i>

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PHAN TRANG -->

                <?php if ($totalPages > 1): ?>

                    <div class="return-pagination">

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

                            <div class="text-muted small">

                                Hiển thị

                                <?= number_format(($page - 1) * $limit + 1) ?>

                                -

                                <?= number_format(min($page * $limit, $totalRecords)) ?>

                                trên tổng

                                <?= number_format($totalRecords) ?>

                                yêu cầu

                            </div>

                            <nav aria-label="Phân trang yêu cầu đổi trả">

                                <ul class="pagination pagination-sm mb-0">

                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= return_admin_escape($buildPageUrl(1)) ?>">

                                            <i class="bi bi-chevron-bar-left"></i>

                                        </a>

                                    </li>

                                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= return_admin_escape($buildPageUrl(max(1, $page - 1))) ?>">

                                            <i class="bi bi-chevron-left"></i>

                                        </a>

                                    </li>

                                    <?php
                                    $startPage = max(1, $page - 2);
                                    $endPage = min($totalPages, $page + 2);
                                    ?>

                                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                            <a class="page-link"
                                               href="<?= return_admin_escape($buildPageUrl($i)) ?>">

                                                <?= $i ?>

                                            </a>

                                        </li>

                                    <?php endfor; ?>

                                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= return_admin_escape($buildPageUrl(min($totalPages, $page + 1))) ?>">

                                            <i class="bi bi-chevron-right"></i>

                                        </a>

                                    </li>

                                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= return_admin_escape($buildPageUrl($totalPages)) ?>">

                                            <i class="bi bi-chevron-bar-right"></i>

                                        </a>

                                    </li>

                                </ul>

                            </nav>

                        </div>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>
