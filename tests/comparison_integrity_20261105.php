<?php
declare(strict_types=1);
require_once __DIR__.'/../src/ServiceWorkbench/ReportComparison.php';require_once __DIR__.'/support/PdfUnicodeText.php';
use AIVisiory\ServiceWorkbench\ReportComparison as C;
$n=0;function ciFix(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;}
$a=['project_id'=>7,'service'=>'metadata','scope'=>'SELECTED_SUPPLIED_PAGE','source'=>'USER_SUPPLIED_HTML','version'=>'test','url'=>'https://example.org/','metrics'=>['x'=>1],'metric_provenance'=>['x'=>['value'=>1,'unit'=>'count','source'=>'USER_SUPPLIED_HTML','currency'=>null,'reliability'=>'USER_SUPPLIED','sample_scope'=>['alpha'=>['a'],'beta'=>['b']],'period'=>['kind'=>'SUPPLIED_DATE_RANGE','start'=>'2026-11-01','end'=>'2026-11-07']]]];
ciFix(C::compare($a,$a)['status']==='COMPARABLE','valid contract');
foreach(['unit','source','reliability','value'] as $key){$b=$a;unset($b['metric_provenance']['x'][$key]);$r=C::compare($a,$b);ciFix($r['status']==='INCOMPARABLE'&&$r['not_measured'][0]['reason']==='INVALID_METRIC_PROVENANCE','missing '.$key);}
foreach([999,'1',true,null] as $value){$b=$a;$b['metric_provenance']['x']['value']=$value;ciFix(C::compare($a,$b)['not_measured'][0]['reason']==='INVALID_METRIC_PROVENANCE','corrupt value');}
$b=$a;$b['metric_provenance']['x']['sample_scope']=['beta'=>['b'],'alpha'=>['a']];ciFix(C::compare($a,$b)['status']==='COMPARABLE','object order');
$b=$a;$b['metric_provenance']['x']['sample_scope']['alpha']=['a','b'];$a2=$a;$a2['metric_provenance']['x']['sample_scope']['alpha']=['b','a'];ciFix(C::compare($a2,$b)['status']==='INCOMPARABLE','list order retained');
$b=$a;$b['metrics']['x']=1.0;ciFix(C::compare($a,$b)['changes'][0]['change']==='UNCHANGED','numeric roundtrip');
$fixture="%PDF-1.7\n1 0 obj << /ToUnicode 2 0 R >> endobj\n2 0 obj << /Length 90 >>\nstream\n2 beginbfchar\n<0001> <042F>\n<0002> <D83DDE00>\nendbfchar\nendstream\nendobj\n<00010002> Tj";
ciFix(PdfUnicodeText::extract($fixture)==='Я😀','independent nonidentity CID/supplementary Unicode oracle');
try{PdfUnicodeText::extract(str_replace('<00010002> Tj','<0003> Tj',$fixture));throw new LogicException('unmapped passed');}catch(RuntimeException $e){ciFix($e->getMessage()==='UNMAPPED_PDF_CID','unknown glyph fails');}
echo "PASS $n comparison integrity and independent Unicode assertions\n";
