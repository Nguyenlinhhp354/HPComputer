<?php
// =====================================================
// HP COMPUTER
// FILE: modules/inventory/imports/edit.php
// CHUC NANG: CHINH SUA PHIEU NHAP KHO
// =====================================================

if (!function_exists('import_edit_escape')) {
    function import_edit_escape($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

// =====================================================
// 1. LAY MA PHIEU
// =====================================================

$importId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

$error = '';
$import = null;
$details = [];
$suppliers = [];
$products = [];

if (!$importId || $importId <= 0) {
    $error = 'Mã phiếu nhập không hợp lệ.';
} else {
    // =================================================
    // 2. LAY THONG TIN PHIEU NHAP
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            ma_phieu_nhap,
            ma_so_phieu,
            ma_nha_cung_cap,
            ngay_nhap,
            tong_tien,
            trang_thai,
            ghi_chu
        FROM phieu_nhap
        WHERE ma_phieu_nhap = :id
        LIMIT 1
    ");

    $stmt->execute([':id' => $importId]);
    $import = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$import) {
        $error = 'Không tìm thấy phiếu nhập kho.';
    } elseif ($import['trang_thai'] !== 'DRAFT') {
        $error = 'Chỉ phiếu nhập ở trạng thái Bản nháp mới được chỉnh sửa.';
    }
}

// =====================================================
// 3. LAY DANH SACH NHA CUNG CAP
// =====================================================

if ($import && $error === '') {
    $stmt = $pdo->query("
        SELECT ma_nha_cung_cap, ten_nha_cung_cap, trang_thai
        FROM nha_cung_cap
        ORDER BY ten_nha_cung_cap ASC
    ");

    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // =================================================
    // 4. LAY DANH SACH SAN PHAM
    // =================================================

    $stmt = $pdo->query("
        SELECT
            ma_san_pham,
            ma_sku,
            ten_san_pham,
            trang_thai
        FROM san_pham
        ORDER BY ten_san_pham ASC
    ");

    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // =================================================
    // 5. LAY CHI TIET PHIEU NHAP
    // =================================================

    $stmt = $pdo->prepare("
        SELECT
            ct.ma_san_pham,
            ct.so_luong,
            ct.don_gia_nhap,
            ct.thanh_tien,
            sp.ma_sku,
            sp.ten_san_pham
        FROM chi_tiet_phieu_nhap ct
        INNER JOIN san_pham sp
            ON ct.ma_san_pham = sp.ma_san_pham
        WHERE ct.ma_phieu_nhap = :id
        ORDER BY ct.ma_chi_tiet_phieu_nhap ASC
    ");

    $stmt->execute([':id' => $importId]);
    $details = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($details)) {
        $error = 'Phiếu nhập chưa có sản phẩm để chỉnh sửa.';
    }
}

// =====================================================
// 6. TAO CSRF TOKEN
// =====================================================

if (empty($_SESSION['inventory_import_edit_csrf'])) {
    $_SESSION['inventory_import_edit_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['inventory_import_edit_csrf'];

// Chuyển ngày nhập sang định dạng datetime-local
$ngayNhapValue = '';

if (!empty($import['ngay_nhap'])) {
    $ngayNhapValue = date(
        'Y-m-d\TH:i',
        strtotime($import['ngay_nhap'])
    );
}
?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-pencil-square text-primary me-2"></i>
                Chỉnh sửa phiếu nhập kho
            </h3>

            <p class="text-muted mb-0">
                Cập nhật thông tin nhà cung cấp và sản phẩm nhập kho
            </p>
        </div>

        <a href="<?= import_edit_escape(BASE_URL . '/inventory_import_detail.php?id=' . (int)$importId) ?>"
           class="btn btn-outline-secondary">

            <i class="bi bi-arrow-left me-1"></i>
            Quay lại chi tiết

        </a>

    </div>

    <?php if ($error !== ''): ?>

        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= import_edit_escape($error) ?>
        </div>

    <?php else: ?>

        <form method="POST"
              action="<?= import_edit_escape(BASE_URL . '/inventory_import_edit_save.php') ?>"
              id="editImportForm">

            <input type="hidden"
                   name="id"
                   value="<?= (int)$import['ma_phieu_nhap'] ?>">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= import_edit_escape($csrfToken) ?>">

            <!-- THONG TIN PHIEU -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">
                    <h5 class="fw-bold mb-0">
                        1. Thông tin phiếu nhập
                    </h5>
                </div>

                <div class="card-body">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">
                                Mã phiếu nhập
                            </label>

                            <input type="text"
                                   class="form-control"
                                   value="<?= import_edit_escape($import['ma_so_phieu']) ?>"
                                   readonly>

                        </div>

                        <div class="col-md-6">

                            <label for="ngay_nhap" class="form-label">
                                Ngày nhập <span class="text-danger">*</span>
                            </label>

                            <input type="datetime-local"
                                   name="ngay_nhap"
                                   id="ngay_nhap"
                                   class="form-control"
                                   value="<?= import_edit_escape($ngayNhapValue) ?>"
                                   required>

                        </div>

                        <div class="col-md-6">

                            <label for="ma_nha_cung_cap" class="form-label">
                                Nhà cung cấp <span class="text-danger">*</span>
                            </label>

                            <select name="ma_nha_cung_cap"
                                    id="ma_nha_cung_cap"
                                    class="form-select"
                                    required>

                                <option value="">-- Chọn nhà cung cấp --</option>

                                <?php foreach ($suppliers as $supplier): ?>

                                    <option
                                        value="<?= (int)$supplier['ma_nha_cung_cap'] ?>"
                                        <?= (int)$supplier['ma_nha_cung_cap'] === (int)$import['ma_nha_cung_cap'] ? 'selected' : '' ?>
                                        <?= $supplier['trang_thai'] !== 'ACTIVE' ? 'disabled' : '' ?>
                                    >

                                        <?= import_edit_escape($supplier['ten_nha_cung_cap']) ?>

                                        <?= $supplier['trang_thai'] !== 'ACTIVE' ? ' (Ngừng hoạt động)' : '' ?>

                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">
                                Trạng thái
                            </label>

                            <input type="text"
                                   class="form-control"
                                   value="Bản nháp"
                                   readonly>

                        </div>

                        <div class="col-12">

                            <label for="ghi_chu" class="form-label">
                                Ghi chú
                            </label>

                            <textarea name="ghi_chu"
                                      id="ghi_chu"
                                      class="form-control"
                                      rows="3"
                                      placeholder="Nhập ghi chú cho phiếu nhập..."><?= import_edit_escape($import['ghi_chu'] ?? '') ?></textarea>

                        </div>

                    </div>

                </div>

            </div>

            <!-- DANH SACH SAN PHAM -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                        <h5 class="fw-bold mb-0">
                            2. Danh sách sản phẩm nhập
                        </h5>

                        <button type="button"
                                class="btn btn-sm btn-primary"
                                id="addProductBtn">

                            <i class="bi bi-plus-circle me-1"></i>
                            Thêm sản phẩm

                        </button>

                    </div>

                </div>

                <div class="card-body">

                    <div class="table-responsive">

                        <table class="table table-bordered align-middle"
                               id="productsTable">

                            <thead class="table-light">

                                <tr>
                                    <th style="min-width:260px">Sản phẩm</th>
                                    <th style="width:130px">Số lượng</th>
                                    <th style="width:190px">Đơn giá nhập</th>
                                    <th style="width:190px" class="text-end">Thành tiền</th>
                                    <th style="width:70px" class="text-center">Xóa</th>
                                </tr>

                            </thead>

                            <tbody id="productRows">

                                <?php foreach ($details as $index => $detail): ?>

                                    <tr class="product-row">

                                        <td>

                                            <select
                                                name="items[<?= $index ?>][ma_san_pham]"
                                                class="form-select product-select"
                                                required>

                                                <option value="">
                                                    -- Chọn sản phẩm --
                                                </option>

                                                <?php foreach ($products as $product): ?>

                                                    <option
                                                        value="<?= (int)$product['ma_san_pham'] ?>"
                                                        <?= (int)$product['ma_san_pham'] === (int)$detail['ma_san_pham'] ? 'selected' : '' ?>
                                                    >

                                                        <?= import_edit_escape($product['ma_sku']) ?>
                                                        -
                                                        <?= import_edit_escape($product['ten_san_pham']) ?>

                                                        <?= $product['trang_thai'] !== 'ACTIVE' ? ' (Ngừng kinh doanh)' : '' ?>

                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                        </td>

                                        <td>

                                            <input
                                                type="number"
                                                name="items[<?= $index ?>][so_luong]"
                                                class="form-control quantity-input"
                                                min="1"
                                                step="1"
                                                value="<?= (int)$detail['so_luong'] ?>"
                                                required>

                                        </td>

                                        <td>

                                            <input
                                                type="number"
                                                name="items[<?= $index ?>][don_gia_nhap]"
                                                class="form-control price-input"
                                                min="0"
                                                step="0.01"
                                                value="<?= import_edit_escape($detail['don_gia_nhap']) ?>"
                                                required>

                                        </td>

                                        <td class="text-end fw-semibold line-total">

                                            <?= number_format((float)$detail['thanh_tien'], 0, ',', '.') ?>đ

                                        </td>

                                        <td class="text-center">

                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger remove-row"
                                                    title="Xóa sản phẩm">

                                                <i class="bi bi-trash"></i>

                                            </button>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                            <tfoot>

                                <tr>

                                    <th colspan="3" class="text-end">
                                        Tổng tiền phiếu nhập:
                                    </th>

                                    <th class="text-end text-success fs-5"
                                        id="grandTotal">

                                        <?= number_format((float)$import['tong_tien'], 0, ',', '.') ?>đ

                                    </th>

                                    <th></th>

                                </tr>

                            </tfoot>

                        </table>

                    </div>

                    <div class="alert alert-info mb-0">

                        <i class="bi bi-info-circle me-2"></i>

                        Chỉnh sửa phiếu nhập không làm thay đổi tồn kho.
                        Tồn kho chỉ được cập nhật sau khi xác nhận phiếu.

                    </div>

                </div>

            </div>

            <!-- NUT LUU -->

            <div class="d-flex justify-content-end gap-2 mb-4">

                <a href="<?= import_edit_escape(BASE_URL . '/inventory_import_detail.php?id=' . (int)$import['ma_phieu_nhap']) ?>"
                   class="btn btn-outline-secondary">

                    Hủy bỏ

                </a>

                <button type="submit"
                        class="btn btn-primary"
                        id="saveImportBtn">

                    <i class="bi bi-save me-1"></i>
                    Lưu thay đổi

                </button>

            </div>

        </form>

        <!-- TEMPLATE SAN PHAM MOI -->

        <template id="productRowTemplate">

            <tr class="product-row">

                <td>

                    <select class="form-select product-select"
                            required>

                        <option value="">
                            -- Chọn sản phẩm --
                        </option>

                        <?php foreach ($products as $product): ?>

                            <option
                                value="<?= (int)$product['ma_san_pham'] ?>"
                                <?= $product['trang_thai'] !== 'ACTIVE' ? 'disabled' : '' ?>
                            >

                                <?= import_edit_escape($product['ma_sku']) ?>
                                -
                                <?= import_edit_escape($product['ten_san_pham']) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </td>

                <td>

                    <input type="number"
                           class="form-control quantity-input"
                           min="1"
                           step="1"
                           value="1"
                           required>

                </td>

                <td>

                    <input type="number"
                           class="form-control price-input"
                           min="0"
                           step="0.01"
                           value="0"
                           required>

                </td>

                <td class="text-end fw-semibold line-total">
                    0đ
                </td>

                <td class="text-center">

                    <button type="button"
                            class="btn btn-sm btn-outline-danger remove-row">

                        <i class="bi bi-trash"></i>

                    </button>

                </td>

            </tr>

        </template>

    <?php endif; ?>

</div>

<?php if ($error === ''): ?>

<script>
(function () {
    const rowsContainer = document.getElementById('productRows');
    const template = document.getElementById('productRowTemplate');
    const addButton = document.getElementById('addProductBtn');
    const grandTotal = document.getElementById('grandTotal');
    const form = document.getElementById('editImportForm');

    let nextIndex = <?= count($details) ?>;

    function formatMoney(value) {
        return new Intl.NumberFormat('vi-VN').format(value) + 'đ';
    }

    function calculateTotal() {
        let total = 0;

        rowsContainer.querySelectorAll('.product-row').forEach(function (row) {
            const quantity = Number(
                row.querySelector('.quantity-input').value
            ) || 0;

            const price = Number(
                row.querySelector('.price-input').value
            ) || 0;

            const lineTotal = quantity * price;

            row.querySelector('.line-total').textContent =
                formatMoney(lineTotal);

            total += lineTotal;
        });

        grandTotal.textContent = formatMoney(total);
    }

    function updateNames(row, index) {
        row.querySelector('.product-select').name =
            'items[' + index + '][ma_san_pham]';

        row.querySelector('.quantity-input').name =
            'items[' + index + '][so_luong]';

        row.querySelector('.price-input').name =
            'items[' + index + '][don_gia_nhap]';
    }

    function addProductRow() {
        const fragment = template.content.cloneNode(true);
        const row = fragment.querySelector('.product-row');

        updateNames(row, nextIndex++);

        rowsContainer.appendChild(fragment);

        calculateTotal();
    }

    addButton.addEventListener('click', addProductRow);

    rowsContainer.addEventListener('input', function (event) {
        if (
            event.target.classList.contains('quantity-input') ||
            event.target.classList.contains('price-input')
        ) {
            calculateTotal();
        }
    });

    rowsContainer.addEventListener('change', function (event) {
        if (event.target.classList.contains('product-select')) {
            calculateTotal();
        }
    });

    rowsContainer.addEventListener('click', function (event) {
        const button = event.target.closest('.remove-row');

        if (!button) {
            return;
        }

        const row = button.closest('.product-row');

        if (rowsContainer.querySelectorAll('.product-row').length <= 1) {
            alert('Phiếu nhập phải có ít nhất một sản phẩm.');
            return;
        }

        row.remove();
        calculateTotal();
    });

    form.addEventListener('submit', function (event) {
        const rows = rowsContainer.querySelectorAll('.product-row');

        if (rows.length === 0) {
            event.preventDefault();
            alert('Phiếu nhập phải có ít nhất một sản phẩm.');
            return;
        }

        const selectedProducts = [];

        for (const row of rows) {
            const productId = row.querySelector('.product-select').value;
            const quantity = Number(row.querySelector('.quantity-input').value);
            const price = Number(row.querySelector('.price-input').value);

            if (!productId || !Number.isInteger(quantity) || quantity <= 0 || !Number.isFinite(price) || price < 0) {
                event.preventDefault();
                alert('Vui lòng kiểm tra lại sản phẩm, số lượng và đơn giá.');
                return;
            }

            if (selectedProducts.includes(productId)) {
                event.preventDefault();
                alert('Không được chọn trùng sản phẩm. Hãy gộp số lượng vào cùng một dòng.');
                return;
            }

            selectedProducts.push(productId);
        }

        if (!confirm('Bạn có chắc chắn muốn lưu các thay đổi của phiếu nhập?')) {
            event.preventDefault();
        }
    });

    calculateTotal();
})();
</script>

<?php endif; ?>
