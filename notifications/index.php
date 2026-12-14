<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
require_role(['admin','pharmacist']);
$pdo=db();
$defaultPurchaseDate=date('Y-m-d');
$defaultReplacementExpiry=expired_batch_replacement_expiry($defaultPurchaseDate);
$replacementBatchNumber='RB-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }
    $action=$_POST['action']??'mark_all';
    if($action==='replace_expired'||$action==='replace_stock'){
      $supplierId=(int)($_POST['supplier_id']??0);
      $batchNumber=trim((string)($_POST['batch_number']??''));
      $expiry=trim((string)($_POST['expiry_date']??''));
      $purchaseDate=trim((string)($_POST['purchase_date']??date('Y-m-d')));
      $quantity=(int)($_POST['quantity']??0);
      $purchasePrice=(float)($_POST['purchase_price']??-1);
      $sellingPrice=(float)($_POST['selling_price']??-1);
      $notes=trim((string)($_POST['notes']??''));
      if($action==='replace_expired'){
       if(!preg_match('/^RB-\d{8}-[A-F0-9]{8}$/',$batchNumber)){
        flash('error','The generated batch number is invalid. Please reopen the replacement form.');
        redirect('/Semester%20Project/notifications/index.php');
       }
       $expiry=expired_batch_replacement_expiry($purchaseDate)??'';
      }
      if(!$supplierId||$batchNumber===''||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$expiry)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$purchaseDate)||$quantity<1||$purchasePrice<0||$sellingPrice<0){
       flash('error','Enter valid supplier, batch, dates, quantity and prices.');
       redirect('/Semester%20Project/notifications/index.php');
      }
      if(strtotime($expiry)<=strtotime(date('Y-m-d'))) {
       flash('error','New expiry date must be in the future.');
       redirect('/Semester%20Project/notifications/index.php');
      }
      $notificationId=(int)($_POST['notification_id']??0);
      $notification=$pdo->prepare('SELECT id,type,reference_id FROM notifications WHERE id=?');
      $notification->execute([$notificationId]);$notification=$notification->fetch();
      if(!$notification) {
       flash('error','Notification not found.');
       redirect('/Semester%20Project/notifications/index.php');
      }
      if($action==='replace_expired' && $notification['type']!=='expired') {
       flash('error','This notification is not for an expired batch.');
       redirect('/Semester%20Project/notifications/index.php');
      }
      if($action==='replace_stock' && $notification['type']!=='low_stock') {
       flash('error','This notification is not for low stock.');
       redirect('/Semester%20Project/notifications/index.php');
      }
      $oldBatchId=0;
      if($action==='replace_expired'){
       $old=$pdo->prepare('SELECT b.*,m.brand_name FROM medicine_batches b JOIN medicines m ON m.id=b.medicine_id WHERE b.id=?');
       $old->execute([(int)$notification['reference_id']]);$old=$old->fetch();
       if(!$old||$old['expiry_date']>date('Y-m-d')||(int)$old['quantity']<1) {
        flash('error','Expired batch record was not found.');
        redirect('/Semester%20Project/notifications/index.php');
       }
       $oldBatchId=(int)$old['id'];
       $medicineId=(int)$old['medicine_id'];
      }else{
       $medicineId=(int)$notification['reference_id'];
       $medicineCheck=$pdo->prepare('SELECT id FROM medicines WHERE id=? AND is_active=1');
       $medicineCheck->execute([$medicineId]);if(!$medicineCheck->fetch()){
        flash('error','Medicine not found.');
        redirect('/Semester%20Project/notifications/index.php');
       }
      }
      $supplier=$pdo->prepare('SELECT id FROM suppliers WHERE id=? AND is_active=1');
      $supplier->execute([$supplierId]);if(!$supplier->fetch()){
       flash('error','Supplier not found.');
       redirect('/Semester%20Project/notifications/index.php');
      }
      $duplicate=$pdo->prepare('SELECT id FROM medicine_batches WHERE medicine_id=? AND batch_number=?');
      $duplicate->execute([$medicineId,$batchNumber]);if($duplicate->fetch()){
       flash('error','This batch number already exists for the medicine.');
       redirect('/Semester%20Project/notifications/index.php');
      }
      $pdo->beginTransaction();
      try{
       $replacement=receive_medicine_stock_batch($pdo,$medicineId,$supplierId,$batchNumber,$purchaseDate,$expiry,$quantity,$purchasePrice,$sellingPrice,$notes,(int)$_SESSION['user_id'],'notification');
       $batchId=$replacement['batch_id'];
       $expiredQuantity=0;
       if($action==='replace_expired'){
        $oldLock=$pdo->prepare('SELECT medicine_id,expiry_date,quantity FROM medicine_batches WHERE id=? FOR UPDATE');
        $oldLock->execute([$oldBatchId]);$lockedOld=$oldLock->fetch();
        if(!$lockedOld||(int)$lockedOld['medicine_id']!==$medicineId||$lockedOld['expiry_date']>date('Y-m-d')||(int)$lockedOld['quantity']<1)throw new RuntimeException('Expired batch no longer has stock to replace');
        $expiredQuantity=(int)$lockedOld['quantity'];
       }
       if($expiredQuantity>0){
        $dispose=$pdo->prepare('UPDATE medicine_batches SET quantity=0 WHERE id=? AND quantity=?');
        $dispose->execute([$oldBatchId,$expiredQuantity]);
        if($dispose->rowCount()!==1)throw new RuntimeException('Expired stock changed while receiving its replacement');
        $disposeMovement=$pdo->prepare("INSERT INTO stock_movements(batch_id,movement_type,quantity,reference_type,reference_id,note,created_by) VALUES(?,'expired',?,'batch_replacement',?,'Expired stock removed when replacement batch was received',?)");
        $disposeMovement->execute([$oldBatchId,-$expiredQuantity,$batchId,$_SESSION['user_id']]);
        audit($pdo,'expired_stock_disposed','Removed '.$expiredQuantity.' units from expired batch during replacement',$oldBatchId);
       }
       $availableStock=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM medicine_batches WHERE medicine_id=? AND expiry_date>CURDATE()');
       $availableStock->execute([$medicineId]);
       clear_resolved_low_stock_alert($pdo,$medicineId,(int)$availableStock->fetchColumn(),$replacement['reorder_level']);
       $pdo->commit();
       flash('success',$action==='replace_expired'?'Fresh batch '.$batchNumber.' received; expired stock was removed from active inventory.':'Fresh stock received successfully as batch '.$batchNumber.'.');
      }catch(Throwable $e){
       $pdo->rollBack();
       flash('error','Could not receive fresh stock: '.$e->getMessage());
      }
      redirect('/Semester%20Project/notifications/index.php');
    }
    $pdo->exec('UPDATE notifications SET is_read=1');
    audit($pdo, 'notifications_read', 'Marked all notifications as read');
    flash('success', 'All notifications marked as read.');
    redirect('/Semester%20Project/notifications/index.php');
}
$pdo->exec("DELETE FROM notifications WHERE created_at < DATE_SUB(CURDATE(),INTERVAL 90 DAY)");
$pdo->exec("DELETE n FROM notifications n WHERE n.type='low_stock' AND NOT EXISTS (SELECT 1 FROM medicines m WHERE m.id=n.reference_id AND m.is_active=1 AND (SELECT COALESCE(SUM(b.quantity),0) FROM medicine_batches b WHERE b.medicine_id=m.id AND b.expiry_date>CURDATE())<m.reorder_level)");
$pdo->exec("DELETE n FROM notifications n WHERE n.type='expired' AND NOT EXISTS (SELECT 1 FROM medicine_batches b WHERE b.id=n.reference_id AND b.expiry_date<=CURDATE() AND b.quantity>0)");
$pdo->exec("DELETE n FROM notifications n WHERE n.type IN ('expiry_30','expiry_60') AND NOT EXISTS (SELECT 1 FROM medicine_batches b WHERE b.id=n.reference_id AND b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 60 DAY))");
$pdo->exec("DELETE n FROM notifications n WHERE n.type='pending_purchase' AND NOT EXISTS (SELECT 1 FROM purchases p WHERE p.id=n.reference_id AND p.status='pending')");
$pdo->exec("INSERT INTO notifications(type,title,message,link,reference_id) SELECT 'low_stock','Low-stock medicine',CONCAT(m.brand_name,' stock is below reorder level'),'/Semester%20Project/inventory/index.php',m.id FROM medicines m WHERE m.is_active=1 AND (SELECT COALESCE(SUM(quantity),0) FROM medicine_batches b WHERE b.medicine_id=m.id AND b.expiry_date>CURDATE())<m.reorder_level AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.type='low_stock' AND n.reference_id=m.id)");
$pdo->exec("INSERT INTO notifications(type,title,message,link,reference_id) SELECT 'expired','Expired batch',CONCAT(m.brand_name,' batch ',b.batch_number,' has expired'),CONCAT('/Semester%20Project/inventory/batch.php?id=',b.id),b.id FROM medicine_batches b JOIN medicines m ON m.id=b.medicine_id WHERE b.expiry_date<=CURDATE() AND b.quantity>0 AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.type='expired' AND n.reference_id=b.id)");
$pdo->exec("UPDATE notifications n JOIN medicine_batches b ON b.id=n.reference_id JOIN medicines m ON m.id=b.medicine_id SET n.title='Expired batch',n.message=CONCAT(m.brand_name,' batch ',b.batch_number,' has expired'),n.link=CONCAT('/Semester%20Project/inventory/batch.php?id=',b.id) WHERE n.type='expired'");
$pdo->exec("INSERT INTO notifications(type,title,message,link,reference_id) SELECT CASE WHEN b.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY) THEN 'expiry_30' ELSE 'expiry_60' END,'Medicine expiring soon',CONCAT(m.brand_name,' batch ',b.batch_number,' expires ',b.expiry_date),CONCAT('/Semester%20Project/inventory/batch.php?id=',b.id),b.id FROM medicine_batches b JOIN medicines m ON m.id=b.medicine_id WHERE b.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 60 DAY) AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.type=CASE WHEN b.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY) THEN 'expiry_30' ELSE 'expiry_60' END AND n.reference_id=b.id)");
$pdo->exec("UPDATE notifications n JOIN medicine_batches b ON b.id=n.reference_id SET n.link=CONCAT('/Semester%20Project/inventory/batch.php?id=',b.id) WHERE n.type IN ('expiry_30','expiry_60')");
$pdo->exec("INSERT INTO notifications(type,title,message,link,reference_id) SELECT 'pending_purchase','Purchase awaiting receipt',CONCAT('Purchase ',p.purchase_number,' is pending'),'/Semester%20Project/purchases/index.php',p.id FROM purchases p WHERE p.status='pending' AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.type='pending_purchase' AND n.reference_id=p.id)");
$notifications=$pdo->query('SELECT * FROM notifications ORDER BY is_read ASC,created_at DESC LIMIT 100')->fetchAll();
$suppliers=$pdo->query('SELECT id,name FROM suppliers WHERE is_active=1 ORDER BY name')->fetchAll();
require_once __DIR__.'/../includes/layout.php';render_header('Notifications');
?><div class="page-heading"><div><p class="eyebrow">Alerts</p><h1>Notifications</h1></div><form method="post"><?=csrf_field()?><button class="btn btn-outline-primary">Mark all read</button></form></div><?php if($m=flash('success')):?><div class="alert alert-success"><?=e($m)?></div><?php endif?><div class="panel"><?php foreach($notifications as$n):
$icon=$n['type']==='expired'?'fa-circle-xmark text-danger':($n['type']==='low_stock'?'fa-triangle-exclamation text-warning':'fa-clock text-primary');
?><div class="alert-row notification-alert-row"><a class="notification-main-link text-decoration-none text-dark" href="<?=e($n['link'])?>"><span><i class="fa-solid <?=$icon?> me-2"></i><strong><?=e($n['title'])?></strong><small class="d-block text-muted"><?=e($n['message'])?></small></span></a><div class="notification-alert-actions"><span class="status <?=$n['is_read']?'completed':'pending'?>"><?=$n['is_read']?'Read':'New'?></span><?php if($n['type']==='expired'):?><button type="button" class="btn btn-sm notification-replace-btn" data-bs-toggle="modal" data-bs-target="#replaceExpiredModal" data-notification-id="<?=$n['id']?>" data-batch-id="<?=$n['reference_id']?>"><i class="fa-solid fa-rotate me-1"></i>Replace Expired Batch</button><?php elseif($n['type']==='low_stock'):?><button type="button" class="btn btn-sm notification-replace-btn" data-bs-toggle="modal" data-bs-target="#replaceStockModal" data-notification-id="<?=$n['id']?>" data-medicine-id="<?=$n['reference_id']?>"><i class="fa-solid fa-rotate me-1"></i>Replace Stock</button><?php endif?><a class="notification-arrow" href="<?=e($n['link'])?>" title="Open related record" aria-label="Open related record"><i class="fa-solid fa-arrow-right"></i></a></div></div><?php endforeach;if(!$notifications):?><p class="text-muted mb-0">No alerts at this time.</p><?php endif?></div>

