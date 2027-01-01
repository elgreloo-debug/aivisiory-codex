<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Services/LocalPageBundle.php';
require_once __DIR__.'/../src/Audit/DiagnosticView.php';
use AIVisiory\Audit\DiagnosticReport as Report;
use AIVisiory\Audit\DiagnosticView as View;
use AIVisiory\Audit\RuleBook;
$base='<html lang="en"><head><title>Useful title</title><meta name="description" content="Accurate summary"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="canonical" href="https://example.org/"></head><body><h1>Primary</h1></body></html>';
$n=0;$check=static function(bool $ok,string $label)use(&$n):void{if(!$ok)throw new RuntimeException($label);$n++;};
$run=static fn(string $html,string $lang='en'):array=>Report::build($html,'https://example.org/',7,$lang);
$by=static function(array $r,string $code):array{foreach($r['checks'] as $c)if($c['code']===$code)return $c;throw new RuntimeException('Missing '.$code);};
$clean=$run($base);$check(count($clean['checks'])===39,'all rule checks explicit');$check($clean['summary']['issues']===0,'clean markup no fabricated issues');
foreach([
 ['CANONICAL_CONFLICT','</head>','<link rel="canonical" href="https://example.org/other"></head>'],
 ['CANONICAL_TARGET','href="https://example.org/"','href="javascript:alert(1)"'],
 ['ROBOTS_CONFLICT','</head>','<meta name="robots" content="index"><meta name="googlebot" content="noindex"></head>'],
 ['DUPLICATE_TITLE','</head>','<title>Another</title></head>'],
 ['DUPLICATE_DESCRIPTION','</head>','<meta name="description" content="Duplicate"></head>'],
 ['HEADING_STRUCTURE','</body>','<h3></h3></body>'],
 ['HTML_LANGUAGE','lang="en"','lang=""'],
 ['MIXED_CONTENT','</body>','<script src="http://example.org/a.js"></script></body>'],
 ['MISSING_ALT_ATTRIBUTE','</body>','<img src="photo.jpg"></body>'],
 ['IMAGE_DIMENSIONS','</body>','<img src="photo.jpg" alt="" width="0"></body>'],
 ['IMAGE_FORMAT','</body>','<img src="photo.bmp" alt="" width="10" height="10"></body>'],
 ['FORM_LABELS','</body>','<form><input id="q"></form></body>'],
 ['FORM_SECURITY','</body>','<form action="http://example.org"><input type="password"></form></body>'],
 ['INTERACTIVE_NAMES','</body>','<button></button></body>'],
 ['LINK_TARGET_REL','</body>','<a href="/other" target="_blank">Next</a></body>'],
 ['EMPTY_ANCHORS','</body>','<a>Nowhere</a></body>'],
 ['HREFLANG_SYNTAX','</head>','<link hreflang="bad_language" href="/relative"></head>'],
 ['VIEWPORT_ZOOM','initial-scale=1','initial-scale=1,user-scalable=no'],
 ['DUPLICATE_IDS','</body>','<p id="same">A</p><p id="same">B</p></body>'],
 ['SCHEMA_SYNTAX','</head>','<script type="application/ld+json">{bad}</script></head>'],
 ['SCHEMA_PRODUCT','</head>','<script type="application/ld+json">{"@type":"Product"}</script></head>'],
 ['SCHEMA_OFFER','</head>','<script type="application/ld+json">{"@type":"Offer","price":-5,"priceCurrency":"bad"}</script></head>'],
] as [$code,$from,$to]){
 $r=$run(str_replace($from,$to,$base));$check($by($r,$code)['status']==='ISSUE','actual finding '.$code);
 foreach($r['recommendations'] as $rec){foreach(Report::FIELDS as $field)$check(array_key_exists($field,$rec),'required field '.$field);$check($rec['business_impact']['revenue']===null,'no invented revenue');$check($rec['analysis_version']===Report::VERSION,'versioned rec');}
}
$decorative=$run(str_replace('</body>','<img src="x" alt="" width="10" height="10"></body>',$base));$check($by($decorative,'MISSING_ALT_ATTRIBUTE')['status']==='PASS','decorative empty alt not an error');
$labelled=$run(str_replace('</body>','<label for="email">Email</label><input id="email"><span id="name">Name</span><input aria-labelledby="name"></body>',$base));$check($by($labelled,'FORM_LABELS')['status']==='PASS','label and aria-labelledby accepted');
$reference=$run(str_replace('</body>','<input aria-labelledby="absent"></body>',$base));$check($by($reference,'FORM_LABELS')['status']==='ISSUE','unresolved aria reference rejected');
$old=$reference;
$old['rule_version']='html-diagnostics-v272';
$check(Report::compare($old,$clean)['status']==='NOT_COMPARABLE','rule updates cannot close a customer issue');
$check(Report::compare($old,$reference)['status']==='COMPARABLE','compatible observations remain comparable');
foreach([
 ['<button aria-labelledby="action"></button><span hidden id="action">Save</span>','INTERACTIVE_NAMES','PASS'],
 ['<label for="link">Label</label><a id="link" href="/a"></a>','INTERACTIVE_NAMES','ISSUE'],
 ['<button><span hidden>Save</span></button>','INTERACTIVE_NAMES','ISSUE'],
 ['<img id="query" alt="Search"><input aria-labelledby="query">','FORM_LABELS','PASS'],
 ['<label><select><option>City</option></select></label>','FORM_LABELS','ISSUE'],
 ['<label for="first">Name</label><input id="first"><input id="first">','FORM_LABELS','ISSUE'],
 ['<input disabled><input hidden><input inert><input aria-label="Phone">','FORM_LABELS','PASS']
] as [$snippet,$rule,$status]){
 $probe=$run(str_replace('</body>',$snippet.'</body>',$base));
 $check($by($probe,$rule)['status']===$status,$rule.' '.$snippet);
}
$validSchema=$run(str_replace('</head>','<script type="application/ld+json">{"@graph":[{"@type":"https://schema.org/Product","name":"Widget","image":"/x.jpg"},{"@type":"AggregateRating","ratingValue":4,"reviewCount":10}]}</script></head>',$base));
$check($by($validSchema,'SCHEMA_PRODUCT')['status']==='PASS','nested graph local profile');$check($by($validSchema,'SCHEMA_AGGREGATERATING')['status']==='PASS','reviewCount alternative');
$changed=$run(str_replace('lang="en"','lang=""',$base));$delta=Report::compare($changed,$clean);$check(in_array('HTML_LANGUAGE',$delta['resolved_issues'],true),'resolved actual rule');$check(Report::compare(['version'=>'old'],$clean)['status']==='NOT_COMPARABLE','legacy not compared as same score');
foreach(['en','ru','uk','ua'] as $lang){$r=$run(str_replace('lang="en"','lang="<script>"',$base),$lang);$view=View::render($r,$lang);$check(!str_contains($view,'<script>'),'escaped evidence '.$lang);$check(str_contains($view,RuleBook::text($lang)['heading']),'localized view '.$lang);$check(str_contains(View::plan($r,$lang),"\n"),'copy real multiline plan');}
$full=AIVisiory\Services\LocalPageBundle::run(['url'=>'https://example.org/','html'=>$base,'project_id'=>7,'diagnostic_version'=>'v272']);$check(isset($full['diagnostics'])&&count($full['recommendations'])===0,'new bundle contract');
$check(count($full['metric_provenance'])===count($full['metrics']),'all legacy metrics have typed provenance');foreach($full['metric_provenance'] as $metric)$check(isset($metric['source'],$metric['unit'],$metric['period'],$metric['reliability']),'complete metric provenance');
foreach($full['diagnostics']['dimensions'] as $dim)$check($dim['score']===null,'no inflated scores');
foreach(['','<p>'.str_repeat('x',1048576).'</p>',"\xff"] as $html){try{$run($html);throw new RuntimeException('Invalid accepted');}catch(InvalidArgumentException $e){$check(true,'invalid HTML rejected');}}
$private=$run('<html><body><h1>private-heading-marker</h1><p>private-body-marker</p></body></html>');$encoded=json_encode($private);$check(!str_contains($encoded,'private-body-marker')&&!str_contains($encoded,'private-heading-marker'),'no body text retained in generated drafts');
$metadata=$run('<html><head><meta property="og:title" content="Existing public title"></head><body><h1>Heading</h1></body></html>');$draft=array_values(array_filter($metadata['recommendations'],static fn($x)=>$x['evidence']['rule']==='MISSING_TITLE'))[0];$check($draft['suggested_code_or_content']==='<title>Existing public title</title>','draft grounded in supplied metadata only');
$long='https://example.org/'.str_repeat('a',320);$longReport=$run(str_replace('</head>','<link rel="canonical" href="'.$long.'x"><link rel="canonical" href="'.$long.'y"></head>',$base));$check($by($longReport,'CANONICAL_CONFLICT')['status']==='ISSUE','comparison never truncates canonical URLs');
echo "PASS $n assertions: local rules, 23 recommendation fields, schemas, escaping, localization, history and bounded input\n";
