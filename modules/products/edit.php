<?php
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';
yeu_cau_quyen('products.view');
yeu_cau_quyen('products.edit');

// =====================================================
// HP COMPUTER
// FILE: modules/products/edit.php
// CHUC NANG: CAP NHAT SAN PHAM VA QUAN LY HINH ANH
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('editProductEscape')) {
    function editProductEscape($value)
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

/**
 * Xoa file anh, chi cho phep xoa trong uploads/products.
 */
if (!function_exists('editProductDeleteImageFile')) {
    function editProductDeleteImageFile($relativePath, $uploadDirectory)
    {
        $relativePath = str_replace('\\', '/', (string)$relativePath);

        $prefix = 'uploads/products/';

        if (strpos($relativePath, $prefix) !== 0) {
            return;
        }

        $fileName = basename($relativePath);

        if ($fileName === '' || $fileName === '.' || $fileName === '..') {
            return;
        }

        $filePath = $uploadDirectory . DIRECTORY_SEPARATOR . $fileName;

        if (is_file($filePath)) {
            @unlink($filePath);
        }
    }
}

// =====================================================
// 2. CAU HINH HINH ANH
// =====================================================

$maxImages = 5;
$maxImageSize = 5 * 1024 * 1024;

$allowedImageTypes = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

$uploadDirectory = __DIR__ . '/../../uploads/products';
$uploadRelativeDirectory = 'uploads/products';

$errors = [];
$uploadedImages = [];
$savedFiles = [];
$filesToDelete = [];

// =====================================================
// 3. KIEM TRA MA SAN PHAM
// =====================================================

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header('Location: ' . BASE_URL . '/products.php');
    exit;
}

// =====================================================
// 4. LAY THONG TIN SAN PHAM
// =====================================================

