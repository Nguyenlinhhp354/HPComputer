<?php

// =====================================================
// HP COMPUTER
// FILE: modules/orders/order_detail.php
// CHUC NANG: CHI TIET VA XU LY DON HANG
// =====================================================

require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('orders.view');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('order_detail_escape')) {
    function order_detail_escape($value)
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('order_detail_money')) {
    function order_detail_money($value)
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

// =====================================================
// 2. LAY MA DON HANG
// =====================================================

$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$orderId || $orderId <= 0) {
    echo '<div class="alert alert-danger">Mã đơn hàng không hợp lệ.</div>';
    return;
}

// =====================================================
// 3. LAY THONG TIN DON HANG
// =====================================================

$sqlOrder = "
    SELECT
        dh.*,
        kh.ten_khach_hang,
        kh.so_dien_thoai AS sdt_khach_hang,
        kh.email AS email_khach_hang,
        kh.dia_chi AS dia_chi_khach_hang
    FROM don_hang dh
    LEFT JOIN khach_hang kh
        ON kh.ma_khach_hang = dh.ma_khach_hang
    WHERE dh.ma_don_hang = :order_id
    LIMIT 1
";

$stmtOrder = $pdo->prepare($sqlOrder);
$stmtOrder->execute([
    ':order_id' => $orderId
]);

$order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    echo '<div class="alert alert-warning">Không tìm thấy đơn hàng.</div>';
    return;
}

// =====================================================
// 4. LAY CHI TIET SAN PHAM
// =====================================================

$sqlItems = "
    SELECT
        ma_chi_tiet_don_hang,
        ma_san_pham,
        ten_san_pham,
        so_luong,
        don_gia,
        tien_giam_gia,
        thanh_tien,
        thoi_han_bao_hanh
    FROM chi_tiet_don_hang
    WHERE ma_don_hang = :order_id
    ORDER BY ma_chi_tiet_don_hang ASC
";

$stmtItems = $pdo->prepare($sqlItems);
$stmtItems->execute([
    ':order_id' => $orderId
]);

$items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 5. LAY THONG TIN THANH TOAN
// =====================================================

$sqlPayments = "
    SELECT
        ma_thanh_toan,
        phuong_thuc,
        so_tien,
        ma_giao_dich,
        ngay_thanh_toan,
        trang_thai,
        ghi_chu,
        ngay_tao
    FROM thanh_toan
    WHERE ma_don_hang = :order_id
    ORDER BY ma_thanh_toan DESC
";

$stmtPayments = $pdo->prepare($sqlPayments);
$stmtPayments->execute([
    ':order_id' => $orderId
]);

$payments = $stmtPayments->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 6. LAY LICH SU TRANG THAI
// =====================================================

$sqlHistory = "
    SELECT
        ls.*,
        nd.ho_ten AS ten_nguoi_thuc_hien
    FROM lich_su_trang_thai_don_hang ls
    LEFT JOIN nguoi_dung nd
        ON nd.ma_nguoi_dung = ls.ma_nguoi_thuc_hien
    WHERE ls.ma_don_hang = :order_id
    ORDER BY
        ls.ngay_thay_doi ASC,
        ls.ma_lich_su_trang_thai ASC
";

$stmtHistory = $pdo->prepare($sqlHistory);
$stmtHistory->execute([
    ':order_id' => $orderId
]);

$histories = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 6A. LAY CAC YEU CAU HUY DON HANG
// =====================================================

$sqlCancelRequests = "
    SELECT
        yc.*,
        nd1.ho_ten AS ten_nguoi_yeu_cau,
        nd2.ho_ten AS ten_nguoi_xu_ly
    FROM yeu_cau_huy_don_hang yc
    LEFT JOIN nguoi_dung nd1
        ON nd1.ma_nguoi_dung = yc.ma_nguoi_yeu_cau
    LEFT JOIN nguoi_dung nd2
        ON nd2.ma_nguoi_dung = yc.ma_nguoi_xu_ly
    WHERE yc.ma_don_hang = :order_id
    ORDER BY yc.ngay_tao DESC, yc.ma_yeu_cau_huy DESC
";

$stmtCancelRequests = $pdo->prepare($sqlCancelRequests);
$stmtCancelRequests->execute([
    ':order_id' => $orderId
]);

$cancelRequests = $stmtCancelRequests->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 7. DANH SACH TEN TRANG THAI
// =====================================================

