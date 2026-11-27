<?php
// =====================================================
// HP COMPUTER - CUSTOMER WARRANTY
// FILE: modules/customers/warranty.php
// CHUC NANG: DANH SACH PHIEU BAO HANH CUA KHACH HANG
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

if (!function_exists('customer_warranty_escape')) {
    function customer_warranty_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('customer_warranty_status')) {
    function customer_warranty_status(string $status): array
    {
        $statuses = [
            'RECEIVED' => [
                'label' => 'Đã tiếp nhận',
                'class' => 'bg-primary'
            ],
            'CHECKING' => [
                'label' => 'Đang kiểm tra',
                'class' => 'bg-info text-dark'
            ],
            'REPAIRING' => [
                'label' => 'Đang sửa chữa',
                'class' => 'bg-warning text-dark'
            ],
            'WAITING_PARTS' => [
                'label' => 'Chờ linh kiện',
                'class' => 'bg-secondary'
            ],
            'COMPLETED' => [
                'label' => 'Đã hoàn thành',
                'class' => 'bg-success'
            ],
            'REJECTED' => [
                'label' => 'Từ chối bảo hành',
                'class' => 'bg-danger'
            ],
            'RETURNED' => [
                'label' => 'Đã trả sản phẩm',
                'class' => 'bg-dark'
            ]
        ];

        return $statuses[$status] ?? [
            'label' => 'Không xác định',
            'class' => 'bg-secondary'
        ];
    }
}

// =====================================================
// 3. LAY THONG TIN KHACH HANG
// =====================================================

$maKhachHang = 0;
$customerError = '';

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
    error_log('Customer warranty customer error: ' . $e->getMessage());

    $customerError = 'Không thể tải thông tin khách hàng.';
}

// =====================================================
// 4. NHAN THAM SO TIM KIEM VA LOC
// =====================================================

$keyword = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$allowedStatuses = [
    '',
    'RECEIVED',
    'CHECKING',
    'REPAIRING',
    'WAITING_PARTS',
    'COMPLETED',
    'REJECTED',
    'RETURNED'
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

// =====================================================
// 5. LAY DANH SACH PHIEU BAO HANH
// =====================================================

$warranties = [];
$pageError = '';

if ($customerError === '' && $maKhachHang > 0) {
    try {
        $sql = "
            SELECT
                pbh.ma_phieu_bao_hanh,
                pbh.ma_don_hang,
                pbh.ma_so_phieu,
                pbh.ma_san_pham,
                pbh.ngay_mua,
                pbh.ngay_bat_dau_bao_hanh,
                pbh.ngay_ket_thuc_bao_hanh,
                pbh.ngay_tiep_nhan,
                pbh.mo_ta_loi,
                pbh.trang_thai,

                dh.ma_so_don_hang,

                sp.ten_san_pham,
                sp.ma_sku

            FROM phieu_bao_hanh pbh

            INNER JOIN don_hang dh
                ON pbh.ma_don_hang = dh.ma_don_hang

            LEFT JOIN san_pham sp
                ON pbh.ma_san_pham = sp.ma_san_pham

            WHERE pbh.ma_khach_hang = :ma_khach_hang
        ";

        $params = [
            ':ma_khach_hang' => $maKhachHang
        ];

        // TIM KIEM
        if ($keyword !== '') {
            $sql .= "
                AND (
                    pbh.ma_so_phieu LIKE :keyword
                    OR sp.ten_san_pham LIKE :keyword
                    OR sp.ma_sku LIKE :keyword
                    OR dh.ma_so_don_hang LIKE :keyword
                )
            ";

            $params[':keyword'] = '%' . $keyword . '%';
        }

        // LOC TRANG THAI
        if ($statusFilter !== '') {
            $sql .= "
                AND pbh.trang_thai = :trang_thai
            ";

            $params[':trang_thai'] = $statusFilter;
        }

        $sql .= "
            ORDER BY
                pbh.ngay_tiep_nhan DESC,
                pbh.ma_phieu_bao_hanh DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $warranties = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('Customer warranty list error: ' . $e->getMessage());

        $pageError = 'Không thể tải danh sách phiếu bảo hành. Vui lòng thử lại sau.';
    }
}

// =====================================================
// 6. THONG KE
// =====================================================

$totalWarranties = count($warranties);

$statusCounts = [
    'RECEIVED' => 0,
    'CHECKING' => 0,
    'REPAIRING' => 0,
    'WAITING_PARTS' => 0,
    'COMPLETED' => 0,
    'REJECTED' => 0,
    'RETURNED' => 0
];

foreach ($warranties as $warranty) {
    $status = $warranty['trang_thai'];

    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }
}

