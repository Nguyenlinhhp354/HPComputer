<?php
// =====================================================
// HP COMPUTER
// FILE: modules/returns/detail.php
// CHUC NANG: CHI TIET VA XU LY YEU CAU DOI TRA
// BO SUNG: LUA CHON SAN PHAM THAY THE
// =====================================================

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('return_detail_admin_escape')) {
    function return_detail_admin_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('return_detail_admin_money')) {
    function return_detail_admin_money($value): string
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

if (!function_exists('return_detail_admin_status')) {
    function return_detail_admin_status($status): array
    {
        $statuses = [
            'PENDING' => ['label' => 'Chờ duyệt', 'class' => 'warning'],
            'APPROVED' => ['label' => 'Đã chấp thuận', 'class' => 'primary'],
            'REJECTED' => ['label' => 'Từ chối', 'class' => 'danger'],
            'RECEIVED' => ['label' => 'Đã nhận sản phẩm', 'class' => 'info'],
            'PROCESSING' => ['label' => 'Đang xử lý', 'class' => 'primary'],
            'EXCHANGED' => ['label' => 'Đã đổi sản phẩm', 'class' => 'success'],
            'REFUNDED' => ['label' => 'Đã hoàn tiền', 'class' => 'success'],
            'COMPLETED' => ['label' => 'Hoàn tất', 'class' => 'success'],
            'CANCELLED' => ['label' => 'Đã hủy', 'class' => 'secondary']
        ];

        return $statuses[$status] ?? [
            'label' => 'Không xác định',
            'class' => 'secondary'
        ];
    }
}

// =====================================================
// 2. KHOI TAO
// =====================================================

require_once __DIR__ . '/../../includes/inventory_return.php';
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$request = null;
$items = [];
$images = [];
$history = [];
$replacementProducts = [];
$pageError = '';

$maYeuCau = (int)$id;

// =====================================================
// 3. QUY TRINH TRANG THAI
// =====================================================

$allowedTransitions = [
    'PENDING' => ['APPROVED', 'REJECTED'],
    'APPROVED' => ['RECEIVED'],
    'RECEIVED' => ['PROCESSING'],
    'PROCESSING' => ['EXCHANGED', 'REFUNDED'],
    'EXCHANGED' => ['COMPLETED'],
    'REFUNDED' => ['COMPLETED'],
    'REJECTED' => [],
    'COMPLETED' => [],
    'CANCELLED' => []
];

// =====================================================
// 4. LAY THONG TIN YEU CAU
// =====================================================

try {
    $stmt = $pdo->prepare("
        SELECT
            yc.*,
            dh.ma_so_don_hang,
            dh.ngay_dat,
            dh.tong_tien,
            dh.trang_thai_don_hang,
            dh.trang_thai_thanh_toan,
            kh.ten_khach_hang,
            kh.so_dien_thoai,
            kh.email,
            kh.dia_chi,
            nd.ho_ten AS ten_nguoi_xu_ly
        FROM yeu_cau_doi_tra yc
        INNER JOIN don_hang dh
            ON yc.ma_don_hang = dh.ma_don_hang
        INNER JOIN khach_hang kh
            ON yc.ma_khach_hang = kh.ma_khach_hang
        LEFT JOIN nguoi_dung nd
            ON yc.ma_nguoi_xu_ly = nd.ma_nguoi_dung
        WHERE yc.ma_yeu_cau_doi_tra = :id
        LIMIT 1
    ");

    $stmt->execute([':id' => $maYeuCau]);
    $request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$request) {
        $pageError = 'Không tìm thấy yêu cầu đổi trả.';
    }

} catch (PDOException $e) {
    error_log('Return detail request error: ' . $e->getMessage());
    $pageError = 'Không thể tải thông tin yêu cầu đổi trả.';
}

// =====================================================
// 5. LAY SAN PHAM TRONG YEU CAU
// =====================================================

if ($request && $pageError === '') {
    try {
        $stmt = $pdo->prepare("
            SELECT
                ct.*, orig.quan_ly_serial AS original_serial,
                sp.ten_san_pham AS ten_san_pham_doi,
                sp.ma_sku AS sku_san_pham_doi
            FROM chi_tiet_yeu_cau_doi_tra ct
            JOIN san_pham orig ON orig.ma_san_pham=ct.ma_san_pham
            LEFT JOIN san_pham sp
                ON ct.ma_san_pham_doi = sp.ma_san_pham
            WHERE ct.ma_yeu_cau_doi_tra = :id
            ORDER BY ct.ma_chi_tiet_yeu_cau ASC
        ");

        $stmt->execute([':id' => $maYeuCau]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('Return detail items error: ' . $e->getMessage());
        $pageError = 'Không thể tải danh sách sản phẩm.';
    }
}

// =====================================================
// 6. LAY DANH SACH SAN PHAM THAY THE
// Chi lay san pham ACTIVE va ton kho lon hon 0
// =====================================================

if (
    $request &&
    $pageError === '' &&
    $request['loai_yeu_cau'] === 'EXCHANGE' &&
    $request['trang_thai'] === 'PROCESSING'
) {
    try {
        $stmt = $pdo->query("
            SELECT
                sp.ma_san_pham,
                sp.ma_sku,
                sp.ten_san_pham,
                sp.gia_ban,
                GREATEST(CAST(COALESCE(tk.so_luong,0) AS SIGNED)-CAST(COALESCE(tk.so_luong_giu,0) AS SIGNED),0) AS so_luong_ton
            FROM san_pham sp
            LEFT JOIN ton_kho tk
                ON sp.ma_san_pham = tk.ma_san_pham
            WHERE sp.trang_thai = 'ACTIVE'
            ORDER BY sp.ten_san_pham ASC
        ");

        $replacementProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('Return replacement products error: ' . $e->getMessage());
        $pageError = 'Không thể tải danh sách sản phẩm thay thế.';
    }
}

// =====================================================
// 7. LAY HINH ANH
// =====================================================

if ($request && $pageError === '') {
    try {
        $stmt = $pdo->prepare("
            SELECT *
            FROM hinh_anh_doi_tra
            WHERE ma_yeu_cau_doi_tra = :id
            ORDER BY ngay_tao ASC, ma_hinh_anh ASC
        ");

        $stmt->execute([':id' => $maYeuCau]);
        $images = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('Return detail images error: ' . $e->getMessage());
        $pageError = 'Không thể tải hình ảnh minh chứng.';
    }
}

// =====================================================
// 8. LAY LICH SU
// =====================================================

if ($request && $pageError === '') {
    try {
        $stmt = $pdo->prepare("
            SELECT
                ls.*,
                nd.ho_ten,
                nd.ten_dang_nhap
            FROM lich_su_doi_tra ls
            LEFT JOIN nguoi_dung nd
                ON ls.ma_nguoi_thuc_hien = nd.ma_nguoi_dung
            WHERE ls.ma_yeu_cau_doi_tra = :id
            ORDER BY
                ls.ngay_thuc_hien ASC,
                ls.ma_lich_su_doi_tra ASC
        ");

        $stmt->execute([':id' => $maYeuCau]);
        $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('Return detail history error: ' . $e->getMessage());
        $pageError = 'Không thể tải lịch sử xử lý.';
    }
}

// =====================================================
// 9. THONG TIN HIEN THI
// =====================================================

$reasonLabels = [
    'SAN_PHAM_BI_LOI' => 'Sản phẩm bị lỗi',
    'KHONG_DUNG_MO_TA' => 'Sản phẩm không đúng mô tả',
    'THIEU_PHU_KIEN' => 'Thiếu phụ kiện',
    'HU_HONG_KHI_NHAN' => 'Hư hỏng khi nhận hàng',
    'MUON_DOI_SAN_PHAM' => 'Muốn đổi sản phẩm khác',
    'KHONG_CON_NHU_CAU' => 'Không còn nhu cầu sử dụng',
    'LY_DO_KHAC' => 'Lý do khác'
];

$paymentMethods = [
    'CASH' => 'Tiền mặt',
    'BANK_TRANSFER' => 'Chuyển khoản ngân hàng',
    'ORIGINAL_PAYMENT' => 'Phương thức thanh toán ban đầu'
];

$canUpdate = co_quyen('return.update') || co_quyen('inventory.return.process');

$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';

unset($_SESSION['success'], $_SESSION['error']);

?>

<style>
.return-detail-admin {
    padding-bottom: 35px;
}

.return-admin-card {
    background: #fff;
    border: 1px solid #edf0f4;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 20px;
    box-shadow: 0 2px 8px rgba(0,0,0,.025);
}

.return-admin-card-title {
    font-weight: 750;
    margin-bottom: 20px;
    color: #212529;
}

.return-admin-info-label {
    font-size: 12px;
    color: #6c757d;
    margin-bottom: 5px;
}

.return-admin-info-value {
    font-weight: 650;
    color: #212529;
    overflow-wrap: anywhere;
}

.return-admin-product {
    border: 1px solid #e9edf2;
    border-radius: 10px;
    padding: 16px;
    margin-bottom: 12px;
}

.return-admin-product:last-child {
    margin-bottom: 0;
}

.return-admin-description {
    background: #f8faff;
    border: 1px solid #e4eaf5;
    border-radius: 10px;
    padding: 16px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.return-admin-image {
    width: 130px;
    height: 130px;
    object-fit: cover;
    border-radius: 9px;
    border: 1px solid #e1e5eb;
    transition: .2s;
}

.return-admin-image:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 14px rgba(0,0,0,.15);
}

.return-admin-history {
    padding-left: 30px;
    position: relative;
}

.return-admin-history-item {
    position: relative;
    padding-bottom: 25px;
}

.return-admin-history-item:last-child {
    padding-bottom: 0;
}

.return-admin-history-item::before {
    content: '';
    position: absolute;
    left: -22px;
    top: 10px;
    bottom: -1px;
    width: 2px;
    background: #e4e9f0;
}

.return-admin-history-item:last-child::before {
    display: none;
}

.return-admin-history-dot {
    position: absolute;
    left: -30px;
    top: 3px;
    width: 17px;
    height: 17px;
    border: 3px solid #0d6efd;
    border-radius: 50%;
    background: #fff;
}

.return-admin-history-item:first-child .return-admin-history-dot {
    background: #0d6efd;
}

.return-admin-history-content {
    border: 1px solid #edf0f4;
    border-radius: 10px;
    padding: 14px 16px;
}

.return-admin-history-date {
    color: #6c757d;
    font-size: 12px;
}

.return-admin-history-text {
    color: #495057;
    font-size: 14px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.return-admin-total {
    color: #198754;
    font-size: 23px;
    font-weight: 800;
}

.return-admin-form {
    border: 1px solid #dce7f7;
    background: #fbfdff;
    border-radius: 12px;
    padding: 22px;
}

.return-admin-form label {
    font-weight: 600;
    margin-bottom: 7px;
}

.return-admin-form .form-control,
.return-admin-form .form-select {
    border-radius: 8px;
}

.return-admin-form .form-text {
    font-size: 12px;
}

.return-admin-required {
    color: #dc3545;
}

.return-replacement-item {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 16px;
    margin-bottom: 14px;
}

.return-replacement-item:last-child {
    margin-bottom: 0;
}

.return-stock-label {
    font-size: 12px;
    color: #198754;
    margin-top: 5px;
}

.return-replacement-summary {
    background: #eef6ff;
    border: 1px solid #d8e8ff;
    border-radius: 10px;
    padding: 15px;
}

@media(max-width:576px) {
    .return-admin-card,
    .return-admin-form {
        padding: 17px;
    }

    .return-admin-image {
        width: 100px;
        height: 100px;
    }
}
</style>

<div class="container-fluid return-detail-admin">

    <!-- TIEU DE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <a href="<?= rtrim(BASE_URL, '/') ?>/returns.php"
               class="text-decoration-none small">

                <i class="bi bi-arrow-left me-1"></i>
                Quay lại danh sách đổi trả

            </a>

            <h4 class="fw-bold mt-3 mb-1">
                <i class="bi bi-file-earmark-text text-primary me-2"></i>
                Chi tiết yêu cầu đổi trả
            </h4>

            <div class="text-muted small">
                Xem thông tin khách hàng, sản phẩm và quá trình xử lý.
            </div>

        </div>

    </div>

    <?php if ($successMessage !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <i class="bi bi-check-circle me-2"></i>

            <?= return_detail_admin_escape($successMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <i class="bi bi-exclamation-triangle me-2"></i>

            <?= return_detail_admin_escape($errorMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <?php if ($pageError !== ''): ?>

        <div class="alert alert-danger">
            <?= return_detail_admin_escape($pageError) ?>
        </div>

    <?php elseif ($request): ?>

        <?php
        $statusInfo = return_detail_admin_status($request['trang_thai']);

        $isExchange = $request['loai_yeu_cau'] === 'EXCHANGE';

        $reasonLabel = $reasonLabels[$request['ly_do']]
            ?? $request['ly_do'];

        $nextStatuses = array_values(array_filter($allowedTransitions[$request['trang_thai']] ?? [], 'inv_return_allowed'));

        if ($isExchange) {
            $nextStatuses = array_values(array_filter(
                $nextStatuses,
                function ($status) {
                    return $status !== 'REFUNDED';
                }
            ));
        } else {
            $nextStatuses = array_values(array_filter(
                $nextStatuses,
                function ($status) {
                    return $status !== 'EXCHANGED';
                }
            ));
        }

        $statusLabels = [
            'APPROVED' => 'Chấp thuận yêu cầu',
            'REJECTED' => 'Từ chối yêu cầu',
            'RECEIVED' => 'Đã nhận sản phẩm',
            'PROCESSING' => 'Bắt đầu xử lý',
            'EXCHANGED' => 'Đã đổi sản phẩm',
            'REFUNDED' => 'Đã hoàn tiền',
            'COMPLETED' => 'Hoàn tất yêu cầu'
        ];

        $estimatedRefund = 0;

        foreach ($items as $item) {
            $estimatedRefund += (float)$item['tien_hoan'];
        }

        $canSelectReplacement =
            $canUpdate &&
            $isExchange &&
            $request['trang_thai'] === 'PROCESSING' &&
            in_array('EXCHANGED', $nextStatuses, true);
        ?>

        <!-- TONG QUAN -->

        <section class="return-admin-card">

            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">

                <div>

                    <div class="text-muted small mb-1">
                        Mã yêu cầu
                    </div>

                    <div class="fs-4 fw-bold text-primary">
                        <?= return_detail_admin_escape($request['ma_so_yeu_cau']) ?>
                    </div>

                    <div class="text-muted small mt-2">

                        Ngày gửi:

                        <?= date(
                            'd/m/Y H:i',
                            strtotime($request['ngay_tao'])
                        ) ?>

                    </div>

                </div>

                <span class="badge bg-<?= return_detail_admin_escape($statusInfo['class']) ?>-subtle text-<?= return_detail_admin_escape($statusInfo['class']) ?> border fs-6 p-2">

                    <?= return_detail_admin_escape($statusInfo['label']) ?>

                </span>

            </div>

            <hr class="my-4">

            <div class="row g-4">

                <div class="col-md-3">

                    <div class="return-admin-info-label">
                        Loại yêu cầu
                    </div>

                    <div class="return-admin-info-value">
                        <?= $isExchange ? 'Đổi sản phẩm' : 'Trả hàng hoàn tiền' ?>
                    </div>

                </div>

                <div class="col-md-3">

                    <div class="return-admin-info-label">
                        Mã đơn hàng
                    </div>

                    <div class="return-admin-info-value">
                        <?= return_detail_admin_escape($request['ma_so_don_hang']) ?>
                    </div>

                </div>

                <div class="col-md-3">

                    <div class="return-admin-info-label">
                        Ngày đặt hàng
                    </div>

                    <div class="return-admin-info-value">
                        <?= date('d/m/Y', strtotime($request['ngay_dat'])) ?>
                    </div>

                </div>

                <div class="col-md-3">

                    <div class="return-admin-info-label">
                        Tổng tiền đơn hàng
                    </div>

                    <div class="return-admin-info-value">
                        <?= return_detail_admin_money($request['tong_tien']) ?>
                    </div>

                </div>

            </div>

        </section>

        <!-- THONG TIN KHACH HANG -->

        <section class="return-admin-card">

            <h5 class="return-admin-card-title">
                <i class="bi bi-person-circle text-primary me-2"></i>
                Thông tin khách hàng
            </h5>

            <div class="row g-4">

                <div class="col-md-6">

                    <div class="return-admin-info-label">Họ tên</div>

                    <div class="return-admin-info-value">
                        <?= return_detail_admin_escape($request['ten_khach_hang']) ?>
                    </div>

                </div>

                <div class="col-md-6">

                    <div class="return-admin-info-label">Số điện thoại</div>

                    <div class="return-admin-info-value">
                        <?= return_detail_admin_escape($request['so_dien_thoai']) ?>
                    </div>

                </div>

                <div class="col-md-6">

                    <div class="return-admin-info-label">Email</div>

                    <div class="return-admin-info-value">
                        <?= return_detail_admin_escape($request['email']) ?>
                    </div>

                </div>

                <div class="col-md-6">

                    <div class="return-admin-info-label">Địa chỉ</div>

                    <div class="return-admin-info-value">
                        <?= return_detail_admin_escape($request['dia_chi']) ?>
                    </div>

                </div>

            </div>

        </section>

        <!-- SAN PHAM -->

        <section class="return-admin-card">

            <h5 class="return-admin-card-title">
                <i class="bi bi-box-seam text-primary me-2"></i>
                Sản phẩm yêu cầu đổi trả
            </h5>

            <?php if (empty($items)): ?>

                <div class="alert alert-warning mb-0">
                    Không có sản phẩm trong yêu cầu.
                </div>

            <?php else: ?>

                <?php $totalQuantity = 0; ?>

                <?php foreach ($items as $item): ?>

                    <?php $totalQuantity += (int)$item['so_luong']; ?>

                    <div class="return-admin-product">

                        <div class="row g-3 align-items-center">

                            <div class="col-md-6">

                                <div class="fw-bold">
                                    <?= return_detail_admin_escape($item['ten_san_pham']) ?>
                                </div>

                                <div class="text-muted small mt-1">
                                    Mã sản phẩm: #<?= (int)$item['ma_san_pham'] ?>
                                </div>

                                <?php if (!empty($item['ghi_chu'])): ?>

                                    <div class="text-muted small mt-2">
                                        Ghi chú:
                                        <?= return_detail_admin_escape($item['ghi_chu']) ?>
                                    </div>

                                <?php endif; ?>

                                <?php if (!empty($item['ma_san_pham_doi'])): ?>

                                    <div class="alert alert-info mt-2 mb-0 py-2 small">

                                        <strong>Sản phẩm thay thế:</strong>

                                        <?= return_detail_admin_escape(
                                            $item['ten_san_pham_doi']
                                            ?: ('Sản phẩm #' . $item['ma_san_pham_doi'])
                                        ) ?>

                                        <?php if (!empty($item['sku_san_pham_doi'])): ?>
                                            <br>
                                            SKU: <?= return_detail_admin_escape($item['sku_san_pham_doi']) ?>
                                        <?php endif; ?>

                                        <br>

                                        Số lượng đổi:
                                        <?= (int)$item['so_luong_doi'] ?>

                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="col-6 col-md-2">

                                <div class="return-admin-info-label">
                                    Số lượng
                                </div>

                                <div class="return-admin-info-value">
                                    <?= (int)$item['so_luong'] ?>
                                </div>

                            </div>

                            <div class="col-6 col-md-2">

                                <div class="return-admin-info-label">
                                    Đơn giá
                                </div>

                                <div class="return-admin-info-value">
                                    <?= return_detail_admin_money($item['don_gia']) ?>
                                </div>

                            </div>

                            <div class="col-12 col-md-2">

                                <div class="return-admin-info-label">
                                    Tiền hoàn dự kiến
                                </div>

                                <div class="fw-bold text-success">
                                    <?= return_detail_admin_money($item['tien_hoan']) ?>
                                </div>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

                <div class="d-flex flex-wrap justify-content-between gap-3 mt-3">

                    <div class="text-muted">
                        Tổng số lượng:
                        <strong><?= $totalQuantity ?> sản phẩm</strong>
                    </div>

                    <?php if (!$isExchange): ?>

                        <div class="text-end">

                            <div class="text-muted small">
                                Tổng tiền hoàn dự kiến
                            </div>

                            <div class="return-admin-total">
                                <?= return_detail_admin_money($estimatedRefund) ?>
                            </div>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- LY DO VA MO TA -->

        <section class="return-admin-card">

            <h5 class="return-admin-card-title">
                <i class="bi bi-chat-left-text text-primary me-2"></i>
                Lý do và mô tả yêu cầu
            </h5>

            <div class="mb-3">

                <div class="return-admin-info-label">Lý do</div>

                <div class="return-admin-info-value">
                    <?= return_detail_admin_escape($reasonLabel) ?>
                </div>

            </div>

            <div class="return-admin-description">

                <?= nl2br(return_detail_admin_escape($request['mo_ta'])) ?>

            </div>

        </section>

        <!-- HINH ANH -->

        <section class="return-admin-card">

            <h5 class="return-admin-card-title">
                <i class="bi bi-images text-primary me-2"></i>
                Hình ảnh minh chứng
            </h5>

            <?php if (empty($images)): ?>

                <p class="text-muted mb-0">
                    Khách hàng không gửi hình ảnh minh chứng.
                </p>

            <?php else: ?>

                <div class="d-flex flex-wrap gap-3">

                    <?php foreach ($images as $image): ?>

                        <?php
                        $imagePath = trim($image['duong_dan'] ?? '');

                        $imageUrl = rtrim(BASE_URL, '/')
                            . '/'
                            . ltrim($imagePath, '/');
                        ?>

                        <a href="<?= return_detail_admin_escape($imageUrl) ?>"
                           target="_blank"
                           rel="noopener noreferrer">

                            <img
                                src="<?= return_detail_admin_escape($imageUrl) ?>"
                                class="return-admin-image"
                                alt="Hình ảnh minh chứng"
                                loading="lazy"
                            >

                        </a>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- KET QUA XU LY -->

        <section class="return-admin-card">

            <h5 class="return-admin-card-title">
                <i class="bi bi-clipboard-check text-primary me-2"></i>
                Kết quả xử lý
            </h5>

            <?php if ($request['trang_thai'] === 'REJECTED'): ?>

                <div class="alert alert-danger">

                    <strong>Lý do từ chối</strong>

                    <div class="mt-2">

                        <?= !empty($request['ly_do_tu_choi'])
                            ? nl2br(return_detail_admin_escape($request['ly_do_tu_choi']))
                            : 'Chưa có lý do từ chối.' ?>

                    </div>

                </div>

            <?php endif; ?>

            <?php if (!empty($request['ket_qua_xu_ly'])): ?>

                <div class="mb-3">

                    <div class="return-admin-info-label">
                        Kết quả xử lý
                    </div>

                    <div class="return-admin-description">

                        <?= nl2br(
                            return_detail_admin_escape($request['ket_qua_xu_ly'])
                        ) ?>

                    </div>

                </div>

            <?php endif; ?>

            <?php if (!$isExchange): ?>

                <div class="row g-3">

                    <div class="col-md-6">

                        <div class="return-admin-info-label">
                            Phương thức hoàn tiền
                        </div>

                        <div class="return-admin-info-value">

                            <?= !empty($request['phuong_thuc_hoan_tien'])
                                ? return_detail_admin_escape(
                                    $paymentMethods[$request['phuong_thuc_hoan_tien']]
                                    ?? $request['phuong_thuc_hoan_tien']
                                )
                                : 'Chưa xác định' ?>

                        </div>

                    </div>

                    <div class="col-md-6">

                        <div class="return-admin-info-label">
                            Mã giao dịch hoàn tiền
                        </div>

                        <div class="return-admin-info-value">

                            <?= !empty($request['ma_giao_dich_hoan'])
                                ? return_detail_admin_escape($request['ma_giao_dich_hoan'])
                                : 'Chưa có' ?>

                        </div>

                    </div>

                    <div class="col-12">

                        <div class="return-admin-info-label">
                            Số tiền hoàn đã xác nhận
                        </div>

                        <div class="return-admin-total">
                            <?= return_detail_admin_money($request['so_tien_hoan']) ?>
                        </div>

                    </div>

                </div>

            <?php endif; ?>

            <?php if (!empty($request['ghi_chu'])): ?>

                <div class="mt-3">

                    <div class="return-admin-info-label">Ghi chú</div>

                    <div class="return-admin-description">

                        <?= nl2br(
                            return_detail_admin_escape($request['ghi_chu'])
                        ) ?>

                    </div>

                </div>

            <?php endif; ?>

            <hr>

            <div class="row g-3">

                <div class="col-md-6">

                    <div class="return-admin-info-label">
                        Người xử lý hiện tại
                    </div>

                    <div class="return-admin-info-value">

                        <?= return_detail_admin_escape(
                            $request['ten_nguoi_xu_ly'] ?: 'Chưa có'
                        ) ?>

                    </div>

                </div>

                <div class="col-md-6">

                    <div class="return-admin-info-label">
                        Ngày duyệt
                    </div>

                    <div class="return-admin-info-value">

                        <?= !empty($request['ngay_duyet'])
                            ? date('d/m/Y H:i', strtotime($request['ngay_duyet']))
                            : 'Chưa duyệt' ?>

                    </div>

                </div>

            </div>

        </section>

        <!-- FORM XU LY -->

        <?php
        $auditRows=[];
        try {
            $a=$pdo->prepare('SELECT a.*,ct.ten_san_pham FROM xu_ly_kho_doi_tra a JOIN chi_tiet_yeu_cau_doi_tra ct ON ct.ma_chi_tiet_yeu_cau=a.ma_chi_tiet_yeu_cau WHERE ct.ma_yeu_cau_doi_tra=?');
            $a->execute([$maYeuCau]); $auditRows=$a->fetchAll(PDO::FETCH_ASSOC);
            $ls=$pdo->prepare('SELECT x.loai,s.so_serial FROM serial_doi_tra_kho x JOIN serial_san_pham s ON s.ma_serial=x.ma_serial WHERE x.ma_chi_tiet_yeu_cau=? ORDER BY x.loai,s.so_serial');
        } catch (Throwable $e) { error_log($e->getMessage()); echo '<p class="text-danger">Không tải được chứng từ kho đổi trả. Kiểm tra migration giai đoạn 8.</p>'; }
        ?>
        <?php if ($auditRows): ?>
        <div class="card p-3 mb-3"><h5>Chứng từ xử lý kho đổi trả</h5>
            <?php foreach($auditRows as $a): ?>
            <div class="border-top py-2"><strong><?= return_detail_admin_escape($a['ten_san_pham']) ?></strong> — Nhập lại: <?= (int)$a['so_luong_dat'] ?>; hàng lỗi: <?= (int)$a['so_luong_loi'] ?>.
                <?php $ls->execute([$a['ma_chi_tiet_yeu_cau']]); foreach($ls->fetchAll(PDO::FETCH_ASSOC) as $sr): ?>
                    <div class="small"><?= return_detail_admin_escape($sr['loai']) ?>: <?= return_detail_admin_escape($sr['so_serial']) ?></div>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($canUpdate && !empty($nextStatuses)): ?>

            <section class="return-admin-card">

                <h5 class="return-admin-card-title">

                    <i class="bi bi-pencil-square text-primary me-2"></i>
                    Xử lý yêu cầu đổi trả

                </h5>

                <div class="return-admin-form">

                    <form
                        method="POST"
                        action="<?= rtrim(BASE_URL, '/') ?>/modules/returns/update_status.php"
                        id="returnUpdateForm"
                    >

                        <input
                            type="hidden"
                            name="ma_yeu_cau_doi_tra"
                            value="<?= $maYeuCau ?>"
                        >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= return_detail_admin_escape($_SESSION['csrf_token'] ?? '') ?>"
                        >

                        <div class="mb-3">

                            <label for="trang_thai_moi">
                                Trạng thái mới
                                <span class="return-admin-required">*</span>
                            </label>

                            <select
                                name="trang_thai_moi"
                                id="trang_thai_moi"
                                class="form-select"
                                required
                            >

                                <option value="">
                                    -- Chọn trạng thái --
                                </option>

                                <?php foreach ($nextStatuses as $nextStatus): ?>

                                    <option value="<?= return_detail_admin_escape($nextStatus) ?>">

                                        <?= return_detail_admin_escape(
                                            $statusLabels[$nextStatus] ?? $nextStatus
                                        ) ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <?php if ($request['trang_thai'] === 'PROCESSING'): ?>
                        <div id="returnStockGroup" class="border rounded p-3 mb-3 d-none">
                            <h6>Phân loại hàng trả (cập nhật kho khi xác nhận đổi hoặc hoàn tiền)</h6>
                            <p class="small text-muted">Chỉ hàng đã kiểm tra đạt chuẩn mới nhập lại tồn. Hàng lỗi để riêng, không cộng tồn. Đơn gốc phải có phiếu xuất xác nhận từ giai đoạn 4B. Serial xuất đổi được hệ thống chọn tự động từ hàng khả dụng.</p>
                            <?php foreach ($items as $item): $did=(int)$item['ma_chi_tiet_yeu_cau']; ?>
                            <div class="border-top py-2">
                                <strong><?= return_detail_admin_escape($item['ten_san_pham']) ?> — <?= (int)$item['so_luong'] ?> chiếc</strong>
                                <?php if ((int)$item['original_serial'] === 1): ?>
                                <label class="form-label d-block">Serial hàng đạt chuẩn (mỗi dòng một mã)</label>
                                <textarea class="form-control mb-2" name="serial_dat[<?= $did ?>]" rows="2"></textarea>
                                <label class="form-label">Serial hàng lỗi (mỗi dòng một mã)</label>
                                <textarea class="form-control" name="serial_loi[<?= $did ?>]" rows="2"></textarea>
                                <?php else: ?>
                                <label class="form-label d-block">Số lượng đạt chuẩn (còn lại là hàng lỗi)</label>
                                <input class="form-control" type="number" name="so_luong_dat[<?= $did ?>]" min="0" max="<?= (int)$item['so_luong'] ?>" step="1" placeholder="Nhập từ 0 đến <?= (int)$item['so_luong'] ?>">
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <!-- CHON SAN PHAM THAY THE -->

                        <?php if ($canSelectReplacement): ?>

                            <div
                                class="border rounded-3 p-3 mb-4 d-none"
                                id="replacementGroup"
                            >

                                <h6 class="fw-bold mb-2">

                                    <i class="bi bi-arrow-left-right text-primary me-2"></i>
                                    Chọn sản phẩm thay thế

                                </h6>

                                <div class="alert alert-info small">

                                    Chọn sản phẩm thay thế tương ứng với từng dòng hàng khách yêu cầu đổi.
                                    Hệ thống sẽ kiểm tra tồn kho và chỉ trừ kho khi bạn xác nhận trạng thái
                                    <strong>Đã đổi sản phẩm</strong>.

                                </div>

                                <?php if (empty($replacementProducts)): ?>

                                    <div class="alert alert-warning mb-0">

                                        Hiện không có sản phẩm đang kinh doanh trong danh sách thay thế.

                                    </div>

                                <?php else: ?>

                                    <?php foreach ($items as $item): ?>

                                        <?php
                                        $detailId = (int)$item['ma_chi_tiet_yeu_cau'];
                                        $originalProductId = (int)$item['ma_san_pham'];
                                        $savedProductId = (int)($item['ma_san_pham_doi'] ?? 0);
                                        $savedQuantity = (int)($item['so_luong_doi'] ?? 0);
                                        ?>

                                        <div class="return-replacement-item">

                                            <div class="mb-3">

                                                <div class="fw-bold">
                                                    <?= return_detail_admin_escape($item['ten_san_pham']) ?>
                                                </div>

                                                <div class="text-muted small">
                                                    Sản phẩm khách gửi đổi:
                                                    #<?= $originalProductId ?>
                                                    |
                                                    Số lượng:
                                                    <?= (int)$item['so_luong'] ?>
                                                </div>

                                            </div>

                                            <div class="row g-3">

                                                <div class="col-md-8">

                                                    <label for="replacement_<?= $detailId ?>">
                                                        Sản phẩm thay thế
                                                        <span class="return-admin-required">*</span>
                                                    </label>

                                                    <select
                                                        name="san_pham_doi[<?= $detailId ?>]"
                                                        id="replacement_<?= $detailId ?>"
                                                        class="form-select replacement-product-select"
                                                        data-detail-id="<?= $detailId ?>"
                                                        data-original-product="<?= $originalProductId ?>"
                                                        required
                                                    >

                                                        <option value="">
                                                            -- Chọn sản phẩm thay thế --
                                                        </option>

                                                        <?php foreach ($replacementProducts as $product): ?>

                                                            <?php
                                                            $productId = (int)$product['ma_san_pham'];
                                                            $stockQuantity = (int)$product['so_luong_ton'];

                                                            ?>

                                                            <option
                                                                value="<?= $productId ?>"
                                                                data-stock="<?= $stockQuantity ?>"
                                                                <?= $savedProductId === $productId ? 'selected' : '' ?>
                                                                <?= $stockQuantity <= 0 ? 'disabled' : '' ?>
                                                            >

                                                                <?= return_detail_admin_escape($product['ten_san_pham']) ?>

                                                                (<?= return_detail_admin_escape($product['ma_sku']) ?>)

                                                                - Tồn: <?= $stockQuantity ?>

                                                            </option>

                                                        <?php endforeach; ?>

                                                    </select>

                                                    <div
                                                        class="return-stock-label"
                                                        id="stockInfo_<?= $detailId ?>"
                                                    >
                                                        Vui lòng chọn sản phẩm để xem tồn kho.
                                                    </div>

                                                </div>

                                                <div class="col-md-4">

                                                    <label for="replacement_quantity_<?= $detailId ?>">
                                                        Số lượng đổi
                                                        <span class="return-admin-required">*</span>
                                                    </label>

                                                    <input
                                                        type="number"
                                                        name="so_luong_doi[<?= $detailId ?>]"
                                                        id="replacement_quantity_<?= $detailId ?>"
                                                        class="form-control"
                                                        min="<?= (int)$item['so_luong'] ?>"
                                                        max="<?= (int)$item['so_luong'] ?>"
                                                        step="1"
                                                        value="<?= $savedQuantity > 0 ? $savedQuantity : (int)$item['so_luong'] ?>"
                                                        required
                                                    >

                                                    <div class="form-text">
                                                        Đổi đủ số lượng khách gửi trả.
                                                    </div>

                                                </div>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                    <div class="return-replacement-summary small">

                                        <i class="bi bi-info-circle text-primary me-1"></i>

                                        Lưu ý: Nếu nhiều dòng hàng cùng chọn một sản phẩm thay thế,
                                        hệ thống sẽ cộng tổng số lượng để kiểm tra tồn kho.

                                    </div>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                        <!-- LY DO TU CHOI -->

                        <div class="mb-3 d-none" id="rejectReasonGroup">

                            <label for="ly_do_tu_choi">
                                Lý do từ chối
                                <span class="return-admin-required">*</span>
                            </label>

                            <textarea
                                name="ly_do_tu_choi"
                                id="ly_do_tu_choi"
                                class="form-control"
                                rows="3"
                                minlength="10"
                                maxlength="5000"
                                placeholder="Nhập lý do cửa hàng từ chối yêu cầu..."
                            ></textarea>

                            <div class="form-text">
                                Tối thiểu 10 ký tự.
                            </div>

                        </div>

                        <!-- KET QUA XU LY -->

                        <div class="mb-3" id="processingContentGroup">

                            <label for="noi_dung_xu_ly">
                                Kết quả xử lý / Nội dung thực hiện
                                <span class="return-admin-required">*</span>
                            </label>

                            <textarea
                                name="noi_dung_xu_ly"
                                id="noi_dung_xu_ly"
                                class="form-control"
                                rows="4"
                                maxlength="5000"
                                placeholder="Nhập nội dung kiểm tra hoặc kết quả xử lý..."
                            ></textarea>

                            <div class="form-text" id="processingContentHint">
                                Với trạng thái từ chối, đổi sản phẩm hoặc hoàn tiền, cần nhập tối thiểu 10 ký tự.
                            </div>

                        </div>

                        <!-- THONG TIN HOAN TIEN -->

                        <?php if (!$isExchange): ?>

                            <div
                                id="refundGroup"
                                class="border rounded-3 p-3 mb-3 d-none"
                            >

                                <h6 class="fw-bold mb-3">
                                    <i class="bi bi-cash-coin text-success me-2"></i>
                                    Thông tin hoàn tiền
                                </h6>

                                <div class="alert alert-info small">

                                    Tổng tiền hoàn dự kiến:

                                    <strong>
                                        <?= return_detail_admin_money($estimatedRefund) ?>
                                    </strong>

                                    <br>

                                    Số tiền hoàn thực tế không được vượt quá số tiền dự kiến.

                                </div>

                                <div class="mb-3">

                                    <label for="so_tien_hoan">
                                        Số tiền hoàn
                                        <span class="return-admin-required">*</span>
                                    </label>

                                    <input
                                        type="number"
                                        name="so_tien_hoan"
                                        id="so_tien_hoan"
                                        class="form-control"
                                        min="1"
                                        max="<?= max(0, $estimatedRefund) ?>"
                                        step="1"
                                        placeholder="Nhập số tiền hoàn"
                                    >

                                </div>

                                <div class="mb-3">

                                    <label for="phuong_thuc_hoan_tien">
                                        Phương thức hoàn tiền
                                        <span class="return-admin-required">*</span>
                                    </label>

                                    <select
                                        name="phuong_thuc_hoan_tien"
                                        id="phuong_thuc_hoan_tien"
                                        class="form-select"
                                    >

                                        <option value="">
                                            -- Chọn phương thức --
                                        </option>

                                        <option value="CASH">
                                            Tiền mặt
                                        </option>

                                        <option value="BANK_TRANSFER">
                                            Chuyển khoản ngân hàng
                                        </option>

                                        <option value="ORIGINAL_PAYMENT">
                                            Phương thức thanh toán ban đầu
                                        </option>

                                    </select>

                                </div>

                                <div class="mb-0">

                                    <label for="ma_giao_dich_hoan">
                                        Mã giao dịch hoàn tiền
                                    </label>

                                    <input
                                        type="text"
                                        name="ma_giao_dich_hoan"
                                        id="ma_giao_dich_hoan"
                                        class="form-control"
                                        maxlength="100"
                                        placeholder="Có thể để trống nếu chưa có mã giao dịch"
                                    >

                                </div>

                            </div>

                        <?php endif; ?>

                        <!-- GHI CHU -->

                        <div class="mb-4">

                            <label for="ghi_chu">
                                Ghi chú nội bộ
                            </label>

                            <textarea
                                name="ghi_chu"
                                id="ghi_chu"
                                class="form-control"
                                rows="3"
                                maxlength="5000"
                                placeholder="Ghi chú thêm nếu cần..."
                            ></textarea>

                        </div>

                        <div class="d-flex flex-wrap gap-2">

                            <button
                                type="submit"
                                class="btn btn-primary"
                                id="returnSubmitButton"
                            >

                                <i class="bi bi-check-circle me-2"></i>
                                Cập nhật trạng thái

                            </button>

                            <a
                                href="<?= rtrim(BASE_URL, '/') ?>/returns.php"
                                class="btn btn-outline-secondary"
                            >
                                Hủy
                            </a>

                        </div>

                    </form>

                </div>

            </section>

        <?php elseif ($canUpdate): ?>

            <section class="return-admin-card">

                <div class="alert alert-success mb-0">

                    <i class="bi bi-check-circle me-2"></i>

                    Yêu cầu đã ở trạng thái kết thúc hoặc không còn bước xử lý tiếp theo.

                </div>

            </section>

        <?php endif; ?>

        <!-- LICH SU -->

        <section class="return-admin-card">

            <h5 class="return-admin-card-title">

                <i class="bi bi-clock-history text-primary me-2"></i>
                Lịch sử xử lý

            </h5>

            <?php if (empty($history)): ?>

                <p class="text-muted mb-0">
                    Chưa có lịch sử xử lý.
                </p>

            <?php else: ?>

                <div class="return-admin-history">

                    <?php foreach ($history as $entry): ?>

                        <?php
                        $newStatusInfo = return_detail_admin_status(
                            $entry['trang_thai_moi']
                        );

                        $oldStatusInfo = !empty($entry['trang_thai_cu'])
                            ? return_detail_admin_status($entry['trang_thai_cu'])
                            : null;

                        $actorName = $entry['ho_ten']
                            ?: ($entry['ten_dang_nhap'] ?: 'Hệ thống');
                        ?>

                        <div class="return-admin-history-item">

                            <div class="return-admin-history-dot"></div>

                            <div class="return-admin-history-content">

                                <div class="d-flex flex-wrap justify-content-between gap-2">

                                    <strong>
                                        <?= return_detail_admin_escape($newStatusInfo['label']) ?>
                                    </strong>

                                    <span class="return-admin-history-date">

                                        <?= date(
                                            'd/m/Y H:i',
                                            strtotime($entry['ngay_thuc_hien'])
                                        ) ?>

                                    </span>

                                </div>

                                <?php if ($oldStatusInfo): ?>

                                    <div class="small text-muted mt-2">

                                        <?= return_detail_admin_escape($oldStatusInfo['label']) ?>

                                        <i class="bi bi-arrow-right mx-1"></i>

                                        <?= return_detail_admin_escape($newStatusInfo['label']) ?>

                                    </div>

                                <?php endif; ?>

                                <?php if (!empty($entry['noi_dung_xu_ly'])): ?>

                                    <div class="return-admin-history-text mt-2">

                                        <?= nl2br(
                                            return_detail_admin_escape(
                                                $entry['noi_dung_xu_ly']
                                            )
                                        ) ?>

                                    </div>

                                <?php endif; ?>

                                <?php if (!empty($entry['ghi_chu'])): ?>

                                    <div class="small text-muted mt-2">

                                        Ghi chú:

                                        <?= nl2br(
                                            return_detail_admin_escape(
                                                $entry['ghi_chu']
                                            )
                                        ) ?>

                                    </div>

                                <?php endif; ?>

                                <div class="return-admin-history-date mt-2">

                                    <i class="bi bi-person me-1"></i>

                                    Người thực hiện:

                                    <?= return_detail_admin_escape($actorName) ?>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <div class="mb-4">

        <a
            href="<?= rtrim(BASE_URL, '/') ?>/returns.php"
            class="btn btn-outline-secondary"
        >

            <i class="bi bi-arrow-left me-2"></i>
            Quay lại danh sách

        </a>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const statusSelect = document.getElementById('trang_thai_moi');

    const rejectGroup = document.getElementById('rejectReasonGroup');
    const rejectReason = document.getElementById('ly_do_tu_choi');

    const contentGroup = document.getElementById('processingContentGroup');
    const processingContent = document.getElementById('noi_dung_xu_ly');

    const refundGroup = document.getElementById('refundGroup');
    const refundAmount = document.getElementById('so_tien_hoan');
    const refundMethod = document.getElementById('phuong_thuc_hoan_tien');

    const replacementGroup = document.getElementById('replacementGroup');

    const form = document.getElementById('returnUpdateForm');

    if (!statusSelect || !form) {
        return;
    }

    // -------------------------------------------------
    // CAP NHAT CAC TRUONG THEO TRANG THAI
    // -------------------------------------------------

    function updateFormFields() {

        const status = statusSelect.value;

        const isRejected = status === 'REJECTED';
        const isRefunded = status === 'REFUNDED';
        const isExchanged = status === 'EXCHANGED';
        const sg=document.getElementById('returnStockGroup');
        if(sg){const show=isRefunded||isExchanged;sg.classList.toggle('d-none',!show);sg.querySelectorAll('input,textarea').forEach(el=>{el.disabled=!show;if(el.type==='number')el.required=show;});}

        const requiresResult = [
            'REJECTED',
            'EXCHANGED',
            'REFUNDED'
        ].includes(status);

        if (rejectGroup) {
            rejectGroup.classList.toggle('d-none', !isRejected);
        }

        if (rejectReason) {
            rejectReason.required = isRejected;
        }

        if (contentGroup) {
            contentGroup.classList.remove('d-none');
        }

        if (processingContent) {
            processingContent.required = requiresResult;
        }

        if (refundGroup) {
            refundGroup.classList.toggle('d-none', !isRefunded);
        }

        if (refundAmount) {
            refundAmount.required = isRefunded;
        }

        if (refundMethod) {
            refundMethod.required = isRefunded;
        }

        if (replacementGroup) {
            replacementGroup.classList.toggle('d-none', !isExchanged);

            replacementGroup.querySelectorAll(
                '.replacement-product-select'
            ).forEach(function (select) {
                select.required = isExchanged;
            });

            replacementGroup.querySelectorAll(
                'input[name^="so_luong_doi"]'
            ).forEach(function (input) {
                input.required = isExchanged;
            });
        }
    }

    statusSelect.addEventListener('change', updateFormFields);

    updateFormFields();

    // -------------------------------------------------
    // HIEN THI TON KHO KHI CHON SAN PHAM
    // -------------------------------------------------

    document.querySelectorAll('.replacement-product-select').forEach(
        function (select) {

            function updateStockInfo() {

                const detailId = select.dataset.detailId;
                const selectedOption = select.options[select.selectedIndex];

                const stockInfo = document.getElementById(
                    'stockInfo_' + detailId
                );

                if (!stockInfo) {
                    return;
                }

                if (!select.value || !selectedOption) {
                    stockInfo.textContent =
                        'Vui lòng chọn sản phẩm để xem tồn kho.';
                    return;
                }

                const stock = Number(selectedOption.dataset.stock || 0);

                stockInfo.textContent =
                    'Số lượng tồn kho hiện tại: ' + stock;

                if (stock <= 0) {
                    stockInfo.classList.remove('text-success');
                    stockInfo.classList.add('text-danger');
                } else {
                    stockInfo.classList.remove('text-danger');
                    stockInfo.classList.add('text-success');
                }
            }

            select.addEventListener('change', updateStockInfo);

            updateStockInfo();
        }
    );

    // -------------------------------------------------
    // KIEM TRA DU LIEU TRUOC KHI GUI
    // -------------------------------------------------

    form.addEventListener('submit', function (event) {

        const status = statusSelect.value;

        if (!status) {
            event.preventDefault();
            alert('Vui lòng chọn trạng thái mới.');
            return;
        }

        if (status === 'REJECTED') {

            if (!rejectReason || rejectReason.value.trim().length < 10) {
                event.preventDefault();
                alert('Lý do từ chối phải có ít nhất 10 ký tự.');

                if (rejectReason) {
                    rejectReason.focus();
                }

                return;
            }
        }

        if (['REJECTED', 'EXCHANGED', 'REFUNDED'].includes(status)) {

            if (
                !processingContent ||
                processingContent.value.trim().length < 10
            ) {
                event.preventDefault();
                alert('Nội dung xử lý phải có ít nhất 10 ký tự.');

                if (processingContent) {
                    processingContent.focus();
                }

                return;
            }
        }

        // Kiem tra san pham thay the
        if (status === 'EXCHANGED' && replacementGroup) {

            const replacementSelects = replacementGroup.querySelectorAll(
                '.replacement-product-select'
            );

            for (const select of replacementSelects) {

                if (!select.value) {
                    event.preventDefault();

                    alert('Vui lòng chọn sản phẩm thay thế cho tất cả sản phẩm.');

                    select.focus();
                    return;
                }

                const selectedOption =
                    select.options[select.selectedIndex];

                const stock = Number(selectedOption.dataset.stock || 0);

                if (stock <= 0) {
                    event.preventDefault();

                    alert('Sản phẩm thay thế đang không có tồn kho.');

                    select.focus();
                    return;
                }

                const quantityInput = document.getElementById(
                    'replacement_quantity_' + select.dataset.detailId
                );

                const quantity = Number(quantityInput.value);
                const maxQuantity = Number(quantityInput.max);

                if (
                    !Number.isInteger(quantity) ||
                    quantity <= 0 ||
                    quantity > maxQuantity
                ) {
                    event.preventDefault();

                    alert(
                        'Số lượng đổi phải lớn hơn 0 và không vượt quá số lượng khách gửi đổi.'
                    );

                    quantityInput.focus();
                    return;
                }
            }
        }

        if (status === 'REFUNDED') {

            const amount = Number(refundAmount.value);
            const maxAmount = Number(refundAmount.max);

            if (
                !Number.isFinite(amount) ||
                amount <= 0 ||
                amount > maxAmount
            ) {
                event.preventDefault();
                alert('Số tiền hoàn không hợp lệ.');
                refundAmount.focus();
                return;
            }

            if (!refundMethod.value) {
                event.preventDefault();
                alert('Vui lòng chọn phương thức hoàn tiền.');
                refundMethod.focus();
                return;
            }
        }

        const confirmMessage =
            status === 'EXCHANGED'
                ? 'Bạn có chắc chắn xác nhận đổi sản phẩm? Tồn kho sản phẩm thay thế sẽ bị trừ.'
                : 'Bạn có chắc chắn muốn cập nhật trạng thái yêu cầu đổi trả?';

        if (!confirm(confirmMessage)) {
            event.preventDefault();
            return;
        }

        const submitButton = document.getElementById('returnSubmitButton');

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.innerHTML =
                '<span class="spinner-border spinner-border-sm me-2"></span>Đang xử lý...';
        }
    });

});
</script>
