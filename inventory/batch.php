<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
require_role(['admin','pharmacist']);
$pdo=db();
$id=(int)($_GET['id']??0);
$st=$pdo->prepare("SELECT b.*,m.brand_name,m.generic_name,m.strength,m.dosage_form,c.name category_name FROM medicine_batches b JOIN medicines m ON m.id=b.medicine_id LEFT JOIN categories c ON c.id=m.category_id WHERE b.id=?");
$st->execute([$id]);$batch=$st->fetch();
if(!$batch){http_response_code(404);exit('Batch not found');}
$supplier=$pdo->prepare("SELECT s.* FROM purchase_items pi JOIN purchases p ON p.id=pi.purchase_id JOIN suppliers s ON s.id=p.supplier_id WHERE pi.medicine_id=? AND pi.batch_number=? ORDER BY p.purchase_date DESC LIMIT 1");
$supplier->execute([(int)$batch['medicine_id'],$batch['batch_number']]);$supplier=$supplier->fetch();
$expired=$batch['expiry_date']<=date('Y-m-d');
$status=$expired?'Expired — unavailable for sale':($batch['expiry_date']<=date('Y-m-d',strtotime('+30 days'))?'Expires within 30 days':($batch['expiry_date']<=date('Y-m-d',strtotime('+60 days'))?'Expires within 60 days':'Active'));
if(isset($_GET['partial'])&&$_GET['partial']==='1'){
 echo '<strong>'.e($batch['brand_name']).'</strong>';
 echo '<span>Generic: '.e($batch['generic_name']?:'Not Provided').' | Strength: '.e($batch['strength']?:'Not Provided').' | Dosage: '.e($batch['dosage_form']?:'Not Provided').'</span>';
 echo '<span>Batch: '.e($batch['batch_number']).' | Expiry: '.e($batch['expiry_date']).' | Remaining: '.e((string)$batch['quantity']).'</span>';
 echo '<span>Status: '.e($status).'</span>';
 exit;
}
require_once __DIR__.'/../includes/layout.php';render_header('Batch '.$batch['batch_number']);
?><div class="page-heading"><div><p class="eyebrow">Inventory batch</p><h1><?=e($batch['brand_name'])?> — <?=e($batch['batch_number'])?></h1></div><a class="btn btn-outline-primary" href="/Semester%20Project/inventory/index.php">Back to Inventory</a></div><div class="panel"><div class="row g-4"><div class="col-md-7"><h5>Batch Details</h5><dl class="row mb-0"><dt class="col-sm-4">Medicine</dt><dd class="col-sm-8"><?=e($batch['brand_name'])?></dd><dt class="col-sm-4">Generic name</dt><dd class="col-sm-8"><?=e($batch['generic_name']?:'Not Provided')?></dd><dt class="col-sm-4">Strength</dt><dd class="col-sm-8"><?=e($batch['strength']?:'Not Provided')?></dd><dt class="col-sm-4">Dosage form</dt><dd class="col-sm-8"><?=e($batch['dosage_form']?:'Not Provided')?></dd><dt class="col-sm-4">Category</dt><dd class="col-sm-8"><?=e($batch['category_name']?:'Not Provided')?></dd><dt class="col-sm-4">Batch number</dt><dd class="col-sm-8"><?=e($batch['batch_number'])?></dd><dt class="col-sm-4">Expiry date</dt><dd class="col-sm-8"><?=e($batch['expiry_date'])?></dd><dt class="col-sm-4">Remaining quantity</dt><dd class="col-sm-8"><?=number_format((int)$batch['quantity'])?></dd><dt class="col-sm-4">Status</dt><dd class="col-sm-8"><span class="status <?=$expired?'cancelled':'pending'?>"><?=e($status)?></span></dd></dl></div><div class="col-md-5"><h5>Supplier / Cost</h5><dl class="row mb-0"><dt class="col-sm-5">Supplier</dt><dd class="col-sm-7"><?=e($supplier['name']??'Not Provided')?></dd><dt class="col-sm-5">Phone</dt><dd class="col-sm-7"><?=e($supplier['phone']??'Not Provided')?></dd><dt class="col-sm-5">Purchase cost</dt><dd class="col-sm-7"><?=money($batch['purchase_price'])?></dd><dt class="col-sm-5">Selling price</dt><dd class="col-sm-7"><?=money($batch['selling_price'])?></dd></dl><?php if($expired):?><a class="btn notification-replace-btn mt-3" href="/Semester%20Project/notifications/index.php?replace_expired=<?=$batch['id']?>"><i class="fa-solid fa-rotate me-1"></i>Replace Expired Batch</a><?php endif?></div></div></div><?php render_footer();?>