// =====================================================
// 7. PHAN TRANG
// =====================================================

$itemsPerPage = 8;

$currentPage = filter_var(
    $_GET['page'] ?? 1,
    FILTER_VALIDATE_INT
);

if ($currentPage === false || $currentPage === null) {
    $currentPage = 1;
}

$currentPage = max(1, (int)$currentPage);

$totalPages = (int)ceil(
    $totalWarranties / $itemsPerPage
);

if ($totalPages > 0 && $currentPage > $totalPages) {
    $currentPage = $totalPages;
}

$offset = ($currentPage - 1) * $itemsPerPage;

$paginatedWarranties = array_slice(
    $warranties,
    $offset,
    $itemsPerPage
);

$displayStart = $totalWarranties > 0
    ? $offset + 1
    : 0;

$displayEnd = min(
    $offset + $itemsPerPage,
    $totalWarranties
);

$paginationParams = [];

if ($keyword !== '') {
    $paginationParams['q'] = $keyword;
}

if ($statusFilter !== '') {
    $paginationParams['status'] = $statusFilter;
}

if (!function_exists('customer_warranty_page_url')) {
    function customer_warranty_page_url(
        int $page,
        array $params
    ): string {
        $params['page'] = $page;

        return rtrim(BASE_URL, '/') .
            '/modules/customers/warranty.php?' .
            http_build_query($params);
    }
}

$paginationStart = max(1, $currentPage - 2);

$paginationEnd = min(
    $totalPages,
    $currentPage + 2
);

// =====================================================
// 8. TIEU DE TRANG
// =====================================================

$pageTitle = 'Yêu cầu bảo hành - HP COMPUTER';

// =====================================================
// 9. GIAO DIEN KHACH HANG
// =====================================================

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<style>
.customer-warranty-page {
    background: #f5f7fb;
    min-height: 65vh;
    padding: 35px 0 55px;
}

