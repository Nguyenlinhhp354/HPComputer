<?php
// =====================================================
// HP COMPUTER
// FILE: modules/users/reset_password.php
// CHUC NANG: DAT LAI MAT KHAU TAI KHOAN
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';

// Chi Admin duoc phep dat lai mat khau
if ((int) ($_SESSION['ma_vai_tro'] ?? 0) !== 1) {
    http_response_code(403);
    exit('Ban khong co quyen thuc hien chuc nang nay.');
}

// Khoi tao CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ham escape du lieu
$escape = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};

// Lay ID tai khoan
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/users.php?error=invalidid');
    exit;
}

// Lay thong tin tai khoan
$stmt = $pdo->prepare("
    SELECT
        nd.ma_nguoi_dung,
        nd.ten_dang_nhap,
        nd.ho_ten,
        nd.ma_vai_tro,
        nd.trang_thai,
        vt.ten_vai_tro
    FROM nguoi_dung nd
    INNER JOIN vai_tro vt
        ON nd.ma_vai_tro = vt.ma_vai_tro
    WHERE nd.ma_nguoi_dung = :id
    LIMIT 1
");

$stmt->execute([':id' => $id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: ' . BASE_URL . '/users.php?error=notfound');
    exit;
}

// Khong gioi han vai tro: Admin co the reset mat khau ca Khach hang

$errors = [];

// Xu ly form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kiem tra CSRF
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $errors[] = 'Phien lam viec khong hop le. Vui long tai lai trang.';
    }

    // Lay mat khau moi
    $matKhauMoi = isset($_POST['mat_khau_moi']) && is_string($_POST['mat_khau_moi'])
        ? $_POST['mat_khau_moi']
        : '';

    $xacNhanMatKhau = isset($_POST['xac_nhan_mat_khau']) && is_string($_POST['xac_nhan_mat_khau'])
        ? $_POST['xac_nhan_mat_khau']
        : '';

    // Kiem tra do dai mat khau
    if (strlen($matKhauMoi) < 8) {
        $errors[] = 'Mat khau moi phai co it nhat 8 ky tu.';
    } elseif (strlen($matKhauMoi) > 255) {
        $errors[] = 'Mat khau moi qua dai.';
    }

    // Kiem tra xac nhan mat khau
    if ($matKhauMoi !== $xacNhanMatKhau) {
        $errors[] = 'Xac nhan mat khau khong khop.';
    }

    // Cap nhat mat khau
    if (empty($errors)) {
        try {
            // Ma hoa mat khau truoc khi luu vao database
            $hashedPassword = password_hash($matKhauMoi, PASSWORD_DEFAULT);

            if ($hashedPassword === false) {
                throw new RuntimeException('Khong the ma hoa mat khau.');
            }

            $update = $pdo->prepare("
                UPDATE nguoi_dung
                SET mat_khau = :mat_khau
                WHERE ma_nguoi_dung = :id
            ");

            $update->execute([
                ':mat_khau' => $hashedPassword,
                ':id' => $id
            ]);

            // Tao CSRF token moi
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . BASE_URL . '/users.php?password_reset=1');
            exit;

        } catch (RuntimeException $e) {
            error_log($e->getMessage());
            $errors[] = 'Khong the ma hoa mat khau. Vui long thu lai.';

        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = 'Khong the dat lai mat khau. Vui long thu lai.';
        }
    }
}

// Tieu de trang
$pageTitle = 'Đặt lại mật khẩu';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/navbar.php';
?>

<div class="admin-layout">

    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="container-fluid py-4">

            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h4 class="mb-1">Đặt lại mật khẩu</h4>
                    <p class="text-muted mb-0">
                        Cấp mật khẩu mới cho tài khoản người dùng.
                    </p>
                </div>

                <a href="<?= $escape(BASE_URL) ?>/users.php"
                   class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>
                    Quay lại
                </a>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <strong>Không thể đặt lại mật khẩu:</strong>

                    <ul class="mb-0 mt-2">
                        <?php foreach ($errors as $error): ?>
                            <li><?= $escape($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-white py-3">
                    <h5 class="mb-0">Thông tin tài khoản</h5>
                </div>

                <div class="card-body">

                    <div class="row mb-3">

                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted">
                                Tên đăng nhập
                            </label>

                            <input type="text"
                                   class="form-control"
                                   value="<?= $escape($user['ten_dang_nhap']) ?>"
                                   disabled>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted">
                                Họ và tên
                            </label>

                            <input type="text"
                                   class="form-control"
                                   value="<?= $escape($user['ho_ten']) ?>"
                                   disabled>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted">
                                Vai trò
                            </label>

                            <input type="text"
                                   class="form-control"
                                   value="<?= $escape($user['ten_vai_tro']) ?>"
                                   disabled>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label text-muted">
                                Trạng thái
                            </label>

                            <input type="text"
                                   class="form-control"
                                   value="<?= $escape($user['trang_thai']) ?>"
                                   disabled>
                        </div>

                    </div>

                    <hr>

                    <form method="POST"
                          action="<?= $escape(BASE_URL) ?>/modules/users/reset_password.php?id=<?= (int) $id ?>">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= $escape($_SESSION['csrf_token']) ?>">

                        <div class="mb-3">

                            <label class="form-label">
                                Mật khẩu mới
                                <span class="text-danger">*</span>
                            </label>

                            <input type="password"
                                   name="mat_khau_moi"
                                   class="form-control"
                                   minlength="8"
                                   maxlength="255"
                                   autocomplete="new-password"
                                   required>

                            <div class="form-text">
                                Mật khẩu phải có ít nhất 8 ký tự.
                            </div>

                        </div>

                        <div class="mb-3">

                            <label class="form-label">
                                Xác nhận mật khẩu mới
                                <span class="text-danger">*</span>
                            </label>

                            <input type="password"
                                   name="xac_nhan_mat_khau"
                                   class="form-control"
                                   minlength="8"
                                   maxlength="255"
                                   autocomplete="new-password"
                                   required>

                        </div>

                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle me-1"></i>
                            Mật khẩu hiện tại sẽ được thay thế sau khi lưu.
                            Người dùng cần sử dụng mật khẩu mới để đăng nhập.
                        </div>

                        <div class="d-flex justify-content-end gap-2">

                            <a href="<?= $escape(BASE_URL) ?>/users.php"
                               class="btn btn-outline-secondary">
                                Hủy
                            </a>

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-key me-1"></i>
                                Xác nhận đổi mật khẩu
                            </button>

                        </div>

                    </form>

                </div>
            </div>

        </div>

    </main>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
