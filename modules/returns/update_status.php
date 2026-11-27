<?php
// =====================================================
// HP COMPUTER
// FILE: modules/returns/update_status.php
// CHUC NANG: CAP NHAT TRANG THAI YEU CAU DOI TRA
// BO SUNG: CHON SAN PHAM DOI VA TRU TON KHO
// =====================================================

// =====================================================
// 1. KHOI TAO VA KIEM TRA DANG NHAP
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';

require_once __DIR__ . '/../../includes/inventory_order.php';
require_once __DIR__ . '/../../includes/inventory_return.php';
if (!co_quyen('return.update') && !co_quyen('inventory.return.process')) { http_response_code(403); exit('Không có quyền xử lý đổi trả.'); }

// =====================================================
// 2. HAM HO TRO
// =====================================================

function return_update_redirect(int $id): void
{
    $url = rtrim(BASE_URL, '/') . '/return_detail.php?id=' . $id;
    header('Location: ' . $url);
    exit;
}

function return_update_error(int $id, string $message): void
{
    $_SESSION['error'] = $message;
    return_update_redirect($id);
}

function return_update_success(int $id, string $message): void
{
    $_SESSION['success'] = $message;
    return_update_redirect($id);
}

function return_update_length(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

// =====================================================
// 3. CHI CHAP NHAN POST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . rtrim(BASE_URL, '/') . '/returns.php');
    exit;
}

// =====================================================
// 4. LAY DU LIEU FORM
// =====================================================

$maYeuCau = (int)($_POST['ma_yeu_cau_doi_tra'] ?? 0);

$trangThaiMoi = strtoupper(trim(
    (string)($_POST['trang_thai_moi'] ?? '')
));

$lyDoTuChoi = trim(
    (string)($_POST['ly_do_tu_choi'] ?? '')
);

$noiDungXuLy = trim(
    (string)($_POST['noi_dung_xu_ly'] ?? '')
);

$ghiChu = trim(
    (string)($_POST['ghi_chu'] ?? '')
);

$token = (string)($_POST['csrf_token'] ?? '');

if ($maYeuCau <= 0) {
    $_SESSION['error'] = 'Mã yêu cầu đổi trả không hợp lệ.';
    header('Location: ' . rtrim(BASE_URL, '/') . '/returns.php');
    exit;
}

// =====================================================
// 5. KIEM TRA CSRF
// =====================================================

$sessionToken = (string)($_SESSION['csrf_token'] ?? '');

if (
    $sessionToken === '' ||
    $token === '' ||
    !hash_equals($sessionToken, $token)
) {
    return_update_error(
        $maYeuCau,
        'Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang.'
    );
}

// =====================================================
// 6. KIEM TRA DO DAI DU LIEU
// =====================================================

if (return_update_length($noiDungXuLy) > 5000) {
    return_update_error($maYeuCau, 'Nội dung xử lý không được vượt quá 5000 ký tự.');
}

if (return_update_length($lyDoTuChoi) > 5000) {
    return_update_error($maYeuCau, 'Lý do từ chối không được vượt quá 5000 ký tự.');
}

if (return_update_length($ghiChu) > 5000) {
    return_update_error($maYeuCau, 'Ghi chú không được vượt quá 5000 ký tự.');
}

// =====================================================
// 7. QUY TRINH TRANG THAI
// =====================================================

$allowedTransitions = [
    'PENDING' => ['APPROVED', 'REJECTED'],
    'APPROVED' => ['RECEIVED'],
    'RECEIVED' => ['PROCESSING'],
    'PROCESSING' => ['EXCHANGED', 'REFUNDED'],
    'EXCHANGED' => ['COMPLETED'],
    'REFUNDED' => ['COMPLETED'],
    'REJECTED' => [],
    'COMPLETED' => [],
    'CANCELLED' => []
];

$validStatuses = [
    'APPROVED',
    'REJECTED',
    'RECEIVED',
    'PROCESSING',
    'EXCHANGED',
    'REFUNDED',
    'COMPLETED'
];

