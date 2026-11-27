<?php
// =====================================================
// HP COMPUTER
// FILE: modules/users/change_password.php
// CHUC NANG: DOI MAT KHAU CA NHAN
// DOI TUONG: ADMIN, NHAN VIEN, KHACH HANG
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

// =====================================================
// HAM HO TRO
// =====================================================

$escape = static function ($value) {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
};

// =====================================================
// KIEM TRA NGUOI DUNG DANG NHAP
// =====================================================

$userId = (int) ($_SESSION['ma_nguoi_dung'] ?? 0);

if ($userId <= 0) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// =====================================================
// KHOI TAO CSRF TOKEN
// =====================================================

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// =====================================================
// LAY THONG TIN TAI KHOAN TU DATABASE
// KHONG CHI TIN TU SESSION
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        ma_nguoi_dung,
        ma_vai_tro,
        ten_dang_nhap,
        ho_ten,
        mat_khau,
        trang_thai
    FROM nguoi_dung
    WHERE ma_nguoi_dung = :id
    LIMIT 1
");

$stmt->execute([
    ':id' => $userId
]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();

    header('Location: ' . BASE_URL . '/login.php?error=account');
    exit;
}

// =====================================================
// KIEM TRA VAI TRO DUOC PHEP DOI MAT KHAU
// =====================================================

$allowedRoles = [1, 3, 4, 5, 6];

$maVaiTro = (int) $user['ma_vai_tro'];

if (!in_array($maVaiTro, $allowedRoles, true)) {
    http_response_code(403);
    exit('Bạn không có quyền sử dụng chức năng này.');
}

// =====================================================
// KIEM TRA TRANG THAI TAI KHOAN
// =====================================================

if (strtoupper((string) $user['trang_thai']) !== 'ACTIVE') {
    http_response_code(403);
    exit('Tài khoản của bạn hiện không hoạt động.');
}

// =====================================================
// KHOI TAO DU LIEU
// =====================================================

$errors = [];
$success = '';

$matKhauHienTai = '';
$matKhauMoi = '';
$xacNhanMatKhau = '';

// =====================================================
// THONG BAO SAU KHI DOI MAT KHAU
// =====================================================

if (
    isset($_GET['changed']) &&
    $_GET['changed'] === '1'
) {
    $success = 'Đổi mật khẩu thành công. Mật khẩu mới đã được cập nhật.';
}

// =====================================================
// XU LY FORM DOI MAT KHAU
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // -------------------------------------------------
    // KIEM TRA CSRF
    // -------------------------------------------------

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    }

    // -------------------------------------------------
    // LAY DU LIEU FORM
    // -------------------------------------------------

    $matKhauHienTai = (
        isset($_POST['mat_khau_hien_tai']) &&
        is_string($_POST['mat_khau_hien_tai'])
    ) ? $_POST['mat_khau_hien_tai'] : '';

    $matKhauMoi = (
        isset($_POST['mat_khau_moi']) &&
        is_string($_POST['mat_khau_moi'])
    ) ? $_POST['mat_khau_moi'] : '';

    $xacNhanMatKhau = (
        isset($_POST['xac_nhan_mat_khau']) &&
        is_string($_POST['xac_nhan_mat_khau'])
    ) ? $_POST['xac_nhan_mat_khau'] : '';

    // -------------------------------------------------
    // KIEM TRA DU LIEU
    // -------------------------------------------------

    if ($matKhauHienTai === '') {
        $errors[] = 'Vui lòng nhập mật khẩu hiện tại.';
    }

    if ($matKhauMoi === '') {
        $errors[] = 'Vui lòng nhập mật khẩu mới.';
    } elseif (strlen($matKhauMoi) < 8) {
        $errors[] = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
    } elseif (strlen($matKhauMoi) > 4096) {
        $errors[] = 'Mật khẩu mới quá dài.';
    }

    if ($xacNhanMatKhau === '') {
        $errors[] = 'Vui lòng xác nhận mật khẩu mới.';
    } elseif ($matKhauMoi !== $xacNhanMatKhau) {
        $errors[] = 'Mật khẩu xác nhận không khớp.';
    }

    // -------------------------------------------------
    // KIEM TRA MAT KHAU HIEN TAI
    // HO TRO HASH VA MAT KHAU CU DANG VAN BAN
    // -------------------------------------------------

    if (
        empty($errors) &&
        $matKhauHienTai !== ''
    ) {
        $storedPassword = (string) $user['mat_khau'];

        $passwordInfo = password_get_info($storedPassword);

        if (!empty($passwordInfo['algo'])) {

            // Tai khoan da su dung password_hash
            $passwordValid = password_verify(
                $matKhauHienTai,
                $storedPassword
            );

        } else {

            // Tuong thich tai khoan cu luu mat khau dang van ban
            $passwordValid = hash_equals(
                $storedPassword,
                $matKhauHienTai
            );
        }

        if (!$passwordValid) {
            $errors[] = 'Mật khẩu hiện tại không chính xác.';
        }
    }

    // -------------------------------------------------
    // KHONG CHO PHEP DAT LAI CHINH MAT KHAU CU
    // -------------------------------------------------

    if (empty($errors)) {

        $passwordInfo = password_get_info(
            (string) $user['mat_khau']
        );

        if (!empty($passwordInfo['algo'])) {

            $samePassword = password_verify(
                $matKhauMoi,
                (string) $user['mat_khau']
            );

        } else {

            $samePassword = hash_equals(
                (string) $user['mat_khau'],
                $matKhauMoi
            );
        }

        if ($samePassword) {
            $errors[] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        }
    }

    // -------------------------------------------------
    // CAP NHAT MAT KHAU
    // -------------------------------------------------

    if (empty($errors)) {

        try {

            // Ma hoa mat khau moi
            $newPasswordHash = password_hash(
                $matKhauMoi,
                PASSWORD_DEFAULT
            );

            if ($newPasswordHash === false) {
                throw new RuntimeException(
                    'Không thể mã hóa mật khẩu mới.'
                );
            }

            // Cap nhat mat khau cho chinh tai khoan dang nhap
            $update = $pdo->prepare("
                UPDATE nguoi_dung
                SET mat_khau = :mat_khau
                WHERE ma_nguoi_dung = :id
            ");

            $update->execute([
                ':mat_khau' => $newPasswordHash,
                ':id' => $userId
            ]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException(
                    'Không thể cập nhật mật khẩu. Vui lòng thử lại.'
                );
            }

            // Tao CSRF token moi
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            // Chuyen huong theo PRG de tranh gui lai form
            header(
                'Location: ' .
                BASE_URL .
                '/modules/users/change_password.php?changed=1'
            );

            exit;

        } catch (Throwable $e) {

            error_log(
                'HPComputer - Change password error: ' .
                $e->getMessage()
            );

            $errors[] = 'Đổi mật khẩu thất bại. Vui lòng thử lại sau.';
        }
    }
}