$stmt = $pdo->prepare("
    SELECT *
    FROM san_pham
    WHERE ma_san_pham = :id
    LIMIT 1
");

$stmt->execute([':id' => $id]);

$product = $stmt->fetch();

if (!$product) {
    header('Location: ' . BASE_URL . '/products.php');
    exit;
}

// =====================================================
// 5. LAY DANH SACH ANH SAN PHAM
// =====================================================

$stmt = $pdo->prepare("
    SELECT
        ma_hinh_anh,
        ma_san_pham,
        duong_dan_anh,
        la_anh_dai_dien,
        ngay_tao
    FROM hinh_anh_san_pham
    WHERE ma_san_pham = :id
    ORDER BY
        la_anh_dai_dien DESC,
        ma_hinh_anh ASC
");

$stmt->execute([':id' => $id]);

$productImages = $stmt->fetchAll();

// =====================================================
// 6. LAY DANH MUC VA THUONG HIEU
// =====================================================

$categories = $pdo->query("
    SELECT ma_danh_muc, ten_danh_muc
    FROM danh_muc
    ORDER BY ten_danh_muc ASC
")->fetchAll();

$brands = $pdo->query("
    SELECT ma_thuong_hieu, ten_thuong_hieu
    FROM thuong_hieu
    ORDER BY ten_thuong_hieu ASC
")->fetchAll();

// =====================================================
// 7. KHOI TAO CSRF TOKEN
// =====================================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// =====================================================
// 8. XU LY CAP NHAT
// =====================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ---------------------------------------------
    // 8.1. LAY DU LIEU FORM
    // ---------------------------------------------

    $csrfToken = $_POST['csrf_token'] ?? '';

    $sku = trim((string)($_POST['ma_sku'] ?? ''));
    $name = trim((string)($_POST['ten_san_pham'] ?? ''));

    $categoryInput = trim((string)($_POST['ma_danh_muc'] ?? ''));
    $categoryId = ctype_digit($categoryInput)
        ? (int)$categoryInput
        : 0;

    $brandId = trim((string)($_POST['ma_thuong_hieu'] ?? ''));

    $priceInput = trim((string)($_POST['gia_ban'] ?? ''));

    $warrantyInput = trim(
        (string)($_POST['thoi_han_bao_hanh'] ?? '')
    );

    $description = trim((string)($_POST['mo_ta'] ?? ''));

    $status = $_POST['trang_thai'] ?? '';

    // Danh sach anh muon xoa
    $deleteImageIds = $_POST['xoa_anh'] ?? [];

    // Anh dai dien duoc chon
    $selectedMainImage = $_POST['anh_dai_dien'] ?? '';

    // ---------------------------------------------
    // 8.2. KIEM TRA CSRF
    // ---------------------------------------------

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    }

    // ---------------------------------------------
    // 8.3. KIEM TRA SKU
    // ---------------------------------------------

    if ($sku === '') {
        $errors[] = 'Vui lòng nhập mã SKU.';
    } elseif (mb_strlen($sku) > 100) {
        $errors[] = 'Mã SKU không được vượt quá 100 ký tự.';
    }

    // ---------------------------------------------
    // 8.4. KIEM TRA TEN SAN PHAM
    // ---------------------------------------------

    if ($name === '') {
        $errors[] = 'Vui lòng nhập tên sản phẩm.';
    } elseif (mb_strlen($name) > 255) {
        $errors[] = 'Tên sản phẩm không được vượt quá 255 ký tự.';
    }

    // ---------------------------------------------
    // 8.5. KIEM TRA DANH MUC
    // ---------------------------------------------

    if ($categoryId <= 0) {
        $errors[] = 'Vui lòng chọn danh mục sản phẩm.';
    } else {
        $checkCategory = $pdo->prepare("
            SELECT COUNT(*)
            FROM danh_muc
            WHERE ma_danh_muc = :id
        ");

        $checkCategory->execute([
            ':id' => $categoryId
        ]);

        if ((int)$checkCategory->fetchColumn() === 0) {
            $errors[] = 'Danh mục được chọn không tồn tại.';
        }
    }

    // ---------------------------------------------
    // 8.6. KIEM TRA THUONG HIEU
    // ---------------------------------------------

    if ($brandId !== '') {

        if (!ctype_digit($brandId)) {
            $errors[] = 'Thương hiệu không hợp lệ.';
        } else {
            $checkBrand = $pdo->prepare("
                SELECT COUNT(*)
                FROM thuong_hieu
                WHERE ma_thuong_hieu = :id
            ");

            $checkBrand->execute([
                ':id' => (int)$brandId
            ]);

            if ((int)$checkBrand->fetchColumn() === 0) {
                $errors[] = 'Thương hiệu được chọn không tồn tại.';
            }
        }
    }

    // ---------------------------------------------
    // 8.7. KIEM TRA GIA BAN
    // ---------------------------------------------

    if (
        $priceInput === '' ||
        !is_numeric($priceInput) ||
        !is_finite((float)$priceInput) ||
        (float)$priceInput < 0 ||
        (float)$priceInput > 9999999999999.99
    ) {
        $errors[] = 'Giá bán phải là số hợp lệ và không được âm.';
    }

    // ---------------------------------------------
    // 8.8. KIEM TRA BAO HANH
    // ---------------------------------------------

    if (
        $warrantyInput === '' ||
        !ctype_digit($warrantyInput) ||
        (float)$warrantyInput > 2147483647
    ) {
        $errors[] = 'Thời hạn bảo hành phải là số tháng hợp lệ.';
    }

    // ---------------------------------------------
    // 8.9. KIEM TRA TRANG THAI
    // ---------------------------------------------

    if (!in_array($status, ['ACTIVE', 'INACTIVE'], true)) {
        $errors[] = 'Trạng thái sản phẩm không hợp lệ.';
    }

    // ---------------------------------------------
    // 8.10. KIEM TRA SKU TRUNG
    // ---------------------------------------------

    if ($sku !== '') {

        $checkSku = $pdo->prepare("
            SELECT COUNT(*)
            FROM san_pham
            WHERE ma_sku = :sku
            AND ma_san_pham != :id
        ");

        $checkSku->execute([
            ':sku' => $sku,
            ':id' => $id
        ]);

        if ((int)$checkSku->fetchColumn() > 0) {
            $errors[] = 'Mã SKU đã tồn tại. Vui lòng nhập mã khác.';
        }
    }

    // ---------------------------------------------
    // 8.11. KIEM TRA DANH SACH ANH XOA
    // ---------------------------------------------

    if (!is_array($deleteImageIds)) {
        $deleteImageIds = [];
        $errors[] = 'Danh sách ảnh cần xóa không hợp lệ.';
    }

    $deleteImageIds = array_values(
        array_unique(
            array_filter(
                $deleteImageIds,
                function ($value) {
                    return is_scalar($value) &&
                        ctype_digit((string)$value) &&
                        (int)$value > 0;
                }
            )
        )
    );

    $deleteImageIds = array_map('intval', $deleteImageIds);

    $existingImageMap = [];

    foreach ($productImages as $image) {
        $existingImageMap[(int)$image['ma_hinh_anh']] = $image;
    }

    foreach ($deleteImageIds as $deleteId) {
        if (!isset($existingImageMap[$deleteId])) {
            $errors[] = 'Có ảnh cần xóa không thuộc sản phẩm này.';
            break;
        }
    }

    // ---------------------------------------------
    // 8.12. KIEM TRA ANH TAI LEN
    // ---------------------------------------------

    if (isset($_FILES['hinh_anh'])) {

        $imageFiles = $_FILES['hinh_anh'];

        if (
            !isset(
                $imageFiles['name'],
                $imageFiles['tmp_name'],
                $imageFiles['error'],
                $imageFiles['size']
            ) ||
            !is_array($imageFiles['name']) ||
            !is_array($imageFiles['tmp_name']) ||
            !is_array($imageFiles['error']) ||
            !is_array($imageFiles['size'])
        ) {
            $errors[] = 'Dữ liệu ảnh tải lên không hợp lệ.';
        } else {

            $fileCount = count($imageFiles['name']);
            $actualImageCount = 0;

            foreach ($imageFiles['error'] as $errorCode) {
                if ($errorCode !== UPLOAD_ERR_NO_FILE) {
                    $actualImageCount++;
                }
            }

            if ($actualImageCount > $maxImages) {
                $errors[] = 'Mỗi lần chỉ được tải lên tối đa 5 ảnh.';
            }

            if ($actualImageCount > 0) {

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
                            $errors[] = 'Có ảnh tải lên không thành công.';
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

                        $imageInfo = @getimagesize($tmpName);

                        if ($imageInfo === false) {
                            $errors[] = 'Một trong các file tải lên không phải ảnh hợp lệ.';
                            continue;
                        }

                        $uploadedImages[] = [
                            'tmp_name' => $tmpName,
                            'extension' => $allowedImageTypes[$mimeType]
                        ];
                    }

                    finfo_close($finfo);
                }
            }
        }
    }

    // ---------------------------------------------
    // 8.13. KIEM TRA TONG SO ANH
    // ---------------------------------------------

    $remainingImageCount = count($productImages)
        - count($deleteImageIds);

    $newImageCount = count($uploadedImages);

    $finalImageCount = $remainingImageCount + $newImageCount;

    if ($finalImageCount < 0) {
        $errors[] = 'Danh sách ảnh sản phẩm không hợp lệ.';
    } elseif ($finalImageCount > $maxImages) {
        $errors[] = 'Tổng số ảnh của một sản phẩm không được vượt quá 5.';
    }

    // ---------------------------------------------
    // 8.14. XAC DINH ANH DAI DIEN
    // ---------------------------------------------

    $remainingImages = [];

    foreach ($productImages as $image) {

        $imageId = (int)$image['ma_hinh_anh'];

        if (!in_array($imageId, $deleteImageIds, true)) {
            $remainingImages[] = $image;
        }
    }

    $mainImageToken = '';

    if ($finalImageCount > 0) {

        if (!is_string($selectedMainImage)) {
            $selectedMainImage = '';
        }

        if ($selectedMainImage !== '') {

            $mainImageToken = $selectedMainImage;

        } else {

            // Neu khong gui lua chon moi, giu anh dai dien cu
            foreach ($remainingImages as $image) {

                if ((int)$image['la_anh_dai_dien'] === 1) {
                    $mainImageToken = 'existing_' . (int)$image['ma_hinh_anh'];
                    break;
                }
            }

            // Neu khong con anh dai dien cu, chon anh dau tien
            if ($mainImageToken === '') {

                if (!empty($remainingImages)) {
                    $mainImageToken = 'existing_'
                        . (int)$remainingImages[0]['ma_hinh_anh'];

                } elseif (!empty($uploadedImages)) {
                    $mainImageToken = 'new_0';
                }
            }
        }

        $validMainImage = false;

        if (preg_match('/^existing_(\d+)$/', $mainImageToken, $matches)) {

            $mainId = (int)$matches[1];

            foreach ($remainingImages as $image) {
                if ((int)$image['ma_hinh_anh'] === $mainId) {
                    $validMainImage = true;
                    break;
                }
            }

        } elseif (preg_match('/^new_(\d+)$/', $mainImageToken, $matches)) {

            $mainIndex = (int)$matches[1];

            if (isset($uploadedImages[$mainIndex])) {
                $validMainImage = true;
            }
        }

        if (!$validMainImage) {
            $errors[] = 'Vui lòng chọn một ảnh đại diện hợp lệ.';
        }
    }

    // =================================================
    // 9. LUU THONG TIN VA QUAN LY ANH
    // =================================================

    if (empty($errors)) {

        try {

            // -----------------------------------------
            // 9.1. TAO THU MUC NEU CO ANH MOI
            // -----------------------------------------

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

            // -----------------------------------------
            // 9.2. KHOA VA KIEM TRA SAN PHAM
            // -----------------------------------------

            $stmtLock = $pdo->prepare("
                SELECT trang_thai
                FROM san_pham
                WHERE ma_san_pham = :id
                FOR UPDATE
            ");

            $stmtLock->execute([':id' => $id]);

            $lockedStatus = $stmtLock->fetchColumn();
            if ($lockedStatus === false) {
                throw new RuntimeException(
                    'Sản phẩm không còn tồn tại.'
                );
            }

            // -----------------------------------------
            // 9.3. CAP NHAT THONG TIN SAN PHAM
            // -----------------------------------------

            if (!co_quyen('products.delete')) { $status = (string)$lockedStatus; }
            $sql = "
                UPDATE san_pham
                SET
                    ma_sku = :sku,
                    ten_san_pham = :name,
                    ma_danh_muc = :category,
                    ma_thuong_hieu = :brand,
                    gia_ban = :price,
                    thoi_han_bao_hanh = :warranty,
                    mo_ta = :description,
                    trang_thai = :status,
                    ngay_cap_nhat = NOW()
                WHERE ma_san_pham = :id
            ";

            $stmtUpdate = $pdo->prepare($sql);

            $stmtUpdate->execute([
                ':sku' => $sku,
                ':name' => $name,
                ':category' => $categoryId,
                ':brand' => $brandId === '' ? null : (int)$brandId,
                ':price' => (float)$priceInput,
                ':warranty' => (int)$warrantyInput,
                ':description' => $description !== '' ? $description : null,
                ':status' => $status,
                ':id' => $id
            ]);

            // -----------------------------------------
            // 9.4. KHOA DANH SACH ANH HIEN TAI
            // -----------------------------------------

            $stmtImages = $pdo->prepare("
                SELECT
                    ma_hinh_anh,
                    duong_dan_anh,
                    la_anh_dai_dien
                FROM hinh_anh_san_pham
                WHERE ma_san_pham = :id
                FOR UPDATE
            ");

            $stmtImages->execute([':id' => $id]);

            $lockedImages = $stmtImages->fetchAll();

            $lockedImageMap = [];

            foreach ($lockedImages as $image) {
                $lockedImageMap[(int)$image['ma_hinh_anh']] = $image;
            }

            // Kiem tra lai cac anh can xoa
            foreach ($deleteImageIds as $deleteId) {

                if (!isset($lockedImageMap[$deleteId])) {
                    throw new RuntimeException(
                        'Danh sách ảnh đã thay đổi. Vui lòng tải lại trang.'
                    );
                }
            }

            // -----------------------------------------
            // 9.5. XOA ANH TRONG DATABASE
            // -----------------------------------------

            if (!empty($deleteImageIds)) {

                $deleteStmt = $pdo->prepare("
                    DELETE FROM hinh_anh_san_pham
                    WHERE ma_hinh_anh = :image_id
                    AND ma_san_pham = :product_id
                ");

                foreach ($deleteImageIds as $deleteId) {

                    $deleteStmt->execute([
                        ':image_id' => $deleteId,
                        ':product_id' => $id
                    ]);

                    // Chi xoa file sau khi commit
                    $filesToDelete[] = $lockedImageMap[$deleteId]['duong_dan_anh'];
                }
            }

            // -----------------------------------------
            // 9.6. THEM ANH MOI
            // -----------------------------------------

            $insertImage = $pdo->prepare("
                INSERT INTO hinh_anh_san_pham (
                    ma_san_pham,
                    duong_dan_anh,
                    la_anh_dai_dien
                ) VALUES (
                    :product_id,
                    :image_path,
                    0
                )
            ");

            $newImageIds = [];

            foreach ($uploadedImages as $index => $image) {

                $fileName = bin2hex(random_bytes(16))
                    . '.'
                    . $image['extension'];

                $destination = $uploadDirectory
                    . DIRECTORY_SEPARATOR
                    . $fileName;

                $relativePath = $uploadRelativeDirectory
                    . '/'
                    . $fileName;

                if (!move_uploaded_file(
                    $image['tmp_name'],
                    $destination
                )) {
                    throw new RuntimeException(
                        'Không thể lưu một trong các ảnh sản phẩm.'
                    );
                }

                $savedFiles[] = $destination;

                $insertImage->execute([
                    ':product_id' => $id,
                    ':image_path' => $relativePath
                ]);

                $newImageIds[$index] = (int)$pdo->lastInsertId();
            }

            // -----------------------------------------
            // 9.7. CAP NHAT ANH DAI DIEN
            // -----------------------------------------

            // Dat tat ca anh ve khong phai anh dai dien
            $resetMain = $pdo->prepare("
                UPDATE hinh_anh_san_pham
                SET la_anh_dai_dien = 0
                WHERE ma_san_pham = :id
            ");

            $resetMain->execute([':id' => $id]);

            $mainImageId = null;

            if (
                preg_match('/^existing_(\d+)$/', $mainImageToken, $matches)
            ) {
                $mainImageId = (int)$matches[1];

            } elseif (
                preg_match('/^new_(\d+)$/', $mainImageToken, $matches)
            ) {
                $mainIndex = (int)$matches[1];

                if (isset($newImageIds[$mainIndex])) {
                    $mainImageId = $newImageIds[$mainIndex];
                }
            }

            if ($mainImageId !== null) {

                $setMain = $pdo->prepare("
                    UPDATE hinh_anh_san_pham
                    SET la_anh_dai_dien = 1
                    WHERE ma_hinh_anh = :image_id
                    AND ma_san_pham = :product_id
                ");

                $setMain->execute([
                    ':image_id' => $mainImageId,
                    ':product_id' => $id
                ]);

                if ($setMain->rowCount() === 0) {

                    // Kiem tra lai truong hop anh da co gia tri 1
                    $checkMain = $pdo->prepare("
                        SELECT COUNT(*)
                        FROM hinh_anh_san_pham
                        WHERE ma_hinh_anh = :image_id
                        AND ma_san_pham = :product_id
                        AND la_anh_dai_dien = 1
                    ");

                    $checkMain->execute([
                        ':image_id' => $mainImageId,
                        ':product_id' => $id
                    ]);

                    if ((int)$checkMain->fetchColumn() === 0) {
                        throw new RuntimeException(
                            'Không thể cập nhật ảnh đại diện.'
                        );
                    }
                }
            }

            // -----------------------------------------
            // 9.8. KIEM TRA SO LUONG ANH CUOI CUNG
            // -----------------------------------------

            $checkFinalImages = $pdo->prepare("
                SELECT COUNT(*)
                FROM hinh_anh_san_pham
                WHERE ma_san_pham = :id
            ");

            $checkFinalImages->execute([':id' => $id]);

            $actualFinalCount = (int)$checkFinalImages->fetchColumn();

            if ($actualFinalCount > $maxImages) {
                throw new RuntimeException(
                    'Số lượng ảnh sản phẩm vượt quá giới hạn cho phép.'
                );
            }

            // -----------------------------------------
            // 9.9. HOAN TAT TRANSACTION
            // -----------------------------------------

            $pdo->commit();

            // Chi xoa file vat ly sau khi database commit
            foreach ($filesToDelete as $relativePath) {
                editProductDeleteImageFile(
                    $relativePath,
                    $uploadDirectory
                );
            }

            // Tao CSRF token moi
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header(
                'Location: ' . BASE_URL . '/products.php?updated=1'
            );
            exit;

        } catch (RuntimeException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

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
                $errors[] = 'Mã SKU đã tồn tại hoặc dữ liệu vi phạm ràng buộc.';
            } else {
                $errors[] = 'Không thể cập nhật sản phẩm. Vui lòng thử lại.';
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

            $errors[] = 'Đã xảy ra lỗi khi cập nhật sản phẩm.';
        }
    }

    // ---------------------------------------------
    // 9.10. GIU LAI DU LIEU FORM NEU CO LOI
    // ---------------------------------------------

    $product['ma_sku'] = $sku;
    $product['ten_san_pham'] = $name;
    $product['ma_danh_muc'] = $categoryId;
    $product['ma_thuong_hieu'] = $brandId;
    $product['gia_ban'] = $priceInput;
    $product['thoi_han_bao_hanh'] = $warrantyInput;
    $product['mo_ta'] = $description;
    $product['trang_thai'] = $status;

    // Neu co loi, cap nhat lai danh sach anh hien tai
    $stmt = $pdo->prepare("
        SELECT
            ma_hinh_anh,
            ma_san_pham,
            duong_dan_anh,
            la_anh_dai_dien,
            ngay_tao
        FROM hinh_anh_san_pham
        WHERE ma_san_pham = :id
        ORDER BY
            la_anh_dai_dien DESC,
            ma_hinh_anh ASC
    ");

    $stmt->execute([':id' => $id]);

    $productImages = $stmt->fetchAll();
}

// =====================================================
// 10. GIAO DIEN
// =====================================================

$pageTitle = 'Cập nhật sản phẩm';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/navbar.php';

?>

<style>
.edit-product-images {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(170px, 1fr));
    gap: 16px;
}

.edit-product-image {
    position: relative;
    padding: 10px;
    border: 1px solid #dee2e6;
    border-radius: 10px;
    background: #fff;
}

.edit-product-image img {
    width: 100%;
    height: 145px;
    object-fit: contain;
    background: #f8f9fa;
    border-radius: 7px;
}

.edit-product-image .main-label {
    position: absolute;
    top: 17px;
    left: 17px;
    padding: 4px 8px;
    border-radius: 5px;
    background: #198754;
    color: white;
    font-size: 11px;
}

.edit-product-image .image-path {
    display: block;
    margin-top: 8px;
    font-size: 11px;
    color: #6c757d;
    overflow-wrap: anywhere;
}

.edit-product-upload {
    border: 2px dashed #ced4da;
    border-radius: 10px;
    padding: 20px;
    background: #f8f9fa;
}

.edit-product-note {
    font-size: 13px;
    color: #6c757d;
}

.edit-product-image.deleted {
    opacity: 0.45;
    border-color: #dc3545;
}

.edit-product-image.deleted img {
    filter: grayscale(1);
}

@media (max-width: 576px) {
    .edit-product-images {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
</style>

<div class="admin-layout">

    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>

    <main class="main-content">

        <div class="container-fluid px-0">

            <!-- TIÊU ĐỀ -->

            <div class="page-heading mb-4">

                <div>
                    <h4 class="mb-1">Cập nhật sản phẩm</h4>

                    <p class="text-muted mb-0">
                        Chỉnh sửa thông tin và hình ảnh sản phẩm trong hệ thống.
                    </p>
                </div>

            </div>

            <!-- THÔNG BÁO LỖI -->

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">

                    <strong>
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        Có lỗi xảy ra:
                    </strong>

                    <ul class="mb-0 mt-2">

                        <?php foreach ($errors as $error): ?>

                            <li><?= editProductEscape($error) ?></li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>

            <!-- FORM CẬP NHẬT -->

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-white py-3">

                    <h6 class="mb-0 fw-bold">
                        <i class="bi bi-pencil-square"></i>
                        Thông tin sản phẩm
                    </h6>

                </div>

                <div class="card-body">

                    <form
                        method="POST"
                        enctype="multipart/form-data"
                        id="editProductForm"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= editProductEscape($_SESSION['csrf_token']) ?>"
                        >

                        <div class="row g-3">

                            <!-- SKU -->

                            <div class="col-md-6">

                                <label class="form-label">
                                    Mã SKU <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="ma_sku"
                                    class="form-control"
                                    maxlength="100"
                                    required
                                    value="<?= editProductEscape($product['ma_sku']) ?>"
                                >

                            </div>

                            <!-- TÊN SẢN PHẨM -->

                            <div class="col-md-6">

                                <label class="form-label">
                                    Tên sản phẩm <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="text"
                                    name="ten_san_pham"
                                    class="form-control"
                                    maxlength="255"
                                    required
                                    value="<?= editProductEscape($product['ten_san_pham']) ?>"
                                >

                            </div>

                            <!-- DANH MỤC -->

                            <div class="col-md-6">

                                <label class="form-label">
                                    Danh mục <span class="text-danger">*</span>
                                </label>

                                <select
                                    name="ma_danh_muc"
                                    class="form-select"
                                    required
                                >

                                    <option value="">
                                        -- Chọn danh mục --
                                    </option>

                                    <?php foreach ($categories as $item): ?>

                                        <option
                                            value="<?= (int)$item['ma_danh_muc'] ?>"
                                            <?= (string)$product['ma_danh_muc'] === (string)$item['ma_danh_muc'] ? 'selected' : '' ?>
                                        >
                                            <?= editProductEscape($item['ten_danh_muc']) ?>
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

                                    <option value="">
                                        -- Không chọn thương hiệu --
                                    </option>

                                    <?php foreach ($brands as $item): ?>

                                        <option
                                            value="<?= (int)$item['ma_thuong_hieu'] ?>"
                                            <?= (string)$product['ma_thuong_hieu'] === (string)$item['ma_thuong_hieu'] ? 'selected' : '' ?>
                                        >
                                            <?= editProductEscape($item['ten_thuong_hieu']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- GIÁ BÁN -->

                            <div class="col-md-6">

                                <label class="form-label">
                                    Giá bán (VNĐ) <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="number"
                                    name="gia_ban"
                                    class="form-control"
                                    min="0"
                                    max="9999999999999.99"
                                    step="0.01"
                                    required
                                    value="<?= editProductEscape($product['gia_ban']) ?>"
                                >

                            </div>

                            <!-- BẢO HÀNH -->

                            <div class="col-md-6">

                                <label class="form-label">
                                    Thời hạn bảo hành (tháng)
                                </label>

                                <input
                                    type="number"
                                    name="thoi_han_bao_hanh"
                                    class="form-control"
                                    min="0"
                                    max="2147483647"
                                    step="1"
                                    required
                                    value="<?= editProductEscape($product['thoi_han_bao_hanh']) ?>"
                                >

                            </div>

                            <!-- TRẠNG THÁI -->
                            <?php if (co_quyen('products.delete')): ?>

                            <div class="col-md-6">

                                <label class="form-label">
                                    Trạng thái kinh doanh
                                </label>

                                <select
                                    name="trang_thai"
                                    class="form-select"
                                    required
                                >

                                    <option
                                        value="ACTIVE"
                                        <?= $product['trang_thai'] === 'ACTIVE' ? 'selected' : '' ?>
                                    >
                                        Đang kinh doanh
                                    </option>

                                    <option
                                        value="INACTIVE"
                                        <?= $product['trang_thai'] === 'INACTIVE' ? 'selected' : '' ?>
                                    >
                                        Ngừng kinh doanh
                                    </option>

                                </select>

                            </div>

                            <?php else: ?>
                            <input type="hidden" name="trang_thai" value="<?= editProductEscape($product['trang_thai']) ?>">
                            <?php endif; ?>
                            <!-- MÔ TẢ -->

                            <div class="col-12">

                                <label class="form-label">
                                    Mô tả sản phẩm
                                </label>

                                <textarea
                                    name="mo_ta"
                                    class="form-control"
                                    rows="5"
                                ><?= editProductEscape($product['mo_ta']) ?></textarea>

                            </div>

                        </div>

                        <hr class="my-4">

                        <!-- QUẢN LÝ ẢNH -->

                        <div class="mb-3">

                            <h6 class="fw-bold mb-1">
                                <i class="bi bi-images"></i>
                                Quản lý hình ảnh sản phẩm
                            </h6>

                            <p class="edit-product-note mb-3">
                                Sản phẩm được phép có tối đa 5 ảnh.
                                Chọn một ảnh làm ảnh đại diện.
                            </p>

                            <?php if (!empty($productImages)): ?>

                                <div
                                    class="edit-product-images mb-4"
                                    id="existingImageList"
                                >

                                    <?php foreach ($productImages as $image): ?>

                                        <?php
                                        $imageId = (int)$image['ma_hinh_anh'];

                                        $isDeleted = in_array(
                                            $imageId,
                                            array_map('intval', $deleteImageIds ?? []),
                                            true
                                        );

                                        $isMain = (int)$image['la_anh_dai_dien'] === 1;
                                        ?>

                                        <div
                                            class="edit-product-image <?= $isDeleted ? 'deleted' : '' ?>"
                                            data-image-card
                                        >

                                            <img
                                                src="<?= editProductEscape(BASE_URL . '/' . ltrim($image['duong_dan_anh'], '/')) ?>"
                                                alt="Ảnh sản phẩm"
                                            >

                                            <?php if ($isMain): ?>

                                                <span
                                                    class="main-label"
                                                    data-main-label
                                                    <?= $isDeleted ? 'style="display:none"' : '' ?>
                                                >
                                                    Ảnh đại diện
                                                </span>

                                            <?php else: ?>

                                                <span
                                                    class="main-label"
                                                    data-main-label
                                                    style="display:none"
                                                >
                                                    Ảnh đại diện
                                                </span>

                                            <?php endif; ?>

                                            <div class="form-check mt-3">

                                                <input
                                                    type="radio"
                                                    class="form-check-input main-image-radio"
                                                    name="anh_dai_dien"
                                                    value="existing_<?= $imageId ?>"
                                                    id="main_existing_<?= $imageId ?>"
                                                    <?= $isMain && !$isDeleted ? 'checked' : '' ?>
                                                    <?= $isDeleted ? 'disabled' : '' ?>
                                                >

                                                <label
                                                    class="form-check-label"
                                                    for="main_existing_<?= $imageId ?>"
                                                >
                                                    Ảnh đại diện
                                                </label>

                                            </div>

                                            <div class="form-check mt-2">

                                                <input
                                                    type="checkbox"
                                                    class="form-check-input delete-image-checkbox"
                                                    name="xoa_anh[]"
                                                    value="<?= $imageId ?>"
                                                    id="delete_image_<?= $imageId ?>"
                                                    <?= $isDeleted ? 'checked' : '' ?>
                                                >

                                                <label
                                                    class="form-check-label text-danger"
                                                    for="delete_image_<?= $imageId ?>"
                                                >
                                                    Xóa ảnh này
                                                </label>

                                            </div>

                                            <span class="image-path">
                                                <?= editProductEscape($image['duong_dan_anh']) ?>
                                            </span>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php else: ?>

                                <div class="alert alert-light border">
                                    Sản phẩm hiện chưa có hình ảnh.
                                </div>

                            <?php endif; ?>

                        </div>

                        <!-- TẢI ẢNH MỚI -->

                        <div class="edit-product-upload">

                            <label class="form-label fw-semibold">
                                <i class="bi bi-cloud-arrow-up"></i>
                                Thêm hình ảnh mới
                            </label>

                            <input
                                type="file"
                                name="hinh_anh[]"
                                id="newProductImages"
                                class="form-control"
                                accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                                multiple
                            >

                            <p class="edit-product-note mt-2 mb-0">
                                Hỗ trợ JPG, JPEG, PNG, WEBP.
                                Tối đa 5 ảnh tải lên mỗi lần,
                                mỗi ảnh không quá 5 MB.
                            </p>

                            <div
                                class="edit-product-images mt-3"
                                id="newImagePreview"
                            ></div>

                            <div
                                class="edit-product-note mt-2"
                                id="newImageCount"
                            >
                                Chưa chọn ảnh mới.
                            </div>

                        </div>

                        <hr class="my-4">

                        <!-- NÚT CHỨC NĂNG -->

                        <div class="d-flex gap-2">

                            <button
                                type="submit"
                                class="btn btn-primary"
                            >
                                <i class="bi bi-save"></i>
                                Lưu thay đổi
                            </button>

                            <a
                                href="<?= BASE_URL ?>/products.php"
                                class="btn btn-outline-secondary"
                            >
                                <i class="bi bi-arrow-left"></i>
                                Quay lại
                            </a>

                        </div>

                    </form>

                </div>

            </div>

        </div>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('editProductForm');

    const imageInput = document.getElementById('newProductImages');

    const previewContainer = document.getElementById('newImagePreview');

    const imageCount = document.getElementById('newImageCount');

    const existingImageList = document.getElementById('existingImageList');

    const maxImages = 5;

    const maxSize = 5 * 1024 * 1024;

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    // -----------------------------------------
    // CAP NHAT ANH DAI DIEN
    // -----------------------------------------

    function updateMainLabels() {

        document.querySelectorAll('[data-image-card]').forEach(function (card) {

            const radio = card.querySelector('.main-image-radio');

            const label = card.querySelector('[data-main-label]');

            if (radio && label) {
                label.style.display = radio.checked ? 'inline-block' : 'none';
            }
        });

        previewContainer.querySelectorAll('.new-image-card').forEach(function (card) {

            const radio = card.querySelector('.main-image-radio');

            const label = card.querySelector('.main-label');

            if (radio && label) {
                label.style.display = radio.checked ? 'inline-block' : 'none';
            }
        });
    }

    // -----------------------------------------
    // KIEM TRA ANH BI XOA
    // -----------------------------------------

    function updateDeletedImages() {

        const deleteCheckboxes = document.querySelectorAll(
            '.delete-image-checkbox'
        );

        deleteCheckboxes.forEach(function (checkbox) {

            const card = checkbox.closest('[data-image-card]');

            if (!card) {
                return;
            }

            card.classList.toggle('deleted', checkbox.checked);

            const radio = card.querySelector('.main-image-radio');

            if (radio) {
                radio.disabled = checkbox.checked;

                if (checkbox.checked && radio.checked) {
                    radio.checked = false;
                }
            }
        });

        // Neu anh dai dien bi xoa, chon anh con lai dau tien
        const checkedMain = document.querySelector(
            '.main-image-radio:checked:not(:disabled)'
        );

        if (!checkedMain) {

            const firstAvailable = document.querySelector(
                '.main-image-radio:not(:disabled)'
            );

            if (firstAvailable) {
                firstAvailable.checked = true;
            } else {
                const firstNew = previewContainer.querySelector(
                    '.main-image-radio'
                );

                if (firstNew) {
                    firstNew.checked = true;
                }
            }
        }

        updateMainLabels();
    }

    document.querySelectorAll('.delete-image-checkbox').forEach(function (checkbox) {

        checkbox.addEventListener('change', updateDeletedImages);

    });

    // -----------------------------------------
    // XEM TRUOC ANH MOI
    // -----------------------------------------

    imageInput.addEventListener('change', function () {

        previewContainer.innerHTML = '';

        const files = Array.from(imageInput.files);

        if (files.length > maxImages) {

            alert('Mỗi lần chỉ được chọn tối đa 5 ảnh.');

            imageInput.value = '';

            imageCount.textContent = 'Chưa chọn ảnh mới.';

            return;
        }

        for (const file of files) {

            if (!allowedTypes.includes(file.type)) {

                alert('File ' + file.name + ' không đúng định dạng ảnh.');

                imageInput.value = '';

                previewContainer.innerHTML = '';

                imageCount.textContent = 'Chưa chọn ảnh mới.';

                return;
            }

            if (file.size <= 0 || file.size > maxSize) {

                alert('File ' + file.name + ' vượt quá dung lượng 5 MB hoặc không hợp lệ.');

                imageInput.value = '';

                previewContainer.innerHTML = '';

                imageCount.textContent = 'Chưa chọn ảnh mới.';

                return;
            }
        }

        files.forEach(function (file, index) {

            const card = document.createElement('div');

            card.className = 'edit-product-image new-image-card';

            const image = document.createElement('img');

            const imageUrl = URL.createObjectURL(file);

            image.src = imageUrl;

            image.alt = file.name;

            image.onload = function () {
                URL.revokeObjectURL(imageUrl);
            };

            const mainLabel = document.createElement('span');

            mainLabel.className = 'main-label';

            mainLabel.textContent = 'Ảnh đại diện';

            mainLabel.style.display = 'none';

            const checkWrapper = document.createElement('div');

            checkWrapper.className = 'form-check mt-3';

            const radio = document.createElement('input');

            radio.type = 'radio';

            radio.className = 'form-check-input main-image-radio';

            radio.name = 'anh_dai_dien';

            radio.value = 'new_' + index;

            radio.id = 'main_new_' + index;

            const existingMain = document.querySelector(
                '.main-image-radio:checked:not(:disabled)'
            );

            // Neu chua co anh nao duoc chon lam dai dien
            // thi chon anh moi dau tien
            if (
                index === 0 &&
                !existingMain &&
                !document.querySelector('.main-image-radio:checked')
            ) {
                radio.checked = true;
            }

            radio.addEventListener('change', updateMainLabels);

            const label = document.createElement('label');

            label.className = 'form-check-label';

            label.htmlFor = radio.id;

            label.textContent = 'Đặt làm ảnh đại diện';

            checkWrapper.appendChild(radio);

            checkWrapper.appendChild(label);

            const fileName = document.createElement('span');

            fileName.className = 'image-path';

            fileName.textContent = file.name;

            card.appendChild(image);

            card.appendChild(mainLabel);

            card.appendChild(checkWrapper);

            card.appendChild(fileName);

            previewContainer.appendChild(card);
        });

        imageCount.textContent =
            'Đã chọn ' + files.length + '/5 ảnh mới.';

        updateMainLabels();
    });

    // -----------------------------------------
    // KIEM TRA TONG SO ANH TRUOC KHI GUI
    // -----------------------------------------

    form.addEventListener('submit', function (event) {

        const existingCards = document.querySelectorAll(
            '[data-image-card]'
        );

        let retainedCount = 0;

        existingCards.forEach(function (card) {

            const checkbox = card.querySelector('.delete-image-checkbox');

            if (!checkbox || !checkbox.checked) {
                retainedCount++;
            }
        });

        const newCount = imageInput.files.length;

        const total = retainedCount + newCount;

        if (total > maxImages) {

            event.preventDefault();

            alert(
                'Sản phẩm chỉ được có tối đa 5 ảnh. ' +
                'Hiện tại bạn đang có ' + total + ' ảnh.'
            );

            return;
        }

        if (total > 0) {

            const selectedMain = form.querySelector(
                'input[name="anh_dai_dien"]:checked:not(:disabled)'
            );

            if (!selectedMain) {

                event.preventDefault();

                alert('Vui lòng chọn một ảnh đại diện cho sản phẩm.');

                return;
            }
        }

        if (!confirm('Bạn có chắc chắn muốn lưu các thay đổi sản phẩm?')) {
            event.preventDefault();
        }
    });

    updateDeletedImages();

});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
