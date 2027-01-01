<?php
declare(strict_types=1);
use AIVisiory\Research\{History,Study};
require_once __DIR__.'/../../src/Research/History.php';

function scheduledFixture(LargeDatasetFixture $f):array
{
    if(PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES')
        throw new RuntimeException('Disposable database required');
    $db=$f->db;
    $scope=[$f->tenant,$f->user,$f->projects[0],'large.example'];
    $store=new History($db,...$scope);
    $study=new Study($scope[3]);
    $write=$db->prepare('INSERT INTO research_history(tenant_id,user_id,project_id,hostname,kind,request_hash,payload,created_at)
        VALUES(?,?,?,?,?,?,?,?)');
    $ids=[];
    for($i=1;$i<=43;$i++){
        $name=sprintf('sample-%02d',$i);
        $answer=['system'=>'manual','model'=>$name,'date'=>'2026-12-01','market'=>'UA','language'=>'uk','mode'=>'search',
            'prompt'=>'Bike?','text'=>'Answer '.$name,'version'=>1,'entities'=>['large.example'],'commercial'=>true,
            'recommended'=>true,'links'=>['https://large.example/a']];
        $geo=$store->save(2,$name,json_encode([$answer]),bin2hex(random_bytes(16)));
        $at=gmdate('Y-m-d H:i:s',strtotime('2026-11-01 UTC')+$i*86400);
        $metric=['version'=>$geo,'slice'=>['manual',$name,'2026-12-01','UA','uk','search'],
            'mentions'=>[$i,100],'voice'=>[$i,200],'citations'=>$i===1?[0,0]:[$i,100],'recommendations'=>[1,$i]];
        $overview=['keyword'=>$name,'at'=>$at,'sources'=>['source-'.$name.'.example',$i===1?'<b>%_</b>':'sample.example']];
        $insert=static function(int $type,array $record)use($db,$write,$scope,$at){
            $write->execute([...$scope,$type,random_bytes(32),json_encode($record,JSON_THROW_ON_ERROR),$at]);
            return (int)$db->lastInsertId();
        };
        $ids['runs'][]=$insert(4,['metrics'=>[$metric],'overviews'=>[$overview]]);
        foreach([11,13,14] as $type){
            $v=$store->saveStudy($type,$name,$study->examples($type));
            $ids[$type][]=$insert(40+$type,['metrics'=>[['version'=>$v,'count'=>$i%9,'retry'=>$i%3,'failed'=>$i===1]]]);
        }
    }
    return [$store,$ids,$insert];
}