$orderStatusLabels = [
    'PENDING' => 'Chờ xác nhận',
    'CONFIRMED' => 'Đã xác nhận',
    'PROCESSING' => 'Đang chuẩn bị hàng',
    'SHIPPING' => 'Đang giao hàng',
    'COMPLETED' => 'Hoàn thành',
    'CANCELLED' => 'Đã hủy'
];

$paymentStatusLabels = [
    'UNPAID' => 'Chưa thanh toán',
    'PARTIAL' => 'Thanh toán một phần',
    'PAID' => 'Đã thanh toán',
    'REFUNDED' => 'Đã hoàn tiền'
];

$paymentMethodLabels = [
    'CASH' => 'Tiền mặt',
    'BANK_TRANSFER' => 'Chuyển khoản',
    'COD' => 'Thanh toán khi nhận hàng'
];

$paymentTransactionLabels = [
    'PENDING' => 'Đang chờ',
    'SUCCESS' => 'Thành công',
    'FAILED' => 'Thất bại',
    'CANCELLED' => 'Đã hủy',
    'REFUNDED' => 'Đã hoàn tiền'
];

$cancelRequestStatusLabels = [
    'PENDING' => 'Chờ xử lý',
    'APPROVED' => 'Đã duyệt',
    'REJECTED' => 'Đã từ chối'
];

$cancelRequestStatusColors = [
    'PENDING' => 'warning',
    'APPROVED' => 'success',
    'REJECTED' => 'danger'
];

// =====================================================
// 8. CAU HINH GIAO DIEN TIMELINE
// =====================================================

$historyStatusStyles = [
    'PENDING' => [
        'class' => 'secondary',
        'icon' => 'bi-hourglass-split'
    ],
    'CONFIRMED' => [
        'class' => 'primary',
        'icon' => 'bi-check-circle'
    ],
    'PROCESSING' => [
        'class' => 'warning',
        'icon' => 'bi-box-seam'
    ],
    'SHIPPING' => [
        'class' => 'info',
        'icon' => 'bi-truck'
    ],
    'COMPLETED' => [
        'class' => 'success',
        'icon' => 'bi-check2-all'
    ],
    'CANCELLED' => [
        'class' => 'danger',
        'icon' => 'bi-x-circle'
    ]
];

$currentRawStatus = $order['trang_thai_don_hang'];

$currentStatus = $orderStatusLabels[$currentRawStatus]
    ?? $currentRawStatus;

$currentPaymentStatus = $paymentStatusLabels[$order['trang_thai_thanh_toan']]
    ?? $order['trang_thai_thanh_toan'];

// =====================================================
// 9. KIEM TRA QUYEN THAO TAC
// =====================================================

$canConfirm = co_quyen('orders.confirm');
$canCancel = co_quyen('orders.cancel');
$canPrepare = co_quyen('orders.prepare');
$canShip = co_quyen('orders.ship');
$canComplete = co_quyen('orders.complete');

// Kiểm tra có yêu cầu hủy đang chờ xử lý
$hasPendingCancelRequest = false;

foreach ($cancelRequests as $cancelRequest) {
    if ($cancelRequest['trang_thai'] === 'PENDING') {
        $hasPendingCancelRequest = true;
        break;
    }
}

// Kiểm tra quyền hiển thị thao tác đơn hàng
$canShowActions = false;

if ($currentRawStatus === 'PENDING' && ($canConfirm || $canCancel)) {
    $canShowActions = true;
}

if ($currentRawStatus === 'CONFIRMED' && ($canPrepare || $canCancel)) {
    $canShowActions = true;
}

if ($currentRawStatus === 'PROCESSING' && $canShip) {
    $canShowActions = true;
}

if ($currentRawStatus === 'SHIPPING' && $canComplete) {
    $canShowActions = true;
}

// =====================================================
// 10. LAY THONG BAO SAU KHI XU LY
// =====================================================

$orderMessage = $_SESSION['order_message'] ?? null;
unset($_SESSION['order_message']);

$csrfToken = $_SESSION['csrf_token'] ?? '';

$updateUrl = rtrim(BASE_URL, '/') . '/modules/orders/update_status.php';

?>

