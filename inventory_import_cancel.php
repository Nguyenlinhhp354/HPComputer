<?php
// =====================================================
// HP COMPUTER
// FILE: inventory_import_cancel.php
// CHUC NANG: HUY PHIEU NHAP KHO
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('inventory.import');

// =====================================================
// 1. HAM THONG BAO
// =====================================================

function import_cancel_redirect($importId, $type, $message)
{
    $_SESSION['inventory_import_cancel_message'] = [
        'type' => $type,
        'text' => $message
    ];

    if ($importId > 0) {
        header(
            'Location: ' .
            BASE_URL .
            '/inventory_import_detail.php?id=' .
            $importId
        );
    } else {
        header('Location: ' . BASE_URL . '/inventory_imports.php');
    }

    exit;
}

// =====================================================
// 2. KIEM TRA REQUEST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/inventory_imports.php');
    exit;
}

$importId = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT
);

$reason = trim($_POST['ly_do_huy'] ?? '');

$csrfToken = $_POST['csrf_token'] ?? '';

$sessionToken = $_SESSION['inventory_import_cancel_csrf'] ?? '';

// =====================================================
// 3. KIEM TRA DU LIEU
// =====================================================

if (!$importId || $importId <= 0) {
    import_cancel_redirect(
        0,
        'danger',
        'Mã phiếu nhập không hợp lệ.'
    );
}

if (
    empty($csrfToken) ||
    empty($sessionToken) ||
    !hash_equals($sessionToken, $csrfToken)
) {
    import_cancel_redirect(
        $importId,
        'danger',
        'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.'
    );
}

if ($reason === '') {
    import_cancel_redirect(
        $importId,
        'danger',
        'Vui lòng nhập lý do hủy phiếu nhập.'
    );
}

if (mb_strlen($reason, 'UTF-8') > 2000) {
    import_cancel_redirect(
        $importId,
        'danger',
        'Lý do hủy không được vượt quá 2000 ký tự.'
    );
}

$userId = (int)($_SESSION['ma_nguoi_dung'] ?? 0);

if ($userId <= 0) {
    import_cancel_redirect(
        $importId,
        'danger',
        'Không xác định được tài khoản thực hiện.'
    );
}

// =====================================================
// 4. XU LY HUY PHIEU
// =====================================================

try {
    $pdo->beginTransaction();

    // Khóa phiếu để tránh thao tác đồng thời
    $stmtImport = $pdo->prepare("
        SELECT
            ma_phieu_nhap,
            ma_so_phieu,
            trang_thai,
            ghi_chu
        FROM phieu_nhap
        WHERE ma_phieu_nhap = :id
        LIMIT 1
        FOR UPDATE
    ");

    $stmtImport->execute([
        ':id' => $importId
    ]);

    $import = $stmtImport->fetch(PDO::FETCH_ASSOC);

    if (!$import) {
        throw new Exception('Không tìm thấy phiếu nhập kho.');
    }

    // Chỉ hủy phiếu DRAFT hoặc PENDING
    if (!in_array($import['trang_thai'], ['DRAFT', 'PENDING'], true)) {
        throw new Exception(
            'Không thể hủy phiếu có trạng thái ' .
            $import['trang_thai'] .
            '.'
        );
    }

    // Lấy tên người thực hiện
    $stmtUser = $pdo->prepare("
        SELECT ho_ten
        FROM nguoi_dung
        WHERE ma_nguoi_dung = :user_id
        LIMIT 1
    ");

    $stmtUser->execute([
        ':user_id' => $userId
    ]);

    $userName = $stmtUser->fetchColumn();

    if (!$userName) {
        throw new Exception('Không tìm thấy thông tin người thực hiện.');
    }

    // Lưu lý do hủy, giữ lại ghi chú cũ
    $cancelNote =
        '[HỦY PHIẾU - ' . date('d/m/Y H:i:s') . '] ' .
        'Người thực hiện: ' . $userName .
        ' | Lý do: ' . $reason;

    $oldNote = trim((string)($import['ghi_chu'] ?? ''));

    $newNote = $oldNote !== ''
        ? $oldNote . "\n\n" . $cancelNote
        : $cancelNote;

    // Cập nhật trạng thái phiếu
    $stmtUpdate = $pdo->prepare("
        UPDATE phieu_nhap
        SET
            trang_thai = 'CANCELLED',
            ghi_chu = :ghi_chu,
            ngay_cap_nhat = CURRENT_TIMESTAMP
        WHERE ma_phieu_nhap = :id
          AND trang_thai IN ('DRAFT', 'PENDING')
    ");

    $stmtUpdate->execute([
        ':ghi_chu' => $newNote,
        ':id' => $importId
    ]);

    if ($stmtUpdate->rowCount() !== 1) {
        throw new Exception('Không thể cập nhật trạng thái phiếu nhập.');
    }

    $pdo->commit();

    unset($_SESSION['inventory_import_cancel_csrf']);

    import_cancel_redirect(
        $importId,
        'success',
        'Hủy phiếu nhập ' . $import['ma_so_phieu'] . ' thành công.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    import_cancel_redirect(
        $importId,
        'danger',
        'Hủy phiếu nhập thất bại: ' . $e->getMessage()
    );
}
