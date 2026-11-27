<?php
// =====================================================
// HP COMPUTER
// FILE: modules/brands/index.php
// CHUC NANG: DANH SACH VA TIM KIEM THUONG HIEU
// =====================================================

// Bao ve module khi truy cap truc tiep
require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('brands.view');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. KHOI TAO DIEU KIEN TIM KIEM
// =====================================================

$keyword = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'ALL';

// Chi chap nhan cac trang thai hop le
if (!in_array($status, ['ALL', 'ACTIVE', 'INACTIVE'], true)) {
    $status = 'ALL';
}

// =====================================================
// 2. KHOI TAO CSRF TOKEN
// =====================================================

if (
    !isset($_SESSION['csrf_token']) ||
    !is_string($_SESSION['csrf_token']) ||
    $_SESSION['csrf_token'] === ''
) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// =====================================================
// 3. CAU HINH PHAN TRANG
// =====================================================

$limit = 10;

$page = filter_input(
    INPUT_GET,
    'page',
    FILTER_VALIDATE_INT
);

$page = ($page !== false && $page !== null && $page > 0)
    ? $page
    : 1;

// =====================================================
// 4. THONG KE THUONG HIEU
// =====================================================

try {

    $sqlStats = "
        SELECT
            COUNT(*) AS tong_so,
            SUM(CASE WHEN trang_thai = 'ACTIVE' THEN 1 ELSE 0 END) AS dang_hoat_dong,
            SUM(CASE WHEN trang_thai = 'INACTIVE' THEN 1 ELSE 0 END) AS ngung_hoat_dong
        FROM thuong_hieu
    ";

    $stmtStats = $pdo->query($sqlStats);
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

    $tongSo = (int) ($stats['tong_so'] ?? 0);
    $dangHoatDong = (int) ($stats['dang_hoat_dong'] ?? 0);
    $ngungHoatDong = (int) ($stats['ngung_hoat_dong'] ?? 0);

    // =================================================
    // 5. XAY DUNG DIEU KIEN LOC
    // =================================================

    $where = [];
    $params = [];

    if ($keyword !== '') {

        $where[] = "(
            ten_thuong_hieu LIKE :keyword_name
            OR mo_ta LIKE :keyword_description
        )";

        $searchValue = '%' . $keyword . '%';

        $params[':keyword_name'] = $searchValue;
        $params[':keyword_description'] = $searchValue;
    }

    if ($status !== 'ALL') {

        $where[] = "trang_thai = :status";
        $params[':status'] = $status;
    }

    $whereSql = '';

    if (!empty($where)) {
        $whereSql = ' WHERE ' . implode(' AND ', $where);
    }

    // =================================================
    // 6. DEM SO LUONG KET QUA
    // =================================================

    $sqlCount = "
        SELECT COUNT(*)
        FROM thuong_hieu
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

    // =================================================
    // 7. LAY DANH SACH THUONG HIEU
    // =================================================

    $sql = "
        SELECT
            ma_thuong_hieu,
            ten_thuong_hieu,
            mo_ta,
            trang_thai,
            ngay_tao
        FROM thuong_hieu
        $whereSql
        ORDER BY ma_thuong_hieu DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {

        $stmt->bindValue(
            $key,
            $value,
            PDO::PARAM_STR
        );
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $brands = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('[HPComputer Brands] ' . $e->getMessage());

    http_response_code(500);
    exit('Không thể tải danh sách thương hiệu. Vui lòng thử lại sau.');
}

// =====================================================
// 8. HAM TAO DUONG DAN PHAN TRANG
// =====================================================

function brandPaginationUrl($pageNumber)
{
    $params = $_GET;
    $params['page'] = $pageNumber;

    return 'brands.php?' . http_build_query($params);
}

// =====================================================
// 9. KIEM TRA QUYEN
// =====================================================

$canCreate = co_quyen('brands.create');
$canEdit = co_quyen('brands.edit');
$canDelete = co_quyen('brands.delete');

?>

