<?php
// =====================================================
// HP COMPUTER
// FILE: modules/suppliers/create.php
// CHUC NANG: THEM NHA CUNG CAP
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('suppliers.create');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. KHOI TAO CSRF TOKEN
// =====================================================

if (
    empty($_SESSION['supplier_csrf_token']) ||
    !is_string($_SESSION['supplier_csrf_token'])
) {
    $_SESSION['supplier_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['supplier_csrf_token'];

// =====================================================
// 2. KHOI TAO DU LIEU FORM
// =====================================================

$tenNhaCungCap = '';
$soDienThoai = '';
$email = '';
$diaChi = '';

$errors = [];

// =====================================================
// 3. XU LY KHI GUI FORM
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
        !hash_equals($_SESSION['supplier_csrf_token'], $submittedToken)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';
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

        $errors[] = 'Số điện thoại chỉ được chứa chữ số và các ký tự + - ( ).';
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
    // 4. LUU NHA CUNG CAP
    // =================================================

    if (empty($errors)) {

        try {

            $sql = "
                INSERT INTO nha_cung_cap (
                    ten_nha_cung_cap,
                    so_dien_thoai,
                    email,
                    dia_chi,
                    trang_thai
                ) VALUES (
                    :ten_nha_cung_cap,
                    :so_dien_thoai,
                    :email,
                    :dia_chi,
                    'ACTIVE'
                )
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':ten_nha_cung_cap' => $tenNhaCungCap,
                ':so_dien_thoai' => $soDienThoai !== ''
                    ? $soDienThoai
                    : null,
                ':email' => $email !== ''
                    ? $email
                    : null,
                ':dia_chi' => $diaChi !== ''
                    ? $diaChi
                    : null
            ]);

            $_SESSION['supplier_message'] =
                'Thêm nhà cung cấp thành công.';

            // Tao token moi sau khi them thanh cong
            $_SESSION['supplier_csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ' . $baseUrl . '/suppliers.php');
            exit;

        } catch (PDOException $e) {

            error_log('[HPComputer Supplier Create] ' . $e->getMessage());

            $errors[] = 'Không thể thêm nhà cung cấp. Vui lòng thử lại sau.';
        }
    }
}

?>

<div class="container-fluid py-4">

    <!-- TIÊU ĐỀ -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <h3 class="mb-1">

                <i class="bi bi-plus-circle me-2"></i>
                Thêm nhà cung cấp

            </h3>

            <p class="text-muted mb-0">
                Nhập thông tin nhà cung cấp mới vào hệ thống.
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


    <!-- FORM THÊM NHÀ CUNG CẤP -->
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
                action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php?action=create"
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
                            placeholder="Ví dụ: Công ty TNHH ABC"
                            value="<?= htmlspecialchars(
                                $tenNhaCungCap,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            required
                            autofocus
                        >

                        <div class="form-text">
                            Tên nhà cung cấp không được để trống.
                        </div>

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
                            placeholder="Ví dụ: 02253888888"
                            value="<?= htmlspecialchars(
                                $soDienThoai,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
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
                            placeholder="Ví dụ: contact@company.com"
                            value="<?= htmlspecialchars(
                                $email,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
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


                    <!-- TRANG THAI -->
                    <div class="col-md-12">

                        <label class="form-label">
                            Trạng thái
                        </label>

                        <div>

                            <span class="badge bg-success fs-6">
                                <i class="bi bi-check-circle me-1"></i>
                                Đang hoạt động
                            </span>

                        </div>

                        <div class="form-text">
                            Nhà cung cấp mới được tạo sẽ mặc định ở trạng thái đang hoạt động.
                        </div>

                    </div>

                </div>


                <hr class="my-4">


                <!-- CAC NUT -->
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
                        Lưu nhà cung cấp

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>
