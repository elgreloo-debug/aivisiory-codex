<?php
declare(strict_types=1);
require_once __DIR__.'/service.php';
require_once __DIR__."/components.php";

const PAIR_SERVICES=['H13','N04','N05','N06','N12','G30','C22','B27','J07','J08'];
const PAIR_EXPORTS=['M11','M18','M22'];
const PAIR_CATALOG='ebaed839c235e2f421a1d3ead572b2d16e9658c6f9db040824989d9c68a9db1f';

function pairCatalog():array {
    $dir=__DIR__.'/../../fixtures/local/';
    $text=str_replace("\r\n","\n",file_get_contents($dir.'factor_pairs.tsv'));
    if(hash('sha256',$text)!==PAIR_CATALOG)throw new LogicException('Descriptions changed. Review the corresponding inputs and expectations.');
    $descriptions=[];
    foreach(explode("\n",rtrim($text,"\n")) as $line){
        [$id,$first,$second]=explode("\t",$line);
        $descriptions[$id]=[$first,$second];
    }
    $inputs=json_decode(file_get_contents($dir.'factor_inputs.json'),true,32,JSON_THROW_ON_ERROR);
    $rules=(require __DIR__.'/reference.php')+(require __DIR__.'/store.php');
    if(count($descriptions)!==162 || array_keys($inputs)!==array_keys($descriptions)
        || count($rules)!==count($inputs) || array_diff_key($inputs,$rules)){
        throw new LogicException('Unmapped or unexpected ID');
    }
    foreach($inputs as $id=>$pair){
        if(!is_array($pair)||array_keys($pair)!==[0,1])throw new LogicException("Missing case for $id");
        foreach($pair as $case){
            if(!is_array($case)||array_keys($case)!==[0,1]||!is_array($case[0])||!array_is_list($case[0]))
                throw new LogicException("Bad case for $id");
        }
        if($pair[0][0]===$pair[1][0])throw new LogicException("Duplicate input $id");
    }
    return [$descriptions,$inputs,$rules];
}

