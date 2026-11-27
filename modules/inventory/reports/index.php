<?php
// Chi duoc nap qua controller da kiem tra quyen.
if (!isset($headers, $totals) || !function_exists('ir9_e')) { http_response_code(403); exit; }
?>
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div><h3 class="fw-bold mb-1"><i class="bi bi-bar-chart me-2 text-primary"></i>Báo cáo nhập – xuất – tồn</h3><p class="text-muted mb-0">Tổng hợp biến động kho theo kỳ và theo dõi tồn khả dụng hiện tại.</p></div>
        <a class="btn btn-outline-secondary" href="<?= ir9_e(BASE_URL.'/inventory.php') ?>">Quản lý kho</a>
    </div>
    <form class="card border-0 shadow-sm mb-3" method="get" action="<?= ir9_e(BASE_URL.'/inventory_reports.php') ?>">
        <div class="card-body row g-3 align-items-end">
            <div class="col-md-3 col-xl-2"><label class="form-label" for="from">Từ ngày</label><input type="date" required class="form-control" id="from" name="from" value="<?= ir9_e($from) ?>" max="<?= ir9_e($today) ?>"></div>
            <div class="col-md-3 col-xl-2"><label class="form-label" for="to">Đến ngày</label><input type="date" required class="form-control" id="to" name="to" value="<?= ir9_e($to) ?>" max="<?= ir9_e($today) ?>"></div>
            <div class="col-md-6 col-xl-3"><label class="form-label" for="keyword">Sản phẩm / SKU</label><input class="form-control" id="keyword" name="keyword" maxlength="255" value="<?= ir9_e($keyword) ?>" placeholder="Tên sản phẩm hoặc SKU"></div>
            <div class="col-md-4 col-xl-2"><label class="form-label" for="category">Danh mục</label><select class="form-select" id="category" name="category"><option value="">Tất cả</option><?php foreach ($categories as $c): ?><option value="<?= (int)$c['ma_danh_muc'] ?>" <?= $category === (string)$c['ma_danh_muc'] ? 'selected' : '' ?>><?= ir9_e($c['ten_danh_muc']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4 col-xl-3"><label class="form-label" for="stock">Tình trạng hiện tại</label><select class="form-select" id="stock" name="stock"><?php foreach (['ALL'=>'Tất cả','LOW'=>'Sắp hết (1–3)','OUT'=>'Hết khả dụng','AVAILABLE'=>'Còn khả dụng','ANOMALY'=>'Cần đối soát'] as $k=>$v): ?><option value="<?= ir9_e($k) ?>" <?= $status===$k?'selected':'' ?>><?= ir9_e($v) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 d-flex flex-wrap gap-2"><button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i>Xem báo cáo</button><a class="btn btn-outline-secondary" href="<?= ir9_e(BASE_URL.'/inventory_reports.php') ?>">Đặt lại</a><?php if ($canCsv): ?><button class="btn btn-outline-success" type="submit" name="format" value="csv"><i class="bi bi-download me-1"></i>Xuất CSV (Excel)</button><?php endif; ?></div>
        </div>
    </form>
    <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $err): ?><div><?= ir9_e($err) ?></div><?php endforeach; ?></div><?php else: ?>
    <div class="alert alert-info small">Tồn đầu và cuối kỳ được suy tính từ tồn hiện tại và lịch sử đã ghi nhận; dữ liệu cũ thiếu lịch sử có thể sai lệch. Cột tăng/giảm gồm mọi biến động thực tế (nhập, xuất, điều chỉnh, đổi trả, thanh lý); các cột phân loại là thành phần đã tính, không cộng thêm. Hàng giữ và khả dụng là số liệu hiện tại, không phải tại cuối kỳ. Báo cáo gồm cả sản phẩm ngừng kinh doanh.</div>
    <div class="row g-3 mb-3">
        <?php foreach (['Tồn đầu kỳ (suy tính)'=>$totals['opening'],'Tăng trong kỳ'=>$totals['increase'],'Giảm trong kỳ'=>$totals['decrease'],'Tồn cuối kỳ (suy tính)'=>$totals['closing'],'Tồn hiện tại'=>$totals['current'],'Đang giữ'=>$totals['held'],'Sắp hết (loại SP)'=>$low,'Hết khả dụng (loại SP)'=>$out] as $label=>$val): ?>
            <div class="col-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body"><div class="text-muted small"><?= ir9_e($label) ?></div><div class="fs-3 fw-bold"><?= number_format($val,0,',','.') ?></div></div></div></div>
        <?php endforeach; ?>
    </div>
    <?php if ($anomalies): ?><div class="alert alert-warning"><?= $anomalies ?> loại sản phẩm cần đối soát: tồn suy tính âm, giữ vượt tồn, hoặc số giữ không khớp đơn hàng đang HELD. Không tự động sửa dữ liệu.</div><?php endif; ?>
    <div class="card border-0 shadow-sm"><div class="card-body"><div class="d-flex justify-content-between gap-2 mb-3"><h5 class="mb-0">Chi tiết báo cáo</h5><span class="text-muted"><?= count($rows) ?> sản phẩm</span></div>
        <div class="table-responsive"><table class="table table-hover align-middle text-nowrap"><thead><tr><?php foreach ($headers as $h): ?><th><?= ir9_e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php if (!$rows): ?><tr><td colspan="15" class="text-center text-muted">Không có sản phẩm phù hợp bộ lọc.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?><tr><?php foreach (ir9_values($r) as $i=>$v): ?><td class="<?= is_int($v)?'text-end':'' ?> <?= $i===14&&$r['anomaly']?'text-danger fw-bold':'' ?>"><?= is_int($v)?number_format($v,0,',','.'):ir9_e($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        </tbody><tfoot><tr class="fw-bold"><td colspan="4">Tổng theo bộ lọc</td><?php foreach (['opening','increase','decrease','closing','liquidated','adjust_net','return_net','current','held','available'] as $key): ?><td class="text-end"><?= number_format($totals[$key],0,',','.') ?></td><?php endforeach; ?><td></td></tr></tfoot></table></div>
    </div></div>
    <?php endif; ?>
</div>
