<?php
if(!function_exists('kk_e')||!isset($canCreate)){http_response_code(403);exit;}
$url=kk_e(BASE_URL.'/inventory_stocktakes.php');
$labels=['DRAFT'=>'Bản nháp','COUNTING'=>'Đang kiểm đếm','COMPLETED'=>'Chờ duyệt','CONFIRMED'=>'Đã duyệt','CANCELLED'=>'Đã hủy / từ chối'];
$scopes=['TOAN_BO'=>'Toàn bộ kho','DANH_MUC'=>'Theo danh mục','SAN_PHAM'=>'Theo sản phẩm'];
$owner=$receipt&&(int)$receipt['ma_nguoi_dung']===(int)$_SESSION['ma_nguoi_dung'];
$editable=$owner&&$canCreate&&in_array($receipt['trang_thai']??'', ['DRAFT','COUNTING'],true);
$approvable=$receipt&&!$owner&&$canApprove&&$receipt['trang_thai']==='COMPLETED';
?>
<div class="container-fluid py-4">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h2 class="mb-0"><i class="bi bi-clipboard-check text-primary"></i> <?= $id?'Chi tiết phiếu kiểm kê':($create?'Lập phiếu kiểm kê':'Kiểm kê kho') ?></h2><div class="d-flex flex-wrap gap-2">
<?php if($canCreate&&!$create&&!$id):?><a class="btn btn-primary" href="<?= $url ?>?create=1">+ Lập phiếu kiểm kê</a><?php endif;?>
<?php if($create||$id):?><a class="btn btn-outline-primary" href="<?= $url ?>">Danh sách phiếu</a><?php endif;?>
<a class="btn btn-outline-secondary" href="<?= kk_e(BASE_URL.'/inventory.php') ?>">Quản lý kho</a></div></div>
<?php if($flash):?><div class="alert alert-<?= kk_e($flash[0]) ?>"><?= kk_e($flash[1]) ?></div><?php endif;?>
<div class="alert alert-info">Tạm ngừng giao dịch nhập/xuất và giữ hàng đối với phạm vi đang kiểm kê. Phiếu kiểm đếm không thay đổi tồn. Chỉ phê duyệt hợp lệ mới điều chỉnh dữ liệu. Nếu dữ liệu đã thay đổi, cần lập phiếu kiểm kê mới.</div>
<?php if($id):?>
<?php if(!$receipt):?><div class="alert alert-warning">Không tìm thấy phiếu.</div><?php else:?>
<div class="card card-body mb-3"><h4><?= kk_e($receipt['ma_so_phieu']) ?></h4>
<p>Trạng thái: <strong><?= kk_e($labels[$receipt['trang_thai']]??$receipt['trang_thai']) ?></strong> | Phạm vi: <?= kk_e($scopes[$receipt['pham_vi_kiem_ke']]??'') ?></p>
<p>Người lập: <?= kk_e($receipt['nguoi_lap']) ?> | Chốt số liệu: <?= kk_e($receipt['ngay_chot_so_lieu']) ?></p>
<p class="mb-0">Ghi chú: <?= nl2br(kk_e($receipt['ghi_chu']??'')) ?></p>
<?php if($receipt['trang_thai']==='CONFIRMED'):?><p class="mt-2 mb-0">Người duyệt: <?= kk_e($receipt['nguoi_duyet']) ?> | <?= kk_e($receipt['ngay_xac_nhan']) ?></p><?php endif;?></div>
<?php if($adjust):?><div class="alert alert-success">Chứng từ điều chỉnh: <strong><?= kk_e($adjust['ma_so_phieu']) ?></strong><?php if($adjust['ghi_chu']):?><div><?= nl2br(kk_e($adjust['ghi_chu'])) ?></div><?php endif;?></div><?php endif;?>
<?php if($editable):?><form method="post" action="<?= $url ?>"><input type="hidden" name="csrf_token" value="<?= kk_e($csrf) ?>"><input type="hidden" name="id" value="<?= $id ?>"><?php endif;?>
<div class="card card-body mb-3 table-responsive"><table class="table align-middle"><thead><tr><th>Sản phẩm</th><th>Tồn hệ thống</th><th>Đang giữ</th><th>Kiểm đếm</th><th>Chênh lệch</th><th>Ghi chú / nguyên nhân</th></tr></thead><tbody>
<?php foreach($lines as $r):$lid=(int)$r['ma_chi_tiet_kiem_ke'];$old=json_decode($r['serial_he_thong']??'[]',true)?:[];$actual=json_decode($r['serial_thuc_te']??'[]',true)?:[];?>
<tr><td><?= kk_e($r['ma_sku']) ?><br><strong><?= kk_e($r['ten_san_pham']) ?></strong></td><td><?= (int)$r['so_luong_he_thong'] ?></td><td><?= (int)$r['so_luong_giu_he_thong'] ?></td>
<td><?php if($editable):?><input type="number" min="0" max="1000000" name="counts[<?= $lid ?>]" value="<?= kk_e($r['so_luong_thuc_te']??'') ?>" class="form-control kk-count" data-base="<?= (int)$r['so_luong_he_thong'] ?>" data-diff="kk-diff-<?= $lid ?>" style="min-width:100px"><?php else:?><?= kk_e($r['so_luong_thuc_te']??'Chưa đếm') ?><?php endif;?></td>
<td id="kk-diff-<?= $lid ?>"><?= $r['so_luong_chenh_lech']===null?'—':sprintf('%+d',(int)$r['so_luong_chenh_lech']) ?></td>
<td><?php if($editable):?><textarea class="form-control" name="notes[<?= $lid ?>]" rows="2" maxlength="2000" style="min-width:180px"><?= kk_e($r['ghi_chu']??'') ?></textarea><?php else:?><?= nl2br(kk_e($r['ghi_chu']??'')) ?><?php endif;?></td></tr>
<?php if((int)$r['quan_ly_serial_snapshot']):?><tr><td colspan="6"><div class="row g-3"><div class="col-md-6"><strong>Serial hệ thống tại thời điểm chốt</strong><div class="border rounded p-2 mt-1" style="max-height:200px;overflow:auto"><?php foreach($old as $s):?><div><?= kk_e($s['so_serial']) ?> (<?= kk_e($s['trang_thai']) ?>)</div><?php endforeach;?><?php if(!$old):?>Không có serial trong kho.<?php endif;?></div></div><div class="col-md-6"><strong>Serial kiểm đếm thực tế</strong><?php if($editable):?><textarea name="serials[<?= $lid ?>]" class="form-control mt-1" rows="4" placeholder="Mỗi serial trên một dòng; gồm cả hàng đang giữ"><?= kk_e(implode("\n",$actual)) ?></textarea><?php else:?><div class="border rounded p-2 mt-1" style="max-height:200px;overflow:auto"><?= nl2br(kk_e(implode("\n",$actual))) ?></div><?php endif;?></div></div></td></tr><?php endif;?>
<?php endforeach;?></tbody></table></div>
<?php if($editable):?><div class="d-flex gap-2 flex-wrap mb-3"><button class="btn btn-outline-primary" name="action" value="save">Lưu kiểm đếm</button><button class="btn btn-success" name="action" value="submit">Gửi duyệt</button></div></form><?php endif;?>
<?php if($approvable):?><form method="post" action="<?= $url ?>" class="card card-body mb-3"><input type="hidden" name="csrf_token" value="<?= kk_e($csrf) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="approve"><h5>Phê duyệt điều chỉnh</h5><p>Kiểm tra toàn bộ chênh lệch và serial thực tế. Sau khi duyệt, số liệu tồn được điều chỉnh, serial thiếu chuyển sang MISSING, serial phát hiện thêm hợp lệ được nhập kho. Không thay đổi hàng giữ.</p><div><button class="btn btn-success" onclick="return confirm('Phê duyệt và cập nhật tồn kho?')">Phê duyệt và điều chỉnh kho</button></div></form><?php endif;?>
<?php if($editable||$approvable):?><form method="post" action="<?= $url ?>" class="card card-body mb-3"><input type="hidden" name="csrf_token" value="<?= kk_e($csrf) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="<?= $editable?'cancel':'reject' ?>"><label class="form-label">Lý do <?= $editable?'hủy':'từ chối' ?></label><textarea class="form-control mb-2" name="reason" required maxlength="2000"></textarea><div><button class="btn btn-outline-danger"><?= $editable?'Hủy phiếu':'Từ chối phiếu' ?></button></div></form><?php endif;?>
<?php endif;?>
<?php elseif($create):?>
<form method="post" action="<?= $url ?>" class="card card-body"><input type="hidden" name="csrf_token" value="<?= kk_e($csrf) ?>"><input type="hidden" name="action" value="create">
<label class="form-label">Phạm vi kiểm kê</label><select class="form-select mb-3" name="scope" id="kk-scope"><option value="TOAN_BO">Toàn bộ kho</option><option value="DANH_MUC">Theo danh mục trực tiếp</option><option value="SAN_PHAM">Chọn sản phẩm</option></select>
<div id="kk-cat" class="mb-3" hidden><label class="form-label">Danh mục</label><select class="form-select" name="category"><option value="">-- Chọn --</option><?php foreach($categories as $c):?><option value="<?= (int)$c['ma_danh_muc'] ?>"><?= kk_e($c['ten_danh_muc']) ?></option><?php endforeach;?></select></div>
<div id="kk-products" class="mb-3" hidden><label class="form-label">Sản phẩm</label><div class="border rounded p-3" style="max-height:350px;overflow:auto"><?php foreach($products as $p):?><label class="d-block mb-2"><input type="checkbox" name="products[]" value="<?= (int)$p['ma_san_pham'] ?>"> <?= kk_e($p['ma_sku'].' - '.$p['ten_san_pham']) ?></label><?php endforeach;?></div></div>
<label class="form-label">Ghi chú / khu vực kiểm kê</label><textarea class="form-control mb-3" name="note" maxlength="2000"></textarea><div><button class="btn btn-primary">Lập phiếu và chốt số liệu</button></div></form>
<?php else:?>
<div class="card card-body table-responsive"><table class="table align-middle"><thead><tr><th>Mã phiếu</th><th>Người lập</th><th>Phạm vi</th><th>Ngày kiểm kê</th><th>Trạng thái</th><th></th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><?= kk_e($r['ma_so_phieu']) ?></td><td><?= kk_e($r['nguoi_lap']) ?></td><td><?= kk_e($scopes[$r['pham_vi_kiem_ke']]??'') ?></td><td><?= kk_e($r['ngay_kiem_ke']) ?></td><td><?= kk_e($labels[$r['trang_thai']]??$r['trang_thai']) ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= $url ?>?id=<?= (int)$r['ma_phieu_kiem_ke'] ?>">Chi tiết</a></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="6" class="text-center">Chưa có phiếu kiểm kê.</td></tr><?php endif;?></tbody></table><div class="d-flex gap-2 align-items-center"><?php if($page>1):?><a class="btn btn-sm btn-outline-secondary" href="<?= $url ?>?page=<?= $page-1 ?>">Trước</a><?php endif;?>Trang <?= $page ?>/<?= $pages ?><?php if($page<$pages):?><a class="btn btn-sm btn-outline-secondary" href="<?= $url ?>?page=<?= $page+1 ?>">Sau</a><?php endif;?></div></div>
<?php endif;?></div>
<script>
const scope=document.getElementById('kk-scope');if(scope){const change=()=>{document.getElementById('kk-cat').hidden=scope.value!=='DANH_MUC';document.getElementById('kk-products').hidden=scope.value!=='SAN_PHAM';};scope.addEventListener('change',change);change();}
document.querySelectorAll('.kk-count').forEach(el=>el.addEventListener('input',()=>{const d=document.getElementById(el.dataset.diff);if(el.value===''){d.textContent='—';return;}const n=Number(el.value)-Number(el.dataset.base);d.textContent=(n>0?'+':'')+n;}));
</script>
