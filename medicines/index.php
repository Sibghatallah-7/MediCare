<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php'; require_role(['admin','pharmacist']);
$pdo=db();
$generateMedicineCode=static function(PDO $pdo): string {
 $check=$pdo->prepare('SELECT 1 FROM medicines WHERE medicine_code=?');
 do{
  $code='MED-'.strtoupper(bin2hex(random_bytes(6)));
  $check->execute([$code]);
 }while($check->fetchColumn());
 return $code;
};
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!verify_csrf()){http_response_code(403);exit('Invalid CSRF token');}
 $action=$_POST['action']??'';
 if($action==='save'){
  $id=(int)($_POST['id']??0);
   $code=trim((string)($_POST['medicine_code']??''));$brand=trim((string)($_POST['brand_name']??''));$generic=trim((string)($_POST['generic_name']??''));$category=(int)($_POST['category_id']??0);$manufacturer=(int)($_POST['manufacturer_id']??0) ?: null;$strength=trim((string)($_POST['strength']??''));$form=trim((string)($_POST['dosage_form']??''));$unit=trim((string)($_POST['unit']??''));$reorder=(int)($_POST['reorder_level']??10);$description=trim((string)($_POST['description']??''));
  if($brand==='')$brand=$generic;
  if($id<1&&$code==='')$code=$generateMedicineCode($pdo);
  $stockQuantity=null;
  if(isset($_POST['stock_quantity'])){
   $stockInput=trim((string)$_POST['stock_quantity']);
   if($id<1||$stockInput===''||!ctype_digit($stockInput)||(int)$stockInput>2147483647){flash('error','Enter a valid stock quantity for an existing medicine.');redirect('/Semester%20Project/medicines/index.php');}
   $stockQuantity=(int)$stockInput;
  }
  if($code===''||$generic===''||$category<1){flash('error','Enter the generic name and choose a category. The medicine code is generated automatically.');redirect('/Semester%20Project/medicines/index.php');}
   if($reorder<0){flash('error','Reorder level cannot be negative.');redirect('/Semester%20Project/medicines/index.php');}
   try {
  if($id){
   $pdo->beginTransaction();
   $medicineLock=$pdo->prepare('SELECT id FROM medicines WHERE id=? FOR UPDATE');$medicineLock->execute([$id]);
   if(!$medicineLock->fetch())throw new RuntimeException('Medicine was not found.');
   $stmt=$pdo->prepare('UPDATE medicines SET medicine_code=?,brand_name=?,generic_name=?,category_id=?,manufacturer_id=?,strength=?,dosage_form=?,unit=?,reorder_level=?,description=? WHERE id=?');$stmt->execute([$code,$brand,$generic,$category,$manufacturer,$strength,$form,$unit,$reorder,$description,$id]);
   $stockAdjustment=set_medicine_available_stock($pdo,$id,$stockQuantity,(int)$_SESSION['user_id']);
   clear_resolved_low_stock_alert($pdo,$id,$stockAdjustment['after'],$reorder);
   if($stockAdjustment['adjustment']!==0)audit($pdo,'stock_adjustment','Adjusted available stock from '.$stockAdjustment['before'].' to '.$stockAdjustment['after'],$id);
   audit($pdo,'medicine_update','Updated medicine '.$brand,$id);
   $pdo->commit();
  }
  else{$stmt=$pdo->prepare('INSERT INTO medicines(medicine_code,brand_name,generic_name,category_id,manufacturer_id,strength,dosage_form,unit,reorder_level,description) VALUES(?,?,?,?,?,?,?,?,?,?)');$stmt->execute([$code,$brand,$generic,$category,$manufacturer,$strength,$form,$unit,$reorder,$description]);$id=(int)$pdo->lastInsertId();audit($pdo,'medicine_create','Created medicine '.$brand,$id);}
  flash('success','Medicine saved successfully.');
   } catch (RuntimeException|InvalidArgumentException $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    flash('error',$e->getMessage());
   } catch (PDOException $e) {
    if($pdo->inTransaction())$pdo->rollBack();
    flash('error','Could not save medicine. Check that the code is unique and the category/manufacturer are valid.');
   }
 }elseif($action==='replace_stock'){
  $medicineId=(int)($_POST['medicine_id']??0);
  $supplierId=(int)($_POST['supplier_id']??0);
  $batchNumber=trim((string)($_POST['batch_number']??''));
  $purchaseDate=trim((string)($_POST['purchase_date']??''));
  $expiryDate=trim((string)($_POST['expiry_date']??''));
  $quantityRaw=(string)($_POST['quantity']??'');
  $purchasePriceRaw=(string)($_POST['purchase_price']??'');
  $sellingPriceRaw=(string)($_POST['selling_price']??'');
  if(!ctype_digit($quantityRaw)||!is_numeric($purchasePriceRaw)||!is_numeric($sellingPriceRaw)){
   flash('error','Enter a valid quantity and unit prices.');
   redirect('/Semester%20Project/medicines/index.php');
  }
  $quantity=(int)$quantityRaw;
  $purchasePrice=(float)$purchasePriceRaw;
  $sellingPrice=(float)$sellingPriceRaw;
  $notes=trim((string)($_POST['notes']??''));
  try{
   $pdo->beginTransaction();
   $replacement=receive_medicine_stock_batch($pdo,$medicineId,$supplierId,$batchNumber,$purchaseDate,$expiryDate,$quantity,$purchasePrice,$sellingPrice,$notes,(int)$_SESSION['user_id'],'medicine_page');
   $availableStock=$pdo->prepare('SELECT COALESCE(SUM(quantity),0) FROM medicine_batches WHERE medicine_id=? AND expiry_date>CURDATE()');
   $availableStock->execute([$medicineId]);
   clear_resolved_low_stock_alert($pdo,$medicineId,(int)$availableStock->fetchColumn(),$replacement['reorder_level']);
   $pdo->commit();
   flash('success','Received '.$quantity.' units of '.$replacement['medicine_name'].' as batch '.$batchNumber.'.');
  }catch(RuntimeException|InvalidArgumentException $e){
   if($pdo->inTransaction())$pdo->rollBack();
   flash('error',$e->getMessage());
  }catch(PDOException $e){
   if($pdo->inTransaction())$pdo->rollBack();
   flash('error','Could not receive stock. Check the batch details and try again.');
  }
 }elseif($action==='toggle'){
  $id=(int)$_POST['id'];$stmt=$pdo->prepare('UPDATE medicines SET is_active=1-is_active WHERE id=?');$stmt->execute([$id]);audit($pdo,'medicine_status','Changed medicine status',$id);flash('success','Medicine status updated.');
 }
 redirect('/Semester%20Project/medicines/index.php');
}
$q=trim((string)($_GET['q']??''));$params=[];$where='WHERE 1=1';
if($q!== ''){$where.=' AND (m.brand_name LIKE ? OR m.generic_name LIKE ? OR m.medicine_code LIKE ?)';$params=['%'.$q.'%','%'.$q.'%','%'.$q.'%'];}
$stmt=$pdo->prepare("SELECT m.*,c.name category_name,man.name manufacturer_name,(SELECT COALESCE(SUM(quantity),0) FROM medicine_batches b WHERE b.medicine_id=m.id AND b.expiry_date>CURDATE()) stock FROM medicines m JOIN categories c ON c.id=m.category_id LEFT JOIN manufacturers man ON man.id=m.manufacturer_id $where ORDER BY m.brand_name");$stmt->execute($params);$medicines=$stmt->fetchAll();
$categories=$pdo->query('SELECT * FROM categories WHERE is_active=1 ORDER BY name')->fetchAll();$manufacturers=$pdo->query('SELECT * FROM manufacturers WHERE is_active=1 ORDER BY name')->fetchAll();$suppliers=$pdo->query('SELECT id,name FROM suppliers WHERE is_active=1 ORDER BY name')->fetchAll();$openReplaceStockId=(int)($_GET['replace_stock']??0);$suggestedMedicineCode=$generateMedicineCode($pdo);
require_once __DIR__.'/../includes/layout.php';render_header('Medicines');
?>
<div class="page-heading"><div><p class="eyebrow">Catalog</p><h1>Medicines</h1></div><button class="btn btn-primary" id="addMedicineButton" data-bs-toggle="modal" data-bs-target="#medicineModal"><i class="fa-solid fa-plus me-2"></i>Add Medicine</button></div>
<?php $successMessage=flash('success');$errorMessage=flash('error');if($successMessage):?><div class="alert alert-success"><?=e($successMessage)?></div><?php endif;if($errorMessage):?><div class="alert alert-danger"><?=e($errorMessage)?></div><?php endif;?>
<div class="panel"><form class="toolbar" method="get"><div class="search-wrap flex-grow-1"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" name="q" value="<?=e($q)?>" placeholder="Search brand, generic or code"></div><button class="btn btn-outline-primary">Search</button></form>
<div class="table-responsive"><table class="table"><thead><tr><th>Code</th><th>Medicine</th><th>Category</th><th>Manufacturer</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach($medicines as $m):?><tr id="medicine-row-<?=$m['id']?>"><td><?=e($m['medicine_code'])?></td><td><strong><?=e($m['brand_name'])?></strong><br><small class="text-muted"><?=e($m['generic_name'])?> <?=e($m['strength'])?></small></td><td><?=e($m['category_name'])?></td><td><?=e($m['manufacturer_name'])?></td><td><strong><?=number_format((int)$m['stock'])?></strong> <?=e($m['unit'])?></td><td><span class="status <?=$m['is_active']?'completed':'cancelled'?>"><?=$m['is_active']?'Active':'Inactive'?></span></td><td><button class="btn btn-sm btn-outline-primary edit-medicine" data-json='<?=e(json_encode($m))?>'><i class="fa-solid fa-pen"></i></button> <?php if($m['is_active']):?><button type="button" class="btn btn-sm btn-outline-success replace-stock-medicine" data-bs-toggle="modal" data-bs-target="#replaceStockMedicineModal" data-medicine-id="<?=$m['id']?>" data-medicine-name="<?=e($m['brand_name'].' - '.$m['generic_name'])?>"><i class="fa-solid fa-boxes-stacked me-1"></i>Replace Stock</button><?php else:?><button type="button" class="btn btn-sm btn-outline-secondary" disabled title="Activate this medicine before ordering stock"><i class="fa-solid fa-boxes-stacked me-1"></i>Replace Stock</button><?php endif?><form method="post" class="d-inline"><?=csrf_field()?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?=$m['id']?>"><button class="btn btn-sm btn-outline-secondary" data-confirm="Change this medicine status?"><i class="fa-solid fa-power-off"></i></button></form></td></tr><?php endforeach;?></tbody></table></div></div>
<div class="modal fade" id="medicineModal">
 <div class="modal-dialog modal-lg">
  <form class="modal-content" method="post">
   <?=csrf_field()?>
   <input type="hidden" name="action" value="save"><input type="hidden" name="id" id="medicineId">
   <div class="modal-header"><h5 class="modal-title">Medicine Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
   <div class="modal-body row g-3">
    <div class="col-12"><div class="alert alert-info py-2 mb-0">Start with the generic name and category. The medicine code is suggested for you; brand and other details can be added later.</div></div>
    <div class="col-md-6"><label class="form-label" for="genericName">Generic medicine name *</label><input class="form-control" name="generic_name" id="genericName" placeholder="e.g. Paracetamol" required></div>
    <div class="col-md-6"><label class="form-label" for="categoryId">Category *</label><select class="form-select" name="category_id" id="categoryId" required><option value="">Choose a category</option><?php foreach($categories as $c):?><option value="<?=$c['id']?>"><?=e($c['name'])?></option><?php endforeach;?></select></div>
    <div class="col-12"><label class="form-label" for="brandName">Brand name <span class="text-muted fw-normal">(optional)</span></label><input class="form-control" name="brand_name" id="brandName" placeholder="Leave blank to use the generic name"><small class="form-text">If this medicine has no brand name, MediCare will use its generic name.</small></div>
    <div class="col-12">
     <details class="medicine-extra-fields" id="medicineExtraFields">
      <summary><span>More details</span><small>Optional</small></summary>
      <div class="row g-3 pt-3">
       <div class="col-md-6"><label class="form-label" for="medicineCode">Medicine code</label><input class="form-control" name="medicine_code" id="medicineCode" value="<?=e($suggestedMedicineCode)?>" required><small class="form-text">A unique code is suggested automatically. You can keep it or enter your own.</small></div>
       <div class="col-md-6"><label class="form-label" for="manufacturerId">Manufacturer</label><select class="form-select" name="manufacturer_id" id="manufacturerId"><option value="0">Choose manufacturer (optional)</option><?php foreach($manufacturers as $m):?><option value="<?=$m['id']?>"><?=e($m['name'])?></option><?php endforeach;?></select></div>
       <div class="col-md-6"><label class="form-label" for="strength">Strength</label><input class="form-control" name="strength" id="strength" placeholder="e.g. 500 mg"></div>
       <div class="col-md-6"><label class="form-label" for="dosageForm">Dosage form</label><input class="form-control" name="dosage_form" id="dosageForm" placeholder="e.g. Tablet or syrup"></div>
       <div class="col-md-6"><label class="form-label" for="unit">Stock unit</label><input class="form-control" name="unit" id="unit" value="Tablet" placeholder="e.g. Tablet, bottle"></div>
       <div class="col-md-6 d-none" id="medicineStockField"><label class="form-label" for="medicineStockQuantity">Available stock quantity</label><input class="form-control" type="number" min="0" max="2147483647" step="1" name="stock_quantity" id="medicineStockQuantity" disabled><small class="form-text">Sets total unexpired stock; increases use the earliest-expiry batch and reductions use FEFO.</small></div>
       <div class="col-md-6"><label class="form-label" for="reorderLevel">Low-stock alert level</label><input class="form-control" type="number" min="0" name="reorder_level" id="reorderLevel" value="10"><small class="form-text">You can leave the default of 10.</small></div>
       <div class="col-12"><label class="form-label" for="description">Notes</label><textarea class="form-control" name="description" id="description" placeholder="Optional notes about this medicine"></textarea></div>
      </div>
     </details>
    </div>
   </div>
   <div class="modal-footer"><button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save Medicine</button></div>
  </form>
 </div>
