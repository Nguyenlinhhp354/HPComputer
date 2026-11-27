<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';
yeu_cau_quyen('products.view');
yeu_cau_quyen('products.create');


// ==========================================
// 1. KHỞI TẠO
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

$pageTitle = 'Thêm sản phẩm';

$errors = [];
$uploadedImages = [];
$savedFiles = [];

$formData = [
    'ma_sku' => '',
    'ten_san_pham' => '',
    'ma_danh_muc' => '',
    'ma_thuong_hieu' => '',
    'gia_ban' => '',
    'thoi_han_bao_hanh' => '12',
    'trang_thai' => 'ACTIVE',
    'quan_ly_serial' => '0',
    'mo_ta' => ''
];

// Cấu hình ảnh
$maxImages = 5;
$maxImageSize = 5 * 1024 * 1024;

$allowedImageTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

// Đường dẫn lưu ảnh
$uploadDirectory = __DIR__ . '/../../uploads/products';
$uploadRelativeDirectory = 'uploads/products';

// Tạo CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ==========================================
// 2. LẤY DANH MỤC VÀ THƯƠNG HIỆU
// ==========================================

$stmt = $pdo->query("
    SELECT ma_danh_muc, ten_danh_muc
    FROM danh_muc
    WHERE trang_thai = 'ACTIVE'
    ORDER BY ten_danh_muc ASC
");

$categories = $stmt->fetchAll();

$stmt = $pdo->query("
    SELECT ma_thuong_hieu, ten_thuong_hieu
    FROM thuong_hieu
    WHERE trang_thai = 'ACTIVE'
    ORDER BY ten_thuong_hieu ASC
");

$brands = $stmt->fetchAll();

// ==========================================
// 3. XỬ LÝ FORM THÊM SẢN PHẨM
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    foreach ($formData as $key => $value) {
        $raw = $_POST[$key] ?? $value;
        if (!is_string($raw)) { $errors[] = 'Dữ liệu không hợp lệ.'; continue; }
        $formData[$key] = trim($raw);
    }

    // ======================================
    // 3.1. KIỂM TRA CSRF
    // ======================================

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    }

    // ======================================
    // 3.2. KIỂM TRA SKU
    // ======================================

    if ($formData['ma_sku'] === '') {
        $errors[] = 'Vui lòng nhập mã SKU.';
    } elseif (strlen($formData['ma_sku']) > 100) {
        $errors[] = 'Mã SKU không được vượt quá 100 ký tự.';
    }

    // ======================================
    // 3.3. KIỂM TRA TÊN SẢN PHẨM
    // ======================================

    if ($formData['ten_san_pham'] === '') {
        $errors[] = 'Vui lòng nhập tên sản phẩm.';
    } elseif (strlen($formData['ten_san_pham']) > 255) {
        $errors[] = 'Tên sản phẩm không được vượt quá 255 ký tự.';
    }

    // ======================================
    // 3.4. KIỂM TRA DANH MỤC
    // ======================================

    if (
        $formData['ma_danh_muc'] === '' ||
        !ctype_digit($formData['ma_danh_muc'])
    ) {
        $errors[] = 'Vui lòng chọn danh mục hợp lệ.';
    } else {
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM danh_muc
            WHERE ma_danh_muc = ?
            AND trang_thai = 'ACTIVE'
        ");

        $stmt->execute([(int)$formData['ma_danh_muc']]);

        if ((int)$stmt->fetchColumn() === 0) {
            $errors[] = 'Danh mục không tồn tại hoặc đã ngừng hoạt động.';
        }
    }

    // ======================================
    // 3.5. KIỂM TRA THƯƠNG HIỆU
    // ======================================

    if ($formData['ma_thuong_hieu'] !== '') {

        if (!ctype_digit($formData['ma_thuong_hieu'])) {
            $errors[] = 'Thương hiệu không hợp lệ.';
        } else {
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM thuong_hieu
                WHERE ma_thuong_hieu = ?
                AND trang_thai = 'ACTIVE'
            ");

            $stmt->execute([(int)$formData['ma_thuong_hieu']]);

            if ((int)$stmt->fetchColumn() === 0) {
                $errors[] = 'Thương hiệu không tồn tại hoặc đã ngừng hoạt động.';
            }
        }
    }

    // ======================================
    // 3.6. KIỂM TRA GIÁ BÁN
    // ======================================

    if (
        $formData['gia_ban'] === '' ||
        !is_numeric($formData['gia_ban']) ||
        !is_finite((float)$formData['gia_ban']) ||
        (float)$formData['gia_ban'] < 0 ||
        (float)$formData['gia_ban'] > 9999999999999.99
    ) {
        $errors[] = 'Giá bán phải là số hợp lệ và không được âm.';
    }

    // ======================================
    // 3.7. KIỂM TRA BẢO HÀNH
    // ======================================

    if (
        $formData['thoi_han_bao_hanh'] === '' ||
        !ctype_digit($formData['thoi_han_bao_hanh']) ||
        (int)$formData['thoi_han_bao_hanh'] > 65535
    ) {
        $errors[] = 'Thời hạn bảo hành phải là số tháng không âm hợp lệ.';
    }

    // ======================================
    // 3.8. KIỂM TRA TRẠNG THÁI
    // ======================================

    if (!in_array($formData['quan_ly_serial'], ['0', '1'], true)) { $errors[] = 'Chế độ quản lý serial không hợp lệ.'; }
    if (!in_array($formData['trang_thai'], ['ACTIVE', 'INACTIVE'], true)) {
        $errors[] = 'Trạng thái sản phẩm không hợp lệ.';
    }

    // ======================================
    // 3.9. KIỂM TRA ẢNH SẢN PHẨM
    // ======================================

    if (isset($_FILES['hinh_anh'])) {

        $imageFiles = $_FILES['hinh_anh'];

        if (
            !isset(
                $imageFiles['name'],
                $imageFiles['tmp_name'],
                $imageFiles['error'],
                $imageFiles['size']
            ) ||
            !is_array($imageFiles['name'])
        ) {
            $errors[] = 'Dữ liệu ảnh tải lên không hợp lệ.';
        } else {

            $fileCount = count($imageFiles['name']);

            $selectedMainImage = $_POST['anh_dai_dien'] ?? '0';

            if (
                !is_string($selectedMainImage) ||
                !ctype_digit($selectedMainImage)
            ) {
                $selectedMainImage = '0';
            }

            $selectedMainImage = (int)$selectedMainImage;

            // Đếm số ảnh thực tế được tải lên
            $actualImageCount = 0;

            foreach ($imageFiles['error'] as $errorCode) {
                if ($errorCode !== UPLOAD_ERR_NO_FILE) {
                    $actualImageCount++;
                }
            }

            if ($actualImageCount > $maxImages) {
                $errors[] = 'Mỗi sản phẩm chỉ được tải lên tối đa 5 ảnh.';
            }

            if ($actualImageCount > 0) {

                if ($selectedMainImage >= $fileCount) {
                    $errors[] = 'Ảnh đại diện được chọn không hợp lệ.';
                }

                $finfo = finfo_open(FILEINFO_MIME_TYPE);

                if ($finfo === false) {
                    $errors[] = 'Không thể kiểm tra định dạng ảnh trên máy chủ.';
                } else {

                    foreach ($imageFiles['name'] as $index => $originalName) {

                        $errorCode = $imageFiles['error'][$index];

                        if ($errorCode === UPLOAD_ERR_NO_FILE) {
                            continue;
                        }

                        if ($errorCode !== UPLOAD_ERR_OK) {
                            $errors[] = 'Có ảnh tải lên không thành công. Vui lòng thử lại.';
                            continue;
                        }

                        $tmpName = $imageFiles['tmp_name'][$index];
                        $fileSize = (int)$imageFiles['size'][$index];

                        if (!is_uploaded_file($tmpName)) {
                            $errors[] = 'File ảnh tải lên không hợp lệ.';
                            continue;
                        }

                        if ($fileSize <= 0 || $fileSize > $maxImageSize) {
                            $errors[] = 'Mỗi ảnh phải có dung lượng lớn hơn 0 và không vượt quá 5 MB.';
                            continue;
                        }

                        $mimeType = finfo_file($finfo, $tmpName);

                        if (!isset($allowedImageTypes[$mimeType])) {
                            $errors[] = 'Chỉ chấp nhận ảnh JPG, JPEG, PNG và WEBP.';
                            continue;
                        }

                        // Kiểm tra cấu trúc ảnh
                        $imageInfo = @getimagesize($tmpName);

                        if ($imageInfo === false) {
                            $errors[] = 'Một trong các file tải lên không phải ảnh hợp lệ.';
                            continue;
                        }

                        $extension = $allowedImageTypes[$mimeType];

                        $uploadedImages[] = [
                            'tmp_name' => $tmpName,
                            'extension' => $extension,
                            'index' => $index,
                            'is_main' => ($index === $selectedMainImage)
                        ];
                    }

                    finfo_close($finfo);
                }

                if (
                    empty($errors) &&
                    !empty($uploadedImages)
                ) {
                    $mainImageExists = false;

                    foreach ($uploadedImages as $image) {
                        if ($image['is_main']) {
                            $mainImageExists = true;
                            break;
                        }
                    }

                    if (!$mainImageExists) {
                        $errors[] = 'Vui lòng chọn một ảnh đại diện hợp lệ.';
                    }
                }
            }
        }
    }

    // ======================================
    // 4. LƯU SẢN PHẨM, TỒN KHO VÀ ẢNH
    // ======================================

    if (empty($errors)) {

        try {

            // Tạo thư mục lưu ảnh nếu chưa tồn tại
            if (!empty($uploadedImages)) {

                if (
                    !is_dir($uploadDirectory) &&
                    !mkdir($uploadDirectory, 0755, true)
                ) {
                    throw new RuntimeException(
                        'Không thể tạo thư mục uploads/products.'
                    );
                }

                if (!is_writable($uploadDirectory)) {
                    throw new RuntimeException(
                        'Thư mục uploads/products không có quyền ghi file.'
                    );
                }
            }

            $pdo->beginTransaction();

            // ==================================
            // 4.1. KIỂM TRA SKU
            // ==================================

            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM san_pham
                WHERE ma_sku = ?
            ");

            $stmt->execute([$formData['ma_sku']]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException(
                    'Mã SKU đã tồn tại. Vui lòng nhập mã khác.'
                );
            }

            // ==================================
            // 4.2. THÊM SẢN PHẨM
            // ==================================

            $sql = "
                INSERT INTO san_pham (
                    ma_danh_muc,
                    ma_thuong_hieu,
                    ma_sku,
                    ten_san_pham,
                    mo_ta,
                    gia_ban,
                    thoi_han_bao_hanh,
                    trang_thai,
                    quan_ly_serial
                ) VALUES (
                    :ma_danh_muc,
                    :ma_thuong_hieu,
                    :ma_sku,
                    :ten_san_pham,
                    :mo_ta,
                    :gia_ban,
                    :thoi_han_bao_hanh,
                    :trang_thai,
                    :quan_ly_serial
                )
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ':ma_danh_muc' => (int)$formData['ma_danh_muc'],

                ':ma_thuong_hieu' => $formData['ma_thuong_hieu'] !== ''
                    ? (int)$formData['ma_thuong_hieu']
                    : null,

                ':ma_sku' => $formData['ma_sku'],
                ':ten_san_pham' => $formData['ten_san_pham'],

                ':mo_ta' => $formData['mo_ta'] !== ''
                    ? $formData['mo_ta']
                    : null,

                ':gia_ban' => $formData['gia_ban'],

                ':thoi_han_bao_hanh' => (int)$formData['thoi_han_bao_hanh'],

                ':trang_thai' => $formData['trang_thai'],
                ':quan_ly_serial' => (int)$formData['quan_ly_serial']
            ]);

            // Lấy mã sản phẩm vừa tạo
            $productId = (int)$pdo->lastInsertId();

            // ==================================
            // 4.3. TẠO TỒN KHO BAN ĐẦU
            // ==================================

            $stmt = $pdo->prepare("
                INSERT INTO ton_kho (
                    ma_san_pham,
                    so_luong
                ) VALUES (
                    :ma_san_pham,
                    0
                )
            ");

            $stmt->execute([
                ':ma_san_pham' => $productId
            ]);

            // ==================================
            // 4.4. LƯU ẢNH SẢN PHẨM
            // ==================================

            if (!empty($uploadedImages)) {

                $imageInsert = $pdo->prepare("
                    INSERT INTO hinh_anh_san_pham (
                        ma_san_pham,
                        duong_dan_anh,
                        la_anh_dai_dien
                    ) VALUES (
                        :ma_san_pham,
                        :duong_dan_anh,
                        :la_anh_dai_dien
                    )
                ");

                foreach ($uploadedImages as $image) {

                    // Tạo tên file ngẫu nhiên
                    $fileName = bin2hex(random_bytes(16))
                        . '.'
                        . $image['extension'];

                    $destination = $uploadDirectory
                        . DIRECTORY_SEPARATOR
                        . $fileName;

                    // Đường dẫn lưu vào database
                    $relativePath = $uploadRelativeDirectory
                        . '/'
                        . $fileName;

                    // Di chuyển ảnh vào thư mục sản phẩm
                    if (!move_uploaded_file(
                        $image['tmp_name'],
                        $destination
                    )) {
                        throw new RuntimeException(
                            'Không thể lưu một trong các ảnh sản phẩm.'
                        );
                    }

                    // Ghi nhận file đã lưu để có thể dọn nếu rollback
                    $savedFiles[] = $destination;

                    // Lưu thông tin ảnh vào database
                    $imageInsert->execute([
                        ':ma_san_pham' => $productId,
                        ':duong_dan_anh' => $relativePath,
                        ':la_anh_dai_dien' => $image['is_main'] ? 1 : 0
                    ]);
                }
            }

            // ==================================
            // 4.5. HOÀN TẤT TRANSACTION
            // ==================================

            $pdo->commit();

            // Tạo CSRF token mới
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header('Location: ../../products.php?created=1');
            exit;

        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Xóa các file đã lưu nếu transaction thất bại
            foreach ($savedFiles as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }

            $errors[] = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            foreach ($savedFiles as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }

            error_log($e->getMessage());

            if ($e->getCode() === '23000') {
                $errors[] = 'Mã SKU đã tồn tại hoặc dữ liệu liên kết không hợp lệ.';
            } else {
                $errors[] = 'Không thể thêm sản phẩm. Vui lòng kiểm tra lại dữ liệu.';
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            foreach ($savedFiles as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }

            error_log($e->getMessage());

            $errors[] = 'Đã xảy ra lỗi khi thêm sản phẩm. Vui lòng thử lại.';
        }
    }
}

// ==========================================
// 5. HÀM HỖ TRỢ
// ==========================================

function createEscape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/navbar.php';

?>

<style>
.product-image-upload {
    border: 2px dashed #ced4da;
    border-radius: 12px;
    padding: 24px;
    background: #f8f9fa;
    transition: 0.2s;
}

.product-image-upload:hover {
    border-color: #0d6efd;
}

.product-image-preview {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 16px;
    margin-top: 20px;
}

.product-image-item {
    position: relative;
    border: 1px solid #dee2e6;
    border-radius: 10px;
    padding: 8px;
    background: #fff;
    overflow: hidden;
}

.product-image-item img {
    width: 100%;
    height: 135px;
    object-fit: contain;
    border-radius: 6px;
    background: #f8f9fa;
}

.product-image-item .form-check {
    margin-top: 10px;
}

.product-image-item .image-name {
    display: block;
    font-size: 12px;
    color: #6c757d;
    margin-top: 5px;
    overflow-wrap: anywhere;
}

.product-image-item .main-image-label {
    position: absolute;
    top: 14px;
    left: 14px;
    background: #198754;
    color: white;
    font-size: 11px;
    padding: 4px 8px;
    border-radius: 5px;
}

.product-image-note {
    font-size: 13px;
    color: #6c757d;
}
</style>

<div class="admin-layout">

    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="page-heading">

            <div>
                <h1>Thêm sản phẩm</h1>
                <p>Nhập thông tin sản phẩm mới vào hệ thống.</p>
            </div>

            <a href="../../products.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i>
                Quay lại
            </a>

        </div>

        <?php if (!empty($errors)): ?>

            <div class="alert alert-danger">

                <strong>Không thể thêm sản phẩm:</strong>

                <ul class="mb-0 mt-2">

                    <?php foreach ($errors as $error): ?>

                        <li><?= createEscape($error) ?></li>

                    <?php endforeach; ?>

                </ul>

            </div>

        <?php endif; ?>

        <div class="content-card">

            <div class="content-card-header">
                <div>
                    <h5>Thông tin sản phẩm</h5>
                    <p>Các trường có dấu * là bắt buộc.</p>
                </div>
            </div>

            <form method="POST" enctype="multipart/form-data">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= createEscape($_SESSION['csrf_token']) ?>"
                >

                <div class="row g-3">

                    <!-- MÃ SKU -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Mã SKU *
                        </label>

                        <input
                            type="text"
                            name="ma_sku"
                            class="form-control"
                            maxlength="100"
                            required
                            value="<?= createEscape($formData['ma_sku']) ?>"
                            placeholder="Ví dụ: HP-LAP-007"
                        >

                    </div>

                    <!-- TÊN SẢN PHẨM -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Tên sản phẩm *
                        </label>

                        <input
                            type="text"
                            name="ten_san_pham"
                            class="form-control"
                            maxlength="255"
                            required
                            value="<?= createEscape($formData['ten_san_pham']) ?>"
                            placeholder="Nhập tên sản phẩm"
                        >

                    </div>

                    <!-- DANH MỤC -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Danh mục *
                        </label>

                        <select
                            name="ma_danh_muc"
                            class="form-select"
                            required
                        >

                            <option value="">-- Chọn danh mục --</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?= (int)$category['ma_danh_muc'] ?>"
                                    <?= $formData['ma_danh_muc'] == $category['ma_danh_muc'] ? 'selected' : '' ?>
                                >
                                    <?= createEscape($category['ten_danh_muc']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- THƯƠNG HIỆU -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Thương hiệu
                        </label>

                        <select
                            name="ma_thuong_hieu"
                            class="form-select"
                        >

                            <option value="">-- Không chọn thương hiệu --</option>

                            <?php foreach ($brands as $brand): ?>

                                <option
                                    value="<?= (int)$brand['ma_thuong_hieu'] ?>"
                                    <?= $formData['ma_thuong_hieu'] == $brand['ma_thuong_hieu'] ? 'selected' : '' ?>
                                >
                                    <?= createEscape($brand['ten_thuong_hieu']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- GIÁ BÁN -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Giá bán (VNĐ) *
                        </label>

                        <input
                            type="number"
                            name="gia_ban"
                            class="form-control"
                            min="0"
                            max="9999999999999.99"
                            step="0.01"
                            required
                            value="<?= createEscape($formData['gia_ban']) ?>"
                            placeholder="Ví dụ: 15000000"
                        >

                    </div>

                    <!-- BẢO HÀNH -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Thời hạn bảo hành (tháng) *
                        </label>

                        <input
                            type="number"
                            name="thoi_han_bao_hanh"
                            class="form-control"
                            min="0"
                            max="65535"
                            step="1"
                            required
                            value="<?= createEscape($formData['thoi_han_bao_hanh']) ?>"
                        >

                    </div>

                    <!-- TRẠNG THÁI -->

                    <div class="col-md-6">

                        <label class="form-label">
                            Trạng thái *
                        </label>

                        <select
                            name="trang_thai"
                            class="form-select"
                            required
                        >

                            <option
                                value="ACTIVE"
                                <?= $formData['trang_thai'] === 'ACTIVE' ? 'selected' : '' ?>
                            >
                                Đang kinh doanh
                            </option>

                            <option
                                value="INACTIVE"
                                <?= $formData['trang_thai'] === 'INACTIVE' ? 'selected' : '' ?>
                            >
                                Ngừng kinh doanh
                            </option>

                        </select>

                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Quản lý serial *</label>
                        <select name="quan_ly_serial" class="form-select" required>
                            <option value="0" <?= $formData['quan_ly_serial'] === '0' ? 'selected' : '' ?>>Không</option>
                            <option value="1" <?= $formData['quan_ly_serial'] === '1' ? 'selected' : '' ?>>Có</option>
                        </select>
                        <small class="text-muted">Chọn khi tạo sản phẩm; không đổi tùy tiện sau khi có giao dịch kho.</small>
                    </div>
                    <!-- MÔ TẢ -->

                    <div class="col-12">

                        <label class="form-label">
                            Mô tả sản phẩm
                        </label>

                        <textarea
                            name="mo_ta"
                            class="form-control"
                            rows="4"
                            placeholder="Nhập thông tin mô tả sản phẩm..."
                        ><?= createEscape($formData['mo_ta']) ?></textarea>

                    </div>

                    <!-- ẢNH SẢN PHẨM -->

                    <div class="col-12">

                        <hr class="my-2">

                        <label class="form-label fw-semibold">
                            <i class="bi bi-images"></i>
                            Hình ảnh sản phẩm
                        </label>

                        <div class="product-image-upload">

                            <div class="text-center">

                                <i class="bi bi-cloud-arrow-up fs-1 text-primary"></i>

                                <h6 class="mt-2">
                                    Chọn hình ảnh sản phẩm
                                </h6>

                                <p class="product-image-note mb-3">
                                    Hỗ trợ JPG, JPEG, PNG, WEBP.
                                    Tối đa 5 ảnh, mỗi ảnh không quá 5 MB.
                                </p>

                                <input
                                    type="file"
                                    name="hinh_anh[]"
                                    id="productImages"
                                    class="form-control"
                                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                    multiple
                                >

                            </div>

                            <div
                                id="imagePreview"
                                class="product-image-preview"
                            ></div>

                            <div
                                id="imageCount"
                                class="product-image-note mt-3"
                            >
                                Chưa chọn ảnh nào.
                            </div>

                        </div>

                        <div class="form-text">
                            Chọn ảnh đại diện bằng cách đánh dấu vào ô
                            "Đặt làm ảnh đại diện" bên dưới ảnh tương ứng.
                            Ảnh đại diện sẽ được sử dụng làm ảnh chính của sản phẩm.
                        </div>

                    </div>

                </div>

                <hr class="my-4">

                <div class="d-flex gap-2">

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save"></i>
                        Lưu sản phẩm
                    </button>

                    <a href="../../products.php" class="btn btn-secondary">
                        Hủy
                    </a>

                </div>

            </form>

        </div>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const imageInput = document.getElementById('productImages');
    const previewContainer = document.getElementById('imagePreview');
    const imageCount = document.getElementById('imageCount');

    const maxImages = 5;
    const maxSize = 5 * 1024 * 1024;

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    let selectedFiles = [];

    function renderPreview() {

        previewContainer.innerHTML = '';

        if (selectedFiles.length === 0) {
            imageCount.textContent = 'Chưa chọn ảnh nào.';
            return;
        }

        selectedFiles.forEach(function (file, index) {

            const item = document.createElement('div');
            item.className = 'product-image-item';

            const image = document.createElement('img');
            const imageUrl = URL.createObjectURL(file);

            image.src = imageUrl;
            image.alt = file.name;

            image.onload = function () {
                URL.revokeObjectURL(imageUrl);
            };

            const mainLabel = document.createElement('span');
            mainLabel.className = 'main-image-label';
            mainLabel.textContent = 'Ảnh đại diện';
            mainLabel.style.display = 'none';

            const checkWrapper = document.createElement('div');
            checkWrapper.className = 'form-check';

            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'anh_dai_dien';
            radio.value = index;
            radio.className = 'form-check-input';
            radio.id = 'mainImage' + index;
            radio.checked = index === 0;

            const label = document.createElement('label');
            label.className = 'form-check-label';
            label.htmlFor = radio.id;
            label.textContent = 'Đặt làm ảnh đại diện';

            radio.addEventListener('change', function () {
                renderMainLabels();
            });

            checkWrapper.appendChild(radio);
            checkWrapper.appendChild(label);

            const fileName = document.createElement('span');
            fileName.className = 'image-name';
            fileName.textContent = file.name;

            item.appendChild(image);
            item.appendChild(mainLabel);
            item.appendChild(checkWrapper);
            item.appendChild(fileName);

            previewContainer.appendChild(item);
        });

        imageCount.textContent =
            'Đã chọn ' + selectedFiles.length + '/' + maxImages + ' ảnh.';

        renderMainLabels();
    }

    function renderMainLabels() {

        const radios = previewContainer.querySelectorAll(
            'input[name="anh_dai_dien"]'
        );

        const items = previewContainer.querySelectorAll(
            '.product-image-item'
        );

        items.forEach(function (item, index) {

            const label = item.querySelector('.main-image-label');

            if (radios[index] && radios[index].checked) {
                label.style.display = 'inline-block';
            } else {
                label.style.display = 'none';
            }
        });
    }

    imageInput.addEventListener('change', function () {

        const files = Array.from(imageInput.files);

        selectedFiles = [];

        if (files.length > maxImages) {

            alert('Mỗi sản phẩm chỉ được chọn tối đa 5 ảnh.');

            imageInput.value = '';
            renderPreview();

            return;
        }

        for (const file of files) {

            if (!allowedTypes.includes(file.type)) {
                alert('File ' + file.name + ' không đúng định dạng ảnh.');
                imageInput.value = '';
                selectedFiles = [];
                renderPreview();
                return;
            }

            if (file.size <= 0 || file.size > maxSize) {
                alert('File ' + file.name + ' vượt quá dung lượng 5 MB hoặc không hợp lệ.');
                imageInput.value = '';
                selectedFiles = [];
                renderPreview();
                return;
            }

            selectedFiles.push(file);
        }

        renderPreview();
    });

});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
