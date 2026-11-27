<?php
// =====================================================
// HP COMPUTER - CUSTOMER WARRANTY DETAIL
// FILE: modules/customers/warranty_detail.php
// CHUC NANG: CHI TIET VA LICH SU BAO HANH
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
$maPhieuBaoHanh = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$maPhieuBaoHanh || $maPhieuBaoHanh <= 0) {
    header(
        'Location: '
        . rtrim(BASE_URL, '/')
        . '/modules/customers/warranty.php'
    );
    exit;
}

// =====================================================
// 2. HAM HO TRO
// =====================================================

if (!function_exists('warranty_detail_escape')) {
    function warranty_detail_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('warranty_detail_status')) {
    function warranty_detail_status(string $status): array
    {
        $statuses = [
            'RECEIVED' => [
                'label' => 'Đã tiếp nhận',
                'class' => 'bg-primary',
                'description' => 'Yêu cầu bảo hành đã được ghi nhận.'
            ],
            'CHECKING' => [
                'label' => 'Đang kiểm tra',
                'class' => 'bg-info text-dark',
                'description' => 'Bộ phận kỹ thuật đang kiểm tra sản phẩm.'
            ],
            'REPAIRING' => [
                'label' => 'Đang sửa chữa',
                'class' => 'bg-warning text-dark',
                'description' => 'Sản phẩm đang được sửa chữa.'
            ],
            'WAITING_PARTS' => [
                'label' => 'Chờ linh kiện',
                'class' => 'bg-secondary',
                'description' => 'Đang chờ linh kiện để tiếp tục xử lý.'
            ],
            'COMPLETED' => [
                'label' => 'Đã hoàn thành',
                'class' => 'bg-success',
                'description' => 'Quá trình xử lý bảo hành đã hoàn thành.'
            ],
            'REJECTED' => [
                'label' => 'Từ chối bảo hành',
                'class' => 'bg-danger',
                'description' => 'Yêu cầu bảo hành không được chấp nhận.'
            ],
            'RETURNED' => [
                'label' => 'Đã trả sản phẩm',
                'class' => 'bg-dark',
                'description' => 'Sản phẩm đã được bàn giao lại cho khách hàng.'
            ]
        ];

        return $statuses[$status] ?? [
            'label' => 'Không xác định',
            'class' => 'bg-secondary',
            'description' => 'Không có thông tin trạng thái.'
        ];
    }
}

// =====================================================
// 3. LAY MA KHACH HANG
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

    if (!$customer) {
        header(
            'Location: '
            . rtrim(BASE_URL, '/')
            . '/modules/customers/account.php'
        );
        exit;
    }

    $maKhachHang = (int)$customer['ma_khach_hang'];

} catch (PDOException $e) {
    error_log('Warranty detail customer error: ' . $e->getMessage());

    http_response_code(500);
    exit('Không thể tải thông tin khách hàng.');
}

// =====================================================
// 4. LAY THONG TIN PHIEU BAO HANH
// =====================================================