<style>
    /* ================================================
       ORDER HISTORY TIMELINE
    ================================================ */

    .order-timeline {
        position: relative;
        padding: 8px 0 8px 4px;
    }

    .order-timeline-item {
        position: relative;
        padding: 0 0 28px 42px;
    }

    .order-timeline-item:last-child {
        padding-bottom: 0;
    }

    .order-timeline-item::before {
        content: "";
        position: absolute;
        left: 13px;
        top: 27px;
        bottom: -1px;
        width: 2px;
        background: #dee2e6;
    }

    .order-timeline-item:last-child::before {
        display: none;
    }

    .order-timeline-marker {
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

    .order-timeline-content {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 10px;
        padding: 14px 16px;
    }

    .order-timeline-title {
        font-weight: 600;
        font-size: 15px;
        margin-bottom: 8px;
    }

    .order-timeline-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 8px 20px;
        font-size: 13px;
        color: #6c757d;
    }

    .order-timeline-reason {
        margin-top: 10px;
        padding-top: 10px;
        border-top: 1px solid #e9ecef;
        font-size: 14px;
        color: #495057;
    }

    /* ================================================
       CANCEL REQUEST
    ================================================ */

    .cancel-request-card {
        border-left: 4px solid #ffc107 !important;
    }

    .cancel-request-reason {
        background: #fff8e1;
        border: 1px solid #ffe08a;
        border-radius: 8px;
        padding: 12px;
        overflow-wrap: anywhere;
    }

    @media (max-width: 576px) {
        .order-timeline-item {
            padding-left: 36px;
        }

        .order-timeline-content {
            padding: 12px;
        }

        .order-timeline-meta {
            flex-direction: column;
            gap: 5px;
        }
    }
</style>

