<?php
declare(strict_types=1);
// Offline test tool. Never loaded from a web route.
if(PHP_SAPI!=='cli')exit(77);

require_once __DIR__.'/../tests/support/PdfPacket.php';
require_once __DIR__.'/../tests/support/PdfOrder.php';

function pdfRequire(bool $valid,string $message):void {
    if(!$valid)throw new RuntimeException($message);
}

function pdfManual(array $files,string $review,array $pageCounts):array {
    $csv=fopen($review,'rb');
    $header=fgetcsv($csv,0,',','"','');
    pdfRequire(is_array($header)&&count($header)===9&&array_slice($header,2,3)===['SHA256','Вид','Диктор'],'Invalid review columns');
    $todo=['visual'=>[],'reader'=>[],'stale'=>[],'failed'=>[]];
    $seen=[];
    while(($row=fgetcsv($csv,0,',','"',''))!==false){
        pdfRequire(count($row)===9,'Invalid review row');
        [$name,$pages,$hash,$visual,$reader,$device,$page,$result,$person]=$row;
        pdfRequire(isset($files[$name])&&!isset($seen[$name])&&ctype_digit($pages)&&(int)$pages>0,'Unexpected review file');
        $seen[$name]=true;
        foreach([$visual,$reader] as $state)pdfRequire(in_array($state,['PASS','FAIL','PENDING'],true),'Invalid review status');
        if(!hash_equals($files[$name],$hash)){
            $todo['stale'][]=$name;
            $visual=$reader='PENDING';
        }else pdfRequire(($pageCounts[$name]??null)===(int)$pages,'Wrong reviewed page count for '.$name);
        foreach(['visual'=>$visual,'reader'=>$reader] as $field=>$state){
            if($state==='FAIL'&&!in_array($name,$todo['failed'],true))$todo['failed'][]=$name;
            if($state!=='PASS'||trim($person)===''||trim($device)===''||trim($result)==='')$todo[$field][]=$name;
        }
    }
    fclose($csv);
    foreach(array_diff_key($files,$seen) as $name=>$_){
        $todo['visual'][]=$name;
        $todo['reader'][]=$name;
    }
    return $todo;
}

function pdfMachine(string $xml,array $files):array {
    $doc=new DOMDocument();
    pdfRequire(!str_contains($xml,'<!DOCTYPE')&&$doc->loadXML($xml,LIBXML_NONET),'Invalid validator output');
    $xp=new DOMXPath($doc);
    $seen=[];$metadata=[];
    foreach($xp->query('/report/jobs/job') as $job){
        $name=basename($xp->evaluate('string(item/name)',$job));
        $reports=$xp->query('validationReport',$job);
        pdfRequire(isset($files[$name])&&!isset($seen[$name])&&$reports->length===1,'Unexpected validation job');
        $seen[$name]=true;
        $r=$reports->item(0);
        pdfRequire($r->getAttribute('jobEndStatus')==='normal'&&$r->getAttribute('profileName')==='PDF/UA-1 validation profile','Wrong profile or incomplete job');
        pdfRequire($xp->query('details',$r)->length===1,'Invalid validation details');
        $failed=$xp->query('details/rule[@status="failed"]',$r);
        $count=$xp->evaluate('string(details/@failedRules)',$r);
        pdfRequire($count===(string)$failed->length,'Invalid failed rule count');
        if($r->getAttribute('isCompliant')==='true'&&$count==='0')continue;
        $rule=$failed->item(0);
        pdfRequire($r->getAttribute('isCompliant')==='false'&&$count==='1'&&
            $rule->getAttribute('specification')==='ISO 14289-1:2014'&&$rule->getAttribute('clause')==='5'&&
            $rule->getAttribute('testNumber')==='1'&&$xp->evaluate('string(test)',$rule)==='containsPDFUAIdentification == true',
            'Unexpected PDF/UA failure in '.$name);
        $metadata[]=$name;
    }
    pdfRequire(count($seen)===count($files)&&count($seen)>0,'Incomplete PDF/UA run');
    return $metadata;
}

if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
try{
    $root=realpath($argv[1]??'');
    $bin=getenv('VERAPDF_BIN');
    pdfRequire(isset($argv[1])&&$root!==false&&$bin&&is_executable($bin),'Require a test packet directory and VERAPDF_BIN');
    $status=[];$blocked=false;
    foreach(['catalog'=>125,'extra'=>36] as $key=>$target){
        $dir=$root.'/'.$key;
        $paths=glob($dir.'/*.pdf');
        pdfRequire(count($paths)===$target,'Incomplete '.$key);
        pdfCheckPacket($key,$paths);
        $files=[];$pageCounts=[];
        foreach($paths as $file){
            pdfRequire(!is_link($file)&&preg_match('/^(en|ru|uk|ua)-[a-z0-9_-]+\.pdf$/D',basename($file))===1,'Unexpected PDF filename');
            $files[basename($file)]=hash_file('sha256',$file);
            pdfRequire(preg_match('/^Pages:\s+([1-9][0-9]*)$/m',pdfRead('pdfinfo',$file),$matches)===1,'Missing PDF page count');
            $pageCounts[basename($file)]=(int)$matches[1];
        }
        $review=isset($argv[2])?$argv[2].'/'.$key.'/review.csv':$dir.'/review.csv';
        $todo=pdfManual($files,$review,$pageCounts);
        $process=proc_open([$bin,'--flavour','ua1','--format','xml',...$paths],[['file','/dev/null','r'],['pipe','w'],STDERR],$pipes);
        pdfRequire(is_resource($process),'Validator unavailable');
        $xml=stream_get_contents($pipes[1]);fclose($pipes[1]);
        $exit=proc_close($process);
        $todo['missing_declaration']=pdfMachine($xml,$files);
        pdfRequire($exit===0||($exit===1&&$todo['missing_declaration']!==[]),'Validator error '.$exit);
        foreach($paths as $file)pdfRequire(hash_file('sha256',$file)===$files[basename($file)],'Changed during validation');
        $status[$key]=['files'=>$target,'remaining'=>array_map('count',$todo),'tasks'=>$todo];
        $blocked=$blocked||array_sum($status[$key]['remaining'])>0;
    }
    echo json_encode(['status'=>$blocked?'BLOCKED':'PASS','profiles'=>$status],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT),"\n";
    exit($blocked?2:0);
}catch(Throwable $e){
    fwrite(STDERR,$e->getMessage()."\n");exit(1);
}
