<?php
// =====================================================
// HP COMPUTER
// FILE: modules/categories/edit.php
// CHUC NANG: SUA DANH MUC
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('categories.edit');

$baseUrl = rtrim(BASE_URL, '/');
$errors = [];

if (
    empty($_SESSION['category_csrf_token'])
    || !is_string($_SESSION['category_csrf_token'])
) {
    $_SESSION['category_csrf_token'] = bin2hex(random_bytes(32));
}

// =====================================================
// 1. KIEM TRA MA DANH MUC
// =====================================================

$idRaw = $_GET['id'] ?? '';

if (
    !is_string($idRaw)
    || !ctype_digit($idRaw)
    || (int)$idRaw <= 0
) {
    http_response_code(400);
    exit('Mã danh mục không hợp lệ.');
}

$categoryId = (int)$idRaw;

// =====================================================
// 2. LAY DANH MUC HIEN TAI
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        ma_danh_muc,
        ten_danh_muc,
        ma_danh_muc_cha,
        mo_ta,
        trang_thai,
        ngay_tao
    FROM danh_muc
    WHERE ma_danh_muc = :id
    LIMIT 1
");

$stmt->execute([':id' => $categoryId]);
$category = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$category) {
    http_response_code(404);
    exit('Danh mục không tồn tại.');
}

$formData = [
    'ten_danh_muc' => $category['ten_danh_muc'],
    'ma_danh_muc_cha' => $category['ma_danh_muc_cha'] === null
        ? ''
        : (string)$category['ma_danh_muc_cha'],
    'mo_ta' => $category['mo_ta'] ?? ''
];

// =====================================================
// 3. HAM TIM CAC DANH MUC HAU DUE
// =====================================================

function categoryGetDescendants(array $allCategories, int $categoryId): array
{
    $childrenMap = [];

    foreach ($allCategories as $item) {
        $parentId = $item['ma_danh_muc_cha'];

        if ($parentId !== null) {
            $childrenMap[(int)$parentId][] = (int)$item['ma_danh_muc'];
        }
    }

    $descendants = [];
    $visited = [$categoryId => true];
    $queue = [$categoryId];

    while (!empty($queue)) {
        $currentId = array_shift($queue);

        foreach ($childrenMap[$currentId] ?? [] as $childId) {
            if (isset($visited[$childId])) {
                continue;
            }

            $visited[$childId] = true;
            $descendants[] = $childId;
            $queue[] = $childId;
        }
    }

    return $descendants;
}