<div class="container-fluid py-3">

    <!-- TIEU DE -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">

        <div>
            <h4 class="fw-bold mb-1">Chi tiết đơn hàng</h4>

            <div class="text-muted">
                Mã đơn hàng:
                <strong>
                    <?= order_detail_escape($order['ma_so_don_hang']) ?>
                </strong>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a
                href="order_invoice.php?id=<?= (int)$orderId ?>"
                target="_blank"
                rel="noopener"
                class="btn btn-primary"
            >
                <i class="bi bi-printer me-1"></i>
                In hóa đơn
            </a>

            <a href="orders.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left"></i>
                Quay lại danh sách
            </a>
        </div>

    </div>

    <!-- THONG BAO -->
    <?php if ($orderMessage): ?>

        <div class="alert alert-<?= order_detail_escape($orderMessage['type']) ?> alert-dismissible fade show">

            <?= order_detail_escape($orderMessage['message']) ?>

            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <!-- TRANG THAI -->
    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <div class="row g-3">

                <div class="col-md-4">
                    <div class="text-muted small mb-1">Trạng thái đơn hàng</div>

                    <span class="badge bg-primary fs-6">
                        <?= order_detail_escape($currentStatus) ?>
                    </span>
                </div>

                <div class="col-md-4">
                    <div class="text-muted small mb-1">Trạng thái thanh toán</div>

                    <span class="badge bg-info text-dark fs-6">
                        <?= order_detail_escape($currentPaymentStatus) ?>
                    </span>
                </div>

                <div class="col-md-4">
                    <div class="text-muted small mb-1">Ngày đặt hàng</div>

                    <strong>
                        <?= date('d/m/Y H:i', strtotime($order['ngay_dat'])) ?>
                    </strong>
                </div>

            </div>

        </div>

    </div>

    <!-- =================================================
         11. KHU VUC YEU CAU HUY DON HANG
    ================================================== -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">

            <div>
                <i class="bi bi-x-circle me-2 text-danger"></i>
                Yêu cầu hủy đơn hàng
            </div>

            <span class="badge bg-secondary">
                <?= count($cancelRequests) ?> yêu cầu
            </span>

        </div>

        <div class="card-body">

            <?php if (empty($cancelRequests)): ?>

                <div class="text-center text-muted py-3">
                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                    Khách hàng chưa gửi yêu cầu hủy đơn hàng.
                </div>

            <?php else: ?>

                <?php foreach ($cancelRequests as $cancelRequest): ?>

                    <?php
                    $requestStatus = $cancelRequest['trang_thai'];

                    $requestStatusLabel =
                        $cancelRequestStatusLabels[$requestStatus]
                        ?? $requestStatus;

                    $requestStatusColor =
                        $cancelRequestStatusColors[$requestStatus]
                        ?? 'secondary';

                    $requestDate = !empty($cancelRequest['ngay_tao'])
                        ? date('d/m/Y H:i', strtotime($cancelRequest['ngay_tao']))
                        : 'Không xác định';

                    $processedDate = !empty($cancelRequest['ngay_xu_ly'])
                        ? date('d/m/Y H:i', strtotime($cancelRequest['ngay_xu_ly']))
                        : null;

                    $canProcessThisRequest = (
                        $canCancel &&
                        $requestStatus === 'PENDING' &&
                        in_array($currentRawStatus, ['CONFIRMED', 'PROCESSING'], true)
                    );
                    ?>

                    <div class="border rounded p-3 mb-3
                        <?= $requestStatus === 'PENDING' ? 'cancel-request-card' : '' ?>">

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">

                            <div class="fw-semibold">
                                Yêu cầu #<?= (int)$cancelRequest['ma_yeu_cau_huy'] ?>
                            </div>

                            <span class="badge bg-<?= order_detail_escape($requestStatusColor) ?>">
                                <?= order_detail_escape($requestStatusLabel) ?>
                            </span>

                        </div>

                        <div class="row g-3 mb-3">

                            <div class="col-md-6">

                                <div class="small text-muted">
                                    Người yêu cầu
                                </div>

                                <strong>
                                    <?= order_detail_escape(
                                        $cancelRequest['ten_nguoi_yeu_cau'] ?: 'Không xác định'
                                    ) ?>
                                </strong>

                            </div>

                            <div class="col-md-6">

                                <div class="small text-muted">
                                    Thời gian gửi
                                </div>

                                <strong>
                                    <?= order_detail_escape($requestDate) ?>
                                </strong>

                            </div>

                        </div>

                        <div class="mb-3">

                            <div class="small text-muted mb-1">
                                Lý do khách hàng yêu cầu hủy
                            </div>

                            <div class="cancel-request-reason">
                                <?= nl2br(order_detail_escape($cancelRequest['ly_do_huy'])) ?>
                            </div>

                        </div>

                        <?php if ($requestStatus === 'REJECTED'): ?>

                            <div class="alert alert-danger mb-3">

                                <div class="fw-semibold mb-1">
                                    Lý do từ chối
                                </div>

                                <?= nl2br(order_detail_escape(
                                    $cancelRequest['ly_do_tu_choi'] ?: 'Không có lý do'
                                )) ?>

                            </div>

                        <?php endif; ?>

                        <?php if ($requestStatus !== 'PENDING'): ?>

                            <div class="small text-muted">

                                <i class="bi bi-person-check me-1"></i>

                                Người xử lý:

                                <strong>
                                    <?= order_detail_escape(
                                        $cancelRequest['ten_nguoi_xu_ly'] ?: 'Không xác định'
                                    ) ?>
                                </strong>

                                <?php if ($processedDate): ?>

                                    <span class="ms-2">
                                        <i class="bi bi-clock me-1"></i>
                                        <?= order_detail_escape($processedDate) ?>
                                    </span>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                        <?php if ($canProcessThisRequest): ?>

                            <hr>

                            <div class="d-flex flex-wrap gap-2">

                                <!-- DUYET HUY -->
                                <form
                                    method="POST"
                                    action="<?= order_detail_escape($updateUrl) ?>"
                                    onsubmit="return confirm('Bạn chắc chắn muốn duyệt yêu cầu hủy và chuyển đơn hàng sang trạng thái Đã hủy?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= order_detail_escape($csrfToken) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="ma_don_hang"
                                        value="<?= (int)$orderId ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="ma_yeu_cau_huy"
                                        value="<?= (int)$cancelRequest['ma_yeu_cau_huy'] ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="approve_cancel"
                                    >

                                    <button type="submit" class="btn btn-success">
                                        <i class="bi bi-check-circle me-1"></i>
                                        Duyệt hủy đơn
                                    </button>

                                </form>

                                <!-- MO FORM TU CHOI -->
                                <button
                                    type="button"
                                    class="btn btn-outline-danger"
                                    data-bs-toggle="collapse"
                                    data-bs-target="#rejectCancel<?= (int)$cancelRequest['ma_yeu_cau_huy'] ?>"
                                >
                                    <i class="bi bi-x-circle me-1"></i>
                                    Từ chối yêu cầu
                                </button>

                            </div>

                            <!-- FORM TU CHOI -->
                            <div
                                class="collapse mt-3"
                                id="rejectCancel<?= (int)$cancelRequest['ma_yeu_cau_huy'] ?>"
                            >

                                <div class="border rounded p-3 bg-light">

                                    <form
                                        method="POST"
                                        action="<?= order_detail_escape($updateUrl) ?>"
                                        onsubmit="return confirm('Bạn chắc chắn muốn từ chối yêu cầu hủy này?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= order_detail_escape($csrfToken) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="ma_don_hang"
                                            value="<?= (int)$orderId ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="ma_yeu_cau_huy"
                                            value="<?= (int)$cancelRequest['ma_yeu_cau_huy'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="reject_cancel"
                                        >

                                        <div class="mb-3">

                                            <label class="form-label fw-semibold">
                                                Lý do từ chối
                                            </label>

                                            <textarea
                                                name="ly_do_tu_choi"
                                                class="form-control"
                                                rows="3"
                                                maxlength="2000"
                                                placeholder="Nhập lý do từ chối yêu cầu hủy..."
                                                required
                                            ></textarea>

                                        </div>

                                        <button type="submit" class="btn btn-danger">
                                            <i class="bi bi-x-circle me-1"></i>
                                            Xác nhận từ chối
                                        </button>

                                    </form>

                                </div>

                            </div>

                        <?php elseif ($requestStatus === 'PENDING'): ?>

                            <div class="alert alert-warning mb-0 mt-3">

                                <?php if (!in_array($currentRawStatus, ['CONFIRMED', 'PROCESSING'], true)): ?>

                                    Không thể xử lý yêu cầu vì trạng thái đơn hàng hiện tại không phù hợp.

                                <?php else: ?>

                                    Bạn không có quyền xử lý yêu cầu hủy này.

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

    <!-- =================================================
         12. KHU VUC THAO TAC DON HANG
    ================================================== -->

    <?php if ($canShowActions): ?>

        <div class="card border-0 shadow-sm mb-4">

            <div class="card-header bg-white fw-bold py-3">
                <i class="bi bi-gear me-2"></i>
                Xử lý đơn hàng
            </div>

            <div class="card-body">

                <p class="text-muted mb-3">
                    Chọn thao tác phù hợp với trạng thái đơn hàng hiện tại.
                </p>

                <div class="d-flex flex-wrap gap-2">

                    <?php if ($currentRawStatus === 'PENDING' && $canConfirm): ?>

                        <form
                            method="POST"
                            action="<?= order_detail_escape($updateUrl) ?>"
                            onsubmit="return confirm('Bạn có chắc chắn muốn xác nhận đơn hàng này?');"
                        >

                            <input type="hidden" name="csrf_token"
                                   value="<?= order_detail_escape($csrfToken) ?>">

                            <input type="hidden" name="ma_don_hang"
                                   value="<?= (int)$orderId ?>">

                            <input type="hidden" name="action" value="confirm">

                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-check-circle me-1"></i>
                                Xác nhận đơn hàng
                            </button>

                        </form>

                    <?php endif; ?>

                    <?php if ($currentRawStatus === 'CONFIRMED' && $canPrepare): ?>

                        <form
                            method="POST"
                            action="<?= order_detail_escape($updateUrl) ?>"
                            onsubmit="return confirm('Chuyển đơn hàng sang trạng thái chuẩn bị hàng?');"
                        >

                            <input type="hidden" name="csrf_token"
                                   value="<?= order_detail_escape($csrfToken) ?>">

                            <input type="hidden" name="ma_don_hang"
                                   value="<?= (int)$orderId ?>">

                            <input type="hidden" name="action" value="prepare">

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-box-seam me-1"></i>
                                Chuẩn bị hàng
                            </button>

                        </form>

                    <?php endif; ?>

                    <?php if ($currentRawStatus === 'PROCESSING' && $canShip): ?>

                        <form
                            method="POST"
                            action="<?= order_detail_escape($updateUrl) ?>"
                            onsubmit="return confirm('Xác nhận bàn giao đơn hàng cho đơn vị giao hàng?');"
                        >

                            <input type="hidden" name="csrf_token"
                                   value="<?= order_detail_escape($csrfToken) ?>">

                            <input type="hidden" name="ma_don_hang"
                                   value="<?= (int)$orderId ?>">

                            <input type="hidden" name="action" value="ship">

                            <button type="submit" class="btn btn-info text-dark">
                                <i class="bi bi-truck me-1"></i>
                                Bàn giao giao hàng
                            </button>

                        </form>

                    <?php endif; ?>

                    <?php if ($currentRawStatus === 'SHIPPING' && $canComplete): ?>

                        <form
                            method="POST"
                            action="<?= order_detail_escape($updateUrl) ?>"
                            onsubmit="return confirm('Xác nhận đơn hàng đã được giao thành công?');"
                        >

                            <input type="hidden" name="csrf_token"
                                   value="<?= order_detail_escape($csrfToken) ?>">

                            <input type="hidden" name="ma_don_hang"
                                   value="<?= (int)$orderId ?>">

                            <input type="hidden" name="action" value="complete">

                            <button type="submit" class="btn btn-success">
                                <i class="bi bi-check2-all me-1"></i>
                                Hoàn tất đơn hàng
                            </button>

                        </form>

                    <?php endif; ?>

                    <!-- HUY DON TRUC TIEP -->
                    <?php if (
                        $canCancel &&
                        !$hasPendingCancelRequest &&
                        in_array($currentRawStatus, ['PENDING', 'CONFIRMED'], true)
                    ): ?>

                        <button
                            type="button"
                            class="btn btn-outline-danger"
                            data-bs-toggle="collapse"
                            data-bs-target="#cancelOrderForm"
                        >
                            <i class="bi bi-x-circle me-1"></i>
                            Hủy đơn hàng
                        </button>

                    <?php endif; ?>

                </div>

                <!-- FORM NHAP LY DO HUY -->
                <?php if (
                    $canCancel &&
                    !$hasPendingCancelRequest &&
                    in_array($currentRawStatus, ['PENDING', 'CONFIRMED'], true)
                ): ?>

                    <div class="collapse mt-3" id="cancelOrderForm">

                        <div class="border rounded p-3 bg-light">

                            <form
                                method="POST"
                                action="<?= order_detail_escape($updateUrl) ?>"
                                onsubmit="return confirm('Bạn chắc chắn muốn hủy đơn hàng này? Thao tác này không thể hoàn tác.');"
                            >

                                <input type="hidden" name="csrf_token"
                                       value="<?= order_detail_escape($csrfToken) ?>">

                                <input type="hidden" name="ma_don_hang"
                                       value="<?= (int)$orderId ?>">

                                <input type="hidden" name="action" value="cancel">

                                <div class="mb-3">

                                    <label class="form-label fw-semibold">
                                        Lý do hủy đơn hàng
                                    </label>

                                    <textarea
                                        name="ly_do_thay_doi"
                                        class="form-control"
                                        rows="3"
                                        maxlength="1000"
                                        placeholder="Nhập lý do hủy đơn hàng..."
                                        required
                                    ></textarea>

                                </div>

                                <button type="submit" class="btn btn-danger">
                                    <i class="bi bi-trash me-1"></i>
                                    Xác nhận hủy đơn
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endif; ?>

                <?php if ($hasPendingCancelRequest): ?>

                    <div class="alert alert-warning mt-3 mb-0">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        Đơn hàng đang có yêu cầu hủy chờ xử lý.
                        Vui lòng duyệt hoặc từ chối yêu cầu ở khu vực phía trên
                        trước khi thực hiện thao tác hủy trực tiếp.
                    </div>

                <?php endif; ?>

            </div>

        </div>

    <?php endif; ?>

    <!-- THONG TIN KHACH HANG VA GIAO HANG -->
    <div class="row g-4">

        <div class="col-lg-6">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-person me-2"></i>
                    Thông tin khách hàng
                </div>

                <div class="card-body">

                    <p>
                        <strong>Tên khách hàng:</strong><br>
                        <?= order_detail_escape($order['ten_khach_hang'] ?: $order['ten_nguoi_nhan']) ?>
                    </p>

                    <p>
                        <strong>Số điện thoại:</strong><br>
                        <?= order_detail_escape($order['sdt_khach_hang'] ?: $order['sdt_nguoi_nhan']) ?>
                    </p>

                    <p>
                        <strong>Email:</strong><br>
                        <?= order_detail_escape($order['email_khach_hang'] ?: 'Chưa cập nhật') ?>
                    </p>

                    <p class="mb-0">
                        <strong>Địa chỉ khách hàng:</strong><br>
                        <?= order_detail_escape($order['dia_chi_khach_hang'] ?: 'Chưa cập nhật') ?>
                    </p>

                </div>

            </div>

        </div>

        <div class="col-lg-6">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-header bg-white fw-bold py-3">
                    <i class="bi bi-truck me-2"></i>
                    Thông tin giao hàng
                </div>

                <div class="card-body">

                    <p>
                        <strong>Người nhận:</strong><br>
                        <?= order_detail_escape($order['ten_nguoi_nhan']) ?>
                    </p>

                    <p>
                        <strong>Số điện thoại nhận:</strong><br>
                        <?= order_detail_escape($order['sdt_nguoi_nhan']) ?>
                    </p>

                    <p>
                        <strong>Địa chỉ giao hàng:</strong><br>
                        <?= order_detail_escape($order['dia_chi_giao_hang']) ?>
                    </p>

                    <p class="mb-0">
                        <strong>Ghi chú:</strong><br>
                        <?= nl2br(order_detail_escape($order['ghi_chu'] ?: 'Không có ghi chú')) ?>
                    </p>

                </div>

            </div>

        </div>

    </div>

    <!-- DANH SACH SAN PHAM -->
    <div class="card border-0 shadow-sm mt-4">

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-box-seam me-2"></i>
            Sản phẩm trong đơn hàng
        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Sản phẩm</th>
                            <th class="text-center">Số lượng</th>
                            <th class="text-end">Đơn giá</th>
                            <th class="text-end">Giảm giá</th>
                            <th class="text-end pe-3">Thành tiền</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($items)): ?>

                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">
                                Đơn hàng chưa có sản phẩm.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($items as $item): ?>

                            <tr>

                                <td class="ps-3">
                                    <div class="fw-semibold">
                                        <?= order_detail_escape($item['ten_san_pham']) ?>
                                    </div>

                                    <small class="text-muted">
                                        Mã sản phẩm:
                                        <?= (int)$item['ma_san_pham'] ?>
                                        · Bảo hành:
                                        <?= (int)$item['thoi_han_bao_hanh'] ?> tháng
                                    </small>
                                </td>

                                <td class="text-center">
                                    <?= number_format((int)$item['so_luong']) ?>
                                </td>

                                <td class="text-end">
                                    <?= order_detail_money($item['don_gia']) ?>
                                </td>

                                <td class="text-end">
                                    <?= order_detail_money($item['tien_giam_gia']) ?>
                                </td>

                                <td class="text-end pe-3 fw-semibold">
                                    <?= order_detail_money($item['thanh_tien']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <!-- TONG TIEN -->
    <div class="row justify-content-end mt-4">

        <div class="col-lg-5 col-md-7">

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-white fw-bold py-3">
                    Tổng kết đơn hàng
                </div>

                <div class="card-body">

                    <div class="d-flex justify-content-between mb-2">
                        <span>Tạm tính</span>
                        <strong><?= order_detail_money($order['tam_tinh']) ?></strong>
                    </div>

                    <div class="d-flex justify-content-between mb-2">
                        <span>Giảm giá</span>
                        <strong class="text-danger">
                            -<?= order_detail_money($order['tien_giam_gia']) ?>
                        </strong>
                    </div>

                    <div class="d-flex justify-content-between mb-2">
                        <span>Phí vận chuyển</span>
                        <strong><?= order_detail_money($order['phi_van_chuyen']) ?></strong>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold">Tổng thanh toán</span>

                        <strong class="text-primary fs-4">
                            <?= order_detail_money($order['tong_tien']) ?>
                        </strong>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- LICH SU THANH TOAN -->
    <div class="card border-0 shadow-sm mt-4">

        <div class="card-header bg-white fw-bold py-3">
            <i class="bi bi-credit-card me-2"></i>
            Lịch sử thanh toán
        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Phương thức</th>
                            <th>Số tiền</th>
                            <th>Mã giao dịch</th>
                            <th>Ngày thanh toán</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($payments)): ?>

                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Chưa có thông tin thanh toán.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($payments as $payment): ?>

                            <tr>

                                <td class="ps-3">
                                    <?= order_detail_escape(
                                        $paymentMethodLabels[$payment['phuong_thuc']]
                                        ?? $payment['phuong_thuc']
                                    ) ?>
                                </td>

                                <td>
                                    <?= order_detail_money($payment['so_tien']) ?>
                                </td>

                                <td>
                                    <?= order_detail_escape($payment['ma_giao_dich'] ?: '—') ?>
                                </td>

                                <td>
                                    <?= $payment['ngay_thanh_toan']
                                        ? date('d/m/Y H:i', strtotime($payment['ngay_thanh_toan']))
                                        : 'Chưa thanh toán' ?>
                                </td>

                                <td>
                                    <?= order_detail_escape(
                                        $paymentTransactionLabels[$payment['trang_thai']]
                                        ?? $payment['trang_thai']
                                    ) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <!-- =================================================
         LICH SU XU LY DON HANG - TIMELINE
    ================================================== -->

    <div class="card border-0 shadow-sm mt-4 mb-4">

        <div class="card-header bg-white fw-bold py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">

            <div>
                <i class="bi bi-clock-history me-2"></i>
                Tiến trình xử lý đơn hàng
            </div>

            <span class="badge bg-light text-dark border">
                <?= count($histories) ?> hoạt động
            </span>

        </div>

        <div class="card-body">

            <?php if (empty($histories)): ?>

                <div class="text-center text-muted py-4">
                    <i class="bi bi-clock-history fs-2 d-block mb-2"></i>
                    Chưa có lịch sử thay đổi trạng thái.
                </div>

            <?php else: ?>

                <div class="order-timeline">

                    <?php foreach ($histories as $history): ?>

                        <?php
                        $newStatus = $history['trang_thai_moi'];

                        $statusLabel = $orderStatusLabels[$newStatus]
                            ?? $newStatus;

                        $statusStyle = $historyStatusStyles[$newStatus]
                            ?? [
                                'class' => 'secondary',
                                'icon' => 'bi-circle'
                            ];

                        $oldStatus = $history['trang_thai_cu'];

                        $oldStatusLabel = $oldStatus
                            ? ($orderStatusLabels[$oldStatus] ?? $oldStatus)
                            : 'Khởi tạo đơn hàng';

                        $historyDate = !empty($history['ngay_thay_doi'])
                            ? date('d/m/Y H:i', strtotime($history['ngay_thay_doi']))
                            : 'Không xác định';

                        $historyActor = $history['ten_nguoi_thuc_hien']
                            ?: 'Hệ thống';
                        ?>

                        <div class="order-timeline-item">

                            <!-- ICON TRANG THAI -->
                            <div class="order-timeline-marker bg-<?= order_detail_escape($statusStyle['class']) ?>">
                                <i class="bi <?= order_detail_escape($statusStyle['icon']) ?>"></i>
                            </div>

                            <!-- NOI DUNG -->
                            <div class="order-timeline-content">

                                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">

                                    <div class="order-timeline-title">

                                        <span class="badge bg-<?= order_detail_escape($statusStyle['class']) ?> me-1">
                                            <?= order_detail_escape($statusLabel) ?>
                                        </span>

                                    </div>

                                    <small class="text-muted">
                                        <i class="bi bi-calendar3 me-1"></i>
                                        <?= order_detail_escape($historyDate) ?>
                                    </small>

                                </div>

                                <!-- CHUYEN DOI TRANG THAI -->
                                <div class="mb-2 text-muted small">

                                    <?= order_detail_escape($oldStatusLabel) ?>

                                    <i class="bi bi-arrow-right mx-1"></i>

                                    <strong class="text-dark">
                                        <?= order_detail_escape($statusLabel) ?>
                                    </strong>

                                </div>

                                <!-- NGUOI THUC HIEN -->
                                <div class="order-timeline-meta">

                                    <span>
                                        <i class="bi bi-person-circle me-1"></i>
                                        <?= order_detail_escape($historyActor) ?>
                                    </span>

                                    <span>
                                        <i class="bi bi-clock me-1"></i>
                                        <?= order_detail_escape($historyDate) ?>
                                    </span>

                                </div>

                                <!-- LY DO -->
                                <div class="order-timeline-reason">

                                    <span class="fw-semibold">
                                        <i class="bi bi-chat-left-text me-1"></i>
                                        Nội dung:
                                    </span>

                                    <?= nl2br(order_detail_escape(
                                        $history['ly_do_thay_doi'] ?: 'Không có ghi chú'
                                    )) ?>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </div>

    </div>

</div>
