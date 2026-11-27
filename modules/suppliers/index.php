<?php
// =====================================================
// HP COMPUTER
// FILE: modules/suppliers/index.php
// CHUC NANG: QUAN LY DANH SACH NHA CUNG CAP
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('suppliers.view');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. CSRF TOKEN
// =====================================================

if (
    empty($_SESSION['supplier_csrf_token']) ||
    !is_string($_SESSION['supplier_csrf_token'])
) {
    $_SESSION['supplier_csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['supplier_csrf_token'];

// =====================================================
// 2. TIM KIEM VA LOC
// =====================================================

$keyword = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'ALL';

if (!in_array($status, ['ALL', 'ACTIVE', 'INACTIVE'], true)) {
    $status = 'ALL';
}

// =====================================================
// 3. PHAN TRANG
// =====================================================

$limit = 10;

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);

$page = ($page !== false && $page !== null && $page > 0)
    ? $page
    : 1;

// =====================================================
// 4. KIEM TRA QUYEN
// =====================================================

$canCreate = co_quyen('suppliers.create');
$canEdit = co_quyen('suppliers.edit');
$canDelete = co_quyen('suppliers.delete');

$canManage = $canEdit || $canDelete;

$columnCount = 7 + ($canManage ? 1 : 0);

// =====================================================
// 5. KHOI TAO DU LIEU
// =====================================================

$tongSo = 0;
$dangHoatDong = 0;
$ngungHoatDong = 0;

$suppliers = [];
$totalRecords = 0;
$totalPages = 1;

try {

    // -------------------------------------------------
    // THONG KE
    // -------------------------------------------------

    $sqlStats = "
        SELECT
            COUNT(*) AS tong_so,
            SUM(CASE WHEN trang_thai = 'ACTIVE' THEN 1 ELSE 0 END)
                AS dang_hoat_dong,
            SUM(CASE WHEN trang_thai = 'INACTIVE' THEN 1 ELSE 0 END)
                AS ngung_hoat_dong
        FROM nha_cung_cap
    ";

    $stmtStats = $pdo->query($sqlStats);
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

    $tongSo = (int) ($stats['tong_so'] ?? 0);
    $dangHoatDong = (int) ($stats['dang_hoat_dong'] ?? 0);
    $ngungHoatDong = (int) ($stats['ngung_hoat_dong'] ?? 0);

    // -------------------------------------------------
    // DIEU KIEN TIM KIEM
    // -------------------------------------------------

    $where = [];
    $params = [];

    if ($keyword !== '') {

        $where[] = "(
            ten_nha_cung_cap LIKE :keyword_name
            OR so_dien_thoai LIKE :keyword_phone
            OR email LIKE :keyword_email
        )";

        $searchValue = '%' . $keyword . '%';

        $params[':keyword_name'] = $searchValue;
        $params[':keyword_phone'] = $searchValue;
        $params[':keyword_email'] = $searchValue;
    }

    if ($status !== 'ALL') {
        $where[] = "trang_thai = :status";
        $params[':status'] = $status;
    }

    $whereSql = '';

    if (!empty($where)) {
        $whereSql = ' WHERE ' . implode(' AND ', $where);
    }

    // -------------------------------------------------
    // DEM KET QUA
    // -------------------------------------------------

    $sqlCount = "
        SELECT COUNT(*)
        FROM nha_cung_cap
        $whereSql
    ";

    $stmtCount = $pdo->prepare($sqlCount);
    $stmtCount->execute($params);

    $totalRecords = (int) $stmtCount->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRecords / $limit));

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $limit;

    // -------------------------------------------------
    // LAY DANH SACH
    // -------------------------------------------------

    $sql = "
        SELECT
            ma_nha_cung_cap,
            ten_nha_cung_cap,
            so_dien_thoai,
            email,
            dia_chi,
            trang_thai,
            ngay_tao
        FROM nha_cung_cap
        $whereSql
        ORDER BY ma_nha_cung_cap DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('[HPComputer Suppliers Index] ' . $e->getMessage());

    http_response_code(500);
    exit('Không thể tải danh sách nhà cung cấp. Vui lòng thử lại sau.');
}

// =====================================================
// 6. HAM TAO URL PHAN TRANG
// =====================================================

function supplierPaginationUrl($pageNumber)
{
    $params = $_GET;
    $params['page'] = $pageNumber;

    return 'suppliers.php?' . http_build_query($params);
}

?>