// =====================================================
// 4. XU LY CAP NHAT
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

    if (
        !is_string($submittedToken)
        || !isset($_SESSION['category_csrf_token'])
        || !is_string($_SESSION['category_csrf_token'])
        || !hash_equals($_SESSION['category_csrf_token'], $submittedToken)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    }

    if ($formData['ten_danh_muc'] === '') {
        $errors[] = 'Vui lòng nhập tên danh mục.';
    } elseif (mb_strlen($formData['ten_danh_muc'], 'UTF-8') > 150) {
        $errors[] = 'Tên danh mục không được vượt quá 150 ký tự.';
    }

    if (mb_strlen($formData['mo_ta'], 'UTF-8') > 10000) {
        $errors[] = 'Mô tả không được vượt quá 10.000 ký tự.';
    }

    $parentId = null;

    if ($formData['ma_danh_muc_cha'] !== '') {
        if (
            !ctype_digit($formData['ma_danh_muc_cha'])
            || (int)$formData['ma_danh_muc_cha'] <= 0
        ) {
            $errors[] = 'Danh mục cha không hợp lệ.';
        } else {
            $parentId = (int)$formData['ma_danh_muc_cha'];
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Khóa các dòng danh mục trong lúc kiểm tra và cập nhật
            $stmtAll = $pdo->query("
                SELECT ma_danh_muc, ma_danh_muc_cha, trang_thai
                FROM danh_muc
                ORDER BY ma_danh_muc
                FOR UPDATE
            ");

            $allCategories = $stmtAll->fetchAll(PDO::FETCH_ASSOC);

            $categoryMap = [];

            foreach ($allCategories as $item) {
                $categoryMap[(int)$item['ma_danh_muc']] = $item;
            }

            if (!isset($categoryMap[$categoryId])) {
                throw new RuntimeException('Danh mục không còn tồn tại.');
            }

            $currentCategory = $categoryMap[$categoryId];

            // Kiểm tra danh mục cha có tồn tại không
            if ($parentId !== null) {

                if (!isset($categoryMap[$parentId])) {
                    throw new RuntimeException('Danh mục cha không tồn tại.');
                }

                if ($parentId === $categoryId) {
                    throw new RuntimeException('Không thể chọn chính danh mục này làm danh mục cha.');
                }

                $descendants = categoryGetDescendants(
                    $allCategories,
                    $categoryId
                );

                if (in_array($parentId, $descendants, true)) {
                    throw new RuntimeException(
                        'Không thể chọn danh mục con hoặc danh mục hậu duệ làm danh mục cha.'
                    );
                }

                // Nếu giữ nguyên cha cũ thì cho phép kể cả khi cha đã ngừng hoạt động
                $oldParentId = $currentCategory['ma_danh_muc_cha'] === null
                    ? null
                    : (int)$currentCategory['ma_danh_muc_cha'];

                if (
                    $parentId !== $oldParentId
                    && $categoryMap[$parentId]['trang_thai'] !== 'ACTIVE'
                ) {
                    throw new RuntimeException(
                        'Không thể chuyển danh mục vào danh mục cha đã ngừng hoạt động.'
                    );
                }
            }

            // Kiểm tra tên trùng
            $stmtDuplicate = $pdo->prepare("
                SELECT COUNT(*)
                FROM danh_muc
                WHERE ten_danh_muc = :ten
                  AND ma_danh_muc <> :id
            ");

            $stmtDuplicate->execute([
                ':ten' => $formData['ten_danh_muc'],
                ':id' => $categoryId
            ]);

            if ((int)$stmtDuplicate->fetchColumn() > 0) {
                throw new RuntimeException('Tên danh mục đã được sử dụng.');
            }

            // Cập nhật
            $stmtUpdate = $pdo->prepare("
                UPDATE danh_muc
                SET
                    ten_danh_muc = :ten,
                    ma_danh_muc_cha = :cha,
                    mo_ta = :mo_ta
                WHERE ma_danh_muc = :id
            ");

            $stmtUpdate->bindValue(
                ':ten',
                $formData['ten_danh_muc'],
                PDO::PARAM_STR
            );

            $stmtUpdate->bindValue(
                ':cha',
                $parentId,
                $parentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT
            );

            $stmtUpdate->bindValue(
                ':mo_ta',
                $formData['mo_ta'] !== '' ? $formData['mo_ta'] : null,
                $formData['mo_ta'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL
            );

            $stmtUpdate->bindValue(':id', $categoryId, PDO::PARAM_INT);
            $stmtUpdate->execute();

            $pdo->commit();

            $_SESSION['category_message'] = 'Cập nhật danh mục thành công.';
            $_SESSION['category_csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . $baseUrl . '/categories.php');
            exit;

        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('[HPComputer Category Edit] ' . $e->getMessage());

            $errors[] = 'Không thể cập nhật danh mục. Vui lòng thử lại.';
        }
    }
}

// =====================================================
// 5. LAY DANH SACH DANH MUC CHA
// =====================================================

$stmtParents = $pdo->prepare("
    SELECT ma_danh_muc, ten_danh_muc, trang_thai
    FROM danh_muc
    WHERE trang_thai = 'ACTIVE'
      AND ma_danh_muc <> :id
    ORDER BY ten_danh_muc ASC
");

$stmtParents->execute([':id' => $categoryId]);
$parentCategories = $stmtParents->fetchAll(PDO::FETCH_ASSOC);

// Loại bỏ chính danh mục và toàn bộ hậu duệ khỏi danh sách cha
$stmtAllForOptions = $pdo->query("
    SELECT ma_danh_muc, ma_danh_muc_cha
    FROM danh_muc
");

$allForOptions = $stmtAllForOptions->fetchAll(PDO::FETCH_ASSOC);

$descendants = categoryGetDescendants($allForOptions, $categoryId);

$parentCategories = array_values(array_filter(
    $parentCategories,
    static function ($item) use ($descendants) {
        return !in_array(
            (int)$item['ma_danh_muc'],
            $descendants,
            true
        );
    }
));

// Nếu danh mục đang có cha đã ngừng hoạt động, vẫn hiển thị cha hiện tại
$currentParentId = $category['ma_danh_muc_cha'] === null
    ? null
    : (int)$category['ma_danh_muc_cha'];

if ($currentParentId !== null) {
    $currentParentExists = false;

    foreach ($parentCategories as $item) {
        if ((int)$item['ma_danh_muc'] === $currentParentId) {
            $currentParentExists = true;
            break;
        }
    }

    if (!$currentParentExists) {
        $stmtCurrentParent = $pdo->prepare("
            SELECT ma_danh_muc, ten_danh_muc, trang_thai
            FROM danh_muc
            WHERE ma_danh_muc = :id
            LIMIT 1
        ");

        $stmtCurrentParent->execute([':id' => $currentParentId]);
        $currentParent = $stmtCurrentParent->fetch(PDO::FETCH_ASSOC);

        if ($currentParent) {
            $parentCategories[] = $currentParent;
        }
    }
}

// =====================================================
// 6. HAM ESCAPE
// =====================================================

if (!function_exists('categoryEditEscape')) {
    function categoryEditEscape($value)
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
        <h1>Sửa danh mục</h1>
        <p>Cập nhật thông tin và quan hệ danh mục cha – con.</p>
    </div>

    <a href="<?= categoryEditEscape($baseUrl) ?>/categories.php"
       class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i>
        Quay lại
    </a>

</div>

<?php if (!empty($errors)): ?>

    <div class="alert alert-danger">
        <strong>Không thể cập nhật danh mục:</strong>
        <ul class="mb-0 mt-2">
            <?php foreach ($errors as $error): ?>
                <li><?= categoryEditEscape($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>

<?php endif; ?>

<div class="content-card">

    <div class="content-card-header">
        <h5>Thông tin danh mục #<?= $categoryId ?></h5>
    </div>

    <form method="POST"
          action="<?= categoryEditEscape($baseUrl) ?>/categories.php?action=edit&id=<?= $categoryId ?>">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= categoryEditEscape($_SESSION['category_csrf_token']) ?>"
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
                value="<?= categoryEditEscape($formData['ten_danh_muc']) ?>"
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

                <option value="">-- Danh mục gốc --</option>

                <?php foreach ($parentCategories as $parent): ?>

                    <option
                        value="<?= (int)$parent['ma_danh_muc'] ?>"
                        <?= $formData['ma_danh_muc_cha'] === (string)$parent['ma_danh_muc'] ? 'selected' : '' ?>
                    >
                        <?= categoryEditEscape($parent['ten_danh_muc']) ?>
                        <?= $parent['trang_thai'] === 'INACTIVE' ? ' (Đã ngừng hoạt động - cha hiện tại)' : '' ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <div class="form-text">
                Không thể chọn chính danh mục này hoặc danh mục con của nó làm danh mục cha.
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
            ><?= categoryEditEscape($formData['mo_ta']) ?></textarea>

        </div>

        <div class="mb-3">

            <label class="form-label">Trạng thái hiện tại</label>

            <div>
                <?php if ($category['trang_thai'] === 'ACTIVE'): ?>
                    <span class="badge bg-success">Đang hoạt động</span>
                <?php else: ?>
                    <span class="badge bg-secondary">Ngừng hoạt động</span>
                <?php endif; ?>
            </div>

            <div class="form-text">
                Trạng thái được quản lý bằng chức năng ngừng hoạt động/kích hoạt riêng.
            </div>

        </div>

        <div class="d-flex gap-2">

            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i>
                Lưu thay đổi
            </button>

            <a href="<?= categoryEditEscape($baseUrl) ?>/categories.php"
               class="btn btn-secondary">
                Hủy
            </a>

        </div>

    </form>

</div>