if (!inv_return_allowed($trangThaiMoi)) { return_update_error($maYeuCau, 'Bạn không có quyền thực hiện trạng thái này.'); }

if (!in_array($trangThaiMoi, $validStatuses, true)) {
    return_update_error($maYeuCau, 'Trạng thái yêu cầu không hợp lệ.');
}

// =====================================================
// 8. KIEM TRA NOI DUNG THEO TRANG THAI
// =====================================================

if ($trangThaiMoi === 'REJECTED') {
    if (return_update_length($lyDoTuChoi) < 10) {
        return_update_error($maYeuCau, 'Lý do từ chối phải có ít nhất 10 ký tự.');
    }

    if (return_update_length($noiDungXuLy) < 10) {
        return_update_error($maYeuCau, 'Nội dung xử lý phải có ít nhất 10 ký tự.');
    }
}

if (in_array($trangThaiMoi, ['EXCHANGED', 'REFUNDED'], true)) {
    if (return_update_length($noiDungXuLy) < 10) {
        return_update_error($maYeuCau, 'Vui lòng nhập kết quả xử lý ít nhất 10 ký tự.');
    }
}

// =====================================================
// 9. LAY THONG TIN HOAN TIEN
// =====================================================

$soTienHoan = 0;
$phuongThucHoanTien = null;
$maGiaoDichHoan = null;

if ($trangThaiMoi === 'REFUNDED') {
    $rawAmount = $_POST['so_tien_hoan'] ?? '';

    if ($rawAmount === '' || !is_numeric($rawAmount)) {
        return_update_error($maYeuCau, 'Vui lòng nhập số tiền hoàn hợp lệ.');
    }

    $amountFloat = (float)$rawAmount;

    if (
        !is_finite($amountFloat) ||
        $amountFloat <= 0 ||
        $amountFloat > 999999999999999 ||
        floor($amountFloat) != $amountFloat
    ) {
        return_update_error($maYeuCau, 'Số tiền hoàn không hợp lệ.');
    }

    $soTienHoan = (int)$amountFloat;

    $phuongThucHoanTien = strtoupper(trim(
        (string)($_POST['phuong_thuc_hoan_tien'] ?? '')
    ));

    if (!in_array($phuongThucHoanTien, [
        'CASH',
        'BANK_TRANSFER',
        'ORIGINAL_PAYMENT'
    ], true)) {
        return_update_error($maYeuCau, 'Vui lòng chọn phương thức hoàn tiền hợp lệ.');
    }

    $maGiaoDichHoan = trim(
        (string)($_POST['ma_giao_dich_hoan'] ?? '')
    );

    if (return_update_length($maGiaoDichHoan) > 100) {
        return_update_error($maYeuCau, 'Mã giao dịch không được vượt quá 100 ký tự.');
    }
}

// =====================================================
// 10. LAY MA NGUOI DUNG
// =====================================================

$maNguoiThucHien = (int)($_SESSION['ma_nguoi_dung'] ?? 0);

if ($maNguoiThucHien <= 0) {
    return_update_error(
        $maYeuCau,
        'Không xác định được tài khoản đang thực hiện thao tác.'
    );
}

// =====================================================
// 11. LAY DU LIEU SAN PHAM DOI TU FORM
// =====================================================

$replacementProducts = $_POST['san_pham_doi'] ?? [];
$replacementQuantities = $_POST['so_luong_doi'] ?? [];

if (!is_array($replacementProducts)) {
    $replacementProducts = [];
}

if (!is_array($replacementQuantities)) {
    $replacementQuantities = [];
}

// =====================================================
// 12. XU LY DATABASE BANG TRANSACTION
// =====================================================

