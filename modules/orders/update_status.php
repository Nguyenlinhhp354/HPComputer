<?php

// =====================================================
// HP COMPUTER
// FILE: modules/orders/update_status.php
// CHUC NANG: CAP NHAT TRANG THAI VA XU LY YEU CAU HUY
// =====================================================

// =====================================================
// 1. KHOI TAO
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';
require_once __DIR__ . '/../../includes/inventory_order.php';

// =====================================================
// 2. HAM THONG BAO VA CHUYEN HUONG
// =====================================================

if (!function_exists('order_update_redirect')) {
    function order_update_redirect($orderId, $type, $message)
    {
        $_SESSION['order_message'] = [
            'type' => $type,
            'message' => $message
        ];

        $baseUrl = rtrim(BASE_URL, '/');

        if ((int)$orderId > 0) {
            header('Location: ' . $baseUrl . '/order_detail.php?id=' . (int)$orderId);
        } else {
            header('Location: ' . $baseUrl . '/orders.php');
        }

        exit;
    }
}

// =====================================================
// 3. CHI CHO PHEP POST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    order_update_redirect(0, 'danger', 'Phương thức truy cập không hợp lệ.');
}

$orderId = filter_input(INPUT_POST, 'ma_don_hang', FILTER_VALIDATE_INT);
$action = trim($_POST['action'] ?? '');
$reason = trim($_POST['ly_do_thay_doi'] ?? '');
$rejectReason = trim($_POST['ly_do_tu_choi'] ?? '');
$requestId = filter_input(INPUT_POST, 'ma_yeu_cau_huy', FILTER_VALIDATE_INT);
$csrfToken = $_POST['csrf_token'] ?? '';

if (!$orderId || $orderId <= 0) {
    order_update_redirect(0, 'danger', 'Mã đơn hàng không hợp lệ.');
}

// =====================================================
// 4. KIEM TRA CSRF
// =====================================================

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($csrfToken) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    order_update_redirect($orderId, 'danger', 'Phiên làm việc không hợp lệ. Vui lòng thử lại.');
}

// =====================================================
// 5. KHAI BAO CAC THAO TAC TRANG THAI DON HANG
// =====================================================

$actions = [

    'confirm' => [
        'permission' => 'orders.confirm',
        'from' => ['PENDING'],
        'to' => 'CONFIRMED',
        'message' => 'Xác nhận đơn hàng thành công.'
    ],

    'cancel' => [
        'permission' => 'orders.cancel',
        'from' => ['PENDING', 'CONFIRMED'],
        'to' => 'CANCELLED',
        'message' => 'Hủy đơn hàng thành công.'
    ],

    'prepare' => [
        'permission' => 'orders.prepare',
        'from' => ['CONFIRMED'],
        'to' => 'PROCESSING',
        'message' => 'Đã chuyển đơn hàng sang trạng thái chuẩn bị hàng.'
    ],

    'ship' => [
        'permission' => 'orders.ship',
        'from' => ['PROCESSING'],
        'to' => 'SHIPPING',
        'message' => 'Đã cập nhật đơn hàng đang giao.'
    ],

    'complete' => [
        'permission' => 'orders.complete',
        'from' => ['SHIPPING'],
        'to' => 'COMPLETED',
        'message' => 'Đã hoàn tất đơn hàng.'
    ]

];

// =====================================================
// 6. KIEM TRA QUYEN VA DU LIEU THAO TAC
// =====================================================

// Hai thao tac duyet/tu choi yeu cau huy
$cancelRequestActions = [
    'approve_cancel',
    'reject_cancel'
];

