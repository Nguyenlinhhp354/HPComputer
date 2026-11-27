<?php
// =====================================================
// HP COMPUTER
// FILE: modules/warranty/create.php
// CHUC NANG: GIAO DIEN LAP PHIEU TIEP NHAN BAO HANH
// =====================================================

require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('warranty.update');

if (!function_exists('warranty_create_escape')) {
    function warranty_create_escape($value): string
    {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$baseUrl = rtrim(BASE_URL, '/');
$csrfToken = $_SESSION['csrf_token'] ?? '';
$searchQuery = trim((string)($_GET['q'] ?? ''));

$eligibleItems = [];
$selectedItem = null;
$loadError = '';

try {
    $params = [];
    $searchSql = '';

    if ($searchQuery !== '') {
        $searchSql = "
            AND (
                dh.ma_so_don_hang LIKE :q1
                OR kh.ten_khach_hang LIKE :q2
                OR kh.so_dien_thoai LIKE :q3
                OR dh.sdt_nguoi_nhan LIKE :q4
                OR ctdh.ten_san_pham LIKE :q5
                OR sp.ma_sku LIKE :q6
            )
        ";
        $like = '%' . $searchQuery . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
        $params[':q5'] = $like;
        $params[':q6'] = $like;
    }

    $sqlEligible = "
        SELECT
            ctdh.ma_chi_tiet_don_hang,
            ctdh.ma_don_hang,
            ctdh.ma_san_pham,
            ctdh.ten_san_pham,
            ctdh.so_luong,
            ctdh.thoi_han_bao_hanh,

            dh.ma_so_don_hang,
            dh.ngay_dat,
            dh.ten_nguoi_nhan,
            dh.sdt_nguoi_nhan,

            kh.ten_khach_hang,
            kh.so_dien_thoai AS sdt_khach_hang,

            sp.ma_sku,

            DATE(dh.ngay_dat) AS ngay_mua,
            DATE_ADD(
                DATE(dh.ngay_dat),
                INTERVAL ctdh.thoi_han_bao_hanh MONTH
            ) AS ngay_ket_thuc_bao_hanh

        FROM chi_tiet_don_hang ctdh
        INNER JOIN don_hang dh
            ON ctdh.ma_don_hang = dh.ma_don_hang
        LEFT JOIN khach_hang kh
            ON dh.ma_khach_hang = kh.ma_khach_hang
        LEFT JOIN san_pham sp
            ON ctdh.ma_san_pham = sp.ma_san_pham

        WHERE dh.trang_thai_don_hang = 'COMPLETED'
          AND ctdh.thoi_han_bao_hanh > 0
          AND DATE_ADD(
                DATE(dh.ngay_dat),
                INTERVAL ctdh.thoi_han_bao_hanh MONTH
              ) >= CURDATE()
          AND NOT EXISTS (
                SELECT 1
                FROM phieu_bao_hanh pbh
                WHERE pbh.ma_don_hang = ctdh.ma_don_hang
                  AND pbh.ma_san_pham = ctdh.ma_san_pham
          )
          $searchSql

        ORDER BY dh.ngay_dat DESC, ctdh.ma_chi_tiet_don_hang DESC
        LIMIT 60
    ";

    $stmtEligible = $pdo->prepare($sqlEligible);
    $stmtEligible->execute($params);
    $eligibleItems = $stmtEligible->fetchAll(PDO::FETCH_ASSOC);

    if ($selectedDetailId > 0) {
        foreach ($eligibleItems as $item) {
            if ((int)$item['ma_chi_tiet_don_hang'] === (int)$selectedDetailId) {
                $selectedItem = $item;
                break;
            }
        }

        // Neu detail_id duoc chon khong nam trong 60 ban ghi dau, truy van truc tiep
        if (!$selectedItem) {
            $stmtOne = $pdo->prepare("
                SELECT
                    ctdh.ma_chi_tiet_don_hang,
                    ctdh.ma_don_hang,
                    ctdh.ma_san_pham,
                    ctdh.ten_san_pham,
                    ctdh.so_luong,
                    ctdh.thoi_han_bao_hanh,
                    dh.ma_so_don_hang,
                    dh.ngay_dat,
                    dh.ten_nguoi_nhan,
                    dh.sdt_nguoi_nhan,
                    kh.ten_khach_hang,
                    kh.so_dien_thoai AS sdt_khach_hang,
                    sp.ma_sku,
                    DATE(dh.ngay_dat) AS ngay_mua,
                    DATE_ADD(DATE(dh.ngay_dat), INTERVAL ctdh.thoi_han_bao_hanh MONTH) AS ngay_ket_thuc_bao_hanh
                FROM chi_tiet_don_hang ctdh
                INNER JOIN don_hang dh ON ctdh.ma_don_hang = dh.ma_don_hang
                LEFT JOIN khach_hang kh ON dh.ma_khach_hang = kh.ma_khach_hang
                LEFT JOIN san_pham sp ON ctdh.ma_san_pham = sp.ma_san_pham
                WHERE ctdh.ma_chi_tiet_don_hang = :id
                  AND dh.trang_thai_don_hang = 'COMPLETED'
                  AND ctdh.thoi_han_bao_hanh > 0
                  AND DATE_ADD(DATE(dh.ngay_dat), INTERVAL ctdh.thoi_han_bao_hanh MONTH) >= CURDATE()
                  AND NOT EXISTS (
                        SELECT 1 FROM phieu_bao_hanh pbh
                        WHERE pbh.ma_don_hang = ctdh.ma_don_hang
                          AND pbh.ma_san_pham = ctdh.ma_san_pham
                  )
                LIMIT 1
            ");
            $stmtOne->execute([':id' => (int)$selectedDetailId]);
            $foundOne = $stmtOne->fetch(PDO::FETCH_ASSOC);
            if ($foundOne) {
                $selectedItem = $foundOne;
                array_unshift($eligibleItems, $foundOne);
            }
        }
    }

} catch (PDOException $e) {
    error_log('Admin warranty create eligible load error: ' . $e->getMessage());
    $loadError = 'Không thể tải danh sách sản phẩm đủ điều kiện bảo hành.';
}
?>

<div class="container-fluid py-4">

    <!-- TIEU DE -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="fw-bold mb-1">
                <i class="bi bi-clipboard-plus me-2 text-primary"></i>
                Lập phiếu tiếp nhận bảo hành
            </h3>
            <p class="text-muted mb-0">
                Tiếp nhận sản phẩm còn hạn bảo hành từ khách hàng mang đến cửa hàng và tạo phiếu bảo hành mới.
            </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="<?= warranty_create_escape($baseUrl . '/warranty_lookup.php') ?>"
               class="btn btn-outline-primary">
                <i class="bi bi-search me-1"></i>
                Tra cứu bảo hành
            </a>

            <a href="<?= warranty_create_escape($baseUrl . '/warranty.php') ?>"
               class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>
                Danh sách phiếu BH
            </a>
        </div>
    </div>

    <?php if ($createError !== ''): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-circle me-2"></i>
            <?= warranty_create_escape($createError) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($loadError !== ''): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            <?= warranty_create_escape($loadError) ?>
        </div>
    <?php endif; ?>

    <!-- BO LOC NHANH SAN PHAM DU DIEU KIEN -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="<?= warranty_create_escape($baseUrl . '/warranty_create.php') ?>">
                <div class="row g-2 align-items-end">
                    <div class="col-md-9">
                        <label for="eligibleSearch" class="form-label fw-semibold">
                            Lọc nhanh đơn hàng / sản phẩm còn hạn bảo hành
                        </label>
                        <input
                            type="text"
                            id="eligibleSearch"
                            name="q"
                            class="form-control"
                            placeholder="Nhập mã đơn hàng, tên khách hàng, số điện thoại, tên sản phẩm hoặc SKU..."
                            value="<?= warranty_create_escape($searchQuery) ?>"
                        >
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-outline-primary flex-fill">
                            <i class="bi bi-funnel me-1"></i>
                            Lọc danh sách
                        </button>
                        <?php if ($searchQuery !== ''): ?>
                            <a href="<?= warranty_create_escape($baseUrl . '/warranty_create.php') ?>"
                               class="btn btn-outline-secondary"
                               title="Xóa lọc">
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- FORM LAP PHIEU -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold">
                <i class="bi bi-file-earmark-medical me-2 text-primary"></i>
                Thông tin phiếu tiếp nhận bảo hành
            </h5>
        </div>

        <div class="card-body">
            <?php if (empty($eligibleItems)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-inbox display-5 d-block mb-3"></i>
                    <h6 class="fw-bold text-dark">Không có sản phẩm nào đủ điều kiện lập phiếu mới</h6>
                    <p class="mb-3">
                        Chỉ những sản phẩm thuộc đơn hàng đã <strong>Hoàn thành</strong>, còn trong thời hạn bảo hành
                        và chưa được lập phiếu bảo hành mới hiển thị tại đây.
                    </p>
                    <a href="<?= warranty_create_escape($baseUrl . '/warranty_lookup.php') ?>"
                       class="btn btn-outline-primary">
                        <i class="bi bi-search me-1"></i>
                        Đi tới Tra cứu bảo hành
                    </a>
                </div>
            <?php else: ?>
                <form method="POST" action="<?= warranty_create_escape($baseUrl . '/warranty_create.php') ?>">
                    <input type="hidden" name="csrf_token" value="<?= warranty_create_escape($csrfToken) ?>">

                    <div class="mb-4">
                        <label for="ma_chi_tiet_don_hang" class="form-label fw-semibold">
                            Chọn sản phẩm &amp; đơn hàng cần bảo hành <span class="text-danger">*</span>
                        </label>
                        <select
                            id="ma_chi_tiet_don_hang"
                            name="ma_chi_tiet_don_hang"
                            class="form-select"
                            required
                            onchange="updateSelectedWarrantySummary()"
                        >
                            <option value="">-- Chọn sản phẩm đủ điều kiện bảo hành --</option>
                            <?php foreach ($eligibleItems as $item): ?>
                                <?php
                                $detailId = (int)$item['ma_chi_tiet_don_hang'];
                                $customerLabel = $item['ten_khach_hang'] ?: ($item['ten_nguoi_nhan'] ?: 'Khách hàng');
                                $phoneLabel = $item['sdt_khach_hang'] ?: ($item['sdt_nguoi_nhan'] ?: '—');
                                $endDateFmt = date('d/m/Y', strtotime($item['ngay_ket_thuc_bao_hanh']));
                                $buyDateFmt = date('d/m/Y', strtotime($item['ngay_mua']));
                                $optionText = sprintf(
                                    '[%s] %s — KH: %s (%s) — Hạn BH: %s',
                                    $item['ma_so_don_hang'],
                                    $item['ten_san_pham'],
                                    $customerLabel,
                                    $phoneLabel,
                                    $endDateFmt
                                );
                                ?>
                                <option
                                    value="<?= $detailId ?>"
                                    data-order="<?= warranty_create_escape($item['ma_so_don_hang']) ?>"
                                    data-customer="<?= warranty_create_escape($customerLabel) ?>"
                                    data-phone="<?= warranty_create_escape($phoneLabel) ?>"
                                    data-product="<?= warranty_create_escape($item['ten_san_pham']) ?>"
                                    data-sku="<?= warranty_create_escape($item['ma_sku'] ?: '—') ?>"
                                    data-buy="<?= warranty_create_escape($buyDateFmt) ?>"
                                    data-end="<?= warranty_create_escape($endDateFmt) ?>"
                                    data-months="<?= (int)$item['thoi_han_bao_hanh'] ?>"
                                    <?= (int)$selectedDetailId === $detailId ? 'selected' : '' ?>
                                >
                                    <?= warranty_create_escape($optionText) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            Hiển thị <?= count($eligibleItems) ?> sản phẩm còn hạn bảo hành và chưa lập phiếu.
                        </div>
                    </div>

                    <!-- TOM TAT SAN PHAM DA CHON -->
                    <div id="selectedWarrantySummary" class="alert alert-light border mb-4 d-none">
                        <div class="row g-2 small">
                            <div class="col-md-4">
                                <span class="text-muted">Khách hàng:</span><br>
                                <strong id="sumCustomer">—</strong> (<span id="sumPhone">—</span>)
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted">Sản phẩm / SKU:</span><br>
                                <strong id="sumProduct">—</strong> · SKU: <span id="sumSku">—</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted">Đơn hàng &amp; Hạn bảo hành:</span><br>
                                <strong id="sumOrder">—</strong> · Mua <span id="sumBuy">—</span> — Hết hạn <strong class="text-success" id="sumEnd">—</strong> (<span id="sumMonths">0</span> tháng)
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="mo_ta_loi" class="form-label fw-semibold">
                            Mô tả lỗi / tình trạng máy khi tiếp nhận <span class="text-danger">*</span>
                        </label>
                        <textarea
                            id="mo_ta_loi"
                            name="mo_ta_loi"
                            class="form-control"
                            rows="4"
                            minlength="10"
                            maxlength="5000"
                            required
                            placeholder="Ghi rõ biểu hiện lỗi khách báo và tình trạng ngoại quan khi nhận máy (ít nhất 10 ký tự)..."
                        ><?= warranty_create_escape($moTaLoiInput) ?></textarea>
                    </div>

                    <div class="mb-4">
                        <label for="ghi_chu" class="form-label fw-semibold">
                            Ghi chú tiếp nhận / phụ kiện kèm theo
                        </label>
                        <textarea
                            id="ghi_chu"
                            name="ghi_chu"
                            class="form-control"
                            rows="3"
                            maxlength="5000"
                            placeholder="Ví dụ: Kèm sạc zin, túi chống sốc, tem bảo hành còn nguyên vẹn, hẹn trả dự kiến..."
                        ><?= warranty_create_escape($ghiChuInput) ?></textarea>
                    </div>

                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                        <div class="small text-muted">
                            <i class="bi bi-person-badge me-1"></i>
                            Nhân viên tiếp nhận:
                            <strong><?= warranty_create_escape($_SESSION['ho_ten'] ?? 'Kỹ thuật viên') ?></strong>
                        </div>

                        <div class="d-flex gap-2">
                            <a href="<?= warranty_create_escape($baseUrl . '/warranty.php') ?>"
                               class="btn btn-outline-secondary">
                                Hủy
                            </a>
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="bi bi-check-circle me-1"></i>
                                Lập phiếu tiếp nhận BH
                            </button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

</div>

<script>
    function updateSelectedWarrantySummary() {
        var select = document.getElementById('ma_chi_tiet_don_hang');
        var box = document.getElementById('selectedWarrantySummary');
        if (!select || !box) return;

        var opt = select.options[select.selectedIndex];
        if (!opt || !opt.value) {
            box.classList.add('d-none');
            return;
        }

        document.getElementById('sumCustomer').textContent = opt.getAttribute('data-customer') || '—';
        document.getElementById('sumPhone').textContent = opt.getAttribute('data-phone') || '—';
        document.getElementById('sumProduct').textContent = opt.getAttribute('data-product') || '—';
        document.getElementById('sumSku').textContent = opt.getAttribute('data-sku') || '—';
        document.getElementById('sumOrder').textContent = opt.getAttribute('data-order') || '—';
        document.getElementById('sumBuy').textContent = opt.getAttribute('data-buy') || '—';
        document.getElementById('sumEnd').textContent = opt.getAttribute('data-end') || '—';
        document.getElementById('sumMonths').textContent = opt.getAttribute('data-months') || '0';

        box.classList.remove('d-none');
    }

    document.addEventListener('DOMContentLoaded', updateSelectedWarrantySummary);
</script>
