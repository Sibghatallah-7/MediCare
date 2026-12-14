<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/auth.php';
require_role(['admin','pharmacist']);
require_once __DIR__.'/../includes/report_helpers.php';
$pdo=db();

$type=$_GET['type']??'sales';
$allowed=['sales','patient_history','inventory','expiry','purchases','supplier_statement','profit','stock_movements','daily_summary','invoice'];
if(!in_array($type,$allowed,true)){http_response_code(404);exit('Unknown report type');}
$from=$_GET['from']??date('Y-m-01');
$to=$_GET['to']??date('Y-m-d');
if(!valid_report_date($from)||!valid_report_date($to)||$from>$to){http_response_code(400);exit('Invalid reporting period');}
$patientId=(int)($_GET['patient_id']??0);
$medicineId=(int)($_GET['medicine_id']??0);
$supplierId=(int)($_GET['supplier_id']??0);
$pharmacistId=(int)($_GET['pharmacist_id']??0);
$paymentStatus=trim((string)($_GET['payment_status']??''));
$inventoryStatus=trim((string)($_GET['inventory_status']??''));

$settings=report_settings($pdo);
$titles=[
'sales'=>'Sales Report','patient_history'=>'Patient Medicine History','inventory'=>'Inventory Report','expiry'=>'Expiry Report',
'purchases'=>'Purchase Report','supplier_statement'=>'Supplier Statement','profit'=>'Profit and Revenue Report',
'stock_movements'=>'Stock Movement Report','daily_summary'=>'Daily Business Summary','invoice'=>'Individual Sales Invoice'
];
$title=$titles[$type];
$reference=isset($_GET['reference'])?trim((string)$_GET['reference']):report_reference($pdo,$type);
$filters=['patient_id'=>$patientId,'medicine_id'=>$medicineId,'supplier_id'=>$supplierId,'pharmacist_id'=>$pharmacistId,'payment_status'=>$paymentStatus,'inventory_status'=>$inventoryStatus];

