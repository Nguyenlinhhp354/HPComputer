<?php
// =====================================================
// HP COMPUTER
// FILE: modules/users/index.php
// CHUC NANG: QUAN LY TAI KHOAN
// =====================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../includes/auth_check.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';

// =====================================================
// HAM HO TRO
// =====================================================

$escape = function ($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
};

// =====================================================
// KHOI TAO
// =====================================================

$keyword = trim($_GET['keyword'] ?? '');
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1) {
    $page = 1;
}

$limit = 10;
$offset = ($page - 1) * $limit;

// =====================================================
// DANH SACH TRANG THAI
// =====================================================

$statusOptions = [
    'ACTIVE' => 'Đang hoạt động',
    'INACTIVE' => 'Ngừng hoạt động',
    'LOCKED' => 'Đã khóa'
];

if (!array_key_exists($statusFilter, $statusOptions)) {
    $statusFilter = '';
}

// =====================================================
// LAY DANH SACH VAI TRO
// =====================================================

$roleStmt = $pdo->query("
    SELECT ma_vai_tro, ten_vai_tro
    FROM vai_tro
    ORDER BY ma_vai_tro ASC
");

$roles = $roleStmt->fetchAll(PDO::FETCH_ASSOC);

// Kiểm tra vai trò lọc có tồn tại hay không
$validRoleIds = array_map(
    'strval',
    array_column($roles, 'ma_vai_tro')
);

if (
    $roleFilter !== ''
    && !in_array((string) $roleFilter, $validRoleIds, true)
) {
    $roleFilter = '';
}

// =====================================================
// XU LY THONG BAO
// =====================================================

$successMessages = [
    'created' => 'Tạo tài khoản mới thành công.',
    'updated' => 'Cập nhật thông tin tài khoản thành công.',
    'password_reset' => 'Đặt lại mật khẩu tài khoản thành công.',
    'status_updated' => 'Cập nhật trạng thái tài khoản thành công.',
    'deleted' => 'Thao tác tài khoản đã được thực hiện thành công.'
];

$errorMessages = [
    'notfound' => 'Không tìm thấy tài khoản cần thao tác.',
    'invalidid' => 'Mã tài khoản không hợp lệ.',
    'invalidrole' => 'Vai trò tài khoản không hợp lệ.',
    'invalidstatus' => 'Trạng thái tài khoản không hợp lệ.',
    'csrf' => 'Phiên làm việc không hợp lệ. Vui lòng thử lại.',
    'permission' => 'Bạn không có quyền thực hiện thao tác này.',
    'update_failed' => 'Cập nhật tài khoản thất bại. Vui lòng thử lại.',
    'password_failed' => 'Đặt lại mật khẩu thất bại. Vui lòng thử lại.',
    'last_admin' => 'Không thể thực hiện vì hệ thống phải có ít nhất một Admin.',
    'self_action' => 'Bạn không thể thực hiện thao tác này với tài khoản của chính mình.'
];

$successCode = $_GET['success'] ?? '';
$errorCode = $_GET['error'] ?? '';

$successMessage = '';
$errorMessage = '';

if (
    is_string($successCode)
    && isset($successMessages[$successCode])
) {
    $successMessage = $successMessages[$successCode];
}

if (
    is_string($errorCode)
    && isset($errorMessages[$errorCode])
) {
    $errorMessage = $errorMessages[$errorCode];
}

// Hỗ trợ các tham số thông báo được sử dụng ở edit.php/reset_password.php
if (isset($_GET['updated']) && $_GET['updated'] === '1') {
    $successMessage = $successMessages['updated'];
}

if (isset($_GET['password_reset']) && $_GET['password_reset'] === '1') {
    $successMessage = $successMessages['password_reset'];
}

if (isset($_GET['created']) && $_GET['created'] === '1') {
    $successMessage = $successMessages['created'];
}

// =====================================================
// DIEU KIEN TIM KIEM VA LOC
// =====================================================

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = "(
        nd.ten_dang_nhap LIKE :keyword1
        OR nd.ho_ten LIKE :keyword2
        OR nd.email LIKE :keyword3
    )";

    $searchValue = '%' . $keyword . '%';

    $params[':keyword1'] = $searchValue;
    $params[':keyword2'] = $searchValue;
    $params[':keyword3'] = $searchValue;
}

if ($roleFilter !== '') {
    $where[] = "nd.ma_vai_tro = :role";
    $params[':role'] = (int) $roleFilter;
}

