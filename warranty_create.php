<?php
// =====================================================
// HP COMPUTER
// FILE: warranty_create.php
// CHUC NANG: LAP PHIEU TIEP NHAN BAO HANH (NV KY THUAT)
// =====================================================

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/permission_check.php';

yeu_cau_quyen('warranty.update');

if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$baseUrl = rtrim(BASE_URL, '/');
$createError = '';
$selectedDetailId = filter_input(INPUT_GET, 'detail_id', FILTER_VALIDATE_INT) ?: 0;
$moTaLoiInput = '';
$ghiChuInput = '';

// =====================================================
// XU LY LAP PHIEU TIEP NHAN BAO HANH (POST)
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfToken = (string)($_POST['csrf_token'] ?? '');
    $selectedDetailId = filter_input(INPUT_POST, 'ma_chi_tiet_don_hang', FILTER_VALIDATE_INT) ?: 0;
    $moTaLoiInput = trim((string)($_POST['mo_ta_loi'] ?? ''));
    $ghiChuInput = trim((string)($_POST['ghi_chu'] ?? ''));
    $staffId = (int)($_SESSION['ma_nguoi_dung'] ?? 0);

    if (!hash_equals($_SESSION['csrf_token'], $csrfToken)) {
        $createError = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';
    } elseif ($staffId <= 0) {
        $createError = 'Không xác định được tài khoản nhân viên tiếp nhận.';
    } elseif ($selectedDetailId <= 0) {
        $createError = 'Vui lòng chọn sản phẩm trong đơn hàng cần lập phiếu bảo hành.';
    } elseif ($moTaLoiInput === '' || mb_strlen($moTaLoiInput, 'UTF-8') < 10) {
        $createError = 'Vui lòng nhập mô tả lỗi / tình trạng tiếp nhận ít nhất 10 ký tự.';
    } elseif (mb_strlen($moTaLoiInput, 'UTF-8') > 5000) {
        $createError = 'Mô tả lỗi không được vượt quá 5000 ký tự.';
    } elseif (mb_strlen($ghiChuInput, 'UTF-8') > 5000) {
        $createError = 'Ghi chú tiếp nhận không được vượt quá 5000 ký tự.';
    } else {
        try {
            $pdo->beginTransaction();

            // 1. Khoa dong chi tiet don hang va kiem tra dieu kien
            $stmtProduct = $pdo->prepare("
                SELECT
                    ctdh.ma_chi_tiet_don_hang,
                    ctdh.ma_don_hang,
                    ctdh.ma_san_pham,
                    ctdh.ten_san_pham,
                    ctdh.thoi_han_bao_hanh,

                    dh.ma_so_don_hang,
                    dh.ma_khach_hang,
                    dh.ngay_dat,
                    dh.trang_thai_don_hang,

                    DATE(dh.ngay_dat) AS ngay_mua,
                    DATE_ADD(
                        DATE(dh.ngay_dat),
                        INTERVAL ctdh.thoi_han_bao_hanh MONTH
                    ) AS ngay_ket_thuc_bao_hanh

                FROM chi_tiet_don_hang ctdh
                INNER JOIN don_hang dh
                    ON ctdh.ma_don_hang = dh.ma_don_hang
                WHERE ctdh.ma_chi_tiet_don_hang = :ma_chi_tiet
                  AND dh.trang_thai_don_hang = 'COMPLETED'
                  AND ctdh.thoi_han_bao_hanh > 0
                LIMIT 1
                FOR UPDATE
            ");

            $stmtProduct->execute([':ma_chi_tiet' => $selectedDetailId]);
            $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new RuntimeException('Sản phẩm không tồn tại hoặc đơn hàng chưa hoàn thành / không áp dụng bảo hành.');
            }

            // 2. Kiem tra han bao hanh
            $today = new DateTimeImmutable('today');
            $warrantyEndDate = new DateTimeImmutable($product['ngay_ket_thuc_bao_hanh']);

            if ($warrantyEndDate < $today) {
                throw new RuntimeException('Sản phẩm này đã hết thời hạn bảo hành (hết hạn ngày ' . $warrantyEndDate->format('d/m/Y') . ').');
            }

            // 3. Kiem tra phieu bao hanh da ton tai chua
            $stmtExisting = $pdo->prepare("
                SELECT ma_phieu_bao_hanh, ma_so_phieu
                FROM phieu_bao_hanh
                WHERE ma_don_hang = :ma_don_hang
                  AND ma_san_pham = :ma_san_pham
                LIMIT 1
            ");
            $stmtExisting->execute([
                ':ma_don_hang' => (int)$product['ma_don_hang'],
                ':ma_san_pham' => (int)$product['ma_san_pham'],
            ]);
            $existing = $stmtExisting->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                throw new RuntimeException(
                    'Sản phẩm trong đơn hàng này đã có phiếu bảo hành mã ' . $existing['ma_so_phieu'] . '.'
                );
            }

            // 4. Tao ma so phieu bao hanh
            $maSoPhieu = 'HPBH' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));

            // 5. Chen phieu bao hanh
            $stmtInsert = $pdo->prepare("
                INSERT INTO phieu_bao_hanh (
                    ma_don_hang,
                    ma_khach_hang,
                    ma_san_pham,
                    ma_nguoi_tiep_nhan,
                    ma_so_phieu,
                    ngay_mua,
                    ngay_bat_dau_bao_hanh,
                    ngay_ket_thuc_bao_hanh,
                    mo_ta_loi,
                    ghi_chu,
                    trang_thai
                ) VALUES (
                    :ma_don_hang,
                    :ma_khach_hang,
                    :ma_san_pham,
                    :ma_nguoi_tiep_nhan,
                    :ma_so_phieu,
                    :ngay_mua,
                    :ngay_bat_dau,
                    :ngay_ket_thuc,
                    :mo_ta_loi,
                    :ghi_chu,
                    'RECEIVED'
                )
            ");

            $stmtInsert->execute([
                ':ma_don_hang'        => (int)$product['ma_don_hang'],
                ':ma_khach_hang'      => (int)$product['ma_khach_hang'],
                ':ma_san_pham'        => (int)$product['ma_san_pham'],
                ':ma_nguoi_tiep_nhan' => $staffId,
                ':ma_so_phieu'        => $maSoPhieu,
                ':ngay_mua'           => $product['ngay_mua'],
                ':ngay_bat_dau'       => $product['ngay_mua'],
                ':ngay_ket_thuc'      => $product['ngay_ket_thuc_bao_hanh'],
                ':mo_ta_loi'          => $moTaLoiInput,
                ':ghi_chu'            => $ghiChuInput !== '' ? $ghiChuInput : null,
            ]);

            $newWarrantyId = (int)$pdo->lastInsertId();

            // 6. Ghi lich su tiep nhan
            $stmtHistory = $pdo->prepare("
                INSERT INTO lich_su_bao_hanh (
                    ma_phieu_bao_hanh,
                    ma_nguoi_thuc_hien,
                    trang_thai_cu,
                    trang_thai_moi,
                    noi_dung_xu_ly,
                    ghi_chu
                ) VALUES (
                    :ma_phieu,
                    :ma_nguoi_thuc_hien,
                    NULL,
                    'RECEIVED',
                    :noi_dung,
                    :ghi_chu
                )
            ");

            $stmtHistory->execute([
                ':ma_phieu'           => $newWarrantyId,
                ':ma_nguoi_thuc_hien' => $staffId,
                ':noi_dung'           => 'Nhân viên kỹ thuật lập phiếu tiếp nhận bảo hành tại cửa hàng.',
                ':ghi_chu'            => $ghiChuInput !== '' ? $ghiChuInput : 'Tiếp nhận trực tiếp tại quầy kỹ thuật.',
            ]);

            $pdo->commit();

            $_SESSION['warranty_message'] = [
                'type'    => 'success',
                'message' => 'Đã lập phiếu tiếp nhận bảo hành ' . $maSoPhieu . ' thành công. Bạn có thể in phiếu tiếp nhận giao cho khách hàng.',
            ];

            header('Location: ' . $baseUrl . '/warranty_detail.php?id=' . $newWarrantyId);
            exit;

        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $createError = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin warranty create error: ' . $e->getMessage());
            $createError = 'Không thể lập phiếu tiếp nhận bảo hành. Vui lòng thử lại sau.';
        }
    }
}

$pageTitle = 'Lập phiếu tiếp nhận bảo hành';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <main class="main-content">

        <?php require __DIR__ . '/modules/warranty/create.php'; ?>

    </main>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
