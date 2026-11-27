<?php
// =====================================================
// HP COMPUTER
// FILE: modules/customers/order_invoice.php
// CHUC NANG: IN HOA DON DON HANG (KHU VUC KHACH HANG)
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

// =====================================================
// 1. KIEM TRA DANG NHAP KHACH HANG
// =====================================================

if (
    empty($_SESSION['ma_nguoi_dung']) ||
    (int)($_SESSION['ma_vai_tro'] ?? 0) !== 6
) {
    header('Location: ' . rtrim(BASE_URL, '/') . '/login.php');
    exit;
}

$userId = (int)$_SESSION['ma_nguoi_dung'];

$userStmt = $pdo->prepare("
    SELECT ma_nguoi_dung
    FROM nguoi_dung
    WHERE ma_nguoi_dung = :user_id
      AND ma_vai_tro = 6
      AND trang_thai = 'ACTIVE'
    LIMIT 1
");
$userStmt->execute([':user_id' => $userId]);

if (!$userStmt->fetchColumn()) {
    unset(
        $_SESSION['ma_nguoi_dung'],
        $_SESSION['ma_vai_tro'],
        $_SESSION['ten_dang_nhap'],
        $_SESSION['ho_ten'],
        $_SESSION['email'],
        $_SESSION['ten_vai_tro']
    );

    header('Location: ' . rtrim(BASE_URL, '/') . '/login.php?error=account');
    exit;
}

// =====================================================
// 2. LAY MA KHACH HANG VA MA DON HANG
// =====================================================

$customerStmt = $pdo->prepare("
    SELECT ma_khach_hang
    FROM khach_hang
    WHERE ma_nguoi_dung = :user_id
    LIMIT 1
");
$customerStmt->execute([':user_id' => $userId]);
$customerId = (int)$customerStmt->fetchColumn();

$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($customerId <= 0 || !$orderId || $orderId <= 0) {
    http_response_code(404);
    exit('Không tìm thấy đơn hàng.');
}

// =====================================================
// 3. LAY THONG TIN DON HANG (CHI DON CUA KHACH HANG NAY)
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
      AND dh.ma_khach_hang = :customer_id
    LIMIT 1
";

$stmtOrder = $pdo->prepare($sqlOrder);
$stmtOrder->execute([
    ':order_id' => $orderId,
    ':customer_id' => $customerId,
]);

$invoiceOrder = $stmtOrder->fetch(PDO::FETCH_ASSOC);

if (!$invoiceOrder) {
    http_response_code(404);
    exit('Đơn hàng không tồn tại hoặc không thuộc tài khoản của bạn.');
}

// =====================================================
// 4. LAY CHI TIET SAN PHAM
// =====================================================

$sqlItems = "
    SELECT
        ct.ma_chi_tiet_don_hang,
        ct.ma_san_pham,
        ct.ten_san_pham,
        ct.so_luong,
        ct.don_gia,
        ct.tien_giam_gia,
        ct.thanh_tien,
        ct.thoi_han_bao_hanh,
        sp.ma_sku
    FROM chi_tiet_don_hang ct
    LEFT JOIN san_pham sp
        ON sp.ma_san_pham = ct.ma_san_pham
    WHERE ct.ma_don_hang = :order_id
    ORDER BY ct.ma_chi_tiet_don_hang ASC
";

$stmtItems = $pdo->prepare($sqlItems);
$stmtItems->execute([
    ':order_id' => $orderId,
]);

$invoiceItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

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
    ':order_id' => $orderId,
]);

$invoicePayments = $stmtPayments->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 6. HIEN THI MAU HOA DON
// =====================================================

$baseUrl = rtrim(BASE_URL, '/');
$invoiceBackUrl = $baseUrl . '/modules/customers/order_detail.php?id=' . (int)$orderId;
$invoicePrinterName = '';
$invoiceIsAdmin = false;
$invoiceSize = $_GET['size'] ?? 'a4';
$invoiceAutoPrint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';

define('INVOICE_RENDER_ALLOWED', true);
require __DIR__ . '/../../includes/invoice_template.php';
