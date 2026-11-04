<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Audit/DiagnosticReport.php';
require_once __DIR__.'/../src/PageSet/PageSetReport.php';
require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/NetworkAnalysis/NetworkReportStore.php';
use AIVisiory\Audit\DiagnosticReport as D;
use AIVisiory\PageSet\PageSetReport as P;
$checks=0;
function metadataVersionCheck(bool $ok,string $name):void{global $checks;if(!$ok)throw new RuntimeException($name);$checks++;}
$versions=[D::VERSION,D::CRAWL_VERSION,D::NETWORK_VERSION,D::CONTROLLED_VERSION,'diagnostic-report-v272','diagnostic-report-v273','network-diagnostics-v274','controlled-diagnostics-v274'];
foreach($versions as $version){$before=['version'=>$version,'source'=>'USER_SUPPLIED_HTML','checks'=>[['code'=>'MISSING_TITLE','status'=>'ISSUE']]];$after=$before;$after['checks'][0]['status']='PASS';$comparison=D::compare($before,$after);metadataVersionCheck($comparison['status']==='COMPARABLE'&&$comparison['resolved_issues']===['MISSING_TITLE'],$version.' comparable within its own method');}
foreach([[D::VERSION,'diagnostic-report-v272'],[D::CRAWL_VERSION,'diagnostic-report-v273'],[D::NETWORK_VERSION,'network-diagnostics-v274'],[D::CONTROLLED_VERSION,'controlled-diagnostics-v274']] as [$new,$old])metadataVersionCheck(D::compare(['version'=>$old],['version'=>$new])['status']==='NOT_COMPARABLE','old/new methods cannot be mixed');
$f=json_decode(file_get_contents(__DIR__.'/fixtures/metadata_acceptance_20261103/cases.json'),true);$pages=[['url_id'=>1,'url'=>$f['url'],'html'=>$f['base']],['url_id'=>2,'url'=>'https://example.org/other','html'=>$f['base']]];$a=P::analyze($pages,5);$b=P::analyze($pages,5);
metadataVersionCheck(P::compare($a,$b)['status']==='COMPARABLE','current page sets comparable');$a['version']=$b['version']='page-set-v276';metadataVersionCheck(P::compare($a,$b)['status']==='COMPARABLE','old page sets compare within old method');$b['version']=P::VERSION;metadataVersionCheck(P::compare($a,$b)['status']==='NOT_COMPARABLE','mixed page-set methods not comparable');
foreach([[AIVisiory\Services\LocalPageAnalyzer::VERSION,32],[P::VERSION,32],[AIVisiory\NetworkAnalysis\NetworkReportStore::VERSION,40],[AIVisiory\ServiceWorkbench\Executor::VERSION,40]] as [$version,$length])metadataVersionCheck(strlen($version)<=$length,'method identifier fits existing DB column');
echo "PASS $checks metadata method-version contracts\n";
