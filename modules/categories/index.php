<?php
// =====================================================
// HP COMPUTER
// FILE: modules/categories/index.php
// CHUC NANG: DANH SACH VA TIM KIEM DANH MUC
// =====================================================

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/permission_check.php';

yeu_cau_quyen('categories.view');

$baseUrl = rtrim(BASE_URL, '/');

// =====================================================
// 1. KHOI TAO CSRF
// =====================================================

if (
    empty($_SESSION['category_csrf_token'])
    || !is_string($_SESSION['category_csrf_token'])
) {
    $_SESSION['category_csrf_token'] = bin2hex(random_bytes(32));
}

// =====================================================
// 2. TIM KIEM VA LOC
// =====================================================

$keyword = $_GET['q'] ?? '';
$status = $_GET['status'] ?? 'ALL';

$keyword = is_string($keyword) ? trim($keyword) : '';

if (!in_array($status, ['ALL', 'ACTIVE', 'INACTIVE'], true)) {
    $status = 'ALL';
}

$limit = 10;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);

if ($page === false || $page === null || $page < 1) {
    $page = 1;
}

// =====================================================
// 3. PHAN QUYEN
// =====================================================

$canCreate = co_quyen('categories.create');
$canEdit = co_quyen('categories.edit');
$canToggle = co_quyen('categories.delete');

$canManage = $canEdit || $canToggle;

// =====================================================
// 4. KHOI TAO DU LIEU
// =====================================================

$stats = [
    'total' => 0,
    'active' => 0,
    'inactive' => 0
];

$categories = [];
$totalRecords = 0;
$totalPages = 1;
$errorMessage = '';

try {

    // =================================================
    // THONG KE
    // =================================================

    $stmtStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(trang_thai = 'ACTIVE'), 0) AS active,
            COALESCE(SUM(trang_thai = 'INACTIVE'), 0) AS inactive
        FROM danh_muc
    ");

    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

    // =================================================
    // DIEU KIEN TIM KIEM
    // =================================================

    $where = [];
    $params = [];

    if ($keyword !== '') {
        $where[] = "dm.ten_danh_muc LIKE :keyword";
        $params[':keyword'] = '%' . $keyword . '%';
    }

    if ($status !== 'ALL') {
        $where[] = "dm.trang_thai = :status";
        $params[':status'] = $status;
    }

    $whereSql = !empty($where)
        ? 'WHERE ' . implode(' AND ', $where)
        : '';

    // =================================================
    // DEM DANH MUC
    // =================================================

    $stmtCount = $pdo->prepare("
        SELECT COUNT(*)
        FROM danh_muc dm
        $whereSql
    ");

    $stmtCount->execute($params);

    $totalRecords = (int)$stmtCount->fetchColumn();

    $totalPages = max(1, (int)ceil($totalRecords / $limit));

    if ($page > $totalPages) {
        $page = $totalPages;
    }

    $offset = ($page - 1) * $limit;

    // =================================================
    // LAY DANH SACH
    // =================================================

    $sql = "
        SELECT
            dm.ma_danh_muc,
            dm.ten_danh_muc,
            dm.ma_danh_muc_cha,
            dm.mo_ta,
            dm.trang_thai,
            dm.ngay_tao,

            cha.ten_danh_muc AS ten_danh_muc_cha,

            (
                SELECT COUNT(*)
                FROM san_pham sp
                WHERE sp.ma_danh_muc = dm.ma_danh_muc
            ) AS so_san_pham,

            (
                SELECT COUNT(*)
                FROM danh_muc con
                WHERE con.ma_danh_muc_cha = dm.ma_danh_muc
            ) AS so_danh_muc_con

        FROM danh_muc dm

        LEFT JOIN danh_muc cha
            ON dm.ma_danh_muc_cha = cha.ma_danh_muc

        $whereSql

        ORDER BY
            CASE
                WHEN dm.ma_danh_muc_cha IS NULL THEN 0
                ELSE 1
            END,
            cha.ten_danh_muc ASC,
            dm.ten_danh_muc ASC

        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();

    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('[HPComputer Categories Index] ' . $e->getMessage());

    $errorMessage = 'Không thể tải danh sách danh mục. Vui lòng thử lại sau.';
}

// =====================================================
// 5. HAM HO TRO
// =====================================================

if (!function_exists('categoryEscape')) {
    function categoryEscape($value)
    {
        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES,
            'UTF-8'
        );
    }
}

if (!function_exists('categoryPaginationUrl')) {
    function categoryPaginationUrl($pageNumber)
    {
        $params = $_GET;
        $params['page'] = $pageNumber;

        return 'categories.php?' . http_build_query($params);
    }
}