if ($statusFilter !== '') {
    $where[] = "nd.trang_thai = :status";
    $params[':status'] = $statusFilter;
}

$whereSql = '';

if (!empty($where)) {
    $whereSql = ' WHERE ' . implode(' AND ', $where);
}

// =====================================================
// THONG KE TAI KHOAN
// =====================================================

$statisticsStmt = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN trang_thai = 'ACTIVE' THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN trang_thai = 'INACTIVE' THEN 1 ELSE 0 END) AS inactive,
        SUM(CASE WHEN trang_thai = 'LOCKED' THEN 1 ELSE 0 END) AS locked
    FROM nguoi_dung
");

$statistics = $statisticsStmt->fetch(PDO::FETCH_ASSOC);

$totalUsers = (int) ($statistics['total'] ?? 0);
$activeUsers = (int) ($statistics['active'] ?? 0);
$inactiveUsers = (int) ($statistics['inactive'] ?? 0);
$lockedUsers = (int) ($statistics['locked'] ?? 0);

// =====================================================
// DEM SO TAI KHOAN THEO DIEU KIEN LOC
// =====================================================

$countSql = "
    SELECT COUNT(*)
    FROM nguoi_dung nd
    INNER JOIN vai_tro vt
        ON nd.ma_vai_tro = vt.ma_vai_tro
    $whereSql
";

$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);

$filteredTotal = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($filteredTotal / $limit));

if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

// =====================================================
// LAY DANH SACH TAI KHOAN
// =====================================================

$listSql = "
    SELECT
        nd.ma_nguoi_dung,
        nd.ma_vai_tro,
        nd.ten_dang_nhap,
        nd.ho_ten,
        nd.email,
        nd.so_dien_thoai,
        nd.trang_thai,
        nd.ngay_tao,
        vt.ten_vai_tro
    FROM nguoi_dung nd
    INNER JOIN vai_tro vt
        ON nd.ma_vai_tro = vt.ma_vai_tro
    $whereSql
    ORDER BY nd.ma_nguoi_dung DESC
    LIMIT :limit OFFSET :offset
";

$listStmt = $pdo->prepare($listSql);

foreach ($params as $key => $value) {
    $listStmt->bindValue($key, $value);
}

$listStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$listStmt->execute();

$users = $listStmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// HAM TAO URL PHAN TRANG
// =====================================================

$buildPageUrl = function ($pageNumber) use (
    $keyword,
    $roleFilter,
    $statusFilter
) {
    $query = [
        'page' => $pageNumber
    ];

    if ($keyword !== '') {
        $query['keyword'] = $keyword;
    }

    if ($roleFilter !== '') {
        $query['role'] = $roleFilter;
    }

    if ($statusFilter !== '') {
        $query['status'] = $statusFilter;
    }

    return BASE_URL . '/users.php?' . http_build_query($query);
};

// =====================================================
// HAM HIEN THI TRANG THAI
// =====================================================

$getStatusLabel = function ($status) {
    switch ($status) {
        case 'ACTIVE':
            return 'Đang hoạt động';

        case 'INACTIVE':
            return 'Ngừng hoạt động';

        case 'LOCKED':
            return 'Đã khóa';

        default:
            return 'Không xác định';
    }
};

$getStatusClass = function ($status) {
    switch ($status) {
        case 'ACTIVE':
            return 'bg-success';

        case 'INACTIVE':
            return 'bg-secondary';

        case 'LOCKED':
            return 'bg-danger';

        default:
            return 'bg-dark';
    }
};

?>

<!-- =====================================================
     NOI DUNG TRANG QUAN LY TAI KHOAN
===================================================== -->

