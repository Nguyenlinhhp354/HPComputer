<?php
require_once __DIR__.'/includes/auth_check.php';
require_once __DIR__.'/config/app.php';
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/permission_check.php';
yeu_cau_quyen('inventory.view');
function kk_e($v): string {return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function kk_int($v,int $min=1,int $max=2147483647): int {
    if(!is_string($v)&&!is_int($v)) throw new DomainException('Số nguyên không hợp lệ.');
    $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if($n===false) throw new DomainException('Số nguyên không hợp lệ.'); return $n;
}
function kk_note($v,int $max=2000): string {
    if(!is_string($v)||mb_strlen($v)>$max) throw new DomainException('Ghi chú không hợp lệ.'); return trim($v);
}
function kk_rows(PDO $db,string $sql,array $args=[]): array { $s=$db->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC); }
function kk_exec(PDO $db,string $sql,array $args=[]): int { $s=$db->prepare($sql);$s->execute($args);return $s->rowCount(); }
function kk_code(string $prefix):string{return $prefix.date('YmdHis').strtoupper(bin2hex(random_bytes(4)));}
function kk_key(string $s): string {return 's:'.mb_strtoupper($s,'UTF-8');}
function kk_serials($text): array {
    if(!is_string($text)||strlen($text)>500000) throw new DomainException('Danh sách serial không hợp lệ.');
    $out=[]; foreach(preg_split('/\R/u',trim($text)) as $line){$line=trim($line);if($line==='')continue;
        if(mb_strlen($line)>150 || isset($out[kk_key($line)]))throw new DomainException('Serial trùng hoặc quá dài.');$out[kk_key($line)]=$line;}
    return array_values($out);
}
// Gọi trong transaction. Cùng thứ tự khóa sản phẩm -> tồn -> serial với nhập/xuất/giữ hàng.
function kk_snapshot(PDO $db,int $pid): array {
    $p=kk_rows($db,'SELECT ma_san_pham,ten_san_pham,quan_ly_serial FROM san_pham WHERE ma_san_pham=? FOR UPDATE',[$pid])[0]??null;
    if(!$p)throw new DomainException('Không tìm thấy sản phẩm.');
    $t=kk_rows($db,'SELECT so_luong,so_luong_giu,ngay_cap_nhat FROM ton_kho WHERE ma_san_pham=? FOR UPDATE',[$pid])[0]??null;
    $qty=(int)($t['so_luong']??0);$held=(int)($t['so_luong_giu']??0);
    $serial=kk_rows($db,"SELECT ma_serial,so_serial,trang_thai,ma_don_hang FROM serial_san_pham WHERE ma_san_pham=? AND trang_thai IN ('IN_STOCK','RESERVED') ORDER BY ma_serial FOR UPDATE",[$pid]);
    $last=kk_rows($db,'SELECT ma_lich_su_kho FROM lich_su_kho WHERE ma_san_pham=? ORDER BY ma_lich_su_kho DESC LIMIT 1 FOR UPDATE',[$pid])[0]??null;
    $hash=hash('sha256',json_encode([(int)$p['quan_ly_serial'],$t,$serial,$last],JSON_THROW_ON_ERROR));
    return ['product'=>$p,'qty'=>$qty,'held'=>$held,'serial'=>$serial,'hash'=>$hash,'exists'=>$t!==null];
}
function kk_validate_count(array $snap,int $count,array $actual): void {
    if($count<$snap['held'])throw new DomainException('Số kiểm đếm nhỏ hơn số lượng đang giữ: '.$snap['product']['ten_san_pham']);
    if(!(int)$snap['product']['quan_ly_serial']) {if($actual || $snap['serial'])throw new DomainException('Sản phẩm không quản lý serial nhưng có dữ liệu serial, cần đối soát trước.');return;}
    if(count($actual)!==$count)throw new DomainException('Số serial thực tế không khớp số kiểm đếm: '.$snap['product']['ten_san_pham']);
    $keys=array_fill_keys(array_map('kk_key',$actual),true);
    $reserved=0; foreach($snap['serial'] as $s){
        if($s['trang_thai']==='RESERVED'){++$reserved;if(!isset($keys[kk_key($s['so_serial'])]))throw new DomainException('Không thể điều chỉnh mất serial đang giữ cho đơn hàng.');}
        elseif($s['ma_don_hang']!==null)throw new DomainException('Serial trong kho còn liên kết đơn, cần đối soát.');
    }
    if($reserved!==$snap['held'])throw new DomainException('Số serial giữ hàng không khớp tồn giữ, cần đối soát.');
}
function kk_go(string $type,string $msg,int $id=0):void{$_SESSION['kk_flash']=[$type,$msg];header('Location: '.BASE_URL.'/inventory_stocktakes.php'.($id?'?id='.$id:''));exit;}
$canCreate=co_quyen('inventory.stocktake.create');$canApprove=co_quyen('inventory.stocktake.approve');
if(empty($_SESSION['kk_csrf']))$_SESSION['kk_csrf']=bin2hex(random_bytes(32));$csrf=$_SESSION['kk_csrf'];
if($_SERVER['REQUEST_METHOD']==='POST'){
    $id=0;
    try{
        $action=$_POST['action']??'';
        if(!in_array($action,['create','save','submit','cancel','approve','reject'],true))throw new DomainException('Thao tác không hợp lệ.');
        yeu_cau_quyen(in_array($action,['approve','reject'],true)?'inventory.stocktake.approve':'inventory.stocktake.create');
        $token=$_POST['csrf_token']??null;if(!is_string($token)||!hash_equals($csrf,$token))throw new DomainException('Phiên làm việc không hợp lệ.');
        $uid=kk_int($_SESSION['ma_nguoi_dung']??0);
        $pdo->beginTransaction();
        if($action==='create'){
            $scope=$_POST['scope']??'';$note=kk_note($_POST['note']??'');
            if($scope==='TOAN_BO')$products=kk_rows($pdo,'SELECT ma_san_pham FROM san_pham ORDER BY ma_san_pham LIMIT 201');
            elseif($scope==='DANH_MUC')$products=kk_rows($pdo,'SELECT ma_san_pham FROM san_pham WHERE ma_danh_muc=? ORDER BY ma_san_pham LIMIT 201',[kk_int($_POST['category']??0)]);
            elseif($scope==='SAN_PHAM'){
                $ids=$_POST['products']??[];if(!is_array($ids)||!$ids||count($ids)>200)throw new DomainException('Chọn từ 1 đến 200 sản phẩm.');
                $ids=array_unique(array_map(fn($v)=>kk_int($v),$ids));sort($ids,SORT_NUMERIC);$products=array_map(fn($v)=>['ma_san_pham'=>$v],$ids);
            } else throw new DomainException('Phạm vi không hợp lệ.');
            if(!$products||count($products)>200)throw new DomainException('Phạm vi cần từ 1 đến 200 sản phẩm; hãy chia thành nhiều phiếu.');
            kk_exec($pdo,"INSERT INTO phieu_kiem_ke (ma_so_phieu,ma_nguoi_dung,pham_vi_kiem_ke,ngay_chot_so_lieu,trang_thai,ghi_chu) VALUES (?,?,?,NOW(),'DRAFT',?)",[kk_code('KK'),$uid,$scope,$note]);$newId=(int)$pdo->lastInsertId();
            foreach($products as $r){$pid=(int)$r['ma_san_pham'];$s=kk_snapshot($pdo,$pid);
                kk_exec($pdo,'INSERT INTO chi_tiet_kiem_ke (ma_phieu_kiem_ke,ma_san_pham,so_luong_he_thong,so_luong_giu_he_thong,snapshot_hash,quan_ly_serial_snapshot,serial_he_thong) VALUES (?,?,?,?,?,?,?)',[$newId,$pid,$s['qty'],$s['held'],$s['hash'],(int)$s['product']['quan_ly_serial'],json_encode($s['serial'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            }
            $pdo->commit();kk_go('success','Đã lập phiếu và chốt số liệu hệ thống. Tồn kho chưa thay đổi.',$newId);
        }
        $id=kk_int($_POST['id']??0);
        $receipt=kk_rows($pdo,'SELECT * FROM phieu_kiem_ke WHERE ma_phieu_kiem_ke=? FOR UPDATE',[$id])[0]??null;
        if(!$receipt)throw new DomainException('Không tìm thấy phiếu.');
        $state=$receipt['trang_thai'];$owner=(int)$receipt['ma_nguoi_dung']===$uid;
        if(in_array($action,['save','submit','cancel'],true)&&(!$owner||!in_array($state,['DRAFT','COUNTING'],true)))throw new DomainException('Chỉ người lập được sửa hoặc hủy phiếu chưa gửi duyệt.');
        if(in_array($action,['approve','reject'],true)&&($state!=='COMPLETED'||$owner))throw new DomainException('Chỉ người duyệt khác người lập được xử lý phiếu chờ duyệt.');
        if(in_array($action,['cancel','reject'],true)){
            $reason=kk_note($_POST['reason']??'');if($reason==='')throw new DomainException('Nhập lý do.');
            kk_exec($pdo,"UPDATE phieu_kiem_ke SET trang_thai='CANCELLED',ghi_chu=CONCAT(COALESCE(ghi_chu,''),?) WHERE ma_phieu_kiem_ke=?",["\n[Hủy/Từ chối #$uid] ".$reason,$id]);$pdo->commit();kk_go('success','Đã hủy/từ chối phiếu. Tồn kho không đổi.',$id);
        }
        $lines=kk_rows($pdo,'SELECT * FROM chi_tiet_kiem_ke WHERE ma_phieu_kiem_ke=? ORDER BY ma_san_pham FOR UPDATE',[$id]);
        if(!$lines)throw new DomainException('Phiếu không có chi tiết.');
        if(in_array($action,['save','submit'],true)){
            $counts=$_POST['counts']??[];$serials=$_POST['serials']??[];$notes=$_POST['notes']??[];
            if(!is_array($counts)||!is_array($serials)||!is_array($notes))throw new DomainException('Dữ liệu không hợp lệ.');
            foreach($lines as $line){$lid=(int)$line['ma_chi_tiet_kiem_ke'];$raw=$counts[$lid]??'';$note=kk_note($notes[$lid]??'');$actual=kk_serials($serials[$lid]??'');
                $count=$raw===''?null:kk_int($raw,0,1000000);$diff=$count===null?null:$count-(int)$line['so_luong_he_thong'];
                if($action==='submit'){
                    if($count===null)throw new DomainException('Nhập số kiểm đếm cho tất cả sản phẩm.');
                    if(!$line['snapshot_hash'])throw new DomainException('Phiếu cũ chưa có số liệu chốt. Hãy lập phiếu mới.');
                    $snap=kk_snapshot($pdo,(int)$line['ma_san_pham']);if($snap['hash']!==$line['snapshot_hash'])throw new DomainException('Tồn kho hoặc serial đã thay đổi. Hủy phiếu và kiểm kê lại.');
                    kk_validate_count($snap,$count,$actual);
                    if($diff!==0&&$note==='')throw new DomainException('Nhập nguyên nhân cho mặt hàng chênh lệch.');
                    if((int)$line['quan_ly_serial_snapshot']){
                        $old=array_map(fn($r)=>kk_key($r['so_serial']),$snap['serial']);$new=array_map('kk_key',$actual);sort($old);sort($new);
                        if($old!==$new&&$note==='')throw new DomainException('Nhập nguyên nhân chênh lệch serial.');
                    }
                }
                kk_exec($pdo,'UPDATE chi_tiet_kiem_ke SET so_luong_thuc_te=?,so_luong_chenh_lech=?,ghi_chu=?,serial_thuc_te=? WHERE ma_chi_tiet_kiem_ke=?',[$count,$diff,$note,json_encode($actual,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$lid]);
            }
            kk_exec($pdo,'UPDATE phieu_kiem_ke SET trang_thai=? WHERE ma_phieu_kiem_ke=?',[$action==='submit'?'COMPLETED':'COUNTING',$id]);$pdo->commit();kk_go('success',$action==='submit'?'Đã gửi duyệt. Tồn kho chưa thay đổi.':'Đã lưu kết quả kiểm đếm.',$id);
        }
        // Phê duyệt: kiểm tra lại snapshot, điều chỉnh tồn và serial trong một transaction.
        $adjustId=0;$adjustCode=kk_code('DC');$seenSerials=[];
        foreach($lines as $line){
            $pid=(int)$line['ma_san_pham'];$snap=kk_snapshot($pdo,$pid);
            if(!$line['snapshot_hash']||$snap['hash']!==$line['snapshot_hash'])throw new DomainException('Tồn kho hoặc serial đã thay đổi sau khi chốt số liệu. Từ chối phiếu và kiểm kê lại.');
            if($line['so_luong_thuc_te']===null)throw new DomainException('Thiếu kết quả kiểm đếm.');
            $count=kk_int($line['so_luong_thuc_te'],0,1000000);$actual=json_decode($line['serial_thuc_te']??'[]',true,512,JSON_THROW_ON_ERROR);
            if(!is_array($actual))throw new DomainException('Danh sách serial không hợp lệ.');
            kk_validate_count($snap,$count,$actual);$diff=$count-$snap['qty'];
            $old=[];foreach($snap['serial'] as $s)$old[kk_key($s['so_serial'])]=$s;
            $new=[];foreach($actual as $code){$key=kk_key($code);if(isset($seenSerials[$key]))throw new DomainException('Serial trùng trong phiếu kiểm kê.');$seenSerials[$key]=true;$new[$key]=$code;}
            $missing=array_diff_key($old,$new);$found=array_diff_key($new,$old);
            if(!$diff&&!$missing&&!$found)continue;
            if(!$adjustId){kk_exec($pdo,"INSERT INTO phieu_dieu_chinh_kho (ma_so_phieu,ma_nguoi_dung,ly_do_dieu_chinh,trang_thai,ma_nguoi_xac_nhan,ngay_xac_nhan,ma_phieu_kiem_ke) VALUES (?,?,?,'CONFIRMED',?,NOW(),?)",[$adjustCode,(int)$receipt['ma_nguoi_dung'],'Điều chỉnh theo kiểm kê '.$receipt['ma_so_phieu'],$uid,$id]);$adjustId=(int)$pdo->lastInsertId();}
            $note='Kiểm kê '.$receipt['ma_so_phieu'].': '.($line['ghi_chu']??'');
            foreach($missing as $s){
                if($s['trang_thai']!=='IN_STOCK'||$s['ma_don_hang']!==null)throw new DomainException('Không được điều chỉnh serial đã giữ.');
                if(kk_exec($pdo,"UPDATE serial_san_pham SET trang_thai='MISSING' WHERE ma_serial=? AND trang_thai='IN_STOCK' AND ma_don_hang IS NULL",[$s['ma_serial']])!==1)throw new DomainException('Serial đã thay đổi.');
                kk_exec($pdo,"INSERT INTO lich_su_serial (ma_serial,ma_nguoi_dung,trang_thai_cu,trang_thai_moi,ly_do_thay_doi) VALUES (?,?,'IN_STOCK','MISSING',?)",[$s['ma_serial'],$uid,$note]);
            }
            foreach($found as $code){
                $existing=kk_rows($pdo,'SELECT * FROM serial_san_pham WHERE so_serial=? FOR UPDATE',[$code])[0]??null;
                if($existing){
                    if((int)$existing['ma_san_pham']!==$pid||$existing['trang_thai']!=='MISSING'||$existing['ma_don_hang']!==null)throw new DomainException('Serial đã tồn tại ở trạng thái/sản phẩm khác: '.$code);
                    $sid=(int)$existing['ma_serial'];$prev='MISSING';kk_exec($pdo,"UPDATE serial_san_pham SET trang_thai='IN_STOCK' WHERE ma_serial=?",[$sid]);
                }else{kk_exec($pdo,"INSERT INTO serial_san_pham (ma_san_pham,so_serial,trang_thai) VALUES (?,?,'IN_STOCK')",[$pid,$code]);$sid=(int)$pdo->lastInsertId();$prev=null;}
                kk_exec($pdo,"INSERT INTO lich_su_serial (ma_serial,ma_nguoi_dung,trang_thai_cu,trang_thai_moi,ly_do_thay_doi) VALUES (?,?,?,'IN_STOCK',?)",[$sid,$uid,$prev,$note]);
            }
            if($diff){
                if($snap['exists'])kk_exec($pdo,'UPDATE ton_kho SET so_luong=?,ngay_cap_nhat=NOW() WHERE ma_san_pham=?',[$count,$pid]);
                else kk_exec($pdo,'INSERT INTO ton_kho (ma_san_pham,so_luong,so_luong_giu) VALUES (?,?,0)',[$pid,$count]);
                $direction=$diff>0?'TANG':'GIAM';
                kk_exec($pdo,'INSERT INTO chi_tiet_dieu_chinh_kho (ma_phieu_dieu_chinh,ma_san_pham,huong_dieu_chinh,so_luong,ghi_chu) VALUES (?,?,?,?,?)',[$adjustId,$pid,$direction,abs($diff),$note]);
                kk_exec($pdo,"INSERT INTO lich_su_kho (ma_san_pham,ma_nguoi_dung,loai_bien_dong,huong_bien_dong,so_luong,loai_chung_tu,ma_chung_tu,ghi_chu) VALUES (?,?,'ADJUSTMENT',?,?,'DIEU_CHINH',?,?)",[$pid,$uid,$direction,abs($diff),$adjustId,$note]);
            } elseif($missing||$found){ // Serial thay đổi nhưng tổng tồn không đổi: ghi chú ở chứng từ, không tạo biến động số lượng giả.
                kk_exec($pdo,"UPDATE phieu_dieu_chinh_kho SET ghi_chu=CONCAT(COALESCE(ghi_chu,''),?) WHERE ma_phieu_dieu_chinh=?",["\nSản phẩm #$pid: thay đổi serial, không đổi số lượng. ".$note,$adjustId]);
            }
        }
        kk_exec($pdo,"UPDATE phieu_kiem_ke SET trang_thai='CONFIRMED',ma_nguoi_xac_nhan=?,ngay_xac_nhan=NOW() WHERE ma_phieu_kiem_ke=?",[$uid,$id]);
        $pdo->commit();kk_go('success',$adjustId?'Đã duyệt và lập phiếu điều chỉnh '.$adjustCode:'Đã duyệt, không có chênh lệch cần điều chỉnh.',$id);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();if(!($e instanceof DomainException))error_log('[stocktake] '.$e->getMessage());kk_go('danger',$e instanceof DomainException?$e->getMessage():'Không thể xử lý phiếu. Dữ liệu chưa được cập nhật; kiểm tra nhật ký PHP.',$id);}
}
$id=filter_var($_GET['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
$create=!$id&&isset($_GET['create'])&&$canCreate;$flash=$_SESSION['kk_flash']??null;unset($_SESSION['kk_flash']);
$receipt=null;$lines=[];$adjust=null;$rows=[];$products=[];$categories=[];
if($id){
    $receipt=kk_rows($pdo,'SELECT k.*,u.ho_ten AS nguoi_lap,a.ho_ten AS nguoi_duyet FROM phieu_kiem_ke k JOIN nguoi_dung u ON u.ma_nguoi_dung=k.ma_nguoi_dung LEFT JOIN nguoi_dung a ON a.ma_nguoi_dung=k.ma_nguoi_xac_nhan WHERE k.ma_phieu_kiem_ke=?',[$id])[0]??null;
    if($receipt){$lines=kk_rows($pdo,'SELECT c.*,s.ma_sku,s.ten_san_pham FROM chi_tiet_kiem_ke c JOIN san_pham s ON s.ma_san_pham=c.ma_san_pham WHERE c.ma_phieu_kiem_ke=? ORDER BY c.ma_san_pham',[$id]);$adjust=kk_rows($pdo,'SELECT * FROM phieu_dieu_chinh_kho WHERE ma_phieu_kiem_ke=?',[$id])[0]??null;}
}elseif($create){$products=kk_rows($pdo,'SELECT ma_san_pham,ma_sku,ten_san_pham FROM san_pham ORDER BY ten_san_pham');$categories=kk_rows($pdo,'SELECT ma_danh_muc,ten_danh_muc FROM danh_muc ORDER BY ten_danh_muc');}
else{$page=max(1,min(100000,(int)($_GET['page']??1)));$pages=max(1,(int)ceil((int)$pdo->query('SELECT COUNT(*) FROM phieu_kiem_ke')->fetchColumn()/20));$page=min($page,$pages);$offset=($page-1)*20;$rows=kk_rows($pdo,'SELECT k.*,u.ho_ten AS nguoi_lap FROM phieu_kiem_ke k JOIN nguoi_dung u ON u.ma_nguoi_dung=k.ma_nguoi_dung ORDER BY k.ma_phieu_kiem_ke DESC LIMIT 20 OFFSET '.$offset);}
$pageTitle='Kiểm kê kho';require __DIR__.'/includes/header.php';require __DIR__.'/includes/navbar.php';
?>
<div class="admin-layout"><?php require __DIR__.'/includes/sidebar.php';?><main class="main-content"><?php require __DIR__.'/modules/inventory/stocktakes/index.php';?></main></div>
<?php require __DIR__.'/includes/footer.php';?>
