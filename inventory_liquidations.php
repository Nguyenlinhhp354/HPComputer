<?php
require_once __DIR__.'/includes/auth_check.php';
require_once __DIR__.'/config/app.php';
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/permission_check.php';
yeu_cau_quyen('inventory.view');
function tl_e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function tl_rows(PDO $db,string $sql,array $args=[]):array{$s=$db->prepare($sql);$s->execute($args);return $s->fetchAll(PDO::FETCH_ASSOC);}
function tl_exec(PDO $db,string $sql,array $args=[]):int{$s=$db->prepare($sql);$s->execute($args);return $s->rowCount();}
function tl_int($v,int $min=1):int{if(!is_int($v)&&!is_string($v))throw new DomainException('Số lượng hoặc mã không hợp lệ.');$n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>2147483647]]);if($n===false)throw new DomainException('Số lượng hoặc mã không hợp lệ.');return $n;}
function tl_note($v):string{if(!is_string($v)||mb_strlen(trim($v))>2000||trim($v)==='')throw new DomainException('Nhập lý do (tối đa 2000 ký tự).');return trim($v);}
function tl_go(string $type,string $msg,int $id=0):void{$_SESSION['tl_flash']=[$type,$msg];header('Location: '.BASE_URL.'/inventory_liquidations.php'.($id?'?id='.$id:''));exit;}
// Khoa theo thu tu san pham -> ton kho -> serial, kiem tra lai ca khi lap va khi duyet.
function tl_check(PDO $db,int $pid,int $qty,array $ids,?int $expectedMode=null):int{
    $p=tl_rows($db,'SELECT ma_san_pham,ten_san_pham,quan_ly_serial FROM san_pham WHERE ma_san_pham=? FOR UPDATE',[$pid])[0]??null;
    $t=tl_rows($db,'SELECT so_luong,so_luong_giu FROM ton_kho WHERE ma_san_pham=? FOR UPDATE',[$pid])[0]??null;
    if(!$p||!$t)throw new DomainException('Sản phẩm không có tồn kho.');
    $name=$p['ten_san_pham'];$mode=(int)$p['quan_ly_serial'];$stock=(int)$t['so_luong'];$held=(int)$t['so_luong_giu'];
    if($expectedMode!==null&&$mode!==$expectedMode)throw new DomainException('Chế độ serial đã thay đổi: '.$name);
    if($qty<1||$held>$stock||$qty>$stock-$held)throw new DomainException('Tồn khả dụng không đủ: '.$name);
    $active=tl_rows($db,"SELECT ma_serial,trang_thai,ma_don_hang FROM serial_san_pham WHERE ma_san_pham=? AND trang_thai IN ('IN_STOCK','RESERVED') ORDER BY ma_serial FOR UPDATE",[$pid]);
    if(!$mode){if($ids||$active)throw new DomainException('Dữ liệu serial không nhất quán: '.$name);return 0;}
    $eligible=[];$reserved=0;foreach($active as $s){if($s['trang_thai']==='RESERVED'){++$reserved;}elseif($s['ma_don_hang']===null){$eligible[(int)$s['ma_serial']]=true;}else{throw new DomainException('Serial trong kho còn liên kết đơn: '.$name);}}
    if(count($active)!==$stock||$reserved!==$held)throw new DomainException('Tồn kho và serial không khớp, cần đối soát: '.$name);
    if(count($ids)!==$qty||count(array_unique($ids))!==$qty)throw new DomainException('Chọn đúng số serial: '.$name);
    foreach($ids as $sid){if(!isset($eligible[$sid]))throw new DomainException('Serial không còn khả dụng hoặc sai sản phẩm: '.$name);}
    return 1;
}
$canCreate=co_quyen('inventory.liquidation.create');$canApprove=co_quyen('inventory.liquidation.approve');
if(empty($_SESSION['tl_csrf']))$_SESSION['tl_csrf']=bin2hex(random_bytes(32));$csrf=$_SESSION['tl_csrf'];
if($_SERVER['REQUEST_METHOD']==='POST'){
 $id=0;
 try{
  $action=$_POST['action']??'';if(!in_array($action,['create','approve','reject','cancel'],true))throw new DomainException('Thao tác không hợp lệ.');
  yeu_cau_quyen(in_array($action,['approve','reject'],true)?'inventory.liquidation.approve':'inventory.liquidation.create');
  $token=$_POST['csrf_token']??null;if(!is_string($token)||!hash_equals($csrf,$token))throw new DomainException('Phiên làm việc không hợp lệ.');
  $uid=tl_int($_SESSION['ma_nguoi_dung']??0);$pdo->beginTransaction();
  if($action==='create'){
   $reason=tl_note($_POST['reason']??'');$counts=$_POST['qty']??[];$serials=$_POST['serials']??[];$notes=$_POST['notes']??[];
   if(!is_array($counts)||!is_array($serials)||!is_array($notes)||count($counts)>200)throw new DomainException('Dữ liệu không hợp lệ.');
   $lines=[];foreach($counts as $p=>$raw){$pid=tl_int($p);$qty=tl_int($raw,0);$selected=$serials[$p]??[];if(!is_array($selected)||count($selected)>1000)throw new DomainException('Danh sách serial không hợp lệ.');$ids=array_map('tl_int',$selected);sort($ids,SORT_NUMERIC);if(!$qty){if($ids)throw new DomainException('Có serial nhưng số lượng bằng 0.');continue;}$lines[$pid]=[$qty,$ids,tl_note($notes[$p]??'')];}
   if(!$lines||count($lines)>50)throw new DomainException('Chọn từ 1 đến 50 mặt hàng.');ksort($lines,SORT_NUMERIC);
   $code='TL'.date('YmdHis').strtoupper(bin2hex(random_bytes(4)));
   tl_exec($pdo,'INSERT INTO phieu_thanh_ly (ma_so_phieu,ma_nguoi_dung,ly_do) VALUES (?,?,?)',[$code,$uid,$reason]);$newId=(int)$pdo->lastInsertId();
   foreach($lines as $pid=>[$qty,$ids,$note]){$mode=tl_check($pdo,$pid,$qty,$ids);tl_exec($pdo,'INSERT INTO chi_tiet_thanh_ly (ma_phieu_thanh_ly,ma_san_pham,so_luong,quan_ly_serial,ghi_chu) VALUES (?,?,?,?,?)',[$newId,$pid,$qty,$mode,$note]);$lid=(int)$pdo->lastInsertId();foreach($ids as $sid)tl_exec($pdo,'INSERT INTO serial_phieu_thanh_ly (ma_chi_tiet_thanh_ly,ma_serial) VALUES (?,?)',[$lid,$sid]);}
   $pdo->commit();tl_go('success','Đã gửi phiếu thanh lý chờ duyệt. Tồn kho chưa thay đổi.',$newId);
  }
  $id=tl_int($_POST['id']??0);$r=tl_rows($pdo,'SELECT * FROM phieu_thanh_ly WHERE ma_phieu_thanh_ly=? FOR UPDATE',[$id])[0]??null;
  if(!$r||$r['trang_thai']!=='PENDING')throw new DomainException('Phiếu không tồn tại hoặc đã xử lý.');
  $owner=(int)$r['ma_nguoi_dung']===$uid;
  if(($action==='cancel'&&!$owner)||($action!=='cancel'&&$owner))throw new DomainException('Không được thực hiện thao tác này trên phiếu.');
  if($action==='cancel'||$action==='reject'){$note=tl_note($_POST['reason']??'');tl_exec($pdo,"UPDATE phieu_thanh_ly SET trang_thai='CANCELLED',ly_do_huy=?,ma_nguoi_xu_ly=?,ngay_xu_ly=NOW() WHERE ma_phieu_thanh_ly=?",[$note,$uid,$id]);$pdo->commit();tl_go('success','Đã hủy/từ chối phiếu. Tồn kho không đổi.',$id);}
  $lines=tl_rows($pdo,'SELECT * FROM chi_tiet_thanh_ly WHERE ma_phieu_thanh_ly=? ORDER BY ma_san_pham FOR UPDATE',[$id]);if(!$lines)throw new DomainException('Phiếu không có chi tiết.');
  foreach($lines as $line){$pid=(int)$line['ma_san_pham'];$qty=(int)$line['so_luong'];$ids=array_map(fn($s)=>(int)$s['ma_serial'],tl_rows($pdo,'SELECT ma_serial FROM serial_phieu_thanh_ly WHERE ma_chi_tiet_thanh_ly=? ORDER BY ma_serial FOR UPDATE',[$line['ma_chi_tiet_thanh_ly']]));tl_check($pdo,$pid,$qty,$ids,(int)$line['quan_ly_serial']);
   $note='Thanh lý '.$r['ma_so_phieu'].': '.$line['ghi_chu'];
   if(tl_exec($pdo,'UPDATE ton_kho SET so_luong=so_luong-?,ngay_cap_nhat=NOW() WHERE ma_san_pham=? AND so_luong>=so_luong_giu+?',[$qty,$pid,$qty])!==1)throw new DomainException('Tồn kho đã thay đổi.');
   foreach($ids as $sid){if(tl_exec($pdo,"UPDATE serial_san_pham SET trang_thai='LIQUIDATED' WHERE ma_serial=? AND ma_san_pham=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL",[$sid,$pid])!==1)throw new DomainException('Serial đã thay đổi.');tl_exec($pdo,"INSERT INTO lich_su_serial (ma_serial,ma_nguoi_dung,trang_thai_cu,trang_thai_moi,ly_do_thay_doi) VALUES (?,?,'IN_STOCK','LIQUIDATED',?)",[$sid,$uid,$note]);}
   tl_exec($pdo,"INSERT INTO lich_su_kho (ma_san_pham,ma_nguoi_dung,loai_bien_dong,huong_bien_dong,so_luong,loai_chung_tu,ma_chung_tu,ghi_chu) VALUES (?,?,'EXPORT','GIAM',?,'PHIEU_THANH_LY',?,?)",[$pid,$uid,$qty,$id,$note]);
  }
  tl_exec($pdo,"UPDATE phieu_thanh_ly SET trang_thai='CONFIRMED',ma_nguoi_xu_ly=?,ngay_xu_ly=NOW() WHERE ma_phieu_thanh_ly=?",[$uid,$id]);$pdo->commit();tl_go('success','Đã duyệt thanh lý, giảm tồn và ghi lịch sử.',$id);
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if(!($e instanceof DomainException))error_log('[liquidation] '.$e->getMessage());tl_go('danger',$e instanceof DomainException?$e->getMessage():'Không thể xử lý phiếu. Kiểm tra nhật ký PHP; giao dịch chưa được lưu.',$id);}
}
$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
$create=!$id&&isset($_GET['create'])&&$canCreate;$flash=$_SESSION['tl_flash']??null;unset($_SESSION['tl_flash']);
$r=null;$lines=[];$serialMap=[];$rows=[];$products=[];
if($id){$r=tl_rows($pdo,'SELECT p.*,u.ho_ten AS nguoi_lap,a.ho_ten AS nguoi_xu_ly FROM phieu_thanh_ly p JOIN nguoi_dung u ON u.ma_nguoi_dung=p.ma_nguoi_dung LEFT JOIN nguoi_dung a ON a.ma_nguoi_dung=p.ma_nguoi_xu_ly WHERE p.ma_phieu_thanh_ly=?',[$id])[0]??null;if($r){$lines=tl_rows($pdo,'SELECT c.*,s.ma_sku,s.ten_san_pham FROM chi_tiet_thanh_ly c JOIN san_pham s ON s.ma_san_pham=c.ma_san_pham WHERE c.ma_phieu_thanh_ly=? ORDER BY c.ma_san_pham',[$id]);foreach(tl_rows($pdo,'SELECT x.ma_chi_tiet_thanh_ly,s.so_serial FROM serial_phieu_thanh_ly x JOIN chi_tiet_thanh_ly c ON c.ma_chi_tiet_thanh_ly=x.ma_chi_tiet_thanh_ly JOIN serial_san_pham s ON s.ma_serial=x.ma_serial WHERE c.ma_phieu_thanh_ly=? ORDER BY s.so_serial',[$id]) as $s)$serialMap[$s['ma_chi_tiet_thanh_ly']][]=$s;}}
elseif($create){$search=trim(is_string($_GET['q']??null)?$_GET['q']:'');$like='%'.$search.'%';$products=tl_rows($pdo,'SELECT s.ma_san_pham,s.ma_sku,s.ten_san_pham,s.quan_ly_serial,CAST(t.so_luong AS SIGNED)-CAST(t.so_luong_giu AS SIGNED) AS available FROM san_pham s JOIN ton_kho t ON t.ma_san_pham=s.ma_san_pham WHERE t.so_luong>t.so_luong_giu AND (s.ten_san_pham LIKE ? OR s.ma_sku LIKE ?) ORDER BY s.ten_san_pham LIMIT 100',[$like,$like]);foreach($products as $p){if((int)$p['quan_ly_serial'])$serialMap[$p['ma_san_pham']]=tl_rows($pdo,"SELECT ma_serial,so_serial FROM serial_san_pham WHERE ma_san_pham=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL ORDER BY so_serial LIMIT 1000",[$p['ma_san_pham']]);}}
else{$pages=max(1,(int)ceil((int)$pdo->query('SELECT COUNT(*) FROM phieu_thanh_ly')->fetchColumn()/20));$page=min($pages,max(1,(int)($_GET['page']??1)));$rows=tl_rows($pdo,'SELECT p.*,u.ho_ten AS nguoi_lap FROM phieu_thanh_ly p JOIN nguoi_dung u ON u.ma_nguoi_dung=p.ma_nguoi_dung ORDER BY p.ma_phieu_thanh_ly DESC LIMIT 20 OFFSET '.(($page-1)*20));}
$pageTitle='Thanh lý hàng hóa';require __DIR__.'/includes/header.php';require __DIR__.'/includes/navbar.php';
?>
<div class="admin-layout"><?php require __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php require __DIR__.'/modules/inventory/liquidations/index.php';?></main></div>
<?php require __DIR__.'/includes/footer.php';?>
