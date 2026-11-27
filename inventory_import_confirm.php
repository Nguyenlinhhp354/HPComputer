<?php
// =====================================================
// HP COMPUTER
// FILE: inventory_import_confirm.php
// CHUC NANG: XAC NHAN PHIEU NHAP, CAP NHAT TON KHO
//            VA LUU SERIAL SAN PHAM
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('inventory.import');

// =====================================================
// 1. CHI CHAP NHAN POST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/inventory_imports.php');
    exit;
}

// =====================================================
// 2. LAY DU LIEU
// =====================================================

$importId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

$csrfToken = $_POST['csrf_token'] ?? '';
$sessionToken = $_SESSION['inventory_import_confirm_csrf'] ?? '';

if (
    !is_string($csrfToken) ||
    !is_string($sessionToken) ||
    $csrfToken === '' ||
    $sessionToken === '' ||
    !hash_equals($sessionToken, $csrfToken)
) {
    $_SESSION['inventory_import_confirm_message'] = [
        'type' => 'danger',
        'text' => 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.'
    ];

    header(
        'Location: ' . BASE_URL .
        '/inventory_import_detail.php?id=' . (int)$importId
    );
    exit;
}

if (!$importId || $importId <= 0) {
    $_SESSION['inventory_import_confirm_message'] = [
        'type' => 'danger',
        'text' => 'Mã phiếu nhập không hợp lệ.'
    ];

    header('Location: ' . BASE_URL . '/inventory_imports.php');
    exit;
}

$userId = (int)($_SESSION['ma_nguoi_dung'] ?? 0);

if ($userId <= 0) {
    $_SESSION['inventory_import_confirm_message'] = [
        'type' => 'danger',
        'text' => 'Không xác định được tài khoản thực hiện.'
    ];

    header(
        'Location: ' . BASE_URL .
        '/inventory_import_detail.php?id=' . $importId
    );
    exit;
}

// =====================================================
// 3. HAM CHUAN HOA SERIAL
// =====================================================

if (!function_exists('inventory_confirm_normalize_serial')) {
    function inventory_confirm_normalize_serial($serial)
    {
        $serial = trim((string)$serial);

        if (function_exists('mb_strtolower')) {
            return mb_strtolower($serial, 'UTF-8');
        }

        return strtolower($serial);
    }
}

// =====================================================
// 4. XU LY XAC NHAN PHIEU
// =====================================================

