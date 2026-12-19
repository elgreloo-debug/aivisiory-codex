<?php
declare(strict_types=1);
use AIVisiory\Seo\StoreExportPreflight;
require_once __DIR__.'/../Eight33.php';

// Re-sign the synthetic bytes to exercise business checks past integrity validation.
$probe=static function(string $id,string $change):string {
    $set=eight33(7)['reference_after']['schema_review']['exports'][$id];
    $m=$set['manifest'];
    $data=json_decode($set['json'],true,512,JSON_THROW_ON_ERROR);
    $now=strtotime('2026-01-04T00:00:00Z');
    $m['captured_at']=$data['captured_at']=gmdate('Y-m-d\TH:i:s\Z',$now-10);
    if($id==='M11')$m['price']=$data['rows'][0]['price']='12.00';
    if($change==='variant')$data['rows'][0]['variant']='blue';
    if($change==='warehouse')$data['rows'][0]['warehouse']='east';
    if($change==='retry')$data['rows'][]=$data['rows'][3];
    $bytes=json_encode($data,JSON_THROW_ON_ERROR);
    $m['sha256']=hash('sha256',$bytes);
    $m['row_count']=count($data['rows']);
    try {
        $r=StoreExportPreflight::check($m,$bytes,$now);
    } catch(InvalidArgumentException $e) {
        return $e->getMessage();
    }
    return $r['factor']===$id&&$r['consistent']&&!$r['provider_verified']?'consistent':'unexpected';
};
return array_fill_keys(['M11','M18','M22'],$probe);