<div class="container-fluid py-4">

    <!-- TIÊU ĐỀ TRANG -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <h3 class="mb-1">

                <i class="bi bi-award me-2"></i>
                Quản lý thương hiệu

            </h3>

            <p class="text-muted mb-0">
                Quản lý danh sách thương hiệu sản phẩm trong hệ thống.
            </p>

        </div>

        <?php if ($canCreate): ?>

            <a
                href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php?action=create"
                class="btn btn-primary"
            >

                <i class="bi bi-plus-circle me-1"></i>
                Thêm thương hiệu

            </a>

        <?php endif; ?>

    </div>


    <!-- THỐNG KÊ -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <p class="text-muted mb-1">
                                Tổng thương hiệu
                            </p>

                            <h3 class="mb-0">
                                <?= number_format($tongSo) ?>
                            </h3>

                        </div>

                        <div class="fs-1 text-primary">
                            <i class="bi bi-award"></i>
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

                            <p class="text-muted mb-1">
                                Đang hoạt động
                            </p>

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

                            <p class="text-muted mb-1">
                                Ngừng hoạt động
                            </p>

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


    <!-- THÔNG BÁO THÀNH CÔNG -->
    <?php if (!empty($_SESSION['brand_message'])): ?>

        <div
            class="alert alert-success alert-dismissible fade show"
            role="alert"
        >

            <?= htmlspecialchars(
                $_SESSION['brand_message'],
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

        <?php unset($_SESSION['brand_message']); ?>

    <?php endif; ?>


    <!-- THÔNG BÁO LỖI -->
    <?php if (!empty($_SESSION['brand_error'])): ?>

        <div
            class="alert alert-danger alert-dismissible fade show"
            role="alert"
        >

            <?= htmlspecialchars(
                $_SESSION['brand_error'],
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

        <?php unset($_SESSION['brand_error']); ?>

    <?php endif; ?>


    <!-- BỘ LỌC VÀ TÌM KIẾM -->
    <div class="card border-0 shadow-sm mb-4">

        <div class="card-body">

            <form
                method="GET"
                action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php"
            >

                <input
                    type="hidden"
                    name="action"
                    value="index"
                >

                <div class="row g-3 align-items-end">

                    <div class="col-md-6">

                        <label for="brandKeyword" class="form-label">
                            Tìm kiếm thương hiệu
                        </label>

                        <input
                            type="text"
                            class="form-control"
                            id="brandKeyword"
                            name="q"
                            placeholder="Nhập tên hoặc mô tả thương hiệu..."
                            value="<?= htmlspecialchars(
                                $keyword,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                        >

                    </div>


                    <div class="col-md-3">

                        <label for="brandStatus" class="form-label">
                            Trạng thái
                        </label>

                        <select
                            class="form-select"
                            id="brandStatus"
                            name="status"
                        >

                            <option
                                value="ALL"
                                <?= $status === 'ALL' ? 'selected' : '' ?>
                            >
                                Tất cả trạng thái
                            </option>

                            <option
                                value="ACTIVE"
                                <?= $status === 'ACTIVE' ? 'selected' : '' ?>
                            >
                                Đang hoạt động
                            </option>

                            <option
                                value="INACTIVE"
                                <?= $status === 'INACTIVE' ? 'selected' : '' ?>
                            >
                                Ngừng hoạt động
                            </option>

                        </select>

                    </div>


                    <div class="col-md-3">

                        <div class="d-flex gap-2">

                            <button
                                type="submit"
                                class="btn btn-primary flex-fill"
                            >

                                <i class="bi bi-search me-1"></i>
                                Tìm kiếm

                            </button>

                            <a
                                href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php"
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


    <!-- DANH SÁCH THƯƠNG HIỆU -->
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">

                <h5 class="mb-0">

                    <i class="bi bi-list-ul me-2"></i>
                    Danh sách thương hiệu

                </h5>

                <span class="text-muted small">

                    Tìm thấy <?= number_format($totalRecords) ?> thương hiệu

                </span>

            </div>

        </div>


        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">

                        <tr>

                            <th class="text-center" style="width: 80px;">
                                Mã
                            </th>

                            <th>
                                Tên thương hiệu
                            </th>

                            <th>
                                Mô tả
                            </th>

                            <th class="text-center" style="width: 160px;">
                                Trạng thái
                            </th>

                            <th class="text-center" style="width: 150px;">
                                Ngày tạo
                            </th>

                            <th class="text-center" style="width: 130px;">
                                Thao tác
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php if (empty($brands)): ?>

                            <tr>

                                <td colspan="6" class="text-center py-5">

                                    <i class="bi bi-inbox fs-1 text-muted"></i>

                                    <p class="text-muted mt-2 mb-0">
                                        Không tìm thấy thương hiệu phù hợp.
                                    </p>

                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($brands as $brand): ?>

                                <tr>

                                    <!-- MA THUONG HIEU -->
                                    <td class="text-center">

                                        <?= (int) $brand['ma_thuong_hieu'] ?>

                                    </td>


                                    <!-- TEN THUONG HIEU -->
                                    <td>

                                        <strong>

                                            <?= htmlspecialchars(
                                                $brand['ten_thuong_hieu'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>

                                        </strong>

                                    </td>


                                    <!-- MO TA -->
                                    <td>

                                        <?php if (!empty($brand['mo_ta'])): ?>

                                            <?= nl2br(htmlspecialchars(
                                                $brand['mo_ta'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            )) ?>

                                        <?php else: ?>

                                            <span class="text-muted">
                                                Chưa có mô tả
                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- TRANG THAI -->
                                    <td class="text-center">

                                        <?php if ($brand['trang_thai'] === 'ACTIVE'): ?>

                                            <span class="badge bg-success">
                                                Đang hoạt động
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-secondary">
                                                Ngừng hoạt động
                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- NGAY TAO -->
                                    <td class="text-center">

                                        <?= !empty($brand['ngay_tao'])
                                            ? date(
                                                'd/m/Y',
                                                strtotime($brand['ngay_tao'])
                                            )
                                            : '—' ?>

                                    </td>


                                    <!-- THAO TAC -->
                                    <td class="text-center">

                                        <div class="d-flex justify-content-center gap-1">

                                            <!-- NUT SUA -->
                                            <?php if ($canEdit): ?>

                                                <a
                                                    href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php?action=edit&id=<?= (int) $brand['ma_thuong_hieu'] ?>"
                                                    class="btn btn-sm btn-outline-primary"
                                                    title="Sửa thương hiệu"
                                                >

                                                    <i class="bi bi-pencil-square"></i>

                                                </a>

                                            <?php endif; ?>


                                            <!-- NUT NGUNG HOAT DONG / KICH HOAT LAI -->
                                            <?php if ($canDelete): ?>

                                                <form
                                                    method="POST"
                                                    action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>/brands.php?action=toggle"
                                                    class="d-inline"
                                                    onsubmit="return confirm('Bạn có chắc chắn muốn <?= $brand['trang_thai'] === 'ACTIVE' ? 'ngừng hoạt động' : 'kích hoạt lại' ?> thương hiệu này không?');"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="ma_thuong_hieu"
                                                        value="<?= (int) $brand['ma_thuong_hieu'] ?>"
                                                    >

                                                    <input
                                                        type="hidden"
                                                        name="csrf_token"
                                                        value="<?= htmlspecialchars(
                                                            $_SESSION['csrf_token'],
                                                            ENT_QUOTES,
                                                            'UTF-8'
                                                        ) ?>"
                                                    >

                                                    <?php if ($brand['trang_thai'] === 'ACTIVE'): ?>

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

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- PHAN TRANG -->
        <?php if ($totalPages > 1): ?>

            <div class="card-footer bg-white">

                <nav aria-label="Phân trang thương hiệu">

                    <ul class="pagination justify-content-end mb-0">

                        <!-- TRANG TRUOC -->
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="<?= htmlspecialchars(
                                    brandPaginationUrl(max(1, $page - 1)),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                                Trước

                            </a>

                        </li>


                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        ?>

                        <!-- CAC TRANG -->
                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                <a
                                    class="page-link"
                                    href="<?= htmlspecialchars(
                                        brandPaginationUrl($i),
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                >

                                    <?= $i ?>

                                </a>

                            </li>

                        <?php endfor; ?>


                        <!-- TRANG SAU -->
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a
                                class="page-link"
                                href="<?= htmlspecialchars(
                                    brandPaginationUrl(min($totalPages, $page + 1)),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                                Sau

                            </a>

                        </li>

                    </ul>

                </nav>

            </div>

        <?php endif; ?>

    </div>

</div>
