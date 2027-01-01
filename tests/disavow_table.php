<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Research/DisavowTable.php';
use AIVisiory\Research\DisavowTable;

$rows=[['source'=>'https://www.site.test/'],['source'=>'https://FIRST.example/path'],
       ['source'=>'https://first.example/other'],['source'=>'http://other.example/?x=1']];
$download=static fn(array $post)=>DisavowTable::download($post,$rows,'www.site.test');
$ok=['confirm'=>'yes'];
if($download($ok+['disavow'=>['first.example','first.example']])!=="domain:first.example\n")
    throw new RuntimeException('Legacy checkboxes or deduplication');
if($download($ok+['disavow_json'=>'["first.example","other.example"]'])!=="domain:first.example\ndomain:other.example\n")
    throw new RuntimeException('Selected domains');
foreach([[],['disavow'=>['first.example']],$ok+['disavow'=>['www.site.test']],$ok+['disavow'=>['foreign.test']],
    $ok+['disavow_json'=>'["first.example","missing.test"]'],$ok+['disavow_json'=>'[["first.example"]]'],
    $ok+['disavow_json'=>'{}'],$ok+['disavow_json'=>'[]'],$ok+['disavow'=>[],'disavow_json'=>'["first.example"]'],
    $ok+['disavow_json'=>'['],$ok+['disavow'=>["first.example\ndomain:fake.example"]]] as $bad){
    try{$download($bad);throw new RuntimeException('Unauthorized or malformed selection accepted');}
    catch(InvalidArgumentException|JsonException){}
}
$hosts=array_map(static fn($n)=>"site-$n.test",range(1,1000));
$large=array_map(static fn($host)=>['source'=>'https://'.$host.'/'],$hosts);
$txt=DisavowTable::download($ok+['disavow_json'=>json_encode($hosts,JSON_THROW_ON_ERROR)],$large,'www.site.test');
if(substr_count($txt,"\n")!==1000||!str_ends_with($txt,"domain:site-1000.test\n"))throw new RuntimeException('Truncated selection');
echo "PASS Disavow selection and authorization against the saved source, 1,000 selected domains\n";
