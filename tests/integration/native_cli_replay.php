<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/NativeLargeImportFile.php';
use AIVisiory\ServiceWorkbench\{LargeDataset as Dataset,NativeLargeImportFile as Reader};

if (getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
function ensureImport(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
}
$dir=sys_get_temp_dir().'/native-replay-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
$period=['start'=>'2026-10-01','end'=>'2026-10-31'];
try {
    foreach (['gsc','ga4'] as $service) {
        $f=new LargeDatasetFixture();
        $args=[$f->db,$f->tenant,$f->user,$f->projects[0]];
        $ga=$service==='ga4';
        $meta=$period+($ga?['currency'=>'KWD']:[]);
        $context=['timezone'=>'Europe/Kyiv','sampled'=>false,'complete'=>true];
        $source=['provider'=>'google_'.$service,'period'=>$period,'request_context'=>$context+($ga
            ? ['property'=>'properties/123']
            : ['property'=>'sc-domain:example.org','dimensions'=>['date','query','page']])];
        $source['response']=$ga ? [
            'dimensionHeaders'=>[['name'=>'date'],['name'=>'pageLocation'],['name'=>'sessionDefaultChannelGroup']],
            'metricHeaders'=>[['name'=>'sessions'],['name'=>'keyEvents'],['name'=>'totalRevenue'],['name'=>'sessionsWithKeyEvents']],
            'metadata'=>['currencyCode'=>'KWD','timeZone'=>'Europe/Kyiv']] : [];
        $row=$ga ? ['dimensionValues'=>[['value'=>'20261020'],['value'=>'https://example.org/a'],['value'=>'organic_search']],
            'metricValues'=>[['value'=>'10'],['value'=>'2'],['value'=>'1.234'],['value'=>'1']]]
            : ['keys'=>['2026-10-20','query','https://example.org/a'],'clicks'=>1,'impressions'=>10,'position'=>1.25];
        $source['response']['rowCount']=1101;
        $source['response']['rows']=array_fill(0,1101,$row);
        for ($i=0;$i<1101;$i++) {
            if ($ga) $source["response"]["rows"][$i]["dimensionValues"][1]["value"].=$i;
            else $source["response"]["rows"][$i]["keys"][1].=$i;
        }
        $file="$dir/source.json";
        file_put_contents("$dir/meta.json",json_encode($meta,JSON_THROW_ON_ERROR));
        $key=bin2hex(random_bytes(16));
        $run=static function(string $input,bool $success) use ($f,$file,$dir,&$key,$service) {
            file_put_contents($file,$input);
            $cmd=[PHP_BINARY,'-d','memory_limit=32M','scripts/import_large_dataset.php',"--file=$file",
                "--service=$service","--metadata=$dir/meta.json","--tenant=$f->tenant","--user=$f->user",
                '--project='.$f->projects[0],"--key=$key"];
            $proc=proc_open($cmd,[['file','/dev/null','r'],['file',"$dir/out",'w'],['file',"$dir/error",'w']],$pipes);
            $code=proc_close($proc);
            $err=trim(file_get_contents("$dir/error"));
            $out=file_get_contents("$dir/out");
            ensureImport($success ? $code===0 : ($code===1 && $out==='' && preg_match('/^[A-Z_0-9]+$/D',$err)),
                "$service unexpected exit $code $err");
            return $success ? json_decode($out,true,64,JSON_THROW_ON_ERROR) : $err;
        };
        $valid=json_encode($source,JSON_THROW_ON_ERROR);
        // Provider errors may follow otherwise valid rows at the end of a streamed file.
        $failed=$source;
        $failed['response']['error']=['code'=>429,'message'=>'private marker'];
        ensureImport($run(json_encode($failed,JSON_THROW_ON_ERROR),false)==='INVALID_NATIVE_RESPONSE',
            "$service provider failure must reject the entire file");
        unset($failed);
        ensureImport(Dataset::listing(...$args)['items']===[],"$service failed response persisted");
        $run(substr($valid,0,-2),false);
        $duplicate=$source;
        $duplicate['response']['rows'][1100]=$duplicate['response']['rows'][0];
        ensureImport($run(json_encode($duplicate,JSON_THROW_ON_ERROR),false)==='DUPLICATE_LARGE_ROW','cross-chunk duplicate');
        if ($ga) $source['response']['rows'][1100]['metricValues'][2]['value']='1.2345';
        else $source['response']['rows'][1100]['clicks']=-1;
        $reason=$run(json_encode($source,JSON_THROW_ON_ERROR),false);
        // The feature gate must still apply before any import writes.
        ensureImport($reason===($ga?'MONEY_PRECISION_LOSS':'INVALID_NATIVE_INTEGER'),"$service invalid final value");
        putenv('AIVISIORY_LARGE_DATASET_ENABLED=NO');
        try {
            ensureImport($run($valid,false)==='LARGE_DATASET_DISABLED','feature flag');
        } finally {
            putenv('AIVISIORY_LARGE_DATASET_ENABLED=YES');
        }
        $active=Dataset::listing(...$args)['items'];
        ensureImport(!$active,"$service $reason left ".count($active)." dataset(s) after malformed last row");
        file_put_contents($file,$valid);
        $manifest=Reader::inspect($file,$service,$meta);
        $state=Dataset::create(...[...$args,$service,$manifest['metadata_input'],$manifest['sha256'],$key]);
        $chunks=Reader::chunks($file,$manifest);
        Dataset::appendNative(...[...$args,$state['id'],0,$chunks->current()]);
        unset($chunks);
        $summary=$run($valid,true);
        ensureImport($summary['id']===$state['id'] && $summary['state']==='COMPLETED' &&
            $summary['rows']===1101 && $summary['source_sha256']===hash('sha256',$valid),'resume');
        $metrics=$summary['metrics'];
        ensureImport($ga ? ($metrics['revenue_cents']===1234*1101 && $metrics['sessions']===11010 &&
            $metrics['conversion_rate']===0.1) : ($metrics['clicks']===1101 && $metrics['impressions']===11010 &&
            $metrics['position']===1.25),'totals');
        ensureImport($summary===$run($valid,true),'replay changed summary');
        ensureImport($run($valid."\n",false)==='LARGE_REPLAY_CONFLICT','modified source');
        $q=$f->db->prepare('SELECT COUNT(*),COUNT(DISTINCT row_no) FROM large_dataset_rows WHERE dataset_id=?');
        $q->execute([$state['id']]);
        ensureImport(array_map('intval',$q->fetch(PDO::FETCH_NUM))===[1101,1101],'duplicates');
        $factors=Dataset::factors(...[...$args,$state['id']])['factors'];
        foreach ($ga?['H25','H27','H31','O13']:['K01','K02','K03','K04'] as $id) {
            $item=$factors[$id];
            ensureImport($item['status']==='OBSERVED' && $item['evidence']['rows']===1101 &&
                $item['evidence']['source_sha256']===hash('sha256',$valid),"$id evidence");
        }
        $expected=$ga ? ['H25'=>['session_conversion_rate',0.1],'H27'=>['revenue_minor_units_per_session',123.4],
            'H31'=>['revenue_cents',1358634],'O13'=>['revenue_cents',1358634]]
            : ['K01'=>['impressions',11010],'K02'=>['clicks',1101],'K03'=>['ctr',0.1],'K04'=>['position',1.25]];
        ensureImport(count($factors)===4,'unsupported factors');
        foreach ($expected as $id=>[$field,$value]) {
            $item=$factors[$id];
            $advice=$item['recommendation'];
            ensureImport($item['evidence'][$field]===$value && $item['evidence']['dataset_id']===$state['id']
                && $item['evidence']['provider_independently_verified']===false && $item['certified']===false
                && $advice['claim']==='OBSERVATION_ONLY' && $advice['type']==='VERIFY_CONTEXT'
                && $advice['data_source']==='USER_IMPORTED_DATA' && str_contains($advice['text'],$item['name']),"$id metric and recommendation");
        }
        // A zero denominator must not look like measured zero performance.
        $oldKey=$key;
        $key=bin2hex(random_bytes(16));
        foreach ($source['response']['rows'] as &$r) {
            if ($ga) $r['metricValues']=array_fill(0,4,['value'=>'0']);
            else $r['clicks']=$r['impressions']=0;
        }
        unset($r);
        $empty=$run(json_encode($source,JSON_THROW_ON_ERROR),true);
        $missing=Dataset::factors(...[...$args,$empty['id']])['factors'];
        foreach ($ga?['H25','H27']:['K03','K04'] as $id) {
            ensureImport($missing[$id]['status']==='NOT_MEASURED' &&
                $missing[$id]['recommendation']['type']==='COLLECT_EVIDENCE' &&
                array_key_exists($expected[$id][0],$missing[$id]['evidence']) &&
                $missing[$id]['evidence'][$expected[$id][0]]===null,"$id missing denominator");
        }
        ensureImport($run($valid,false)==='LARGE_REPLAY_CONFLICT','changed request');
        $key=bin2hex(random_bytes(16));
        ensureImport($run($valid,false)==='LARGE_USER_QUOTA','quota');
        $key=$oldKey;
        ensureImport($run($valid,true)===$summary,'replay at quota');
        // Revoke access after a successful replay.
        $f->db->prepare('DELETE FROM project_memberships WHERE project_id=? AND user_id=?')->execute([$args[3],$f->user]);
        $denial=$run($valid,false);
        ensureImport($denial==='FORBIDDEN',"unexpected permission response $denial");
        echo "PASS $service preflight ($reason), resume, replay, conflict, 1101 unique rows, 4 factors, zero denominators, quotas and revocation\n";
        $f->cleanup();
        unset($f);
    }
} finally {
    if(isset($f)) $f->cleanup();
    foreach(glob("$dir/*") as $path) unlink($path);
    rmdir($dir);
}
