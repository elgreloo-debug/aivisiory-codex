<?php
declare(strict_types=1);
// Independent shop simulator. No third-party accounts, events or orders.
require_once __DIR__.'/../../scripts/assert_disposable_mysql_v228.php';
require_once __DIR__.'/../../src/Db.php';
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test')exit(77);
$project=$argv[1]??'';
if(!preg_match('/^[1-9][0-9]*$/D',$project))exit(64);
$db=AIVisiory\Infrastructure\Db::connect();
$db->exec("CREATE TEMPORARY TABLE trial_products(sku varchar(40) PRIMARY KEY,price decimal(12,2),currency char(3))");
$db->exec("INSERT INTO trial_products VALUES ('AX-108','1580.50','UAH'),('AX-109','1830.00','UAH')");
$db->exec("CREATE TEMPORARY TABLE trial_movements(sku varchar(40),location varchar(30),delta int)");
$db->exec("INSERT INTO trial_movements VALUES ('AX-108','kyiv',9), ('AX-108','lviv',0),('AX-109','kyiv',14)");
$db->exec('CREATE TEMPORARY TABLE trial_visits(id int PRIMARY KEY,cart int,checkout int)');
$db->exec('CREATE TEMPORARY TABLE trial_orders(id int PRIMARY KEY,visit int UNIQUE,quantity int)');
$db->exec('CREATE TEMPORARY TABLE trial_events(id int PRIMARY KEY AUTO_INCREMENT, visit int,stage varchar(20),ordered int NULL)');
$visit=$db->prepare('INSERT INTO trial_visits VALUES(?,?,?)');
$event=$db->prepare('INSERT INTO trial_events(visit,stage,ordered) VALUES(?,?,?)');
$sale=$db->prepare('INSERT INTO trial_orders VALUES(?,?,?)');
$debit=$db->prepare("INSERT INTO trial_movements VALUES ('AX-108','kyiv',?)");
$stamp=time()-60;
for($i=1;$i<=18;$i++){
    $visit->execute([$i,(int)($i<=11),(int)($i<=7)]);
    $event->execute([$i,'view',null]);
    if($i>11)continue;
    $event->execute([$i,'cart',null]);
    if($i>7)continue;
    $event->execute([$i,'checkout',null]);
    if($i>4)continue;
    $quantity=$i%2+1;
    $db->beginTransaction();
    $sale->execute([100+$i,$i,$quantity]);
    $debit->execute([-$quantity]);
    $event->execute([$i,'purchase',100+$i]);
    $db->commit();
}
$when=static fn(int $s)=>gmdate('Y-m-d\TH:i:s\Z',$s);
// Calculate expected counts from visits/orders, independently of the event sequence.
$totals=array_map('intval',$db->query('SELECT COUNT(*),SUM(cart),SUM(checkout),(SELECT COUNT(*) FROM trial_orders) FROM trial_visits')->fetch(PDO::FETCH_NUM));
$units=9-(int)$db->query('SELECT SUM(quantity) FROM trial_orders')->fetchColumn();
if($totals!==[18,11,7,4]||$units!==3)throw new RuntimeException('Unexpected store controls');
$events=[];
foreach($db->query('SELECT * FROM trial_events ORDER BY id DESC',PDO::FETCH_ASSOC) as $r){
    $row=['event'=>'event-'.$r['id'],'visit'=>'visit-'.$r['visit'],'cohort'=>'trial','stage'=>$r['stage'],'at'=>$when($stamp-600+$r['id'])];
    if($r['ordered']!==null)$row['order']='trial-order-'.$r['ordered'];
    $events[]=$row;
}
$stocks=[];
foreach($db->query('SELECT sku,location,SUM(delta) qty FROM trial_movements GROUP BY sku,location ORDER BY location DESC,sku DESC',PDO::FETCH_ASSOC) as $r)
    $stocks[]=['sku'=>$r['sku'],'warehouse'=>$r['location'],'status'=>$r['qty']>0?'InStock':'OutOfStock'];
$feed=$db->query("SELECT sku,price,currency,'uk:UA' variant FROM trial_products ORDER BY sku DESC")->fetchAll(PDO::FETCH_ASSOC);
$controls=[
    'M11'=>['sku'=>'AX-108','variant'=>'uk:UA','price'=>'1580.50','currency'=>'UAH'],
    'M18'=>['sku'=>'AX-108','warehouse'=>'kyiv','status'=>$units>0?'InStock':'OutOfStock'],
    'M22'=>['from'=>$when($stamp-600),'to'=>$when($stamp),'cohort'=>'trial','funnel'=>$totals]
];
$raw=[];$pairs=[];
foreach(['M11'=>$feed,'M18'=>$stocks,'M22'=>$events] as $id=>$rows){
    $base=['factor'=>$id,'project'=>$project,'source'=>'trial-'.$id,'page_url'=>'https://large.example/review','captured_at'=>$when($stamp)];
    $json=json_encode($base+['rows'=>$rows],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    $manifest=$base+$controls[$id]+['max_age_seconds'=>3600,'row_count'=>count($rows),'sha256'=>hash('sha256',$json)];
    $pairs[$id]=compact('manifest','json');
    $raw["$id.json"]=$json;
    $raw["$id.manifest.json"]=json_encode($manifest,JSON_THROW_ON_ERROR);
}
$native=json_encode(['store'=>true,'feed_sku'=>'AX-108','feed_price'=>'1580.50','feed_currency'=>'UAH','exports'=>['M11'=>$pairs['M11']]],JSON_THROW_ON_ERROR);
echo json_encode(['files'=>$raw,'native'=>$native,'controls'=>['units'=>$units,'counts'=>$totals]],JSON_THROW_ON_ERROR);
