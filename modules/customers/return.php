<?php
// =====================================================
// HP COMPUTER - CUSTOMER RETURN LIST
// FILE: modules/customers/return.php
// CHUC NANG: DANH SACH YEU CAU DOI TRA CUA KHACH HANG
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

// =====================================================
// 1. KIEM TRA DANG NHAP
// =====================================================

if (
    empty($_SESSION['ma_nguoi_dung']) ||
    (int)($_SESSION['ma_vai_tro'] ?? 0) !== 6
) {
    header('Location: ' . rtrim(BASE_URL, '/') . '/login.php');
    exit;
}

$maNguoiDung = (int)$_SESSION['ma_nguoi_dung'];

// =====================================================
// 2. HAM HO TRO
// =====================================================

if (!function_exists('customer_return_escape')) {
    function customer_return_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('customer_return_money')) {
    function customer_return_money($value): string
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

if (!function_exists('customer_return_status')) {
    function customer_return_status($status): array
    {
        $statuses = [
            'PENDING' => [
                'label' => 'Chờ cửa hàng duyệt',
                'class' => 'warning',
                'icon' => 'bi-hourglass-split'
            ],
            'APPROVED' => [
                'label' => 'Đã chấp thuận',
                'class' => 'primary',
                'icon' => 'bi-check-circle'
            ],
            'REJECTED' => [
                'label' => 'Từ chối',
                'class' => 'danger',
                'icon' => 'bi-x-circle'
            ],
            'RECEIVED' => [
                'label' => 'Đã nhận sản phẩm',
                'class' => 'info',
                'icon' => 'bi-box-seam'
            ],
            'PROCESSING' => [
                'label' => 'Đang xử lý',
                'class' => 'primary',
                'icon' => 'bi-gear'
            ],
            'EXCHANGED' => [
                'label' => 'Đã đổi sản phẩm',
                'class' => 'success',
                'icon' => 'bi-arrow-repeat'
            ],
            'REFUNDED' => [
                'label' => 'Đã hoàn tiền',
                'class' => 'success',
                'icon' => 'bi-cash-coin'
            ],
            'COMPLETED' => [
                'label' => 'Hoàn tất',
                'class' => 'success',
                'icon' => 'bi-check-circle-fill'
            ],
            'CANCELLED' => [
                'label' => 'Đã hủy',
                'class' => 'secondary',
                'icon' => 'bi-slash-circle'
            ]
        ];

        return $statuses[$status] ?? [
            'label' => 'Không xác định',
            'class' => 'secondary',
            'icon' => 'bi-question-circle'
        ];
    }
}

// =====================================================
// 3. LAY MA KHACH HANG
// =====================================================

$maKhachHang = 0;

$pageError = '';

try {
    $stmtCustomer = $pdo->prepare("
        SELECT ma_khach_hang
        FROM khach_hang
        WHERE ma_nguoi_dung = :ma_nguoi_dung
        LIMIT 1
    ");

    $stmtCustomer->execute([
        ':ma_nguoi_dung' => $maNguoiDung
    ]);

    $customer = $stmtCustomer->fetch(PDO::FETCH_ASSOC);

    if ($customer) {
        $maKhachHang = (int)$customer['ma_khach_hang'];
    }

} catch (PDOException $e) {
    error_log('Customer return profile error: ' . $e->getMessage());

    $pageError = 'Không thể tải thông tin khách hàng.';
}

// =====================================================
// 4. BO LOC VA TIM KIEM
// =====================================================

$keyword = trim($_GET['q'] ?? '');

$filterType = trim($_GET['type'] ?? '');

$filterStatus = trim($_GET['status'] ?? '');

$allowedTypes = [
    'EXCHANGE',
    'REFUND'
];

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

if (!in_array($filterType, $allowedTypes, true)) {
    $filterType = '';
}

if (!in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = '';
}

// =====================================================
// 5. PHAN TRANG
// =====================================================

$limit = 10;

$currentPage = max(1, (int)($_GET['page'] ?? 1));

$totalRecords = 0;

$totalPages = 1;

$offset = 0;

$returnRequests = [];

$statistics = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'processing' => 0,
    'completed' => 0
];

// =====================================================
// 6. LAY DU LIEU
// =====================================================

if ($maKhachHang > 0 && $pageError === '') {

    try {

        // -------------------------------------------------
        // 6.1 THONG KE
        // -------------------------------------------------

        $stmtStats = $pdo->prepare("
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
                        WHEN trang_thai IN (
                            'RECEIVED',
                            'PROCESSING'
                        )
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
                ) AS completed

            FROM yeu_cau_doi_tra

            WHERE ma_khach_hang = :ma_khach_hang
        ");

        $stmtStats->execute([
            ':ma_khach_hang' => $maKhachHang
        ]);

        $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

        if ($stats) {
            $statistics = [
                'total' => (int)$stats['total'],
                'pending' => (int)$stats['pending'],
                'approved' => (int)$stats['approved'],
                'processing' => (int)$stats['processing'],
                'completed' => (int)$stats['completed']
            ];
        }

        // -------------------------------------------------
        // 6.2 DIEU KIEN TIM KIEM
        // -------------------------------------------------

        $where = [
            'yc.ma_khach_hang = :ma_khach_hang'
        ];

        $params = [
            ':ma_khach_hang' => $maKhachHang
        ];

        if ($keyword !== '') {

            $where[] = "(
                yc.ma_so_yeu_cau LIKE :keyword_code
                OR dh.ma_so_don_hang LIKE :keyword_order
                OR yc.mo_ta LIKE :keyword_description
            )";

            $searchValue = '%' . $keyword . '%';

            $params[':keyword_code'] = $searchValue;
            $params[':keyword_order'] = $searchValue;
            $params[':keyword_description'] = $searchValue;
        }

        if ($filterType !== '') {
            $where[] = 'yc.loai_yeu_cau = :loai_yeu_cau';

            $params[':loai_yeu_cau'] = $filterType;
        }

        if ($filterStatus !== '') {
            $where[] = 'yc.trang_thai = :trang_thai';

            $params[':trang_thai'] = $filterStatus;
        }

        $whereSql = implode(' AND ', $where);

        // -------------------------------------------------
        // 6.3 DEM TONG SO BAN GHI
        // -------------------------------------------------

        $sqlCount = "
            SELECT COUNT(*)

            FROM yeu_cau_doi_tra yc

            INNER JOIN don_hang dh
                ON yc.ma_don_hang = dh.ma_don_hang

            WHERE $whereSql
        ";

        $stmtCount = $pdo->prepare($sqlCount);

        $stmtCount->execute($params);

        $totalRecords = (int)$stmtCount->fetchColumn();

        $totalPages = max(
            1,
            (int)ceil($totalRecords / $limit)
        );

        if ($currentPage > $totalPages) {
            $currentPage = $totalPages;
        }

        $offset = ($currentPage - 1) * $limit;

        // -------------------------------------------------
        // 6.4 LAY DANH SACH
        // -------------------------------------------------

        $sqlList = "
            SELECT
                yc.ma_yeu_cau_doi_tra,
                yc.ma_so_yeu_cau,
                yc.ma_don_hang,
                yc.loai_yeu_cau,
                yc.ly_do,
                yc.mo_ta,
                yc.trang_thai,
                yc.so_tien_hoan,
                yc.ngay_tao,
                yc.ngay_cap_nhat,

                yc.ly_do_tu_choi,

                dh.ma_so_don_hang,

                (
                    SELECT COUNT(*)
                    FROM chi_tiet_yeu_cau_doi_tra ct
                    WHERE ct.ma_yeu_cau_doi_tra =
                          yc.ma_yeu_cau_doi_tra
                ) AS so_loai_san_pham,

                (
                    SELECT COALESCE(SUM(ct.so_luong), 0)
                    FROM chi_tiet_yeu_cau_doi_tra ct
                    WHERE ct.ma_yeu_cau_doi_tra =
                          yc.ma_yeu_cau_doi_tra
                ) AS tong_so_luong

            FROM yeu_cau_doi_tra yc

            INNER JOIN don_hang dh
                ON yc.ma_don_hang = dh.ma_don_hang

            WHERE $whereSql

            ORDER BY yc.ngay_tao DESC,
                     yc.ma_yeu_cau_doi_tra DESC

            LIMIT $limit OFFSET $offset
        ";

        $stmtList = $pdo->prepare($sqlList);

        $stmtList->execute($params);

        $returnRequests = $stmtList->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        error_log('Customer return list error: ' . $e->getMessage());

        $pageError = 'Không thể tải danh sách yêu cầu đổi trả.';
    }
}

