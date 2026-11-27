<?php
// =====================================================
// HP COMPUTER
// FILE: modules/suppliers/edit.php
// CHUC NANG: CAP NHAT THONG TIN NHA CUNG CAP
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('suppliers.edit');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. LAY MA NHA CUNG CAP
// =====================================================

$maNhaCungCap = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$maNhaCungCap || $maNhaCungCap <= 0) {

    $_SESSION['supplier_error'] = 'Mã nhà cung cấp không hợp lệ.';

    header('Location: ' . $baseUrl . '/suppliers.php');
    exit;
}

// =====================================================
// 2. KHOI TAO CSRF TOKEN
// =====================================================

if (
    empty($_SESSION['supplier_csrf_token']) ||
    !is_string($_SESSION['supplier_csrf_token'])
) {
    $_SESSION['supplier_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['supplier_csrf_token'];

// =====================================================
// 3. LAY THONG TIN NHA CUNG CAP
// =====================================================

try {

    $stmt = $pdo->prepare("
        SELECT
            ma_nha_cung_cap,
            ten_nha_cung_cap,
            so_dien_thoai,
            email,
            dia_chi,
            trang_thai,
            ngay_tao
        FROM nha_cung_cap
        WHERE ma_nha_cung_cap = :id
        LIMIT 1
    ");

    $stmt->execute([
        ':id' => $maNhaCungCap
    ]);

    $supplier = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$supplier) {

        $_SESSION['supplier_error'] = 'Nhà cung cấp không tồn tại.';

        header('Location: ' . $baseUrl . '/suppliers.php');
        exit;
    }

} catch (PDOException $e) {

    error_log('[HPComputer Supplier Edit Load] ' . $e->getMessage());

    http_response_code(500);
    exit('Không thể tải thông tin nhà cung cấp.');
}

// =====================================================
// 4. KHOI TAO DU LIEU FORM
// =====================================================

$tenNhaCungCap = $supplier['ten_nha_cung_cap'];
$soDienThoai = $supplier['so_dien_thoai'] ?? '';
$email = $supplier['email'] ?? '';
$diaChi = $supplier['dia_chi'] ?? '';

$errors = [];

// =====================================================
// 5. XU LY CAP NHAT
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $tenNhaCungCap = trim($_POST['ten_nha_cung_cap'] ?? '');
    $soDienThoai = trim($_POST['so_dien_thoai'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $diaChi = trim($_POST['dia_chi'] ?? '');

    $submittedToken = $_POST['csrf_token'] ?? '';

    // ---------------------------------------------
    // KIEM TRA CSRF
    // ---------------------------------------------

    if (
        !is_string($submittedToken) ||
        !isset($_SESSION['supplier_csrf_token']) ||
        !is_string($_SESSION['supplier_csrf_token']) ||
        !hash_equals($_SESSION['supplier_csrf_token'], $submittedToken)
    ) {

        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    }

    // ---------------------------------------------
    // KIEM TRA TEN NHA CUNG CAP
    // ---------------------------------------------

    if ($tenNhaCungCap === '') {

        $errors[] = 'Vui lòng nhập tên nhà cung cấp.';

    } elseif (mb_strlen($tenNhaCungCap, 'UTF-8') > 200) {

        $errors[] = 'Tên nhà cung cấp không được vượt quá 200 ký tự.';
    }

    // ---------------------------------------------
    // KIEM TRA SO DIEN THOAI
    // ---------------------------------------------

    if (mb_strlen($soDienThoai, 'UTF-8') > 20) {

        $errors[] = 'Số điện thoại không được vượt quá 20 ký tự.';

    } elseif (
        $soDienThoai !== '' &&
        !preg_match('/^[0-9+\-\s().]+$/', $soDienThoai)
    ) {

        $errors[] = 'Số điện thoại không đúng định dạng.';
    }

    // ---------------------------------------------
    // KIEM TRA EMAIL
    // ---------------------------------------------

    if (mb_strlen($email, 'UTF-8') > 150) {

        $errors[] = 'Email không được vượt quá 150 ký tự.';

    } elseif (
        $email !== '' &&
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {

        $errors[] = 'Địa chỉ email không hợp lệ.';
    }

    // ---------------------------------------------
    // KIEM TRA DIA CHI
    // ---------------------------------------------

    if (mb_strlen($diaChi, 'UTF-8') > 255) {

        $errors[] = 'Địa chỉ không được vượt quá 255 ký tự.';
    }

    // =================================================
    // 6. CAP NHAT DATABASE
    // =================================================

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            // Kiem tra lai nha cung cap trong transaction
            $stmtCheck = $pdo->prepare("
                SELECT ma_nha_cung_cap
                FROM nha_cung_cap
                WHERE ma_nha_cung_cap = :id
                FOR UPDATE
            ");

            $stmtCheck->execute([
                ':id' => $maNhaCungCap
            ]);

            if (!$stmtCheck->fetchColumn()) {

                throw new RuntimeException(
                    'Nhà cung cấp không còn tồn tại.'
                );
            }

            // Cap nhat thong tin
            $sqlUpdate = "
                UPDATE nha_cung_cap
                SET
                    ten_nha_cung_cap = :ten,
                    so_dien_thoai = :dien_thoai,
                    email = :email,
                    dia_chi = :dia_chi
                WHERE ma_nha_cung_cap = :id
            ";

            $stmtUpdate = $pdo->prepare($sqlUpdate);

            $stmtUpdate->execute([
                ':ten' => $tenNhaCungCap,
                ':dien_thoai' => $soDienThoai !== ''
                    ? $soDienThoai
                    : null,
                ':email' => $email !== ''
                    ? $email
                    : null,
                ':dia_chi' => $diaChi !== ''
                    ? $diaChi
                    : null,
                ':id' => $maNhaCungCap
            ]);

            $pdo->commit();

            $_SESSION['supplier_message'] =
                'Cập nhật thông tin nhà cung cấp thành công.';

            // Tao token moi sau khi cap nhat
            $_SESSION['supplier_csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . $baseUrl . '/suppliers.php');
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

            error_log('[HPComputer Supplier Edit Update] ' . $e->getMessage());

            $errors[] = 'Không thể cập nhật nhà cung cấp. Vui lòng thử lại sau.';
        }
    }
}

?>

<div class="container-fluid py-4">

    <!-- TIÊU ĐỀ -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <h3 class="mb-1">
                <i class="bi bi-pencil-square me-2"></i>
                Cập nhật nhà cung cấp
            </h3>

            <p class="text-muted mb-0">
                Chỉnh sửa thông tin nhà cung cấp trong hệ thống.
            </p>

        </div>

        <a
            href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php"
            class="btn btn-outline-secondary"
        >

            <i class="bi bi-arrow-left me-1"></i>
            Quay lại

        </a>

    </div>


    <!-- THÔNG BÁO LỖI -->
    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger">

            <div class="fw-bold mb-2">

                <i class="bi bi-exclamation-triangle me-1"></i>
                Vui lòng kiểm tra lại thông tin:

            </div>

            <ul class="mb-0">

                <?php foreach ($errors as $error): ?>

                    <li>
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>


    <!-- FORM CAP NHAT -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0">

                <i class="bi bi-truck me-2"></i>
                Thông tin nhà cung cấp

            </h5>

        </div>


        <div class="card-body">

            <form
                method="POST"
                action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php?action=edit&id=<?= (int) $maNhaCungCap ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $csrfToken,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <div class="row g-3">

                    <!-- MA NHA CUNG CAP -->
                    <div class="col-md-4">

                        <label class="form-label">
                            Mã nhà cung cấp
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            value="<?= (int) $supplier['ma_nha_cung_cap'] ?>"
                            readonly
                        >

                    </div>


                    <!-- TRANG THAI -->
                    <div class="col-md-8">

                        <label class="form-label">
                            Trạng thái hiện tại
                        </label>

                        <div class="form-control bg-light">

                            <?php if ($supplier['trang_thai'] === 'ACTIVE'): ?>

                                <span class="badge bg-success">
                                    Đang hoạt động
                                </span>

                            <?php else: ?>

                                <span class="badge bg-secondary">
                                    Ngừng hoạt động
                                </span>

                            <?php endif; ?>

                            <small class="text-muted ms-2">
                                Trạng thái được quản lý riêng.
                            </small>

                        </div>

                    </div>


                    <!-- TEN NHA CUNG CAP -->
                    <div class="col-md-12">

                        <label for="ten_nha_cung_cap" class="form-label">

                            Tên nhà cung cấp
                            <span class="text-danger">*</span>

                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="ten_nha_cung_cap"
                            name="ten_nha_cung_cap"
                            maxlength="200"
                            value="<?= htmlspecialchars(
                                $tenNhaCungCap,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            required
                            autofocus
                        >

                    </div>


                    <!-- SO DIEN THOAI -->
                    <div class="col-md-6">

                        <label for="so_dien_thoai" class="form-label">
                            Số điện thoại
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="so_dien_thoai"
                            name="so_dien_thoai"
                            maxlength="20"
                            value="<?= htmlspecialchars(
                                $soDienThoai,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            placeholder="Nhập số điện thoại..."
                        >

                    </div>


                    <!-- EMAIL -->
                    <div class="col-md-6">

                        <label for="email" class="form-label">
                            Email
                        </label>

                        <input
                            type="email"
                            class="form-control"
                            id="email"
                            name="email"
                            maxlength="150"
                            value="<?= htmlspecialchars(
                                $email,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            placeholder="Nhập email..."
                        >

                    </div>


                    <!-- DIA CHI -->
                    <div class="col-md-12">

                        <label for="dia_chi" class="form-label">
                            Địa chỉ
                        </label>

                        <textarea
                            class="form-control"
                            id="dia_chi"
                            name="dia_chi"
                            rows="3"
                            maxlength="255"
                            placeholder="Nhập địa chỉ nhà cung cấp..."
                        ><?= htmlspecialchars(
                            $diaChi,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?></textarea>

                    </div>


                    <!-- NGAY TAO -->
                    <div class="col-md-12">

                        <label class="form-label">
                            Ngày tạo
                        </label>

                        <input
                            type="text"
                            class="form-control bg-light"
                            value="<?= !empty($supplier['ngay_tao'])
                                ? date(
                                    'd/m/Y H:i',
                                    strtotime($supplier['ngay_tao'])
                                )
                                : '—' ?>"
                            readonly
                        >

                    </div>

                </div>


                <hr class="my-4">


                <!-- NUT CHUC NANG -->
                <div class="d-flex flex-wrap justify-content-end gap-2">

                    <a
                        href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php"
                        class="btn btn-light border"
                    >

                        <i class="bi bi-x-circle me-1"></i>
                        Hủy

                    </a>


                    <button
                        type="submit"
                        class="btn btn-primary"
                    >

                        <i class="bi bi-save me-1"></i>
                        Lưu thay đổi

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>
