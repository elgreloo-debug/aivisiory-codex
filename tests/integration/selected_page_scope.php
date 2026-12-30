<?php
declare(strict_types=1);
// One project, two product variants. Selecting one must never relabel the other.
use AIVisiory\ServiceWorkbench\Store;
require_once __DIR__.'/../../scripts/assert_disposable_mysql_v228.php';
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
require_once __DIR__.'/../../src/ServiceWorkbench/Store.php';
$f=new LargeDatasetFixture();
$db=$f->db; $t=$f->tenant; $u=$f->user; $p=$f->projects[0];
$input=json_decode(file_get_contents(__DIR__.'/../fixtures/service_inputs_v276.json'),true,64,JSON_THROW_ON_ERROR)['inputs'];
$a='https://large.example/catalog/item?variant=A';
$b='https://large.example/catalog/item?variant=a';
$failed=[];$count=0;
$check=static function(bool $ok,string $case)use(&$failed,&$count):void{
    $count++;
    if(!$ok)$failed[]=$case;
};
$save=static fn(string $service,array $data,?int $urlId)=>Store::save(
    $db,$t,$u,$p,$service,$data,bin2hex(random_bytes(16)),'en',$urlId
)['report_id'];
$get=static fn(int $id)=>Store::get($db,$t,$u,$p,$id)['result'];
try{
    $ids=[];
    foreach([$a,$b] as $url){
        $db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)')
            ->execute([$t,$p,$url,hash('sha256',$url,true)]);
        $ids[]=(int)$db->lastInsertId();
    }
    [$first,$second]=$ids;
    $reference=$save('page_seo',$input['page_seo'],$first);
    $check($get($reference)['url']===$a,'exact path and query');
    $deny=static function(string $service,array $data,string $error='SELECTED_PAGE_MISMATCH')use($save,$first,$db,$t,$check):void{
        $total=static fn()=>(int)$db->query("SELECT COUNT(*) FROM service_runs WHERE tenant_id=$t")->fetchColumn();
        $n=$total();$denied=false;
        try{$save($service,$data,$first);}
        catch(InvalidArgumentException $e){$denied=$e->getMessage()===$error;}
        $check($denied && !$db->inTransaction() && $total()===$n,$service.' mismatch refused without writes');
    };
    for($i=0;$i<21;$i++)$other=$save('mobile',$input['mobile'],$second);
    $one=$get($save('history',[],$first));
    $check($one['url']===$a && $one['scope']==='SELECTED_SUPPLIED_PAGE','selected history result identity');
    $records=$one['detail']['records'];
    $check(array_map('intval',array_column($records,'id'))===[$reference],'filter history before LIMIT');
    $projectHistory=$get($save('history',[],null));
    $check($projectHistory['url']===null && $projectHistory['scope']==='SUPPLIED_DATASET','project history has no page');
    $all=$projectHistory['detail']['records'];
    $check(count($all)===20 && in_array($other,array_map('intval',array_column($all,'id')),true),'project history');
    foreach(['reports','seo_copilot'] as $service){
        $deny($service,['report_id'=>$other]);
        $linked=$get($save($service,['report_id'=>$reference],$first));
        $check($linked['url']===$a && $linked['scope']==='SELECTED_SUPPLIED_PAGE',$service.' keeps source page');
    }
    foreach(['gsc','gsc_queries','ga4'] as $service){
        $data=$input[$service]; $row=$data['rows'][0];
        $data['rows']=[['url'=>$a]+$row,['url'=>$b]+$row];
        $deny($service,$data+['factor_context'=>[]],'INVALID_SOURCE_CONTEXT');
        $check(count($get($save($service,$data,null))['detail']['rows'])===2,$service.' project dataset');
        array_pop($data['rows']);
        $check($get($save($service,$data+['factor_context'=>[]],$first))['url']===$a,$service.' correct page');
    }
    $links=$input['backlinks']; $links['target_url']=$b;
    foreach($links['rows'] as &$row)$row['target_url']=$b;
    unset($row);
    $links['factor_context']=[];
    $deny('backlinks',$links,'INVALID_SOURCE_CONTEXT');
    $check($save('backlinks',$links,$second)>0,'external referring page allowed');
    $input['competitor_analysis']['pages'][0]['url']=$a;
    $multi=$save('competitor_analysis',$input['competitor_analysis'],$first);
    $check($get($multi)['url']===null,'multi-page comparison retained');
    $check($get($save('reports',['report_id'=>$multi],$first))['url']===null,'dataset export keeps its original scope');
    if($failed)throw new RuntimeException(implode(', ',$failed));
    echo "PASS $count selected-page checks\n";
}finally{
    if($db->inTransaction())$db->rollBack();
    foreach(['service_alerts','service_runs','project_urls'] as $table)
        $db->prepare("DELETE FROM $table WHERE project_id=? AND tenant_id=?")->execute([$p,$t]);
    $f->cleanup();
}