function runPairChecks(array $descriptions,array $inputs,array $rules,bool $withServices):array {
    $report=['scope'=>'LOCAL_SYNTHETIC','accepted'=>false,'ci_verified'=>false,
        'catalog_sha256'=>PAIR_CATALOG,'checks'=>[],'application'=>[],'cases'=>[]];
    foreach($inputs as $id=>$pair){
        $export=in_array($id,PAIR_EXPORTS,true);
        foreach($pair as $side=>[$args,$expected]){
            $key=$id.($side?'.B':'.A');
            $row=['description'=>$descriptions[$id][$side],'type'=>$export?'EXPORT_PREFLIGHT':'REFERENCE',
                'input'=>$args,'expected'=>$expected];
            try{
                $row['actual']=$rules[$id](...$args);
                $row['status']=$row['actual']===$expected?'PASS':'FAIL';
            }catch(Throwable $e){
                $row['status']='ERROR';
                $row['error']=$e::class;
            }
            $app=['status'=>'BLOCKED','reason'=>'no_adapter'];
            if($export){
                $app=['status'=>$row['status'],'source'=>'export_preflight'];
            }elseif($id==='O17'&&class_exists(\AIVisiory\Platform\ProviderResponseNormalizer::class,false)){
                $app=probeGoogleEndpoint($args,$expected);
            }elseif(in_array($id,['O04','J06','J10'],true)&&!method_exists(\AIVisiory\Platform\DataForSeoAdapter::class,'scopedSerpFixture')){
                $app=['status'=>'BLOCKED','reason'=>'serp_scope_unavailable'];
            }elseif(isset(PAIR_PERFORMANCE[$id])&&!class_exists(\AIVisiory\Google\OfflinePageSpeed::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'pagespeed_import_unavailable'];
            }elseif(in_array($id,['H07','H32','H24','H28','O08'],true)&&!class_exists(\AIVisiory\ServiceWorkbench\OrderSnapshot::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'order_snapshot_unavailable'];
            }elseif(in_array($id,['O09','O12'],true)&&!class_exists(\AIVisiory\Analytics\FunnelEvents::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'funnel_unavailable'];
            }elseif(isset(PAIR_FUNNEL[$id])&&!class_exists(\AIVisiory\Analytics\FunnelSample::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'funnel_sample_unavailable'];
            }elseif(in_array($id,['K10','K11'],true)&&!method_exists(\AIVisiory\ServiceWorkbench\KeywordReview::class,'observation')){
                $app=['status'=>'BLOCKED','reason'=>'observation_unavailable'];
            }elseif(isset(PAIR_LAYOUT[$id])&&!class_exists(\AIVisiory\ServiceWorkbench\LayoutObservation::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'layout_unavailable'];
            }elseif(in_array($id,['P04','B29'],true)&&!method_exists(\AIVisiory\ServiceWorkbench\KeywordReview::class,'coverage')){
                $app=['status'=>'BLOCKED','reason'=>'coverage_unavailable'];
            }elseif(in_array($id,['B28','P13'],true)&&!class_exists(\AIVisiory\ServiceWorkbench\TopicLinks::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'topic_links_unavailable'];
            }elseif(isset(PAIR_INTENT[$id])&&!class_exists(\AIVisiory\ServiceWorkbench\KeywordReview::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'keyword_review_unavailable'];
            }elseif(in_array($id,['G19','O10'],true)&&!class_exists(\AIVisiory\Google\SessionTraffic::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'session_traffic_unavailable'];
            }elseif(in_array($id,['J16','K17'],true)&&!class_exists(\AIVisiory\ServiceWorkbench\KeywordDemand::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'demand_unavailable'];
            }elseif(isset(PAIR_VISIBILITY[$id])&&!class_exists(\AIVisiory\ServiceWorkbench\AIVisibilitySample::class,false)){
                $app=['status'=>'BLOCKED','reason'=>'visibility_component_unavailable'];
            }elseif($withServices&&class_exists(\AIVisiory\Seo\ObservationReview::class,false)
                &&isset(\AIVisiory\Seo\ObservationReview::FIELDS[$id])){
                try{
                    $keys=explode(' ',\AIVisiory\Seo\ObservationReview::FIELDS[$id]);
                    $result=\AIVisiory\Seo\ObservationReview::review($id,array_combine($keys,$args));
                    $app=['status'=>$result['value']===$expected?'PASS':'FAIL','source'=>'LOCAL_OBSERVATIONS',
                        'actual'=>$result['value'],'evidence'=>$result['status']];
                }catch(Throwable $e){
                    $app=['status'=>'ERROR','reason'=>$e::class];
                }
            }elseif(isset(PAIR_COMPONENTS[$id])&&$withServices){
                try{
                    $app=probeComponent($id,$args,$expected);
                }catch(Throwable $e){
                    $app=["status"=>"ERROR","reason"=>$e::class];
                }
            }elseif(in_array($id,PAIR_SERVICES,true)){
                try{
                    $app=$withServices?probeService($id,$side,$args):['status'=>'BLOCKED','reason'=>'workbench_unavailable'];
                }catch(InvalidArgumentException $e){
                    $app=$id==='C22'&&$e->getMessage()==='INVALID_HTML_INPUT'
                        ?['status'=>'BLOCKED','reason'=>'page_capture_unsupported']
                        :['status'=>'ERROR','reason'=>'rejected_input'];
                }catch(Throwable $e){
                    $app=['status'=>'ERROR','reason'=>$e::class];
                }
            }
            $row['application']=$app;
            foreach(['checks'=>$row['status'],'application'=>$app['status']] as $group=>$state)
                $report[$group][$state]=($report[$group][$state]??0)+1;
            $report['cases'][$key]=$row;
        }
    }
    return $report;
}

function pairExit(array $report,bool $strict):int {
    foreach(['checks','application','catalog'] as $group){
        if(!empty($report[$group]['FAIL'])||!empty($report[$group]['ERROR']))return 1;
    }
    return $strict&&!empty($report['application']['BLOCKED'])?2:0;
}

// Required controls in the immutable 7cf15c92 snapshot, including its ten service adapters.
// Keep these independent of newer components added to the main checkout.
const BATCH10_REQUIRED=[
    'P03','P06','P08','P11','P14','P17','B08','B31','G02','G08','G13','G23','G24',
    'H01','H15','H20','H26','J09','J11','J12','J13','J14','J19','K09','K12','K15','K16','K18',
    'O01','O02','O05','O09','O12','O14','O15','O16','O18',
];
function pairRequiredFailures(array $report,bool $batch10):array {
    $required=$batch10?[...BATCH10_REQUIRED,...PAIR_SERVICES]:[...array_keys(PAIR_COMPONENTS),'O17',...PAIR_SERVICES,...array_keys(\AIVisiory\Seo\ObservationReview::FIELDS)];
    $failed=[];
    foreach([...$required,...PAIR_EXPORTS] as $id)foreach(['A','B'] as $side){
        $key="$id.$side";
        if(($report['cases'][$key]['application']['status']??null)!=='PASS')$failed[]=$key;
    }
    return $failed;
}