// =====================================================
// THONG TIN GIAO DIEN
// =====================================================

$pageTitle = 'Đổi mật khẩu cá nhân';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/navbar.php';

?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="container-fluid py-4">

            <!-- TIEU DE -->
            <div class="d-flex justify-content-between align-items-center mb-4">

                <div>
                    <h4 class="mb-1">
                        <i class="bi bi-key me-2"></i>
                        Đổi mật khẩu
                    </h4>

                    <p class="text-muted mb-0">
                        Thay đổi mật khẩu đăng nhập của tài khoản cá nhân.
                    </p>
                </div>

                <?php if ($maVaiTro === 6): ?>

                    <a href="<?= $escape(BASE_URL) ?>/modules/customers/index.php"
                       class="btn btn-outline-secondary">

                        <i class="bi bi-arrow-left me-1"></i>
                        Quay lại

                    </a>

                <?php else: ?>

                    <a href="<?= $escape(BASE_URL) ?>/index.php"
                       class="btn btn-outline-secondary">

                        <i class="bi bi-arrow-left me-1"></i>
                        Quay lại

                    </a>

                <?php endif; ?>

            </div>

            <!-- THONG BAO THANH CONG -->
            <?php if ($success !== ''): ?>

                <div class="alert alert-success alert-dismissible fade show"
                     role="alert">

                    <i class="bi bi-check-circle-fill me-2"></i>

                    <strong>Thành công!</strong>
                    <?= $escape($success) ?>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                            aria-label="Đóng">
                    </button>

                </div>

            <?php endif; ?>

            <!-- THONG BAO LOI -->
            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger alert-dismissible fade show"
                     role="alert">

                    <strong>
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        Không thể đổi mật khẩu:
                    </strong>

                    <ul class="mb-0 mt-2">

                        <?php foreach ($errors as $error): ?>

                            <li><?= $escape($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="alert"
                            aria-label="Đóng">
                    </button>

                </div>

            <?php endif; ?>

            <div class="row">

                <div class="col-lg-8 col-xl-7">

                    <div class="card border-0 shadow-sm">

                        <div class="card-header bg-white py-3">

                            <h5 class="mb-0">
                                <i class="bi bi-shield-lock me-2"></i>
                                Thông tin đổi mật khẩu
                            </h5>

                        </div>

                        <div class="card-body p-4">

                            <!-- THONG TIN TAI KHOAN -->
                            <div class="mb-4 p-3 rounded bg-light">

                                <div class="row">

                                    <div class="col-md-6 mb-2 mb-md-0">

                                        <small class="text-muted d-block">
                                            Tài khoản
                                        </small>

                                        <strong>
                                            <?= $escape($user['ten_dang_nhap']) ?>
                                        </strong>

                                    </div>

                                    <div class="col-md-6">

                                        <small class="text-muted d-block">
                                            Họ và tên
                                        </small>

                                        <strong>
                                            <?= $escape($user['ho_ten']) ?>
                                        </strong>

                                    </div>

                                </div>

                            </div>

                            <!-- FORM DOI MAT KHAU -->
                            <form method="POST"
                                  action="<?= $escape(BASE_URL) ?>/modules/users/change_password.php"
                                  autocomplete="off">

                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= $escape($_SESSION['csrf_token']) ?>">

                                <!-- MAT KHAU HIEN TAI -->
                                <div class="mb-3">

                                    <label class="form-label">
                                        Mật khẩu hiện tại
                                        <span class="text-danger">*</span>
                                    </label>

                                    <input
                                        type="password"
                                        name="mat_khau_hien_tai"
                                        class="form-control"
                                        placeholder="Nhập mật khẩu hiện tại"
                                        autocomplete="current-password"
                                        maxlength="4096"
                                        required
                                    >

                                </div>

                                <!-- MAT KHAU MOI -->
                                <div class="mb-3">

                                    <label class="form-label">
                                        Mật khẩu mới
                                        <span class="text-danger">*</span>
                                    </label>

                                    <input
                                        type="password"
                                        name="mat_khau_moi"
                                        class="form-control"
                                        placeholder="Nhập mật khẩu mới"
                                        minlength="8"
                                        maxlength="4096"
                                        autocomplete="new-password"
                                        required
                                    >

                                    <small class="text-muted">
                                        Mật khẩu mới phải có ít nhất 8 ký tự.
                                    </small>

                                </div>

                                <!-- XAC NHAN MAT KHAU -->
                                <div class="mb-4">

                                    <label class="form-label">
                                        Xác nhận mật khẩu mới
                                        <span class="text-danger">*</span>
                                    </label>

                                    <input
                                        type="password"
                                        name="xac_nhan_mat_khau"
                                        class="form-control"
                                        placeholder="Nhập lại mật khẩu mới"
                                        minlength="8"
                                        maxlength="4096"
                                        autocomplete="new-password"
                                        required
                                    >

                                </div>

                                <hr>

                                <div class="d-flex justify-content-end gap-2">

                                    <?php if ($maVaiTro === 6): ?>

                                        <a href="<?= $escape(BASE_URL) ?>/modules/customers/index.php"
                                           class="btn btn-outline-secondary">
                                            Hủy
                                        </a>

                                    <?php else: ?>

                                        <a href="<?= $escape(BASE_URL) ?>/index.php"
                                           class="btn btn-outline-secondary">
                                            Hủy
                                        </a>

                                    <?php endif; ?>

                                    <button type="submit"
                                            class="btn btn-primary">

                                        <i class="bi bi-save me-1"></i>
                                        Cập nhật mật khẩu

                                    </button>

                                </div>

                            </form>

                        </div>

                    </div>

                </div>

                <!-- HUONG DAN -->
                <div class="col-lg-4 col-xl-5 mt-4 mt-lg-0">

                    <div class="card border-0 shadow-sm">

                        <div class="card-header bg-white py-3">

                            <h5 class="mb-0">
                                <i class="bi bi-info-circle me-2"></i>
                                Lưu ý bảo mật
                            </h5>

                        </div>

                        <div class="card-body">

                            <div class="d-flex mb-3">

                                <i class="bi bi-check-circle-fill text-success me-2 mt-1"></i>

                                <div>
                                    <strong>Nhập đúng mật khẩu hiện tại</strong>

                                    <p class="text-muted small mb-0">
                                        Hệ thống kiểm tra mật khẩu hiện tại trước khi cho phép thay đổi.
                                    </p>
                                </div>

                            </div>

                            <div class="d-flex mb-3">

                                <i class="bi bi-check-circle-fill text-success me-2 mt-1"></i>

                                <div>
                                    <strong>Sử dụng mật khẩu đủ mạnh</strong>

                                    <p class="text-muted small mb-0">
                                        Mật khẩu mới phải có ít nhất 8 ký tự.
                                    </p>
                                </div>

                            </div>

                            <div class="d-flex mb-3">

                                <i class="bi bi-check-circle-fill text-success me-2 mt-1"></i>

                                <div>
                                    <strong>Xác nhận chính xác mật khẩu</strong>

                                    <p class="text-muted small mb-0">
                                        Hai lần nhập mật khẩu mới phải giống nhau.
                                    </p>
                                </div>

                            </div>

                            <div class="d-flex">

                                <i class="bi bi-shield-lock-fill text-primary me-2 mt-1"></i>

                                <div>
                                    <strong>Bảo vệ mật khẩu</strong>

                                    <p class="text-muted small mb-0">
                                        Mật khẩu mới được mã hóa trước khi lưu vào cơ sở dữ liệu.
                                    </p>
                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
