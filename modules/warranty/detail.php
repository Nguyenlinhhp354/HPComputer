<?php
// =====================================================
// HP COMPUTER
// FILE: modules/warranty/detail.php
// CHUC NANG: CHI TIET VA XU LY PHIEU BAO HANH
// =====================================================

require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('warranty.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('warranty_detail_escape')) {
    function warranty_detail_escape($value)
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('warranty_detail_date')) {
    function warranty_detail_date($value, $withTime = false)
    {
        if (empty($value)) {
            return '—';
        }

        $timestamp = strtotime($value);

        return $timestamp === false
            ? '—'
            : date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $timestamp);
    }
}

// =====================================================
// 2. LAY MA PHIEU
// =====================================================

$warrantyId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$warrantyId || $warrantyId <= 0) {
    echo '<div class="container-fluid py-4">
        <div class="alert alert-danger">Mã phiếu bảo hành không hợp lệ.</div>
    </div>';
    return;
}

// =====================================================
// 3. LAY THONG TIN PHIEU BAO HANH
// =====================================================

$sqlWarranty = "
    SELECT
        pbh.*,
        kh.ten_khach_hang,
        kh.so_dien_thoai AS sdt_khach_hang,
        kh.email AS email_khach_hang,
        kh.dia_chi AS dia_chi_khach_hang,
        sp.ten_san_pham,
        sp.ma_sku,
        dh.ma_so_don_hang,
        dh.ngay_dat,
        nd.ho_ten AS ten_nguoi_tiep_nhan
    FROM phieu_bao_hanh pbh
    LEFT JOIN khach_hang kh
        ON kh.ma_khach_hang = pbh.ma_khach_hang
    LEFT JOIN san_pham sp
        ON sp.ma_san_pham = pbh.ma_san_pham
    LEFT JOIN don_hang dh
        ON dh.ma_don_hang = pbh.ma_don_hang
    LEFT JOIN nguoi_dung nd
        ON nd.ma_nguoi_dung = pbh.ma_nguoi_tiep_nhan
    WHERE pbh.ma_phieu_bao_hanh = :warranty_id
    LIMIT 1
";

$stmtWarranty = $pdo->prepare($sqlWarranty);
$stmtWarranty->execute([
    ':warranty_id' => $warrantyId
]);

$warranty = $stmtWarranty->fetch(PDO::FETCH_ASSOC);

if (!$warranty) {
    echo '<div class="container-fluid py-4">
        <div class="alert alert-warning">Không tìm thấy phiếu bảo hành.</div>
    </div>';
    return;
}

// =====================================================
// 4. LAY LICH SU BAO HANH
// =====================================================

$sqlHistory = "
    SELECT
        ls.*,
        nd.ho_ten AS ten_nguoi_thuc_hien
    FROM lich_su_bao_hanh ls
    LEFT JOIN nguoi_dung nd
        ON nd.ma_nguoi_dung = ls.ma_nguoi_thuc_hien
    WHERE ls.ma_phieu_bao_hanh = :warranty_id
    ORDER BY
        ls.ngay_thuc_hien ASC,
        ls.ma_lich_su_bao_hanh ASC
";

$stmtHistory = $pdo->prepare($sqlHistory);
$stmtHistory->execute([
    ':warranty_id' => $warrantyId
]);

$histories = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 5. DANH SACH TRANG THAI
// =====================================================

$warrantyStatusLabels = [
    'RECEIVED'      => 'Đã tiếp nhận',
    'CHECKING'      => 'Đang kiểm tra',
    'REPAIRING'     => 'Đang sửa chữa',
    'WAITING_PARTS' => 'Chờ linh kiện',
    'COMPLETED'     => 'Đã xử lý xong',
    'REJECTED'      => 'Từ chối bảo hành',
    'RETURNED'      => 'Đã trả khách'
];

$warrantyStatusStyles = [
    'RECEIVED' => [
        'class' => 'secondary',
        'icon' => 'bi-inbox'
    ],
    'CHECKING' => [
        'class' => 'info',
        'icon' => 'bi-search'
    ],
    'REPAIRING' => [
        'class' => 'primary',
        'icon' => 'bi-tools'
    ],
    'WAITING_PARTS' => [
        'class' => 'warning',
        'icon' => 'bi-hourglass-split'
    ],
    'COMPLETED' => [
        'class' => 'success',
        'icon' => 'bi-check-circle'
    ],
    'REJECTED' => [
        'class' => 'danger',
        'icon' => 'bi-x-circle'
    ],
    'RETURNED' => [
        'class' => 'dark',
        'icon' => 'bi-box-arrow-left'
    ]
];