<div class="modal fade" id="replaceExpiredModal" tabindex="-1">
 <div class="modal-dialog modal-lg">
  <form class="modal-content" method="post">
   <?=csrf_field()?>
   <input type="hidden" name="action" value="replace_expired">
   <input type="hidden" name="notification_id" id="expiredNotificationId">
   <div class="modal-header"><h5>Replace Expired Batch</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
   <div class="modal-body">
    <div id="expiredBatchSummary" class="notification-renew-context mb-3"></div>
    <div class="alert alert-warning py-2">Receiving fresh stock removes the expired quantity from active inventory. The old batch remains in history.</div>
    <div class="row g-3">
     <div class="col-md-6"><label class="form-label">Supplier</label><select class="form-select" name="supplier_id" required><option value="">Select supplier</option><?php foreach($suppliers as$s):?><option value="<?=$s['id']?>"><?=e($s['name'])?></option><?php endforeach?></select></div>
     <div class="col-md-6"><label class="form-label" for="expiredPurchaseDate">Purchase date</label><input type="date" class="form-control" id="expiredPurchaseDate" name="purchase_date" value="<?=e($defaultPurchaseDate)?>" required></div>
     <div class="col-md-4"><label class="form-label" for="expiredBatchNumber">New batch number (auto-generated)</label><input type="text" class="form-control" id="expiredBatchNumber" name="batch_number" value="<?=e($replacementBatchNumber)?>" readonly required></div>
     <div class="col-md-4"><label class="form-label" for="expiredExpiryDate">New expiry date (auto-generated)</label><input type="date" class="form-control" id="expiredExpiryDate" name="expiry_date" value="<?=e($defaultReplacementExpiry??'')?>" readonly required><small class="form-text">2 months and 15 days after purchase date</small></div>
     <div class="col-md-4"><label class="form-label">Quantity received</label><input type="number" min="1" class="form-control" name="quantity" required></div>
     <div class="col-md-6"><label class="form-label">Purchase cost per unit</label><input type="number" min="0" step=".01" class="form-control" name="purchase_price" required></div>
     <div class="col-md-6"><label class="form-label">Selling price per unit</label><input type="number" min="0" step=".01" class="form-control" name="selling_price" required></div>
     <div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"></textarea></div>
    </div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Receive Fresh Stock</button></div>
  </form>
 </div>
