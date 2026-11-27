<?php
// =====================================================
// HP COMPUTER
// FILE: modules/categories/toggle.php
// CHUC NANG: NGUNG HOAT DONG / KICH HOAT DANH MUC
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('categories.delete');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. CHI CHAP NHAN POST
// =====================================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Phương thức không được hỗ trợ.');
}

// =====================================================
// 2. KIEM TRA CSRF
// =====================================================

$submittedToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($submittedToken)
    || empty($_SESSION['category_csrf_token'])
    || !is_string($_SESSION['category_csrf_token'])
    || !hash_equals($_SESSION['category_csrf_token'], $submittedToken)
) {
    $_SESSION['category_error'] = 'Phiên làm việc không hợp lệ. Vui lòng thử lại.';
    header('Location: ' . $baseUrl . '/categories.php');
    exit;
}

// =====================================================
// 3. KIEM TRA MA DANH MUC
// =====================================================

$idRaw = $_POST['id'] ?? '';

if (
    !is_string($idRaw)
    || !ctype_digit($idRaw)
    || (int)$idRaw <= 0
) {
    $_SESSION['category_error'] = 'Mã danh mục không hợp lệ.';
    header('Location: ' . $baseUrl . '/categories.php');
    exit;
}

$categoryId = (int)$idRaw;

// =====================================================
// 4. XU LY NGUNG HOAT DONG / KICH HOAT
// =====================================================

try {
    $pdo->beginTransaction();

    // Khóa danh mục cần thao tác
    $stmt = $pdo->prepare("
        SELECT
            ma_danh_muc,
            ten_danh_muc,
            ma_danh_muc_cha,
            trang_thai
        FROM danh_muc
        WHERE ma_danh_muc = :id
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([':id' => $categoryId]);
    $category = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$category) {
        throw new RuntimeException('Danh mục không tồn tại.');
    }

    // -------------------------------------------------
    // TRUONG HOP 1: DANH MUC DANG HOAT DONG -> NGUNG
    // -------------------------------------------------

    if ($category['trang_thai'] === 'ACTIVE') {

        // Không cho ngừng danh mục nếu còn sản phẩm đang kinh doanh
        $stmtProducts = $pdo->prepare("
            SELECT COUNT(*)
            FROM san_pham
            WHERE ma_danh_muc = :id
              AND trang_thai = 'ACTIVE'
        ");

        $stmtProducts->execute([':id' => $categoryId]);
        $activeProductCount = (int)$stmtProducts->fetchColumn();

        if ($activeProductCount > 0) {
            throw new RuntimeException(
                'Không thể ngừng hoạt động danh mục vì vẫn còn '
                . $activeProductCount
                . ' sản phẩm đang kinh doanh thuộc danh mục này. '
                . 'Vui lòng chuyển hoặc ngừng kinh doanh các sản phẩm trước.'
            );
        }

        // Không cho ngừng danh mục cha nếu còn danh mục con hoạt động
        $stmtChildren = $pdo->prepare("
            SELECT COUNT(*)
            FROM danh_muc
            WHERE ma_danh_muc_cha = :id
              AND trang_thai = 'ACTIVE'
        ");

        $stmtChildren->execute([':id' => $categoryId]);
        $activeChildCount = (int)$stmtChildren->fetchColumn();

        if ($activeChildCount > 0) {
            throw new RuntimeException(
                'Không thể ngừng hoạt động danh mục cha vì vẫn còn '
                . $activeChildCount
                . ' danh mục con đang hoạt động. '
                . 'Vui lòng ngừng hoạt động các danh mục con trước.'
            );
        }

        $stmtUpdate = $pdo->prepare("
            UPDATE danh_muc
            SET trang_thai = 'INACTIVE'
            WHERE ma_danh_muc = :id
        ");

        $stmtUpdate->execute([':id' => $categoryId]);

        $message = 'Đã ngừng hoạt động danh mục thành công.';

    // -------------------------------------------------
    // TRUONG HOP 2: DANH MUC NGUNG -> KICH HOAT
    // -------------------------------------------------

    } elseif ($category['trang_thai'] === 'INACTIVE') {

        // Nếu là danh mục con, danh mục cha phải đang hoạt động
        if ($category['ma_danh_muc_cha'] !== null) {

            $parentId = (int)$category['ma_danh_muc_cha'];

            $stmtParent = $pdo->prepare("
                SELECT trang_thai
                FROM danh_muc
                WHERE ma_danh_muc = :id
                LIMIT 1
                FOR UPDATE
            ");

            $stmtParent->execute([':id' => $parentId]);
            $parentStatus = $stmtParent->fetchColumn();

            if ($parentStatus === false) {
                throw new RuntimeException(
                    'Không tìm thấy danh mục cha của danh mục này.'
                );
            }

            if ($parentStatus !== 'ACTIVE') {
                throw new RuntimeException(
                    'Không thể kích hoạt danh mục con khi danh mục cha đang ngừng hoạt động.'
                );
            }
        }

        $stmtUpdate = $pdo->prepare("
            UPDATE danh_muc
            SET trang_thai = 'ACTIVE'
            WHERE ma_danh_muc = :id
        ");

        $stmtUpdate->execute([':id' => $categoryId]);

        $message = 'Đã kích hoạt danh mục thành công.';

    } else {
        throw new RuntimeException('Trạng thái danh mục không hợp lệ.');
    }

    $pdo->commit();

    $_SESSION['category_message'] = $message;

} catch (RuntimeException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $_SESSION['category_error'] = $e->getMessage();

} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[HPComputer Category Toggle] ' . $e->getMessage());

    $_SESSION['category_error'] =
        'Không thể cập nhật trạng thái danh mục. Vui lòng thử lại.';
}

// =====================================================
// 5. DOI CSRF TOKEN VA QUAY VE DANH SACH
// =====================================================

$_SESSION['category_csrf_token'] = bin2hex(random_bytes(32));

header('Location: ' . $baseUrl . '/categories.php');
exit;
