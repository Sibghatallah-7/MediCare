<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
if (empty($_SESSION['user_id'])) {
    redirect('/Semester%20Project/home.php');
}
require_login();
$pdo = db();
function dashboardRevenueChartData(PDO $pdo, string $range): array
{
 $ranges = ['today','24hours','2days','week','month','6months','year','all'];
 if(!in_array($range,$ranges,true))throw new InvalidArgumentException('Invalid revenue range.');
 // Interpret MySQL's local wall-clock time in UTC so PHP's different timezone cannot shift chart buckets.
 $databaseNow=(string)$pdo->query('SELECT NOW()')->fetchColumn();
 $now=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$databaseNow,new DateTimeZone('UTC'));
 if(!$now)throw new RuntimeException('Could not read the database clock for the revenue chart.');
 $start = null;
 $granularity = 'month';
 if($range==='today'){$start=$now->setTime(0,0);$granularity='hour';}
 elseif($range==='24hours'){$start=$now->modify('-24 hours');$granularity='hour';}
 elseif($range==='2days'){$start=$now->modify('-2 days');$granularity='day';}
 elseif($range==='week'){$start=$now->modify('-7 days');$granularity='day';}
 elseif($range==='month'){$start=$now->modify('-1 month');$granularity='day';}
 elseif($range==='6months'){$start=$now->modify('-6 months');}
 elseif($range==='year'){$start=$now->modify('-1 year');}
 $bucketFormat=$granularity==='hour'?'%Y-%m-%d %H:00:00':($granularity==='day'?'%Y-%m-%d':'%Y-%m-01');
 $where="WHERE status='completed' AND created_at<=?";
 $params=[$now->format('Y-m-d H:i:s')];
 if($start!==null){$where.=' AND created_at>=?';$params[]=$start->format('Y-m-d H:i:s');}
 $statement=$pdo->prepare("SELECT DATE_FORMAT(created_at,'$bucketFormat') bucket_key,COALESCE(SUM(total),0) total FROM sales $where GROUP BY bucket_key ORDER BY bucket_key");
 $statement->execute($params);
 $rows=$statement->fetchAll();
 $totals=[];
 foreach($rows as $row)$totals[$row['bucket_key']]=(float)$row['total'];
 if($range==='all')$cursor=$rows?new DateTimeImmutable($rows[0]['bucket_key']):null;
 elseif($granularity==='hour')$cursor=$start->setTime((int)$start->format('H'),0);
 elseif($granularity==='day')$cursor=$start->setTime(0,0);
 else $cursor=$start->modify('first day of this month')->setTime(0,0);
 $last=$granularity==='hour'?$now->setTime((int)$now->format('H'),0):($granularity==='day'?$now->setTime(0,0):$now->modify('first day of this month')->setTime(0,0));
 $labels=[];$values=[];
 while($cursor!==null&&$cursor<=$last){
  if($granularity==='hour'){$key=$cursor->format('Y-m-d H:00:00');$label=$range==='today'?$cursor->format('H:00'):$cursor->format('M j H:00');$cursor=$cursor->modify('+1 hour');}
  elseif($granularity==='day'){$key=$cursor->format('Y-m-d');$label=$cursor->format('M j');$cursor=$cursor->modify('+1 day');}
  else{$key=$cursor->format('Y-m-01');$label=$cursor->format('M Y');$cursor=$cursor->modify('+1 month');}
  $labels[]=$label;$values[]=$totals[$key]??0;
 }
 return ['labels'=>$labels,'values'=>$values,'hasData'=>(bool)$rows];
}
if(isset($_GET['revenue_chart'])){
 header('Content-Type: application/json; charset=utf-8');
 header('Cache-Control: no-store');
 try{echo json_encode(dashboardRevenueChartData($pdo,(string)($_GET['range']??'')),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);}
 catch(InvalidArgumentException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}
 exit;
}
$revenueRange=(string)($_GET['range']??'6months');
if(!in_array($revenueRange,['today','24hours','2days','week','month','6months','year','all'],true))$revenueRange='6months';
$chartData=dashboardRevenueChartData($pdo,$revenueRange);
$today = date('Y-m-d');
$stats = [
 'medicines' => (int)$pdo->query("SELECT COUNT(*) FROM medicines WHERE is_active=1")->fetchColumn(),
 'patients' => (int)$pdo->query("SELECT COUNT(*) FROM patients WHERE is_active=1")->fetchColumn(),
 'sales' => (int)$pdo->query("SELECT COALESCE(SUM(total),0) FROM sales WHERE status='completed' AND DATE(created_at)='$today'")->fetchColumn(),
 'revenue' => (int)$pdo->query("SELECT COALESCE(SUM(total),0) FROM sales WHERE status='completed' AND YEAR(created_at)=YEAR(CURDATE()) AND MONTH(created_at)=MONTH(CURDATE())")->fetchColumn(),
];
$low = $pdo->query("SELECT m.id,m.brand_name,COALESCE(SUM(b.quantity),0) stock,m.reorder_level FROM medicines m LEFT JOIN medicine_batches b ON b.medicine_id=m.id AND b.expiry_date>CURDATE() WHERE m.is_active=1 GROUP BY m.id HAVING stock<m.reorder_level ORDER BY stock LIMIT 8")->fetchAll();
$expired = $pdo->query("SELECT mb.id,m.brand_name,mb.batch_number,mb.expiry_date,mb.quantity FROM medicine_batches mb JOIN medicines m ON m.id=mb.medicine_id WHERE m.is_active=1 AND mb.expiry_date<=CURDATE() AND mb.quantity>0 ORDER BY mb.expiry_date DESC LIMIT 8")->fetchAll();
$expiry = $pdo->query("SELECT m.brand_name,mb.batch_number,mb.expiry_date,mb.quantity FROM medicine_batches mb JOIN medicines m ON m.id=mb.medicine_id WHERE mb.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 60 DAY) ORDER BY mb.expiry_date LIMIT 8")->fetchAll();
$recent = $pdo->query("SELECT s.invoice_number,s.total,s.status,s.created_at,p.name patient_name FROM sales s LEFT JOIN patients p ON p.id=s.patient_id ORDER BY s.created_at DESC LIMIT 8")->fetchAll();
$chartCurrency = (string)setting($pdo, 'currency', 'PKR');
require_once __DIR__ . '/includes/layout.php';
render_header('Dashboard');
?>
<div class="page-heading"><div><p class="eyebrow">Overview</p><h1>Dashboard</h1></div><a class="btn btn-primary" href="/Semester%20Project/sales/pos.php"><i class="fa-solid fa-plus me-2"></i>New Sale</a></div>
<div class="row g-3 stat-grid">
<div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-pills"></i></div><div><span>Total Medicines</span><strong><?=number_format($stats['medicines'])?></strong></div></div></div>
<div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon teal"><i class="fa-solid fa-users"></i></div><div><span>Total Patients</span><strong><?=number_format($stats['patients'])?></strong></div></div></div>
<div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-sack-dollar"></i></div><div><span>Today's Sales</span><strong><?=money($stats['sales'])?></strong></div></div></div>
<div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-icon orange"><i class="fa-solid fa-chart-line"></i></div><div><span>Monthly Revenue</span><strong><?=money($stats['revenue'])?></strong></div></div></div>
</div>
<div class="row g-3 mt-1"><div class="col-12 col-lg-8"><div class="panel"><div class="panel-heading"><h5>Revenue Overview</h5><select class="form-select form-select-sm w-auto" id="revenueRange" aria-label="Revenue date range"><option value="today" <?=$revenueRange==='today'?'selected':''?>>Today</option><option value="24hours" <?=$revenueRange==='24hours'?'selected':''?>>Last 24 Hours</option><option value="2days" <?=$revenueRange==='2days'?'selected':''?>>Last 2 Days</option><option value="week" <?=$revenueRange==='week'?'selected':''?>>Last 1 Week</option><option value="month" <?=$revenueRange==='month'?'selected':''?>>Last 1 Month</option><option value="6months" <?=$revenueRange==='6months'?'selected':''?>>Last 6 Months</option><option value="year" <?=$revenueRange==='year'?'selected':''?>>Last 1 Year</option><option value="all" <?=$revenueRange==='all'?'selected':''?>>All</option></select></div><canvas id="revenueChart" height="110" <?=$chartData['hasData']?'':'class="d-none"'?>></canvas><p id="revenueChartEmpty" class="text-muted text-center my-3" <?=$chartData['hasData']?'hidden':''?>>No completed sales revenue to display for this period.</p></div></div>
<div class="col-12 col-lg-4"><div class="panel"><div class="panel-heading"><h5>Inventory Alerts</h5><div class="d-flex align-items-center gap-2"><span class="badge bg-danger"><?=count($expired)?> expired</span><?php if($expired):?><a class="btn btn-sm btn-outline-danger" href="/Semester%20Project/inventory/index.php?expired=1">Manage</a><?php endif?></div></div>
<?php foreach(array_slice($expired,0,3) as $r): ?><div class="alert-row"><span><i class="fa-solid fa-circle-exclamation text-danger"></i> <?=e($r['brand_name'])?><small class="d-block text-muted">Batch <?=e($r['batch_number'])?> · expired <?=e($r['expiry_date'])?></small></span><strong><?=$r['quantity']?> left</strong></div><?php endforeach; ?>
<?php foreach(array_slice($low,0,5) as $r): ?><div class="alert-row"><span><i class="fa-solid fa-circle-exclamation text-warning"></i> <?=e($r['brand_name'])?><small class="d-block text-muted"><?=$r['stock']?> left · reorder at <?=$r['reorder_level']?></small></span><a class="btn btn-sm btn-outline-primary" href="/Semester%20Project/medicines/index.php?replace_stock=<?=$r['id']?>">Manage</a></div><?php endforeach; ?>
</div></div></div>
<div class="row g-3 mt-1"><div class="col-12 col-xl-7"><div class="panel"><div class="panel-heading"><h5>Recent Transactions</h5><a href="/Semester%20Project/sales/index.php">View all</a></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Invoice</th><th>Patient</th><th>Amount</th><th>Status</th></tr></thead><tbody><?php foreach($recent as $r): ?><tr><td><strong><?=e($r['invoice_number'])?></strong></td><td><?=e($r['patient_name'] ?: 'Walk-in')?></td><td>PKR <?=money($r['total'])?></td><td><span class="status <?=e($r['status'])?>"><?=e(ucfirst($r['status']))?></span></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<div class="col-12 col-xl-5"><div class="panel"><div class="panel-heading"><h5>Upcoming Expiries</h5></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th></tr></thead><tbody><?php foreach($expiry as $r): ?><tr><td><?=e($r['brand_name'])?></td><td><?=e($r['batch_number'])?></td><td><?=e($r['expiry_date'])?></td></tr><?php endforeach; ?></tbody></table></div></div></div></div>
<script>window.dashboardChartLabels=<?=json_encode($chartData['labels'])?>;window.dashboardChartValues=<?=json_encode($chartData['values'])?>;window.dashboardChartHasData=<?=json_encode($chartData['hasData'])?>;window.dashboardChartCurrency=<?=json_encode($chartCurrency,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;</script>
<?php render_footer(); ?>
