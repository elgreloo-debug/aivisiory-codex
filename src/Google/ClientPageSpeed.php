<?php
declare(strict_types=1);
namespace AIVisiory\Google;
use AIVisiory\Security\Security;
use AIVisiory\Platform\PlatformAuth;
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../Security.php';
require_once __DIR__.'/../Platform/PlatformAuth.php';
require_once __DIR__.'/../ServiceWorkbench/Store.php';
require_once __DIR__.'/../Dashboard/UrlIntake.php';
require_once __DIR__.'/ProjectReports.php';
require_once __DIR__.'/OfflinePageSpeed.php';

final class ClientPageSpeed {
 private array $scope;
 public function __construct(private \PDO $db,private int $tenant,private int $user,private int $project){
  $this->scope=[$tenant,$project,$user];
 }
 private function locked(\Closure $fn):mixed {
  $this->db->beginTransaction();
  try{
   Security::lockProjectAccess($this->db,$this->tenant,$this->user,$this->project,true);
   $out=$fn();$this->db->commit();return $out;
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 private function query(string $sql,array $extra=[]):\PDOStatement {
  $q=$this->db->prepare($sql.' WHERE tenant_id=? AND project_id=? AND user_id=?');
  $q->execute([...$extra,...$this->scope]);return $q;
 }
 private function aad():string{return 'pagespeed:v1:'.implode(':',$this->scope);}
 private function decrypt(string $sealed):string {
  if(strlen($sealed)<58||strlen($sealed)>156)throw new \RuntimeException('DECRYPT_FAILED');
  $key=openssl_decrypt(substr($sealed,28),'aes-256-gcm',PlatformAuth::key(),OPENSSL_RAW_DATA,
      substr($sealed,0,12),substr($sealed,12,16),$this->aad());
  if(!is_string($key)||$key==='')throw new \RuntimeException('DECRYPT_FAILED');
  return $key;
 }
 public function state():string {
  return $this->locked(function(){
   $row=$this->query('SELECT checked_at,sealed_key FROM client_pagespeed_keys')->fetch(\PDO::FETCH_ASSOC);
   if(!$row){PlatformAuth::key();return 'empty';}
   try{$this->decrypt($row['sealed_key']);}
   catch(\RuntimeException $e){
    if($e->getMessage()==='DECRYPT_FAILED')return 'unreadable';
    throw $e;
   }
   return $row['checked_at']?'verified':'saved';
  });
 }
 public function remove():void {
  $this->locked(fn()=>$this->query('DELETE FROM client_pagespeed_keys'));
 }
 public function save(#[\SensitiveParameter] string $key):void {
  if(!preg_match('/^[A-Za-z0-9_-]{30,128}$/D',$key))throw new \InvalidArgumentException('KEY_FORMAT');
  $iv=random_bytes(12);$tag='';
  $cipher=openssl_encrypt($key,'aes-256-gcm',PlatformAuth::key(),OPENSSL_RAW_DATA,$iv,$tag,$this->aad());
  if($cipher===false)throw new \RuntimeException('ENCRYPTION_FAILED');
  $this->locked(function()use($iv,$tag,$cipher){
   $q=$this->db->prepare('INSERT INTO client_pagespeed_keys(tenant_id,project_id,user_id,sealed_key)
     VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE sealed_key=?,checked_at=NULL');
   $sealed=$iv.$tag.$cipher;
   $q->execute([...$this->scope,$sealed,$sealed]);
  });
 }
 private function target(int $page):string {
  $q=$this->db->prepare('SELECT hostname FROM projects WHERE tenant_id=? AND id=?');
  $q->execute([$this->tenant,$this->project]);
  $url=ProjectReports::target($this->db,$this->tenant,$this->project,(string)$q->fetchColumn(),$page);
  if($url==='')throw new \InvalidArgumentException('INVALID_PAGE');
  return $url;
 }
 private static function fetch(string $url,string $device,#[\SensitiveParameter] string $key):array {
  $endpoint='https://www.googleapis.com/pagespeedonline/v5/runPagespeed?'.http_build_query([
   'url'=>$url,'strategy'=>$device,'category'=>'performance'], '', '&',PHP_QUERY_RFC3986);
  $ch=curl_init($endpoint);$body='';
  $options=[CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,
    CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>55,
    CURLOPT_HTTPHEADER=>['X-Goog-Api-Key: '.$key,'Accept: application/json'],
    CURLOPT_WRITEFUNCTION=>static function($c,$part)use(&$body){
     if(strlen($body)+strlen($part)>16777216)return 0;
     $body.=$part;return strlen($part);
    }];
  if(!curl_setopt_array($ch,$options)||curl_exec($ch)===false)throw new \RuntimeException('PSI_NETWORK');
  return [(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),$body];
 }
 public function run(int $page,string $device,string $lang):array {
  if(!in_array($device,['mobile','desktop'],true))throw new \InvalidArgumentException('INVALID_STRATEGY');
  [$url,$sealed,$key]=$this->locked(function()use($page){
   $url=$this->target($page);
   $row=$this->query('SELECT sealed_key,next_run>UTC_TIMESTAMP() AS busy FROM client_pagespeed_keys')->fetch(\PDO::FETCH_ASSOC);
   if(!$row)throw new \RuntimeException('NO_PERSONAL_KEY');
   if($row['busy'])throw new \RuntimeException('PSI_WAIT');
   $key=$this->decrypt($row['sealed_key']);
   $this->query('UPDATE client_pagespeed_keys SET next_run=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 60 SECOND)');
   return [$url,$row['sealed_key'],$key];
  });
  // No database locks held across Google requests. Never retry without a client action.
  [$http,$body]=self::fetch($url,$device,$key);
  if($http!==200)throw new \RuntimeException(match($http){400,401,403=>'PSI_ACCESS',429=>'PSI_QUOTA',default=>'PSI_NETWORK'});
  $result=OfflinePageSpeed::read($http,$body,$url,$device);
  if(!$result['available'])throw new \RuntimeException('PSI_UNAVAILABLE');
  return $this->locked(function()use($page,$url,$sealed,$result,$lang){
   if($this->target($page)!==$url||$this->query('SELECT sealed_key FROM client_pagespeed_keys')->fetchColumn()!==$sealed)
    throw new \RuntimeException('PSI_CHANGED');
   $saved=Store::savePageSpeedResult($this->db,$this->tenant,$this->user,$this->project,$page,$result,$lang);
   $this->query('UPDATE client_pagespeed_keys SET checked_at=UTC_TIMESTAMP()');
   return ['id'=>$saved['report_id'],'score'=>$result['score_percent'],'lab_metrics'=>$result['lab_metrics'],'device'=>$result['device'],
    'lcp'=>$result['lcp'][$result['device'].'_lab_ms']];
  });
 }
}
