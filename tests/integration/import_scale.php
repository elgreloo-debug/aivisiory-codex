<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/ServiceWorkbench/LargeImportFile.php';
require_once __DIR__.'/../../src/ServiceWorkbench/NativeLargeImportFile.php';
use AIVisiory\ServiceWorkbench\{LargeImportFile,NativeLargeImportFile};
if(getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES'||getenv('AIVISIORY_PILOT_LIMITS')!=='NO')exit(77);
function verifyScale(bool $ok,string $label):void {if(!$ok)throw new RuntimeException($label);}
$meta=['start'=>'2026-01-01','end'=>'2026-01-02'];
$dir=sys_get_temp_dir().'/import-scale-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try{
    if(!in_array($argv[1]??'',['native','canonical'],true))exit(2);
    $native=$argv[1]==='native';
    $count=$native?50000:1000000;
    $file="$dir/rows.json";
    $header=['provider'=>'google_gsc','period'=>$meta,'request_context'=>['property'=>'sc-domain:example.org','timezone'=>'UTC','dimensions'=>['date','query','page'],'filters'=>[],'sampled'=>false,'complete'=>true]];
    file_put_contents("$dir/meta.json",json_encode($meta));
    $fp=fopen($file,'wb');
    fwrite($fp,$native?substr(json_encode($header),0,-1).',"response":{"rows":[':'[');
    $end=$native?']}}':']';
    for($i=0;$i<$count;$i++){
        $row=($native?['keys'=>['2026-01-01',"q$i",'https://example.org/']]:
            ['date'=>'2026-01-01','query'=>"q$i",'url'=>'https://example.org/','device'=>'all','country'=>'all'])
            +['clicks'=>1,'impressions'=>10,'position'=>1.25];
        fwrite($fp,($i?',':'').json_encode($row,JSON_THROW_ON_ERROR));
    }
    fwrite($fp,$end);
    fclose($fp);
    $reader=$native?NativeLargeImportFile::class:LargeImportFile::class;
    if(getenv('READER_ONLY')==='YES'){
        $result=$reader::inspect($file,'gsc',$meta);
        verifyScale($result['rows']===$count&&$result['sha256']===hash_file('sha256',$file),'reader');
    }else{
        $f=new LargeDatasetFixture();
        $cmd=[PHP_BINARY,'-d','memory_limit=128M','scripts/import_large_dataset.php',"--file=$file",'--service=gsc',"--metadata=$dir/meta.json",
            "--tenant=$f->tenant","--user=$f->user",'--project='.$f->projects[0],'--key='.bin2hex(random_bytes(16))];
        $proc=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['file',"$dir/output",'w'],2=>['file',"$dir/progress",'w']],$pipes,dirname(__DIR__,2));
        $rc=proc_close($proc);
        if($rc!==0)throw new RuntimeException(substr(file_get_contents("$dir/progress"),-190));
        $result=json_decode(file_get_contents("$dir/output"),true,64,JSON_THROW_ON_ERROR);
        verifyScale($result['state']==='COMPLETED'&&$result['rows']===$count&&$result['metrics']['clicks']===$count&&$result['metrics']['impressions']===$count*10,'totals');
        $q=$f->db->prepare('SELECT COUNT(*) AS n,MIN(row_no) AS lo,MAX(row_no) AS hi FROM large_dataset_rows WHERE dataset_id=?');
        $q->execute([$result['id']]);$stats=$q->fetch();
        verifyScale((int)$stats['n']===$count&&(int)$stats['lo']===1&&(int)$stats['hi']===$count,'stored range');
        $disk=$f->db->query("SELECT SUM(data_length+index_length) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE 'large_dataset%'")->fetchColumn();
        echo "PASS stored $count rows, total clicks and impressions, estimated table bytes $disk\n";
    }
    $bytes=filesize($file);
    $fp=fopen($file,'r+b');fseek($fp,-strlen($end),SEEK_END);fwrite($fp,','.json_encode($row).$end);fclose($fp);
    try{$reader::inspect($file,'gsc',$meta);throw new RuntimeException('accepted overflow');}
    catch(InvalidArgumentException $e){verifyScale($e->getMessage()===($native?'IMPORT_TOTAL_LIMIT':'LARGE_TOTAL_LIMIT'),$e->getMessage());}
    echo "PASS $argv[1] $count and limit+1, input bytes $bytes\n";
}finally{
    if(isset($f))$f->cleanup();
    foreach(glob("$dir/*") as $path)unlink($path);
    rmdir($dir);
}
