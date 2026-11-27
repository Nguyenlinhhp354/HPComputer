<?php
// =====================================================
// HP COMPUTER
// FILE: modules/categories/create.php
// CHUC NANG: THEM DANH MUC CHA VA DANH MUC CON
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('categories.create');

$baseUrl = rtrim(BASE_URL, '/');

$errors = [];

$formData = [
    'ten_danh_muc' => '',
    'ma_danh_muc_cha' => '',
    'mo_ta' => ''
];

// =====================================================
// 1. KHOI TAO CSRF TOKEN
// =====================================================

if (
    empty($_SESSION['category_csrf_token'])
    || !is_string($_SESSION['category_csrf_token'])
) {
    $_SESSION['category_csrf_token'] = bin2hex(random_bytes(32));
}

// =====================================================
// 2. LAY DANH SACH DANH MUC CHA
// =====================================================

try {
    $stmt = $pdo->query("
        SELECT ma_danh_muc, ten_danh_muc
        FROM danh_muc
        WHERE trang_thai = 'ACTIVE'
        ORDER BY ten_danh_muc ASC
    ");

    $parentCategories = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log('[HPComputer Category Create] ' . $e->getMessage());
    $parentCategories = [];
    $errors[] = 'Không thể tải danh sách danh mục cha.';
}

// =====================================================
// 3. XU LY FORM
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $formData['ten_danh_muc'] = trim(
        is_string($_POST['ten_danh_muc'] ?? null)
            ? $_POST['ten_danh_muc']
            : ''
    );

    $formData['ma_danh_muc_cha'] = trim(
        is_string($_POST['ma_danh_muc_cha'] ?? null)
            ? $_POST['ma_danh_muc_cha']
            : ''
    );

    $formData['mo_ta'] = trim(
        is_string($_POST['mo_ta'] ?? null)
            ? $_POST['mo_ta']
            : ''
    );

    $submittedToken = $_POST['csrf_token'] ?? '';

    // Kiểm tra CSRF
    if (
        !is_string($submittedToken)
        || !isset($_SESSION['category_csrf_token'])
        || !is_string($_SESSION['category_csrf_token'])
        || !hash_equals($_SESSION['category_csrf_token'], $submittedToken)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    }

    // Kiểm tra tên danh mục
    if ($formData['ten_danh_muc'] === '') {
        $errors[] = 'Vui lòng nhập tên danh mục.';
    } elseif (mb_strlen($formData['ten_danh_muc'], 'UTF-8') > 150) {
        $errors[] = 'Tên danh mục không được vượt quá 150 ký tự.';
    }

    // Kiểm tra mô tả
    if (mb_strlen($formData['mo_ta'], 'UTF-8') > 10000) {
        $errors[] = 'Mô tả không được vượt quá 10.000 ký tự.';
    }

    // Kiểm tra danh mục cha
    $parentId = null;

    if ($formData['ma_danh_muc_cha'] !== '') {

        if (!ctype_digit($formData['ma_danh_muc_cha'])) {
            $errors[] = 'Danh mục cha không hợp lệ.';
        } else {
            $parentId = (int)$formData['ma_danh_muc_cha'];

            if ($parentId <= 0) {
                $errors[] = 'Danh mục cha không hợp lệ.';
            } else {
                $stmtParent = $pdo->prepare("
                    SELECT ma_danh_muc
                    FROM danh_muc
                    WHERE ma_danh_muc = :id
                      AND trang_thai = 'ACTIVE'
                    LIMIT 1
                ");

                $stmtParent->execute([':id' => $parentId]);

                if (!$stmtParent->fetchColumn()) {
                    $errors[] = 'Danh mục cha không tồn tại hoặc đã ngừng hoạt động.';
                }
            }
        }
    }

    // Kiểm tra tên trùng
    if ($formData['ten_danh_muc'] !== '') {

        $stmtDuplicate = $pdo->prepare("
            SELECT COUNT(*)
            FROM danh_muc
            WHERE ten_danh_muc = :ten
        ");

        $stmtDuplicate->execute([
            ':ten' => $formData['ten_danh_muc']
        ]);

        if ((int)$stmtDuplicate->fetchColumn() > 0) {
            $errors[] = 'Tên danh mục đã tồn tại trong hệ thống.';
        }
    }

    // =================================================
    // 4. THEM DANH MUC
    // =================================================

    if (empty($errors)) {

        try {
            $stmtInsert = $pdo->prepare("
                INSERT INTO danh_muc (
                    ten_danh_muc,
                    ma_danh_muc_cha,
                    mo_ta,
                    trang_thai
                ) VALUES (
                    :ten,
                    :cha,
                    :mo_ta,
                    'ACTIVE'
                )
            ");

            $stmtInsert->bindValue(
                ':ten',
                $formData['ten_danh_muc'],
                PDO::PARAM_STR
            );

            if ($parentId === null) {
                $stmtInsert->bindValue(':cha', null, PDO::PARAM_NULL);
            } else {
                $stmtInsert->bindValue(':cha', $parentId, PDO::PARAM_INT);
            }

            $stmtInsert->bindValue(
                ':mo_ta',
                $formData['mo_ta'] !== '' ? $formData['mo_ta'] : null,
                $formData['mo_ta'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL
            );

            $stmtInsert->execute();

            $_SESSION['category_message'] = 'Thêm danh mục thành công.';
            $_SESSION['category_csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . $baseUrl . '/categories.php');
            exit;

        } catch (PDOException $e) {

            error_log('[HPComputer Category Insert] ' . $e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = 'Tên danh mục đã tồn tại hoặc dữ liệu liên kết không hợp lệ.';
            } else {
                $errors[] = 'Không thể thêm danh mục. Vui lòng thử lại.';
            }
        }
    }
}

// =====================================================
// 5. HAM ESCAPE
// =====================================================

if (!function_exists('categoryCreateEscape')) {
    function categoryCreateEscape($value)
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

?>

<div class="page-heading">

    <div>
        <h1>Thêm danh mục</h1>
        <p>Tạo danh mục cha hoặc danh mục con cho sản phẩm.</p>
    </div>

    <a href="<?= categoryCreateEscape($baseUrl) ?>/categories.php"
       class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i>
        Quay lại
    </a>

</div>

<?php if (!empty($errors)): ?>

    <div class="alert alert-danger">
        <strong>Không thể thêm danh mục:</strong>

        <ul class="mb-0 mt-2">
            <?php foreach ($errors as $error): ?>
                <li><?= categoryCreateEscape($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

<?php endif; ?>

<div class="content-card">

    <div class="content-card-header">
        <h5>Thông tin danh mục</h5>
    </div>

    <form method="POST"
          action="<?= categoryCreateEscape($baseUrl) ?>/categories.php?action=create">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= categoryCreateEscape($_SESSION['category_csrf_token']) ?>"
        >

        <div class="mb-3">

            <label for="ten_danh_muc" class="form-label">
                Tên danh mục <span class="text-danger">*</span>
            </label>

            <input
                type="text"
                id="ten_danh_muc"
                name="ten_danh_muc"
                class="form-control"
                maxlength="150"
                required
                value="<?= categoryCreateEscape($formData['ten_danh_muc']) ?>"
                placeholder="Ví dụ: Laptop, Máy tính để bàn..."
            >

        </div>

        <div class="mb-3">

            <label for="ma_danh_muc_cha" class="form-label">
                Danh mục cha
            </label>

            <select
                name="ma_danh_muc_cha"
                id="ma_danh_muc_cha"
                class="form-select"
            >

                <option value="">-- Tạo danh mục gốc --</option>

                <?php foreach ($parentCategories as $parent): ?>

                    <option
                        value="<?= (int)$parent['ma_danh_muc'] ?>"
                        <?= $formData['ma_danh_muc_cha'] === (string)$parent['ma_danh_muc'] ? 'selected' : '' ?>
                    >
                        <?= categoryCreateEscape($parent['ten_danh_muc']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <div class="form-text">
                Không chọn danh mục cha nếu bạn muốn tạo một danh mục gốc.
            </div>

        </div>

        <div class="mb-3">

            <label for="mo_ta" class="form-label">
                Mô tả
            </label>

            <textarea
                name="mo_ta"
                id="mo_ta"
                class="form-control"
                rows="4"
                maxlength="10000"
                placeholder="Nhập mô tả cho danh mục..."
            ><?= categoryCreateEscape($formData['mo_ta']) ?></textarea>

        </div>

        <div class="alert alert-info">
            <i class="bi bi-info-circle me-1"></i>
            Danh mục mới sẽ được tạo ở trạng thái đang hoạt động.
        </div>

        <div class="d-flex gap-2">

            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i>
                Lưu danh mục
            </button>

            <a href="<?= categoryCreateEscape($baseUrl) ?>/categories.php"
               class="btn btn-secondary">
                Hủy
            </a>

        </div>

    </form>

</div>
