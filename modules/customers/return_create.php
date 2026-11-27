<?php
// =====================================================
// HP COMPUTER - CUSTOMER RETURN CREATE
// FILE: modules/customers/return_create.php
// CHUC NANG: KHACH HANG GUI YEU CAU DOI TRA
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

// =====================================================
// 1. KIEM TRA DANG NHAP
// =====================================================

if (
    empty($_SESSION['ma_nguoi_dung']) ||
    (int)($_SESSION['ma_vai_tro'] ?? 0) !== 6
) {
    header('Location: ' . rtrim(BASE_URL, '/') . '/login.php');
    exit;
}

$maNguoiDung = (int)$_SESSION['ma_nguoi_dung'];

// =====================================================
// 2. HAM HO TRO
// =====================================================

if (!function_exists('return_create_escape')) {
    function return_create_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('return_create_money')) {
    function return_create_money($value): string
    {
        return number_format((float)$value, 0, ',', '.') . 'đ';
    }
}

// =====================================================
// 3. KHOI TAO CSRF
// =====================================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// =====================================================
// 4. KHOI TAO DU LIEU
// =====================================================

$maKhachHang = 0;

$pageError = '';
$successCode = trim($_GET['success'] ?? '');

$loaiYeuCau = 'EXCHANGE';
$lyDo = '';
$moTa = '';

$selectedItems = [];

$eligibleProducts = [];

$allowedReasons = [
    'SAN_PHAM_BI_LOI' => 'Sản phẩm bị lỗi',
    'KHONG_DUNG_MO_TA' => 'Sản phẩm không đúng mô tả',
    'THIEU_PHU_KIEN' => 'Thiếu phụ kiện',
    'HU_HONG_KHI_NHAN' => 'Hư hỏng khi nhận hàng',
    'MUON_DOI_SAN_PHAM' => 'Muốn đổi sang sản phẩm khác',
    'KHONG_CON_NHU_CAU' => 'Không còn nhu cầu sử dụng',
    'LY_DO_KHAC' => 'Lý do khác'
];

// =====================================================
// 5. LAY MA KHACH HANG
// =====================================================