</div>
<div class="modal fade" id="replaceStockMedicineModal" tabindex="-1">
 <div class="modal-dialog modal-lg">
  <form class="modal-content" method="post">
   <?=csrf_field()?>
   <input type="hidden" name="action" value="replace_stock"><input type="hidden" name="medicine_id" id="replaceStockMedicineId">
   <div class="modal-header"><h5 class="modal-title">Replace Stock</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
   <div class="modal-body">
    <div class="alert alert-info py-2">Receiving stock creates a purchase record and a new inventory batch for this medicine.</div>
    <div class="row g-3">
     <div class="col-md-6"><label class="form-label" for="replaceStockMedicineName">Medicine</label><input class="form-control" id="replaceStockMedicineName" readonly></div>
     <div class="col-md-6"><label class="form-label" for="replaceStockSupplier">Supplier</label><select class="form-select" name="supplier_id" id="replaceStockSupplier" required><option value="">Select supplier</option><?php foreach($suppliers as $supplier):?><option value="<?=$supplier['id']?>"><?=e($supplier['name'])?></option><?php endforeach?></select></div>
     <div class="col-md-6"><label class="form-label" for="replaceStockPurchaseDate">Purchase date</label><input type="date" class="form-control" name="purchase_date" id="replaceStockPurchaseDate" value="<?=date('Y-m-d')?>" required></div>
     <div class="col-md-6"><label class="form-label" for="replaceStockBatchNumber">Supplier batch number</label><input class="form-control" name="batch_number" id="replaceStockBatchNumber" maxlength="60" required></div>
     <div class="col-md-6"><label class="form-label" for="replaceStockExpiryDate">Expiry date</label><input type="date" class="form-control" name="expiry_date" id="replaceStockExpiryDate" required></div>
     <div class="col-md-6"><label class="form-label" for="replaceStockQuantity">Quantity received</label><input type="number" min="1" max="2147483647" step="1" class="form-control" name="quantity" id="replaceStockQuantity" required></div>
     <div class="col-md-6"><label class="form-label" for="replaceStockPurchasePrice">Purchase cost per unit</label><input type="number" min="0" step=".01" class="form-control" name="purchase_price" id="replaceStockPurchasePrice" required></div>
     <div class="col-md-6"><label class="form-label" for="replaceStockSellingPrice">Selling price per unit</label><input type="number" min="0" step=".01" class="form-control" name="selling_price" id="replaceStockSellingPrice" required></div>
     <div class="col-12"><label class="form-label" for="replaceStockNotes">Notes</label><textarea class="form-control" name="notes" id="replaceStockNotes" rows="2"></textarea></div>
    </div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Receive Stock</button></div>
  </form>
 </div>