// =====================================================
// 6. QUY TRINH CHUYEN TRANG THAI
// =====================================================

$warrantyTransitions = [
    'RECEIVED' => [
        'CHECKING',
        'REJECTED'
    ],
    'CHECKING' => [
        'REPAIRING',
        'WAITING_PARTS',
        'COMPLETED',
        'REJECTED'
    ],
    'REPAIRING' => [
        'WAITING_PARTS',
        'COMPLETED'
    ],
    'WAITING_PARTS' => [
        'REPAIRING',
        'COMPLETED'
    ],
    'COMPLETED' => [
        'RETURNED'
    ],
    'REJECTED' => [
        'RETURNED'
    ],
    'RETURNED' => []
];

$currentRawStatus = $warranty['trang_thai'];

$currentStatus = $warrantyStatusLabels[$currentRawStatus]
    ?? $currentRawStatus;

$currentStyle = $warrantyStatusStyles[$currentRawStatus]
    ?? [
        'class' => 'secondary',
        'icon' => 'bi-circle'
    ];

$nextStatuses = $warrantyTransitions[$currentRawStatus] ?? [];

// =====================================================
// 7. QUYEN VA THONG BAO
// =====================================================

$canUpdateWarranty = co_quyen('warranty.update');

$csrfToken = $_SESSION['csrf_token'] ?? '';

$warrantyMessage = $_SESSION['warranty_message'] ?? null;
unset($_SESSION['warranty_message']);

$allowedAlertTypes = [
    'success',
    'danger',
    'warning',
    'info',
    'primary',
    'secondary'
];

$messageType = 'info';

if (
    is_array($warrantyMessage) &&
    in_array($warrantyMessage['type'] ?? '', $allowedAlertTypes, true)
) {
    $messageType = $warrantyMessage['type'];
}

$updateUrl = rtrim(BASE_URL, '/') . '/modules/warranty/update_status.php';

?>

