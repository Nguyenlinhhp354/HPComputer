<?php

// =====================================================
// HP COMPUTER
// FILE: modules/inventory/imports/create.php
// CHUC NANG: GIAO DIEN LAP PHIEU NHAP KHO
// =====================================================

require_once __DIR__ . '/../../../includes/permission_check.php';

yeu_cau_quyen('inventory.import');

// =====================================================
// 1. HAM HO TRO
// =====================================================

if (!function_exists('import_create_escape')) {
    function import_create_escape($value)
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

// =====================================================
// 2. LAY CSRF TOKEN TRUC TIEP TU SESSION
// =====================================================

$importFormCsrfToken = $_SESSION['inventory_import_csrf'] ?? '';

?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-plus-circle text-success me-2"></i>
                Tạo phiếu nhập kho
            </h3>

            <p class="text-muted mb-0">
                Lập phiếu nhập hàng từ nhà cung cấp
            </p>
        </div>

        <a href="<?= import_create_escape(BASE_URL . '/inventory_imports.php') ?>"
           class="btn btn-outline-secondary">

            <i class="bi bi-arrow-left me-1"></i>
            Quay lại

        </a>

    </div>

    <!-- THONG BAO LOI -->

    <?php if (!empty($error)): ?>

        <div class="alert alert-danger">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= import_create_escape($error) ?>
        </div>

    <?php endif; ?>

    <?php if (empty($suppliers)): ?>

        <div class="alert alert-warning">
            Chưa có nhà cung cấp đang hoạt động.
            Vui lòng thêm nhà cung cấp trước khi lập phiếu nhập.
        </div>

    <?php elseif (empty($products)): ?>

        <div class="alert alert-warning">
            Chưa có sản phẩm đang kinh doanh để nhập kho.
        </div>

    <?php else: ?>

        <form method="POST"
              action="<?= import_create_escape(BASE_URL . '/inventory_import_create.php') ?>"
              id="importForm">

            <!-- CSRF TOKEN -->

            <input type="hidden"
                   name="csrf_token"
                   value="<?= import_create_escape($importFormCsrfToken) ?>">

            <!-- THONG TIN CHUNG -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3">

                    <h5 class="fw-bold mb-0">
                        1. Thông tin phiếu nhập
                    </h5>

                </div>

                <div class="card-body">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Nhà cung cấp
                                <span class="text-danger">*</span>
                            </label>

                            <select name="ma_nha_cung_cap"
                                    class="form-select"
                                    required>

                                <option value="">
                                    -- Chọn nhà cung cấp --
                                </option>

                                <?php foreach ($suppliers as $supplier): ?>

                                    <option
                                        value="<?= (int)$supplier['ma_nha_cung_cap'] ?>"
                                        <?= (int)($_POST['ma_nha_cung_cap'] ?? 0) === (int)$supplier['ma_nha_cung_cap'] ? 'selected' : '' ?>
                                    >
                                        <?= import_create_escape($supplier['ten_nha_cung_cap']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label fw-semibold">
                                Ngày nhập
                                <span class="text-danger">*</span>
                            </label>

                            <input type="datetime-local"
                                   name="ngay_nhap"
                                   class="form-control"
                                   value="<?= import_create_escape($_POST['ngay_nhap'] ?? $defaultImportDate) ?>"
                                   required>

                        </div>

                        <div class="col-12">

                            <label class="form-label fw-semibold">
                                Ghi chú
                            </label>

                            <textarea name="ghi_chu"
                                      class="form-control"
                                      rows="2"
                                      placeholder="Nhập ghi chú nếu có..."><?= import_create_escape($_POST['ghi_chu'] ?? '') ?></textarea>

                        </div>

                    </div>

                </div>

            </div>

            <!-- CHI TIET SAN PHAM -->

            <div class="card border-0 shadow-sm mb-4">

                <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">

                    <h5 class="fw-bold mb-0">
                        2. Danh sách sản phẩm nhập
                    </h5>

                    <button type="button"
                            class="btn btn-sm btn-outline-primary"
                            id="addProductButton">

                        <i class="bi bi-plus-lg me-1"></i>
                        Thêm sản phẩm

                    </button>

                </div>

                <div class="card-body">

                    <div class="table-responsive">

                        <table class="table table-bordered align-middle">

                            <thead class="table-light">

                                <tr>
                                    <th style="min-width: 280px;">
                                        Sản phẩm
                                    </th>

                                    <th style="min-width: 120px;">
                                        Số lượng
                                    </th>

                                    <th style="min-width: 170px;">
                                        Đơn giá nhập
                                    </th>

                                    <th style="min-width: 170px;"
                                        class="text-end">
                                        Thành tiền
                                    </th>

                                    <th style="width: 60px;"
                                        class="text-center">
                                        Xóa
                                    </th>
                                </tr>

                            </thead>

                            <tbody id="productRows">

                                <tr class="product-row">

                                    <td>

                                        <select name="ma_san_pham[]"
                                                class="form-select product-select"
                                                required>

                                            <option value="">
                                                -- Chọn sản phẩm --
                                            </option>

                                            <?php foreach ($products as $product): ?>

                                                <option value="<?= (int)$product['ma_san_pham'] ?>">
                                                    <?= import_create_escape($product['ma_sku']) ?>
                                                    -
                                                    <?= import_create_escape($product['ten_san_pham']) ?>
                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                    </td>

                                    <td>

                                        <input type="number"
                                               name="so_luong[]"
                                               class="form-control quantity-input"
                                               min="1"
                                               step="1"
                                               value="1"
                                               required>

                                    </td>

                                    <td>

                                        <input type="number"
                                               name="don_gia_nhap[]"
                                               class="form-control price-input"
                                               min="0"
                                               max="999999999999999"
                                               step="0.01"
                                               value="0"
                                               required>

                                    </td>

                                    <td class="text-end fw-semibold line-total">
                                        0đ
                                    </td>

                                    <td class="text-center">

                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger remove-product"
                                                title="Xóa sản phẩm"
                                                disabled>

                                            <i class="bi bi-trash"></i>

                                        </button>

                                    </td>

                                </tr>

                            </tbody>

                            <tfoot>

                                <tr>

                                    <th colspan="3" class="text-end">
                                        Tổng tiền phiếu nhập:
                                    </th>

                                    <th class="text-end text-success fs-5"
                                        id="grandTotal">
                                        0đ
                                    </th>

                                    <th></th>

                                </tr>

                            </tfoot>

                        </table>

                    </div>

                    <div class="small text-muted">
                        Nếu chọn trùng sản phẩm với cùng đơn giá,
                        hệ thống sẽ tự cộng gộp số lượng.
                    </div>

                </div>

            </div>

            <!-- NUT THAO TAC -->

            <div class="d-flex justify-content-end gap-2">

                <a href="<?= import_create_escape(BASE_URL . '/inventory_imports.php') ?>"
                   class="btn btn-outline-secondary">

                    Hủy

                </a>

                <button type="submit"
                        class="btn btn-success"
                        onclick="return confirm('Bạn có chắc chắn muốn lưu phiếu nhập ở trạng thái Bản nháp?');">

                    <i class="bi bi-save me-1"></i>
                    Lưu phiếu nhập

                </button>

            </div>

        </form>

    <?php endif; ?>

</div>

<!-- =====================================================
     JAVASCRIPT: THEM SAN PHAM VA TINH TIEN
===================================================== -->

<?php if (!empty($suppliers) && !empty($products)): ?>

<script>

(function () {

    const productRows = document.getElementById('productRows');
    const addButton = document.getElementById('addProductButton');
    const grandTotal = document.getElementById('grandTotal');

    function formatMoney(value) {

        return new Intl.NumberFormat('vi-VN', {
            maximumFractionDigits: 0
        }).format(value) + 'đ';

    }

    function calculateTotal() {

        let total = 0;

        const rows = productRows.querySelectorAll('.product-row');

        rows.forEach(function (row) {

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

        rows.forEach(function (row) {

            const removeButton = row.querySelector('.remove-product');

            removeButton.disabled = rows.length <= 1;

        });

    }

    function addProductRow() {

        const firstRow = productRows.querySelector('.product-row');

        const newRow = firstRow.cloneNode(true);

        newRow.querySelector('.product-select').selectedIndex = 0;

        newRow.querySelector('.quantity-input').value = 1;

        newRow.querySelector('.price-input').value = 0;

        newRow.querySelector('.line-total').textContent = '0đ';

        productRows.appendChild(newRow);

        calculateTotal();

    }

    addButton.addEventListener('click', addProductRow);

    productRows.addEventListener('input', function (event) {

        if (
            event.target.classList.contains('quantity-input') ||
            event.target.classList.contains('price-input')
        ) {
            calculateTotal();
        }

    });

    productRows.addEventListener('change', calculateTotal);

    productRows.addEventListener('click', function (event) {

        const button = event.target.closest('.remove-product');

        if (!button) {
            return;
        }

        const rows = productRows.querySelectorAll('.product-row');

        if (rows.length > 1) {

            button.closest('.product-row').remove();

            calculateTotal();

        }

    });

    calculateTotal();

})();

</script>

<?php endif; ?>
