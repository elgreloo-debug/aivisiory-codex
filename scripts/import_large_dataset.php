<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../src/Db.php';
require_once __DIR__.'/../src/ServiceWorkbench/LargeImportFile.php';require_once __DIR__.'/../src/ServiceWorkbench/NativeLargeImportFile.php';
use AIVisiory\ServiceWorkbench\{LargeDataset as D,LargeImportFile,NativeLargeImportFile as N};
try{
 $o=getopt('',['file:','service:','metadata:','tenant:','user:','project:','key:']);if(count($o)!==7||$argc!==8)throw new InvalidArgumentException('LARGE_CLI_ARGUMENTS');
 foreach(['tenant','user','project'] as $field)if(!is_string($o[$field])||!preg_match('/^[1-9][0-9]{0,14}$/D',$o[$field]))throw new InvalidArgumentException('LARGE_CLI_ARGUMENTS');
 if(!is_file($o['metadata'])||filesize($o['metadata'])>16384)throw new InvalidArgumentException('INVALID_LARGE_METADATA');$m=json_decode(file_get_contents($o['metadata']),true,16,JSON_THROW_ON_ERROR);if(!is_array($m)||array_is_list($m)||isset($m['native']))throw new InvalidArgumentException('INVALID_LARGE_METADATA');
 clearstatcache(true,$o['file']);if(!is_file($o['file'])||is_link($o['file'])||filesize($o['file'])>D::MAX_BYTES)throw new InvalidArgumentException('LARGE_FILE_SIZE');\AIVisiory\ServiceWorkbench\PilotLimits::sourceBytes((int)filesize($o['file']));\AIVisiory\ServiceWorkbench\BatchImport::metadata($o['service'],$m);$native=N::recognizes($o['file']);$preflight=$native?N::inspect($o['file'],$o['service'],$m):LargeImportFile::inspect($o['file'],$o['service'],$m);if($native)$m=$preflight['metadata_input'];$digest=$preflight['sha256'];
 if ($native) {
     require_once __DIR__.'/../src/ServiceWorkbench/NativeCliPreflight.php';
     \AIVisiory\ServiceWorkbench\NativeCliPreflight::validate($o['file'],$o['service'],$preflight);
 }
 $db=AIVisiory\Infrastructure\Db::connect();$t=(int)$o['tenant'];$u=(int)$o['user'];$p=(int)$o['project'];$s=D::create($db,$t,$u,$p,$o['service'],$m,$digest,$o['key']);$generator=$native?N::chunks($o['file'],$preflight):LargeImportFile::chunks($o['file'],$o['service'],$m);$sequence=0;
 foreach($generator as $rows){$s=$native?D::appendNative($db,$t,$u,$p,$s['id'],$sequence++,$rows):D::append($db,$t,$u,$p,$s['id'],$sequence++,$rows);if($sequence%100===0)fwrite(STDERR,json_encode(['dataset_id'=>$s['id'],'rows'=>$s['rows'],'sequence'=>$sequence]).PHP_EOL);}
 $file=$generator->getReturn();if(!hash_equals($digest,$file['sha256'])||$file['rows']!==$preflight['rows']||$sequence!==$preflight['chunks'])throw new RuntimeException('LARGE_SOURCE_CHANGED');D::finish($db,$t,$u,$p,$s['id'],$file['rows'],$sequence,$file['sha256']);echo json_encode(D::summary($db,$t,$u,$p,$s['id']),JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable $e){$code=preg_match('/^[A-Z][A-Z0-9_]{2,79}$/D',$e->getMessage())?$e->getMessage():'LARGE_IMPORT_FAILED';fwrite(STDERR,$code.PHP_EOL);exit(1);}
