<?php
// =====================================================
// HP COMPUTER - CUSTOMER WARRANTY CREATE
// FILE: modules/customers/warranty_create.php
// CHUC NANG: KHACH HANG GUI YEU CAU BAO HANH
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

if (!function_exists('warranty_create_escape')) {
    function warranty_create_escape($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('warranty_create_format_money')) {
    function warranty_create_format_money($value): string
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
// 4. LAY MA KHACH HANG
// =====================================================

$maKhachHang = 0;
$pageError = '';
$successCode = trim($_GET['success'] ?? '');
$selectedDetailId = 0;
$moTaLoi = '';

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
    error_log('Warranty create customer error: ' . $e->getMessage());

    $pageError = 'Không thể tải thông tin khách hàng.';
}

// =====================================================
// 5. XU LY GUI YEU CAU BAO HANH
// =====================================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $pageError === ''
) {
    $selectedDetailId = (int)($_POST['ma_chi_tiet_don_hang'] ?? 0);
    $moTaLoi = trim($_POST['mo_ta_loi'] ?? '');

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $pageError = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';

    } elseif ($maKhachHang <= 0) {
        $pageError = 'Không tìm thấy hồ sơ khách hàng của bạn.';

    } elseif ($selectedDetailId <= 0) {
        $pageError = 'Vui lòng chọn sản phẩm cần bảo hành.';

    } elseif ($moTaLoi === '') {
        $pageError = 'Vui lòng nhập mô tả tình trạng lỗi của sản phẩm.';

    } elseif (mb_strlen($moTaLoi, 'UTF-8') < 10) {
        $pageError = 'Mô tả lỗi cần có ít nhất 10 ký tự.';

    } elseif (mb_strlen($moTaLoi, 'UTF-8') > 5000) {
        $pageError = 'Mô tả lỗi không được vượt quá 5000 ký tự.';

    } else {
        try {
            $pdo->beginTransaction();

            // -------------------------------------------------
            // 5.1 KIEM TRA SAN PHAM CO THUOC KHACH HANG KHONG
            // -------------------------------------------------

            $stmtProduct = $pdo->prepare("
                SELECT
                    ctdh.ma_chi_tiet_don_hang,
                    ctdh.ma_don_hang,
                    ctdh.ma_san_pham,
                    ctdh.ten_san_pham,
                    ctdh.so_luong,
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
                  AND dh.ma_khach_hang = :ma_khach_hang
                  AND dh.trang_thai_don_hang = 'COMPLETED'
                  AND ctdh.thoi_han_bao_hanh > 0

                LIMIT 1
                FOR UPDATE
            ");

            $stmtProduct->execute([
                ':ma_chi_tiet' => $selectedDetailId,
                ':ma_khach_hang' => $maKhachHang
            ]);

            $product = $stmtProduct->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new RuntimeException(
                    'Sản phẩm không hợp lệ hoặc không đủ điều kiện bảo hành.'
                );
            }

            // -------------------------------------------------
            // 5.2 KIEM TRA THOI HAN BAO HANH
            // -------------------------------------------------

            $today = new DateTimeImmutable('today');

            $warrantyEndDate = new DateTimeImmutable(
                $product['ngay_ket_thuc_bao_hanh']
            );

            if ($warrantyEndDate < $today) {
                throw new RuntimeException(
                    'Sản phẩm đã hết thời hạn bảo hành.'
                );
            }

            // -------------------------------------------------
            // 5.3 KIEM TRA PHIEU BAO HANH DA TON TAI
            // -------------------------------------------------

            $stmtExisting = $pdo->prepare("
                SELECT ma_so_phieu
                FROM phieu_bao_hanh
                WHERE ma_don_hang = :ma_don_hang
                  AND ma_san_pham = :ma_san_pham
                LIMIT 1
            ");

            $stmtExisting->execute([
                ':ma_don_hang' => (int)$product['ma_don_hang'],
                ':ma_san_pham' => (int)$product['ma_san_pham']
            ]);

            $existingWarranty = $stmtExisting->fetch(PDO::FETCH_ASSOC);

            if ($existingWarranty) {
                throw new RuntimeException(
                    'Sản phẩm này đã có phiếu bảo hành với mã '
                    . $existingWarranty['ma_so_phieu']
                    . '. Bạn vui lòng theo dõi phiếu hiện có.'
                );
            }

            // -------------------------------------------------
            // 5.4 TAO MA PHIEU BAO HANH
            // -------------------------------------------------

            $maSoPhieu = 'HPBH'
                . date('YmdHis')
                . strtoupper(bin2hex(random_bytes(3)));

            // -------------------------------------------------
            // 5.5 TAO PHIEU BAO HANH
            // -------------------------------------------------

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
                    trang_thai
                ) VALUES (
                    :ma_don_hang,
                    :ma_khach_hang,
                    :ma_san_pham,
                    NULL,
                    :ma_so_phieu,
                    :ngay_mua,
                    :ngay_bat_dau,
                    :ngay_ket_thuc,
                    :mo_ta_loi,
                    'RECEIVED'
                )
            ");

            $stmtInsert->execute([
                ':ma_don_hang' => (int)$product['ma_don_hang'],
                ':ma_khach_hang' => $maKhachHang,
                ':ma_san_pham' => (int)$product['ma_san_pham'],
                ':ma_so_phieu' => $maSoPhieu,
                ':ngay_mua' => $product['ngay_mua'],
                ':ngay_bat_dau' => $product['ngay_mua'],
                ':ngay_ket_thuc' => $product['ngay_ket_thuc_bao_hanh'],
                ':mo_ta_loi' => $moTaLoi
            ]);

            $maPhieuBaoHanh = (int)$pdo->lastInsertId();

            // -------------------------------------------------
            // 5.6 GHI LICH SU BAO HANH BAN DAU
            // -------------------------------------------------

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
                ':ma_phieu' => $maPhieuBaoHanh,
                ':ma_nguoi_thuc_hien' => $maNguoiDung,
                ':noi_dung' => 'Khách hàng gửi yêu cầu bảo hành.',
                ':ghi_chu' => 'Yêu cầu được tạo từ tài khoản khách hàng.'
            ]);

            // -------------------------------------------------
            // 5.7 HOAN TAT GIAO DICH
            // -------------------------------------------------

            $pdo->commit();

            // Chuyen huong de tranh gui lai form khi refresh
            header(
                'Location: '
                . rtrim(BASE_URL, '/')
                . '/modules/customers/warranty_create.php?success='
                . urlencode($maSoPhieu)
            );

            exit;

        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $pageError = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('Warranty create database error: ' . $e->getMessage());

            $pageError = 'Không thể tạo yêu cầu bảo hành. Vui lòng thử lại sau.';
        }
    }
}

