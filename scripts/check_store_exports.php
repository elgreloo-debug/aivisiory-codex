<?php
declare(strict_types=1);
use AIVisiory\Seo\StoreExportPreflight;
use AIVisiory\Seo\StoreReferences;
if(PHP_SAPI!=='cli')exit(77);
require_once __DIR__.'/../src/ServiceWorkbench/Input.php';
require_once __DIR__.'/../src/Seo/StoreReferences.php';

// Source files may contain private identifiers. Only print counts and fixed error codes.
function storeBytes(string $path,int $limit):string {
    if(!is_file($path)||is_link($path))throw new InvalidArgumentException('missing');
    $bytes=@file_get_contents($path,false,null,0,$limit+1);
    if($bytes===false||strlen($bytes)>$limit)throw new InvalidArgumentException('size');
    return $bytes;
}
function loadStorePair(string $dir,string $id):array {
    $source="$dir/$id.json";
    if($id==='M11'){
        $matches=0;
        foreach(new DirectoryIterator($dir) as $file){
            if(!preg_match('/^(?:[a-zA-Z0-9.-]+-)?M11\.json$/D',$file->getFilename()))continue;
            if(++$matches>1)throw new InvalidArgumentException('multiple_feeds');
            $source=$file->getPathname();
        }
    }
    $json=storeBytes($source,1048576);
    $path="$dir/$id.manifest.json";
    if($id==='M11'&&!file_exists($path)&&!is_link($path)){
        // Native "M11 · JSON" download. Keep the exact original string covered by the digest.
        $d=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        $pair=$d['exports']['M11']??null;
        $m=$pair['manifest']??null;
        if(!is_array($m)||!is_string($pair['json']??null)||count($pair)!==2||
           ($d['store']??null)!==true||count($d)!==5||count($d['exports'])!==1||
           ($d['feed_sku']??null)!==($m['sku']??null)||($d['feed_price']??null)!==($m['price']??null)||
           ($d['feed_currency']??null)!==($m['currency']??null))throw new InvalidArgumentException('merchant');
        return $pair;
    }
    $manifest=json_decode(storeBytes($path,65536),true,12,JSON_THROW_ON_ERROR);
    return compact('manifest','json');
}

function prepareStoreReport(array $pairs,string $dest):void {
    $m=$pairs['M11']['manifest'];
    $stock=$pairs['M18']['manifest'];
    $project=filter_var($m['project'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$project||(string)$project!==$m['project'])throw new InvalidArgumentException('project');
    if(!isset($m['page_url']))throw new InvalidArgumentException('page_required');
    $review=['store'=>true,'feed_sku'=>$m['sku'],'feed_price'=>$m['price'],'feed_currency'=>$m['currency'],
        'stock_sku'=>$stock['sku'],'stock_status'=>$stock['status'],'funnel'=>$pairs['M22']['manifest']['funnel'],
        'exports'=>$pairs];
    StoreReferences::exports($pairs,$review,$project,$m['page_url']);
    $raw=json_encode(['schema_review'=>$review],JSON_THROW_ON_ERROR);
    if(strlen($raw)>1048576)throw new InvalidArgumentException('size');
    // Create exclusively. Never replace an earlier export, even through a symlink.
    $file=@fopen($dest,'xb');
    if(!$file)throw new InvalidArgumentException('destination');
    $ok=fwrite($file,$raw)===strlen($raw)&&fflush($file);
    if(!fclose($file)||!$ok){
        @unlink($dest);
        throw new InvalidArgumentException('write');
    }
}

umask(0077);
$dir=$argv[1]??'';
$prepare=$argc===4&&$argv[2]==='--prepare'&&$argv[3]!==''&&!str_contains($argv[3],'://');
if($dir===''||str_contains($dir,'://')||!is_dir($dir)||($argc!==2&&!$prepare)){
    fwrite(STDERR,"Usage: php scripts/check_store_exports.php PRIVATE_DIR [--prepare NEW_FILE.json]\n");exit(64);
}
$now=time();$pairs=[];$results=[];$bound=[];$reason=null;
foreach(['M11','M18','M22'] as $id){
    try{
        $pair=loadStorePair($dir,$id);
        $m=$pair['manifest'];
        if(!is_array($m)||($m['factor']??null)!==$id)throw new InvalidArgumentException('factor');
        $results[$id]=StoreExportPreflight::check($m,$pair['json'],$now);
        $pairs[$id]=$pair;
        $bound[]=$m['page_url']??null;
    }catch(Throwable $e){
        $results[$id]=['consistent'=>false,'reason'=>$e instanceof InvalidArgumentException?$e->getMessage():'invalid'];
        $reason='invalid_source';
    }
}
if(!$reason){
    $manifests=array_column($pairs,'manifest');
    if(count(array_unique(array_column($manifests,'project')))!==1)$reason='project';
    elseif($pairs['M11']['manifest']['sku']!==$pairs['M18']['manifest']['sku'])$reason='sku';
    elseif(count(array_unique($bound,SORT_STRING))!==1)$reason='page';
}
$consistent=$reason===null;
if($prepare&&$consistent){
    try{prepareStoreReport($pairs,$argv[3]);}
    catch(Throwable $e){$reason=$e instanceof InvalidArgumentException?$e->getMessage():'invalid';}
}
echo json_encode(['scope'=>'LOCAL_ONLY','all_consistent_same_project'=>$consistent,
    'page_bound'=>$consistent&&isset($bound[0]),'prepared'=>$prepare&&$reason===null,
    'provider_verified'=>false,'reason'=>$reason,'checks'=>$results],JSON_THROW_ON_ERROR),"\n";
exit($reason===null?0:1);
