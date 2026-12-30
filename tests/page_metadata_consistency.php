<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Seo/PageReportPipeline.php';
use AIVisiory\Seo\PageReportPipeline;
$url='https://example.org/page/';
$title='<title>Workshop booking online</title>';
$description='<meta name="description" content="Visit us to book a suitable workshop appointment today.">';
$canonical='<link rel="canonical" href="'.$url.'">';
$heading='<h1>Book now</h1>';
$cases=[
 ['title',$title.$title,$heading],
 ['title','',$heading.'<svg><title>Illustration of our booking office</title></svg>'],
 ['meta_description',$description.$description,$heading],
 ['canonical',$canonical.$canonical,$heading],
 ['h1','', '<h1>&nbsp; </h1>'],
 ['h1','', '<template>'.$heading.'</template>'],
];
$fail=[];
foreach($cases as [$id,$extra,$body]){
 $head=($id==='title'?'':$title).($id==='meta_description'?'':$description).($id==='canonical'?'':$canonical);
 foreach(['ISSUE'=>$head.$extra.'</head><body>'.$body,'PASS'=>$title.$description.$canonical.'</head><body>'.$heading] as $want=>$markup){
  $r=PageReportPipeline::analyze('<html><head>'.$markup.'</body></html>',$url);
  $check=array_column($r['checks'],null,'id')[$id];
  if($check['status']!==$want||($want==='ISSUE')!==!empty($check['recommendation']))$fail[]=$id.' '.$want;
 }
}
if($fail)throw new RuntimeException(implode(', ',$fail));
echo "PASS duplicate declarations, SVG title, template and empty heading controls\n";
