<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'
    ||getenv('DASHBOARD_ADDRESS')!=='127.0.0.1:18235')exit(77);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;

$f=new LargeDatasetFixture();
$db=$f->db;
try{
    require_once __DIR__.'/../../src/Seo/SchemaValues.php';
    $cases=[];
    $url='https://example.org/page';
    $pages=[['url'=>$url,'keywords'=>['B']],['url'=>'https://a.example/','keywords'=>['b','C','c','07']],['url'=>'https://b.example/','keywords'=>['C','7']]];
    $observations=[];
    foreach([90,100,20,50,0] as $i=>$ms)$observations[]=['url'=>$url,'at'=>"2026-01-01T00:00:0{$i}Z",'status'=>200,'response_ms'=>$ms,'sample_kind'=>$i===4?'field':'lab'];
    $capture=['url'=>$url,'html'=>'<html><body>Tea</body></html>','page_capture'=>compact('url','observations')];
    foreach(['en','ru','ua'] as $lang){
     foreach([true,false] as $before){
      $nodes=[
   ['@type'=>'Product','name'=>'Tea','description'=>'Black tea','image'=>$before?'':'/tea.jpg'],
   ['@type'=>'LocalBusiness','name'=>'Shop',
    'address'=>['@type'=>'PostalAddress','addressLocality'=>$before?' ':'Kyiv'],
    'openingHours'=>$before?'Mo 30:00-17:00':'Mo 09:00-17:00',
    'additionalType'=>$before?'???':'https://schema.org/Store'],
   ['@type'=>'Offer','price'=>12,'priceCurrency'=>$before?'ZZZ':'UAH']
  ];
  $html='<html><head><script type="application/ld+json">'.json_encode(['@graph'=>$nodes],JSON_THROW_ON_ERROR).'</script></head><body>Shop</body></html>';
      $cases[]=['service'=>'schema','lang'=>$lang,'before'=>$before,'data'=>compact('html','url'),
          'ids'=>['G30','H13','N04','N05','N06','N12'],
          'advice'=>array_values(\AIVisiory\Seo\SchemaValues::texts($lang))];
      $input=['pages'=>$pages,'start'=>'2026-01-01','end'=>'2026-01-10'];
      if(!$before)$input['pages'][0]['keywords']=['B','c','7','07'];
      foreach(['content_gaps'=>['B27','J07'],'competitor_analysis'=>['J08'],'page_seo'=>['C22']] as $service=>$ids){
       $data=$service==='page_seo'?$capture:$input;
       if(!$before&&$service==='page_seo')$data['page_capture']['observations'][0]['response_ms']=25;
       $cases[]=compact('service','lang','ids','data','before');
      }
     }
    }
    putenv('COMPARISONS='.json_encode($cases,JSON_THROW_ON_ERROR));
    $db->prepare("UPDATE projects SET hostname=? WHERE id=? AND tenant_id=?")->execute(["example.org",$f->projects[0],$f->tenant]);
    $db->prepare("INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)")->execute([$f->tenant,$f->projects[0],$url,hash("sha256",$url,true)]);
    ob_start();
    session_start(Security::sessionOptions(false));
    $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$f->user,'authenticated_at'=>time(),
        'last_seen_at'=>time(),'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32))];
    putenv('SID='.session_id());
    session_write_close();
    putenv('PROJECT='.$f->projects[0]);
    passthru('node tests/integration/comparison_ui.cjs',$exit);
    if($exit!==0)throw new RuntimeException('browser checks');
}finally{
    if(session_id()!==''){session_start(Security::sessionOptions(false));$_SESSION=[];session_destroy();}
    $db->prepare("DELETE FROM service_runs WHERE tenant_id=?")->execute([$f->tenant]);
    $db->prepare("DELETE FROM project_urls WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
