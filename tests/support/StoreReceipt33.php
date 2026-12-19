<?php
declare(strict_types=1);
/** Disposable connection only. Measure persistence and replay, without sending enquiries. */
function storeReceipt33(PDO $db,array $d):array {
 $db->exec('CREATE TEMPORARY TABLE store_flow33 (receipt INT AUTO_INCREMENT PRIMARY KEY, request_id VARCHAR(80) NOT NULL UNIQUE, sku VARCHAR(80), quantity INT) ENGINE=InnoDB');
 $insert=$db->prepare('INSERT INTO store_flow33(request_id,sku,quantity) VALUES(?,?,?)');
 $select=$db->prepare('SELECT receipt,sku,quantity FROM store_flow33 WHERE request_id=?');
 foreach(['registration','quote','lead'] as $key){
  $log=&$d['schema_review']['journeys'][$key];
  $request=$log['request'];
  foreach([0,1,2] as $i){
   $db->beginTransaction();
   try{
    $insert->execute([$request,$log['sku']??null,$log['quantity']??null]);
    if($i===0){$db->rollBack();$status=422;}
    else{$db->commit();$status=201;}
   }catch(PDOException $e){
    $db->rollBack();
    if($i!==2||($e->errorInfo[1]??null)!==1062)throw $e;
    $status=409;
   }
   $select->execute([$request]);$rows=$select->fetchAll(PDO::FETCH_ASSOC);
   $total=count($rows);$receipt=(string)($rows[0]['receipt']??'');
   $log['steps'][$i]=compact('request','status','total','receipt');
   if($status!==[422,201,409][$i]||$total!==[0,1,1][$i])throw new RuntimeException($key.' storage');
  }
  if($key==='quote'){
   $log['received_sku']=$rows[0]['sku'];
   $log['received_quantity']=(int)$rows[0]['quantity'];
  }
  unset($log);
  fwrite(STDERR,"PASS MySQL $key rollback insert replay\n");
 }
 $db->exec('DROP TEMPORARY TABLE store_flow33');
 return $d;
}