</div>
<script>
const medicineForm=document.querySelector('#medicineModal form');
const medicineStockField=document.getElementById('medicineStockField');
const medicineStockQuantity=document.getElementById('medicineStockQuantity');
const medicineExtraFields=document.getElementById('medicineExtraFields');
const suggestedMedicineCode=<?=json_encode($suggestedMedicineCode)?>;
document.getElementById('addMedicineButton').addEventListener('click',()=>{
 medicineForm.reset();
 document.getElementById('medicineId').value='';
 document.getElementById('medicineCode').value=suggestedMedicineCode;
 medicineExtraFields.open=false;
 medicineStockField.classList.add('d-none');
 medicineStockQuantity.disabled=true;
 medicineStockQuantity.required=false;
});
document.querySelectorAll('.edit-medicine').forEach(button=>button.addEventListener('click',()=>{
 const medicine=JSON.parse(button.dataset.json);
 const set=(id,value)=>document.getElementById(id).value=value||'';
 set('medicineId',medicine.id);set('medicineCode',medicine.medicine_code);set('brandName',medicine.brand_name);set('genericName',medicine.generic_name);
 document.getElementById('categoryId').value=medicine.category_id;
 document.getElementById('manufacturerId').value=medicine.manufacturer_id||0;
 set('strength',medicine.strength);set('dosageForm',medicine.dosage_form);set('unit',medicine.unit);set('reorderLevel',medicine.reorder_level);set('description',medicine.description);
 medicineStockQuantity.value=medicine.stock;
 medicineStockQuantity.disabled=false;
 medicineStockQuantity.required=true;
 medicineStockField.classList.remove('d-none');
 medicineExtraFields.open=true;
 new bootstrap.Modal(document.getElementById('medicineModal')).show();
}));
const replaceStockMedicineForm=document.querySelector('#replaceStockMedicineModal form');
document.querySelectorAll('.replace-stock-medicine').forEach(button=>button.addEventListener('click',()=>{
 replaceStockMedicineForm.reset();
 document.getElementById('replaceStockMedicineId').value=button.dataset.medicineId;
 document.getElementById('replaceStockMedicineName').value=button.dataset.medicineName;
}));
const openReplaceStockId=<?=json_encode($openReplaceStockId)?>;
if(openReplaceStockId>0){
 const button=document.querySelector('.replace-stock-medicine[data-medicine-id="'+openReplaceStockId+'"]');
 if(button){
  replaceStockMedicineForm.reset();
  document.getElementById('replaceStockMedicineId').value=button.dataset.medicineId;
  document.getElementById('replaceStockMedicineName').value=button.dataset.medicineName;
  const showReplacement=()=>new bootstrap.Modal(document.getElementById('replaceStockMedicineModal')).show();
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',showReplacement,{once:true});else showReplacement();
  document.getElementById('medicine-row-'+openReplaceStockId).scrollIntoView({block:'center'});
 }
}
</script>
<?php render_footer();?>