try {
    $stmtWarranty = $pdo->prepare("
        SELECT
            pbh.ma_phieu_bao_hanh,
            pbh.ma_so_phieu,
            pbh.ma_don_hang,
            pbh.ma_san_pham,
            pbh.ma_nguoi_tiep_nhan,
            pbh.ngay_mua,
            pbh.ngay_bat_dau_bao_hanh,
            pbh.ngay_ket_thuc_bao_hanh,
            pbh.ngay_tiep_nhan,
            pbh.mo_ta_loi,
            pbh.trang_thai,
            pbh.ket_qua_xu_ly,
            pbh.ghi_chu,
            pbh.ngay_cap_nhat,

            dh.ma_so_don_hang,

            sp.ten_san_pham,
            sp.ma_sku,
            sp.thoi_han_bao_hanh,

            nd.ho_ten AS ten_nguoi_tiep_nhan

        FROM phieu_bao_hanh pbh

        INNER JOIN don_hang dh
            ON pbh.ma_don_hang = dh.ma_don_hang

        LEFT JOIN san_pham sp
            ON pbh.ma_san_pham = sp.ma_san_pham

        LEFT JOIN nguoi_dung nd
            ON pbh.ma_nguoi_tiep_nhan = nd.ma_nguoi_dung

        WHERE pbh.ma_phieu_bao_hanh = :ma_phieu
          AND pbh.ma_khach_hang = :ma_khach_hang

        LIMIT 1
    ");

    $stmtWarranty->execute([
        ':ma_phieu' => $maPhieuBaoHanh,
        ':ma_khach_hang' => $maKhachHang
    ]);

    $warranty = $stmtWarranty->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Warranty detail query error: ' . $e->getMessage());

    http_response_code(500);
    exit('Không thể tải thông tin phiếu bảo hành.');
}

// Không tìm thấy hoặc không thuộc quyền sở hữu
if (!$warranty) {
    http_response_code(404);

    $pageTitle = 'Không tìm thấy phiếu bảo hành';

    require_once __DIR__ . '/includes/header.php';
    require_once __DIR__ . '/includes/navbar.php';
    ?>

    <main class="container py-5 text-center">

        <i class="bi bi-file-earmark-x text-secondary"
           style="font-size: 65px;"></i>

        <h4 class="mt-3 fw-bold">
            Không tìm thấy phiếu bảo hành
        </h4>

        <p class="text-muted">
            Phiếu không tồn tại hoặc bạn không có quyền xem phiếu này.
        </p>

        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
           class="btn btn-primary">

            Quay lại danh sách bảo hành

        </a>

    </main>

    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// =====================================================
// 5. LAY LICH SU BAO HANH
// =====================================================

try {
    $stmtHistory = $pdo->prepare("
        SELECT
            ls.ma_lich_su_bao_hanh,
            ls.ma_nguoi_thuc_hien,
            ls.trang_thai_cu,
            ls.trang_thai_moi,
            ls.noi_dung_xu_ly,
            ls.ngay_thuc_hien,
            ls.ghi_chu,

            nd.ho_ten AS ten_nguoi_thuc_hien

        FROM lich_su_bao_hanh ls

        LEFT JOIN nguoi_dung nd
            ON ls.ma_nguoi_thuc_hien = nd.ma_nguoi_dung

        WHERE ls.ma_phieu_bao_hanh = :ma_phieu

        ORDER BY
            ls.ngay_thuc_hien ASC,
            ls.ma_lich_su_bao_hanh ASC
    ");

    $stmtHistory->execute([
        ':ma_phieu' => $maPhieuBaoHanh
    ]);

    $history = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('Warranty history error: ' . $e->getMessage());

    $history = [];
    $historyError = 'Không thể tải lịch sử xử lý.';
}

// =====================================================
// 6. THONG TIN TRANG
// =====================================================

$currentStatus = warranty_detail_status(
    $warranty['trang_thai']
);

$warrantyDuration = (int)($warranty['thoi_han_bao_hanh'] ?? 0);

$pageTitle = 'Chi tiết bảo hành - '
    . $warranty['ma_so_phieu'];

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<style>
.warranty-detail-page {
    background: #f5f7fb;
    min-height: 65vh;
    padding: 35px 0 55px;
}

.warranty-detail-card {
    background: #fff;
    border-radius: 15px;
    padding: 24px;
    box-shadow: 0 3px 16px rgba(0,0,0,.045);
    margin-bottom: 22px;
}

.warranty-detail-heading {
    font-weight: 800;
    color: #212529;
}

.warranty-detail-code {
    font-size: 20px;
    font-weight: 800;
    color: #0d6efd;
}

.warranty-current-status {
    background: #f8faff;
    border: 1px solid #e1eaf8;
    border-radius: 12px;
    padding: 22px;
}

.warranty-current-status .status-title {
    font-size: 13px;
    color: #6c757d;
    margin-bottom: 8px;
}

.warranty-detail-label {
    font-size: 13px;
    color: #6c757d;
    margin-bottom: 5px;
}

.warranty-detail-value {
    font-weight: 650;
    color: #212529;
    overflow-wrap: anywhere;
}

.warranty-detail-item {
    padding: 12px 0;
    border-bottom: 1px solid #edf0f4;
}

.warranty-detail-item:last-child {
    border-bottom: 0;
}

.warranty-description {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 17px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    line-height: 1.7;
}

.warranty-result {
    background: #eaf8ef;
    border: 1px solid #c5e8d0;
    border-radius: 10px;
    padding: 17px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    line-height: 1.7;
}

.warranty-timeline {
    position: relative;
    padding-left: 30px;
}

.warranty-timeline::before {
    content: "";
    position: absolute;
    left: 8px;
    top: 9px;
    bottom: 15px;
    width: 2px;
    background: #dee2e6;
}

.warranty-timeline-item {
    position: relative;
    padding-bottom: 27px;
}

.warranty-timeline-item:last-child {
    padding-bottom: 0;
}

.warranty-timeline-dot {
    position: absolute;
    left: -29px;
    top: 3px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #0d6efd;
    border: 4px solid #dceaff;
}

.warranty-timeline-content {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 16px;
}

.warranty-timeline-date {
    color: #6c757d;
    font-size: 12px;
}

.warranty-timeline-title {
    font-weight: 750;
    margin-bottom: 7px;
}

.warranty-timeline-text {
    font-size: 14px;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    line-height: 1.6;
}

.warranty-timeline-note {
    font-size: 13px;
    color: #6c757d;
    margin-top: 8px;
}

.warranty-no-history {
    background: #f8f9fa;
    border-radius: 10px;
    padding: 25px;
    text-align: center;
    color: #6c757d;
}

@media (max-width: 576px) {
    .warranty-detail-card {
        padding: 17px;
    }

    .warranty-detail-code {
        font-size: 17px;
    }
}
</style>

<main class="warranty-detail-page">

    <div class="container">

        <!-- QUAY LAI -->
        <div class="mb-4">

            <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
               class="text-decoration-none">

                <i class="bi bi-arrow-left me-1"></i>
                Quay lại danh sách bảo hành

            </a>

        </div>

        <!-- THONG TIN TONG QUAN -->
        <section class="warranty-detail-card">

            <div class="d-flex justify-content-between
                        align-items-start flex-wrap gap-3">

                <div>

                    <div class="text-muted small mb-2">
                        MÃ PHIẾU BẢO HÀNH
                    </div>

                    <div class="warranty-detail-code">

                        <?= warranty_detail_escape(
                            $warranty['ma_so_phieu']
                        ) ?>

                    </div>

                    <div class="text-muted small mt-2">

                        Tiếp nhận lúc:

                        <?= date(
                            'd/m/Y H:i',
                            strtotime($warranty['ngay_tiep_nhan'])
                        ) ?>

                    </div>

                </div>

                <div class="text-md-end">

                    <span class="badge <?= $currentStatus['class'] ?> fs-6 p-2">

                        <?= warranty_detail_escape(
                            $currentStatus['label']
                        ) ?>

                    </span>

                    <div class="text-muted small mt-2">
                        Trạng thái hiện tại
                    </div>

                </div>

            </div>

            <hr class="my-4">

            <div class="warranty-current-status">

                <div class="status-title">
                    TÌNH TRẠNG XỬ LÝ
                </div>

                <div class="fw-bold fs-5 mb-2">

                    <?= warranty_detail_escape(
                        $currentStatus['label']
                    ) ?>

                </div>

                <div class="text-muted">

                    <?= warranty_detail_escape(
                        $currentStatus['description']
                    ) ?>

                </div>

                <?php if (!empty($warranty['ngay_cap_nhat'])): ?>

                    <div class="text-muted small mt-2">

                        Cập nhật gần nhất:

                        <?= date(
                            'd/m/Y H:i',
                            strtotime($warranty['ngay_cap_nhat'])
                        ) ?>

                    </div>

                <?php endif; ?>

            </div>

        </section>

        <div class="row g-4">

            <!-- COT TRAI -->
            <div class="col-lg-7">

                <!-- THONG TIN SAN PHAM -->
                <section class="warranty-detail-card">

                    <h5 class="warranty-detail-heading mb-3">

                        <i class="bi bi-box-seam text-primary me-2"></i>
                        Thông tin sản phẩm

                    </h5>

                    <div class="warranty-detail-item">

                        <div class="warranty-detail-label">
                            Tên sản phẩm
                        </div>

                        <div class="warranty-detail-value">

                            <?= warranty_detail_escape(
                                $warranty['ten_san_pham'] ?? 'Sản phẩm không xác định'
                            ) ?>

                        </div>

                    </div>

                    <div class="warranty-detail-item">

                        <div class="warranty-detail-label">
                            Mã SKU
                        </div>

                        <div class="warranty-detail-value">

                            <?= warranty_detail_escape(
                                $warranty['ma_sku'] ?? 'Chưa có thông tin'
                            ) ?>

                        </div>

                    </div>

                    <div class="warranty-detail-item">

                        <div class="warranty-detail-label">
                            Mã đơn hàng
                        </div>

                        <div class="warranty-detail-value">

                            <?= warranty_detail_escape(
                                $warranty['ma_so_don_hang']
                            ) ?>

                        </div>

                    </div>

                </section>

                <!-- THONG TIN BAO HANH -->
                <section class="warranty-detail-card">

                    <h5 class="warranty-detail-heading mb-3">

                        <i class="bi bi-shield-check text-primary me-2"></i>
                        Thời hạn bảo hành

                    </h5>

                    <div class="row g-3">

                        <div class="col-sm-6">

                            <div class="warranty-detail-item">

                                <div class="warranty-detail-label">
                                    Ngày mua
                                </div>

                                <div class="warranty-detail-value">

                                    <?= date(
                                        'd/m/Y',
                                        strtotime($warranty['ngay_mua'])
                                    ) ?>

                                </div>

                            </div>

                        </div>

                        <div class="col-sm-6">

                            <div class="warranty-detail-item">

                                <div class="warranty-detail-label">
                                    Thời hạn bảo hành
                                </div>

                                <div class="warranty-detail-value">

                                    <?= $warrantyDuration ?> tháng

                                </div>

                            </div>

                        </div>

                        <div class="col-sm-6">

                            <div class="warranty-detail-item">

                                <div class="warranty-detail-label">
                                    Ngày bắt đầu
                                </div>

                                <div class="warranty-detail-value">

                                    <?= date(
                                        'd/m/Y',
                                        strtotime($warranty['ngay_bat_dau_bao_hanh'])
                                    ) ?>

                                </div>

                            </div>

                        </div>

                        <div class="col-sm-6">

                            <div class="warranty-detail-item">

                                <div class="warranty-detail-label">
                                    Ngày kết thúc
                                </div>

                                <div class="warranty-detail-value text-success">

                                    <?= date(
                                        'd/m/Y',
                                        strtotime($warranty['ngay_ket_thuc_bao_hanh'])
                                    ) ?>

                                </div>

                            </div>

                        </div>

                    </div>

                </section>

                <!-- MO TA LOI -->
                <section class="warranty-detail-card">

                    <h5 class="warranty-detail-heading mb-3">

                        <i class="bi bi-chat-left-text text-primary me-2"></i>
                        Mô tả lỗi của khách hàng

                    </h5>

                    <div class="warranty-description">

                        <?= warranty_detail_escape(
                            $warranty['mo_ta_loi']
                        ) ?>

                    </div>

                </section>

                <!-- KET QUA XU LY -->
                <?php if (!empty($warranty['ket_qua_xu_ly'])): ?>

                    <section class="warranty-detail-card">

                        <h5 class="warranty-detail-heading mb-3">

                            <i class="bi bi-clipboard-check text-success me-2"></i>
                            Kết quả xử lý

                        </h5>

                        <div class="warranty-result">

                            <?= warranty_detail_escape(
                                $warranty['ket_qua_xu_ly']
                            ) ?>

                        </div>

                    </section>

                <?php endif; ?>

                <!-- GHI CHU -->
                <?php if (!empty($warranty['ghi_chu'])): ?>

                    <section class="warranty-detail-card">

                        <h5 class="warranty-detail-heading mb-3">

                            <i class="bi bi-sticky text-primary me-2"></i>
                            Ghi chú

                        </h5>

                        <div class="warranty-description">

                            <?= warranty_detail_escape(
                                $warranty['ghi_chu']
                            ) ?>

                        </div>

                    </section>

                <?php endif; ?>

            </div>

            <!-- COT PHAI -->
            <div class="col-lg-5">

                <!-- NHAN VIEN TIEP NHAN -->
                <section class="warranty-detail-card">

                    <h5 class="warranty-detail-heading mb-3">

                        <i class="bi bi-person-badge text-primary me-2"></i>
                        Tiếp nhận bảo hành

                    </h5>

                    <div class="warranty-detail-label">
                        Nhân viên tiếp nhận
                    </div>

                    <div class="warranty-detail-value">

                        <?= warranty_detail_escape(
                            $warranty['ten_nguoi_tiep_nhan']
                            ?: 'Chưa có nhân viên tiếp nhận'
                        ) ?>

                    </div>

                </section>

                <!-- LICH SU -->
                <section class="warranty-detail-card">

                    <h5 class="warranty-detail-heading mb-4">

                        <i class="bi bi-clock-history text-primary me-2"></i>
                        Lịch sử xử lý

                    </h5>

                    <?php if (!empty($historyError)): ?>

                        <div class="alert alert-warning">

                            <?= warranty_detail_escape($historyError) ?>

                        </div>

                    <?php elseif (empty($history)): ?>

                        <div class="warranty-no-history">

                            <i class="bi bi-clock fs-2"></i>

                            <div class="fw-bold mt-2">
                                Chưa có lịch sử xử lý
                            </div>

                            <small>
                                Thông tin sẽ được cập nhật khi có thay đổi.
                            </small>

                        </div>

                    <?php else: ?>

                        <div class="warranty-timeline">

                            <?php foreach ($history as $item): ?>

                                <?php
                                $historyStatus = warranty_detail_status(
                                    $item['trang_thai_moi']
                                );
                                ?>

                                <div class="warranty-timeline-item">

                                    <div class="warranty-timeline-dot"></div>

                                    <div class="warranty-timeline-content">

                                        <div class="d-flex justify-content-between
                                                    align-items-center flex-wrap gap-2 mb-2">

                                            <span class="badge <?= $historyStatus['class'] ?>">

                                                <?= warranty_detail_escape(
                                                    $historyStatus['label']
                                                ) ?>

                                            </span>

                                            <span class="warranty-timeline-date">

                                                <?= date(
                                                    'd/m/Y H:i',
                                                    strtotime($item['ngay_thuc_hien'])
                                                ) ?>

                                            </span>

                                        </div>

                                        <div class="warranty-timeline-title">

                                            <?php if (!empty($item['trang_thai_cu'])): ?>

                                                <?= warranty_detail_escape(
                                                    warranty_detail_status(
                                                        $item['trang_thai_cu']
                                                    )['label']
                                                ) ?>

                                                <i class="bi bi-arrow-right mx-1"></i>

                                            <?php endif; ?>

                                            <?= warranty_detail_escape(
                                                $historyStatus['label']
                                            ) ?>

                                        </div>

                                        <?php if (!empty($item['noi_dung_xu_ly'])): ?>

                                            <div class="warranty-timeline-text">

                                                <?= warranty_detail_escape(
                                                    $item['noi_dung_xu_ly']
                                                ) ?>

                                            </div>

                                        <?php endif; ?>

                                        <?php if (!empty($item['ghi_chu'])): ?>

                                            <div class="warranty-timeline-note">

                                                <i class="bi bi-info-circle me-1"></i>

                                                <?= warranty_detail_escape(
                                                    $item['ghi_chu']
                                                ) ?>

                                            </div>

                                        <?php endif; ?>

                                        <div class="warranty-timeline-note">

                                            <i class="bi bi-person me-1"></i>

                                            <?php if (!empty($item['ten_nguoi_thuc_hien'])): ?>

                                                <?= warranty_detail_escape(
                                                    $item['ten_nguoi_thuc_hien']
                                                ) ?>

                                            <?php elseif (!empty($item['ma_nguoi_thuc_hien'])): ?>

                                                Người dùng #<?= (int)$item['ma_nguoi_thuc_hien'] ?>

                                            <?php else: ?>

                                                Hệ thống

                                            <?php endif; ?>

                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    <?php endif; ?>

                </section>

            </div>

        </div>

        <!-- NUT QUAY LAI -->
        <div class="text-center mt-2">

            <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
               class="btn btn-outline-primary px-4">

                <i class="bi bi-arrow-left me-2"></i>
                Quay lại danh sách bảo hành

            </a>

        </div>

    </div>

</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