// =====================================================
// 7. HAM TAO URL PHAN TRANG
// =====================================================

$queryParams = [];

if ($keyword !== '') {
    $queryParams['q'] = $keyword;
}

if ($filterType !== '') {
    $queryParams['type'] = $filterType;
}

if ($filterStatus !== '') {
    $queryParams['status'] = $filterStatus;
}

function customer_return_page_url(
    int $page,
    array $queryParams
): string {
    $queryParams['page'] = $page;

    return rtrim(BASE_URL, '/')
        . '/modules/customers/return.php?'
        . http_build_query($queryParams);
}

// =====================================================
// 8. LAYOUT
// =====================================================

$pageTitle = 'Yêu cầu đổi trả của tôi - HP COMPUTER';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<style>
.customer-return-page {
    background: #f5f7fb;
    min-height: 65vh;
    padding: 35px 0 55px;
}

.customer-return-title {
    font-weight: 800;
    color: #212529;
}

.customer-return-subtitle {
    color: #6c757d;
    font-size: 14px;
}

.return-stat-card {
    background: #fff;
    border-radius: 14px;
    padding: 19px;
    height: 100%;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.return-stat-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 21px;
}

.return-stat-number {
    font-size: 25px;
    font-weight: 800;
    color: #212529;
}

.return-stat-label {
    font-size: 13px;
    color: #6c757d;
}