</div>

<div class="modal fade" id="replaceStockModal" tabindex="-1"><div class="modal-dialog modal-lg"><form class="modal-content" method="post"><?=csrf_field()?><input type="hidden" name="action" value="replace_stock"><input type="hidden" name="notification_id" id="stockNotificationId"><div class="modal-header"><h5>Replace Stock</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="row g-3"><div class="col-md-6"><label class="form-label">Supplier</label><select class="form-select" name="supplier_id" required><option value="">Select supplier</option><?php foreach($suppliers as$s):?><option value="<?=$s['id']?>"><?=e($s['name'])?></option><?php endforeach?></select></div><div class="col-md-6"><label class="form-label">Purchase date</label><input type="date" class="form-control" name="purchase_date" value="<?=date('Y-m-d')?>" required></div><div class="col-md-4"><label class="form-label">New batch number</label><input class="form-control" name="batch_number" required></div><div class="col-md-4"><label class="form-label">Expiry date</label><input type="date" class="form-control" name="expiry_date" required></div><div class="col-md-4"><label class="form-label">Quantity received</label><input type="number" min="1" class="form-control" name="quantity" required></div><div class="col-md-6"><label class="form-label">Purchase cost per unit</label><input type="number" min="0" step=".01" class="form-control" name="purchase_price" required></div><div class="col-md-6"><label class="form-label">Selling price per unit</label><input type="number" min="0" step=".01" class="form-control" name="selling_price" required></div><div class="col-12"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"></textarea></div></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Receive Stock</button></div></form></div></div>
<script>
const expiredPurchaseDate=document.getElementById('expiredPurchaseDate');
const expiredExpiryDate=document.getElementById('expiredExpiryDate');
expiredPurchaseDate?.addEventListener('change',()=>{
 const match=/^(\d{4})-(\d{2})-(\d{2})$/.exec(expiredPurchaseDate.value);
 if(!match){expiredExpiryDate.value='';return;}
 const year=Number(match[1]),month=Number(match[2])-1,day=Number(match[3]);
 const targetMonthIndex=year*12+month+2;
 const targetYear=Math.floor(targetMonthIndex/12),targetMonth=targetMonthIndex%12;
 const targetDay=Math.min(day,new Date(Date.UTC(targetYear,targetMonth+1,0)).getUTCDate());
 expiredExpiryDate.value=new Date(Date.UTC(targetYear,targetMonth,targetDay+15)).toISOString().slice(0,10);
});
document.querySelectorAll('[data-bs-target="#replaceExpiredModal"]').forEach(button=>button.addEventListener('click',()=>{
 document.getElementById('expiredNotificationId').value=button.dataset.notificationId;
 fetch('/Semester%20Project/inventory/batch.php?id='+encodeURIComponent(button.dataset.batchId)+'&partial=1',{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>r.text()).then(html=>{
  const box=document.getElementById('expiredBatchSummary');box.innerHTML=html.includes('Generic:')?html:'';if(!box.innerHTML)box.textContent='Expired batch details are available in Inventory.';
 }).catch(()=>{document.getElementById('expiredBatchSummary').textContent='Expired batch details are available in Inventory.'});
}));
document.querySelectorAll('[data-bs-target="#replaceStockModal"]').forEach(button=>button.addEventListener('click',()=>{
 document.getElementById('stockNotificationId').value=button.dataset.notificationId;
}));
<?php if((int)($_GET['replace_expired']??0)>0):?>document.addEventListener('DOMContentLoaded',()=>{const b=document.querySelector('[data-bs-target="#replaceExpiredModal"][data-batch-id="<?=e((string)(int)($_GET['replace_expired']))?>"]');if(b)b.click();});<?php endif;?>
</script>
<?php render_footer();?>