$rows=[];$summary=[];$meta=[];
if($type==='sales'){
 $where="DATE(s.created_at) BETWEEN ? AND ?";$params=[$from,$to];
 if($patientId){$where.=" AND s.patient_id=?";$params[]=$patientId;}
 if($pharmacistId){$where.=" AND s.created_by=?";$params[]=$pharmacistId;}
 if($paymentStatus==='completed'||$paymentStatus==='cancelled'||$paymentStatus==='refunded'){$where.=" AND s.status=?";$params[]=$paymentStatus;}
 $sql="SELECT s.id,s.invoice_number,s.created_at,s.status,s.subtotal,s.discount,s.tax,s.total,s.payment_method,p.name patient_name,u.name pharmacist_name,
 COALESCE(SUM(si.quantity),0) medicines_qty FROM sales s LEFT JOIN patients p ON p.id=s.patient_id LEFT JOIN users u ON u.id=s.created_by
 LEFT JOIN sale_items si ON si.sale_id=s.id WHERE $where GROUP BY s.id ORDER BY s.created_at";
 $st=$pdo->prepare($sql);$st->execute($params);$rows=$st->fetchAll();
 $baseWhere=str_replace('DATE(s.created_at)','DATE(s.created_at)',"s.status='completed' AND DATE(s.created_at) BETWEEN ? AND ?");
 $params2=[$from,$to];
 if($patientId){$baseWhere.=" AND s.patient_id=?";$params2[]=$patientId;}if($pharmacistId){$baseWhere.=" AND s.created_by=?";$params2[]=$pharmacistId;}
 $st=$pdo->prepare("SELECT COUNT(*) invoices,COALESCE(SUM(s.total),0) revenue,COALESCE(SUM(s.discount),0) discounts,COALESCE(SUM(s.tax),0) taxes FROM sales s WHERE $baseWhere");
 $st->execute($params2);$summary=$st->fetch();
 $st=$pdo->prepare("SELECT COALESCE(SUM(si.quantity),0) FROM sales s JOIN sale_items si ON si.sale_id=s.id WHERE s.status='completed' AND DATE(s.created_at) BETWEEN ? AND ?");
 $st->execute([$from,$to]);$summary['medicines']=(int)$st->fetchColumn();
 $st=$pdo->prepare("SELECT COALESCE(SUM((si.quantity*si.unit_price)-(si.quantity*si.purchase_cost)),0) profit FROM sales s JOIN sale_items si ON si.sale_id=s.id WHERE s.status='completed' AND DATE(s.created_at) BETWEEN ? AND ?");
 $st->execute([$from,$to]);$summary['gross_profit']=(float)$st->fetchColumn();
 $st=$pdo->prepare("SELECT payment_method,COUNT(*) invoices,COALESCE(SUM(total),0) amount FROM sales s WHERE s.status='completed' AND DATE(created_at) BETWEEN ? AND ? GROUP BY payment_method");
 $st->execute([$from,$to]);$meta['payments']=$st->fetchAll();
} elseif($type==='patient_history'){
 if(!$patientId){http_response_code(400);exit('Patient filter is required');}
 $st=$pdo->prepare('SELECT * FROM patients WHERE id=?');$st->execute([$patientId]);$meta['patient']=$st->fetch();
 if(!$meta['patient']){http_response_code(404);exit('Patient not found');}
 $st=$pdo->prepare("SELECT s.created_at,s.invoice_number,m.brand_name,m.strength,m.generic_name,b.batch_number,si.quantity,si.unit_price,si.line_total FROM sales s JOIN sale_items si ON si.sale_id=s.id JOIN medicines m ON m.id=si.medicine_id JOIN medicine_batches b ON b.id=si.batch_id WHERE s.status='completed' AND s.patient_id=? AND DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at,si.id");
 $st->execute([$patientId,$from,$to]);$rows=$st->fetchAll();
 $summary['purchases']=count($rows);$summary['quantity']=array_sum(array_column($rows,'quantity'));$summary['total']=array_sum(array_column($rows,'line_total'));
} elseif($type==='inventory'){
 $where='';$params=[];
 if($medicineId){$where=' WHERE m.id=?';$params[]=$medicineId;}
 if($inventoryStatus==='low'){$where=($where?' AND ':' WHERE ')."m.is_active=1 AND b.quantity>0 AND b.expiry_date>CURDATE() AND (SELECT COALESCE(SUM(b2.quantity),0) FROM medicine_batches b2 WHERE b2.medicine_id=m.id AND b2.expiry_date>CURDATE())<m.reorder_level";}
 elseif($inventoryStatus==='expired'){$where=($where?' AND ':' WHERE ').'b.expiry_date<=CURDATE()';}
 elseif($inventoryStatus==='available'){$where=($where?' AND ':' WHERE ').'b.expiry_date>CURDATE() AND b.quantity>0';}
 $st=$pdo->prepare("SELECT m.brand_name,c.name category_name,b.batch_number,b.quantity,b.purchase_price,b.selling_price,b.expiry_date,CASE WHEN b.quantity<=0 THEN 'Out of Stock' WHEN b.expiry_date<=CURDATE() THEN 'Expired - Unavailable' WHEN b.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 30 DAY) THEN 'Expires within 30 days' WHEN b.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 60 DAY) THEN 'Expires within 60 days' ELSE 'Available' END stock_status FROM medicine_batches b JOIN medicines m ON m.id=b.medicine_id LEFT JOIN categories c ON c.id=m.category_id $where ORDER BY b.expiry_date,b.batch_number");
 $st->execute($params);$rows=$st->fetchAll();
 $summary['medicine_types']=count(array_unique(array_column($rows,'brand_name')));
 $summary['batches']=count($rows);$summary['low']=count(array_filter($rows,fn($r)=>strpos($r['stock_status'],'Expires')===0));
 $summary['expired']=count(array_filter($rows,fn($r)=>strpos($r['stock_status'],'Expired')===0));
} elseif($type==='expiry'){
 $groups=['expired','30','60','other'];$params=[];
 $where='b.quantity>0';if($medicineId){$where.=' AND m.id=?';$params[]=$medicineId;}
 $st=$pdo->prepare("SELECT m.brand_name,c.name category_name,b.batch_number,b.quantity,b.expiry_date,DATEDIFF(b.expiry_date,CURDATE()) days_remaining FROM medicine_batches b JOIN medicines m ON m.id=b.medicine_id LEFT JOIN categories c ON c.id=m.category_id WHERE $where AND b.expiry_date<=DATE_ADD(CURDATE(),INTERVAL 60 DAY) ORDER BY b.expiry_date,b.batch_number");
 $st->execute($params);$rows=$st->fetchAll();
 $summary['expired']=count(array_filter($rows,fn($r)=>$r['days_remaining']<=0));
 $summary['within30']=count(array_filter($rows,fn($r)=>$r['days_remaining']>0&&$r['days_remaining']<=30));
 $summary['within60']=count(array_filter($rows,fn($r)=>$r['days_remaining']>30&&$r['days_remaining']<=60));
} elseif($type==='purchases'){
 $where='DATE(p.purchase_date) BETWEEN ? AND ?';$params=[$from,$to];
 if($supplierId){$where.=' AND p.supplier_id=?';$params[]=$supplierId;}if($pharmacistId){$where.=' AND p.created_by=?';$params[]=$pharmacistId;}
 if($paymentStatus==='pending'||$paymentStatus==='received'||$paymentStatus==='cancelled'){$where.=' AND p.status=?';$params[]=$paymentStatus;}
 $st=$pdo->prepare("SELECT p.purchase_number,p.purchase_date,p.invoice_number,p.status,p.subtotal,p.discount,p.tax,p.total,s.name supplier_name,s.phone supplier_phone,s.email supplier_email,u.name recorded_by,pi.batch_number,pi.expiry_date,pi.quantity,pi.purchase_price,pi.line_total,m.brand_name FROM purchases p JOIN suppliers s ON s.id=p.supplier_id LEFT JOIN users u ON u.id=p.created_by JOIN purchase_items pi ON pi.purchase_id=p.id JOIN medicines m ON m.id=pi.medicine_id WHERE $where ORDER BY p.purchase_date,p.purchase_number");
 $st->execute($params);$rows=$st->fetchAll();
 $st=$pdo->prepare("SELECT COUNT(*) records,COALESCE(SUM(p.total),0) total,COALESCE(SUM(p.discount),0) discounts FROM purchases p WHERE p.status!='cancelled' AND DATE(p.purchase_date) BETWEEN ? AND ?");
 $st->execute([$from,$to]);$summary=$st->fetch();
} elseif($type==='supplier_statement'){
 if(!$supplierId){http_response_code(400);exit('Supplier filter is required');}
 $st=$pdo->prepare('SELECT * FROM suppliers WHERE id=?');$st->execute([$supplierId]);$meta['supplier']=$st->fetch();
 $st=$pdo->prepare("SELECT p.purchase_number,p.purchase_date,p.invoice_number,p.status,p.total,p.discount,p.tax,COALESCE(p.total,0) amount FROM purchases p WHERE p.supplier_id=? AND DATE(p.purchase_date) BETWEEN ? AND ? ORDER BY p.purchase_date");
 $st->execute([$supplierId,$from,$to]);$rows=$st->fetchAll();
 $summary['purchased']=array_sum(array_map(fn($r)=>$r['status']==='received'||$r['status']=='pending'? (float)$r['amount']:0,$rows));
 $summary['outstanding']=array_sum(array_map(fn($r)=>$r['status']==='pending'? (float)$r['amount']:0,$rows));
} elseif($type==='profit'){
 $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN s.status='completed' THEN s.total ELSE 0 END),0) revenue,COALESCE(SUM(CASE WHEN s.status='completed' THEN s.discount ELSE 0 END),0) discounts FROM sales s WHERE DATE(s.created_at) BETWEEN ? AND ?");
 $st->execute([$from,$to]);$summary=$st->fetch();
 $st=$pdo->prepare("SELECT COALESCE(SUM(si.quantity*si.purchase_cost),0) cogs,COALESCE(SUM(si.quantity*si.unit_price-si.quantity*si.purchase_cost),0) gross_profit FROM sales s JOIN sale_items si ON si.sale_id=s.id WHERE s.status='completed' AND DATE(s.created_at) BETWEEN ? AND ?");
 $st->execute([$from,$to]);$cost=$st->fetch();$summary=array_merge($summary,$cost);
 $st=$pdo->prepare("SELECT COALESCE(SUM(total),0) refunded FROM sales s WHERE s.status IN ('cancelled','refunded') AND DATE(s.created_at) BETWEEN ? AND ?");
 $st->execute([$from,$to]);$summary['refunds']=$st->fetchColumn();
 $st=$pdo->prepare("SELECT s.invoice_number,s.created_at,s.status,si.quantity,m.brand_name,si.purchase_cost,si.unit_price,si.line_total FROM sales s JOIN sale_items si ON si.sale_id=s.id JOIN medicines m ON m.id=si.medicine_id WHERE DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at");
 $st->execute([$from,$to]);$rows=$st->fetchAll();
} elseif($type==='stock_movements'){
 $where='DATE(sm.created_at) BETWEEN ? AND ?';$params=[$from,$to];
 if($medicineId){$where.=' AND m.id=?';$params[]=$medicineId;}
 $st=$pdo->prepare("SELECT sm.created_at,sm.movement_type,sm.quantity,sm.reference_type,sm.reference_id,sm.note,u.name responsible,m.brand_name,b.batch_number FROM stock_movements sm JOIN medicine_batches b ON b.id=sm.batch_id JOIN medicines m ON m.id=b.medicine_id LEFT JOIN users u ON u.id=sm.created_by WHERE $where ORDER BY sm.created_at,sm.id");
 $st->execute($params);$rows=$st->fetchAll();
 $summary['additions']=array_sum(array_map(fn($r)=>$r['quantity']>0?(int)$r['quantity']:0,$rows));
 $summary['deductions']=abs(array_sum(array_map(fn($r)=>$r['quantity']<0?(int)$r['quantity']:0,$rows)));
 $summary['movements']=count($rows);
} elseif($type==='daily_summary'){
 $st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN status='completed' THEN total ELSE 0 END),0) revenue,COUNT(CASE WHEN status='completed' THEN 1 END) invoices FROM sales WHERE DATE(created_at)=?");
 $st->execute([$from]);$summary=$st->fetch();
 $st=$pdo->prepare("SELECT COALESCE(SUM(si.quantity),0) FROM sales s JOIN sale_items si ON si.sale_id=s.id WHERE s.status='completed' AND DATE(s.created_at)=?");
 $st->execute([$from]);$summary['medicines']=$st->fetchColumn();
 $st=$pdo->prepare("SELECT COALESCE(SUM((si.quantity*si.unit_price)-(si.quantity*si.purchase_cost)),0) FROM sales s JOIN sale_items si ON si.sale_id=s.id WHERE s.status='completed' AND DATE(s.created_at)=?");
 $st->execute([$from]);$summary['gross_profit']=$st->fetchColumn();
 $st=$pdo->prepare("SELECT COUNT(*) FROM purchases WHERE status='received' AND purchase_date=?");
 $st->execute([$from]);$summary['purchases_received']=$st->fetchColumn();
 $summary['low_stock']=$pdo->query("SELECT COUNT(*) FROM (SELECT m.id FROM medicines m LEFT JOIN medicine_batches b ON b.medicine_id=m.id AND b.expiry_date>CURDATE() WHERE m.is_active=1 GROUP BY m.id HAVING COALESCE(SUM(b.quantity),0)<m.reorder_level) x")->fetchColumn();
 $summary['expiry_alerts']=$pdo->query("SELECT COUNT(*) FROM medicine_batches WHERE quantity>0 AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 60 DAY)")->fetchColumn();
} elseif($type==='invoice'){
 $invoiceId=(int)($_GET['sale_id']??0);if(!$invoiceId){http_response_code(400);exit('Sale filter is required');}
 $st=$pdo->prepare("SELECT s.*,p.name patient_name,p.patient_code,p.phone patient_phone,p.address patient_address,u.name pharmacist_name FROM sales s LEFT JOIN patients p ON p.id=s.patient_id LEFT JOIN users u ON u.id=s.created_by WHERE s.id=?");$st->execute([$invoiceId]);$summary=$st->fetch();
 if(!$summary){http_response_code(404);exit('Invoice not found');}
 $st=$pdo->prepare("SELECT si.*,m.brand_name,m.generic_name,m.strength,b.batch_number,b.expiry_date FROM sale_items si JOIN medicines m ON m.id=si.medicine_id JOIN medicine_batches b ON b.id=si.batch_id WHERE si.sale_id=? ORDER BY si.id");$st->execute([$invoiceId]);$rows=$st->fetchAll();
 $meta['invoice_id']=$invoiceId;
}