try {
    // Lock order before request, consistent with customer return creation.
    $probe = $pdo->prepare('SELECT ma_don_hang FROM yeu_cau_doi_tra WHERE ma_yeu_cau_doi_tra=?');
    $probe->execute([$maYeuCau]); $oid = $probe->fetchColumn();
    if (!$oid) throw new RuntimeException('Không tìm thấy yêu cầu đổi trả.');
    $pdo->beginTransaction();
    $lock = $pdo->prepare('SELECT ma_don_hang FROM don_hang WHERE ma_don_hang=? FOR UPDATE');
    $lock->execute([$oid]); if (!$lock->fetchColumn()) throw new RuntimeException('Không tìm thấy đơn gốc.');

    // -------------------------------------------------
    // 12.1 KHOA YEU CAU DOI TRA
    // -------------------------------------------------

    $stmt = $pdo->prepare("
        SELECT
            ma_yeu_cau_doi_tra,
            ma_so_yeu_cau,
            ma_don_hang,
            ma_khach_hang,
            loai_yeu_cau,
            trang_thai
        FROM yeu_cau_doi_tra
        WHERE ma_yeu_cau_doi_tra = :id
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([':id' => $maYeuCau]);

    $request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$request || (int)$request['ma_don_hang'] !== (int)$oid) {
        throw new RuntimeException('Không tìm thấy yêu cầu đổi trả.');
    }

    $trangThaiCu = $request['trang_thai'];
    $loaiYeuCau = $request['loai_yeu_cau'];

    // -------------------------------------------------
    // 12.2 KIEM TRA CHUYEN DOI TRANG THAI
    // -------------------------------------------------

    $nextStatuses = $allowedTransitions[$trangThaiCu] ?? [];

    if (!in_array($trangThaiMoi, $nextStatuses, true)) {
        throw new RuntimeException(
            'Không thể chuyển từ trạng thái '
            . $trangThaiCu
            . ' sang '
            . $trangThaiMoi
            . '. Vui lòng tải lại trang.'
        );
    }

    // -------------------------------------------------
    // 12.3 KIEM TRA LOAI YEU CAU
    // -------------------------------------------------

    if (!in_array($loaiYeuCau, ['EXCHANGE', 'REFUND'], true)) {
        throw new RuntimeException('Loại yêu cầu đổi trả không hợp lệ.');
    }

    if ($loaiYeuCau === 'EXCHANGE' && $trangThaiMoi === 'REFUNDED') {
        throw new RuntimeException('Yêu cầu đổi sản phẩm không thể chuyển sang hoàn tiền.');
    }

    if ($loaiYeuCau === 'REFUND' && $trangThaiMoi === 'EXCHANGED') {
        throw new RuntimeException('Yêu cầu hoàn tiền không thể chuyển sang đổi sản phẩm.');
    }

    // -------------------------------------------------
    // 12.4 LAY CHI TIET SAN PHAM TRONG YEU CAU
    // -------------------------------------------------

    $stmt = $pdo->prepare("
        SELECT
            ma_chi_tiet_yeu_cau,
            ma_chi_tiet_don_hang,
            ma_san_pham,
            ten_san_pham,
            so_luong,
            ma_san_pham_doi,
            so_luong_doi
        FROM chi_tiet_yeu_cau_doi_tra
        WHERE ma_yeu_cau_doi_tra = :id
        ORDER BY ma_chi_tiet_yeu_cau ASC
        FOR UPDATE
    ");

    $stmt->execute([':id' => $maYeuCau]);

    $requestItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($requestItems)) {
        throw new RuntimeException('Yêu cầu đổi trả chưa có sản phẩm.');
    }

    // -------------------------------------------------
    // 12.5 XU LY SAN PHAM DOI VA TRU TON KHO
    // Chi thuc hien khi chuyen sang EXCHANGED
    // -------------------------------------------------

    $replacementDetails = [];
    if ($trangThaiMoi === 'EXCHANGED') {
        if ($loaiYeuCau !== 'EXCHANGE') {
            throw new RuntimeException('Chỉ yêu cầu đổi sản phẩm mới được xác nhận đổi hàng.');
        }

        $replacementByProduct = [];

        $replacementDetails = [];

        foreach ($requestItems as $item) {
            $detailId = (int)$item['ma_chi_tiet_yeu_cau'];
            $originalProductId = (int)$item['ma_san_pham'];

            $rawProductId = $replacementProducts[$detailId] ?? '';
            $rawQuantity = $replacementQuantities[$detailId] ?? '';

            if (
                $rawProductId === '' ||
                !filter_var($rawProductId, FILTER_VALIDATE_INT) ||
                (int)$rawProductId <= 0
            ) {
                throw new RuntimeException(
                    'Vui lòng chọn sản phẩm thay thế cho "' .
                    $item['ten_san_pham'] . '".'
                );
            }

            if (
                $rawQuantity === '' ||
                !filter_var($rawQuantity, FILTER_VALIDATE_INT) ||
                (int)$rawQuantity <= 0
            ) {
                throw new RuntimeException(
                    'Số lượng sản phẩm thay thế không hợp lệ cho "' .
                    $item['ten_san_pham'] . '".'
                );
            }

            $replacementProductId = (int)$rawProductId;
            $replacementQuantity = (int)$rawQuantity;

            if ($replacementQuantity !== (int)$item['so_luong']) {
                throw new RuntimeException('Số lượng đổi phải bằng số lượng trả của từng dòng.');
            }

            // Kiem tra san pham thay the co dang kinh doanh
            $stmtProduct = $pdo->prepare("
                SELECT ma_san_pham, ten_san_pham
                FROM san_pham
                WHERE ma_san_pham = :id
                  AND trang_thai = 'ACTIVE'
                LIMIT 1
                FOR UPDATE
            ");

            $stmtProduct->execute([
                ':id' => $replacementProductId
            ]);

            $replacementProduct = $stmtProduct->fetch(PDO::FETCH_ASSOC);

            if (!$replacementProduct) {
                throw new RuntimeException(
                    'Sản phẩm thay thế không tồn tại hoặc đã ngừng kinh doanh.'
                );
            }

            $replacementDetails[$detailId] = [
                'ma_san_pham_doi' => $replacementProductId,
                'so_luong_doi' => $replacementQuantity,
                'ten_san_pham_doi' => $replacementProduct['ten_san_pham']
            ];

            if (!isset($replacementByProduct[$replacementProductId])) {
                $replacementByProduct[$replacementProductId] = 0;
            }

            $replacementByProduct[$replacementProductId] += $replacementQuantity;
        }

        // Kiem tra va khoa ton kho theo tung san pham
        foreach ($replacementByProduct as $productId => $totalRequired) {
            $stmtStock = $pdo->prepare("
                SELECT so_luong, so_luong_giu
                FROM ton_kho
                WHERE ma_san_pham = :id
                LIMIT 1
                FOR UPDATE
            ");

            $stmtStock->execute([
                ':id' => $productId
            ]);

            $stock = $stmtStock->fetch(PDO::FETCH_ASSOC);

            if (!$stock) {
                throw new RuntimeException(
                    'Sản phẩm thay thế #' . $productId .
                    ' chưa có dữ liệu tồn kho.'
                );
            }

            $available = (int)$stock['so_luong'] - (int)$stock['so_luong_giu'];

            if ($available < $totalRequired) {
                $stmtName = $pdo->prepare("
                    SELECT ten_san_pham
                    FROM san_pham
                    WHERE ma_san_pham = :id
                    LIMIT 1
                ");

                $stmtName->execute([':id' => $productId]);

                $productName = (string)$stmtName->fetchColumn();

                throw new RuntimeException(
                    'Không đủ tồn kho cho sản phẩm "' .
                    $productName .
                    '". Cần ' . $totalRequired .
                    ', hiện còn ' . $available . '.'
                );
            }
        }

        // Luu san pham thay the vao tung dong chi tiet
        $stmtUpdateItem = $pdo->prepare("
            UPDATE chi_tiet_yeu_cau_doi_tra
            SET
                ma_san_pham_doi = :ma_san_pham_doi,
                so_luong_doi = :so_luong_doi
            WHERE ma_chi_tiet_yeu_cau = :ma_chi_tiet_yeu_cau
              AND ma_yeu_cau_doi_tra = :ma_yeu_cau
        ");

        foreach ($replacementDetails as $detailId => $replacement) {
            $stmtUpdateItem->execute([
                ':ma_san_pham_doi' => $replacement['ma_san_pham_doi'],
                ':so_luong_doi' => $replacement['so_luong_doi'],
                ':ma_chi_tiet_yeu_cau' => $detailId,
                ':ma_yeu_cau' => $maYeuCau
            ]);
        }

        // Tru ton kho sau khi tat ca san pham da duoc kiem tra
        $stmtDecreaseStock = $pdo->prepare("
            UPDATE ton_kho
            SET so_luong = so_luong - :so_luong
            WHERE ma_san_pham = :ma_san_pham
              AND CAST(so_luong AS SIGNED)-CAST(so_luong_giu AS SIGNED) >= :so_luong_kiem_tra
        ");

        foreach ($replacementByProduct as $productId => $totalRequired) {
            $stmtDecreaseStock->execute([
                ':so_luong' => $totalRequired,
                ':ma_san_pham' => $productId,
                ':so_luong_kiem_tra' => $totalRequired
            ]);

            if ($stmtDecreaseStock->rowCount() !== 1) {
                throw new RuntimeException(
                    'Không thể cập nhật tồn kho sản phẩm #' .
                    $productId . '. Vui lòng tải lại trang.'
                );
            }
        }
    }

    // -------------------------------------------------
    // 12.6 KIEM TRA SO TIEN HOAN
    // -------------------------------------------------

    if ($trangThaiMoi === 'REFUNDED') {
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(tien_hoan), 0)
            FROM chi_tiet_yeu_cau_doi_tra
            WHERE ma_yeu_cau_doi_tra = :id
        ");

        $stmt->execute([':id' => $maYeuCau]);

        $estimatedRefund = (float)$stmt->fetchColumn();

        if ($estimatedRefund <= 0) {
            throw new RuntimeException('Yêu cầu này không có số tiền hoàn dự kiến hợp lệ.');
        }

        if ($soTienHoan > $estimatedRefund) {
            throw new RuntimeException(
                'Số tiền hoàn vượt quá số tiền hoàn dự kiến ' .
                number_format($estimatedRefund, 0, ',', '.') . 'đ.'
            );
        }
    }

    if (in_array($trangThaiMoi, ['EXCHANGED','REFUNDED'], true)) {
        inv_return_finalize($pdo,$request,$requestItems,$replacementDetails,$maNguoiThucHien);
    }

    // -------------------------------------------------
    // 12.7 CAP NHAT THONG TIN YEU CAU
    // -------------------------------------------------

    $sql = "
        UPDATE yeu_cau_doi_tra
        SET
            trang_thai = :trang_thai_moi,
            ma_nguoi_xu_ly = :ma_nguoi_xu_ly,
            ket_qua_xu_ly = CASE
                WHEN :ket_qua_xu_ly IS NOT NULL
                THEN :ket_qua_xu_ly_2
                ELSE ket_qua_xu_ly
            END,
            ghi_chu = CASE
                WHEN :ghi_chu IS NOT NULL
                THEN :ghi_chu_2
                ELSE ghi_chu
            END
    ";

    $params = [
        ':trang_thai_moi' => $trangThaiMoi,
        ':ma_nguoi_xu_ly' => $maNguoiThucHien,
        ':ket_qua_xu_ly' => $noiDungXuLy !== '' ? $noiDungXuLy : null,
        ':ket_qua_xu_ly_2' => $noiDungXuLy,
        ':ghi_chu' => $ghiChu !== '' ? $ghiChu : null,
        ':ghi_chu_2' => $ghiChu
    ];

    if (in_array($trangThaiMoi, ['APPROVED', 'REJECTED'], true)) {
        $sql .= ", ngay_duyet = CURRENT_TIMESTAMP";
    }

    if ($trangThaiMoi === 'REJECTED') {
        $sql .= ", ly_do_tu_choi = :ly_do_tu_choi";
        $params[':ly_do_tu_choi'] = $lyDoTuChoi;
    }

    if ($trangThaiMoi === 'REFUNDED') {
        $sql .= ",
            so_tien_hoan = :so_tien_hoan,
            phuong_thuc_hoan_tien = :phuong_thuc_hoan_tien,
            ma_giao_dich_hoan = :ma_giao_dich_hoan
        ";

        $params[':so_tien_hoan'] = $soTienHoan;
        $params[':phuong_thuc_hoan_tien'] = $phuongThucHoanTien;
        $params[':ma_giao_dich_hoan'] = $maGiaoDichHoan !== ''
            ? $maGiaoDichHoan
            : null;
    }

    $sql .= " WHERE ma_yeu_cau_doi_tra = :id";
    $params[':id'] = $maYeuCau;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // -------------------------------------------------
    // 12.8 GHI LICH SU DOI TRA
    // -------------------------------------------------

    $historyContent = $noiDungXuLy !== '' ? $noiDungXuLy : null;

    if ($trangThaiMoi === 'REJECTED') {
        $historyContent = 'Lý do từ chối: ' . $lyDoTuChoi .
            "\n\n" . $noiDungXuLy;
    }

    if ($trangThaiMoi === 'REFUNDED') {
        $historyContent = $noiDungXuLy .
            "\nSố tiền hoàn: " .
            number_format($soTienHoan, 0, ',', '.') . 'đ';
    }

    if ($trangThaiMoi === 'EXCHANGED') {
        $exchangeLines = [];

        foreach ($replacementDetails as $replacement) {
            $exchangeLines[] =
                $replacement['ten_san_pham_doi'] .
                ' - Số lượng: ' . $replacement['so_luong_doi'];
        }

        $historyContent .= "\n\nSản phẩm thay thế:\n" .
            implode("\n", $exchangeLines);
    }

    $stmt = $pdo->prepare("
        INSERT INTO lich_su_doi_tra (
            ma_yeu_cau_doi_tra,
            ma_nguoi_thuc_hien,
            trang_thai_cu,
            trang_thai_moi,
            noi_dung_xu_ly,
            ghi_chu,
            ngay_thuc_hien
        ) VALUES (
            :ma_yeu_cau,
            :ma_nguoi_thuc_hien,
            :trang_thai_cu,
            :trang_thai_moi,
            :noi_dung_xu_ly,
            :ghi_chu,
            CURRENT_TIMESTAMP
        )
    ");

    $stmt->execute([
        ':ma_yeu_cau' => $maYeuCau,
        ':ma_nguoi_thuc_hien' => $maNguoiThucHien,
        ':trang_thai_cu' => $trangThaiCu,
        ':trang_thai_moi' => $trangThaiMoi,
        ':noi_dung_xu_ly' => $historyContent,
        ':ghi_chu' => $ghiChu !== '' ? $ghiChu : null
    ]);

    // -------------------------------------------------
    // 12.9 COMMIT
    // -------------------------------------------------

    $pdo->commit();

    $statusMessages = [
        'APPROVED' => 'Đã chấp thuận yêu cầu đổi trả.',
        'REJECTED' => 'Đã từ chối yêu cầu đổi trả.',
        'RECEIVED' => 'Đã xác nhận nhận sản phẩm.',
        'PROCESSING' => 'Đã chuyển yêu cầu sang trạng thái đang xử lý.',
        'EXCHANGED' => 'Đã xác nhận đổi sản phẩm và cập nhật tồn kho.',
        'REFUNDED' => 'Đã xác nhận hoàn tiền.',
        'COMPLETED' => 'Đã hoàn tất yêu cầu đổi trả.'
    ];

    return_update_success(
        $maYeuCau,
        $statusMessages[$trangThaiMoi] ?? 'Cập nhật yêu cầu thành công.'
    );

} catch (DomainException | RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Return update validation error: ' . $e->getMessage());

    return_update_error($maYeuCau, $e instanceof PDOException ? 'Lỗi cơ sở dữ liệu khi xử lý đổi trả.' : $e->getMessage());

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Return update database error: ' . $e->getMessage());

    return_update_error(
        $maYeuCau,
        'Có lỗi cơ sở dữ liệu khi cập nhật yêu cầu đổi trả. Vui lòng thử lại.'
    );

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Return update unexpected error: ' . $e->getMessage());

    return_update_error(
        $maYeuCau,
        'Đã xảy ra lỗi không mong muốn khi xử lý yêu cầu đổi trả.'
    );
}
