<?php
// =====================================================
// HP COMPUTER - CUSTOMER RETURN DETAIL
// FILE: modules/customers/return_detail.php
// CHUC NANG: CHI TIET YEU CAU DOI TRA CUA KHACH HANG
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

if (!function_exists('return_detail_escape')) {
    function return_detail_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('return_detail_money')) {
    function return_detail_money($value): string
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

if (!function_exists('return_detail_status')) {
    function return_detail_status($status): array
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
// 3. KHOI TAO DU LIEU
// =====================================================

$maKhachHang = 0;

$pageError = '';

$request = null;

$requestItems = [];

$requestImages = [];

$requestHistory = [];

$maYeuCau = (int)($_GET['id'] ?? 0);

// =====================================================
// 4. LAY MA KHACH HANG
// =====================================================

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

    error_log('Return detail customer error: ' . $e->getMessage());

    $pageError = 'Không thể tải thông tin khách hàng.';
}

// =====================================================
// 5. KIEM TRA MA YEU CAU
// =====================================================

if ($pageError === '') {

    if ($maKhachHang <= 0) {

        $pageError = 'Không tìm thấy hồ sơ khách hàng của bạn.';

    } elseif ($maYeuCau <= 0) {

        $pageError = 'Mã yêu cầu đổi trả không hợp lệ.';

    }
}

// =====================================================
// 6. LAY CHI TIET YEU CAU
// =====================================================

if ($pageError === '') {

    try {

        $stmtRequest = $pdo->prepare("
            SELECT
                yc.ma_yeu_cau_doi_tra,
                yc.ma_so_yeu_cau,
                yc.ma_don_hang,
                yc.ma_khach_hang,
                yc.loai_yeu_cau,
                yc.ly_do,
                yc.mo_ta,
                yc.trang_thai,
                yc.ma_nguoi_xu_ly,
                yc.ngay_duyet,
                yc.ly_do_tu_choi,
                yc.phuong_thuc_hoan_tien,
                yc.so_tien_hoan,
                yc.ma_giao_dich_hoan,
                yc.ket_qua_xu_ly,
                yc.ghi_chu,
                yc.ngay_tao,
                yc.ngay_cap_nhat,

                dh.ma_so_don_hang,
                dh.ngay_dat,
                dh.tong_tien,
                dh.trang_thai_don_hang

            FROM yeu_cau_doi_tra yc

            INNER JOIN don_hang dh
                ON yc.ma_don_hang = dh.ma_don_hang

            WHERE yc.ma_yeu_cau_doi_tra = :ma_yeu_cau
              AND yc.ma_khach_hang = :ma_khach_hang

            LIMIT 1
        ");

        $stmtRequest->execute([
            ':ma_yeu_cau' => $maYeuCau,
            ':ma_khach_hang' => $maKhachHang
        ]);

        $request = $stmtRequest->fetch(PDO::FETCH_ASSOC);

        if (!$request) {

            $pageError = 'Không tìm thấy yêu cầu đổi trả hoặc bạn không có quyền xem yêu cầu này.';

        }

    } catch (PDOException $e) {

        error_log('Return detail request error: ' . $e->getMessage());

        $pageError = 'Không thể tải chi tiết yêu cầu đổi trả.';
    }
}

// =====================================================
// 7. LAY CAC SAN PHAM TRONG YEU CAU
// =====================================================

if ($request) {

    try {

        $stmtItems = $pdo->prepare("
            SELECT
                ct.ma_chi_tiet_yeu_cau,
                ct.ma_yeu_cau_doi_tra,
                ct.ma_chi_tiet_don_hang,
                ct.ma_san_pham,
                ct.ten_san_pham,
                ct.so_luong,
                ct.don_gia,
                ct.tien_hoan,
                ct.ma_san_pham_doi,
                ct.so_luong_doi,
                ct.ghi_chu,

                sp.ten_san_pham AS ten_san_pham_doi

            FROM chi_tiet_yeu_cau_doi_tra ct

            LEFT JOIN san_pham sp
                ON ct.ma_san_pham_doi = sp.ma_san_pham

            WHERE ct.ma_yeu_cau_doi_tra = :ma_yeu_cau

            ORDER BY ct.ma_chi_tiet_yeu_cau ASC
        ");

        $stmtItems->execute([
            ':ma_yeu_cau' => $maYeuCau
        ]);

        $requestItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        error_log('Return detail items error: ' . $e->getMessage());

        $pageError = 'Không thể tải danh sách sản phẩm trong yêu cầu.';
    }
}

// =====================================================
// 8. LAY HINH ANH MINH CHUNG
// =====================================================

if ($request && $pageError === '') {

    try {

        $stmtImages = $pdo->prepare("
            SELECT
                ma_hinh_anh,
                ma_yeu_cau_doi_tra,
                ma_chi_tiet_yeu_cau,
                ten_file,
                duong_dan,
                loai_file,
                kich_thuoc,
                ngay_tao

            FROM hinh_anh_doi_tra

            WHERE ma_yeu_cau_doi_tra = :ma_yeu_cau

            ORDER BY ngay_tao ASC,
                     ma_hinh_anh ASC
        ");

        $stmtImages->execute([
            ':ma_yeu_cau' => $maYeuCau
        ]);

        $requestImages = $stmtImages->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        error_log('Return detail images error: ' . $e->getMessage());

        $pageError = 'Không thể tải hình ảnh minh chứng.';
    }
}

// =====================================================
// 9. LAY LICH SU XU LY
// =====================================================

if ($request && $pageError === '') {

    try {

        $stmtHistory = $pdo->prepare("
            SELECT
                ls.ma_lich_su_doi_tra,
                ls.ma_yeu_cau_doi_tra,
                ls.ma_nguoi_thuc_hien,
                ls.trang_thai_cu,
                ls.trang_thai_moi,
                ls.noi_dung_xu_ly,
                ls.ghi_chu,
                ls.ngay_thuc_hien,

                nd.ho_ten,
                nd.ten_dang_nhap

            FROM lich_su_doi_tra ls

            LEFT JOIN nguoi_dung nd
                ON ls.ma_nguoi_thuc_hien = nd.ma_nguoi_dung

            WHERE ls.ma_yeu_cau_doi_tra = :ma_yeu_cau

            ORDER BY ls.ngay_thuc_hien ASC,
                     ls.ma_lich_su_doi_tra ASC
        ");

        $stmtHistory->execute([
            ':ma_yeu_cau' => $maYeuCau
        ]);

        $requestHistory = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {

        error_log('Return detail history error: ' . $e->getMessage());

        $pageError = 'Không thể tải lịch sử xử lý yêu cầu.';
    }
}

// =====================================================
// 10. THONG TIN HIEN THI
// =====================================================

$pageTitle = 'Chi tiết yêu cầu đổi trả - HP COMPUTER';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<style>
.return-detail-page {
    background: #f5f7fb;
    min-height: 65vh;
    padding: 35px 0 55px;
}

.return-detail-card {
    background: #fff;
    border-radius: 15px;
    padding: 24px;
    box-shadow: 0 3px 16px rgba(0,0,0,.045);
    margin-bottom: 22px;
}

.return-detail-title {
    font-weight: 800;
    color: #212529;
}

.return-detail-subtitle {
    color: #6c757d;
    font-size: 14px;
}

.return-code {
    color: #0d6efd;
    font-weight: 800;
    font-size: 20px;
    overflow-wrap: anywhere;
}

.return-info-label {
    color: #6c757d;
    font-size: 13px;
    margin-bottom: 5px;
}

.return-info-value {
    font-weight: 650;
    color: #212529;
    overflow-wrap: anywhere;
}

.return-product-row {
    border: 1px solid #e9edf2;
    border-radius: 12px;
    padding: 17px;
    margin-bottom: 13px;
}

.return-product-row:last-child {
    margin-bottom: 0;
}

.return-product-name {
    font-weight: 750;
    color: #212529;
}

.return-description {
    background: #f8faff;
    border: 1px solid #e4eaf5;
    border-radius: 11px;
    padding: 16px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.return-image {
    width: 125px;
    height: 125px;
    object-fit: cover;
    border-radius: 10px;
    border: 1px solid #e1e5eb;
    cursor: pointer;
    transition: .2s;
}

.return-image:hover {
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(0,0,0,.12);
}

.return-history {
    position: relative;
    padding-left: 31px;
}

.return-history-item {
    position: relative;
    padding-bottom: 27px;
}

.return-history-item:last-child {
    padding-bottom: 0;
}

.return-history-item::before {
    content: '';
    position: absolute;
    left: -23px;
    top: 8px;
    bottom: -1px;
    width: 2px;
    background: #e4e9f0;
}

.return-history-item:last-child::before {
    display: none;
}

.return-history-dot {
    position: absolute;
    left: -31px;
    top: 3px;
    width: 17px;
    height: 17px;
    border-radius: 50%;
    border: 3px solid #0d6efd;
    background: #fff;
}

.return-history-item:first-child .return-history-dot {
    background: #0d6efd;
}

.return-history-content {
    border: 1px solid #edf0f4;
    border-radius: 11px;
    padding: 14px 16px;
}

.return-history-date {
    color: #6c757d;
    font-size: 12px;
}

.return-history-description {
    font-size: 14px;
    color: #495057;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.return-alert {
    border-radius: 11px;
    padding: 16px;
}

.return-total-box {
    background: #f8faff;
    border: 1px solid #e4eaf5;
    border-radius: 12px;
    padding: 17px;
}

.return-total-money {
    font-size: 23px;
    font-weight: 800;
    color: #198754;
}

.return-empty-history {
    color: #6c757d;
    font-size: 14px;
}

@media (max-width: 576px) {
    .return-detail-card {
        padding: 18px;
    }

    .return-image {
        width: 95px;
        height: 95px;
    }
}
</style>

<main class="return-detail-page">

    <div class="container">

        <!-- QUAY LAI -->

        <div class="mb-4">

            <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return.php"
               class="text-decoration-none">

                <i class="bi bi-arrow-left me-1"></i>
                Quay lại danh sách yêu cầu đổi trả

            </a>

            <h2 class="return-detail-title mt-3 mb-1">

                <i class="bi bi-file-earmark-text text-primary me-2"></i>
                Chi tiết yêu cầu đổi trả

            </h2>

            <p class="return-detail-subtitle mb-0">
                Theo dõi thông tin và tiến trình xử lý yêu cầu của bạn.
            </p>

        </div>

        <!-- THONG BAO LOI -->

        <?php if ($pageError !== ''): ?>

            <div class="alert alert-danger">

                <i class="bi bi-exclamation-triangle me-2"></i>

                <?= return_detail_escape($pageError) ?>

            </div>

            <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return.php"
               class="btn btn-outline-primary">

                Quay lại danh sách

            </a>

        <?php elseif ($request): ?>

            <?php
            $statusInfo = return_detail_status($request['trang_thai']);

            $typeLabel = $request['loai_yeu_cau'] === 'EXCHANGE'
                ? 'Đổi sang sản phẩm khác'
                : 'Trả hàng và hoàn tiền';

            $reasonLabels = [
                'SAN_PHAM_BI_LOI' => 'Sản phẩm bị lỗi',
                'KHONG_DUNG_MO_TA' => 'Sản phẩm không đúng mô tả',
                'THIEU_PHU_KIEN' => 'Thiếu phụ kiện',
                'HU_HONG_KHI_NHAN' => 'Hư hỏng khi nhận hàng',
                'MUON_DOI_SAN_PHAM' => 'Muốn đổi sang sản phẩm khác',
                'KHONG_CON_NHU_CAU' => 'Không còn nhu cầu sử dụng',
                'LY_DO_KHAC' => 'Lý do khác'
            ];

            $reasonLabel = $reasonLabels[$request['ly_do']]
                ?? $request['ly_do'];

            $showRefund = $request['loai_yeu_cau'] === 'REFUND';
            ?>

            <!-- THONG TIN TONG QUAN -->

            <section class="return-detail-card">

                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">

                    <div>

                        <div class="text-muted small mb-1">
                            Mã yêu cầu đổi trả
                        </div>

                        <div class="return-code">
                            <?= return_detail_escape($request['ma_so_yeu_cau']) ?>
                        </div>

                        <div class="text-muted small mt-2">

                            <i class="bi bi-calendar3 me-1"></i>

                            Ngày gửi:

                            <?= date(
                                'd/m/Y H:i',
                                strtotime($request['ngay_tao'])
                            ) ?>

                        </div>

                    </div>

                    <span class="badge bg-<?= return_detail_escape($statusInfo['class']) ?>-subtle text-<?= return_detail_escape($statusInfo['class']) ?> border fs-6 p-2">

                        <i class="bi <?= return_detail_escape($statusInfo['icon']) ?> me-1"></i>

                        <?= return_detail_escape($statusInfo['label']) ?>

                    </span>

                </div>

                <hr class="my-4">

                <div class="row g-4">

                    <div class="col-sm-6 col-lg-3">

                        <div class="return-info-label">
                            Mã đơn hàng
                        </div>

                        <div class="return-info-value">

                            <i class="bi bi-receipt text-primary me-1"></i>

                            <?= return_detail_escape($request['ma_so_don_hang']) ?>

                        </div>

                    </div>

                    <div class="col-sm-6 col-lg-3">

                        <div class="return-info-label">
                            Ngày đặt hàng
                        </div>

                        <div class="return-info-value">

                            <?= date(
                                'd/m/Y',
                                strtotime($request['ngay_dat'])
                            ) ?>

                        </div>

                    </div>

                    <div class="col-sm-6 col-lg-3">

                        <div class="return-info-label">
                            Hình thức yêu cầu
                        </div>

                        <div class="return-info-value">
                            <?= return_detail_escape($typeLabel) ?>
                        </div>

                    </div>

                    <div class="col-sm-6 col-lg-3">

                        <div class="return-info-label">
                            Lý do
                        </div>

                        <div class="return-info-value">
                            <?= return_detail_escape($reasonLabel) ?>
                        </div>

                    </div>

                </div>

            </section>

            <!-- SAN PHAM -->

            <section class="return-detail-card">

                <h5 class="fw-bold mb-4">

                    <i class="bi bi-box-seam text-primary me-2"></i>
                    Sản phẩm trong yêu cầu

                </h5>

                <?php if (empty($requestItems)): ?>

                    <div class="alert alert-warning mb-0">
                        Không tìm thấy sản phẩm trong yêu cầu này.
                    </div>

                <?php else: ?>

                    <?php
                    $totalQuantity = 0;
                    $totalEstimatedRefund = 0;
                    ?>

                    <?php foreach ($requestItems as $item): ?>

                        <?php
                        $totalQuantity += (int)$item['so_luong'];

                        $totalEstimatedRefund +=
                            (float)$item['tien_hoan'];
                        ?>

                        <div class="return-product-row">

                            <div class="row g-3 align-items-center">

                                <div class="col-md-7">

                                    <div class="return-product-name">

                                        <?= return_detail_escape($item['ten_san_pham']) ?>

                                    </div>

                                    <div class="text-muted small mt-1">

                                        Mã sản phẩm:
                                        #<?= (int)$item['ma_san_pham'] ?>

                                    </div>

                                    <?php if (!empty($item['ghi_chu'])): ?>

                                        <div class="small text-muted mt-2">

                                            Ghi chú:

                                            <?= return_detail_escape($item['ghi_chu']) ?>

                                        </div>

                                    <?php endif; ?>

                                    <?php if (!empty($item['ma_san_pham_doi'])): ?>

                                        <div class="alert alert-info mt-2 mb-0 py-2 small">

                                            <i class="bi bi-arrow-repeat me-1"></i>

                                            Sản phẩm đổi:

                                            <?= return_detail_escape(
                                                $item['ten_san_pham_doi']
                                                ?: ('Sản phẩm #' . $item['ma_san_pham_doi'])
                                            ) ?>

                                            <br>

                                            Số lượng đổi:
                                            <?= (int)$item['so_luong_doi'] ?>

                                        </div>

                                    <?php endif; ?>

                                </div>

                                <div class="col-6 col-md-2">

                                    <div class="return-info-label">
                                        Số lượng yêu cầu
                                    </div>

                                    <div class="return-info-value">
                                        <?= (int)$item['so_luong'] ?>
                                    </div>

                                </div>

                                <div class="col-6 col-md-3">

                                    <div class="return-info-label">
                                        Đơn giá
                                    </div>

                                    <div class="return-info-value">
                                        <?= return_detail_money($item['don_gia']) ?>
                                    </div>

                                </div>

                                <?php if ($showRefund): ?>

                                    <div class="col-12">

                                        <div class="return-total-box">

                                            <div class="return-info-label">
                                                Tiền hoàn dự kiến của sản phẩm
                                            </div>

                                            <div class="fw-bold text-success">
                                                <?= return_detail_money($item['tien_hoan']) ?>
                                            </div>

                                        </div>

                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endforeach; ?>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3">

                        <div class="text-muted">
                            Tổng số lượng:
                            <strong><?= $totalQuantity ?> sản phẩm</strong>
                        </div>

                        <?php if ($showRefund): ?>

                            <div class="text-end">

                                <div class="text-muted small">
                                    Tổng tiền hoàn dự kiến
                                </div>

                                <div class="return-total-money">
                                    <?= return_detail_money($totalEstimatedRefund) ?>
                                </div>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </section>

            <!-- MO TA YEU CAU -->

            <section class="return-detail-card">

                <h5 class="fw-bold mb-3">

                    <i class="bi bi-chat-left-text text-primary me-2"></i>
                    Mô tả yêu cầu

                </h5>

                <div class="return-description">

                    <?= nl2br(
                        return_detail_escape($request['mo_ta'])
                    ) ?>

                </div>

            </section>

            <!-- HINH ANH -->

            <section class="return-detail-card">

                <h5 class="fw-bold mb-3">

                    <i class="bi bi-images text-primary me-2"></i>
                    Hình ảnh minh chứng

                </h5>

                <?php if (empty($requestImages)): ?>

                    <p class="text-muted mb-0">
                        Yêu cầu này không có hình ảnh minh chứng.
                    </p>

                <?php else: ?>

                    <div class="d-flex flex-wrap gap-3">

                        <?php foreach ($requestImages as $image): ?>

                            <?php
                            $imagePath = trim($image['duong_dan'] ?? '');

                            // Chỉ hiển thị đường dẫn tương đối đã lưu trong DB.
                            $imageUrl = rtrim(BASE_URL, '/')
                                . '/'
                                . ltrim($imagePath, '/');
                            ?>

                            <a href="<?= return_detail_escape($imageUrl) ?>"
                               target="_blank"
                               rel="noopener noreferrer"
                               title="Mở hình ảnh">

                                <img
                                    src="<?= return_detail_escape($imageUrl) ?>"
                                    class="return-image"
                                    alt="Hình ảnh minh chứng"
                                    loading="lazy"
                                >

                            </a>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

            <!-- THONG TIN XU LY -->

            <section class="return-detail-card">

                <h5 class="fw-bold mb-4">

                    <i class="bi bi-clipboard-check text-primary me-2"></i>
                    Kết quả xử lý

                </h5>

                <?php if ($request['trang_thai'] === 'REJECTED'): ?>

                    <div class="alert alert-danger return-alert">

                        <div class="fw-bold mb-2">

                            <i class="bi bi-x-circle-fill me-2"></i>
                            Yêu cầu đã bị từ chối

                        </div>

                        <?= !empty($request['ly_do_tu_choi'])
                            ? nl2br(return_detail_escape($request['ly_do_tu_choi']))
                            : 'Cửa hàng chưa cung cấp lý do từ chối.' ?>

                    </div>

                <?php endif; ?>

                <?php if (!empty($request['ket_qua_xu_ly'])): ?>

                    <div class="mb-3">

                        <div class="return-info-label">
                            Kết quả xử lý của cửa hàng
                        </div>

                        <div class="return-description">
                            <?= nl2br(
                                return_detail_escape($request['ket_qua_xu_ly'])
                            ) ?>
                        </div>

                    </div>

                <?php endif; ?>

                <?php if ($showRefund): ?>

                    <div class="row g-3">

                        <div class="col-md-6">

                            <div class="return-info-label">
                                Phương thức hoàn tiền
                            </div>

                            <div class="return-info-value">

                                <?php
                                $paymentMethods = [
                                    'CASH' => 'Tiền mặt',
                                    'BANK_TRANSFER' => 'Chuyển khoản ngân hàng',
                                    'ORIGINAL_PAYMENT' => 'Phương thức thanh toán ban đầu'
                                ];
                                ?>

                                <?= !empty($request['phuong_thuc_hoan_tien'])
                                    ? return_detail_escape(
                                        $paymentMethods[$request['phuong_thuc_hoan_tien']]
                                        ?? $request['phuong_thuc_hoan_tien']
                                    )
                                    : 'Chưa xác định' ?>

                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="return-info-label">
                                Mã giao dịch hoàn tiền
                            </div>

                            <div class="return-info-value">
                                <?= !empty($request['ma_giao_dich_hoan'])
                                    ? return_detail_escape($request['ma_giao_dich_hoan'])
                                    : 'Chưa có' ?>
                            </div>

                        </div>

                        <div class="col-12">

                            <div class="return-info-label">
                                Số tiền hoàn đã được cửa hàng xác nhận
                            </div>

                            <div class="return-total-money">
                                <?= return_detail_money($request['so_tien_hoan']) ?>
                            </div>

                            <small class="text-muted">
                                Số tiền này có thể được cập nhật sau khi cửa hàng kiểm tra.
                            </small>

                        </div>

                    </div>

                <?php endif; ?>

                <?php if (!empty($request['ghi_chu'])): ?>

                    <div class="mt-3">

                        <div class="return-info-label">
                            Ghi chú của cửa hàng
                        </div>

                        <div class="return-description">
                            <?= nl2br(
                                return_detail_escape($request['ghi_chu'])
                            ) ?>
                        </div>

                    </div>

                <?php endif; ?>

                <?php if (
                    empty($request['ket_qua_xu_ly']) &&
                    empty($request['ghi_chu']) &&
                    $request['trang_thai'] !== 'REJECTED'
                ): ?>

                    <p class="text-muted mb-0">
                        Cửa hàng chưa cập nhật kết quả xử lý.
                    </p>

                <?php endif; ?>

            </section>

            <!-- LICH SU -->

            <section class="return-detail-card">

                <h5 class="fw-bold mb-4">

                    <i class="bi bi-clock-history text-primary me-2"></i>
                    Lịch sử xử lý yêu cầu

                </h5>

                <?php if (empty($requestHistory)): ?>

                    <p class="return-empty-history mb-0">
                        Chưa có lịch sử xử lý.
                    </p>

                <?php else: ?>

                    <div class="return-history">

                        <?php foreach ($requestHistory as $history): ?>

                            <?php
                            $historyStatus = return_detail_status(
                                $history['trang_thai_moi']
                            );

                            $oldStatus = !empty($history['trang_thai_cu'])
                                ? return_detail_status($history['trang_thai_cu'])
                                : null;

                            $actorName = $history['ho_ten']
                                ?: ($history['ten_dang_nhap'] ?: 'Hệ thống');
                            ?>

                            <div class="return-history-item">

                                <div class="return-history-dot"></div>

                                <div class="return-history-content">

                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">

                                        <div class="fw-bold">

                                            <?= return_detail_escape($historyStatus['label']) ?>

                                        </div>

                                        <div class="return-history-date">

                                            <?= date(
                                                'd/m/Y H:i',
                                                strtotime($history['ngay_thuc_hien'])
                                            ) ?>

                                        </div>

                                    </div>

                                    <?php if ($oldStatus): ?>

                                        <div class="small text-muted mt-2">

                                            Trạng thái:

                                            <?= return_detail_escape($oldStatus['label']) ?>

                                            <i class="bi bi-arrow-right mx-1"></i>

                                            <?= return_detail_escape($historyStatus['label']) ?>

                                        </div>

                                    <?php endif; ?>

                                    <?php if (!empty($history['noi_dung_xu_ly'])): ?>

                                        <div class="return-history-description mt-2">

                                            <?= nl2br(
                                                return_detail_escape(
                                                    $history['noi_dung_xu_ly']
                                                )
                                            ) ?>

                                        </div>

                                    <?php endif; ?>

                                    <?php if (!empty($history['ghi_chu'])): ?>

                                        <div class="small text-muted mt-2">

                                            Ghi chú:

                                            <?= nl2br(
                                                return_detail_escape(
                                                    $history['ghi_chu']
                                                )
                                            ) ?>

                                        </div>

                                    <?php endif; ?>

                                    <div class="return-history-date mt-2">

                                        <i class="bi bi-person me-1"></i>

                                        Người thực hiện:

                                        <?= return_detail_escape($actorName) ?>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </section>

            <!-- THONG TIN CUOI -->

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return.php"
                   class="btn btn-outline-secondary">

                    <i class="bi bi-arrow-left me-2"></i>
                    Danh sách yêu cầu

                </a>

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/orders.php"
                   class="btn btn-outline-primary">

                    <i class="bi bi-receipt me-2"></i>
                    Đơn hàng của tôi

                </a>

            </div>

        <?php endif; ?>

    </div>

</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