<style>
    .warranty-timeline {
        position: relative;
        padding: 8px 0 8px 4px;
    }

    .warranty-timeline-item {
        position: relative;
        padding: 0 0 28px 42px;
    }

    .warranty-timeline-item:last-child {
        padding-bottom: 0;
    }

    .warranty-timeline-item::before {
        content: "";
        position: absolute;
        left: 13px;
        top: 27px;
        bottom: -1px;
        width: 2px;
        background: #dee2e6;
    }

    .warranty-timeline-item:last-child::before {
        display: none;
    }

    .warranty-timeline-marker {
        position: absolute;
        left: 0;
        top: 0;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 13px;
        z-index: 1;
    }

    .warranty-timeline-content {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 10px;
        padding: 14px 16px;
    }

    .warranty-timeline-title {
        font-weight: 600;
        font-size: 15px;
        margin-bottom: 8px;
    }

    .warranty-timeline-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 8px 20px;
        font-size: 13px;
        color: #6c757d;
    }

    .warranty-timeline-description {
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px solid #e9ecef;
        font-size: 14px;
        color: #495057;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }

    .warranty-info-label {
        color: #6c757d;
        font-size: 13px;
        margin-bottom: 5px;
    }

    .warranty-info-value {
        font-weight: 600;
        overflow-wrap: anywhere;
    }

    .warranty-description-box {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        padding: 16px;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
        line-height: 1.7;
    }

    .warranty-update-card {
        border-left: 4px solid #0d6efd !important;
    }

    @media (max-width: 576px) {
        .warranty-timeline-item {
            padding-left: 36px;
        }

        .warranty-timeline-content {
            padding: 12px;
        }

        .warranty-timeline-meta {
            flex-direction: column;
            gap: 5px;
        }
    }
</style>

<div class="container-fluid py-3">

    <!-- =================================================
         8. TIEU DE
    ================================================== -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h4 class="fw-bold mb-1">
                Chi tiết phiếu bảo hành
            </h4>

            <div class="text-muted">
                Mã phiếu:
                <strong class="text-primary">
                    <?= warranty_detail_escape($warranty['ma_so_phieu']) ?>
                </strong>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="<?= warranty_detail_escape(rtrim(BASE_URL, '/') . '/warranty_print.php?id=' . (int)$warrantyId . '&type=receive') ?>"
               target="_blank"
               rel="noopener"
               class="btn btn-outline-primary">
                <i class="bi bi-printer me-1"></i>
                In phiếu tiếp nhận BH
            </a>

            <?php if (in_array($currentRawStatus, ['COMPLETED', 'REJECTED', 'RETURNED'], true)): ?>
                <a href="<?= warranty_detail_escape(rtrim(BASE_URL, '/') . '/warranty_print.php?id=' . (int)$warrantyId . '&type=release') ?>"
                   target="_blank"
                   rel="noopener"
                   class="btn btn-success">
                    <i class="bi bi-box-arrow-up me-1"></i>
                    In phiếu xuất BH
                </a>
            <?php endif; ?>

            <a href="<?= warranty_detail_escape(rtrim(BASE_URL, '/') . '/warranty.php') ?>"
               class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Quay lại danh sách
            </a>
        </div>

    </div>

    <!-- =================================================
         9. THONG BAO
    ================================================== -->

    <?php if (is_array($warrantyMessage) && !empty($warrantyMessage['message'])): ?>

        <div class="alert alert-<?= warranty_detail_escape($messageType) ?> alert-dismissible fade show">

            <?= warranty_detail_escape($warrantyMessage['message']) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <!-- =================================================
         10. TRANG THAI VA THONG TIN TIEP NHAN
    ================================================== -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-3">
                    <div class="warranty-info-label">
                        Trạng thái hiện tại
                    </div>

                    <span class="badge bg-<?= warranty_detail_escape($currentStyle['class']) ?> fs-6">
                        <i class="bi <?= warranty_detail_escape($currentStyle['icon']) ?> me-1"></i>
                        <?= warranty_detail_escape($currentStatus) ?>
                    </span>
                </div>

                <div class="col-md-3">
                    <div class="warranty-info-label">
                        Ngày tiếp nhận
                    </div>

                    <div class="warranty-info-value">
                        <?= warranty_detail_date($warranty['ngay_tiep_nhan'], true) ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="warranty-info-label">
                        Người tiếp nhận
                    </div>

                    <div class="warranty-info-value">
                        <?= warranty_detail_escape($warranty['ten_nguoi_tiep_nhan'] ?: 'Chưa phân công') ?>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="warranty-info-label">
                        Số lần cập nhật lịch sử
                    </div>

                    <div class="warranty-info-value">
                        <?= number_format(count($histories)) ?> lần
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- =================================================
         11. THONG TIN KHACH HANG VA SAN PHAM
    ================================================== -->

    <div class="row g-4">

        <!-- THONG TIN KHACH HANG -->
        <div class="col-lg-6">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-person me-2"></i>
                    Thông tin khách hàng
                </div>

                <div class="card-body">

                    <div class="mb-3">
                        <div class="warranty-info-label">Tên khách hàng</div>
                        <div class="warranty-info-value">
                            <?= warranty_detail_escape($warranty['ten_khach_hang'] ?: 'Không xác định') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="warranty-info-label">Số điện thoại</div>
                        <div class="warranty-info-value">
                            <?= warranty_detail_escape($warranty['sdt_khach_hang'] ?: 'Chưa cập nhật') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="warranty-info-label">Email</div>
                        <div class="warranty-info-value">
                            <?= warranty_detail_escape($warranty['email_khach_hang'] ?: 'Chưa cập nhật') ?>
                        </div>
                    </div>

                    <div>
                        <div class="warranty-info-label">Địa chỉ</div>
                        <div class="warranty-info-value">
                            <?= warranty_detail_escape($warranty['dia_chi_khach_hang'] ?: 'Chưa cập nhật') ?>
                        </div>
                    </div>

                </div>

            </div>

        </div>

        <!-- THONG TIN SAN PHAM -->
        <div class="col-lg-6">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-box-seam me-2"></i>
                    Thông tin sản phẩm
                </div>

                <div class="card-body">

                    <div class="mb-3">
                        <div class="warranty-info-label">Tên sản phẩm</div>
                        <div class="warranty-info-value">
                            <?= warranty_detail_escape($warranty['ten_san_pham'] ?: 'Không xác định') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="warranty-info-label">Mã SKU</div>
                        <div class="warranty-info-value">
                            <?= warranty_detail_escape($warranty['ma_sku'] ?: '—') ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="warranty-info-label">Mã đơn hàng</div>
                        <div class="warranty-info-value">
                            <?= warranty_detail_escape($warranty['ma_so_don_hang'] ?: '—') ?>
                        </div>
                    </div>

                    <div>
                        <div class="warranty-info-label">Mã sản phẩm trong hệ thống</div>
                        <div class="warranty-info-value">
                            <?= (int)$warranty['ma_san_pham'] ?>
                        </div>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- =================================================
         12. THOI HAN BAO HANH
    ================================================== -->

    <div class="card border-0 shadow-sm mt-4">

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-calendar-check me-2"></i>
            Thời hạn bảo hành
        </div>

        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-4">
                    <div class="warranty-info-label">Ngày mua hàng</div>
                    <div class="warranty-info-value">
                        <?= warranty_detail_date($warranty['ngay_mua']) ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="warranty-info-label">Ngày bắt đầu bảo hành</div>
                    <div class="warranty-info-value">
                        <?= warranty_detail_date($warranty['ngay_bat_dau_bao_hanh']) ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="warranty-info-label">Ngày kết thúc bảo hành</div>
                    <div class="warranty-info-value">
                        <?= warranty_detail_date($warranty['ngay_ket_thuc_bao_hanh']) ?>
                    </div>
                </div>

            </div>

        </div>

    </div>

    <!-- =================================================
         13. MO TA LOI
    ================================================== -->

    <div class="card border-0 shadow-sm mt-4">

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-exclamation-circle me-2"></i>
            Mô tả lỗi từ khách hàng
        </div>

        <div class="card-body">
            <div class="warranty-description-box">
                <?= warranty_detail_escape($warranty['mo_ta_loi'] ?: 'Không có mô tả lỗi.') ?>
            </div>
        </div>

    </div>

    <!-- =================================================
         14. KET QUA XU LY
    ================================================== -->

    <div class="card border-0 shadow-sm mt-4">

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-clipboard-check me-2"></i>
            Kết quả xử lý bảo hành
        </div>

        <div class="card-body">

            <?php if (!empty($warranty['ket_qua_xu_ly'])): ?>

                <div class="warranty-description-box">
                    <?= warranty_detail_escape($warranty['ket_qua_xu_ly']) ?>
                </div>

            <?php else: ?>

                <div class="text-muted text-center py-3">
                    <i class="bi bi-hourglass-split fs-3 d-block mb-2"></i>
                    Chưa có kết quả xử lý bảo hành.
                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- =================================================
         15. GHI CHU
    ================================================== -->

    <div class="card border-0 shadow-sm mt-4">

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-chat-left-text me-2"></i>
            Ghi chú phiếu bảo hành
        </div>

        <div class="card-body">

            <?php if (!empty($warranty['ghi_chu'])): ?>

                <div class="warranty-description-box">
                    <?= warranty_detail_escape($warranty['ghi_chu']) ?>
                </div>

            <?php else: ?>

                <div class="text-muted">
                    Chưa có ghi chú.
                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- =================================================
         16. FORM CAP NHAT TRANG THAI
    ================================================== -->

    <?php if ($canUpdateWarranty): ?>

        <div class="card border-0 shadow-sm warranty-update-card mt-4">

            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-pencil-square me-2"></i>
                Cập nhật xử lý bảo hành
            </div>

            <div class="card-body">

                <?php if (empty($nextStatuses)): ?>

                    <div class="alert alert-secondary mb-0">
                        <i class="bi bi-lock me-2"></i>
                        Phiếu bảo hành đã kết thúc quy trình xử lý. Không thể cập nhật trạng thái thêm.
                    </div>

                <?php else: ?>

                    <div class="alert alert-light border mb-4">

                        <div class="fw-semibold mb-1">
                            Trạng thái hiện tại:
                            <span class="badge bg-<?= warranty_detail_escape($currentStyle['class']) ?>">
                                <?= warranty_detail_escape($currentStatus) ?>
                            </span>
                        </div>

                        <small class="text-muted">
                            Bạn chỉ có thể chuyển phiếu sang những trạng thái tiếp theo được hệ thống cho phép.
                        </small>

                    </div>

                    <form method="POST"
                          action="<?= warranty_detail_escape($updateUrl) ?>"
                          id="warrantyUpdateForm">

                        <input type="hidden"
                               name="id"
                               value="<?= (int)$warrantyId ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= warranty_detail_escape($csrfToken) ?>">

                        <div class="mb-3">

                            <label for="trang_thai" class="form-label fw-semibold">
                                Trạng thái tiếp theo
                                <span class="text-danger">*</span>
                            </label>

                            <select name="trang_thai"
                                    id="trang_thai"
                                    class="form-select"
                                    required>

                                <option value="">-- Chọn trạng thái --</option>

                                <?php foreach ($nextStatuses as $status): ?>

                                    <option value="<?= warranty_detail_escape($status) ?>">
                                        <?= warranty_detail_escape($warrantyStatusLabels[$status] ?? $status) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="mb-3">

                            <label for="noi_dung_xu_ly" class="form-label fw-semibold">
                                Kết quả / nội dung xử lý
                                <span id="resultRequiredLabel" class="text-danger d-none">*</span>
                            </label>

                            <textarea name="noi_dung_xu_ly"
                                      id="noi_dung_xu_ly"
                                      class="form-control"
                                      rows="4"
                                      maxlength="5000"
                                      placeholder="Nhập nội dung kiểm tra, phương án sửa chữa hoặc kết quả xử lý..."></textarea>

                            <div class="form-text">
                                Bắt buộc nhập ít nhất 10 ký tự khi hoàn tất hoặc từ chối bảo hành.
                            </div>

                        </div>

                        <div class="mb-4">

                            <label for="ghi_chu" class="form-label fw-semibold">
                                Ghi chú
                            </label>

                            <textarea name="ghi_chu"
                                      id="ghi_chu"
                                      class="form-control"
                                      rows="3"
                                      maxlength="5000"
                                      placeholder="Nhập ghi chú bổ sung nếu có..."></textarea>

                        </div>

                        <div class="d-flex flex-wrap gap-2">

                            <button type="submit"
                                    class="btn btn-primary"
                                    id="btnWarrantyUpdate">

                                <i class="bi bi-save me-1"></i>
                                Lưu cập nhật

                            </button>

                            <button type="reset"
                                    class="btn btn-outline-secondary">

                                <i class="bi bi-arrow-counterclockwise me-1"></i>
                                Nhập lại

                            </button>

                        </div>

                    </form>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>

    <!-- =================================================
         17. LICH SU XU LY BAO HANH
    ================================================== -->

    <div class="card border-0 shadow-sm mt-4 mb-4">

        <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">

            <div>
                <i class="bi bi-clock-history me-2"></i>
                Lịch sử xử lý bảo hành
            </div>

            <span class="badge bg-light text-dark border">
                <?= count($histories) ?> hoạt động
            </span>

        </div>

        <div class="card-body">

            <?php if (empty($histories)): ?>

                <div class="text-center text-muted py-4">
                    <i class="bi bi-clock-history fs-2 d-block mb-2"></i>
                    Chưa có lịch sử xử lý bảo hành.
                </div>

            <?php else: ?>

                <div class="warranty-timeline">

                    <?php foreach ($histories as $history): ?>

                        <?php
                            $newStatus = $history['trang_thai_moi'];

                            $newStatusLabel = $warrantyStatusLabels[$newStatus]
                                ?? $newStatus;

                            $historyStyle = $warrantyStatusStyles[$newStatus]
                                ?? [
                                    'class' => 'secondary',
                                    'icon' => 'bi-circle'
                                ];

                            $oldStatus = $history['trang_thai_cu'];

                            $oldStatusLabel = $oldStatus
                                ? ($warrantyStatusLabels[$oldStatus] ?? $oldStatus)
                                : 'Khởi tạo phiếu bảo hành';

                            $historyDate = warranty_detail_date(
                                $history['ngay_thuc_hien'],
                                true
                            );

                            $historyActor = $history['ten_nguoi_thuc_hien']
                                ?: 'Hệ thống';
                        ?>

                        <div class="warranty-timeline-item">

                            <div class="warranty-timeline-marker bg-<?= warranty_detail_escape($historyStyle['class']) ?>">
                                <i class="bi <?= warranty_detail_escape($historyStyle['icon']) ?>"></i>
                            </div>

                            <div class="warranty-timeline-content">

                                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">

                                    <div class="warranty-timeline-title">
                                        <span class="badge bg-<?= warranty_detail_escape($historyStyle['class']) ?>">
                                            <?= warranty_detail_escape($newStatusLabel) ?>
                                        </span>
                                    </div>

                                    <small class="text-muted">
                                        <i class="bi bi-calendar3 me-1"></i>
                                        <?= warranty_detail_escape($historyDate) ?>
                                    </small>

                                </div>

                                <div class="mb-2 text-muted small">

                                    <?= warranty_detail_escape($oldStatusLabel) ?>

                                    <i class="bi bi-arrow-right mx-1"></i>

                                    <strong class="text-dark">
                                        <?= warranty_detail_escape($newStatusLabel) ?>
                                    </strong>

                                </div>

                                <div class="warranty-timeline-meta">

                                    <span>
                                        <i class="bi bi-person-circle me-1"></i>
                                        <?= warranty_detail_escape($historyActor) ?>
                                    </span>

                                    <span>
                                        <i class="bi bi-clock me-1"></i>
                                        <?= warranty_detail_escape($historyDate) ?>
                                    </span>

                                </div>

                                <div class="warranty-timeline-description">

                                    <div class="fw-semibold mb-1">
                                        <i class="bi bi-chat-left-text me-1"></i>
                                        Nội dung xử lý
                                    </div>

                                    <?= warranty_detail_escape(
                                        $history['noi_dung_xu_ly'] ?: 'Không có nội dung xử lý.'
                                    ) ?>

                                    <?php if (!empty($history['ghi_chu'])): ?>

                                        <div class="mt-2 pt-2 border-top">
                                            <strong>Ghi chú:</strong>
                                            <?= warranty_detail_escape($history['ghi_chu']) ?>
                                        </div>

                                    <?php endif; ?>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const statusSelect = document.getElementById('trang_thai');
    const resultTextarea = document.getElementById('noi_dung_xu_ly');
    const requiredLabel = document.getElementById('resultRequiredLabel');
    const updateForm = document.getElementById('warrantyUpdateForm');

    if (!statusSelect || !resultTextarea || !updateForm) {
        return;
    }

    function updateResultRequirement() {

        const selectedStatus = statusSelect.value;

        const isRequired =
            selectedStatus === 'COMPLETED' ||
            selectedStatus === 'REJECTED';

        resultTextarea.required = isRequired;

        requiredLabel.classList.toggle('d-none', !isRequired);

        if (selectedStatus === 'REJECTED') {
            resultTextarea.placeholder =
                'Nhập lý do cụ thể từ chối bảo hành...';
        } else if (selectedStatus === 'COMPLETED') {
            resultTextarea.placeholder =
                'Nhập kết quả kiểm tra, sửa chữa và xử lý bảo hành...';
        } else {
            resultTextarea.placeholder =
                'Nhập nội dung kiểm tra, phương án sửa chữa hoặc kết quả xử lý...';
        }
    }

    statusSelect.addEventListener('change', updateResultRequirement);

    updateForm.addEventListener('reset', function () {
        setTimeout(updateResultRequirement, 0);
    });

    updateForm.addEventListener('submit', function (event) {

        const selectedStatus = statusSelect.value;

        if (!selectedStatus) {
            event.preventDefault();
            alert('Vui lòng chọn trạng thái tiếp theo.');
            statusSelect.focus();
            return;
        }

        if (
            selectedStatus === 'COMPLETED' ||
            selectedStatus === 'REJECTED'
        ) {
            if (resultTextarea.value.trim().length < 10) {
                event.preventDefault();

                alert(
                    selectedStatus === 'REJECTED'
                        ? 'Vui lòng nhập lý do từ chối bảo hành, ít nhất 10 ký tự.'
                        : 'Vui lòng nhập kết quả xử lý, ít nhất 10 ký tự.'
                );

                resultTextarea.focus();
                return;
            }
        }

        const confirmMessage =
            'Bạn có chắc chắn muốn cập nhật trạng thái phiếu bảo hành?';

        if (!confirm(confirmMessage)) {
            event.preventDefault();
        }

    });

    updateResultRequirement();

});
</script>