?>

<!-- =====================================================
     TIEU DE TRANG
===================================================== -->

<div class="page-heading">

    <div>
        <h1>Quản lý danh mục</h1>
        <p>Quản lý danh mục cha, danh mục con và phân loại sản phẩm.</p>
    </div>

    <?php if ($canCreate): ?>

        <a href="<?= categoryEscape($baseUrl . '/categories.php?action=create') ?>"
           class="btn btn-primary">

            <i class="bi bi-plus-lg"></i>
            Thêm danh mục

        </a>

    <?php endif; ?>

</div>

<!-- =====================================================
     THONG BAO
===================================================== -->

<?php if ($errorMessage !== ''): ?>

    <div class="alert alert-danger">
        <?= categoryEscape($errorMessage) ?>
    </div>

<?php endif; ?>

<?php if (!empty($_SESSION['category_message'])): ?>

    <div class="alert alert-success alert-dismissible fade show">

        <?= categoryEscape($_SESSION['category_message']) ?>

        <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>

    </div>

    <?php unset($_SESSION['category_message']); ?>

<?php endif; ?>

<?php if (!empty($_SESSION['category_error'])): ?>

    <div class="alert alert-danger alert-dismissible fade show">

        <?= categoryEscape($_SESSION['category_error']) ?>

        <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"></button>

    </div>

    <?php unset($_SESSION['category_error']); ?>

<?php endif; ?>

<!-- =====================================================
     THONG KE
===================================================== -->

<div class="row g-3 mb-4">

    <div class="col-md-4">
        <div class="content-card">

            <p class="text-muted mb-1">Tổng danh mục</p>

            <h3 class="mb-0">
                <?= number_format((int)$stats['total']) ?>
            </h3>

            <i class="bi bi-tags fs-2 text-primary"></i>

        </div>
    </div>

    <div class="col-md-4">
        <div class="content-card">

            <p class="text-muted mb-1">Đang hoạt động</p>

            <h3 class="mb-0 text-success">
                <?= number_format((int)$stats['active']) ?>
            </h3>

            <i class="bi bi-check-circle fs-2 text-success"></i>

        </div>
    </div>

    <div class="col-md-4">
        <div class="content-card">

            <p class="text-muted mb-1">Ngừng hoạt động</p>

            <h3 class="mb-0 text-secondary">
                <?= number_format((int)$stats['inactive']) ?>
            </h3>

            <i class="bi bi-pause-circle fs-2 text-secondary"></i>

        </div>
    </div>

</div>

<!-- =====================================================
     DANH SACH DANH MUC
===================================================== -->

