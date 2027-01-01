<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/Today.php';
require_once __DIR__.'/../src/Dashboard/ProjectOverview.php';
use AIVisiory\Dashboard\{Today,ProjectOverview};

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

$project=['id'=>7,'hostname'=>'site.example','created_at'=>'2026-12-01','analysis_count'=>0];
$overview=['home'=>42,'rows'=>[],'pages'=>1,'queue'=>'all','reports'=>0,
    'stats'=>['all'=>0,'issues'=>0,'pending'=>0,'clear'=>0,'latest'=>null]];
foreach(['ru'=>['Подключить Google','Настроить Google'],'uk'=>['Підключити Google','Налаштувати Google'],
         'en'=>['Connect Google','Google settings']] as $lang=>[$connect,$manage]){
    $base='/aivisiory/analysis-workspace?lang='.$lang.'&amp;project_id=7';
    foreach([null,[],['ga4'],['gsc'],['merchant']] as $saved){
        $html=ProjectOverview::render(['overview'=>$overview,'sources'=>$saved],$project,$lang);
        foreach(['standard-google-export','gsc-external-links','pagespeed-connect'] as $hash){
            if(!str_contains($html,'href="'.$base.'#'.$hash.'"'))throw new RuntimeException('Missing import or PageSpeed link');
        }
        if($saved===null){
            if(str_contains($html,'google=1')||!str_contains($html,'<div class="av-source">Merchant Center'))
                throw new RuntimeException('Google OAuth disabled');
            foreach(['ga4','gsc'] as $key)
                if(!str_contains($html,'href="'.$base.'&amp;focus_service='.$key.'#service-workbench"'))
                    throw new RuntimeException('Missing offline import');
            continue;
        }
        $google=$base.'&amp;google=1#';
        if(substr_count($html,'href="'.$google.'google-connect"')!==1 ||
            !str_contains($html,($saved?$manage:$connect).'</a>') || substr_count($html,'data-selected="true"')!==count($saved))
            throw new RuntimeException('Google connection action '.$lang);
        foreach(['ga4','gsc','merchant'] as $key){
            $selected=in_array($key,$saved,true)?' data-selected="true"':'';
            if(!str_contains($html,'<a class="av-source"'.$selected.' href="'.$google.$key.'"'))
                throw new RuntimeException('Google provider link '.$key);
        }
    }
}
echo "PASS 15 localized Google dashboard actions, source links and offline fallback cases\n";
