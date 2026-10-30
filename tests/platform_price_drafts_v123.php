<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/PriceDrafts.php';
use AIVisiory\Platform\PriceDrafts;
$ids=PriceDrafts::serviceIds(__DIR__.'/../config/services.json');assert(count($ids)===35);assert(count(array_unique($ids))===35);
assert(PriceDrafts::parseUsd('0')===0);assert(PriceDrafts::parseUsd('0.000001')===1);assert(PriceDrafts::parseUsd('1.23')===1230000);
assert(PriceDrafts::marginBps(300000,1000000)===7000);
$d=PriceDrafts::validate('page_seo','0.30','1.00',$ids);assert($d['target_margin_bps']===7000);
$above=PriceDrafts::validate('page_seo','0.30','1.01',$ids);if($above['target_margin_bps']<PriceDrafts::MIN_TARGET_MARGIN_BPS)throw new RuntimeException('Margin above target rejected');
foreach([['0.30','0.99'],['0.30','0.999999'],['0.30','0.50']] as [$cost,$price]){try{PriceDrafts::validate('page_seo',$cost,$price,$ids);throw new RuntimeException('Below-target margin accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='TARGET_MARGIN_NOT_MET')throw $e;}}
$guardDb=new class extends PDO { public function __construct(){} public function beginTransaction():bool{throw new RuntimeException('DATABASE_REACHED_BEFORE_DRAFT_VALIDATION');} };
try{PriceDrafts::save($guardDb,['service_id'=>'page_seo','cost_micro_usd'=>300000,'price_micro_usd'=>500000,'target_margin_bps'=>4000],1,0);throw new RuntimeException('Unvalidated low-margin draft accepted');}catch(InvalidArgumentException $e){if($e->getMessage()!=='TARGET_MARGIN_NOT_MET')throw $e;}
foreach(['-1','1e4','0.0000001','1,2',' 1','1000000','01',''] as $bad){try{PriceDrafts::parseUsd($bad);assert(false);}catch(InvalidArgumentException $e){}}
foreach([['unknown','0','1'],['page_seo','2','1'],['page_seo','0','0']] as $bad){try{PriceDrafts::validate(...[...$bad,$ids]);assert(false);}catch(InvalidArgumentException $e){}}
assert(str_contains(file_get_contents(__DIR__.'/../public/platform-admin/pricing.php'),'Security::requireCsrf'));
assert(str_contains(file_get_contents(__DIR__.'/../public/platform-admin/pricing.php'),'PlatformAuth::requireSession'));
assert(str_contains(file_get_contents(__DIR__.'/../sql/018_platform_price_drafts.sql'),'platform_price_draft_audit'));
echo "PriceDrafts offline tests passed\n";
