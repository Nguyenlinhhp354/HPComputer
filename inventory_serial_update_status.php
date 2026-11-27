<?php
// =====================================================
// HP COMPUTER
// FILE: inventory_serial_update_status.php
// CHUC NANG: XU LY CAP NHAT TRANG THAI SERIAL
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

// Chỉ người có quyền điều chỉnh kho mới được cập nhật serial.
yeu_cau_quyen('inventory.adjust');

// Chỉ chấp nhận POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/inventory_serials.php');
    exit;
}

// =====================================================
// 1. HAM CHUYEN HUONG
// =====================================================

function serial_update_redirect($serialId, $result)
{
    $url = rtrim(BASE_URL, '/') . '/inventory_serial_detail.php';

    if ($serialId > 0) {
        $url .= '?id=' . $serialId . '&result=' . urlencode($result);
    } else {
        $url = rtrim(BASE_URL, '/') . '/inventory_serials.php';
    }

    header('Location: ' . $url);
    exit;
}

// =====================================================
// 2. KIEM TRA DU LIEU
// =====================================================

$serialId = filter_input(
    INPUT_POST,
    'ma_serial',
    FILTER_VALIDATE_INT
);

$newStatus = is_string($_POST['trang_thai_moi'] ?? null) ? trim($_POST['trang_thai_moi']) : '';
$reason = is_string($_POST['ly_do_thay_doi'] ?? null) ? trim($_POST['ly_do_thay_doi']) : '';

$userId = (int)($_SESSION['ma_nguoi_dung'] ?? 0);

if (!$serialId || $serialId <= 0 || $userId <= 0) {
    serial_update_redirect((int)$serialId, 'invalid');
}

// =====================================================
// 3. KIEM TRA CSRF
// =====================================================

$submittedToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['serial_status_csrf'] ?? '';

if (
    $sessionToken === ''
    || !is_string($submittedToken)
    || $submittedToken === ''
    || !hash_equals($sessionToken, $submittedToken)
) {
    serial_update_redirect($serialId, 'csrf');
}

// =====================================================
// 4. KIEM TRA TRANG THAI VA LY DO
// =====================================================

$allowedTransitions = [
    'SOLD' => ['WARRANTY'],
    'WARRANTY' => ['SOLD'],
];

$allStatuses = [
    'IN_STOCK',
    'RESERVED',
    'SOLD',
    'WARRANTY',
    'RETURNED',
    'DAMAGED',
];

if (
    !in_array($newStatus, $allStatuses, true)
    || $reason === ''
    || mb_strlen($reason, 'UTF-8') > 2000
) {
    serial_update_redirect($serialId, 'invalid');
}

// =====================================================
// 5. CAP NHAT TRONG TRANSACTION
// =====================================================

try {
    $pdo->beginTransaction();

    // Khóa serial để tránh hai người cập nhật đồng thời.
    $stmtSerial = $pdo->prepare("
        SELECT
            ma_serial,
            trang_thai,
            ma_don_hang
        FROM serial_san_pham
        WHERE ma_serial = :ma_serial
        LIMIT 1
        FOR UPDATE
    ");

    $stmtSerial->execute([
        ':ma_serial' => $serialId
    ]);

    $serial = $stmtSerial->fetch(PDO::FETCH_ASSOC);

    if (!$serial) {
        throw new RuntimeException('SERIAL_NOT_FOUND');
    }

    $oldStatus = $serial['trang_thai'];
    // Serial đang giữ cho đơn chỉ được giải phóng hoặc xuất qua nghiệp vụ đơn hàng.
    if ($oldStatus === 'RESERVED' && $serial['ma_don_hang'] !== null) {
        throw new RuntimeException('INVALID_TRANSITION');
    }

    // Kiểm tra luồng chuyển trạng thái.
    $nextStatuses = $allowedTransitions[$oldStatus] ?? [];

    if (!in_array($newStatus, $nextStatuses, true)) {
        throw new RuntimeException('INVALID_TRANSITION');
    }

    // Cập nhật trạng thái serial.
    $stmtUpdate = $pdo->prepare("
        UPDATE serial_san_pham
        SET trang_thai = :trang_thai
        WHERE ma_serial = :ma_serial
    ");

    $stmtUpdate->execute([
        ':trang_thai' => $newStatus,
        ':ma_serial' => $serialId
    ]);

    // Ghi lịch sử thay đổi.
    $stmtHistory = $pdo->prepare("
        INSERT INTO lich_su_serial (
            ma_serial,
            ma_nguoi_dung,
            trang_thai_cu,
            trang_thai_moi,
            ly_do_thay_doi
        ) VALUES (
            :ma_serial,
            :ma_nguoi_dung,
            :trang_thai_cu,
            :trang_thai_moi,
            :ly_do_thay_doi
        )
    ");

    $stmtHistory->execute([
        ':ma_serial' => $serialId,
        ':ma_nguoi_dung' => $userId,
        ':trang_thai_cu' => $oldStatus,
        ':trang_thai_moi' => $newStatus,
        ':ly_do_thay_doi' => $reason
    ]);

    $pdo->commit();

    // Đổi token sau khi cập nhật thành công.
    $_SESSION['serial_status_csrf'] = bin2hex(random_bytes(32));

    serial_update_redirect($serialId, 'success');

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e->getMessage() === 'INVALID_TRANSITION') {
        serial_update_redirect($serialId, 'transition');
    }

    serial_update_redirect($serialId, 'failed');

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'HPComputer serial status update error: ' . $e->getMessage()
    );

    serial_update_redirect($serialId, 'failed');
}
