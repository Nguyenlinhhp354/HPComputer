<?php
// =====================================================
// HP COMPUTER
// FILE: modules/suppliers/delete.php
// CHUC NANG: NGUNG HOAT DONG / KICH HOAT NHA CUNG CAP
// LUU Y: KHONG XOA DU LIEU NHA CUNG CAP
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('suppliers.delete');

$baseUrl = rtrim(BASE_URL, '/');

// Chỉ chấp nhận POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Phương thức không được phép.');
}

// =====================================================
// 1. KIEM TRA MA NHA CUNG CAP
// =====================================================

$maNhaCungCap = filter_var(
    $_POST['ma_nha_cung_cap'] ?? null,
    FILTER_VALIDATE_INT
);

if ($maNhaCungCap === false || $maNhaCungCap === null || $maNhaCungCap <= 0) {
    $_SESSION['supplier_error'] = 'Mã nhà cung cấp không hợp lệ.';
    header('Location: ' . $baseUrl . '/suppliers.php');
    exit;
}

// =====================================================
// 2. KIEM TRA CSRF
// =====================================================

$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($submittedToken) ||
    !isset($_SESSION['supplier_csrf_token']) ||
    !is_string($_SESSION['supplier_csrf_token']) ||
    !hash_equals($_SESSION['supplier_csrf_token'], $submittedToken)
) {
    $_SESSION['supplier_error'] =
        'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';

    header('Location: ' . $baseUrl . '/suppliers.php');
    exit;
}

// =====================================================
// 3. CAP NHAT TRANG THAI TRONG TRANSACTION
// =====================================================

try {

    $pdo->beginTransaction();

    // Khóa bản ghi để tránh hai yêu cầu cập nhật đồng thời
    $stmt = $pdo->prepare("
        SELECT
            ma_nha_cung_cap,
            ten_nha_cung_cap,
            trang_thai
        FROM nha_cung_cap
        WHERE ma_nha_cung_cap = :id
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([
        ':id' => $maNhaCungCap
    ]);

    $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$supplier) {
        throw new RuntimeException('Nhà cung cấp không tồn tại.');
    }

    if (!in_array($supplier['trang_thai'], ['ACTIVE', 'INACTIVE'], true)) {
        throw new RuntimeException('Trạng thái nhà cung cấp không hợp lệ.');
    }

    // Đảo trạng thái hiện tại
    $newStatus = $supplier['trang_thai'] === 'ACTIVE'
        ? 'INACTIVE'
        : 'ACTIVE';

    $stmtUpdate = $pdo->prepare("
        UPDATE nha_cung_cap
        SET trang_thai = :trang_thai
        WHERE ma_nha_cung_cap = :id
    ");

    $stmtUpdate->execute([
        ':trang_thai' => $newStatus,
        ':id' => $maNhaCungCap
    ]);

    $pdo->commit();

    if ($newStatus === 'INACTIVE') {
        $_SESSION['supplier_message'] =
            'Đã ngừng hoạt động nhà cung cấp "' .
            $supplier['ten_nha_cung_cap'] .
            '". Dữ liệu và lịch sử liên quan vẫn được giữ nguyên.';
    } else {
        $_SESSION['supplier_message'] =
            'Đã kích hoạt lại nhà cung cấp "' .
            $supplier['ten_nha_cung_cap'] .
            '".';
    }

    // Đổi token sau thao tác thành công
    $_SESSION['supplier_csrf_token'] = bin2hex(random_bytes(32));

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['supplier_error'] = $e->getMessage();

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[HPComputer Supplier Toggle] ' . $e->getMessage());

    $_SESSION['supplier_error'] =
        'Không thể cập nhật trạng thái nhà cung cấp. Vui lòng thử lại sau.';
}

header('Location: ' . $baseUrl . '/suppliers.php');
exit;