<div class="container-fluid">

    <!-- TIEU DE -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">

        <div>
            <h4 class="fw-bold mb-1">
                <i class="bi bi-people me-2"></i>
                Quản lý tài khoản
            </h4>

            <p class="text-muted mb-0">
                Quản lý thông tin, vai trò và trạng thái tài khoản người dùng.
            </p>
        </div>

        <a href="<?= $escape(BASE_URL) ?>/modules/users/create.php"
           class="btn btn-primary">

            <i class="bi bi-person-plus me-1"></i>
            Tạo tài khoản

        </a>

    </div>

    <!-- =================================================
         THONG BAO KET QUA
    ================================================== -->

    <?php if ($successMessage !== ''): ?>

        <div class="alert alert-success alert-dismissible fade show"
             role="alert">

            <i class="bi bi-check-circle-fill me-2"></i>

            <strong>Thành công!</strong>
            <?= $escape($successMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Đóng">
            </button>

        </div>

    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>

        <div class="alert alert-danger alert-dismissible fade show"
             role="alert">

            <i class="bi bi-exclamation-triangle-fill me-2"></i>

            <strong>Thất bại!</strong>
            <?= $escape($errorMessage) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert"
                    aria-label="Đóng">
            </button>

        </div>

    <?php endif; ?>

    <!-- =================================================
         THONG KE
    ================================================== -->

    <div class="row g-3 mb-4">

        <div class="col-xl-3 col-md-6">

            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Tổng tài khoản</p>

                            <h3 class="fw-bold mb-0">
                                <?= $totalUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-primary bg-opacity-10 p-3">
                            <i class="bi bi-people text-primary fs-3"></i>
                        </div>

                    </div>

                </div>
            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Đang hoạt động</p>

                            <h3 class="fw-bold text-success mb-0">
                                <?= $activeUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-success bg-opacity-10 p-3">
                            <i class="bi bi-person-check text-success fs-3"></i>
                        </div>

                    </div>

                </div>
            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Ngừng hoạt động</p>

                            <h3 class="fw-bold text-secondary mb-0">
                                <?= $inactiveUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-secondary bg-opacity-10 p-3">
                            <i class="bi bi-person-dash text-secondary fs-3"></i>
                        </div>

                    </div>

                </div>
            </div>

        </div>

        <div class="col-xl-3 col-md-6">

            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>
                            <p class="text-muted mb-1">Đã khóa</p>

                            <h3 class="fw-bold text-danger mb-0">
                                <?= $lockedUsers ?>
                            </h3>
                        </div>

                        <div class="rounded-circle bg-danger bg-opacity-10 p-3">
                            <i class="bi bi-lock text-danger fs-3"></i>
                        </div>

                    </div>

                </div>
            </div>

        </div>

    </div>

    <!-- =================================================
         TIM KIEM VA LOC
    ================================================== -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-header bg-white py-3">

            <h6 class="fw-bold mb-0">
                <i class="bi bi-search me-2"></i>
                Tìm kiếm và lọc tài khoản
            </h6>

        </div>

        <div class="card-body">

            <form method="GET" action="<?= $escape(BASE_URL) ?>/users.php">

                <div class="row g-3">

                    <div class="col-lg-5 col-md-12">

                        <label class="form-label">
                            Từ khóa
                        </label>

                        <input type="text"
                               name="keyword"
                               class="form-control"
                               placeholder="Tên đăng nhập, họ tên hoặc email..."
                               value="<?= $escape($keyword) ?>">

                    </div>

                    <div class="col-lg-3 col-md-6">

                        <label class="form-label">
                            Vai trò
                        </label>

                        <select name="role" class="form-select">

                            <option value="">
                                Tất cả vai trò
                            </option>

                            <?php foreach ($roles as $role): ?>

                                <option
                                    value="<?= (int) $role['ma_vai_tro'] ?>"
                                    <?= (string) $roleFilter === (string) $role['ma_vai_tro'] ? 'selected' : '' ?>
                                >
                                    <?= $escape($role['ten_vai_tro']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-2 col-md-6">

                        <label class="form-label">
                            Trạng thái
                        </label>

                        <select name="status" class="form-select">

                            <option value="">
                                Tất cả
                            </option>

                            <?php foreach ($statusOptions as $value => $label): ?>

                                <option
                                    value="<?= $escape($value) ?>"
                                    <?= $statusFilter === $value ? 'selected' : '' ?>
                                >
                                    <?= $escape($label) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-2 col-md-12 d-flex align-items-end gap-2">

                        <button type="submit" class="btn btn-primary flex-grow-1">

                            <i class="bi bi-search me-1"></i>
                            Tìm

                        </button>

                        <a href="<?= $escape(BASE_URL) ?>/users.php"
                           class="btn btn-outline-secondary"
                           title="Xóa bộ lọc">

                            <i class="bi bi-arrow-counterclockwise"></i>

                        </a>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- =================================================
         DANH SACH TAI KHOAN
    ================================================== -->

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <h6 class="fw-bold mb-0">
                    <i class="bi bi-list-ul me-2"></i>
                    Danh sách tài khoản
                </h6>

                <span class="text-muted small">
                    Tìm thấy <?= $filteredTotal ?> tài khoản
                </span>

            </div>

        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">

                        <tr>
                            <th class="text-center" style="width: 65px;">
                                STT
                            </th>

                            <th>Tài khoản</th>

                            <th>Họ và tên</th>

                            <th>Email</th>

                            <th>Số điện thoại</th>

                            <th>Vai trò</th>

                            <th>Trạng thái</th>

                            <th class="text-center" style="width: 150px;">
                                Thao tác
                            </th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($users)): ?>

                            <tr>
                                <td colspan="8" class="text-center py-5">

                                    <i class="bi bi-inbox fs-1 text-muted d-block mb-2"></i>

                                    <span class="text-muted">
                                        Không tìm thấy tài khoản phù hợp.
                                    </span>

                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($users as $index => $user): ?>

                                <tr>

                                    <td class="text-center">
                                        <?= $offset + $index + 1 ?>
                                    </td>

                                    <td>
                                        <span class="fw-semibold">
                                            <?= $escape($user['ten_dang_nhap']) ?>
                                        </span>

                                        <div class="text-muted small">
                                            ID: <?= (int) $user['ma_nguoi_dung'] ?>
                                        </div>
                                    </td>

                                    <td>
                                        <?= $escape($user['ho_ten']) ?>
                                    </td>

                                    <td>
                                        <?= $escape($user['email']) ?>
                                    </td>

                                    <td>
                                        <?= $escape($user['so_dien_thoai']) ?>
                                    </td>

                                    <td>
                                        <span class="badge bg-info text-dark">
                                            <?= $escape($user['ten_vai_tro']) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <span class="badge <?= $escape($getStatusClass($user['trang_thai'])) ?>">
                                            <?= $escape($getStatusLabel($user['trang_thai'])) ?>
                                        </span>

                                    </td>

                                    <td class="text-center">

                                        <div class="btn-group" role="group">

                                            <!-- SUA TAI KHOAN -->
                                            <a href="<?= $escape(BASE_URL) ?>/modules/users/edit.php?id=<?= (int) $user['ma_nguoi_dung'] ?>"
                                               class="btn btn-sm btn-outline-primary"
                                               title="Sửa tài khoản">

                                                <i class="bi bi-pencil-square"></i>

                                            </a>

                                            <!-- RESET MAT KHAU -->
                                            <a href="<?= $escape(BASE_URL) ?>/modules/users/reset_password.php?id=<?= (int) $user['ma_nguoi_dung'] ?>"
                                               class="btn btn-sm btn-outline-warning"
                                               title="Đặt lại mật khẩu">

                                                <i class="bi bi-key"></i>

                                            </a>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- =================================================
             PHAN TRANG
        ================================================== -->

        <?php if ($totalPages > 1): ?>

            <div class="card-footer bg-white">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <div class="text-muted small">
                        Trang <?= $page ?> / <?= $totalPages ?>
                        — Tổng <?= $filteredTotal ?> tài khoản
                    </div>

                    <nav aria-label="Phân trang tài khoản">

                        <ul class="pagination pagination-sm mb-0">

                            <!-- TRANG TRUOC -->
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= $escape($buildPageUrl(max(1, $page - 1))) ?>">

                                    <i class="bi bi-chevron-left"></i>

                                </a>

                            </li>

                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            ?>

                            <?php if ($startPage > 1): ?>

                                <li class="page-item">
                                    <a class="page-link"
                                       href="<?= $escape($buildPageUrl(1)) ?>">
                                        1
                                    </a>
                                </li>

                                <?php if ($startPage > 2): ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>
                                <?php endif; ?>

                            <?php endif; ?>

                            <?php for ($i = $startPage; $i <= $endPage; $i++): ?>

                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">

                                    <a class="page-link"
                                       href="<?= $escape($buildPageUrl($i)) ?>">
                                        <?= $i ?>
                                    </a>

                                </li>

                            <?php endfor; ?>

                            <?php if ($endPage < $totalPages): ?>

                                <?php if ($endPage < $totalPages - 1): ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>
                                <?php endif; ?>

                                <li class="page-item">
                                    <a class="page-link"
                                       href="<?= $escape($buildPageUrl($totalPages)) ?>">
                                        <?= $totalPages ?>
                                    </a>
                                </li>

                            <?php endif; ?>

                            <!-- TRANG SAU -->
                            <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                                <a class="page-link"
                                   href="<?= $escape($buildPageUrl(min($totalPages, $page + 1))) ?>">

                                    <i class="bi bi-chevron-right"></i>

                                </a>

                            </li>

                        </ul>

                    </nav>

                </div>

            </div>

        <?php endif; ?>

    </div>

</div>