.return-list-card {
    background: #fff;
    border-radius: 15px;
    padding: 23px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.return-request-item {
    border: 1px solid #e9edf2;
    border-radius: 13px;
    padding: 19px;
    margin-bottom: 15px;
    transition: .2s;
}

.return-request-item:hover {
    border-color: #b7cdf5;
    box-shadow: 0 4px 13px rgba(13,110,253,.06);
}

.return-request-code {
    font-weight: 800;
    color: #0d6efd;
    font-size: 16px;
}

.return-request-meta {
    color: #6c757d;
    font-size: 13px;
}

.return-request-description {
    color: #495057;
    font-size: 14px;
    line-height: 1.6;
    white-space: normal;
    overflow-wrap: anywhere;
}

.return-empty {
    padding: 55px 20px;
    text-align: center;
}

.return-empty-icon {
    font-size: 65px;
    color: #adb5bd;
}

.return-filter .form-control,
.return-filter .form-select {
    min-height: 43px;
}

.return-pagination .page-link {
    border-radius: 8px;
    margin: 0 3px;
}

@media (max-width: 576px) {
    .return-list-card {
        padding: 16px;
    }

    .return-request-item {
        padding: 15px;
    }
}
</style>

<main class="customer-return-page">

    <div class="container">

        <!-- TIEU DE -->

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

            <div>

                <h2 class="customer-return-title mb-2">

                    <i class="bi bi-arrow-repeat text-primary me-2"></i>
                    Yêu cầu đổi trả của tôi

                </h2>

                <p class="customer-return-subtitle mb-0">
                    Theo dõi các yêu cầu đổi sản phẩm và hoàn tiền.
                </p>

            </div>

            <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return_create.php"
               class="btn btn-primary">

                <i class="bi bi-plus-circle me-2"></i>
                Tạo yêu cầu đổi trả

            </a>

        </div>

        <!-- LOI -->

        <?php if ($pageError !== ''): ?>

            <div class="alert alert-danger">

                <i class="bi bi-exclamation-triangle me-2"></i>

                <?= customer_return_escape($pageError) ?>

            </div>

        <?php endif; ?>

        <?php if ($maKhachHang <= 0): ?>

            <div class="alert alert-warning">

                Bạn chưa có hồ sơ khách hàng.

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/account.php"
                   class="alert-link">
                    Cập nhật hồ sơ tại đây.
                </a>

            </div>

        <?php else: ?>

            <!-- THONG KE -->

            <div class="row g-3 mb-4">

                <div class="col-6 col-lg">

                    <div class="return-stat-card">

                        <div class="return-stat-icon bg-primary-subtle text-primary mb-3">
                            <i class="bi bi-collection"></i>
                        </div>

                        <div class="return-stat-number">
                            <?= $statistics['total'] ?>
                        </div>

                        <div class="return-stat-label">
                            Tổng yêu cầu
                        </div>

                    </div>

                </div>

                <div class="col-6 col-lg">

                    <div class="return-stat-card">

                        <div class="return-stat-icon bg-warning-subtle text-warning mb-3">
                            <i class="bi bi-hourglass-split"></i>
                        </div>

                        <div class="return-stat-number">
                            <?= $statistics['pending'] ?>
                        </div>

                        <div class="return-stat-label">
                            Chờ duyệt
                        </div>

                    </div>

                </div>

                <div class="col-6 col-lg">

                    <div class="return-stat-card">

                        <div class="return-stat-icon bg-primary-subtle text-primary mb-3">
                            <i class="bi bi-check-circle"></i>
                        </div>

                        <div class="return-stat-number">
                            <?= $statistics['approved'] ?>
                        </div>

                        <div class="return-stat-label">
                            Đã chấp thuận
                        </div>

                    </div>

                </div>

                <div class="col-6 col-lg">

                    <div class="return-stat-card">

                        <div class="return-stat-icon bg-info-subtle text-info mb-3">
                            <i class="bi bi-gear"></i>
                        </div>

                        <div class="return-stat-number">
                            <?= $statistics['processing'] ?>
                        </div>

                        <div class="return-stat-label">
                            Đang xử lý
                        </div>

                    </div>

                </div>

                <div class="col-6 col-lg">

                    <div class="return-stat-card">

                        <div class="return-stat-icon bg-success-subtle text-success mb-3">
                            <i class="bi bi-check-circle-fill"></i>
                        </div>

                        <div class="return-stat-number">
                            <?= $statistics['completed'] ?>
                        </div>

                        <div class="return-stat-label">
                            Đã hoàn tất
                        </div>

                    </div>

                </div>

            </div>

            <!-- BO LOC -->

            <section class="return-list-card mb-4">

                <form method="GET"
                      action="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return.php"
                      class="row g-3 align-items-end return-filter">

                    <div class="col-lg-5">

                        <label class="form-label fw-semibold">
                            Tìm kiếm
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            name="q"
                            value="<?= customer_return_escape($keyword) ?>"
                            placeholder="Mã yêu cầu hoặc mã đơn hàng..."
                        >

                    </div>

                    <div class="col-lg-3">

                        <label class="form-label fw-semibold">
                            Loại yêu cầu
                        </label>

                        <select class="form-select" name="type">

                            <option value="">
                                Tất cả hình thức
                            </option>

                            <option value="EXCHANGE"
                                <?= $filterType === 'EXCHANGE' ? 'selected' : '' ?>>
                                Đổi sản phẩm
                            </option>

                            <option value="REFUND"
                                <?= $filterType === 'REFUND' ? 'selected' : '' ?>>
                                Hoàn tiền
                            </option>

                        </select>

                    </div>

                    <div class="col-lg-2">

                        <label class="form-label fw-semibold">
                            Trạng thái
                        </label>

                        <select class="form-select" name="status">

                            <option value="">
                                Tất cả trạng thái
                            </option>

                            <?php foreach ($allowedStatuses as $status): ?>

                                <?php $statusInfo = customer_return_status($status); ?>

                                <option
                                    value="<?= customer_return_escape($status) ?>"
                                    <?= $filterStatus === $status ? 'selected' : '' ?>
                                >
                                    <?= customer_return_escape($statusInfo['label']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-2 d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary flex-grow-1">

                            <i class="bi bi-search"></i>
                            Lọc

                        </button>

                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return.php"
                           class="btn btn-outline-secondary"
                           title="Xóa bộ lọc">

                            <i class="bi bi-arrow-counterclockwise"></i>

                        </a>

                    </div>

                </form>

            </section>

            <!-- DANH SACH -->

            <section class="return-list-card">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

                    <h5 class="fw-bold mb-0">

                        Danh sách yêu cầu

                    </h5>

                    <span class="text-muted small">

                        Tìm thấy <?= number_format($totalRecords) ?> yêu cầu

                    </span>

                </div>

                <?php if (empty($returnRequests)): ?>

                    <div class="return-empty">

                        <i class="bi bi-inbox return-empty-icon"></i>

                        <h5 class="fw-bold mt-3">
                            Chưa có yêu cầu đổi trả
                        </h5>

                        <p class="text-muted mb-3">
                            Bạn chưa gửi yêu cầu đổi sản phẩm hoặc hoàn tiền nào.
                        </p>

                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return_create.php"
                           class="btn btn-primary">

                            <i class="bi bi-plus-circle me-2"></i>
                            Gửi yêu cầu đầu tiên

                        </a>

                    </div>

                <?php else: ?>

                    <?php foreach ($returnRequests as $request): ?>

                        <?php
                        $statusInfo = customer_return_status(
                            $request['trang_thai']
                        );

                        $typeLabel = $request['loai_yeu_cau'] === 'EXCHANGE'
                            ? 'Đổi sản phẩm'
                            : 'Trả hàng - Hoàn tiền';
                        ?>

                        <article class="return-request-item">

                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">

                                <div>

                                    <div class="return-request-code mb-2">

                                        <?= customer_return_escape($request['ma_so_yeu_cau']) ?>

                                    </div>

                                    <div class="return-request-meta">

                                        <span class="me-3">

                                            <i class="bi bi-receipt me-1"></i>

                                            Đơn hàng:

                                            <strong>
                                                <?= customer_return_escape($request['ma_so_don_hang']) ?>
                                            </strong>

                                        </span>

                                        <span>

                                            <i class="bi bi-calendar3 me-1"></i>

                                            <?= date(
                                                'd/m/Y H:i',
                                                strtotime($request['ngay_tao'])
                                            ) ?>

                                        </span>

                                    </div>

                                </div>

                                <span class="badge bg-<?= customer_return_escape($statusInfo['class']) ?>-subtle text-<?= customer_return_escape($statusInfo['class']) ?> border">

                                    <i class="bi <?= customer_return_escape($statusInfo['icon']) ?> me-1"></i>

                                    <?= customer_return_escape($statusInfo['label']) ?>

                                </span>

                            </div>

                            <hr class="my-3">

                            <div class="row g-3">

                                <div class="col-sm-4">

                                    <div class="text-muted small mb-1">
                                        Hình thức
                                    </div>

                                    <div class="fw-semibold">
                                        <?= customer_return_escape($typeLabel) ?>
                                    </div>

                                </div>

                                <div class="col-sm-4">

                                    <div class="text-muted small mb-1">
                                        Sản phẩm
                                    </div>

                                    <div class="fw-semibold">
                                        <?= (int)$request['so_loai_san_pham'] ?> loại sản phẩm
                                        (<?= (int)$request['tong_so_luong'] ?> sản phẩm)
                                    </div>

                                </div>

                                <div class="col-sm-4">

                                    <div class="text-muted small mb-1">
                                        Tiền hoàn dự kiến
                                    </div>

                                    <div class="fw-semibold text-success">
                                        <?= customer_return_money($request['so_tien_hoan']) ?>
                                    </div>

                                </div>

                            </div>

                            <?php if (!empty($request['mo_ta'])): ?>

                                <div class="mt-3">

                                    <div class="text-muted small mb-1">
                                        Mô tả yêu cầu
                                    </div>

                                    <div class="return-request-description">

                                        <?= nl2br(
                                            customer_return_escape(
                                                $request['mo_ta']
                                            )
                                        ) ?>

                                    </div>

                                </div>

                            <?php endif; ?>

                            <?php if (
                                $request['trang_thai'] === 'REJECTED' &&
                                !empty($request['ly_do_tu_choi'])
                            ): ?>

                                <div class="alert alert-danger mt-3 mb-0">

                                    <strong>
                                        Lý do từ chối:
                                    </strong>

                                    <?= nl2br(
                                        customer_return_escape(
                                            $request['ly_do_tu_choi']
                                        )
                                    ) ?>

                                </div>

                            <?php endif; ?>

                            <div class="d-flex justify-content-end mt-3">

                                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return_detail.php?id=<?= (int)$request['ma_yeu_cau_doi_tra'] ?>"
                                   class="btn btn-outline-primary btn-sm">

                                    Xem chi tiết

                                    <i class="bi bi-arrow-right ms-1"></i>

                                </a>

                            </div>

                        </article>

                    <?php endforeach; ?>

                    <!-- PHAN TRANG -->

                    <?php if ($totalPages > 1): ?>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4">

                            <div class="text-muted small">

                                Hiển thị

                                <?= $offset + 1 ?>

                                -

                                <?= min($offset + $limit, $totalRecords) ?>

                                / <?= $totalRecords ?> yêu cầu

                            </div>

                            <nav class="return-pagination">

                                <ul class="pagination pagination-sm mb-0">

                                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= customer_return_escape(customer_return_page_url(1, $queryParams)) ?>">

                                            <i class="bi bi-chevron-double-left"></i>

                                        </a>

                                    </li>

                                    <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= customer_return_escape(customer_return_page_url(max(1, $currentPage - 1), $queryParams)) ?>">

                                            <i class="bi bi-chevron-left"></i>

                                        </a>

                                    </li>

                                    <?php
                                    $startPage = max(1, $currentPage - 2);

                                    $endPage = min(
                                        $totalPages,
                                        $currentPage + 2
                                    );
                                    ?>

                                    <?php for (
                                        $page = $startPage;
                                        $page <= $endPage;
                                        $page++
                                    ): ?>

                                        <li class="page-item <?= $page === $currentPage ? 'active' : '' ?>">

                                            <a class="page-link"
                                               href="<?= customer_return_escape(customer_return_page_url($page, $queryParams)) ?>">

                                                <?= $page ?>

                                            </a>

                                        </li>

                                    <?php endfor; ?>

                                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= customer_return_escape(customer_return_page_url(min($totalPages, $currentPage + 1), $queryParams)) ?>">

                                            <i class="bi bi-chevron-right"></i>

                                        </a>

                                    </li>

                                    <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                        <a class="page-link"
                                           href="<?= customer_return_escape(customer_return_page_url($totalPages, $queryParams)) ?>">

                                            <i class="bi bi-chevron-double-right"></i>

                                        </a>

                                    </li>

                                </ul>

                            </nav>

                        </div>

                    <?php endif; ?>

                <?php endif; ?>

            </section>

        <?php endif; ?>

    </div>

</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