// =====================================================
// 6. LAY DANH SACH SAN PHAM DU DIEU KIEN BAO HANH
// =====================================================

$eligibleProducts = [];

if ($maKhachHang > 0 ) {
    try {
        $stmtEligible = $pdo->prepare("
            SELECT
                ctdh.ma_chi_tiet_don_hang,
                ctdh.ma_don_hang,
                ctdh.ma_san_pham,
                ctdh.ten_san_pham,
                ctdh.so_luong,
                ctdh.don_gia,
                ctdh.thoi_han_bao_hanh,

                dh.ma_so_don_hang,
                dh.ngay_dat,

                DATE(dh.ngay_dat) AS ngay_mua,

                DATE_ADD(
                    DATE(dh.ngay_dat),
                    INTERVAL ctdh.thoi_han_bao_hanh MONTH
                ) AS ngay_ket_thuc_bao_hanh

            FROM chi_tiet_don_hang ctdh

            INNER JOIN don_hang dh
                ON ctdh.ma_don_hang = dh.ma_don_hang

            WHERE dh.ma_khach_hang = :ma_khach_hang
              AND dh.trang_thai_don_hang = 'COMPLETED'
              AND ctdh.thoi_han_bao_hanh > 0
              AND DATE_ADD(
                    DATE(dh.ngay_dat),
                    INTERVAL ctdh.thoi_han_bao_hanh MONTH
                  ) >= CURDATE()

              AND NOT EXISTS (
                    SELECT 1
                    FROM phieu_bao_hanh pbh
                    WHERE pbh.ma_don_hang = ctdh.ma_don_hang
                      AND pbh.ma_san_pham = ctdh.ma_san_pham
              )

            ORDER BY dh.ngay_dat DESC,
                     ctdh.ma_chi_tiet_don_hang DESC
        ");

        $stmtEligible->execute([
            ':ma_khach_hang' => $maKhachHang
        ]);

        $eligibleProducts = $stmtEligible->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        error_log('Warranty eligible products error: ' . $e->getMessage());

        $pageError = 'Không thể tải danh sách sản phẩm đủ điều kiện bảo hành.';
    }
}

// =====================================================
// 7. LAY THONG TIN HIEN THI
// =====================================================

$pageTitle = 'Gửi yêu cầu bảo hành - HP COMPUTER';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<style>
.warranty-create-page {
    background: #f5f7fb;
    min-height: 65vh;
    padding: 35px 0 55px;
}

.warranty-create-card {
    background: #fff;
    border-radius: 16px;
    padding: 28px;
    box-shadow: 0 3px 18px rgba(0,0,0,.05);
}

.warranty-create-title {
    font-weight: 800;
    color: #212529;
}

.warranty-create-subtitle {
    color: #6c757d;
    font-size: 14px;
}

.warranty-create-card label {
    font-weight: 650;
    margin-bottom: 8px;
}

.warranty-create-card .form-control,
.warranty-create-card .form-select {
    min-height: 45px;
}

.warranty-product-info {
    background: #f8faff;
    border: 1px solid #e2eaf7;
    border-radius: 12px;
    padding: 18px;
}

.warranty-info-item {
    margin-bottom: 12px;
}

.warranty-info-item:last-child {
    margin-bottom: 0;
}

.warranty-info-label {
    color: #6c757d;
    font-size: 13px;
}

.warranty-info-value {
    font-weight: 700;
    color: #212529;
}

.warranty-instruction {
    background: #fff8e6;
    border: 1px solid #ffe3a3;
    border-radius: 10px;
    padding: 15px;
    font-size: 14px;
}

.warranty-success {
    background: #eaf8ef;
    border: 1px solid #b7e4c7;
    border-radius: 12px;
    padding: 22px;
}

.warranty-success-code {
    font-size: 20px;
    font-weight: 800;
    color: #198754;
}

@media (max-width: 576px) {
    .warranty-create-card {
        padding: 18px;
    }
}
</style>

<main class="warranty-create-page">

    <div class="container">

        <!-- TIEU DE -->
        <div class="mb-4">

            <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
               class="text-decoration-none">

                <i class="bi bi-arrow-left me-1"></i>
                Quay lại danh sách bảo hành

            </a>

            <h2 class="warranty-create-title mt-3">

                <i class="bi bi-shield-plus text-primary me-2"></i>
                Gửi yêu cầu bảo hành

            </h2>

            <p class="warranty-create-subtitle mb-0">

                Vui lòng chọn sản phẩm đã mua và mô tả rõ tình trạng lỗi.

            </p>

        </div>

        <!-- THONG BAO THANH CONG -->
        <?php if ($successCode !== ''): ?>

            <div class="warranty-success mb-4">

                <div class="d-flex align-items-start gap-3">

                    <i class="bi bi-check-circle-fill text-success"
                       style="font-size: 32px;"></i>

                    <div>

                        <h5 class="text-success fw-bold">
                            Gửi yêu cầu bảo hành thành công!
                        </h5>

                        <p class="mb-1">
                            Mã phiếu bảo hành của bạn:
                        </p>

                        <div class="warranty-success-code">

                            <?= warranty_create_escape($successCode) ?>

                        </div>

                        <p class="text-muted small mt-2 mb-3">
                            Hãy lưu lại mã phiếu để thuận tiện theo dõi quá trình xử lý.
                        </p>

                        <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
                           class="btn btn-success">

                            Xem danh sách phiếu bảo hành

                        </a>

                    </div>

                </div>

            </div>

        <?php endif; ?>

        <!-- THONG BAO LOI -->
        <?php if ($pageError !== ''): ?>

            <div class="alert alert-danger">

                <i class="bi bi-exclamation-triangle me-2"></i>

                <?= warranty_create_escape($pageError) ?>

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

            <div class="warranty-create-card text-center py-5">

                <i class="bi bi-shield-check text-secondary"
                   style="font-size: 65px;"></i>

                <h5 class="fw-bold mt-3">
                    Không có sản phẩm đủ điều kiện bảo hành
                </h5>

                <p class="text-muted">
                    Hiện tại không tìm thấy sản phẩm nào thuộc đơn hàng đã hoàn thành,
                    còn thời hạn bảo hành và chưa có phiếu bảo hành.
                </p>

                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
                   class="btn btn-outline-primary mt-2">

                    Quay lại danh sách bảo hành

                </a>

            </div>

        <?php else: ?>

            <div class="row g-4">

                <!-- FORM GUI YEU CAU -->
                <div class="col-lg-8">

                    <section class="warranty-create-card">

                        <h5 class="fw-bold mb-4">

                            <i class="bi bi-clipboard-plus text-primary me-2"></i>
                            Thông tin yêu cầu

                        </h5>

                        <form method="POST"
                              action="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty_create.php">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= warranty_create_escape($csrfToken) ?>"
                            >

                            <!-- CHON SAN PHAM -->
                            <div class="mb-4">

                                <label for="ma_chi_tiet_don_hang">

                                    Sản phẩm cần bảo hành
                                    <span class="text-danger">*</span>

                                </label>

                                <select
                                    class="form-select"
                                    id="ma_chi_tiet_don_hang"
                                    name="ma_chi_tiet_don_hang"
                                    required>

                                    <option value="">
                                        -- Chọn sản phẩm --
                                    </option>

                                    <?php foreach ($eligibleProducts as $product): ?>

                                        <option
                                            value="<?= (int)$product['ma_chi_tiet_don_hang'] ?>"
                                            data-order="<?= warranty_create_escape($product['ma_so_don_hang']) ?>"
                                            data-purchase="<?= warranty_create_escape(date('d/m/Y', strtotime($product['ngay_mua']))) ?>"
                                            data-warranty="<?= (int)$product['thoi_han_bao_hanh'] ?>"
                                            data-expiry="<?= warranty_create_escape(date('d/m/Y', strtotime($product['ngay_ket_thuc_bao_hanh']))) ?>"
                                            data-quantity="<?= (int)$product['so_luong'] ?>"
                                            data-price="<?= warranty_create_escape(warranty_create_format_money($product['don_gia'])) ?>"
                                            <?= $selectedDetailId === (int)$product['ma_chi_tiet_don_hang'] ? 'selected' : '' ?>
                                        >

                                            <?= warranty_create_escape($product['ten_san_pham']) ?>
                                            -
                                            Đơn hàng <?= warranty_create_escape($product['ma_so_don_hang']) ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <div class="form-text">
                                    Chỉ hiển thị sản phẩm còn thời hạn bảo hành và chưa có phiếu bảo hành.
                                </div>

                            </div>

                            <!-- THONG TIN SAN PHAM -->
                            <div class="warranty-product-info mb-4"
                                 id="warrantyProductInfo"
                                 style="display:none;">

                                <h6 class="fw-bold mb-3">

                                    <i class="bi bi-info-circle text-primary me-2"></i>
                                    Thông tin bảo hành

                                </h6>

                                <div class="row g-3">

                                    <div class="col-sm-6">

                                        <div class="warranty-info-item">

                                            <div class="warranty-info-label">
                                                Mã đơn hàng
                                            </div>

                                            <div class="warranty-info-value"
                                                 id="infoOrder"></div>

                                        </div>

                                    </div>

                                    <div class="col-sm-6">

                                        <div class="warranty-info-item">

                                            <div class="warranty-info-label">
                                                Ngày mua
                                            </div>

                                            <div class="warranty-info-value"
                                                 id="infoPurchase"></div>

                                        </div>

                                    </div>

                                    <div class="col-sm-6">

                                        <div class="warranty-info-item">

                                            <div class="warranty-info-label">
                                                Thời hạn bảo hành
                                            </div>

                                            <div class="warranty-info-value"
                                                 id="infoDuration"></div>

                                        </div>

                                    </div>

                                    <div class="col-sm-6">

                                        <div class="warranty-info-item">

                                            <div class="warranty-info-label">
                                                Ngày hết hạn
                                            </div>

                                            <div class="warranty-info-value text-success"
                                                 id="infoExpiry"></div>

                                        </div>

                                    </div>

                                    <div class="col-sm-6">

                                        <div class="warranty-info-item">

                                            <div class="warranty-info-label">
                                                Số lượng đã mua
                                            </div>

                                            <div class="warranty-info-value"
                                                 id="infoQuantity"></div>

                                        </div>

                                    </div>

                                    <div class="col-sm-6">

                                        <div class="warranty-info-item">

                                            <div class="warranty-info-label">
                                                Đơn giá khi mua
                                            </div>

                                            <div class="warranty-info-value"
                                                 id="infoPrice"></div>

                                        </div>

                                    </div>

                                </div>

                            </div>

                            <!-- MO TA LOI -->
                            <div class="mb-4">

                                <label for="mo_ta_loi">

                                    Mô tả tình trạng lỗi
                                    <span class="text-danger">*</span>

                                </label>

                                <textarea
                                    class="form-control"
                                    id="mo_ta_loi"
                                    name="mo_ta_loi"
                                    rows="6"
                                    minlength="10"
                                    maxlength="5000"
                                    required
                                    placeholder="Ví dụ: Máy tính không khởi động được, đèn nguồn vẫn sáng nhưng màn hình không hiển thị..."><?= warranty_create_escape($moTaLoi) ?></textarea>

                                <div class="d-flex justify-content-between mt-1">

                                    <small class="text-muted">
                                        Mô tả tối thiểu 10 ký tự.
                                    </small>

                                    <small class="text-muted">
                                        <span id="descriptionCount">0</span>/5000
                                    </small>

                                </div>

                            </div>

                            <!-- LUU Y -->
                            <div class="warranty-instruction mb-4">

                                <div class="fw-bold mb-2">

                                    <i class="bi bi-exclamation-circle text-warning me-2"></i>
                                    Lưu ý khi gửi yêu cầu

                                </div>

                                <ul class="mb-0 ps-3">

                                    <li>
                                        Cung cấp mô tả lỗi chính xác và đầy đủ.
                                    </li>

                                    <li>
                                        Bộ phận kỹ thuật sẽ tiếp nhận và kiểm tra yêu cầu.
                                    </li>

                                    <li>
                                        Trạng thái ban đầu của phiếu là Đã tiếp nhận.
                                    </li>

                                    <li>
                                        Việc gửi yêu cầu không đồng nghĩa với việc lỗi đã được xác nhận thuộc phạm vi bảo hành.
                                    </li>

                                </ul>

                            </div>

                            <!-- BUTTON -->
                            <div class="d-flex flex-wrap gap-2">

                                <button type="submit"
                                        class="btn btn-primary px-4">

                                    <i class="bi bi-send me-2"></i>
                                    Gửi yêu cầu bảo hành

                                </button>

                                <a href="<?= rtrim(BASE_URL, '/') ?>/modules/customers/warranty.php"
                                   class="btn btn-outline-secondary px-4">

                                    Hủy

                                </a>

                            </div>

                        </form>

                    </section>

                </div>

                <!-- HUONG DAN -->
                <div class="col-lg-4">

                    <div class="warranty-create-card">

                        <h5 class="fw-bold mb-3">

                            <i class="bi bi-question-circle text-primary me-2"></i>
                            Quy trình bảo hành

                        </h5>

                        <div class="d-flex gap-3 mb-4">

                            <div class="text-primary">
                                <i class="bi bi-1-circle-fill fs-4"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Gửi yêu cầu
                                </div>

                                <small class="text-muted">
                                    Khách hàng chọn sản phẩm và mô tả lỗi.
                                </small>
                            </div>

                        </div>

                        <div class="d-flex gap-3 mb-4">

                            <div class="text-primary">
                                <i class="bi bi-2-circle-fill fs-4"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Tiếp nhận và kiểm tra
                                </div>

                                <small class="text-muted">
                                    Nhân viên kỹ thuật kiểm tra tình trạng sản phẩm.
                                </small>
                            </div>

                        </div>

                        <div class="d-flex gap-3 mb-4">

                            <div class="text-primary">
                                <i class="bi bi-3-circle-fill fs-4"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Xử lý bảo hành
                                </div>

                                <small class="text-muted">
                                    Sửa chữa hoặc xử lý theo kết quả kiểm tra.
                                </small>
                            </div>

                        </div>

                        <div class="d-flex gap-3">

                            <div class="text-success">
                                <i class="bi bi-4-circle-fill fs-4"></i>
                            </div>

                            <div>
                                <div class="fw-bold">
                                    Hoàn thành
                                </div>

                                <small class="text-muted">
                                    Khách hàng theo dõi kết quả và nhận lại sản phẩm.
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

    const productSelect = document.getElementById(
        'ma_chi_tiet_don_hang'
    );

    const productInfo = document.getElementById(
        'warrantyProductInfo'
    );

    const description = document.getElementById(
        'mo_ta_loi'
    );

    const descriptionCount = document.getElementById(
        'descriptionCount'
    );

    function updateProductInfo() {

        if (!productSelect || !productInfo) {
            return;
        }

        const option = productSelect.options[
            productSelect.selectedIndex
        ];

        if (!option || !option.value) {
            productInfo.style.display = 'none';
            return;
        }

        document.getElementById('infoOrder').textContent =
            option.dataset.order || '';

        document.getElementById('infoPurchase').textContent =
            option.dataset.purchase || '';

        document.getElementById('infoDuration').textContent =
            (option.dataset.warranty || '0') + ' tháng';

        document.getElementById('infoExpiry').textContent =
            option.dataset.expiry || '';

        document.getElementById('infoQuantity').textContent =
            option.dataset.quantity || '0';

        document.getElementById('infoPrice').textContent =
            option.dataset.price || '';

        productInfo.style.display = 'block';
    }

    function updateDescriptionCount() {

        if (!description || !descriptionCount) {
            return;
        }

        descriptionCount.textContent =
            description.value.length;
    }

    if (productSelect) {
        productSelect.addEventListener(
            'change',
            updateProductInfo
        );

        updateProductInfo();
    }

    if (description) {
        description.addEventListener(
            'input',
            updateDescriptionCount
        );

        updateDescriptionCount();
    }

});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
