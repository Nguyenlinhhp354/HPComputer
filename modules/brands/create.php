<?php
// =====================================================
// HP COMPUTER
// FILE: modules/brands/create.php
// CHUC NANG: THEM THUONG HIEU
// =====================================================

require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('brands.create');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. KHOI TAO DU LIEU
// =====================================================

$tenThuongHieu = '';
$moTa = '';
$errors = [];

// Khoi tao CSRF token neu chua co
if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// =====================================================
// 2. XU LY KHI GUI FORM
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tenThuongHieu = trim($_POST['ten_thuong_hieu'] ?? '');
    $moTa = trim($_POST['mo_ta'] ?? '');

    // Kiem tra CSRF
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    }

    // Kiem tra ten thuong hieu
    if ($tenThuongHieu === '') {
        $errors[] = 'Vui lòng nhập tên thương hiệu.';
    } elseif (mb_strlen($tenThuongHieu, 'UTF-8') > 150) {
        $errors[] = 'Tên thương hiệu không được vượt quá 150 ký tự.';
    }

    // Kiem tra mo ta
    if (mb_strlen($moTa, 'UTF-8') > 10000) {
        $errors[] = 'Mô tả quá dài.';
    }

    // Neu khong co loi thi tien hanh luu
    if (empty($errors)) {

        try {

            // Kiem tra ten thuong hieu da ton tai
            $sqlCheck = "
                SELECT ma_thuong_hieu
                FROM thuong_hieu
                WHERE ten_thuong_hieu = :ten_thuong_hieu
                LIMIT 1
            ";

            $stmtCheck = $pdo->prepare($sqlCheck);

            $stmtCheck->execute([
                ':ten_thuong_hieu' => $tenThuongHieu
            ]);

            if ($stmtCheck->fetch()) {

                $errors[] = 'Tên thương hiệu đã tồn tại trong hệ thống.';

            } else {

                // Them thuong hieu moi
                $sqlInsert = "
                    INSERT INTO thuong_hieu (
                        ten_thuong_hieu,
                        mo_ta,
                        trang_thai
                    )
                    VALUES (
                        :ten_thuong_hieu,
                        :mo_ta,
                        'ACTIVE'
                    )
                ";

                $stmtInsert = $pdo->prepare($sqlInsert);

                $stmtInsert->execute([
                    ':ten_thuong_hieu' => $tenThuongHieu,
                    ':mo_ta' => $moTa !== '' ? $moTa : null
                ]);

                $_SESSION['brand_message'] =
                    'Thêm thương hiệu thành công.';

                header('Location: ' . $baseUrl . '/brands.php');
                exit;
            }

        } catch (PDOException $e) {

            error_log('[HPComputer Brand Create] ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = 'Tên thương hiệu đã tồn tại. Vui lòng kiểm tra lại.';
            } else {
                $errors[] = 'Không thể thêm thương hiệu. Vui lòng thử lại sau.';
            }
        }
    }
}
?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->
    <div class="mb-4">

        <div class="d-flex align-items-center gap-2 mb-2">

            <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php"
               class="btn btn-outline-secondary btn-sm">

                <i class="bi bi-arrow-left"></i>
                Quay lại

            </a>

            <span class="text-muted">/</span>

            <span class="text-muted">Quản lý thương hiệu</span>

        </div>

        <h3 class="mb-1">
            <i class="bi bi-plus-circle me-2"></i>
            Thêm thương hiệu
        </h3>

        <p class="text-muted mb-0">
            Nhập thông tin để thêm thương hiệu mới vào hệ thống.
        </p>

    </div>


    <!-- HIEN THI LOI -->
    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger" role="alert">

            <div class="fw-bold mb-2">
                <i class="bi bi-exclamation-triangle me-1"></i>
                Không thể thêm thương hiệu
            </div>

            <ul class="mb-0">

                <?php foreach ($errors as $error): ?>

                    <li>
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <!-- FORM THEM THUONG HIEU -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">
                <i class="bi bi-info-circle me-2"></i>
                Thông tin thương hiệu
            </h5>

        </div>


        <div class="card-body">

            <form method="POST"
                  action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php?action=create">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >


                <!-- TEN THUONG HIEU -->
                <div class="mb-4">

                    <label for="ten_thuong_hieu" class="form-label fw-semibold">

                        Tên thương hiệu
                        <span class="text-danger">*</span>

                    </label>

                    <input
                        type="text"
                        class="form-control"
                        id="ten_thuong_hieu"
                        name="ten_thuong_hieu"
                        maxlength="150"
                        placeholder="Ví dụ: ASUS, MSI, Dell, HP..."
                        value="<?= htmlspecialchars($tenThuongHieu, ENT_QUOTES, 'UTF-8') ?>"
                        required
                        autofocus
                    >

                    <div class="form-text">
                        Tên thương hiệu không được để trống và không được trùng với thương hiệu đã có.
                    </div>

                </div>


                <!-- MO TA -->
                <div class="mb-4">

                    <label for="mo_ta" class="form-label fw-semibold">
                        Mô tả
                    </label>

                    <textarea
                        class="form-control"
                        id="mo_ta"
                        name="mo_ta"
                        rows="5"
                        placeholder="Nhập thông tin mô tả về thương hiệu..."
                    ><?= htmlspecialchars($moTa, ENT_QUOTES, 'UTF-8') ?></textarea>

                    <div class="form-text">
                        Có thể bỏ trống nếu chưa có thông tin mô tả.
                    </div>

                </div>


                <!-- TRANG THAI -->
                <div class="mb-4">

                    <label class="form-label fw-semibold">
                        Trạng thái
                    </label>

                    <div>

                        <span class="badge bg-success">
                            Đang hoạt động
                        </span>

                        <div class="form-text">
                            Thương hiệu mới được tạo sẽ mặc định ở trạng thái đang hoạt động.
                        </div>

                    </div>

                </div>


                <!-- BUTTON -->
                <div class="d-flex flex-wrap gap-2 border-top pt-3">

                    <button type="submit" class="btn btn-primary">

                        <i class="bi bi-save me-1"></i>
                        Lưu thương hiệu

                    </button>

                    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php"
                       class="btn btn-outline-secondary">

                        <i class="bi bi-x-circle me-1"></i>
                        Hủy

                    </a>

                </div>

            </form>

        </div>

    </div>

</div>
