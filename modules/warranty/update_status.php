<?php
// =====================================================
// HP COMPUTER
// FILE: modules/warranty/update_status.php
// CHUC NANG: CAP NHAT TRANG THAI PHIEU BAO HANH
// =====================================================

// =====================================================
// 1. KIEM TRA DANG NHAP VA QUYEN
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('warranty.update');

// =====================================================
// 2. CHI CHO PHEP POST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/warranty.php');
    exit;
}

// =====================================================
// 3. LAY DU LIEU
// =====================================================

$maPhieu = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$trangThaiMoi = trim($_POST['trang_thai'] ?? '');
$noiDungXuLy = trim($_POST['noi_dung_xu_ly'] ?? '');
$ghiChu = trim($_POST['ghi_chu'] ?? '');
$csrfToken = $_POST['csrf_token'] ?? '';

$nguoiThucHien = (int)($_SESSION['ma_nguoi_dung'] ?? 0);

// =====================================================
// 4. HAM THONG BAO VA QUAY LAI
// =====================================================

function warranty_update_redirect($maPhieu, $message, $type = 'danger')
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $_SESSION['warranty_message'] = [
        'type' => $type,
        'message' => $message
    ];

    if ($maPhieu > 0) {
        header(
            'Location: ' . BASE_URL .
            '/warranty_detail.php?id=' . $maPhieu
        );
    } else {
        header('Location: ' . BASE_URL . '/warranty.php');
    }

    exit;
}

// =====================================================
// 5. KIEM TRA DU LIEU VA CSRF
// =====================================================

if (!$maPhieu || $maPhieu <= 0) {
    warranty_update_redirect(0, 'Mã phiếu bảo hành không hợp lệ.');
}

if ($nguoiThucHien <= 0) {
    warranty_update_redirect($maPhieu, 'Không xác định được người thực hiện.');
}