if (in_array($action, $cancelRequestActions, true)) {

    yeu_cau_quyen('orders.cancel');

    if (!$requestId || $requestId <= 0) {
        order_update_redirect($orderId, 'danger', 'Mã yêu cầu hủy không hợp lệ.');
    }

    if ($action === 'reject_cancel' && $rejectReason === '') {
        order_update_redirect($orderId, 'danger', 'Vui lòng nhập lý do từ chối yêu cầu hủy.');
    }

    if (mb_strlen($rejectReason, 'UTF-8') > 2000) {
        order_update_redirect($orderId, 'danger', 'Lý do từ chối không được vượt quá 2000 ký tự.');
    }

} else {

    if (!isset($actions[$action])) {
        order_update_redirect($orderId, 'danger', 'Thao tác không hợp lệ.');
    }

    $selectedAction = $actions[$action];

    yeu_cau_quyen($selectedAction['permission']);

    if ($action === 'cancel' && $reason === '') {
        order_update_redirect($orderId, 'danger', 'Vui lòng nhập lý do hủy đơn hàng.');
    }

    if (mb_strlen($reason, 'UTF-8') > 2000) {
        order_update_redirect($orderId, 'danger', 'Lý do thay đổi không được vượt quá 2000 ký tự.');
    }
}

// =====================================================
// 7. XU LY BANG TRANSACTION
// =====================================================

