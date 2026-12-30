<?php
declare(strict_types=1);

require_once __DIR__.'/../src/ServiceWorkbench/Executor.php';
require_once __DIR__.'/../src/ServiceWorkbench/ReportLocale.php';
use AIVisiory\ServiceWorkbench\{Executor,ReportLocale};

function linkLocationCheck(bool $passed, string $label): void {
    if (!$passed) throw new RuntimeException($label);
}
$page='https://example.org/clients/start/';
$time='2026-12-20T09:00:00Z';
$input=[
    'html'=>'<html><head><title>Start</title></head><body><h1>Start</h1>'
        .'<a href="#intro">Intro</a><a href="/contacts/">Contact</a>'
        .'<a href="contacts/">Contact</a><a href="./contacts/">Again</a></body></html>',
    'link_responses'=>[
        ['url'=>'https://example.org/contacts/','status'=>200,'observed_at'=>$time],
        ['url'=>$page.'contacts/','status'=>404,'observed_at'=>$time],
    ],
];
$run=static fn(array $input):array=>Executor::run('broken_links',$input,1,'en',['url'=>$page]);
$get=static fn(array $r):array=>array_values(array_filter($r['recommendations'],static fn($v)=>$v['evidence']['rule']==='BROKEN_LINK_TARGET'));
$r=$run($input);
$broken=$get($r);
linkLocationCheck(count($broken)===1 && $r['metrics']['available_link_observations']===1,'Keep similar destinations separate');
$e=$broken[0]['evidence']['observations'];
linkLocationCheck(($e['first_link_position']??null)===3 && $e['link_occurrences']===2 && $e['first_path_relative']===true,'Locate href with duplicates');
linkLocationCheck($e['url']===$page.'contacts/' && $broken[0]['factor']===['A21','E08'],'Page and origin');
foreach (['en'=>'relative','ru'=>'относительн','uk'=>'відносн'] as $locale=>$word) {
    $rec=$get(ReportLocale::result($r,$locale))[0];
    $fix=$rec['recommended_fix'];
    linkLocationCheck(str_contains($fix,$word) && str_contains($fix,'404') && str_contains($fix,'3') && str_contains($fix,'2'),'Location '.$locale);
    linkLocationCheck($rec['implementation_steps'][0].' '.$rec['implementation_steps'][1]===$fix && $rec['verification_method']===$rec['implementation_steps'][2],'Steps '.$locale);
}
$input['link_responses'][1]['status']=429;
linkLocationCheck(!$get($run($input)),'No recommendation for rate limiting');
$input['link_responses'][0]['status']=410;
$gone=$get($run($input))[0];
linkLocationCheck($gone['evidence']['observations']['first_path_relative']===false && str_contains($gone['recommended_fix'],'410') && !str_contains($gone['recommended_fix'],'relative'),'Root path');
$input['html']=str_replace('<head>','<head><base href="https://example.org/other/">',$input['html']);
$input['link_responses'][1]['url']='https://example.org/other/contacts/';
$input['link_responses'][1]['status']=404;
linkLocationCheck(count($get($run($input)))===2,'Resolve relative links with base');
echo "PASS link location, duplicates, locales, status, base and root paths\n";