<div class="container-fluid py-4">

    <!-- =================================================
         TIÊU ĐỀ
    ================================================== -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <h3 class="mb-1">
                <i class="bi bi-truck me-2"></i>
                Quản lý nhà cung cấp
            </h3>

            <p class="text-muted mb-0">
                Quản lý thông tin các nhà cung cấp sản phẩm cho HP COMPUTER.
            </p>

        </div>

        <?php if ($canCreate): ?>

            <a
                href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php?action=create"
                class="btn btn-primary"
            >
                <i class="bi bi-plus-circle me-1"></i>
                Thêm nhà cung cấp
            </a>

        <?php endif; ?>

    </div>


    <!-- =================================================
         THỐNG KÊ
    ================================================== -->

    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Tổng nhà cung cấp</p>
                            <h3 class="mb-0"><?= number_format($tongSo) ?></h3>
                        </div>
                        <div class="fs-1 text-primary">
                            <i class="bi bi-truck"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Đang hoạt động</p>
                            <h3 class="mb-0 text-success">
                                <?= number_format($dangHoatDong) ?>
                            </h3>
                        </div>
                        <div class="fs-1 text-success">
                            <i class="bi bi-check-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <p class="text-muted mb-1">Ngừng hoạt động</p>
                            <h3 class="mb-0 text-secondary">
                                <?= number_format($ngungHoatDong) ?>
                            </h3>
                        </div>
                        <div class="fs-1 text-secondary">
                            <i class="bi bi-pause-circle"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>


    <!-- =================================================
         THÔNG BÁO
    ================================================== -->

    <?php if (!empty($_SESSION['supplier_message'])): ?>

        <div class="alert alert-success alert-dismissible fade show" role="alert">

            <i class="bi bi-check-circle me-1"></i>

            <?= htmlspecialchars(
                $_SESSION['supplier_message'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Đóng"
            ></button>

        </div>

        <?php unset($_SESSION['supplier_message']); ?>

    <?php endif; ?>


    <?php if (!empty($_SESSION['supplier_error'])): ?>

        <div class="alert alert-danger alert-dismissible fade show" role="alert">

            <i class="bi bi-exclamation-triangle me-1"></i>

            <?= htmlspecialchars(
                $_SESSION['supplier_error'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Đóng"
            ></button>

        </div>

        <?php unset($_SESSION['supplier_error']); ?>

    <?php endif; ?>


    <!-- =================================================
         TÌM KIẾM VÀ LỌC
    ================================================== -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <form
                method="GET"
                action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php"
            >

                <input type="hidden" name="action" value="index">

                <div class="row g-3 align-items-end">

                    <div class="col-md-6">

                        <label for="supplierKeyword" class="form-label">
                            Tìm kiếm nhà cung cấp
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="supplierKeyword"
                            name="q"
                            placeholder="Nhập tên, số điện thoại hoặc email..."
                            value="<?= htmlspecialchars(
                                $keyword,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >

                    </div>

                    <div class="col-md-3">

                        <label for="supplierStatus" class="form-label">
                            Trạng thái
                        </label>

                        <select
                            class="form-select"
                            id="supplierStatus"
                            name="status"
                        >

                            <option value="ALL" <?= $status === 'ALL' ? 'selected' : '' ?>>
                                Tất cả trạng thái
                            </option>

                            <option value="ACTIVE" <?= $status === 'ACTIVE' ? 'selected' : '' ?>>
                                Đang hoạt động
                            </option>

                            <option value="INACTIVE" <?= $status === 'INACTIVE' ? 'selected' : '' ?>>
                                Ngừng hoạt động
                            </option>

                        </select>

                    </div>

                    <div class="col-md-3">

                        <div class="d-flex gap-2">

                            <button type="submit" class="btn btn-primary flex-fill">
                                <i class="bi bi-search me-1"></i>
                                Tìm kiếm
                            </button>

                            <a
                                href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php"
                                class="btn btn-outline-secondary"
                                title="Xóa bộ lọc"
                            >
                                <i class="bi bi-arrow-counterclockwise"></i>
                            </a>

                        </div>

                    </div>

                </div>

            </form>

        </div>

    </div>


    <!-- =================================================
         DANH SÁCH
    ================================================== -->

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">

                <h5 class="mb-0">
                    <i class="bi bi-list-ul me-2"></i>
                    Danh sách nhà cung cấp
                </h5>

                <span class="text-muted small">
                    Tìm thấy <?= number_format($totalRecords) ?> nhà cung cấp
                </span>

            </div>

        </div>


        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">

                        <tr>

                            <th class="text-center" style="width: 75px;">Mã</th>

                            <th style="min-width: 180px;">Tên nhà cung cấp</th>

                            <th style="min-width: 130px;">Số điện thoại</th>

                            <th style="min-width: 180px;">Email</th>

                            <th style="min-width: 200px;">Địa chỉ</th>

                            <th class="text-center" style="width: 145px;">Trạng thái</th>

                            <th class="text-center" style="width: 120px;">Ngày tạo</th>

                            <?php if ($canManage): ?>
                                <th class="text-center" style="width: 120px;">Thao tác</th>
                            <?php endif; ?>

                        </tr>

                    </thead>


                    <tbody>

                        <?php if (empty($suppliers)): ?>

                            <tr>
                                <td colspan="<?= $columnCount ?>" class="text-center py-5">
                                    <i class="bi bi-inbox fs-1 text-muted"></i>
                                    <p class="text-muted mt-2 mb-0">
                                        Không tìm thấy nhà cung cấp phù hợp.
                                    </p>
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($suppliers as $supplier): ?>

                                <tr>

                                    <td class="text-center">
                                        <?= (int) $supplier['ma_nha_cung_cap'] ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars(
                                                $supplier['ten_nha_cung_cap'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </strong>
                                    </td>

                                    <td>

                                        <?php if (!empty($supplier['so_dien_thoai'])): ?>

                                            <a
                                                href="tel:<?= htmlspecialchars(
                                                    $supplier['so_dien_thoai'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                                class="text-decoration-none"
                                            >
                                                <?= htmlspecialchars(
                                                    $supplier['so_dien_thoai'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </a>

                                        <?php else: ?>

                                            <span class="text-muted">—</span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php if (!empty($supplier['email'])): ?>

                                            <a
                                                href="mailto:<?= htmlspecialchars(
                                                    $supplier['email'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>"
                                                class="text-decoration-none"
                                            >
                                                <?= htmlspecialchars(
                                                    $supplier['email'],
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>
                                            </a>

                                        <?php else: ?>

                                            <span class="text-muted">—</span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php if (!empty($supplier['dia_chi'])): ?>

                                            <?= nl2br(htmlspecialchars(
                                                $supplier['dia_chi'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            )) ?>

                                        <?php else: ?>

                                            <span class="text-muted">Chưa cập nhật</span>

                                        <?php endif; ?>

                                    </td>

                                    <td class="text-center">

                                        <?php if ($supplier['trang_thai'] === 'ACTIVE'): ?>

                                            <span class="badge bg-success">
                                                Đang hoạt động
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-secondary">
                                                Ngừng hoạt động
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td class="text-center">

                                        <?= !empty($supplier['ngay_tao'])
                                            ? date(
                                                'd/m/Y',
                                                strtotime($supplier['ngay_tao'])
                                            )
                                            : '—' ?>

                                    </td>


                                    <!-- CAC THAO TAC -->
                                    <?php if ($canManage): ?>

                                        <td class="text-center">

                                            <div class="d-flex justify-content-center gap-1">

                                                <?php if ($canEdit): ?>

                                                    <a
                                                        href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php?action=edit&id=<?= (int) $supplier['ma_nha_cung_cap'] ?>"
                                                        class="btn btn-sm btn-outline-primary"
                                                        title="Sửa nhà cung cấp"
                                                    >
                                                        <i class="bi bi-pencil-square"></i>
                                                    </a>

                                                <?php endif; ?>


                                                <?php if ($canDelete): ?>

                                                    <form
                                                        method="POST"
                                                        action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/suppliers.php?action=toggle"
                                                        onsubmit="return confirm('<?= $supplier['trang_thai'] === 'ACTIVE'
                                                            ? 'Bạn có chắc chắn muốn ngừng hoạt động nhà cung cấp này?'
                                                            : 'Bạn có chắc chắn muốn kích hoạt lại nhà cung cấp này?' ?>');"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="ma_nha_cung_cap"
                                                            value="<?= (int) $supplier['ma_nha_cung_cap'] ?>"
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

                                                        <?php if ($supplier['trang_thai'] === 'ACTIVE'): ?>

                                                            <button
                                                                type="submit"
                                                                class="btn btn-sm btn-outline-danger"
                                                                title="Ngừng hoạt động"
                                                            >
                                                                <i class="bi bi-power"></i>
                                                            </button>

                                                        <?php else: ?>

                                                            <button
                                                                type="submit"
                                                                class="btn btn-sm btn-outline-success"
                                                                title="Kích hoạt lại"
                                                            >
                                                                <i class="bi bi-arrow-counterclockwise"></i>
                                                            </button>

                                                        <?php endif; ?>

                                                    </form>

                                                <?php endif; ?>

                                            </div>

                                        </td>

                                    <?php endif; ?>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- =================================================
             PHÂN TRANG
        ================================================== -->

        <?php if ($totalPages > 1): ?>

            <div class="card-footer bg-white">

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">

                    <small class="text-muted">
                        Trang <?= $page ?> / <?= $totalPages ?>
                    </small>

                    <nav aria-label="Phân trang nhà cung cấp">

                        <ul class="pagination justify-content-end mb-0">

                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                <?php if ($page > 1): ?>

                                    <a
                                        class="page-link"
                                        href="<?= htmlspecialchars(
                                            supplierPaginationUrl($page - 1),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                    >
                                        <i class="bi bi-chevron-left"></i>
                                    </a>

                                <?php else: ?>

                                    <span class="page-link">
                                        <i class="bi bi-chevron-left"></i>
                                    </span>

                                <?php endif; ?>

                            </li>


                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            ?>

                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                    <a
                                        class="page-link"
                                        href="<?= htmlspecialchars(
                                            supplierPaginationUrl($i),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                    >
                                        <?= $i ?>
                                    </a>

                                </li>

                            <?php endfor; ?>


                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                <?php if ($page < $totalPages): ?>

                                    <a
                                        class="page-link"
                                        href="<?= htmlspecialchars(
                                            supplierPaginationUrl($page + 1),
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                    >
                                        <i class="bi bi-chevron-right"></i>
                                    </a>

                                <?php else: ?>

                                    <span class="page-link">
                                        <i class="bi bi-chevron-right"></i>
                                    </span>

                                <?php endif; ?>

                            </li>

                        </ul>

                    </nav>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>
