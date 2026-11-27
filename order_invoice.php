<?php
// =====================================================
// HP COMPUTER
// FILE: order_invoice.php
// CHUC NANG: IN HOA DON DON HANG (KHU VUC QUAN TRI)
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('orders.view');

$orderId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$orderId || $orderId <= 0) {
    http_response_code(400);
    exit('Mã đơn hàng không hợp lệ.');
}

// =====================================================
// 1. LAY THONG TIN DON HANG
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
    ':order_id' => $orderId,
]);

$invoiceOrder = $stmtOrder->fetch(PDO::FETCH_ASSOC);

if (!$invoiceOrder) {
    http_response_code(404);
    exit('Không tìm thấy đơn hàng.');
}

// =====================================================
// 2. LAY CHI TIET SAN PHAM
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
// 3. LAY THONG TIN THANH TOAN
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
// 4. HIEN THI MAU HOA DON
// =====================================================

$baseUrl = rtrim(BASE_URL, '/');
$invoiceBackUrl = $baseUrl . '/order_detail.php?id=' . (int)$orderId;
$invoicePrinterName = $_SESSION['ho_ten'] ?? '';
$invoiceIsAdmin = true;
$invoiceSize = $_GET['size'] ?? 'a4';
$invoiceAutoPrint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';

define('INVOICE_RENDER_ALLOWED', true);
require __DIR__ . '/includes/invoice_template.php';