try {
    $stmtCustomer = $pdo->prepare("
        SELECT ma_khach_hang
        FROM khach_hang
        WHERE ma_nguoi_dung = :ma_nguoi_dung
        LIMIT 1
    ");

    $stmtCustomer->execute([
        ':ma_nguoi_dung' => $maNguoiDung
    ]);

    $customer = $stmtCustomer->fetch(PDO::FETCH_ASSOC);

    if ($customer) {
        $maKhachHang = (int)$customer['ma_khach_hang'];
    }

} catch (PDOException $e) {
    error_log('Return create customer error: ' . $e->getMessage());

    $pageError = 'Không thể tải thông tin khách hàng.';
}

// =====================================================
// 6. XU LY GUI YEU CAU DOI TRA
// =====================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $pageError === ''
) {
    $submittedToken = $_POST['csrf_token'] ?? '';

    $loaiYeuCau = trim($_POST['loai_yeu_cau'] ?? '');

    $lyDo = trim($_POST['ly_do'] ?? '');

    $moTa = trim($_POST['mo_ta'] ?? '');

    $selectedItems = $_POST['san_pham'] ?? [];

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $pageError = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';

    } elseif ($maKhachHang <= 0) {
        $pageError = 'Không tìm thấy hồ sơ khách hàng của bạn.';

    } elseif (!in_array($loaiYeuCau, ['EXCHANGE', 'REFUND'], true)) {
        $pageError = 'Hình thức đổi trả không hợp lệ.';

    } elseif (!isset($allowedReasons[$lyDo])) {
        $pageError = 'Vui lòng chọn lý do đổi trả hợp lệ.';

    } elseif ($moTa === '') {
        $pageError = 'Vui lòng nhập mô tả chi tiết yêu cầu.';

    } elseif (mb_strlen($moTa, 'UTF-8') < 10) {
        $pageError = 'Mô tả cần có ít nhất 10 ký tự.';

    } elseif (mb_strlen($moTa, 'UTF-8') > 5000) {
        $pageError = 'Mô tả không được vượt quá 5000 ký tự.';

    } elseif (!is_array($selectedItems) || empty($selectedItems)) {
        $pageError = 'Vui lòng chọn ít nhất một sản phẩm cần đổi trả.';

    } else {

        try {
            $pdo->beginTransaction();

            // -------------------------------------------------
            // 6.1 KIEM TRA VA KHOA CAC DONG SAN PHAM
            // -------------------------------------------------

            $validItems = [];

            foreach ($selectedItems as $detailId => $quantity) {

                $detailId = (int)$detailId;
                $quantity = filter_var(
                    $quantity,
                    FILTER_VALIDATE_INT
                );

                if (
                    $detailId <= 0 ||
                    $quantity === false ||
                    $quantity <= 0
                ) {
                    throw new RuntimeException(
                        'Thông tin sản phẩm hoặc số lượng không hợp lệ.'
                    );
                }

                $stmtDetail = $pdo->prepare("
                    SELECT
                        ctdh.ma_chi_tiet_don_hang,
                        ctdh.ma_don_hang,
                        ctdh.ma_san_pham,
                        ctdh.ten_san_pham,
                        ctdh.so_luong,
                        ctdh.don_gia,
                        ctdh.tien_giam_gia,
                        ctdh.thanh_tien,

                        dh.ma_so_don_hang,
                        dh.ma_khach_hang,
                        dh.trang_thai_don_hang

                    FROM chi_tiet_don_hang ctdh

                    INNER JOIN don_hang dh
                        ON ctdh.ma_don_hang = dh.ma_don_hang

                    WHERE ctdh.ma_chi_tiet_don_hang = :ma_chi_tiet
                      AND dh.ma_khach_hang = :ma_khach_hang
                      AND dh.trang_thai_don_hang = 'COMPLETED'

                    LIMIT 1
                    FOR UPDATE
                ");

                $stmtDetail->execute([
                    ':ma_chi_tiet' => $detailId,
                    ':ma_khach_hang' => $maKhachHang
                ]);

                $detail = $stmtDetail->fetch(PDO::FETCH_ASSOC);

                if (!$detail) {
                    throw new RuntimeException(
                        'Có sản phẩm không thuộc đơn hàng hợp lệ của bạn.'
                    );
                }

                // ---------------------------------------------
                // 6.2 TINH SO LUONG DA DUOC YEU CAU TRUOC DO
                // ---------------------------------------------

                $stmtUsed = $pdo->prepare("
                    SELECT COALESCE(SUM(ct.so_luong), 0)

                    FROM chi_tiet_yeu_cau_doi_tra ct

                    INNER JOIN yeu_cau_doi_tra yc
                        ON ct.ma_yeu_cau_doi_tra = yc.ma_yeu_cau_doi_tra

                    WHERE ct.ma_chi_tiet_don_hang = :ma_chi_tiet
                      AND yc.trang_thai NOT IN (
                          'REJECTED',
                          'CANCELLED'
                      )
                ");

                $stmtUsed->execute([
                    ':ma_chi_tiet' => $detailId
                ]);

                $usedQuantity = (int)$stmtUsed->fetchColumn();

                $purchasedQuantity = (int)$detail['so_luong'];

                $remainingQuantity = $purchasedQuantity - $usedQuantity;

                if ($quantity > $remainingQuantity) {
                    throw new RuntimeException(
                        'Sản phẩm "' . $detail['ten_san_pham']
                        . '" chỉ còn '
                        . max(0, $remainingQuantity)
                        . ' sản phẩm có thể yêu cầu đổi trả.'
                    );
                }

                $detail['so_luong_yeu_cau'] = $quantity;

                $validItems[] = $detail;
            }

            // -------------------------------------------------
            // 6.3 TAO MA YEU CAU
            // -------------------------------------------------

            $maSoYeuCau = 'HPDT'
                . date('YmdHis')
                . strtoupper(bin2hex(random_bytes(3)));

            // -------------------------------------------------
            // 6.4 TAO YEU CAU DOI TRA
            // -------------------------------------------------

            $stmtRequest = $pdo->prepare("
                INSERT INTO yeu_cau_doi_tra (
                    ma_so_yeu_cau,
                    ma_don_hang,
                    ma_khach_hang,
                    loai_yeu_cau,
                    ly_do,
                    mo_ta,
                    trang_thai,
                    so_tien_hoan
                ) VALUES (
                    :ma_so,
                    :ma_don_hang,
                    :ma_khach_hang,
                    :loai_yeu_cau,
                    :ly_do,
                    :mo_ta,
                    'PENDING',
                    0
                )
            ");

            // Một yêu cầu hiện tại chỉ hỗ trợ các sản phẩm
            // thuộc cùng một đơn hàng.

            $firstOrderId = (int)$validItems[0]['ma_don_hang'];

            foreach ($validItems as $item) {
                if ((int)$item['ma_don_hang'] !== $firstOrderId) {
                    throw new RuntimeException(
                        'Vui lòng tạo yêu cầu riêng cho từng đơn hàng.'
                    );
                }
            }

            $moTaDayDu = '[' . $allowedReasons[$lyDo] . '] ' . $moTa;

            $stmtRequest->execute([
                ':ma_so' => $maSoYeuCau,
                ':ma_don_hang' => $firstOrderId,
                ':ma_khach_hang' => $maKhachHang,
                ':loai_yeu_cau' => $loaiYeuCau,
                ':ly_do' => $lyDo,
                ':mo_ta' => $moTaDayDu
            ]);

            $maYeuCau = (int)$pdo->lastInsertId();

            // -------------------------------------------------
            // 6.5 TAO CHI TIET YEU CAU
            // -------------------------------------------------

            $stmtInsertDetail = $pdo->prepare("
                INSERT INTO chi_tiet_yeu_cau_doi_tra (
                    ma_yeu_cau_doi_tra,
                    ma_chi_tiet_don_hang,
                    ma_san_pham,
                    ten_san_pham,
                    so_luong,
                    don_gia,
                    tien_hoan,
                    ma_san_pham_doi,
                    so_luong_doi,
                    ghi_chu
                ) VALUES (
                    :ma_yeu_cau,
                    :ma_chi_tiet_don_hang,
                    :ma_san_pham,
                    :ten_san_pham,
                    :so_luong,
                    :don_gia,
                    :tien_hoan,
                    NULL,
                    0,
                    NULL
                )
            ");

            foreach ($validItems as $item) {

                $quantity = (int)$item['so_luong_yeu_cau'];

                // Tính số tiền hoàn dự kiến theo giá trị thực tế
                // của dòng sản phẩm sau khi trừ giảm giá.
                $unitNetPrice = (float)$item['thanh_tien']
                    / max(1, (int)$item['so_luong']);

                $estimatedRefund = $loaiYeuCau === 'REFUND'
                    ? round($unitNetPrice * $quantity, 2)
                    : 0;

                $stmtInsertDetail->execute([
                    ':ma_yeu_cau' => $maYeuCau,
                    ':ma_chi_tiet_don_hang' =>
                        (int)$item['ma_chi_tiet_don_hang'],
                    ':ma_san_pham' => (int)$item['ma_san_pham'],
                    ':ten_san_pham' => $item['ten_san_pham'],
                    ':so_luong' => $quantity,
                    ':don_gia' => $item['don_gia'],
                    ':tien_hoan' => $estimatedRefund
                ]);
            }

            // -------------------------------------------------
            // 6.6 XU LY HINH ANH MINH CHUNG
            // -------------------------------------------------

            $savedFiles = [];

            if (
                isset($_FILES['hinh_anh']) &&
                is_array($_FILES['hinh_anh']['name'])
            ) {
                $upload = $_FILES['hinh_anh'];

                $fileCount = count($upload['name']);

                if ($fileCount > 5) {
                    throw new RuntimeException(
                        'Bạn chỉ được tải tối đa 5 hình ảnh.'
                    );
                }

                $uploadDirectory = __DIR__
                    . '/../../uploads/returns';

                if (
                    !is_dir($uploadDirectory) &&
                    !mkdir($uploadDirectory, 0755, true)
                ) {
                    throw new RuntimeException(
                        'Không thể tạo thư mục lưu hình ảnh.'
                    );
                }

                $allowedMimeTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                $stmtImage = $pdo->prepare("
                    INSERT INTO hinh_anh_doi_tra (
                        ma_yeu_cau_doi_tra,
                        ma_chi_tiet_yeu_cau,
                        ma_nguoi_tai_len,
                        ten_file,
                        duong_dan,
                        loai_file,
                        kich_thuoc
                    ) VALUES (
                        :ma_yeu_cau,
                        NULL,
                        :ma_nguoi_tai,
                        :ten_file,
                        :duong_dan,
                        :loai_file,
                        :kich_thuoc
                    )
                ");

                $finfo = new finfo(FILEINFO_MIME_TYPE);

                for ($i = 0; $i < $fileCount; $i++) {

                    $error = $upload['error'][$i];

                    if ($error === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }

                    if ($error !== UPLOAD_ERR_OK) {
                        throw new RuntimeException(
                            'Có hình ảnh tải lên không thành công.'
                        );
                    }

                    $tmpName = $upload['tmp_name'][$i];

                    $fileSize = (int)$upload['size'][$i];

                    if (
                        $fileSize <= 0 ||
                        $fileSize > 5 * 1024 * 1024
                    ) {
                        throw new RuntimeException(
                            'Mỗi hình ảnh không được vượt quá 5 MB.'
                        );
                    }

                    $mimeType = $finfo->file($tmpName);

                    if (!isset($allowedMimeTypes[$mimeType])) {
                        throw new RuntimeException(
                            'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.'
                        );
                    }

                    $extension = $allowedMimeTypes[$mimeType];

                    $newFileName = 'return_'
                        . $maYeuCau
                        . '_'
                        . bin2hex(random_bytes(8))
                        . '.'
                        . $extension;

                    $destination = $uploadDirectory
                        . '/'
                        . $newFileName;

                    if (!move_uploaded_file($tmpName, $destination)) {
                        throw new RuntimeException(
                            'Không thể lưu hình ảnh minh chứng.'
                        );
                    }

                    $savedFiles[] = $destination;

                    $relativePath = 'uploads/returns/' . $newFileName;

                    $stmtImage->execute([
                        ':ma_yeu_cau' => $maYeuCau,
                        ':ma_nguoi_tai' => $maNguoiDung,
                        ':ten_file' => $newFileName,
                        ':duong_dan' => $relativePath,
                        ':loai_file' => $mimeType,
                        ':kich_thuoc' => $fileSize
                    ]);
                }
            }

            // -------------------------------------------------
            // 6.7 GHI LICH SU DOI TRA BAN DAU
            // -------------------------------------------------

            $stmtHistory = $pdo->prepare("
                INSERT INTO lich_su_doi_tra (
                    ma_yeu_cau_doi_tra,
                    ma_nguoi_thuc_hien,
                    trang_thai_cu,
                    trang_thai_moi,
                    noi_dung_xu_ly,
                    ghi_chu
                ) VALUES (
                    :ma_yeu_cau,
                    :ma_nguoi_thuc_hien,
                    NULL,
                    'PENDING',
                    :noi_dung,
                    :ghi_chu
                )
            ");

            $stmtHistory->execute([
                ':ma_yeu_cau' => $maYeuCau,
                ':ma_nguoi_thuc_hien' => $maNguoiDung,
                ':noi_dung' => 'Khách hàng gửi yêu cầu đổi trả.',
                ':ghi_chu' => 'Yêu cầu được tạo từ tài khoản khách hàng.'
            ]);

            // -------------------------------------------------
            // 6.8 COMMIT
            // -------------------------------------------------

            $pdo->commit();

            header(
                'Location: '
                . rtrim(BASE_URL, '/')
                . '/modules/customers/return_create.php?success='
                . urlencode($maSoYeuCau)
            );

            exit;

        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if (!empty($savedFiles)) {
                foreach ($savedFiles as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }

            $pageError = $e->getMessage();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if (!empty($savedFiles)) {
                foreach ($savedFiles as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }

            error_log('Return create error: ' . $e->getMessage());

            $pageError = 'Không thể tạo yêu cầu đổi trả. Vui lòng thử lại sau.';
        }
    }
}

// =====================================================
// 7. LAY SAN PHAM DU DIEU KIEN DOI TRA
// =====================================================

if ($maKhachHang > 0) {

    try {
        $stmtEligible = $pdo->prepare("
            SELECT
                ctdh.ma_chi_tiet_don_hang,
                ctdh.ma_don_hang,
                ctdh.ma_san_pham,
                ctdh.ten_san_pham,
                ctdh.so_luong,
                ctdh.don_gia,
                ctdh.thanh_tien,

                dh.ma_so_don_hang,
                dh.ngay_dat,

                COALESCE((
                    SELECT SUM(ct.so_luong)
                    FROM chi_tiet_yeu_cau_doi_tra ct

                    INNER JOIN yeu_cau_doi_tra yc
                        ON ct.ma_yeu_cau_doi_tra =
                           yc.ma_yeu_cau_doi_tra

                    WHERE ct.ma_chi_tiet_don_hang =
                          ctdh.ma_chi_tiet_don_hang

                      AND yc.trang_thai NOT IN (
                          'REJECTED',
                          'CANCELLED'
                      )
                ), 0) AS so_luong_da_yeu_cau

            FROM chi_tiet_don_hang ctdh

            INNER JOIN don_hang dh
                ON ctdh.ma_don_hang = dh.ma_don_hang

            WHERE dh.ma_khach_hang = :ma_khach_hang
              AND dh.trang_thai_don_hang = 'COMPLETED'

            ORDER BY dh.ngay_dat DESC,
                     ctdh.ma_chi_tiet_don_hang DESC
        ");

        $stmtEligible->execute([
            ':ma_khach_hang' => $maKhachHang
        ]);

        $allProducts = $stmtEligible->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allProducts as $product) {

            $remaining = (int)$product['so_luong']
                - (int)$product['so_luong_da_yeu_cau'];

            if ($remaining > 0) {
                $product['so_luong_con_lai'] = $remaining;
                $eligibleProducts[] = $product;
            }
        }

    } catch (PDOException $e) {
        error_log('Return eligible products error: ' . $e->getMessage());

        $pageError = 'Không thể tải danh sách sản phẩm đủ điều kiện đổi trả.';
    }
}

// =====================================================
// 8. LAYOUT
// =====================================================

$pageTitle = 'Gửi yêu cầu đổi trả - HP COMPUTER';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<style>
.return-create-page {
    background: #f5f7fb;
    min-height: 65vh;
    padding: 35px 0 55px;
}

.return-create-card {
    background: #fff;
    border-radius: 16px;
    padding: 26px;
    box-shadow: 0 3px 18px rgba(0,0,0,.05);
}

.return-create-title {
    font-weight: 800;
    color: #212529;
}

.return-create-subtitle {
    color: #6c757d;
    font-size: 14px;
}

.return-create-card label {
    font-weight: 650;
    margin-bottom: 8px;
}

.return-create-card .form-control,
.return-create-card .form-select {
    min-height: 44px;
}

.return-product-item {
    border: 1px solid #e3e9f1;
    border-radius: 12px;
    padding: 17px;
    margin-bottom: 13px;
    transition: .2s;
}

.return-product-item.selected {
    border-color: #0d6efd;
    background: #f5f9ff;
}

.return-product-name {
    font-weight: 700;
    color: #212529;
}

.return-product-meta {
    font-size: 13px;
    color: #6c757d;
}

.return-product-item .quantity-input {
    max-width: 105px;
}

.return-instruction {
    background: #fff8e6;
    border: 1px solid #ffe3a3;
    border-radius: 10px;
    padding: 15px;
    font-size: 14px;
}

.return-success {
    background: #eaf8ef;
    border: 1px solid #b7e4c7;
    border-radius: 12px;
    padding: 22px;
}

.return-success-code {
    font-size: 21px;
    font-weight: 800;
    color: #198754;
}

.return-sidebar-step {
    display: flex;
    gap: 13px;
    margin-bottom: 22px;
}

.return-sidebar-step:last-child {
    margin-bottom: 0;
}

.return-sidebar-icon {
    color: #0d6efd;
    font-size: 23px;
}

@media (max-width: 576px) {
    .return-create-card {
        padding: 18px;
    }
}
</style>

<main class="return-create-page">

    <div class="container">

        <!-- TIEU DE -->

        <div class="mb-4">

            <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/orders.php"
               class="text-decoration-none">

                <i class="bi bi-arrow-left me-1"></i>
                Quay lại đơn hàng

            </a>

            <h2 class="return-create-title mt-3">

                <i class="bi bi-arrow-repeat text-primary me-2"></i>
                Gửi yêu cầu đổi trả

            </h2>

            <p class="return-create-subtitle mb-0">

                Chọn sản phẩm trong đơn hàng đã hoàn thành và gửi yêu cầu
                để HP Computer kiểm tra, xem xét.

            </p>

        </div>

        <!-- THANH CONG -->

        <?php if ($successCode !== ''): ?>

            <div class="return-success mb-4">

                <div class="d-flex align-items-start gap-3">

                    <i class="bi bi-check-circle-fill text-success"
                       style="font-size:32px;"></i>

                    <div>

                        <h5 class="text-success fw-bold">
                            Gửi yêu cầu đổi trả thành công!
                        </h5>

                        <p class="mb-1">
                            Mã yêu cầu của bạn:
                        </p>

                        <div class="return-success-code">
                            <?= return_create_escape($successCode) ?>
                        </div>

                        <p class="text-muted small mt-2">
                            Yêu cầu đang chờ cửa hàng kiểm tra và xác nhận.
                        </p>

                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return.php"
                           class="btn btn-success">

                            Theo dõi yêu cầu đổi trả

                        </a>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <!-- LOI -->

        <?php if ($pageError !== ''): ?>

            <div class="alert alert-danger">

                <i class="bi bi-exclamation-triangle me-2"></i>

                <?= return_create_escape($pageError) ?>

            </div>

        <?php endif; ?>

        <?php if ($maKhachHang <= 0): ?>

            <div class="alert alert-warning">

                Bạn chưa có hồ sơ khách hàng.

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/account.php"
                   class="alert-link">
                    Cập nhật hồ sơ tại đây.
                </a>

            </div>

        <?php elseif (empty($eligibleProducts)): ?>

            <div class="return-create-card text-center py-5">

                <i class="bi bi-box-seam text-secondary"
                   style="font-size:60px;"></i>

                <h5 class="fw-bold mt-3">
                    Không có sản phẩm đủ điều kiện đổi trả
                </h5>

                <p class="text-muted">
                    Hiện tại không tìm thấy sản phẩm nào thuộc đơn hàng đã hoàn thành
                    còn số lượng có thể yêu cầu đổi trả.
                </p>

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/orders.php"
                   class="btn btn-outline-primary mt-2">
                    Xem đơn hàng
                </a>

            </div>

        <?php else: ?>

            <div class="row g-4">

                <!-- FORM -->

                <div class="col-lg-8">

                    <section class="return-create-card">

                        <h5 class="fw-bold mb-4">

                            <i class="bi bi-clipboard-plus text-primary me-2"></i>
                            Thông tin yêu cầu đổi trả

                        </h5>

                        <form
                            method="POST"
                            enctype="multipart/form-data"
                            action="<?= rtrim(BASE_URL, '/') ?>/modules/customers/return_create.php"
                            id="returnCreateForm"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= return_create_escape($csrfToken) ?>"
                            >

                            <!-- LOAI YEU CAU -->

                            <div class="mb-4">

                                <label for="loai_yeu_cau">
                                    Hình thức yêu cầu
                                    <span class="text-danger">*</span>
                                </label>

                                <select
                                    class="form-select"
                                    name="loai_yeu_cau"
                                    id="loai_yeu_cau"
                                    required
                                >

                                    <option
                                        value="EXCHANGE"
                                        <?= $loaiYeuCau === 'EXCHANGE' ? 'selected' : '' ?>
                                    >
                                        Đổi sang sản phẩm khác
                                    </option>

                                    <option
                                        value="REFUND"
                                        <?= $loaiYeuCau === 'REFUND' ? 'selected' : '' ?>
                                    >
                                        Trả hàng và yêu cầu hoàn tiền
                                    </option>

                                </select>

                                <div class="form-text">
                                    Cửa hàng sẽ kiểm tra và quyết định chấp thuận
                                    yêu cầu theo tình trạng sản phẩm.
                                </div>

                            </div>

                            <!-- CHON SAN PHAM -->

                            <div class="mb-4">

                                <label class="mb-3">
                                    Sản phẩm cần đổi trả
                                    <span class="text-danger">*</span>
                                </label>

                                <p class="text-muted small">
                                    Bạn có thể chọn nhiều sản phẩm trong cùng một đơn hàng.
                                    Mỗi đơn hàng cần tạo yêu cầu riêng.
                                </p>

                                <?php foreach ($eligibleProducts as $product): ?>

                                    <?php
                                    $detailId = (int)$product['ma_chi_tiet_don_hang'];

                                    $oldQuantity = isset($selectedItems[$detailId])
                                        ? (int)$selectedItems[$detailId]
                                        : 1;

                                    $maxQuantity = (int)$product['so_luong_con_lai'];
                                    ?>

                                    <div class="return-product-item"
                                         data-product-item>

                                        <div class="d-flex align-items-start gap-3">

                                            <div class="pt-1">

                                                <input
                                                    class="form-check-input product-checkbox"
                                                    type="checkbox"
                                                    name="san_pham[<?= $detailId ?>]"
                                                    value="<?= max(1, min($oldQuantity, $maxQuantity)) ?>"
                                                    id="product_<?= $detailId ?>"
                                                    <?= isset($selectedItems[$detailId]) ? 'checked' : '' ?>
                                                >

                                            </div>

                                            <div class="flex-grow-1">

                                                <label
                                                    for="product_<?= $detailId ?>"
                                                    class="return-product-name d-block"
                                                >
                                                    <?= return_create_escape($product['ten_san_pham']) ?>
                                                </label>

                                                <div class="return-product-meta mb-2">

                                                    Đơn hàng:
                                                    <strong>
                                                        <?= return_create_escape($product['ma_so_don_hang']) ?>
                                                    </strong>

                                                    <br>

                                                    Ngày mua:
                                                    <?= date('d/m/Y', strtotime($product['ngay_dat'])) ?>

                                                    <br>

                                                    Đã mua:
                                                    <?= (int)$product['so_luong'] ?> sản phẩm

                                                    <br>

                                                    Đơn giá:
                                                    <?= return_create_money($product['don_gia']) ?>

                                                    <br>

                                                    Có thể yêu cầu:
                                                    <strong class="text-success">
                                                        <?= $maxQuantity ?> sản phẩm
                                                    </strong>

                                                </div>

                                                <div class="d-flex align-items-center gap-2 flex-wrap">

                                                    <label
                                                        for="quantity_<?= $detailId ?>"
                                                        class="mb-0 small"
                                                    >
                                                        Số lượng:
                                                    </label>

                                                    <input
                                                        type="number"
                                                        class="form-control form-control-sm quantity-input"
                                                        id="quantity_<?= $detailId ?>"
                                                        min="1"
                                                        max="<?= $maxQuantity ?>"
                                                        value="<?= max(1, min($oldQuantity, $maxQuantity)) ?>"
                                                        data-quantity
                                                        data-detail-id="<?= $detailId ?>"
                                                        <?= isset($selectedItems[$detailId]) ? '' : 'disabled' ?>
                                                    >

                                                </div>

                                            </div>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                                <div class="form-text">
                                    Số lượng đã nằm trong yêu cầu đang chờ xử lý
                                    hoặc đã được chấp thuận sẽ không thể yêu cầu lại.
                                </div>

                            </div>

                            <!-- LY DO -->

                            <div class="mb-4">

                                <label for="ly_do">
                                    Lý do đổi trả
                                    <span class="text-danger">*</span>
                                </label>

                                <select
                                    class="form-select"
                                    name="ly_do"
                                    id="ly_do"
                                    required
                                >

                                    <option value="">
                                        -- Chọn lý do --
                                    </option>

                                    <?php foreach ($allowedReasons as $key => $label): ?>

                                        <option
                                            value="<?= return_create_escape($key) ?>"
                                            <?= $lyDo === $key ? 'selected' : '' ?>
                                        >
                                            <?= return_create_escape($label) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- MO TA -->

                            <div class="mb-4">

                                <label for="mo_ta">
                                    Mô tả chi tiết
                                    <span class="text-danger">*</span>
                                </label>

                                <textarea
                                    class="form-control"
                                    name="mo_ta"
                                    id="mo_ta"
                                    rows="5"
                                    minlength="10"
                                    maxlength="5000"
                                    required
                                    placeholder="Mô tả tình trạng sản phẩm, nguyên nhân muốn đổi trả và yêu cầu của bạn..."
                                ><?= return_create_escape($moTa) ?></textarea>

                                <div class="d-flex justify-content-between mt-1">

                                    <small class="text-muted">
                                        Tối thiểu 10 ký tự.
                                    </small>

                                    <small class="text-muted">
                                        <span id="descriptionCount">0</span>/5000
                                    </small>

                                </div>

                            </div>

                            <!-- HINH ANH -->

                            <div class="mb-4">

                                <label for="hinh_anh">
                                    Hình ảnh minh chứng
                                </label>

                                <input
                                    type="file"
                                    class="form-control"
                                    name="hinh_anh[]"
                                    id="hinh_anh"
                                    accept="image/jpeg,image/png,image/webp"
                                    multiple
                                >

                                <div class="form-text">
                                    Tối đa 5 ảnh JPG, PNG hoặc WEBP.
                                    Mỗi ảnh không quá 5 MB.
                                </div>

                                <div id="imagePreview"
                                     class="d-flex flex-wrap gap-2 mt-3">
                                </div>

                            </div>

                            <!-- LUU Y -->

                            <div class="return-instruction mb-4">

                                <div class="fw-bold mb-2">

                                    <i class="bi bi-exclamation-circle text-warning me-2"></i>
                                    Lưu ý quan trọng

                                </div>

                                <ul class="mb-0 ps-3">

                                    <li>
                                        Gửi yêu cầu không đồng nghĩa với việc cửa hàng đã chấp thuận.
                                    </li>

                                    <li>
                                        Cửa hàng sẽ kiểm tra sản phẩm và điều kiện đổi trả.
                                    </li>

                                    <li>
                                        Số tiền hoàn tiền hiển thị chính thức sẽ được xác nhận sau khi kiểm tra.
                                    </li>

                                    <li>
                                        Không tự ý gửi sản phẩm về cửa hàng trước khi nhận hướng dẫn.
                                    </li>

                                </ul>

                            </div>

                            <!-- BUTTON -->

                            <div class="d-flex flex-wrap gap-2">

                                <button
                                    type="submit"
                                    class="btn btn-primary px-4"
                                >

                                    <i class="bi bi-send me-2"></i>
                                    Gửi yêu cầu đổi trả

                                </button>

                                <a
                                    href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/orders.php"
                                    class="btn btn-outline-secondary px-4"
                                >
                                    Hủy
                                </a>

                            </div>

                        </form>

                    </section>

                </div>

                <!-- HUONG DAN -->

                <div class="col-lg-4">

                    <div class="return-create-card">

                        <h5 class="fw-bold mb-4">

                            <i class="bi bi-question-circle text-primary me-2"></i>
                            Quy trình đổi trả

                        </h5>

                        <div class="return-sidebar-step">

                            <div class="return-sidebar-icon">
                                <i class="bi bi-1-circle-fill"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Gửi yêu cầu
                                </div>

                                <small class="text-muted">
                                    Khách hàng chọn sản phẩm và lý do đổi trả.
                                </small>
                            </div>

                        </div>

                        <div class="return-sidebar-step">

                            <div class="return-sidebar-icon">
                                <i class="bi bi-2-circle-fill"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Cửa hàng kiểm tra
                                </div>

                                <small class="text-muted">
                                    Nhân viên xem xét thông tin và điều kiện đổi trả.
                                </small>
                            </div>

                        </div>

                        <div class="return-sidebar-step">

                            <div class="return-sidebar-icon">
                                <i class="bi bi-3-circle-fill"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Tiếp nhận sản phẩm
                                </div>

                                <small class="text-muted">
                                    Thực hiện theo hướng dẫn sau khi yêu cầu được duyệt.
                                </small>
                            </div>

                        </div>

                        <div class="return-sidebar-step">

                            <div class="return-sidebar-icon text-success">
                                <i class="bi bi-4-circle-fill"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Hoàn tất xử lý
                                </div>

                                <small class="text-muted">
                                    Đổi sản phẩm hoặc hoàn tiền theo kết quả được duyệt.
                                </small>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        <?php endif; ?>

    </div>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('returnCreateForm');

    const description = document.getElementById('mo_ta');

    const descriptionCount = document.getElementById('descriptionCount');

    const imageInput = document.getElementById('hinh_anh');

    const imagePreview = document.getElementById('imagePreview');

    // -------------------------------------------------
    // CHON SAN PHAM VA SO LUONG
    // -------------------------------------------------

    document.querySelectorAll('[data-product-item]').forEach(function (item) {

        const checkbox = item.querySelector('.product-checkbox');

        const quantityInput = item.querySelector('[data-quantity]');

        checkbox.addEventListener('change', function () {

            quantityInput.disabled = !checkbox.checked;

            item.classList.toggle('selected', checkbox.checked);

            if (checkbox.checked) {
                quantityInput.focus();
            }

        });

        quantityInput.addEventListener('input', function () {

            const max = parseInt(quantityInput.max, 10);

            let value = parseInt(quantityInput.value, 10);

            if (!Number.isInteger(value) || value < 1) {
                return;
            }

            if (value > max) {
                quantityInput.value = max;
            }

        });

        item.classList.toggle('selected', checkbox.checked);

    });

    // -------------------------------------------------
    // CAP NHAT SO KY TU
    // -------------------------------------------------

    function updateDescriptionCount() {

        if (!description || !descriptionCount) {
            return;
        }

        descriptionCount.textContent = description.value.length;

    }

    if (description) {

        description.addEventListener(
            'input',
            updateDescriptionCount
        );

        updateDescriptionCount();

    }

    // -------------------------------------------------
    // XEM TRUOC ANH
    // -------------------------------------------------

    if (imageInput) {

        imageInput.addEventListener('change', function () {

            imagePreview.innerHTML = '';

            const files = Array.from(imageInput.files);

            if (files.length > 5) {

                alert('Bạn chỉ được tải tối đa 5 hình ảnh.');

                imageInput.value = '';

                return;
            }

            files.forEach(function (file) {

                if (!file.type.startsWith('image/')) {
                    return;
                }

                const reader = new FileReader();

                reader.onload = function (event) {

                    const image = document.createElement('img');

                    image.src = event.target.result;

                    image.style.width = '85px';
                    image.style.height = '85px';
                    image.style.objectFit = 'cover';
                    image.style.borderRadius = '9px';
                    image.style.border = '1px solid #ddd';

                    imagePreview.appendChild(image);

                };

                reader.readAsDataURL(file);

            });

        });

    }

    // -------------------------------------------------
    // KIEM TRA TRUOC KHI GUI
    // -------------------------------------------------

    if (form) {

        form.addEventListener('submit', function (event) {

            const checkedProducts = document.querySelectorAll(
                '.product-checkbox:checked'
            );

            if (checkedProducts.length === 0) {

                event.preventDefault();

                alert('Vui lòng chọn ít nhất một sản phẩm cần đổi trả.');

                return;
            }

            const selectedFiles = imageInput
                ? Array.from(imageInput.files)
                : [];

            if (selectedFiles.length > 5) {

                event.preventDefault();

                alert('Bạn chỉ được tải tối đa 5 hình ảnh.');

                return;
            }

            for (const file of selectedFiles) {

                if (file.size > 5 * 1024 * 1024) {

                    event.preventDefault();

                    alert('Mỗi hình ảnh không được vượt quá 5 MB.');

                    return;
                }

                if (![
                    'image/jpeg',
                    'image/png',
                    'image/webp'
                ].includes(file.type)) {

                    event.preventDefault();

                    alert('Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.');

                    return;
                }

            }

            if (!confirm(
                'Bạn có chắc chắn muốn gửi yêu cầu đổi trả này không?'
            )) {

                event.preventDefault();

            }

        });

    }

});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