<div class="content-card">

    <div class="content-card-header">

        <div>
            <h5>Danh sách danh mục</h5>
            <p>Thông tin các danh mục trong hệ thống.</p>
        </div>

    </div>

    <!-- TIM KIEM -->

    <form method="GET"
          action="<?= categoryEscape($baseUrl . '/categories.php') ?>"
          class="row g-2 mb-4">

        <div class="col-md-6">

            <input
                type="text"
                name="q"
                class="form-control"
                placeholder="Nhập tên danh mục cần tìm..."
                value="<?= categoryEscape($keyword) ?>"
            >

        </div>

        <div class="col-md-3">

            <select name="status" class="form-select">

                <option value="ALL"
                    <?= $status === 'ALL' ? 'selected' : '' ?>>
                    Tất cả trạng thái
                </option>

                <option value="ACTIVE"
                    <?= $status === 'ACTIVE' ? 'selected' : '' ?>>
                    Đang hoạt động
                </option>

                <option value="INACTIVE"
                    <?= $status === 'INACTIVE' ? 'selected' : '' ?>>
                    Ngừng hoạt động
                </option>

            </select>

        </div>

        <div class="col-md-3 d-flex gap-2">

            <button type="submit" class="btn btn-primary">
                <i class="bi bi-search"></i>
                Tìm kiếm
            </button>

            <a href="<?= categoryEscape($baseUrl . '/categories.php') ?>"
               class="btn btn-secondary">
                Làm mới
            </a>

        </div>

    </form>

    <!-- BANG DU LIEU -->

    <div class="table-responsive">

        <table class="table table-hover align-middle">

            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Tên danh mục</th>
                    <th>Danh mục cha</th>
                    <th>Số danh mục con</th>
                    <th>Số sản phẩm</th>
                    <th>Trạng thái</th>
                    <th>Ngày tạo</th>

                    <?php if ($canManage): ?>
                        <th class="text-center">Thao tác</th>
                    <?php endif; ?>
                </tr>
            </thead>

            <tbody>

            <?php if (!empty($errorMessage)): ?>

                <tr>
                    <td colspan="<?= $canManage ? 8 : 7 ?>"
                        class="text-center text-muted py-4">
                        Không thể hiển thị dữ liệu.
                    </td>
                </tr>

            <?php elseif (empty($categories)): ?>

                <tr>
                    <td colspan="<?= $canManage ? 8 : 7 ?>"
                        class="text-center text-muted py-4">

                        <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                        Không tìm thấy danh mục nào.

                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($categories as $category): ?>

                    <?php
                    $categoryId = (int)$category['ma_danh_muc'];
                    $isActive = $category['trang_thai'] === 'ACTIVE';
                    ?>

                    <tr>

                        <td>
                            #<?= $categoryId ?>
                        </td>

                        <td>

                            <div class="fw-semibold">

                                <?php if ($category['ma_danh_muc_cha'] === null): ?>

                                    <i class="bi bi-folder-fill text-warning me-1"></i>

                                <?php else: ?>

                                    <span class="ms-3">
                                        <i class="bi bi-arrow-return-right text-muted me-1"></i>
                                    </span>

                                <?php endif; ?>

                                <?= categoryEscape($category['ten_danh_muc']) ?>

                            </div>

                            <?php if (!empty($category['mo_ta'])): ?>

                                <small class="text-muted">
                                    <?= categoryEscape($category['mo_ta']) ?>
                                </small>

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if ($category['ma_danh_muc_cha'] === null): ?>

                                <span class="text-muted">Danh mục gốc</span>

                            <?php else: ?>

                                <?= categoryEscape(
                                    $category['ten_danh_muc_cha'] ?? 'Không xác định'
                                ) ?>

                            <?php endif; ?>

                        </td>

                        <td>
                            <?= number_format((int)$category['so_danh_muc_con']) ?>
                        </td>

                        <td>
                            <?= number_format((int)$category['so_san_pham']) ?>
                        </td>

                        <td>

                            <?php if ($isActive): ?>

                                <span class="badge bg-success">
                                    Đang hoạt động
                                </span>

                            <?php else: ?>

                                <span class="badge bg-secondary">
                                    Ngừng hoạt động
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>
                            <?= !empty($category['ngay_tao'])
                                ? date('d/m/Y', strtotime($category['ngay_tao']))
                                : '—' ?>
                        </td>

                        <?php if ($canManage): ?>

                            <td class="text-center">

                                <div class="d-flex justify-content-center gap-1">

                                    <?php if ($canEdit): ?>

                                        <a
                                            href="<?= categoryEscape(
                                                $baseUrl . '/categories.php?action=edit&id=' . $categoryId
                                            ) ?>"
                                            class="btn btn-sm btn-outline-primary"
                                            title="Sửa danh mục"
                                        >
                                            <i class="bi bi-pencil-square"></i>
                                        </a>

                                    <?php endif; ?>

                                    <?php if ($canToggle): ?>

                                        <form
                                            method="POST"
                                            action="<?= categoryEscape($baseUrl . '/categories.php?action=toggle') ?>"
                                            onsubmit="return confirm('<?= $isActive
                                                ? 'Bạn có chắc chắn muốn ngừng hoạt động danh mục này?'
                                                : 'Bạn có chắc chắn muốn kích hoạt lại danh mục này?' ?>');"
                                            class="d-inline"
                                        >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= $categoryId ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= categoryEscape($_SESSION['category_csrf_token']) ?>"
                                            >

                                            <?php if ($isActive): ?>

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
                                                    <i class="bi bi-arrow-clockwise"></i>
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

    <!-- PHAN TRANG -->

    <div class="d-flex flex-wrap justify-content-between align-items-center mt-3">

        <div class="text-muted small">

            Hiển thị <?= count($categories) ?>
            / <?= number_format($totalRecords) ?> danh mục.

            Trang <?= $page ?> / <?= $totalPages ?>.

        </div>

        <?php if ($totalPages > 1): ?>

            <nav aria-label="Phân trang">

                <ul class="pagination pagination-sm mb-0">

                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                        <a class="page-link"
                           href="<?= categoryEscape(categoryPaginationUrl(max(1, $page - 1))) ?>">
                            Trước
                        </a>

                    </li>

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    ?>

                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                        <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                            <a class="page-link"
                               href="<?= categoryEscape(categoryPaginationUrl($i)) ?>">
                                <?= $i ?>
                            </a>

                        </li>

                    <?php endfor; ?>

                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                        <a class="page-link"
                           href="<?= categoryEscape(categoryPaginationUrl(min($totalPages, $page + 1))) ?>">
                            Sau
                        </a>

                    </li>

                </ul>

            </nav>

        <?php endif; ?>

    </div>

</div>
