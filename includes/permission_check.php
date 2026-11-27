<?php
// =====================================================
// HP COMPUTER
// FILE: includes/permission_check.php
// CHUC NANG: KIEM TRA QUYEN TRUY CAP
// =====================================================

// Khởi tạo Session nếu chưa có
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Kết nối CSDL
require_once __DIR__ . '/../config/database.php';

/**
 * Lấy vai trò hiện tại của tài khoản từ CSDL.
 *
 * Không sử dụng trực tiếp mã vai trò trong Session
 * vì Admin có thể thay đổi vai trò của tài khoản.
 *
 * Chỉ tài khoản đang ở trạng thái ACTIVE mới được cấp quyền.
 */
function lay_vai_tro_hien_tai()
{
    global $pdo;

    if (empty($_SESSION['ma_nguoi_dung'])) {
        return 0;
    }

    $maNguoiDung = (int) $_SESSION['ma_nguoi_dung'];

    if ($maNguoiDung <= 0) {
        return 0;
    }

    // Cache thông tin tài khoản trong phạm vi request hiện tại
    static $cacheTaiKhoan = [];

    if (array_key_exists($maNguoiDung, $cacheTaiKhoan)) {
        $thongTin = $cacheTaiKhoan[$maNguoiDung];

        if ($thongTin === false) {
            return 0;
        }

        return (int) $thongTin;
    }

    try {
        $sql = "
            SELECT ma_vai_tro, trang_thai
            FROM nguoi_dung
            WHERE ma_nguoi_dung = :ma_nguoi_dung
            LIMIT 1
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':ma_nguoi_dung' => $maNguoiDung
        ]);

        $taiKhoan = $stmt->fetch(PDO::FETCH_ASSOC);

        // Tài khoản không tồn tại
        if (!$taiKhoan) {
            $cacheTaiKhoan[$maNguoiDung] = false;
            return 0;
        }

        // Tài khoản không hoạt động hoặc đã bị khóa
        if (strtoupper((string) $taiKhoan['trang_thai']) !== 'ACTIVE') {
            $cacheTaiKhoan[$maNguoiDung] = false;
            return 0;
        }

        $maVaiTro = (int) $taiKhoan['ma_vai_tro'];

        if ($maVaiTro <= 0) {
            $cacheTaiKhoan[$maNguoiDung] = false;
            return 0;
        }

        // Đồng bộ vai trò mới nhất vào Session
        $_SESSION['ma_vai_tro'] = $maVaiTro;

        $cacheTaiKhoan[$maNguoiDung] = $maVaiTro;

        return $maVaiTro;

    } catch (Throwable $e) {
        // Nếu xảy ra lỗi CSDL thì mặc định không cấp quyền
        error_log(
            '[HPComputer Permission] Loi lay vai tro: '
            . $e->getMessage()
        );

        $cacheTaiKhoan[$maNguoiDung] = false;

        return 0;
    }
}

/**
 * Kiểm tra tài khoản có quyền thực hiện chức năng hay không.
 *
 * @param string $maChucNang Mã chức năng cần kiểm tra
 * @return bool
 */
function co_quyen($maChucNang)
{
    global $pdo;

    // Lấy vai trò mới nhất của tài khoản
    $maVaiTro = lay_vai_tro_hien_tai();

    if ($maVaiTro <= 0) {
        return false;
    }

    // Cache danh sách quyền theo vai trò trong request hiện tại
    static $danhSachQuyen = [];

    if (!array_key_exists($maVaiTro, $danhSachQuyen)) {
        try {
            $sql = "
                SELECT q.ma_chuc_nang
                FROM quyen q
                INNER JOIN vai_tro_quyen vq
                    ON q.ma_quyen = vq.ma_quyen
                WHERE vq.ma_vai_tro = :ma_vai_tro
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':ma_vai_tro' => $maVaiTro
            ]);

            $danhSachQuyen[$maVaiTro] = $stmt->fetchAll(
                PDO::FETCH_COLUMN
            );

        } catch (Throwable $e) {
            // Nếu lỗi truy vấn quyền thì mặc định không cấp quyền
            error_log(
                '[HPComputer Permission] Loi lay danh sach quyen: '
                . $e->getMessage()
            );

            $danhSachQuyen[$maVaiTro] = false;
        }
    }

    // Không có danh sách quyền hợp lệ
    if ($danhSachQuyen[$maVaiTro] === false) {
        return false;
    }

    return in_array(
        $maChucNang,
        $danhSachQuyen[$maVaiTro],
        true
    );
}

/**
 * Yêu cầu người dùng phải có quyền truy cập.
 *
 * Nếu không có quyền thì trả về HTTP 403.
 *
 * @param string $maChucNang
 */
function yeu_cau_quyen($maChucNang)
{
    if (!co_quyen($maChucNang)) {
        http_response_code(403);

        exit('Bạn không có quyền truy cập chức năng này.');
    }
}
