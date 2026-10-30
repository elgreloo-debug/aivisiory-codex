<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Growth/OpportunityEngine.php';require_once __DIR__.'/../src/Growth/GscOpportunityService.php';
use AIVisiory\Growth\GscOpportunityService;
$p=GscOpportunityService::payload('2026-09-01','2026-09-28');
if($p['dimensions']!==['page']||$p['rowLimit']!==250)throw new RuntimeException('Wrong GSC dimensions');
$rows=GscOpportunityService::normalize(['rows'=>[['keys'=>['https://example.com/a'],'clicks'=>2,'impressions'=>500,'position'=>8.2],['keys'=>['https://example.com/b'],'clicks'=>-2,'impressions'=>500,'position'=>8.2]]]);
if(count($rows)!==1||$rows[0]['clicks']!==2)throw new RuntimeException('Wrong normalization');
try{GscOpportunityService::payload('a','b',251);throw new RuntimeException('Limit not enforced');}catch(InvalidArgumentException $e){}
echo "GSC opportunity service tests passed\n";