if (
    empty($_SESSION['csrf_token']) ||
    !is_string($csrfToken) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {
    warranty_update_redirect($maPhieu, 'Phiên làm việc không hợp lệ. Vui lòng thử lại.');
}

$noiDungXuLy = $noiDungXuLy !== '' ? $noiDungXuLy : null;
$ghiChu = $ghiChu !== '' ? $ghiChu : null;

// Giới hạn dữ liệu đầu vào
if (
    ($noiDungXuLy !== null && mb_strlen($noiDungXuLy) > 5000) ||
    ($ghiChu !== null && mb_strlen($ghiChu) > 5000)
) {
    warranty_update_redirect($maPhieu, 'Nội dung xử lý hoặc ghi chú không được vượt quá 5000 ký tự.');
}

// =====================================================
// 6. DINH NGHIA LUONG CHUYEN TRANG THAI
// =====================================================

$luongTrangThai = [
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

// =====================================================
// 7. KIEM TRA TRANG THAI DUOC LUA CHON
// =====================================================

$tatCaTrangThai = [
    'RECEIVED',
    'CHECKING',
    'REPAIRING',
    'WAITING_PARTS',
    'COMPLETED',
    'REJECTED',
    'RETURNED'
];

if (!in_array($trangThaiMoi, $tatCaTrangThai, true)) {
    warranty_update_redirect($maPhieu, 'Trạng thái bảo hành không hợp lệ.');
}

try {

    // =================================================
    // 8. BAT DAU TRANSACTION
    // =================================================

    $pdo->beginTransaction();

    // =================================================
    // 9. KHOA PHIEU BAO HANH
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            ma_phieu_bao_hanh,
            trang_thai,
            ma_nguoi_tiep_nhan,
            ket_qua_xu_ly,
            ghi_chu
        FROM phieu_bao_hanh
        WHERE ma_phieu_bao_hanh = :ma_phieu
        FOR UPDATE
    ");

    $stmt->execute([
        ':ma_phieu' => $maPhieu
    ]);

    $phieu = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$phieu) {
        $pdo->rollBack();
        warranty_update_redirect($maPhieu, 'Không tìm thấy phiếu bảo hành.');
    }

    $trangThaiCu = $phieu['trang_thai'];

    // =================================================
    // 10. KIEM TRA LUONG CHUYEN TRANG THAI
    // =================================================

    $trangThaiHopLe = $luongTrangThai[$trangThaiCu] ?? [];

    if (!in_array($trangThaiMoi, $trangThaiHopLe, true)) {
        $pdo->rollBack();

        warranty_update_redirect(
            $maPhieu,
            'Không thể chuyển từ trạng thái hiện tại sang trạng thái đã chọn.'
        );
    }

    // =================================================
    // 11. KIEM TRA NOI DUNG BAT BUOC
    // =================================================

    if ($trangThaiMoi === 'REJECTED') {

        if (
            $noiDungXuLy === null ||
            mb_strlen($noiDungXuLy) < 10
        ) {
            $pdo->rollBack();

            warranty_update_redirect(
                $maPhieu,
                'Khi từ chối bảo hành, bạn phải nhập lý do cụ thể (ít nhất 10 ký tự).'
            );
        }
    }

    if ($trangThaiMoi === 'COMPLETED') {

        if (
            $noiDungXuLy === null ||
            mb_strlen($noiDungXuLy) < 10
        ) {
            $pdo->rollBack();

            warranty_update_redirect(
                $maPhieu,
                'Khi hoàn tất xử lý, bạn phải nhập kết quả xử lý (ít nhất 10 ký tự).'
            );
        }
    }

    // =================================================
    // 12. CAP NHAT PHIEU BAO HANH
    // =================================================

    $ketQuaMoi = $noiDungXuLy ?? $phieu['ket_qua_xu_ly'];
    $ghiChuMoi = $ghiChu ?? $phieu['ghi_chu'];

    $stmt = $pdo->prepare("
        UPDATE phieu_bao_hanh
        SET
            trang_thai = :trang_thai,
            ket_qua_xu_ly = :ket_qua,
            ghi_chu = :ghi_chu,
            ma_nguoi_tiep_nhan = COALESCE(
                ma_nguoi_tiep_nhan,
                :nguoi_tiep_nhan
            ),
            ngay_cap_nhat = CURRENT_TIMESTAMP
        WHERE ma_phieu_bao_hanh = :ma_phieu
    ");

    $stmt->execute([
        ':trang_thai' => $trangThaiMoi,
        ':ket_qua' => $ketQuaMoi,
        ':ghi_chu' => $ghiChuMoi,
        ':nguoi_tiep_nhan' => $nguoiThucHien,
        ':ma_phieu' => $maPhieu
    ]);

    // =================================================
    // 13. GHI LICH SU BAO HANH
    // =================================================

    $stmt = $pdo->prepare("
        INSERT INTO lich_su_bao_hanh (
            ma_phieu_bao_hanh,
            ma_nguoi_thuc_hien,
            trang_thai_cu,
            trang_thai_moi,
            noi_dung_xu_ly,
            ghi_chu,
            ngay_thuc_hien
        ) VALUES (
            :ma_phieu,
            :nguoi_thuc_hien,
            :trang_thai_cu,
            :trang_thai_moi,
            :noi_dung,
            :ghi_chu,
            CURRENT_TIMESTAMP
        )
    ");

    $stmt->execute([
        ':ma_phieu' => $maPhieu,
        ':nguoi_thuc_hien' => $nguoiThucHien,
        ':trang_thai_cu' => $trangThaiCu,
        ':trang_thai_moi' => $trangThaiMoi,
        ':noi_dung' => $noiDungXuLy,
        ':ghi_chu' => $ghiChu
    ]);

    // =================================================
    // 14. HOAN TAT TRANSACTION
    // =================================================

    $pdo->commit();

    warranty_update_redirect(
        $maPhieu,
        'Cập nhật trạng thái phiếu bảo hành thành công.',
        'success'
    );

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Warranty update error: ' . $e->getMessage()
    );

    warranty_update_redirect(
        $maPhieu,
        'Có lỗi xảy ra khi cập nhật phiếu bảo hành. Vui lòng thử lại.'
    );

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Warranty update error: ' . $e->getMessage()
    );

    warranty_update_redirect(
        $maPhieu,
        'Đã xảy ra lỗi hệ thống khi xử lý bảo hành.'
    );
}
