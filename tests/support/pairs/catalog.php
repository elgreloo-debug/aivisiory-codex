<?php
declare(strict_types=1);
use AIVisiory\Seo\CanonicalFactorCatalog;

// Test the real report boundary independently from factor-specific analyzers.
// Synthetic observations never go into a customer project or an acceptance record.
function checkPairCatalog(array &$report,array $registry):void {
    $report['catalog']=[];
    foreach($report['cases'] as $key=>&$case){
        $id=substr($key,0,3);
        $result='ERROR';
        try{
            if(!array_key_exists('actual',$case))throw new RuntimeException('No observation');
            $value=$case['actual'];
            $state=match(true){
                $value===null=>'NOT_MEASURED',
                $case['type']==='EXPORT_PREFLIGHT'&&$value!=='consistent'=>'NEEDS_REVIEW',
                default=>'OBSERVED'
            };
            $item=['factor_id'=>$id,'source'=>'USER_IMPORTED_DATA','status'=>$state,
                'evidence'=>['synthetic_case'=>$key,'value'=>$value],'limitation'=>'Synthetic control only'];
            $full=CanonicalFactorCatalog::report($registry,['factors'=>[$id=>$item]]);
            $row=$full['factors'][$id];
            $rec=$row['recommendation'];
            $ok=$row['evidence']===$item['evidence']&&$row['status']===$state&&$row['source']===$item['source']
                &&$row['certified']===false&&$full['certified']===0
                &&$full['counts']['NOT_MEASURED']===($state==='NOT_MEASURED'?349:348)
                &&$rec['recommendation_id']==='factor-recommendation-'.$id
                &&$rec['business_impact']['status']==='NOT_ESTIMATED'&&$rec['business_impact']['revenue']===null;
            $result=$ok?'PASS':'FAIL';
        }catch(Throwable $e){
            $case['catalog_error']=$e::class;
        }
        $case['catalog']=$result;
        $report['catalog'][$result]=($report['catalog'][$result]??0)+1;
    }
}
