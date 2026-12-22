<?php
declare(strict_types=1);
require_once __DIR__.'/../src/LocalAnalysis/WorkspaceView.php';
use AIVisiory\LocalAnalysis\WorkspaceView;
$report=['recommendations'=>[['priority'=>'P2','action_code'=>'fix_h1'],['priority'=>'P0','action_code'=>'fix_title']]];
$html=WorkspaceView::actionOverview($report,[],['fix_h1'=>'Fix H1','fix_title'=>'Fix title'],'en');
if(strpos($html,'Next action:</strong> Fix title')===false)throw new RuntimeException('Incorrect priority ordering');
if(strpos($html,'Fix H1')===false||strpos($html,'Findings: 2')===false)throw new RuntimeException('Missing overview');
$escaped=WorkspaceView::actionOverview(['recommendations'=>[['priority'=>'P1','action_code'=>'<script>alert(1)</script>']]],[],[],'ru');
if(strpos($escaped,'<script>')!==false||strpos($escaped,'&lt;script&gt;')===false)throw new RuntimeException('Unescaped action');
if(strpos(WorkspaceView::actionOverview(['recommendations'=>[]],[],[],'uk'),'немає рекомендацій')===false)throw new RuntimeException('Empty localization');
$saved=['recommendations'=>[['priority'=>'P1','problem'=>'Old title','evidence'=>['rule'=>'MISSING_DESCRIPTION']]]];
$overview=WorkspaceView::actionOverview($saved,[],[],'ru');
if(!str_contains($overview,'Проблем: 1')||!str_contains($overview,\AIVisiory\Audit\RuleBook::rule('MISSING_DESCRIPTION','ru')['title']))throw new RuntimeException('Diagnostic recommendation missing');
echo "PASS workspace action overview v305\n";
