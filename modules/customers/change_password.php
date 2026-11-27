<?php
// =====================================================
// HP COMPUTER - CUSTOMER CHANGE PASSWORD
// FILE: modules/customers/change_password.php
// CHUC NANG: DOI MAT KHAU KHACH HANG
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

$customerBase = rtrim(BASE_URL, '/');

// =====================================================
// 1. KIEM TRA DANG NHAP
// =====================================================

if (
    empty($_SESSION['ma_nguoi_dung']) ||
    (int)($_SESSION['ma_vai_tro'] ?? 0) !== 6
) {
    header('Location: ' . $customerBase . '/login.php');
    exit;
}

$maNguoiDung = (int)$_SESSION['ma_nguoi_dung'];

// Kiểm tra tài khoản còn hoạt động
$stmt = $pdo->prepare("
    SELECT trang_thai
    FROM nguoi_dung
    WHERE ma_nguoi_dung = :ma_nguoi_dung
    LIMIT 1
");

$stmt->execute([
    'ma_nguoi_dung' => $maNguoiDung
]);

$accountStatus = $stmt->fetchColumn();

if ($accountStatus !== 'ACTIVE') {
    session_unset();
    session_destroy();

    header('Location: ' . $customerBase . '/login.php');
    exit;
}

// =====================================================
// 2. CSRF TOKEN
// =====================================================

if (empty($_SESSION['customer_change_password_csrf'])) {
    $_SESSION['customer_change_password_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['customer_change_password_csrf'];

$errors = [];
$successMessage = '';

if (isset($_GET['changed']) && $_GET['changed'] === '1') {
    $successMessage = 'Đổi mật khẩu thành công!';
}

// =====================================================
// 3. XU LY FORM DOI MAT KHAU
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        empty($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Kiểm tra dữ liệu đầu vào
        if ($currentPassword === '') {
            $errors[] = 'Vui lòng nhập mật khẩu hiện tại.';
        }

        if ($newPassword === '') {
            $errors[] = 'Vui lòng nhập mật khẩu mới.';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
        }

        if ($confirmPassword === '') {
            $errors[] = 'Vui lòng xác nhận mật khẩu mới.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'Mật khẩu xác nhận không khớp.';
        }

        if (
            $currentPassword !== '' &&
            $newPassword !== '' &&
            $currentPassword === $newPassword
        ) {
            $errors[] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        }

        // -------------------------------------------------
        // KIEM TRA MAT KHAU HIEN TAI
        // -------------------------------------------------

        if (empty($errors)) {

            try {

                $stmt = $pdo->prepare("
                    SELECT mat_khau
                    FROM nguoi_dung
                    WHERE ma_nguoi_dung = :ma_nguoi_dung
                      AND trang_thai = 'ACTIVE'
                    LIMIT 1
                ");

                $stmt->execute([
                    'ma_nguoi_dung' => $maNguoiDung
                ]);

                $storedPassword = $stmt->fetchColumn();

                if ($storedPassword === false || $storedPassword === '') {

                    $errors[] = 'Không tìm thấy thông tin tài khoản.';

                } else {

                    // Hỗ trợ cả mật khẩu đã hash và dữ liệu mật khẩu cũ
                    // chưa được mã hóa (tương thích với login hiện tại).
                    $isPasswordCorrect = password_verify(
                        $currentPassword,
                        $storedPassword
                    );

                    if (
                        !$isPasswordCorrect &&
                        hash_equals((string)$storedPassword, $currentPassword)
                    ) {
                        $isPasswordCorrect = true;
                    }

                    if (!$isPasswordCorrect) {

                        $errors[] = 'Mật khẩu hiện tại không chính xác.';

                    } else {

                        // -------------------------------------------------
                        // CAP NHAT MAT KHAU MOI
                        // -------------------------------------------------

                        $newPasswordHash = password_hash(
                            $newPassword,
                            PASSWORD_DEFAULT
                        );

                        if ($newPasswordHash === false) {

                            $errors[] = 'Không thể mã hóa mật khẩu mới.';

                        } else {

                            $stmt = $pdo->prepare("
                                UPDATE nguoi_dung
                                SET mat_khau = :mat_khau
                                WHERE ma_nguoi_dung = :ma_nguoi_dung
                                  AND trang_thai = 'ACTIVE'
                            ");

                            $stmt->execute([
                                'mat_khau' => $newPasswordHash,
                                'ma_nguoi_dung' => $maNguoiDung
                            ]);

                            if ($stmt->rowCount() === 1) {

                                // Làm mới CSRF token sau khi đổi mật khẩu
                                $_SESSION['customer_change_password_csrf']
                                    = bin2hex(random_bytes(32));

                                header('Location: change_password.php?changed=1');
                                exit;

                            } else {

                                $errors[] = 'Không thể cập nhật mật khẩu. Vui lòng thử lại.';
                            }
                        }
                    }
                }

            } catch (PDOException $e) {

                $errors[] = 'Đã xảy ra lỗi hệ thống. Vui lòng thử lại sau.';
            }
        }
    }
}

// =====================================================
// 4. LAY THONG TIN KHACH HANG
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        ma_nguoi_dung,
        ten_dang_nhap,
        ho_ten
    FROM nguoi_dung
    WHERE ma_nguoi_dung = :ma_nguoi_dung
    LIMIT 1
");

$stmt->execute([
    'ma_nguoi_dung' => $maNguoiDung
]);

$account = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$account) {
    session_unset();
    session_destroy();

    header('Location: ' . $customerBase . '/login.php');
    exit;
}

// =====================================================
// 5. HIEN THI GIAO DIEN
// =====================================================

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/navbar.php';
?>

<main class="container py-5">

    <div class="mb-4">
        <h2 class="fw-bold">
            <i class="bi bi-shield-lock me-2"></i>
            Đổi mật khẩu
        </h2>

        <p class="text-muted mb-0">
            Cập nhật mật khẩu để bảo vệ tài khoản HP Computer của bạn.
        </p>
    </div>

    <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i>

            <?= htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8') ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Đóng">
            </button>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                Không thể đổi mật khẩu:
            </strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($errors as $error): ?>
                    <li>
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">

        <div class="col-lg-7 col-xl-6">

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">
                        <i class="bi bi-key me-2"></i>
                        Thông tin đổi mật khẩu
                    </h5>
                </div>

                <div class="card-body p-4">

                    <div class="mb-4">
                        <div class="text-muted small">
                            Tài khoản
                        </div>

                        <div class="fw-semibold">
                            <?= htmlspecialchars(
                                $account['ten_dang_nhap'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </div>

                        <div class="text-muted small mt-1">
                            <?= htmlspecialchars(
                                $account['ho_ten'] ?? '',
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </div>
                    </div>

                    <form method="POST" action="change_password.php">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= htmlspecialchars(
                                   $csrfToken,
                                   ENT_QUOTES,
                                   'UTF-8'
                               ) ?>">

                        <div class="mb-3">

                            <label class="form-label fw-semibold">
                                Mật khẩu hiện tại
                                <span class="text-danger">*</span>
                            </label>

                            <input type="password"
                                   name="current_password"
                                   class="form-control"
                                   autocomplete="current-password"
                                   required>

                        </div>

                        <div class="mb-3">

                            <label class="form-label fw-semibold">
                                Mật khẩu mới
                                <span class="text-danger">*</span>
                            </label>

                            <input type="password"
                                   name="new_password"
                                   class="form-control"
                                   minlength="8"
                                   autocomplete="new-password"
                                   required>

                            <small class="text-muted">
                                Mật khẩu mới phải có ít nhất 8 ký tự.
                            </small>

                        </div>

                        <div class="mb-4">

                            <label class="form-label fw-semibold">
                                Xác nhận mật khẩu mới
                                <span class="text-danger">*</span>
                            </label>

                            <input type="password"
                                   name="confirm_password"
                                   class="form-control"
                                   minlength="8"
                                   autocomplete="new-password"
                                   required>

                        </div>

                        <div class="d-flex flex-wrap gap-2">

                            <button type="submit" class="btn btn-warning">
                                <i class="bi bi-shield-check me-1"></i>
                                Xác nhận đổi mật khẩu
                            </button>

                            <a href="<?= $customerBase ?>/modules/customers/account.php"
                               class="btn btn-outline-secondary">
                                <i class="bi bi-arrow-left me-1"></i>
                                Quay lại tài khoản
                            </a>

                        </div>

                    </form>

                </div>
            </div>

            <div class="alert alert-info mt-4">
                <i class="bi bi-info-circle me-2"></i>

                Không chia sẻ mật khẩu của bạn với người khác.
                Hãy sử dụng mật khẩu mới có độ dài tối thiểu 8 ký tự.
            </div>

        </div>

    </div>

</main>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
