<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
require_once __DIR__.'/../Json.php';
require_once __DIR__.'/LargeImportFile.php';
/** Bounded native envelope file reader. No provider requests or whole-file decoding. */
final class NativeLargeImportFile {
 public const MAX_FILE=67108864,ROW_BUDGET=130000;
 private $stream;private $hash;private string $buffer='';private int $offset=0,$bytes=0,$rows=0;private bool $ended=false;
 private static function json(mixed $v):string{return \AIVisiory\Serialization\Json::encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
 public static function recognizes(string $path):bool {
  if(strtolower(pathinfo($path,PATHINFO_EXTENSION))!=='json')return false;
  if(is_link($path)||!is_file($path))throw new \InvalidArgumentException('LARGE_FILE_FORMAT');
  clearstatcache(true,$path);PilotLimits::sourceBytes((int)filesize($path));
  $stream=fopen($path,'rb');if(!$stream)throw new \RuntimeException('LARGE_FILE_UNREADABLE');$first=true;$bytes=0;
  try{while(!feof($stream)){$raw=fread($stream,65536);if($raw===false||($raw===''&&!feof($stream)))throw new \RuntimeException('LARGE_FILE_READ_FAILED');$bytes+=strlen($raw);PilotLimits::sourceBytes($bytes);if($first){$first=false;if(str_starts_with($raw,"\xEF\xBB\xBF"))$raw=substr($raw,3);}$text=ltrim($raw," \t\r\n");if($text!=='')return $text[0]==='{';}return false;}finally{fclose($stream);}
 }
 private function __construct(string $path,private bool $envelope=false){
  clearstatcache(true,$path);if(is_link($path)||!is_file($path)||filesize($path)<1||filesize($path)>self::MAX_FILE)throw new \InvalidArgumentException('NATIVE_FILE_SIZE');PilotLimits::sourceBytes((int)filesize($path));
  $this->stream=fopen($path,'rb');if(!$this->stream)throw new \RuntimeException('LARGE_FILE_UNREADABLE');$this->hash=hash_init('sha256');
 }
 private function peek():?string {
  while($this->offset===strlen($this->buffer)&&!$this->ended){$raw=fread($this->stream,65536);if($raw===false||($raw===''&&!feof($this->stream)))throw new \RuntimeException('LARGE_FILE_READ_FAILED');$first=$this->bytes===0;$this->bytes+=strlen($raw);if($this->bytes>self::MAX_FILE)throw new \InvalidArgumentException('NATIVE_FILE_SIZE');PilotLimits::sourceBytes($this->bytes);hash_update($this->hash,$raw);$this->buffer=$first&&str_starts_with($raw,"\xEF\xBB\xBF")?substr($raw,3):$raw;$this->offset=0;$this->ended=feof($this->stream);}
  return $this->offset<strlen($this->buffer)?$this->buffer[$this->offset]:null;
 }
 private function take():?string{$ch=$this->peek();if($ch!==null)$this->offset++;return $ch;}
 private function space():void{while(($ch=$this->peek())!==null&&str_contains(" \t\r\n",$ch))$this->offset++;}
 private function expect(string $ch):void{$this->space();if($this->take()!==$ch)throw new \InvalidArgumentException('NATIVE_JSON_SYNTAX');}
 private function value():mixed {
  $this->space();$token='';$quoted=false;$escape=false;$depth=0;
  while(($ch=$this->peek())!==null){
   if(!$quoted&&$depth===0&&$token!==''&&str_contains(" \t\r\n,}]",$ch))break;
   $this->take();$token.=$ch;if(strlen($token)>200000)throw new \InvalidArgumentException('IMPORT_RECORD_LIMIT');
   if($quoted){if($escape)$escape=false;elseif($ch==='\\')$escape=true;elseif($ch==='"')$quoted=false;}
   elseif($ch==='"')$quoted=true;elseif($ch==='{'||$ch==='['){if(++$depth>23)throw new \InvalidArgumentException('INPUT_DEPTH');}elseif($ch==='}'||$ch===']')$depth--;
   if(!$quoted&&$depth===0&&($ch==='"'||$ch==='}'||$ch===']'))break;
  }
  try{return json_decode($token,true,24,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);}catch(\JsonException $e){throw new \InvalidArgumentException('NATIVE_JSON_SYNTAX',0,$e);}
 }
 private function object(bool $root):\Generator {
  $this->expect('{');$header=[];$keys=[];$this->space();if($this->peek()==='}'){$this->take();return $header;}
  while(true){$key=$this->value();if(!is_string($key)||isset($keys[$key])||($root&&!in_array($key,$this->envelope?['provider','period','request_context','response','start','end','currency','rows','_source_context']:['provider','period','request_context','response'],true)))throw new \InvalidArgumentException('INVALID_NATIVE_MANIFEST');$keys[$key]=true;$this->expect(':');
   if((!$root||$this->envelope)&&$key==='rows'){
    $this->expect('[');$this->space();if($this->peek()!==']')while(true){$row=$this->value();if(!is_array($row)||array_is_list($row)||!$row)throw new \InvalidArgumentException('INVALID_ROWS');if(++$this->rows>50000)throw new \InvalidArgumentException('IMPORT_TOTAL_LIMIT');PilotLimits::rows($this->rows);yield $row;$this->space();$separator=$this->take();if($separator===']')break;if($separator!==',')throw new \InvalidArgumentException('NATIVE_JSON_SYNTAX');}else $this->take();$header[$key]=[];
   }elseif($root&&$key==='response'){$g=$this->object(false);yield from $g;$header[$key]=$g->getReturn();}
   else $header[$key]=$this->value();
   if(strlen(self::json($header))>65536)throw new \InvalidArgumentException('INVALID_NATIVE_MANIFEST');$this->space();$separator=$this->take();if($separator==='}')break;if($separator!==',')throw new \InvalidArgumentException('NATIVE_JSON_SYNTAX');
  }return $header;
 }
 private function events():\Generator {
  try{$g=$this->object(true);yield from $g;$header=$g->getReturn();$this->space();if($this->peek()!==null)throw new \InvalidArgumentException('NATIVE_JSON_SYNTAX');if($this->rows<1)throw new \InvalidArgumentException('IMPORT_EMPTY');return ['header'=>$header,'rows'=>$this->rows,'bytes'=>$this->bytes,'sha256'=>hash_final($this->hash)];}finally{fclose($this->stream);}
 }
 public static function inspect(string $path,string $service,array $metadata):array {
  $reader=(new self($path))->events();$parts=0;$count=0;$budget=2;
  foreach($reader as $row){$n=strlen(self::json($row))+1;if($n+2>self::ROW_BUDGET)throw new \InvalidArgumentException('IMPORT_RECORD_LIMIT');if($count===500||$budget+$n>self::ROW_BUDGET){$parts++;$count=0;$budget=2;}$count++;$budget+=$n;}
  if($count)$parts++;if($parts>1000)throw new \InvalidArgumentException('IMPORT_CHUNK_LIMIT');$info=$reader->getReturn();$native=['header'=>$info['header'],'rows'=>$info['rows']];$metadata['native']=$native;BatchImport::metadata($service,$metadata);return $info+['chunks'=>$parts,'metadata_input'=>$metadata];
 }
 /** Bounded browser canonical envelope or native source; no whole-file decoding. */
 public static function inspectEnvelope(string $path,string $service,array $metadata):array {
  $reader=(new self($path,true))->events();foreach($reader as $row){}$info=$reader->getReturn();$header=$info['header'];
  if(isset($header['provider'])){if(array_diff(array_keys($header),['provider','period','request_context','response']))throw new \InvalidArgumentException('INVALID_NATIVE_MANIFEST');$metadata['native']=['header'=>$header,'rows'=>$info['rows']];BatchImport::metadata($service,$metadata);$native=true;}
  else{if(!array_key_exists('rows',$header)||array_diff(array_keys($header),['start','end','currency','rows','_source_context']))throw new \InvalidArgumentException('INVALID_IMPORT_METADATA');unset($header['rows']);if(BatchImport::metadata($service,$header)!==BatchImport::metadata($service,$metadata))throw new \InvalidArgumentException('IMPORT_METADATA_MISMATCH');$native=false;}
  return $info+['native'=>$native,'metadata_input'=>$metadata];
 }
 public static function envelopeChunks(string $path,array $manifest):\Generator {
  $reader=(new self($path,true))->events();$rows=[];$budget=2;
  foreach($reader as $row){$n=strlen(self::json($row))+1;if($n+2>self::ROW_BUDGET)throw new \InvalidArgumentException('IMPORT_RECORD_LIMIT');if(count($rows)===500||$budget+$n>self::ROW_BUDGET){yield $manifest['native']?['native'=>['header'=>$manifest['header'],'rows'=>$rows,'file_rows'=>$manifest['rows']]]:['rows'=>$rows];$rows=[];$budget=2;}$rows[]=$row;$budget+=$n;}
  if($rows)yield $manifest['native']?['native'=>['header'=>$manifest['header'],'rows'=>$rows,'file_rows'=>$manifest['rows']]]:['rows'=>$rows];return $reader->getReturn();
 }
 public static function chunks(string $path,array $manifest):\Generator {
  $reader=(new self($path))->events();$rows=[];$budget=2;
  foreach($reader as $row){$n=strlen(self::json($row))+1;if($n+2>self::ROW_BUDGET)throw new \InvalidArgumentException('IMPORT_RECORD_LIMIT');if(count($rows)===500||$budget+$n>self::ROW_BUDGET){yield ['header'=>$manifest['header'],'rows'=>$rows,'file_rows'=>$manifest['rows']];$rows=[];$budget=2;}$rows[]=$row;$budget+=$n;}
  if($rows)yield ['header'=>$manifest['header'],'rows'=>$rows,'file_rows'=>$manifest['rows']];return $reader->getReturn();
 }
}
