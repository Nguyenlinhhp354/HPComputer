<?php
// =====================================================
// HP COMPUTER
// FILE: modules/brands/edit.php
// CHUC NANG: CAP NHAT THONG TIN THUONG HIEU
// =====================================================

require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('brands.edit');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. LAY MA THUONG HIEU
// =====================================================

$maThuongHieu = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$maThuongHieu || $maThuongHieu <= 0) {
    $_SESSION['brand_error'] = 'Mã thương hiệu không hợp lệ.';

    header('Location: ' . $baseUrl . '/brands.php');
    exit;
}

// =====================================================
// 2. LAY THONG TIN THUONG HIEU
// =====================================================

try {

    $sql = "
        SELECT
            ma_thuong_hieu,
            ten_thuong_hieu,
            mo_ta,
            trang_thai,
            ngay_tao
        FROM thuong_hieu
        WHERE ma_thuong_hieu = :ma_thuong_hieu
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':ma_thuong_hieu' => $maThuongHieu
    ]);

    $brand = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$brand) {

        $_SESSION['brand_error'] = 'Không tìm thấy thương hiệu cần cập nhật.';

        header('Location: ' . $baseUrl . '/brands.php');
        exit;
    }

} catch (PDOException $e) {

    error_log('[HPComputer Brand Edit] ' . $e->getMessage());

    http_response_code(500);
    exit('Không thể tải thông tin thương hiệu.');
}

// =====================================================
// 3. KHOI TAO DU LIEU FORM
// =====================================================

$tenThuongHieu = $brand['ten_thuong_hieu'];
$moTa = $brand['mo_ta'] ?? '';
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
// 4. XU LY KHI GUI FORM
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

    // =================================================
    // 5. CAP NHAT DATABASE
    // =================================================

    if (empty($errors)) {

        try {

            // Kiem tra ten trung voi thuong hieu khac
            $sqlCheck = "
                SELECT ma_thuong_hieu
                FROM thuong_hieu
                WHERE ten_thuong_hieu = :ten_thuong_hieu
                  AND ma_thuong_hieu <> :ma_thuong_hieu
                LIMIT 1
            ";

            $stmtCheck = $pdo->prepare($sqlCheck);

            $stmtCheck->execute([
                ':ten_thuong_hieu' => $tenThuongHieu,
                ':ma_thuong_hieu' => $maThuongHieu
            ]);

            if ($stmtCheck->fetch()) {

                $errors[] = 'Tên thương hiệu đã được sử dụng bởi một thương hiệu khác.';

            } else {

                // Cap nhat thong tin
                $sqlUpdate = "
                    UPDATE thuong_hieu
                    SET
                        ten_thuong_hieu = :ten_thuong_hieu,
                        mo_ta = :mo_ta
                    WHERE ma_thuong_hieu = :ma_thuong_hieu
                ";

                $stmtUpdate = $pdo->prepare($sqlUpdate);

                $stmtUpdate->execute([
                    ':ten_thuong_hieu' => $tenThuongHieu,
                    ':mo_ta' => $moTa !== '' ? $moTa : null,
                    ':ma_thuong_hieu' => $maThuongHieu
                ]);

                $_SESSION['brand_message'] =
                    'Cập nhật thương hiệu thành công.';

                header('Location: ' . $baseUrl . '/brands.php');
                exit;
            }

        } catch (PDOException $e) {

            error_log('[HPComputer Brand Update] ' . $e->getMessage());

            if ($e->getCode() === '23000') {

                $errors[] = 'Tên thương hiệu đã tồn tại. Vui lòng kiểm tra lại.';

            } else {

                $errors[] = 'Không thể cập nhật thương hiệu. Vui lòng thử lại sau.';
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

            <i class="bi bi-pencil-square me-2"></i>
            Cập nhật thương hiệu

        </h3>

        <p class="text-muted mb-0">
            Chỉnh sửa thông tin thương hiệu trong hệ thống.
        </p>

    </div>


    <!-- THONG BAO LOI -->
    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger" role="alert">

            <div class="fw-bold mb-2">

                <i class="bi bi-exclamation-triangle me-1"></i>
                Không thể cập nhật thương hiệu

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


    <!-- FORM CAP NHAT -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">

                <i class="bi bi-info-circle me-2"></i>
                Thông tin thương hiệu

            </h5>

        </div>


        <div class="card-body">

            <form
                method="POST"
                action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php?action=edit&id=<?= (int) $maThuongHieu ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                >


                <!-- MA THUONG HIEU -->
                <div class="mb-3">

                    <label class="form-label fw-semibold">
                        Mã thương hiệu
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        value="<?= (int) $brand['ma_thuong_hieu'] ?>"
                        readonly
                    >

                    <div class="form-text">
                        Mã thương hiệu được hệ thống tự động tạo và không thể thay đổi.
                    </div>

                </div>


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
                        value="<?= htmlspecialchars($tenThuongHieu, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Nhập tên thương hiệu..."
                        required
                        autofocus
                    >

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
                        placeholder="Nhập mô tả thương hiệu..."
                    ><?= htmlspecialchars($moTa, ENT_QUOTES, 'UTF-8') ?></textarea>

                </div>


                <!-- TRANG THAI -->
                <div class="mb-4">

                    <label class="form-label fw-semibold">
                        Trạng thái hiện tại
                    </label>

                    <div>

                        <?php if ($brand['trang_thai'] === 'ACTIVE'): ?>

                            <span class="badge bg-success">
                                Đang hoạt động
                            </span>

                        <?php else: ?>

                            <span class="badge bg-secondary">
                                Ngừng hoạt động
                            </span>

                        <?php endif; ?>

                    </div>

                    <div class="form-text">
                        Trạng thái sẽ được quản lý bằng chức năng riêng, không thay đổi tại biểu mẫu này.
                    </div>

                </div>


                <!-- BUTTON -->
                <div class="d-flex flex-wrap gap-2 border-top pt-3">

                    <button type="submit" class="btn btn-primary">

                        <i class="bi bi-save me-1"></i>
                        Lưu thay đổi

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