if(isset($_GET['record'])&&$_GET['record']=='1'){
 record_generated_report($pdo,$reference,$type,$title,$from,$to,$filters);
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=e($title)?> | MediCare</title><link rel="stylesheet" href="/Semester%20Project/assets/css/style.css"><link rel="stylesheet" href="/Semester%20Project/reports/document.css"></head>
<body class="document-page">
<div class="document-toolbar"><a class="btn btn-outline-primary" href="/Semester%20Project/reports/index.php">Back to Reports</a><button class="btn btn-primary" onclick="window.print()">Print Report</button><a class="btn btn-outline-primary" href="/Semester%20Project/reports/export.php?<?=e(http_build_query(array_merge($_GET,['format'=>'csv'])))?>">Export to CSV</a><button class="btn btn-outline-primary" onclick="window.print()">Download PDF</button></div>
<article class="official-document">
<header class="document-header"><div class="document-brand"><?php if(!empty($settings['pharmacy_logo'])&&is_file(__DIR__.'/../'.$settings['pharmacy_logo'])):?><img src="/Semester%20Project/<?=e($settings['pharmacy_logo'])?>" alt="Pharmacy logo"><?php else:?><div class="document-logo">MC</div><?php endif;?> <div><h1><?=report_value($settings['pharmacy_name'])?></h1><p><?=report_value($settings['pharmacy_address'])?><br><?=report_value($settings['pharmacy_phone'])?> | <?=report_value($settings['pharmacy_email'])?><br>Registration: <?=report_value($settings['pharmacy_registration'])?></p></div></div><div class="document-reference"><strong><?=e($title)?></strong><span>Reference: <?=e($reference)?></span><span>Generated: <?=e(report_date_time())?></span><?php if($type!=='invoice'):?><span>Period: <?=e(date('d M Y',strtotime($from)))?> – <?=e(date('d M Y',strtotime($to)))?></span><?php endif;?></div></header>
<div class="document-meta"><div><span>Prepared by</span><strong><?=e($_SESSION['name']??'Authorized User')?></strong></div><div><span>Document Status</span><strong>Official Record</strong></div><div><span>Generated by</span><strong><?=e($_SESSION['role']??'User')?></strong></div></div>
<?php if($type==='patient_history'&&isset($meta['patient'])):?><section class="confidential">CONFIDENTIAL PATIENT INFORMATION — Purchase history, not a diagnosis or prescription.</section><div class="party-box"><strong><?=e($meta['patient']['name'])?></strong><span>ID: <?=e($meta['patient']['patient_code'])?> | <?=report_value($meta['patient']['phone'])?></span><span><?=report_value($meta['patient']['address'])?></span></div><?php endif;?>
<?php if($type==='supplier_statement'&&isset($meta['supplier'])):?><div class="party-box"><strong><?=e($meta['supplier']['name'])?></strong><span>Supplier ID: <?=e($meta['supplier']['id'])?> | <?=report_value($meta['supplier']['phone'])?></span><span><?=report_value($meta['supplier']['email'])?> | <?=report_value($meta['supplier']['address'])?></span></div><?php endif;?>
<?php if($type==='invoice'&&is_array($summary)):?><div class="invoice-document-grid"><div><span>Bill to</span><strong><?=e($summary['patient_name']?:'Walk-in Customer')?></strong><span><?=e($summary['patient_code']?:'Not Provided')?></span><span><?=e($summary['patient_phone']?:'Not Provided')?></span></div><div><span>Invoice</span><strong><?=e($summary['invoice_number'])?></strong><span><?=e(report_date_time($summary['created_at']))?></span><span>Status: <?=e(ucfirst($summary['status']))?></span></div><div><span>Pharmacist</span><strong><?=e($summary['pharmacist_name']?:'Not Provided')?></strong><span>Payment: <?=e(ucfirst($summary['payment_method']))?></span></div></div><?php endif;?>
<h2 class="document-section-title"><?=e($title)?> Details</h2>
<?php
$tableHeaders=[];$tableRows=[];
if($type==='sales'){echo '<div class="summary-grid"><div><span>Total invoices</span><strong>'.number_format((int)($summary['invoices']??0)).'</strong></div><div><span>Medicines sold</span><strong>'.number_format((int)($summary['medicines']??0)).'</strong></div><div><span>Revenue</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['revenue']??0),2).'</strong></div><div><span>Gross profit</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['gross_profit']??0),2).'</strong></div></div>'; $tableHeaders=['Invoice','Date / Time','Patient','Pharmacist','Status','Payment','Qty','Total'];foreach($rows as$r){$tableRows=[[$r['invoice_number'],$r['created_at'],$r['patient_name']??'Walk-in',$r['pharmacist_name']??'Not Provided',ucfirst($r['status']),ucfirst($r['payment_method']),$r['medicines_qty'],number_format((float)$r['total'],2)]];}}
elseif($type==='patient_history'){echo '<div class="summary-grid"><div><span>Purchase lines</span><strong>'.number_format((int)($summary['purchases']??0)).'</strong></div><div><span>Units purchased</span><strong>'.number_format((int)($summary['quantity']??0)).'</strong></div><div><span>Total purchases</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['total']??0),2).'</strong></div></div>';$tableHeaders=['Date','Invoice','Medicine','Strength','Batch','Qty','Unit Price','Total'];foreach($rows as$r){$tableRows[]=[$r['created_at'],$r['invoice_number'],$r['brand_name'],$r['strength']??$r['generic_name'],$r['batch_number'],$r['quantity'],number_format((float)$r['unit_price'],2),number_format((float)$r['line_total'],2)];}}
elseif($type==='inventory'){echo '<div class="summary-grid"><div><span>Medicine types</span><strong>'.number_format((int)($summary['medicine_types']??0)).'</strong></div><div><span>Total batches</span><strong>'.number_format((int)($summary['batches']??0)).'</strong></div><div><span>Low / warning</span><strong>'.number_format((int)($summary['low']??0)).'</strong></div><div><span>Expired</span><strong>'.number_format((int)($summary['expired']??0)).'</strong></div></div>'; $tableHeaders=['Medicine','Category','Batch','Available','Purchase','Selling','Expiry','Status'];foreach($rows as$r){$tableRows[]=[$r['brand_name'],$r['category_name']??'Not Provided',$r['batch_number'],$r['quantity'],number_format((float)$r['purchase_price'],2),number_format((float)$r['selling_price'],2),$r['expiry_date'],$r['stock_status']];}}
elseif($type==='expiry'){echo '<div class="summary-grid"><div><span>Expired</span><strong>'.number_format((int)($summary['expired']??0)).'</strong></div><div><span>Within 30 days</span><strong>'.number_format((int)($summary['within30']??0)).'</strong></div><div><span>31–60 days</span><strong>'.number_format((int)($summary['within60']??0)).'</strong></div></div>'; $tableHeaders=['Medicine','Category','Batch','Qty','Expiry','Days','Status'];foreach($rows as$r){$status=$r['days_remaining']<=0?'Expired — unavailable for sale':($r['days_remaining']<=30?'Expires within 30 days':'Expires within 60 days');$tableRows[]=[$r['brand_name'],$r['category_name']??'Not Provided',$r['batch_number'],$r['quantity'],$r['expiry_date'],$r['days_remaining'],$status];}}
elseif($type==='purchases'){echo '<div class="summary-grid"><div><span>Purchase records</span><strong>'.number_format((int)($summary['records']??0)).'</strong></div><div><span>Discounts</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['discounts']??0),2).'</strong></div><div><span>Total amount</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['total']??0),2).'</strong></div></div>'; $tableHeaders=['Purchase','Date','Supplier','Invoice','Recorded By','Medicine','Batch','Qty','Purchase Price','Line Total','Status'];foreach($rows as$r){$tableRows[]=[$r['purchase_number'],$r['purchase_date'],$r['supplier_name'],$r['invoice_number']??'Not Provided',$r['recorded_by']??'Not Provided',$r['brand_name'],$r['batch_number'],$r['quantity'],number_format((float)$r['purchase_price'],2),number_format((float)$r['line_total'],2),ucfirst($r['status'])];}}
elseif($type==='supplier_statement'){echo '<div class="summary-grid"><div><span>Purchase value</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['purchased']??0),2).'</strong></div><div><span>Pending / outstanding</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['outstanding']??0),2).'</strong></div></div>'; $tableHeaders=['Purchase','Date','Supplier Invoice','Status','Amount','Outstanding'];foreach($rows as$r){$tableRows[]=[$r['purchase_number'],$r['purchase_date'],$r['invoice_number']??'Not Provided',ucfirst($r['status']),number_format((float)$r['amount'],2),$r['status']==='pending'?number_format((float)$r['amount'],2):'0.00'];}}
elseif($type==='profit'){echo '<div class="summary-grid"><div><span>Revenue</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['revenue']??0),2).'</strong></div><div><span>Cost of goods</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['cogs']??0),2).'</strong></div><div><span>Gross profit</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['gross_profit']??0),2).'</strong></div><div><span>Refunded</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['refunds']??0),2).'</strong></div></div>'; $tableHeaders=['Invoice','Date','Status','Medicine','Qty','Batch Cost','Unit Price','Line Total'];foreach($rows as$r){$tableRows[]=[$r['invoice_number'],$r['created_at'],ucfirst($r['status']),$r['brand_name'],$r['quantity'],number_format((float)$r['purchase_cost'],2),number_format((float)$r['unit_price'],2),number_format((float)$r['line_total'],2)];}}
elseif($type==='stock_movements'){echo '<div class="summary-grid"><div><span>Movements</span><strong>'.number_format((int)($summary['movements']??0)).'</strong></div><div><span>Quantity added</span><strong>'.number_format((int)($summary['additions']??0)).'</strong></div><div><span>Quantity deducted</span><strong>'.number_format((int)($summary['deductions']??0)).'</strong></div></div>'; $tableHeaders=['Date','Medicine','Batch','Movement','Added','Deducted','Reference','Responsible','Note'];foreach($rows as$r){$tableRows[]=[$r['created_at'],$r['brand_name'],$r['batch_number'],str_replace('_',' ',ucfirst($r['movement_type'])),$r['quantity']>0?$r['quantity']:'0',$r['quantity']<0?abs($r['quantity']):'0',$r['reference_type']?($r['reference_type'].' #'.$r['reference_id']):'Not Provided',$r['responsible']??'Not Provided',$r['note']??''];}}
elseif($type==='daily_summary'){echo '<div class="summary-grid"><div><span>Revenue</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['revenue']??0),2).'</strong></div><div><span>Invoices</span><strong>'.number_format((int)($summary['invoices']??0)).'</strong></div><div><span>Medicines sold</span><strong>'.number_format((int)($summary['medicines']??0)).'</strong></div><div><span>Gross profit</span><strong>'.e(settings_currency($settings)).number_format((float)($summary['gross_profit']??0),2).'</strong></div><div><span>Purchases received</span><strong>'.number_format((int)($summary['purchases_received']??0)).'</strong></div><div><span>Expiry alerts</span><strong>'.number_format((int)($summary['expiry_alerts']??0)).'</strong></div></div>';$tableHeaders=[];$tableRows=[];}
elseif($type==='invoice'){echo '<div class="invoice-totals"><div><span>Subtotal</span><strong>'.e(settings_currency($settings)).number_format((float)$summary['subtotal'],2).'</strong></div><div><span>Discount</span><strong>'.e(settings_currency($settings)).number_format((float)$summary['discount'],2).'</strong></div><div><span>Tax</span><strong>'.e(settings_currency($settings)).number_format((float)$summary['tax'],2).'</strong></div><div class="grand"><span>Grand Total</span><strong>'.e(settings_currency($settings)).number_format((float)$summary['total'],2).'</strong></div><div><span>Amount Paid</span><strong>'.e(settings_currency($settings)).number_format((float)$summary['amount_paid'],2).'</strong></div><div><span>Balance / Change</span><strong>'.e(settings_currency($settings)).number_format(abs((float)$summary['change_amount']),2).' ('.($summary['change_amount']>=0?'Change':'Balance').')</strong></div></div>'; $tableHeaders=['Medicine','Strength','Batch','Expiry','Qty','Unit Price','Discount','Line Total'];foreach($rows as$r){$tableRows[]=[$r['brand_name'],$r['strength']??$r['generic_name'],$r['batch_number'],$r['expiry_date'],$r['quantity'],number_format((float)$r['unit_price'],2),'Included',number_format((float)$r['line_total'],2)];}}
?>
<?php if($tableHeaders):?><div class="document-table-wrap"><table class="document-table"><thead><tr><?php foreach($tableHeaders as$header):?><th><?=e($header)?></th><?php endforeach?></tr></thead><tbody><?php if($tableRows):foreach($tableRows as$row):?><tr><?php foreach($row as$cell):?><td><?=e((string)$cell)?></td><?php endforeach?></tr><?php endforeach;else:?><tr><td colspan="<?=count($tableHeaders)?>" class="no-data">No records found for the selected period and filters.</td></tr><?php endif?></tbody></table></div><?php endif;?>
<div class="authorization"><div><span>Prepared by</span><strong><?=e($_SESSION['name']??'Authorized User')?></strong><div class="signature-line"></div></div><div><span>Authorized signature</span><strong>Pharmacist / Administrator</strong><div class="signature-line"></div></div></div>
<footer class="document-footer"><span><?=report_value($settings['pharmacy_name'])?> | <?=report_value($settings['pharmacy_phone'])?> | <?=report_value($settings['pharmacy_address'])?></span><span>Confidential official pharmacy record • Page <span class="page-number"></span></span></footer>
</article>
</body></html>
<?php
function settings_currency(array $settings): string
{
    $currency=trim((string)($settings['currency']??'PKR'));
    return $currency ? $currency.' ' : '';
}
