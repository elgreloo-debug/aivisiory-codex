<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/Today.php';
use AIVisiory\Dashboard\Today;

$counts=['live'=>true,'url'=>'https://site.example/p?q=<script>&ref=1','late'=>0,'open'=>0,'retry'=>0,'pending'=>0,'fixed'=>0,'IN_PROGRESS'=>0];
foreach(['en','uk','ru'] as $lang){
    foreach([
        [[],0,3,'#page-intake'],
        [['sources'=>[]],0,2,'google=1'],
        [['sources'=>['gsc']],2,3,'#check-page'],
        [['latest'=>['invalid'=>1]],2,3,'#check-page'],
        [['latest'=>['live'=>false,'fixed'=>1]+$counts],2,3,'#check-page'],
        [['latest'=>['open'=>1]+$counts],2,4,'filter=open'],
        [['latest'=>['late'=>1,'open'=>1]+$counts],2,4,'filter=late'],
        [['latest'=>['retry'=>1,'pending'=>1]+$counts],2,4,'filter=retry'],
        [['latest'=>['open'=>1,'IN_PROGRESS'=>1]+$counts],2,5,'filter=IN_PROGRESS'],
        [['latest'=>['pending'=>1,'fixed'=>1]+$counts],2,6,'filter=pending'],
        [['latest'=>['fixed'=>1]+$counts],2,7,'filter=fixed'],
        [['latest'=>$counts],2,3,'#project-pages']
    ] as [$scope,$urls,$step,$destination]){
        $html=Today::render($lang,7,$scope,$urls,false);
        if(!isset($scope['sources'])&&!str_contains($html,'project_id=7#google-sources'))
            throw new RuntimeException('Missing Google import link');
        if(!str_contains($html,'data-step="'.$step.'"')||substr_count($html,'aria-current="step"')!==1||
           str_contains($html,'<script>')||str_contains($html,'#create-site')||
           !preg_match('/v-primary" href="([^"]+)"/',$html,$a)||!str_contains($a[1],$destination)||
           !str_contains($a[1],'project_id=7')||($step>=4&&!str_contains($a[1],urlencode($counts['url']))))
            throw new RuntimeException($lang.' '.$destination);
    }
    $guest=Today::render($lang,0,[],0,false);
    if(str_contains($guest,'href=')||substr_count($guest,'<li')!==7)throw new RuntimeException('Empty project');
}
echo "PASS 39 next-step and access cases\n";