try {
    $pdo->beginTransaction();

    // -------------------------------------------------
    // 4.1. KHOA PHIEU NHAP
    // -------------------------------------------------

    $stmtImport = $pdo->prepare("
        SELECT
            ma_phieu_nhap,
            ma_so_phieu,
            trang_thai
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

    if (!in_array($import['trang_thai'], ['DRAFT', 'PENDING'], true)) {
        throw new Exception(
            'Phiếu nhập không thể xác nhận vì trạng thái hiện tại là: ' .
            $import['trang_thai']
        );
    }

    // -------------------------------------------------
    // 4.2. LAY CHI TIET PHIEU NHAP
    // -------------------------------------------------

    $stmtDetails = $pdo->prepare("
        SELECT
            ct.ma_chi_tiet_phieu_nhap,
            ct.ma_san_pham,
            ct.so_luong,
            ct.don_gia_nhap,
            ct.thanh_tien,
            sp.quan_ly_serial
        FROM chi_tiet_phieu_nhap ct
        INNER JOIN san_pham sp ON sp.ma_san_pham = ct.ma_san_pham
        WHERE ct.ma_phieu_nhap = :id
        ORDER BY ct.ma_chi_tiet_phieu_nhap ASC
        FOR UPDATE
    ");

    $stmtDetails->execute([
        ':id' => $importId
    ]);

    $details = $stmtDetails->fetchAll(PDO::FETCH_ASSOC);

    if (empty($details)) {
        throw new Exception(
            'Phiếu nhập chưa có sản phẩm, không thể xác nhận.'
        );
    }

    // -------------------------------------------------
    // 4.3. LAY DANH SACH SERIAL TU FORM
    //
    // Cau truc:
    // serials[ma_chi_tiet_phieu_nhap]
    //
    // Moi serial nam tren mot dong.
    // -------------------------------------------------

    $submittedSerials = $_POST['serials'] ?? [];

    if (!is_array($submittedSerials)) {
        throw new Exception('Dữ liệu serial không hợp lệ.');
    }

    $serialsByDetail = [];
    $allSerials = [];
    $allSerialKeys = [];
    $allowedDetailIds = [];

    foreach ($details as $detail) {
        $detailId = (int)$detail['ma_chi_tiet_phieu_nhap'];
        $productId = (int)$detail['ma_san_pham'];
        $quantity = (int)$detail['so_luong'];

        if ($detailId <= 0 || $productId <= 0 || $quantity <= 0) {
            throw new Exception(
                'Thông tin chi tiết phiếu nhập không hợp lệ.'
            );
        }

        $allowedDetailIds[$detailId] = true;
        $requiresSerial = (int)$detail['quan_ly_serial'];
        if (!in_array($requiresSerial, [0, 1], true)) {
            throw new Exception('Cấu hình quản lý serial không hợp lệ.');
        }

        // Không quản lý serial: chỉ cộng tồn theo số lượng phiếu.
        if ($requiresSerial === 0) {
            $rawSerials = $submittedSerials[$detailId] ?? '';
            if (!is_string($rawSerials) || trim($rawSerials) !== '') {
                throw new Exception('Sản phẩm mã ' . $productId . ' không yêu cầu serial.');
            }
            $serialsByDetail[$detailId] = [
                'product_id' => $productId,
                'serials' => []
            ];
            continue;
        }

        if (!array_key_exists($detailId, $submittedSerials)) {
            throw new Exception(
                'Chưa nhập serial cho một hoặc nhiều sản phẩm.'
            );
        }

        $rawSerials = $submittedSerials[$detailId];

        if (!is_string($rawSerials)) {
            throw new Exception('Dữ liệu serial không hợp lệ.');
        }

        $rawSerials = trim($rawSerials);

        $serialList = $rawSerials === ''
            ? []
            : preg_split('/\r\n|\r|\n/', $rawSerials);

        // Số serial phải bằng số lượng nhập
        if (count($serialList) !== $quantity) {
            throw new Exception(
                'Sản phẩm có mã ' . $productId .
                ' cần đúng ' . $quantity .
                ' serial. Hiện tại bạn đã nhập ' .
                count($serialList) . ' serial.'
            );
        }

        $cleanSerials = [];

        foreach ($serialList as $serial) {
            $serial = trim($serial);

            if ($serial === '') {
                throw new Exception(
                    'Có dòng serial bị bỏ trống trong sản phẩm mã ' .
                    $productId . '.'
                );
            }

            $length = function_exists('mb_strlen')
                ? mb_strlen($serial, 'UTF-8')
                : strlen($serial);

            if ($length > 150) {
                throw new Exception(
                    'Serial không được vượt quá 150 ký tự.'
                );
            }

            $serialKey = inventory_confirm_normalize_serial($serial);

            // Kiểm tra trùng trong cùng lần xác nhận
            if (isset($allSerialKeys[$serialKey])) {
                throw new Exception(
                    'Serial "' . $serial .
                    '" bị trùng trong danh sách nhập.'
                );
            }

            $allSerialKeys[$serialKey] = true;

            $cleanSerials[] = $serial;
            $allSerials[] = $serial;
        }

        $serialsByDetail[$detailId] = [
            'product_id' => $productId,
            'serials' => $cleanSerials
        ];
    }

    // Không chấp nhận dữ liệu serial thừa không thuộc phiếu
    foreach ($submittedSerials as $detailId => $unused) {
        if (!isset($allowedDetailIds[$detailId])) {
            throw new Exception(
                'Phát hiện dữ liệu serial không thuộc phiếu nhập.'
            );
        }
    }

    // -------------------------------------------------
    // 4.4. KIEM TRA SERIAL DA TON TAI
    // -------------------------------------------------

    $stmtCheckSerial = $pdo->prepare("
        SELECT ma_serial
        FROM serial_san_pham
        WHERE so_serial = :serial
        LIMIT 1
    ");

    foreach ($allSerials as $serial) {
        $stmtCheckSerial->execute([
            ':serial' => $serial
        ]);

        if ($stmtCheckSerial->fetchColumn()) {
            throw new Exception(
                'Serial "' . $serial .
                '" đã tồn tại trong hệ thống.'
            );
        }
    }

    // -------------------------------------------------
    // 4.5. CHUAN BI CAU LENH LUU SERIAL
    // -------------------------------------------------

    $stmtInsertSerial = $pdo->prepare("
        INSERT INTO serial_san_pham (
            ma_san_pham,
            ma_chi_tiet_phieu_nhap,
            so_serial,
            trang_thai
        )
        VALUES (
            :product_id,
            :detail_id,
            :serial,
            'IN_STOCK'
        )
    ");

    // -------------------------------------------------
    // 4.6. CHUAN BI CAU LENH CAP NHAT TON KHO
    // -------------------------------------------------

    $stmtStock = $pdo->prepare("
        INSERT INTO ton_kho (
            ma_san_pham,
            so_luong
        )
        VALUES (
            :product_id,
            :quantity
        )
        ON DUPLICATE KEY UPDATE
            so_luong = so_luong + VALUES(so_luong)
    ");

    // -------------------------------------------------
    // 4.7. CHUAN BI CAU LENH LICH SU KHO
    // -------------------------------------------------

    $stmtHistory = $pdo->prepare("
        INSERT INTO lich_su_kho (
            ma_san_pham,
            ma_nguoi_dung,
            loai_bien_dong,
            huong_bien_dong,
            so_luong,
            loai_chung_tu,
            ma_chung_tu,
            ghi_chu
        )
        VALUES (
            :product_id,
            :user_id,
            'IMPORT',
            'TANG',
            :quantity,
            'PHIEU_NHAP',
            :document_id,
            :note
        )
    ");

    // -------------------------------------------------
    // 4.8. XU LY TUNG SAN PHAM
    // -------------------------------------------------

    $totalSerials = 0;

    foreach ($details as $detail) {
        $detailId = (int)$detail['ma_chi_tiet_phieu_nhap'];
        $productId = (int)$detail['ma_san_pham'];
        $quantity = (int)$detail['so_luong'];

        // Kiểm tra sản phẩm còn tồn tại
        $stmtProduct = $pdo->prepare("
            SELECT ma_san_pham
            FROM san_pham
            WHERE ma_san_pham = :product_id
            LIMIT 1
        ");

        $stmtProduct->execute([
            ':product_id' => $productId
        ]);

        if (!$stmtProduct->fetchColumn()) {
            throw new Exception(
                'Không tìm thấy sản phẩm có mã: ' . $productId
            );
        }

        // Lưu serial gắn với chi tiết phiếu nhập
        $serialList = $serialsByDetail[$detailId]['serials'];

        foreach ($serialList as $serial) {
            $stmtInsertSerial->execute([
                ':product_id' => $productId,
                ':detail_id' => $detailId,
                ':serial' => $serial
            ]);

            $totalSerials++;
        }

        // Cộng số lượng vào tồn kho
        $stmtStock->execute([
            ':product_id' => $productId,
            ':quantity' => $quantity
        ]);

        // Ghi lịch sử biến động kho
        $stmtHistory->execute([
            ':product_id' => $productId,
            ':user_id' => $userId,
            ':quantity' => $quantity,
            ':document_id' => $importId,
            ':note' => 'Nhập kho theo phiếu ' .
                $import['ma_so_phieu'] .
                (count($serialList) > 0
                    ? ' - Đã ghi nhận ' . count($serialList) . ' serial.'
                    : ' - Sản phẩm không quản lý serial.')
        ]);
    }

    // -------------------------------------------------
    // 4.9. CAP NHAT TRANG THAI PHIEU
    // -------------------------------------------------

    $stmtUpdate = $pdo->prepare("
        UPDATE phieu_nhap
        SET
            trang_thai = 'CONFIRMED',
            ngay_cap_nhat = CURRENT_TIMESTAMP
        WHERE ma_phieu_nhap = :id
          AND trang_thai IN ('DRAFT', 'PENDING')
    ");

    $stmtUpdate->execute([
        ':id' => $importId
    ]);

    if ($stmtUpdate->rowCount() !== 1) {
        throw new Exception(
            'Không thể cập nhật trạng thái phiếu nhập.'
        );
    }

    // -------------------------------------------------
    // 4.10. HOAN TAT GIAO DICH
    // -------------------------------------------------

    $pdo->commit();

    unset($_SESSION['inventory_import_confirm_csrf']);

    $_SESSION['inventory_import_confirm_message'] = [
        'type' => 'success',
        'text' => 'Xác nhận phiếu nhập thành công! Tồn kho đã được cập nhật.' .
            ($totalSerials > 0 ? ' Hệ thống đã ghi nhận ' . $totalSerials . ' serial sản phẩm.' : ' Không có sản phẩm cần nhập serial.')
    ];

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['inventory_import_confirm_message'] = [
        'type' => 'danger',
        'text' => 'Xác nhận phiếu nhập thất bại: ' . $e->getMessage()
    ];
}

// =====================================================
// 5. QUAY LAI CHI TIET PHIEU
// =====================================================

header(
    'Location: ' .
    BASE_URL .
    '/inventory_import_detail.php?id=' .
    $importId
);

exit;
