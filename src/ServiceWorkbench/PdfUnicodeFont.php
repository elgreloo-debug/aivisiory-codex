<?php
declare(strict_types=1);
namespace AIVisiory\ServiceWorkbench;
/** TrueType Unicode cmap4/12 + bounded document-local CIDs, no remote font loading. */
final class PdfUnicodeFont {
 private array $tables=[],$used=[],$ranges12=[];
 private ?int $cmap4=null;
 private int $units,$metrics;
 public function __construct(private string $font){
  for($i=0;$i<$this->u16(4);$i++){$p=12+$i*16;$this->tables[substr($font,$p,4)]=$this->u32($p+8);}
  foreach(['cmap','head','hhea','hmtx','maxp'] as $table)if(!isset($this->tables[$table]))throw new \RuntimeException('FONT_TABLE_REQUIRED');
  $base=$this->tables['cmap'];
  for($i=0;$i<$this->u16($base+2);$i++){
   $p=$base+4+$i*8;$platform=$this->u16($p);if(!in_array($platform,[0,3],true))continue;
   $off=$base+$this->u32($p+4);$format=$this->u16($off);
   if($format===4&&$this->cmap4===null)$this->cmap4=$off;
   if($format===12&&!$this->ranges12){for($j=0;$j<$this->u32($off+12);$j++)$this->ranges12[]=[$this->u32($off+16+$j*12),$this->u32($off+20+$j*12),$this->u32($off+24+$j*12)];}
  }
  if($this->cmap4===null&&!$this->ranges12)throw new \RuntimeException('FONT_CMAP_REQUIRED');
  $this->units=$this->u16($this->tables['head']+18);$this->metrics=$this->u16($this->tables['hhea']+34);
  if(!$this->units||!$this->metrics)throw new \RuntimeException('FONT_METRICS_REQUIRED');
 }
 private function u16(int $offset):int{return unpack('n',substr($this->font,$offset,2))[1];}
 private function u32(int $offset):int{return unpack('N',substr($this->font,$offset,4))[1];}
 private function glyph(int $cp):int{
  $low=0;$high=count($this->ranges12)-1;
  while($low<=$high){$mid=intdiv($low+$high,2);[$start,$end,$gid]=$this->ranges12[$mid];if($cp<$start)$high=$mid-1;elseif($cp>$end)$low=$mid+1;else return $gid+$cp-$start;}
  if($cp>65535||$this->cmap4===null)return 0;
  $cmap=$this->cmap4;$segments=intdiv($this->u16($cmap+6),2);$ends=$cmap+14;$starts=$ends+$segments*2+2;$deltas=$starts+$segments*2;$ranges=$deltas+$segments*2;
  for($i=0;$i<$segments;$i++){
   if($cp>$this->u16($ends+$i*2))continue;if($cp<$this->u16($starts+$i*2))break;
   $delta=$this->u16($deltas+$i*2);$range=$this->u16($ranges+$i*2);
   if(!$range)return ($cp+$delta)&65535;
   $gid=$this->u16($ranges+$i*2+$range+2*($cp-$this->u16($starts+$i*2)));return $gid?($gid+$delta)&65535:0;
  }
  return 0;
 }
 public function registerText(string $text):void{foreach($this->characters($text) as $char)$this->register(mb_ord($char,'UTF-8'));}
 public function register(int $cp):int{
  if($cp<0||$cp>0x10FFFF||($cp>=0xD800&&$cp<=0xDFFF))throw new \InvalidArgumentException('PDF_INVALID_CODEPOINT');
  if(isset($this->used[$cp]))return $this->used[$cp]['cid'];
  if(count($this->used)>=65535)throw new \InvalidArgumentException('PDF_TOO_MANY_CHARACTERS');
  $gid=$this->glyph($cp);$missing=$gid===0;
  if($missing)$gid=$this->glyph(0xFFFD)?:$this->glyph(63);
  if(!$gid||$gid>=$this->u16($this->tables['maxp']+4))throw new \RuntimeException('FONT_GLYPH_REQUIRED');
  $cid=count($this->used)+1;$width=(int)round($this->u16($this->tables['hmtx']+4*min($gid,$this->metrics-1))*1000/$this->units);
  $this->used[$cp]=['cid'=>$cid,'gid'=>$gid,'width'=>$width,'missing'=>$missing];return $cid;
 }
 public function width(int $cp):int{$this->register($cp);return $this->used[$cp]['width'];}
 public function missingCodepoints():array{$ids=array_keys(array_filter($this->used,static fn($v)=>$v['missing']));sort($ids,SORT_NUMERIC);return $ids;}
 public function cidMap():string{$map=pack('n',0);foreach($this->used as $value)$map.=pack('n',$value['gid']);return $map;}
 public function widths():string{$out='';foreach($this->used as $value)$out.=$value['cid'].' ['.$value['width'].'] ';return $out;}
 public function toUnicode():string{
  $out="/CIDInit /ProcSet findresource begin\n12 dict begin begincmap /CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def /CMapName /Adobe-Identity-UCS def /CMapType 2 def 1 begincodespacerange <0000> <FFFF> endcodespacerange\n";
  foreach(array_chunk($this->used,100,true) as $chunk){$out.=count($chunk)." beginbfchar\n";foreach($chunk as $cp=>$value){$unicode=strtoupper(bin2hex(mb_convert_encoding(mb_chr($cp,'UTF-8'),'UTF-16BE','UTF-8')));$out.=sprintf('<%04X> <%s>',$value['cid'],$unicode)."\n";}$out.="endbfchar\n";}
  return $out.'endcmap CMapName currentdict /CMap defineresource pop end end';
 }
 public function encode(string $text):string{
  $bytes='';foreach($this->characters($text) as $char){$cp=mb_ord($char,'UTF-8');if(!isset($this->used[$cp]))throw new \LogicException('PDF_UNREGISTERED_CHARACTER');$bytes.=pack('n',$this->used[$cp]['cid']);}return strtoupper(bin2hex($bytes));
 }
 private function characters(string $text):array{if(preg_match('//u',$text)!==1)throw new \InvalidArgumentException('PDF_INVALID_UTF8');return preg_split('//u',$text,-1,PREG_SPLIT_NO_EMPTY);}
}