.warranty-banner {
    background: linear-gradient(135deg, #0d47a1, #1976d2);
    color: #fff;
    border-radius: 16px;
    padding: 30px;
    margin-bottom: 28px;
}

.warranty-banner h1 {
    font-size: 28px;
    font-weight: 800;
}

.warranty-banner p {
    margin-bottom: 0;
    opacity: .9;
}

.warranty-stat {
    background: #fff;
    border-radius: 12px;
    padding: 18px;
    height: 100%;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.warranty-stat-number {
    color: #0d6efd;
    font-size: 25px;
    font-weight: 800;
}

.warranty-filter,
.warranty-list {
    background: #fff;
    border-radius: 14px;
    padding: 22px;
    margin-bottom: 25px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.warranty-filter label {
    font-weight: 600;
    font-size: 14px;
    margin-bottom: 7px;
}

.warranty-table th {
    background: #f8f9fa;
    white-space: nowrap;
    font-size: 13px;
}

.warranty-table td {
    vertical-align: middle;
    font-size: 14px;
}

.warranty-code {
    font-weight: 700;
    color: #0d6efd;
}

.warranty-product {
    font-weight: 650;
    color: #212529;
}

.warranty-date {
    white-space: nowrap;
    color: #6c757d;
    font-size: 13px;
}

.warranty-empty {
    text-align: center;
    padding: 55px 15px;
    color: #6c757d;
}

.warranty-empty i {
    font-size: 60px;
    color: #adb5bd;
}

.warranty-pagination {
    background: #fff;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 3px 15px rgba(0,0,0,.04);
}

.warranty-pagination .page-link {
    color: #0d6efd;
    border-radius: 7px;
    margin: 0 3px;
    min-width: 38px;
    text-align: center;
    font-weight: 600;
}

.warranty-pagination .page-item.active .page-link {
    background: #0d6efd;
    border-color: #0d6efd;
    color: #fff;
}

.warranty-pagination-info {
    font-size: 13px;
    color: #6c757d;
}

@media (max-width: 576px) {
    .warranty-banner {
        padding: 22px 18px;
    }

    .warranty-banner h1 {
        font-size: 23px;
    }

    .warranty-filter,
    .warranty-list {
        padding: 15px;
    }
}
</style>

<main class="customer-warranty-page">

    <div class="container">

        <!-- BANNER -->
        <section class="warranty-banner">

            <div class="row align-items-center">

                <div class="col-lg-8">

                    <h1>
                        <i class="bi bi-shield-check me-2"></i>
                        Yêu cầu bảo hành
                    </h1>

                    <p>
                        Theo dõi các yêu cầu bảo hành sản phẩm
                        và cập nhật quá trình xử lý tại HP COMPUTER.
                    </p>

                </div>

                <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">

                    <i class="bi bi-tools"
                       style="font-size: 75px; opacity: .85;"></i>

                </div>

            </div>

        </section>

        <!-- THONG BAO LOI -->
        <?php if ($customerError !== ''): ?>

            <div class="alert alert-danger">
                <?= customer_warranty_escape($customerError) ?>
            </div>

        <?php endif; ?>

        <!-- THONG KE -->
        <div class="row g-3 mb-4">

            <div class="col-12 col-md-6">

                <div class="warranty-stat">

                    <div class="text-muted small">
                        Tổng số phiếu bảo hành
                    </div>

                    <div class="warranty-stat-number">
                        <?= $totalWarranties ?>
                    </div>

                </div>

            </div>

            <div class="col-12 col-md-6">

                <div class="warranty-stat">

                    <div class="text-muted small">
                        Phiếu đang xử lý
                    </div>

                    <div class="warranty-stat-number">
                        <?= $statusCounts['RECEIVED']
                            + $statusCounts['CHECKING']
                            + $statusCounts['REPAIRING']
                            + $statusCounts['WAITING_PARTS'] ?>
                    </div>

                </div>

            </div>

        </div>

        <!-- BO LOC -->
        <section class="warranty-filter">

            <form method="GET"
                  action="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php">

                <div class="row g-3 align-items-end">

                    <div class="col-12 col-lg-5">

                        <label for="warrantySearch">
                            Tìm kiếm phiếu bảo hành
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="warrantySearch"
                            name="q"
                            value="<?= customer_warranty_escape($keyword) ?>"
                            placeholder="Mã phiếu, tên sản phẩm, mã đơn hàng..."
                        >

                    </div>

                    <div class="col-12 col-lg-4">

                        <label for="warrantyStatus">
                            Trạng thái xử lý
                        </label>

                        <select
                            class="form-select"
                            id="warrantyStatus"
                            name="status">

                            <option value="">
                                Tất cả trạng thái
                            </option>

                            <?php
                            $statusOptions = [
                                'RECEIVED' => 'Đã tiếp nhận',
                                'CHECKING' => 'Đang kiểm tra',
                                'REPAIRING' => 'Đang sửa chữa',
                                'WAITING_PARTS' => 'Chờ linh kiện',
                                'COMPLETED' => 'Đã hoàn thành',
                                'REJECTED' => 'Từ chối bảo hành',
                                'RETURNED' => 'Đã trả sản phẩm'
                            ];
                            ?>

                            <?php foreach ($statusOptions as $value => $label): ?>

                                <option
                                    value="<?= customer_warranty_escape($value) ?>"
                                    <?= $statusFilter === $value ? 'selected' : '' ?>>

                                    <?= customer_warranty_escape($label) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-12 col-lg-3 d-flex gap-2">

                        <button type="submit"
                                class="btn btn-primary flex-grow-1">

                            <i class="bi bi-search me-1"></i>
                            Tìm kiếm

                        </button>

                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
                           class="btn btn-outline-secondary"
                           title="Xóa bộ lọc">

                            <i class="bi bi-arrow-counterclockwise"></i>

                        </a>

                    </div>

                </div>

            </form>

        </section>

        <!-- DANH SACH PHIEU -->
        <section class="warranty-list">

            <div class="d-flex justify-content-between
                        align-items-center flex-wrap gap-3 mb-4">

                <h4 class="mb-0 fw-bold">

                    <i class="bi bi-clipboard-check me-2 text-primary"></i>

                    Danh sách phiếu bảo hành

                </h4>

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty_create.php"
                   class="btn btn-primary">

                    <i class="bi bi-plus-circle me-1"></i>
                    Gửi yêu cầu bảo hành

                </a>

            </div>

            <?php if ($pageError !== ''): ?>

                <div class="alert alert-danger">
                    <?= customer_warranty_escape($pageError) ?>
                </div>

            <?php elseif ($maKhachHang <= 0): ?>

                <div class="warranty-empty">

                    <i class="bi bi-person-exclamation"></i>

                    <h5 class="mt-3">
                        Chưa có thông tin khách hàng
                    </h5>

                    <p>
                        Vui lòng cập nhật hồ sơ khách hàng trước khi sử dụng bảo hành.
                    </p>

                    <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/account.php"
                       class="btn btn-primary">

                        Cập nhật hồ sơ

                    </a>

                </div>

            <?php elseif (empty($warranties)): ?>

                <div class="warranty-empty">

                    <i class="bi bi-shield-check"></i>

                    <h5 class="mt-3">
                        Chưa có phiếu bảo hành
                    </h5>

                    <p>
                        Các yêu cầu bảo hành của bạn sẽ xuất hiện tại đây.
                    </p>

                    <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty_create.php"
                       class="btn btn-primary mt-2">

                        <i class="bi bi-plus-circle me-1"></i>
                        Gửi yêu cầu bảo hành

                    </a>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover warranty-table">

                        <thead>

                            <tr>
                                <th>Mã phiếu</th>
                                <th>Sản phẩm</th>
                                <th>Đơn hàng</th>
                                <th>Ngày tiếp nhận</th>
                                <th>Hạn bảo hành</th>
                                <th>Trạng thái</th>
                                <th class="text-center">Thao tác</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($paginatedWarranties as $warranty): ?>

                                <?php
                                $statusInfo = customer_warranty_status(
                                    $warranty['trang_thai']
                                );
                                ?>

                                <tr>

                                    <td>

                                        <div class="warranty-code">

                                            <?= customer_warranty_escape(
                                                $warranty['ma_so_phieu']
                                            ) ?>

                                        </div>

                                    </td>

                                    <td>

                                        <div class="warranty-product">

                                            <?= customer_warranty_escape(
                                                $warranty['ten_san_pham'] ?? 'Sản phẩm không xác định'
                                            ) ?>

                                        </div>

                                        <small class="text-muted">

                                            SKU:
                                            <?= customer_warranty_escape(
                                                $warranty['ma_sku'] ?? ''
                                            ) ?>

                                        </small>

                                    </td>

                                    <td>

                                        <?= customer_warranty_escape(
                                            $warranty['ma_so_don_hang']
                                        ) ?>

                                    </td>

                                    <td>

                                        <div class="warranty-date">

                                            <?= date(
                                                'd/m/Y H:i',
                                                strtotime($warranty['ngay_tiep_nhan'])
                                            ) ?>

                                        </div>

                                    </td>

                                    <td>

                                        <div class="warranty-date">

                                            <?= date(
                                                'd/m/Y',
                                                strtotime($warranty['ngay_ket_thuc_bao_hanh'])
                                            ) ?>

                                        </div>

                                    </td>

                                    <td>

                                        <span class="badge <?= $statusInfo['class'] ?>">

                                            <?= customer_warranty_escape(
                                                $statusInfo['label']
                                            ) ?>

                                        </span>

                                    </td>

                                    <td class="text-center">

                                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty_detail.php?id=<?= (int)$warranty['ma_phieu_bao_hanh'] ?>"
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

                <!-- THONG TIN PHAN TRANG -->
                <div class="d-flex justify-content-between
                            align-items-center flex-wrap gap-2 mt-3">

                    <div class="warranty-pagination-info">

                        Đang hiển thị
                        <strong><?= $displayStart ?></strong>
                        -
                        <strong><?= $displayEnd ?></strong>
                        trên tổng số
                        <strong><?= $totalWarranties ?></strong>
                        phiếu

                    </div>

                    <div class="warranty-pagination-info">

                        Trang
                        <strong><?= $currentPage ?></strong>
                        /
                        <strong><?= max(1, $totalPages) ?></strong>

                    </div>

                </div>

                <!-- PHAN TRANG -->
                <?php if ($totalPages > 1): ?>

                    <div class="warranty-pagination mt-3">

                        <nav aria-label="Phân trang bảo hành">

                            <ul class="pagination justify-content-center
                                       flex-wrap mb-0">

                                <li class="page-item
                                    <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                    <a class="page-link"
                                       href="<?= customer_warranty_escape(
                                           customer_warranty_page_url(
                                               1,
                                               $paginationParams
                                           )
                                       ) ?>">

                                        <i class="bi bi-chevron-double-left"></i>

                                    </a>

                                </li>

                                <li class="page-item
                                    <?= $currentPage <= 1 ? 'disabled' : '' ?>">

                                    <a class="page-link"
                                       href="<?= customer_warranty_escape(
                                           customer_warranty_page_url(
                                               max(1, $currentPage - 1),
                                               $paginationParams
                                           )
                                       ) ?>">

                                        <i class="bi bi-chevron-left"></i>

                                    </a>

                                </li>

                                <?php for (
                                    $pageNumber = $paginationStart;
                                    $pageNumber <= $paginationEnd;
                                    $pageNumber++
                                ): ?>

                                    <li class="page-item
                                        <?= $pageNumber === $currentPage ? 'active' : '' ?>">

                                        <a class="page-link"
                                           href="<?= customer_warranty_escape(
                                               customer_warranty_page_url(
                                                   $pageNumber,
                                                   $paginationParams
                                               )
                                           ) ?>">

                                            <?= $pageNumber ?>

                                        </a>

                                    </li>

                                <?php endfor; ?>

                                <li class="page-item
                                    <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                    <a class="page-link"
                                       href="<?= customer_warranty_escape(
                                           customer_warranty_page_url(
                                               min($totalPages, $currentPage + 1),
                                               $paginationParams
                                           )
                                       ) ?>">

                                        <i class="bi bi-chevron-right"></i>

                                    </a>

                                </li>

                                <li class="page-item
                                    <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">

                                    <a class="page-link"
                                       href="<?= customer_warranty_escape(
                                           customer_warranty_page_url(
                                               $totalPages,
                                               $paginationParams
                                           )
                                       ) ?>">

                                        <i class="bi bi-chevron-double-right"></i>

                                    </a>

                                </li>

                            </ul>

                        </nav>

                    </div>

                <?php endif; ?>

            <?php endif; ?>

        </section>

    </div>

</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