try {

    $pdo->beginTransaction();

    // Khoa don hang de tranh cap nhat dong thoi
    $stmtOrder = $pdo->prepare("
        SELECT
            ma_don_hang,
            ma_so_don_hang,
            trang_thai_don_hang
        FROM don_hang
        WHERE ma_don_hang = :order_id
        FOR UPDATE
    ");

    $stmtOrder->execute([
        ':order_id' => $orderId
    ]);

    $order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        throw new Exception('Không tìm thấy đơn hàng.');
    }

    $oldStatus = $order['trang_thai_don_hang'];

    $userId = !empty($_SESSION['ma_nguoi_dung'])
        ? (int)$_SESSION['ma_nguoi_dung']
        : null;

    // =================================================
    // 7A. DUYET HOAC TU CHOI YEU CAU HUY
    // =================================================

    if (in_array($action, $cancelRequestActions, true)) {

        // Khoa yeu cau huy
        $stmtRequest = $pdo->prepare("
            SELECT
                ma_yeu_cau_huy,
                ma_don_hang,
                ma_nguoi_yeu_cau,
                ly_do_huy,
                trang_thai
            FROM yeu_cau_huy_don_hang
            WHERE ma_yeu_cau_huy = :request_id
              AND ma_don_hang = :order_id
            LIMIT 1
            FOR UPDATE
        ");

        $stmtRequest->execute([
            ':request_id' => $requestId,
            ':order_id' => $orderId
        ]);

        $cancelRequest = $stmtRequest->fetch(PDO::FETCH_ASSOC);

        if (!$cancelRequest) {
            throw new Exception('Không tìm thấy yêu cầu hủy thuộc đơn hàng này.');
        }

        if ($cancelRequest['trang_thai'] !== 'PENDING') {
            throw new Exception('Yêu cầu hủy này đã được xử lý trước đó.');
        }

        // Chi duyet/tu choi khi don chua chuyen sang giao hang
        if (!in_array($oldStatus, ['CONFIRMED', 'PROCESSING'], true)) {
            throw new Exception(
                'Không thể xử lý yêu cầu hủy vì trạng thái đơn hàng hiện tại không còn phù hợp.'
            );
        }

        if ($action === 'approve_cancel') {
            inv_order_cancel($pdo, (int)$orderId, (int)$userId, $oldStatus);

            // Cap nhat yeu cau thanh APPROVED
            $stmtApprove = $pdo->prepare("
                UPDATE yeu_cau_huy_don_hang
                SET
                    trang_thai = 'APPROVED',
                    ma_nguoi_xu_ly = :user_id,
                    ngay_xu_ly = NOW(),
                    ly_do_tu_choi = NULL
                WHERE ma_yeu_cau_huy = :request_id
                  AND trang_thai = 'PENDING'
            ");

            $stmtApprove->execute([
                ':user_id' => $userId,
                ':request_id' => $requestId
            ]);

            if ($stmtApprove->rowCount() !== 1) {
                throw new Exception('Yêu cầu hủy đã được xử lý bởi người khác.');
            }

            // Chuyen trang thai don hang sang CANCELLED
            $stmtCancelOrder = $pdo->prepare("
                UPDATE don_hang
                SET
                    trang_thai_don_hang = 'CANCELLED',
                    ngay_cap_nhat = NOW()
                WHERE ma_don_hang = :order_id
                  AND trang_thai_don_hang IN ('CONFIRMED', 'PROCESSING')
            ");

            $stmtCancelOrder->execute([
                ':order_id' => $orderId
            ]);

            if ($stmtCancelOrder->rowCount() !== 1) {
                throw new Exception('Không thể cập nhật trạng thái đơn hàng.');
            }

            // Chi huy giao dich chua thanh toan thanh cong
            $stmtPayment = $pdo->prepare("
                UPDATE thanh_toan
                SET
                    trang_thai = 'CANCELLED',
                    ghi_chu = CASE
                        WHEN ghi_chu IS NULL OR ghi_chu = ''
                            THEN 'Giao dịch bị hủy do yêu cầu hủy đơn hàng được chấp nhận.'
                        ELSE CONCAT(
                            ghi_chu,
                            '\n',
                            'Giao dịch bị hủy do yêu cầu hủy đơn hàng được chấp nhận.'
                        )
                    END
                WHERE ma_don_hang = :order_id
                  AND trang_thai = 'PENDING'
            ");

            $stmtPayment->execute([
                ':order_id' => $orderId
            ]);

            // Ghi lich su trang thai
            $historyReason = 'Duyệt yêu cầu hủy của khách hàng. Lý do khách hàng: '
                . $cancelRequest['ly_do_huy'];

            $stmtHistory = $pdo->prepare("
                INSERT INTO lich_su_trang_thai_don_hang (
                    ma_don_hang,
                    ma_nguoi_thuc_hien,
                    trang_thai_cu,
                    trang_thai_moi,
                    ly_do_thay_doi,
                    ngay_thay_doi
                ) VALUES (
                    :order_id,
                    :user_id,
                    :old_status,
                    'CANCELLED',
                    :reason,
                    NOW()
                )
            ");

            $stmtHistory->execute([
                ':order_id' => $orderId,
                ':user_id' => $userId,
                ':old_status' => $oldStatus,
                ':reason' => $historyReason
            ]);

            $pdo->commit();

            order_update_redirect(
                $orderId,
                'success',
                'Đã duyệt yêu cầu hủy và hủy đơn hàng thành công.'
            );
        }

        // Tu choi yeu cau huy
        if ($action === 'reject_cancel') {

            $stmtReject = $pdo->prepare("
                UPDATE yeu_cau_huy_don_hang
                SET
                    trang_thai = 'REJECTED',
                    ma_nguoi_xu_ly = :user_id,
                    ly_do_tu_choi = :reject_reason,
                    ngay_xu_ly = NOW()
                WHERE ma_yeu_cau_huy = :request_id
                  AND trang_thai = 'PENDING'
            ");

            $stmtReject->execute([
                ':user_id' => $userId,
                ':reject_reason' => $rejectReason,
                ':request_id' => $requestId
            ]);

            if ($stmtReject->rowCount() !== 1) {
                throw new Exception('Yêu cầu hủy đã được xử lý bởi người khác.');
            }

            // Khong thay doi trang thai don hang khi tu choi
            $pdo->commit();

            order_update_redirect(
                $orderId,
                'success',
                'Đã từ chối yêu cầu hủy đơn hàng.'
            );
        }
    }

    // =================================================
    // 7B. CAC THAO TAC TRANG THAI DON HANG
    // =================================================

    $selectedAction = $actions[$action];
    $newStatus = $selectedAction['to'];

    if (!in_array($oldStatus, $selectedAction['from'], true)) {
        throw new Exception(
            'Không thể thực hiện thao tác này với trạng thái đơn hàng hiện tại.'
        );
    }

    // Khong cho huy truc tiep neu dang co yeu cau huy cho xu ly
    if ($action === 'cancel') {

        $stmtPendingRequest = $pdo->prepare("
            SELECT ma_yeu_cau_huy
            FROM yeu_cau_huy_don_hang
            WHERE ma_don_hang = :order_id
              AND trang_thai = 'PENDING'
            LIMIT 1
            FOR UPDATE
        ");

        $stmtPendingRequest->execute([
            ':order_id' => $orderId
        ]);

        if ($stmtPendingRequest->fetch(PDO::FETCH_ASSOC)) {
            throw new Exception(
                'Đơn hàng đang có yêu cầu hủy chờ xử lý. Vui lòng duyệt hoặc từ chối yêu cầu đó.'
            );
        }
    }

    // Đồng bộ kho trong cùng transaction; giữ nguyên xử lý thanh toán.
    if ($action === 'confirm') inv_order_reserve($pdo, (int)$orderId, (int)$userId);
    if ($action === 'cancel') inv_order_cancel($pdo, (int)$orderId, (int)$userId, $oldStatus);
    if ($action === 'ship') inv_order_require_exported($pdo, (int)$orderId);

    // Cap nhat trang thai don hang
    $stmtUpdate = $pdo->prepare("
        UPDATE don_hang
        SET
            trang_thai_don_hang = :new_status,
            ngay_cap_nhat = NOW()
        WHERE ma_don_hang = :order_id
    ");

    $stmtUpdate->execute([
        ':new_status' => $newStatus,
        ':order_id' => $orderId
    ]);

    // Ghi lich su trang thai
    $stmtHistory = $pdo->prepare("
        INSERT INTO lich_su_trang_thai_don_hang (
            ma_don_hang,
            ma_nguoi_thuc_hien,
            trang_thai_cu,
            trang_thai_moi,
            ly_do_thay_doi,
            ngay_thay_doi
        ) VALUES (
            :order_id,
            :user_id,
            :old_status,
            :new_status,
            :reason,
            NOW()
        )
    ");

    $stmtHistory->execute([
        ':order_id' => $orderId,
        ':user_id' => $userId,
        ':old_status' => $oldStatus,
        ':new_status' => $newStatus,
        ':reason' => $reason !== ''
            ? $reason
            : $selectedAction['message']
    ]);

    // =================================================
    // 7C. TU DONG XAC NHAN THANH TOAN COD KHI HOAN THANH
    // =================================================

    if ($action === 'complete') {

        // Chi xu ly giao dich COD dang PENDING
        // Ghi nhan thanh toan tai thoi diem hoan thanh don
        $stmtCompleteCOD = $pdo->prepare("
            UPDATE thanh_toan
            SET
                trang_thai = 'SUCCESS',
                ngay_thanh_toan = COALESCE(ngay_thanh_toan, NOW()),
                ghi_chu = CASE
                    WHEN ghi_chu IS NULL OR ghi_chu = ''
                        THEN 'Đã xác nhận thanh toán COD khi hoàn thành đơn hàng.'
                    ELSE CONCAT(
                        ghi_chu,
                        '\n',
                        'Đã xác nhận thanh toán COD khi hoàn thành đơn hàng.'
                    )
                END
            WHERE ma_don_hang = :order_id
              AND phuong_thuc = 'COD'
              AND trang_thai = 'PENDING'
        ");

        $stmtCompleteCOD->execute([
            ':order_id' => $orderId
        ]);

        // Kiem tra giao dich COD da thanh toan thanh cong hay chua
        // Bao gom ca truong hop giao dich SUCCESS tu truoc
        $stmtCheckCOD = $pdo->prepare("
            SELECT COUNT(*)
            FROM thanh_toan
            WHERE ma_don_hang = :order_id
              AND phuong_thuc = 'COD'
              AND trang_thai = 'SUCCESS'
        ");

        $stmtCheckCOD->execute([
            ':order_id' => $orderId
        ]);

        $codPaidCount = (int)$stmtCheckCOD->fetchColumn();

        // Neu COD da thanh toan thanh cong, cap nhat don hang PAID
        if ($codPaidCount > 0) {

            $stmtUpdatePaymentStatus = $pdo->prepare("
                UPDATE don_hang
                SET
                    trang_thai_thanh_toan = 'PAID',
                    ngay_cap_nhat = NOW()
                WHERE ma_don_hang = :order_id
            ");

            $stmtUpdatePaymentStatus->execute([
                ':order_id' => $orderId
            ]);
        }
    }

    // =================================================
    // 7D. COMMIT
    // =================================================

    $pdo->commit();

    order_update_redirect(
        $orderId,
        'success',
        $selectedAction['message']
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('HPComputer order update error: ' . $e->getMessage());

    order_update_redirect(
        $orderId,
        'danger',
        $e instanceof PDOException
            ? 'Có lỗi cơ sở dữ liệu. Vui lòng thử lại.'
            : $e->getMessage()
    );
}
