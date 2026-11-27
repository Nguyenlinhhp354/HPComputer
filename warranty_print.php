<?php
// =====================================================
// HP COMPUTER
// FILE: warranty_print.php
// CHUC NANG: IN PHIEU TIEP NHAN / PHIEU XUAT BAO HANH
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('warranty.view');

$warrantyId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$warrantyId || $warrantyId <= 0) {
    http_response_code(400);
    exit('Mã phiếu bảo hành không hợp lệ.');
}

// =====================================================
// 1. LAY THONG TIN PHIEU BAO HANH
// =====================================================

$stmtWarranty = $pdo->prepare("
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
    WHERE pbh.ma_phieu_bao_hanh = :id
    LIMIT 1
");
$stmtWarranty->execute([':id' => $warrantyId]);
$warrantyRecord = $stmtWarranty->fetch(PDO::FETCH_ASSOC);

if (!$warrantyRecord) {
    http_response_code(404);
    exit('Không tìm thấy phiếu bảo hành.');
}

// =====================================================
// 2. LAY LICH SU XU LY BAO HANH
// =====================================================

$stmtHistory = $pdo->prepare("
    SELECT
        ls.*,
        nd.ho_ten AS ten_nguoi_thuc_hien
    FROM lich_su_bao_hanh ls
    LEFT JOIN nguoi_dung nd
        ON nd.ma_nguoi_dung = ls.ma_nguoi_thuc_hien
    WHERE ls.ma_phieu_bao_hanh = :id
    ORDER BY ls.ngay_thuc_hien ASC, ls.ma_lich_su_bao_hanh ASC
");
$stmtHistory->execute([':id' => $warrantyId]);
$warrantyHistories = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 3. XAC DINH LOAI PHIEU (TIEP NHAN / XUAT BH)
// =====================================================

$requestedType = strtolower(trim((string)($_GET['type'] ?? 'receive')));
$warrantySlipType = ($requestedType === 'release') ? 'release' : 'receive';

// Chi cho in phieu xuat BH khi phieu da hoan tat / tu choi / da tra khach
if (
    $warrantySlipType === 'release' &&
    !in_array($warrantyRecord['trang_thai'], ['COMPLETED', 'REJECTED', 'RETURNED'], true)
) {
    http_response_code(400);
    exit('Chỉ có thể lập/in Phiếu xuất bảo hành khi phiếu đã xử lý xong, từ chối bảo hành hoặc đã trả khách.');
}

$baseUrl = rtrim(BASE_URL, '/');
$warrantyBackUrl = $baseUrl . '/warranty_detail.php?id=' . (int)$warrantyId;
$warrantyPrinterName = $_SESSION['ho_ten'] ?? '';
$warrantySlipSize = $_GET['size'] ?? 'a4';
$warrantySlipAutoPrint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';

define('WARRANTY_SLIP_RENDER_ALLOWED', true);
require __DIR__ . '/includes/warranty_slip_template.php';
