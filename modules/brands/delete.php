<?php
// =====================================================
// HP COMPUTER
// FILE: modules/brands/delete.php
// CHUC NANG: NGUNG HOAT DONG / KICH HOAT THUONG HIEU
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('brands.delete');

$baseUrl = rtrim(BASE_URL, '/');

// Chi chap nhan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Phương thức yêu cầu không hợp lệ.');
}

// Kiem tra ma thuong hieu
$maThuongHieu = filter_var(
    $_POST['ma_thuong_hieu'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$maThuongHieu || $maThuongHieu <= 0) {
    $_SESSION['brand_error'] = 'Mã thương hiệu không hợp lệ.';
    header('Location: ' . $baseUrl . '/brands.php');
    exit;
}

// Kiem tra CSRF
$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    $_SESSION['brand_error'] = 'Phiên làm việc không hợp lệ. Vui lòng thử lại.';
    header('Location: ' . $baseUrl . '/brands.php');
    exit;
}

try {

    // Lay thong tin thuong hieu
    $stmt = $pdo->prepare("
        SELECT ma_thuong_hieu, ten_thuong_hieu, trang_thai
        FROM thuong_hieu
        WHERE ma_thuong_hieu = :id
        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $maThuongHieu
    ]);

    $brand = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$brand) {
        $_SESSION['brand_error'] = 'Không tìm thấy thương hiệu.';
        header('Location: ' . $baseUrl . '/brands.php');
        exit;
    }

    // Dao trang thai
    $newStatus = $brand['trang_thai'] === 'ACTIVE'
        ? 'INACTIVE'
        : 'ACTIVE';

    $stmtUpdate = $pdo->prepare("
        UPDATE thuong_hieu
        SET trang_thai = :trang_thai
        WHERE ma_thuong_hieu = :id
    ");

    $stmtUpdate->execute([
        ':trang_thai' => $newStatus,
        ':id' => $maThuongHieu
    ]);

    $tenThuongHieu = $brand['ten_thuong_hieu'];

    if ($newStatus === 'INACTIVE') {
        $_SESSION['brand_message'] =
            'Đã ngừng hoạt động thương hiệu "' . $tenThuongHieu . '".';
    } else {
        $_SESSION['brand_message'] =
            'Đã kích hoạt lại thương hiệu "' . $tenThuongHieu . '".';
    }

} catch (PDOException $e) {

    error_log('[HPComputer Brand Status] ' . $e->getMessage());

    $_SESSION['brand_error'] =
        'Không thể cập nhật trạng thái thương hiệu. Vui lòng thử lại.';
}

header('Location: ' . $baseUrl . '/brands.php');
exit;
