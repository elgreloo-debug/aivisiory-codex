<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Dashboard/HistoryReturn.php';
require_once __DIR__.'/../src/Seo/IssueLinks.php';
require_once __DIR__.'/../src/Seo/FactorGuide.php';
use AIVisiory\Dashboard\HistoryReturn;
require_once __DIR__.'/../src/Security.php';
require_once __DIR__.'/../src/SessionGuard.php';
use AIVisiory\Security\Security;
use AIVisiory\Security\SessionGuard;
Security::headers();
// This page contains server-rendered inline scripts/styles. Explicit per-response
// nonces keep the strict global CSP while allowing only these trusted blocks.
$cspNonce=base64_encode(random_bytes(18));
header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-".$cspNonce."'; style-src 'self' 'nonce-".$cspNonce."'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');
session_start(Security::sessionOptions(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'));
try {
 $db=SessionGuard::touchAndConnect();$identity=Security::requireIdentity($_SESSION);
 require_once __DIR__.'/../src/Ui/ProjectBar.php';
 $selected=filter_var($_GET['project_id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 $projectOptions=\AIVisiory\Ui\ProjectBar::options($db,$identity['tenant_id'],$identity['user_id'],$selected);
 $csrf=Security::csrfToken();
} catch (Throwable $e) {http_response_code(403);echo 'Access denied';exit;}
$lang=$_GET['lang']??($_SESSION['locale']??'en');
if($lang==='ua')$lang='uk';
if(!in_array($lang,['en','ru','uk'],true))$lang='en';
if (($_GET['plan']??'')==='1') {
 require __DIR__.'/../src/Seo/ProjectPlanScreen.php';
 exit;
}
$dict=json_decode(base64_decode('eyJydSI6IHsidGl0bGUiOiAiU0VPLdCw0L3QsNC70LjQtyDQuCDQv9C70LDQvSDRg9C70YPRh9GI0LXQvdC40LkiLCAic3VidGl0bGUiOiAi0KDQtdC30YPQu9GM0YLQsNGC0YssINC/0YDQuNC+0YDQuNGC0LXRgtGLINC4INCy0YvQv9C+0LvQvdC10L3QuNC1INGA0LXQutC+0LzQtdC90LTQsNGG0LjQuSDigJQg0L3QsCDQvtC00L3QvtC5INGB0YLRgNCw0L3QuNGG0LUuIiwgImxvYWRpbmciOiAi0JfQsNCz0YDRg9C30LrQsCDRgdC+0YXRgNCw0L3RkdC90L3QvtCz0L4g0L7RgtGH0ZHRgtCw4oCmIiwgInByb2dyZXNzIjogItCe0LHRidC40Lkg0L/RgNC+0LPRgNC10YHRgSIsICJmaW5kaW5ncyI6ICLQn9GA0L7QsdC70LXQvNGLINC4INGA0LXQutC+0LzQtdC90LTQsNGG0LjQuCIsICJsaW1pdGF0aW9ucyI6ICLQntCz0YDQsNC90LjRh9C10L3QuNGPINCw0L3QsNC70LjQt9CwIiwgImxpbWl0YXRpb25zX3RleHQiOiAi0JLRi9Cy0L7QtNGLINC+0YHQvdC+0LLQsNC90Ysg0L3QsCDQv9GA0L7QstC10YDQtdC90L3Ri9GFIEhUTUwt0YHQuNCz0L3QsNC70LDRhS4g0J/QvtC30LjRhtC40Lgg0LIg0L/QvtC40YHQutC1LCDQuNC90LTQtdC60YHQsNGG0LjRjyDQuCDRgtGA0LDRhNC40Log0L3QtSDQv9C+0LTRgtCy0LXRgNC20LTQsNGO0YLRgdGPINGN0YLQuNC8INC+0YLRh9GR0YLQvtC8LiDQodGC0LDRgtGD0YEgwqvQktGL0L/QvtC70L3QtdC90L7CuyDQvtC30L3QsNGH0LDQtdGCINC+0YLQvNC10YLQutGDINC/0L7Qu9GM0LfQvtCy0LDRgtC10LvRjywg0LAg0L3QtSDQsNCy0YLQvtC80LDRgtC40YfQtdGB0LrQuCDQv9C+0LTRgtCy0LXRgNC20LTRkdC90L3QvtC1INC40YHQv9GA0LDQstC70LXQvdC40LUuIiwgIm5vdF9zdGFydGVkIjogItCd0LUg0L3QsNGH0LDRgtC+IiwgImluX3Byb2dyZXNzIjogItCSINGA0LDQsdC+0YLQtSIsICJkb25lIjogItCS0YvQv9C+0LvQvdC10L3QviIsICJkaXNtaXNzZWQiOiAi0J7RgtC60LvQvtC90LXQvdC+IiwgImNyaXRpY2FsIjogItCa0YDQuNGC0LjRh9C10YHQutC40LkiLCAiaGlnaCI6ICLQktGL0YHQvtC60LjQuSIsICJtZWRpdW0iOiAi0KHRgNC10LTQvdC40LkiLCAibG93IjogItCd0LjQt9C60LjQuSIsICJpbnZhbGlkX2lkcyI6ICLQo9C60LDQttC40YLQtSDQutC+0YDRgNC10LrRgtC90YvQtSBwcm9qZWN0X2lkLCB1cmxfaWQg0LggY2hlY2tfaWQg0LIg0LDQtNGA0LXRgdC1INC+0YLRh9GR0YLQsC4iLCAiYmFkX3Jlc3BvbnNlIjogItCd0LXQutC+0YDRgNC10LrRgtC90YvQuSDQvtGC0LLQtdGCINGB0LXRgNCy0LXRgNCwIiwgImFwaV9lcnJvciI6ICLQntGI0LjQsdC60LAgQVBJOiAiLCAidG90YWwiOiAi0JLRgdC10LPQviDQt9Cw0LTQsNGHIiwgInJlbWFpbmluZyI6ICLQntGB0YLQsNC70L7RgdGMIiwgIm5vX2ZpbmRpbmdzIjogItCf0YDQvtCx0LvQtdC80YssINGC0YDQtdCx0YPRjtGJ0LjQtSDQtNC10LnRgdGC0LLQuNC5LCDQvdC1INC+0LHQvdCw0YDRg9C20LXQvdGLLiIsICJldmlkZW5jZSI6ICLQntGB0L3QvtCy0LDQvdC40LU6ICIsICJ2ZXJpZnkiOiAi0JrQsNC6INC/0YDQvtCy0LXRgNC40YLRjDogIiwgInN0YXR1cyI6ICLQodGC0LDRgtGD0YE6ICIsICJzYXZpbmciOiAi0KHQvtGF0YDQsNC90LXQvdC40LXigKYiLCAic2F2ZWQiOiAi0KHRgtCw0YLRg9GBINGB0L7RhdGA0LDQvdGR0L0iLCAic3RhbGUiOiAi0J3QtdC60L7RgtC+0YDRi9C1INGB0YLQsNGA0YvQtSDQvtGC0LzQtdGC0LrQuCDRg9GB0YLQsNGA0LXQu9C4INC/0L7RgdC70LUg0LjQt9C80LXQvdC10L3QuNGPINGA0LXQutC+0LzQtdC90LTQsNGG0LjQuS4g0J/RgNC+0LLQtdGA0YzRgtC1INC40YUg0L/QvtCy0YLQvtGA0L3Qvi4iLCAibG9hZGVkIjogItCh0L7RhdGA0LDQvdGR0L3QvdGL0Lkg0L7RgtGH0ZHRgiDQt9Cw0LPRgNGD0LbQtdC9IiwgInByb2plY3RzIjogItCaINC/0YDQvtC10LrRgtCw0LwifSwgImVuIjogeyJ0aXRsZSI6ICJTRU8gYW5hbHlzaXMgYW5kIGFjdGlvbiBwbGFuIiwgInN1YnRpdGxlIjogIkZpbmRpbmdzLCBwcmlvcml0aWVzIGFuZCByZWNvbW1lbmRhdGlvbiBwcm9ncmVzcyBvbiBvbmUgcGFnZS4iLCAibG9hZGluZyI6ICJMb2FkaW5nIHNhdmVkIHJlcG9ydOKApiIsICJwcm9ncmVzcyI6ICJPdmVyYWxsIHByb2dyZXNzIiwgImZpbmRpbmdzIjogIkZpbmRpbmdzIGFuZCByZWNvbW1lbmRhdGlvbnMiLCAibGltaXRhdGlvbnMiOiAiQW5hbHlzaXMgbGltaXRhdGlvbnMiLCAibGltaXRhdGlvbnNfdGV4dCI6ICJGaW5kaW5ncyByZWx5IG9uIHZlcmlmaWVkIEhUTUwgc2lnbmFscy4gUmFua2luZ3MsIGluZGV4aW5nIGFuZCB0cmFmZmljIGFyZSBub3QgY29uZmlybWVkIGJ5IHRoaXMgcmVwb3J0LiDigJxEb25l4oCdIG1lYW5zIHRoZSB1c2VyIG1hcmtlZCB0aGUgdGFzaywgbm90IHRoYXQgYSBmaXggd2FzIGF1dG9tYXRpY2FsbHkgdmVyaWZpZWQuIiwgIm5vdF9zdGFydGVkIjogIk5vdCBzdGFydGVkIiwgImluX3Byb2dyZXNzIjogIkluIHByb2dyZXNzIiwgImRvbmUiOiAiRG9uZSIsICJkaXNtaXNzZWQiOiAiRGlzbWlzc2VkIiwgImNyaXRpY2FsIjogIkNyaXRpY2FsIiwgImhpZ2giOiAiSGlnaCIsICJtZWRpdW0iOiAiTWVkaXVtIiwgImxvdyI6ICJMb3ciLCAiaW52YWxpZF9pZHMiOiAiUHJvdmlkZSB2YWxpZCBwcm9qZWN0X2lkLCB1cmxfaWQgYW5kIGNoZWNrX2lkIGluIHRoZSByZXBvcnQgVVJMLiIsICJiYWRfcmVzcG9uc2UiOiAiSW52YWxpZCBzZXJ2ZXIgcmVzcG9uc2UiLCAiYXBpX2Vycm9yIjogIkFQSSBlcnJvcjogIiwgInRvdGFsIjogIlRvdGFsIHRhc2tzIiwgInJlbWFpbmluZyI6ICJSZW1haW5pbmciLCAibm9fZmluZGluZ3MiOiAiTm8gYWN0aW9uYWJsZSBmaW5kaW5ncyBkZXRlY3RlZC4iLCAiZXZpZGVuY2UiOiAiRXZpZGVuY2U6ICIsICJ2ZXJpZnkiOiAiSG93IHRvIHZlcmlmeTogIiwgInN0YXR1cyI6ICJTdGF0dXM6ICIsICJzYXZpbmciOiAiU2F2aW5n4oCmIiwgInNhdmVkIjogIlN0YXR1cyBzYXZlZCIsICJzdGFsZSI6ICJTb21lIHByZXZpb3VzIHByb2dyZXNzIHJlY29yZHMgYXJlIHN0YWxlIGFmdGVyIHJlY29tbWVuZGF0aW9ucyBjaGFuZ2VkLiBSZXZpZXcgdGhlbSBhZ2Fpbi4iLCAibG9hZGVkIjogIlNhdmVkIHJlcG9ydCBsb2FkZWQiLCAicHJvamVjdHMiOiAiUHJvamVjdHMifSwgInVrIjogeyJ0aXRsZSI6ICJTRU8t0LDQvdCw0LvRltC3INGWINC/0LvQsNC9INC/0L7QutGA0LDRidC10L3RjCIsICJzdWJ0aXRsZSI6ICLQoNC10LfRg9C70YzRgtCw0YLQuCwg0L/RgNGW0L7RgNC40YLQtdGC0Lgg0Lkg0LLQuNC60L7QvdCw0L3QvdGPINGA0LXQutC+0LzQtdC90LTQsNGG0ZbQuSDigJQg0L3QsCDQvtC00L3RltC5INGB0YLQvtGA0ZbQvdGG0ZYuIiwgImxvYWRpbmciOiAi0JfQsNCy0LDQvdGC0LDQttC10L3QvdGPINC30LHQtdGA0LXQttC10L3QvtCz0L4g0LfQstGW0YLRg+KApiIsICJwcm9ncmVzcyI6ICLQl9Cw0LPQsNC70YzQvdC40Lkg0L/RgNC+0LPRgNC10YEiLCAiZmluZGluZ3MiOiAi0J/RgNC+0LHQu9C10LzQuCDRgtCwINGA0LXQutC+0LzQtdC90LTQsNGG0ZbRlyIsICJsaW1pdGF0aW9ucyI6ICLQntCx0LzQtdC20LXQvdC90Y8g0LDQvdCw0LvRltC30YMiLCAibGltaXRhdGlvbnNfdGV4dCI6ICLQktC40YHQvdC+0LLQutC4INKR0YDRg9C90YLRg9GO0YLRjNGB0Y8g0L3QsCDQv9C10YDQtdCy0ZbRgNC10L3QuNGFIEhUTUwt0YHQuNCz0L3QsNC70LDRhS4g0J/QvtC30LjRhtGW0Zcg0LIg0L/QvtGI0YPQutGDLCDRltC90LTQtdC60YHQsNGG0ZbRjyDRliDRgtGA0LDRhNGW0Log0YbQuNC8INC30LLRltGC0L7QvCDQvdC1INC/0ZbQtNGC0LLQtdGA0LTQttGD0Y7RgtGM0YHRjy4g0KHRgtCw0YLRg9GBIMKr0JLQuNC60L7QvdCw0L3QvsK7INC+0LfQvdCw0YfQsNGUINC/0L7Qt9C90LDRh9C60YMg0LrQvtGA0LjRgdGC0YPQstCw0YfQsCwg0LAg0L3QtSDQsNCy0YLQvtC80LDRgtC40YfQvdC1INC/0ZbQtNGC0LLQtdGA0LTQttC10L3QvdGPINCy0LjQv9GA0LDQstC70LXQvdC90Y8uIiwgIm5vdF9zdGFydGVkIjogItCd0LUg0YDQvtC30L/QvtGH0LDRgtC+IiwgImluX3Byb2dyZXNzIjogItCjINGA0L7QsdC+0YLRliIsICJkb25lIjogItCS0LjQutC+0L3QsNC90L4iLCAiZGlzbWlzc2VkIjogItCS0ZbQtNGF0LjQu9C10L3QviIsICJjcml0aWNhbCI6ICLQmtGA0LjRgtC40YfQvdC40LkiLCAiaGlnaCI6ICLQktC40YHQvtC60LjQuSIsICJtZWRpdW0iOiAi0KHQtdGA0LXQtNC90ZbQuSIsICJsb3ciOiAi0J3QuNC30YzQutC40LkiLCAiaW52YWxpZF9pZHMiOiAi0KPQutCw0LbRltGC0Ywg0LrQvtGA0LXQutGC0L3RliBwcm9qZWN0X2lkLCB1cmxfaWQg0ZYgY2hlY2tfaWQg0LIg0LDQtNGA0LXRgdGWINC30LLRltGC0YMuIiwgImJhZF9yZXNwb25zZSI6ICLQndC10LrQvtGA0LXQutGC0L3QsCDQstGW0LTQv9C+0LLRltC00Ywg0YHQtdGA0LLQtdGA0LAiLCAiYXBpX2Vycm9yIjogItCf0L7QvNC40LvQutCwIEFQSTogIiwgInRvdGFsIjogItCj0YHRjNC+0LPQviDQt9Cw0LLQtNCw0L3RjCIsICJyZW1haW5pbmciOiAi0JfQsNC70LjRiNC40LvQvtGB0Y8iLCAibm9fZmluZGluZ3MiOiAi0J/RgNC+0LHQu9C10LwsINGJ0L4g0L/QvtGC0YDQtdCx0YPRjtGC0Ywg0LTRltC5LCDQvdC1INCy0LjRj9Cy0LvQtdC90L4uIiwgImV2aWRlbmNlIjogItCf0ZbQtNGB0YLQsNCy0LA6ICIsICJ2ZXJpZnkiOiAi0K/QuiDQv9C10YDQtdCy0ZbRgNC40YLQuDogIiwgInN0YXR1cyI6ICLQodGC0LDRgtGD0YE6ICIsICJzYXZpbmciOiAi0JfQsdC10YDQtdC20LXQvdC90Y/igKYiLCAic2F2ZWQiOiAi0KHRgtCw0YLRg9GBINC30LHQtdGA0LXQttC10L3QviIsICJzdGFsZSI6ICLQlNC10Y/QutGWINC/0L7Qv9C10YDQtdC00L3RliDQv9C+0LfQvdCw0YfQutC4INC30LDRgdGC0LDRgNGW0LvQuCDQv9GW0YHQu9GPINC30LzRltC90Lgg0YDQtdC60L7QvNC10L3QtNCw0YbRltC5LiDQn9C10YDQtdCy0ZbRgNGC0LUg0ZfRhSDQv9C+0LLRgtC+0YDQvdC+LiIsICJsb2FkZWQiOiAi0JfQsdC10YDQtdC20LXQvdC40Lkg0LfQstGW0YIg0LfQsNCy0LDQvdGC0LDQttC10L3QviIsICJwcm9qZWN0cyI6ICLQlNC+INC/0YDQvtGU0LrRgtGW0LIifX0='),true,512,JSON_THROW_ON_ERROR)[$lang];
?><!doctype html>
<html lang="<?=htmlspecialchars($lang,ENT_QUOTES,'UTF-8')?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory — <?=htmlspecialchars($dict['title'],ENT_QUOTES,'UTF-8')?></title>
<style nonce="<?=htmlspecialchars($cspNonce,ENT_QUOTES,'UTF-8')?>">
:root{font-family:system-ui,-apple-system,Segoe UI,sans-serif;color:#193452;background:#f3f8fc}*{box-sizing:border-box}body{margin:0}main{max-width:1100px;margin:32px auto;padding:0 18px}h1{font-size:clamp(25px,4vw,35px)}.panel{background:white;border:1px solid #dce9f4;border-radius:16px;padding:22px;margin:16px 0;box-shadow:0 5px 18px #12345609}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}.metric{background:#edf7fd;border-radius:12px;padding:14px}.metric strong{display:block;font-size:26px;color:#007bb7}.item{border-top:1px solid #e5edf4;padding:18px 0}.item h3{margin:5px 0}.meta{font-size:13px;color:#536c82}.priority{font-weight:700;color:#ab5610}.error{color:#b42318}.ok{color:#067647}.status{padding:8px;border:1px solid #aac4d5;border-radius:8px;background:white;max-width:100%}button{background:#009fe3;color:white;border:0;border-radius:8px;padding:10px 16px;cursor:pointer}button:disabled{opacity:.5;cursor:wait}p{line-height:1.55}.notice{border-left:4px solid #009fe3;padding-left:12px}a{color:#007bb7}@media(max-width:600px){main{margin:16px auto}.panel{padding:16px}}
main{overflow-wrap:anywhere}button,.status{font:inherit;min-height:44px}button{background:#00638d}a{color:#005f88}:focus-visible{outline:3px solid #164ba1;outline-offset:3px}
#actions .item{scroll-margin-top:1rem}#snapshot li{padding:.6rem 0;border-bottom:1px solid #dce9f4}
#snapshot summary,summary{cursor:pointer}#snapshot ul{margin:0;padding:0;list-style:none}
#filters-reset{margin:.6rem 0}#snapshot small{display:block;color:#465d73}
#snapshot a,nav a{display:inline-block;padding:.5rem .3rem}
@media(max-width:540px){.grid{grid-template-columns:repeat(2,minmax(0,1fr))}.metric{padding:.65rem}.status,button{width:100%;margin:.35rem 0}}
#next-actions{border-top:3px solid #7055db;overflow-wrap:anywhere}
#next-actions h2{margin:0}
#next-actions ol{padding-inline-start:1.6rem;margin-bottom:0}
#next-actions li{padding:.6rem .25rem;border-top:1px solid #e3e6f3}
#next-actions li::marker{font-weight:700;color:#563ac1}
#next-actions a{display:inline-block;padding-block:.35rem;font-weight:600;text-underline-offset:.2em}
.plan-counts{display:flex;gap:.5rem;flex-wrap:wrap}
.plan-counts span{padding:.25rem .7rem;border-radius:.65rem;font-size:.92rem;background:#eef2f8;color:#344567}
.plan-counts span:first-child{background:#eeeaff;color:#49319a}
</style><script src="/aivisiory/assets/js/seo-check-text.js"></script><link rel="icon" type="image/svg+xml" href="/aivisiory/assets/favicon.svg"><link rel="stylesheet" href="/aivisiory/assets/css/vision.css"><script defer src="/aivisiory/assets/js/vision.js"></script><link rel="stylesheet" href="/aivisiory/assets/css/grid.css"></head><body><main><nav aria-label="Language"><a href="?<?=htmlspecialchars(http_build_query(array_merge($_GET,['lang'=>'en'])),ENT_QUOTES,'UTF-8')?>">EN</a> · <a href="?<?=htmlspecialchars(http_build_query(array_merge($_GET,['lang'=>'ru'])),ENT_QUOTES,'UTF-8')?>">RU</a> · <a href="?<?=htmlspecialchars(http_build_query(array_merge($_GET,['lang'=>'uk'])),ENT_QUOTES,'UTF-8')?>">UA</a></nav><?=\AIVisiory\Ui\ProjectBar::render($projectOptions,(int)($_GET['project_id']??0),$lang,'reports')?><h1><?=htmlspecialchars($dict['title'],ENT_QUOTES,'UTF-8')?></h1><p><?=htmlspecialchars($dict['subtitle'],ENT_QUOTES,'UTF-8')?></p><div id="message" role="status" aria-live="polite"><?=htmlspecialchars($dict['loading'],ENT_QUOTES,'UTF-8')?></div><section class="panel" id="snapshot" hidden></section><section class="panel" id="overview" hidden><h2><?=htmlspecialchars($dict['progress'],ENT_QUOTES,'UTF-8')?></h2><div class="grid" id="metrics"></div></section><section class="panel" id="a01" hidden></section><section class="panel" id="factor-coverage" hidden><h2 id="factor-coverage-heading"></h2><p id="factor-coverage-description" class="meta"></p><div class="grid" id="factor-coverage-metrics"></div><div id="factor-coverage-categories"></div><details id="factor-catalog" hidden><summary id="factor-catalog-summary"></summary><div class="grid"><label id="factor-search-label" for="factor-search"></label><input class="status" id="factor-search" type="search"><label id="factor-status-label" for="factor-status"></label><select class="status" id="factor-status"><option value="all"></option><option value="measured"></option><option value="OBSERVED">OBSERVED</option><option value="NEEDS_REVIEW">NEEDS_REVIEW</option><option value="NOT_MEASURED">NOT_MEASURED</option></select></div><p id="factor-filter-count" class="meta" role="status" aria-live="polite"></p><div id="factor-catalog-list"></div></details></section><section class="panel" id="findings" hidden><h2><?=htmlspecialchars($dict['findings'],ENT_QUOTES,'UTF-8')?></h2><div class="action-filters" id="action-filters"><label id="priority-filter-label" for="priority-filter"></label> <select id="priority-filter" class="status"><option value="all"></option><option value="critical"></option><option value="high"></option><option value="medium"></option><option value="low"></option></select> <label id="status-filter-label" for="status-filter"></label> <select id="status-filter" class="status"><option value="all"></option><option value="NOT_STARTED"></option><option value="IN_PROGRESS"></option><option value="DONE"></option><option value="DISMISSED"></option></select> <label id="verification-filter-label" for="verification-filter"></label> <select id="verification-filter" class="status"><option value="all"></option><option value="verified"></option><option value="unverified"></option></select><p id="filtered-count" class="meta" role="status" aria-live="polite"></p></div><button id="filters-reset" type="button"></button><div id="actions"></div></section><section class="panel" id="verification" hidden><h2 id="verification-heading"></h2><p id="verification-description" class="meta"></p><button type="button" id="recheck-run"></button> <button type="button" id="verification-load"></button><p id="verification-message" role="status" aria-live="polite"></p><div id="verification-summary" class="grid"></div><div id="verification-details"></div></section><section class="panel"><h2><?=htmlspecialchars($dict['limitations'],ENT_QUOTES,'UTF-8')?></h2><p class="notice"><?=htmlspecialchars($dict['limitations_text'],ENT_QUOTES,'UTF-8')?></p></section><section class="panel" id="project-progress" hidden><h2 id="project-progress-title"></h2><button type="button" id="project-progress-load"></button><p id="project-progress-message" role="status" aria-live="polite"></p><div id="project-progress-metrics" class="grid"></div><p id="project-progress-limit" class="meta"></p></section></main>
<script nonce="<?=htmlspecialchars($cspNonce,ENT_QUOTES,'UTF-8')?>">
(()=>{'use strict';
const t=<?=json_encode($dict,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?>;
const csrf=<?=json_encode($csrf,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const query=new URLSearchParams(location.search);const ids=['project_id','url_id','check_id'];const msg=document.getElementById('message');
const lang=document.documentElement.lang;
const [home,heading,newest,archived,empty,reset,impactTitle,dayLabel,failed,passed,open,allChecks,planMissing]={
 en:['Dashboard','Saved page analysis','Open latest report','Historical report. Task changes are available in the latest report.','No actions match these filters.','Reset filters','Results after changes','days','Issue','Passed','View action','All checks','No compatible action plan is available for this report.'],
 ru:['Личный кабинет','Сохранённый анализ страницы','Открыть последний отчёт','Архивный отчёт. Изменить статусы задач можно в последнем отчёте.','Нет задач по выбранным фильтрам.','Сбросить фильтры','Результаты после изменений','дн.','Проблема','Пройдено','К задаче','Все проверки','Для этого отчёта нет совместимого плана действий.'],
 uk:['Особистий кабінет','Збережений аналіз сторінки','Відкрити останній звіт','Архівний звіт. Змінити статуси завдань можна в останньому звіті.','За вибраними фільтрами завдань немає.','Скинути фільтри','Результати після змін','дн.','Проблема','Пройдено','До завдання','Усі перевірки','Для цього звіту немає сумісного плану дій.']
}[lang];
const {localCheck,localStep}=window.AIVisioryCheckText;
let latestActionData=null,saving=false;
const labels={NOT_STARTED:t.not_started,IN_PROGRESS:t.in_progress,DONE:t.done,DISMISSED:t.dismissed};
const priority={critical:t.critical,high:t.high,medium:t.medium,low:t.low};
const filterText={ru:{priority:'Приоритет',status:'Статус задачи',verification:'Повторная проверка',all:'Все',verified:'Подтверждено исправление',unverified:'Не подтверждено',shown:'Показано'},uk:{priority:'Пріоритет',status:'Статус завдання',verification:'Повторна перевірка',all:'Усі',verified:'Підтверджено виправлення',unverified:'Не підтверджено',shown:'Показано'},en:{priority:'Priority',status:'Task status',verification:'Recheck result',all:'All',verified:'Verified fixed',unverified:'Not verified',shown:'Showing'}}[<?=json_encode($lang)?>];
const filterNodes={priority:document.getElementById('priority-filter'),status:document.getElementById('status-filter'),verification:document.getElementById('verification-filter')};
for(const kind of Object.keys(filterNodes)){document.getElementById(kind+'-filter-label').textContent=filterText[kind];const select=filterNodes[kind];for(const option of select.options){option.textContent=option.value==='all'?filterText.all:(kind==='priority'?priority[option.value]:kind==='status'?labels[option.value]:filterText[option.value]);}select.addEventListener('change',()=>{if(latestActionData)render(latestActionData);});}

const el=(tag,text,cls)=>{const node=document.createElement(tag);node.textContent=String(text??'');if(cls)node.className=cls;return node;};
const valid=ids.every(k=>/^[1-9]\d*$/.test(query.get(k)||''));
if(!valid){msg.textContent=t.invalid_ids;msg.className='error';return;}
const scope=new URLSearchParams(ids.map(k=>[k,query.get(k)]));
const back=el('a','← '+home);
const filters=<?=json_encode((object)HistoryReturn::filters($_GET),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
back.href='/aivisiory/dashboard?'+new URLSearchParams({...filters,lang,project_id:query.get('project_id')})+'#recent-reports';
document.querySelector('main nav').prepend(back);
const projectLink=el('a',({en:'Project SEO plan',ru:'SEO-план проекта',uk:'SEO-план проєкту'})[lang]);
projectLink.href='/aivisiory/seo-action-workspace?'+new URLSearchParams({plan:'1',lang,project_id:query.get('project_id')});
document.querySelector('main nav').append(projectLink);
const resetButton=document.getElementById('filters-reset');
resetButton.textContent=reset;
function clearFilters(){
 for(const node of Object.values(filterNodes))node.value='all';
 if(latestActionData)render(latestActionData);
}
resetButton.addEventListener('click',clearFilters);
const verificationText={en:{heading:'Independent fix verification',description:'Compare the latest two saved HTML checks of this URL. Marking a task done is not proof of a fix.',button:'Verify using saved checks',loading:'Comparing saved checks…',insufficient:'At least two saved checks are required. Run a new page analysis first.',unavailable:'Verification is unavailable.',verified:'Verified fixed',unresolved:'Still present / not rechecked',newIssues:'New issues',date:'Rechecked',none:'No independently verified fixes in the latest comparison.',fixed:'Verified fixed',still:'Still present',missing:'Not rechecked',disclaimer:'This is technical evidence only. It does not prove an increase in traffic or rankings.'},ru:{heading:'Независимая проверка исправлений',description:'Сравнение двух последних сохранённых HTML-проверок этой страницы. Отметка «Выполнено» не доказывает исправление.',button:'Проверить по сохранённым анализам',loading:'Сравниваем сохранённые проверки…',insufficient:'Нужны как минимум две сохранённые проверки. Сначала запустите новый анализ страницы.',unavailable:'Проверка недоступна.',verified:'Подтверждено исправлений',unresolved:'Остались / не проверены',newIssues:'Новые проблемы',date:'Повторная проверка',none:'В последнем сравнении нет независимо подтверждённых исправлений.',fixed:'Исправлено и подтверждено',still:'Проблема осталась',missing:'Не проверено повторно',disclaimer:'Это только техническое подтверждение. Оно не доказывает рост трафика или позиций.'},uk:{heading:'Незалежна перевірка виправлень',description:'Порівняння двох останніх збережених HTML-перевірок сторінки. Позначка «Виконано» не доводить виправлення.',button:'Перевірити за збереженими аналізами',loading:'Порівнюємо збережені перевірки…',insufficient:'Потрібні щонайменше дві збережені перевірки. Спочатку запустіть новий аналіз сторінки.',unavailable:'Перевірка недоступна.',verified:'Підтверджено виправлень',unresolved:'Залишилися / не перевірені',newIssues:'Нові проблеми',date:'Повторна перевірка',none:'В останньому порівнянні немає незалежно підтверджених виправлень.',fixed:'Виправлено та підтверджено',still:'Проблема залишилася',missing:'Не перевірено повторно',disclaimer:'Це лише технічне підтвердження, а не доказ зростання трафіку чи позицій.'}};
const vt=verificationText[<?=json_encode($lang)?>]||verificationText.en;vt.outdated=({en:'The displayed report is not the latest saved check. Open the newest report to verify its fixes.',ru:'Открыт не последний сохранённый анализ. Откройте новейший отчёт для подтверждения исправлений.',uk:'Відкрито не останній збережений аналіз. Відкрийте найновіший звіт для підтвердження виправлень.'})[<?=json_encode($lang)?>];
const vButton=document.getElementById('verification-load'),vMessage=document.getElementById('verification-message'),vSummary=document.getElementById('verification-summary'),vDetails=document.getElementById('verification-details');
document.getElementById('verification-heading').textContent=vt.heading;document.getElementById('verification-description').textContent=vt.description;vButton.textContent=vt.button;
let verifiedFindingIds=new Set();let verificationLoaded=false;const guidanceByFinding=new Map(),outcomeByFinding=new Map();let findingHistory={};
function addVerificationBadge(card,id){if(!verificationLoaded)return;const isFixed=verifiedFindingIds.has(String(id));if(isFixed)card.append(el('p','✓ '+vt.fixed,'ok'));const outcome=outcomeByFinding.get(String(id));if(outcome&&guidanceByFinding.has(String(id)))card.append(el('p',guidanceByFinding.get(String(id)),'notice'));}
async function loadVerification(){vButton.disabled=true;vMessage.textContent=vt.loading;vSummary.replaceChildren();vDetails.replaceChildren();verifiedFindingIds=new Set();findingHistory={};outcomeByFinding.clear();guidanceByFinding.clear();verificationLoaded=false;if(latestActionData)render(latestActionData);
try{const params=new URLSearchParams({project_id:query.get('project_id'),url_id:query.get('url_id')});const response=await fetch('/aivisiory/fix-verification?'+params,{credentials:'same-origin',headers:{Accept:'application/json'}});const payload=await response.json();if(!response.ok)throw Error(vt.unavailable);if(payload.status==='INSUFFICIENT_HISTORY'){vMessage.textContent=vt.insufficient;return;}if(payload.status!=='COMPARABLE'||!payload.verification||payload.verification.source!=='LIVE_HTML_RECHECK')throw Error(vt.unavailable);
const result=payload.verification;const expectedCheck=query.get('check_id');if(expectedCheck && String(result.recheck_id)!==expectedCheck){vMessage.textContent=vt.outdated;return;}findingHistory=payload.timeline?.latest||{};const summary=result.summary||{};for(const [label,value] of [[vt.verified,summary.verified],[vt.unresolved,summary.unresolved],[vt.newIssues,summary.new_issues]]){const node=el('div','','metric');node.append(el('strong',Number.isInteger(value)?value:'—'),el('span',label));vSummary.append(node);}
vDetails.append(el('p',vt.date+': '+String(result.rechecked_at||'—'),'meta'));
const comparisonLabels={en:{before:'Before',after:'After',fixed:'Verified fixed',regression:'New regression',remaining:'Still present',passed:'Still passed',added:'New check',missing:'Not rechecked',baseline:'Baseline'},ru:{before:'Было',after:'Стало',fixed:'Исправлено и подтверждено',regression:'Новая проблема',remaining:'Проблема осталась',passed:'Проверка пройдена',added:'Новая проверка',missing:'Не проверено повторно',baseline:'Исходная проверка'},uk:{before:'Було',after:'Стало',fixed:'Виправлено та підтверджено',regression:'Нова проблема',remaining:'Проблема залишилася',passed:'Перевірку пройдено',added:'Нова перевірка',missing:'Не перевірено повторно',baseline:'Початкова перевірка'}}[<?=json_encode($lang)?>];
vDetails.append(el('p',comparisonLabels.baseline+': '+String(result.baseline_at||'—')+' → '+vt.date+': '+String(result.rechecked_at||'—'),'meta'));
const nextSteps={en:{VERIFIED_FIXED:'Verified by the latest saved recheck. Monitor future checks; task status is managed separately.',REGRESSION:'New problem detected. Review the evidence and create or update the corresponding action.',STILL_PRESENT:'The issue remains. Revisit the recommendation and repeat the check after changes.',STILL_PASSED:'Still passing. No corrective action needed for this check.',NEW_CHECK:'Newly included check. Review the evidence; no historical fix can be inferred.',NOT_RECHECKED:'Not evaluated in the latest check. Run a comparable recheck before claiming a fix.'},ru:{VERIFIED_FIXED:'Последняя сохранённая проверка подтверждает исправление. Следите за будущими проверками; статус задачи управляется отдельно.',REGRESSION:'Обнаружена новая проблема. Изучите данные и создайте или обновите соответствующую задачу.',STILL_PRESENT:'Проблема осталась. Вернитесь к рекомендации и повторите проверку после изменений.',STILL_PASSED:'Проверка по-прежнему пройдена. Исправление не требуется.',NEW_CHECK:'Новая проверка. Изучите данные: историческое исправление не подтверждено.',NOT_RECHECKED:'В последнем анализе эта проверка не выполнялась. Нужна сопоставимая повторная проверка.'},uk:{VERIFIED_FIXED:'Остання збережена перевірка підтверджує виправлення. Стежте за наступними перевірками; статус завдання окремий.',REGRESSION:'Виявлено нову проблему. Перегляньте дані та створіть або оновіть відповідне завдання.',STILL_PRESENT:'Проблема залишилася. Перегляньте рекомендацію та повторіть перевірку після змін.',STILL_PASSED:'Перевірку знову пройдено. Виправлення не потрібне.',NEW_CHECK:'Нова перевірка. Перегляньте дані: історичне виправлення не підтверджене.',NOT_RECHECKED:'У новому аналізі цю перевірку не виконано. Потрібна зіставна повторна перевірка.'}}[<?=json_encode($lang)?>];

const stateNames={VERIFIED_FIXED:comparisonLabels.fixed,REGRESSION:comparisonLabels.regression,STILL_PRESENT:comparisonLabels.remaining,STILL_PASSED:comparisonLabels.passed,NEW_CHECK:comparisonLabels.added,NOT_RECHECKED:comparisonLabels.missing};
for(const change of result.changes||[]){if(!Object.hasOwn(stateNames,change.outcome))continue;
 outcomeByFinding.set(String(change.finding_id),change.outcome);guidanceByFinding.set(String(change.finding_id),nextSteps[change.outcome]);
 const box=el('article','','item');
 if(change.outcome==='VERIFIED_FIXED')box.dataset.fixed=change.finding_id;
 box.append(el('h3',window.AIVisioryCheckText.describe(change.finding_id).name+' ('+change.finding_id+')'+' · '+stateNames[change.outcome]));
 box.append(el('p',comparisonLabels.before+': '+String(change.before_status||'—')+' · '+localCheck({id:change.finding_id,evidence:change.before_evidence||'—'},{}).evidence,'meta'));
 box.append(el('p',comparisonLabels.after+': '+String(change.after_status||'—')+' · '+localCheck({id:change.finding_id,evidence:change.after_evidence||'—'},{}).evidence,'meta'));
 box.append(el('p',nextSteps[change.outcome],'notice'));
 if(query.get('finding')===change.finding_id){
  box.dataset.selectedFinding=change.finding_id;
  vDetails.prepend(box);
 }else vDetails.append(box);
}

for(const entry of result.verified||[]){if(entry.status!=='VERIFIED_FIXED')continue;verifiedFindingIds.add(String(entry.finding_id));vDetails.append(el('p','✓ '+vt.fixed+': '+String(entry.finding_id)+' · '+String(entry.verified_at),'ok'));}
for(const entry of result.unresolved||[]){const label=entry.status==='NOT_RECHECKED'?vt.missing:vt.still;vDetails.append(el('p',label+': '+String(entry.finding_id),'meta'));}
if(!verifiedFindingIds.size)vDetails.append(el('p',vt.none,'meta'));vDetails.append(el('p',vt.disclaimer,'meta'));verificationLoaded=true;vMessage.textContent=vt.date+': '+String(result.rechecked_at||'—');if(latestActionData)render(latestActionData);
}catch{vMessage.textContent=vt.unavailable;}finally{vButton.disabled=false;}}
vButton.addEventListener('click',loadVerification);if(query.get('auto_verify')==='1' && /^[1-9]\d*$/.test(query.get('check_id')||'')){loadVerification();}
// v195: explicit user-initiated, rate-limited live HTML recheck using existing authorized endpoint.
const recheckButton=document.getElementById('recheck-run');
const recheckLabels={en:{run:'Recheck page now',running:'Checking the live page…',failed:'Live recheck failed: ',saved:'New check saved. Loading latest report…'},ru:{run:'Повторно проверить страницу',running:'Проверяем страницу на сайте…',failed:'Ошибка повторной проверки: ',saved:'Новая проверка сохранена. Открываем отчёт…'},uk:{run:'Повторно перевірити сторінку',running:'Перевіряємо сторінку на сайті…',failed:'Помилка повторної перевірки: ',saved:'Нову перевірку збережено. Відкриваємо звіт…'}};
const rt=recheckLabels[<?=json_encode($lang)?>]||recheckLabels.en;
recheckButton.textContent=rt.run;
recheckButton.addEventListener('click',async()=>{
  recheckButton.disabled=true;vButton.disabled=true;vMessage.textContent=rt.running;
  try{
    const body=new URLSearchParams({project_id:query.get('project_id'),url_id:query.get('url_id'),csrf});
    const response=await fetch('/aivisiory/page-check',{method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body});
    if(response.status===429)throw Error('LIMIT');
    let payload;try{payload=await response.json();}catch{throw Error('INVALID_RESPONSE');}
    if(!response.ok||payload.status!=='SAVED_CHECK'||!Number.isSafeInteger(Number(payload.check_id))||Number(payload.check_id)<1)throw Error(String(payload.error||'CHECK_UNAVAILABLE'));
    vMessage.textContent=rt.saved;
    const next=new URL(location.href);next.searchParams.set('check_id',String(payload.check_id));next.searchParams.set('auto_verify','1');next.hash='verification';
    // Navigation loads the new persisted report; verification compares two most recent checks.
    location.assign(next.href);
  }catch(error){vMessage.textContent=rt.failed+(error.message==='LIMIT'
    ?({ru:'Достигнут лимит. Повторите через 15 минут.',uk:'Ліміт вичерпано. Повторіть через 15 хвилин.',en:'Limit reached. Try again in 15 minutes.'})[lang]
    :({ru:'Проверьте доступ к странице и повторите позже.',uk:'Перевірте доступ до сторінки й повторіть пізніше.',en:'Check page access and try again later.'})[lang]);recheckButton.disabled=false;vButton.disabled=false;}
});

const endpoint='/aivisiory/action-progress?lang='+encodeURIComponent(document.documentElement.lang);
async function request(body){const url=endpoint+(body?'':'&'+scope);const opts={credentials:'same-origin',headers:{Accept:'application/json'}};
if(body){opts.method='POST';opts.body=body;}
const res=await fetch(url,opts);let data;try{data=await res.json();}catch{throw Error(t.bad_response);}
if(data.error==='STALE_REPORT')throw Error(vt.outdated);
if(data.error==='ACTION_PLAN_NOT_AVAILABLE')throw Error(planMissing);
if(!res.ok||data.status!=='OK')throw Error(t.api_error+(data.error||res.status));return data;}
const factorLabels={ru:{heading:'Покрытие 349 SEO/GEO-факторов',description:'Измерения — не подтверждение полного SEO-соответствия. Отсутствие данных не означает, что ошибок нет.',measured:'Измерено',missing:'Нет измерений',review:'Требуют проверки',categories:'Категории',catalog:'Все 349 факторов: доказательства и рекомендации',search:'Поиск факторов',status:'Статус фактора',showing:'Показано',source:'Источник',evidence:'Доказательства',recommendation:'Рекомендация',limitation:'Ограничение',none:'Измените поиск или фильтр.'},uk:{heading:'Покриття 349 SEO/GEO-факторів',description:'Вимірювання не доводять повної SEO-відповідності. Відсутність даних не означає відсутність проблем.',measured:'Виміряно',missing:'Без вимірювань',review:'Потребують перевірки',categories:'Категорії',catalog:'Усі 349 факторів: докази та рекомендації',search:'Пошук факторів',status:'Статус фактора',showing:'Показано',source:'Джерело',evidence:'Докази',recommendation:'Рекомендація',limitation:'Обмеження',none:'Змініть пошук або фільтр.'},en:{heading:'Coverage of 349 SEO/GEO factors',description:'Measurements do not prove complete SEO compliance. Missing data does not mean a factor passed.',measured:'Measured',missing:'Not measured',review:'Needs review',categories:'Categories',catalog:'All 349 factors: evidence and recommendations',search:'Search factors',status:'Factor status',showing:'Showing',source:'Source',evidence:'Evidence',recommendation:'Recommendation',limitation:'Limitation',none:'Change the search or filter.'}}[<?=json_encode($lang)?>];
const factorGuide=<?=json_encode(\AIVisiory\Seo\FactorGuide::routes($lang),JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE)?>;
const issueServices=<?=json_encode(\AIVisiory\Seo\IssueLinks::routes(),JSON_THROW_ON_ERROR)?>;
const serviceNames=<?=json_encode(array_map(static fn($s)=>\AIVisiory\ServiceWorkbench\Catalog::title($s['id'],$lang,[$s['id']=>$s]),\AIVisiory\ServiceWorkbench\Catalog::all()),JSON_THROW_ON_ERROR|JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE)?>;
function issueLinks(card,key,rows,guide=null){
 const links=el('div','','av-issue-links'),services=issueServices[key]||[];
 const current=rows.find(row=>row.factor_id===key);
 const targets=services.length?services:(guide?[guide.service]:[]);
 for(const service of targets){
  if(current?.status==='NOT_MEASURED'&&service===guide?.service)continue;
  const params=new URLSearchParams({project_id:query.get('project_id'),lang,focus_service:service});
  if((services.length||guide?.page)&&query.get('url_id'))params.set('url_id',query.get('url_id'));
  const a=el('a',serviceNames[service]+' →');
  a.href='/aivisiory/analysis-workspace?'+params+'#service-workbench';links.append(a);
 }
 const primary={http_status:'A01',title:'B01',meta_description:'B02',h1:'B03',canonical:'A07',image_alt:'B14',html_lang:'N11',viewport:'A16'}[key];
 const peers=rows.filter(row=>row.factor_id!==key&&row.status==='NEEDS_REVIEW'&&
  (services.length?issueServices[row.factor_id]?.[0]===services[0]:guide&&factorGuide[row.factor_id]?.service===guide.service));
 const target=rows.find(row=>row.factor_id===primary);
 for(const row of (target?[target,...peers.filter(peer=>peer!==target)]:peers).slice(0,2)){
  const id='factor-'+row.factor_id,a=el('a',row.factor_id+' · '+row.name+' →');a.href='#'+id;
  a.onclick=event=>{
   if(event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
   event.preventDefault();
   if(location.hash===a.hash)openFactorTarget();
   else location.hash=id;
  };links.append(a);
 }
 if(links.childElementCount)card.append(links);
}
function renderFactorCoverage(data){const section=document.getElementById('factor-coverage'),coverage=data.factor_coverage;
 if(!coverage||coverage.total!==349){section.hidden=true;return;}
 section.hidden=false;document.getElementById('factor-coverage-heading').textContent=factorLabels.heading;
 document.getElementById('factor-coverage-description').textContent=factorLabels.description;
 const metrics=document.getElementById('factor-coverage-metrics');metrics.replaceChildren();
 const complete=coverage.factors?.length===349;
 for(const [suffix,label,value] of [['measured',factorLabels.measured,coverage.measured],['missing',factorLabels.missing,coverage.not_measured],['review',factorLabels.review,coverage.needs_review]]){
  const node=el(complete?'a':'div','','metric');
  if(complete){
   node.href='#factor-'+suffix;
   node.onclick=()=>{if(location.hash===node.hash)openFactorTarget()};
  }
  node.append(el('strong',String(value)),el('span',label));metrics.append(node);
 }
 const categories=document.getElementById('factor-coverage-categories');categories.replaceChildren();
 categories.append(el('h3',factorLabels.categories));
 for(const [name,entry] of Object.entries(coverage.by_category||{})){categories.append(el('p',name+': '+String(entry.measured)+' / '+String(entry.total),'meta'));}
 const catalog=document.getElementById('factor-catalog'),rows=Array.isArray(coverage.factors)?coverage.factors:[];
 catalog.hidden=rows.length!==349;if(rows.length!==349)return;
 document.getElementById('factor-catalog-summary').textContent=factorLabels.catalog;
 const search=document.getElementById('factor-search'),status=document.getElementById('factor-status'),list=document.getElementById('factor-catalog-list');
 document.getElementById('factor-search-label').textContent=factorLabels.search;document.getElementById('factor-status-label').textContent=factorLabels.status;
 for(const option of status.options){if(option.value==='all')option.textContent=<?=json_encode(['en'=>'All','ru'=>'Все','uk'=>'Усі'][$lang])?>;else option.textContent=option.value==='measured'?factorLabels.measured:option.value==='OBSERVED'?({ru:'Наблюдения',uk:'Спостереження',en:'Observations'})[lang]:option.value==='NEEDS_REVIEW'?factorLabels.review:factorLabels.missing;}
 const order={NEEDS_REVIEW:0,OBSERVED:1,NOT_MEASURED:2};
 const ordered=[...rows].sort((a,b)=>order[a.status]-order[b.status]);
 const draw=()=>{const term=search.value.trim().toLocaleLowerCase();const filtered=ordered.filter(row=>(status.value==='all'||row.status===status.value||(status.value==='measured'&&['OBSERVED','NEEDS_REVIEW'].includes(row.status)))&&(!term||(String(row.factor_id)+' '+String(row.name)+' '+String(row.category)).toLocaleLowerCase().includes(term)));list.replaceChildren();document.getElementById('factor-filter-count').textContent=factorLabels.showing+': '+filtered.length+' / 349';
  if(!filtered.length){list.append(el('p',factorLabels.none,'meta'));return;}
  for(const row of filtered){const card=el('details','','item');card.id='factor-'+row.factor_id;
   const statusText=[...status.options].find(opt=>opt.value===row.status)?.textContent||row.status;
   card.append(el('summary',String(row.factor_id)+' · '+String(row.name)+' — '+statusText));
   const guide=factorGuide[row.factor_id];
   if(row.status==='NOT_MEASURED'&&guide){
    const params=new URLSearchParams({project_id:query.get('project_id'),lang,focus_service:guide.service});
    if(guide.page&&query.get('url_id'))params.set('url_id',query.get('url_id'));
    const tip=el('p',({ru:'Для расчёта нужны ',uk:'Для розрахунку потрібні ',en:'Required input · '})[lang]+guide.input);
    if(guide.field)tip.append(' ',el('code',guide.field));
    const link=el('a',guide.title+' →');
    link.href='/aivisiory/analysis-workspace?'+params+'#service-workbench';
    tip.append(' · ',link);card.append(tip);
   }
   issueLinks(card,row.factor_id,rows,guide);
   const sources={HTML_ONLY:'HTML',HTTP_CAPTURE:({ru:'Ответ сервера',uk:'Відповідь сервера',en:'HTTP response'})[lang]};
   card.append(el('p',factorLabels.source+': '+(sources[row.source]||guide?.input||'—'),'meta'));
   if(Object.keys(row.evidence||{}).length){
    const facts=el('details','');facts.append(el('summary',factorLabels.evidence+' (JSON)'),el('p',JSON.stringify(row.evidence)));card.append(facts);
   }
   card.append(el('p',factorLabels.recommendation+': '+String(row.recommendation||'—')));
   card.append(el('p',factorLabels.limitation+': '+String(row.limitation||'—'),'meta'));list.append(card);}
 };
 search.oninput=draw;status.onchange=draw;draw();
}
function renderSnapshot(data){
 const section=document.getElementById('snapshot'),snapshot=data.snapshot;
 if(!snapshot)return;
 const expanded=section.querySelector('details')?.open;
 section.hidden=false;
 section.replaceChildren(el('h2',heading),el('strong',snapshot.url),el('small',snapshot.checked_at+' · #'+data.check_id));
 if(data.latest_check_id&&data.check_id!==data.latest_check_id){
  const link=el('a',newest),url=new URL(location.href);
  url.searchParams.set('check_id',String(data.latest_check_id));url.searchParams.delete('auto_verify');url.hash='';
  link.href=url.href;link.id='latest-report';
  section.append(el('p',archived,'notice'),link);
 }
 const details=el('details'),list=el('ul');
 details.open=Boolean(expanded);details.append(el('summary',allChecks+' · '+snapshot.checks.length),list);
 for(const original of snapshot.checks){
  const check=localCheck(original,{}),item=el('li');
  item.append(el('strong',check.id+' · '+(check.status==='PASS'?passed:failed),check.status==='PASS'?'ok':'error'),el('small',check.evidence));
  if(data.action_plan.some(step=>step.finding_id===check.id)){
   const link=actionLink(open,check.id);
   item.append(link);
  }
  list.append(item);
 }
 if(snapshot.checks.length)section.append(details);
}
function actionLink(text,id){
 const link=el('a',text);
 link.href='#action-'+id;
 link.addEventListener('click',event=>{
  event.preventDefault();
  clearFilters();
  document.getElementById('action-'+id)?.focus();
 });
 return link;
}
const focusPlan=el('section','','panel');
focusPlan.id='next-actions';
focusPlan.hidden=true;
focusPlan.setAttribute('aria-labelledby','next-title');
document.getElementById('overview').after(focusPlan);
const copy={
 ru:['С чего начать','Открыто','Отмечено выполненными','Отложено','Повторная проблема','Активных задач нет','Проверить результат','Статус задачи не подтверждает исправление. Сравните проверки страницы.','По всей странице, до трёх задач. Сначала важные, затем при равном приоритете — повторные и начатые.'],
 uk:['З чого почати','Відкрито','Позначено виконаними','Відкладено','Повторна проблема','Активних завдань немає','Перевірити результат','Статус завдання не підтверджує виправлення. Порівняйте перевірки сторінки.','До трьох завдань для всієї сторінки. Спочатку важливі, за однакового пріоритету — повторні й розпочаті.'],
 en:['Where to start','Open','Marked done','Dismissed','Recurring issue','No active tasks','Check results','Task status does not confirm a fix. Compare page checks.','Up to three tasks for the whole page. Highest priority first, then recurring issues and work in progress within each priority.']
}[lang];
function renderNextActions(data){
 focusPlan.replaceChildren();
 focusPlan.hidden=data.latest_check_id!==data.check_id||!data.action_plan.length;
 if(focusPlan.hidden)return;
 const recurring=s=>Boolean(findingHistory[s.finding_id]?.reappeared);
 const rank=s=>({critical:0,high:1,medium:2,low:3})[String(s.priority).toLowerCase()]??4;
 const active=data.action_plan.filter(s=>['IN_PROGRESS','NOT_STARTED'].includes(s.status)&&!verifiedFindingIds.has(s.finding_id));
 active.sort((a,b)=>rank(a)-rank(b)||Number(recurring(b))-Number(recurring(a))||
  Number(b.status==='IN_PROGRESS')-Number(a.status==='IN_PROGRESS'));
 const title=el('h2',copy[0]);title.id='next-title';
 const counts=el('p','','plan-counts');
 const done=data.completion.completed;
 for(const [label,n] of [[copy[1],active.length],[copy[2],done],[copy[3],data.completion.dismissed]]){
  counts.append(el('span',label+' · '+n));
 }
 focusPlan.append(title,counts,el('p',active.length?copy[8]:copy[5],'meta'));
 if(active.length){
  const list=el('ol');
  for(const raw of active.slice(0,3)){
   const step=localStep(raw),item=el('li');
   const link=actionLink(step.finding_id==='http_status'&&data.a01?data.a01.action:step.action,step.finding_id);
   const tags=[priority[step.priority]||step.priority,labels[step.status]];
   if(recurring(step))tags.push(copy[4]);
   item.append(link,el('div',tags.join(' · '),'meta'));
   list.append(item);
  }
  focusPlan.append(list);
 }
 if(done){
  const link=el('a',copy[6]);link.href='#verification';
  link.addEventListener('click',event=>{event.preventDefault();vButton.focus();});
  focusPlan.append(el('p',copy[7],'meta'),link);
 }
}
function render(data){
 if(data!==latestActionData)renderSnapshot(data);
 const panel=document.getElementById('a01');panel.replaceChildren();panel.hidden=!data.a01;
 if(data.a01){
  panel.append(el('h2',data.a01.title));
  for(const line of data.a01.lines)panel.append(el('p',line));
  const link=el('a',data.a01.download);link.href=endpoint+'&'+scope+'&format=a01-pdf';panel.append(link);
 }
 latestActionData=data;renderNextActions(data);renderFactorCoverage(data);document.getElementById('verification').hidden=false;document.getElementById('overview').hidden=false;document.getElementById('findings').hidden=false;
const metrics=document.getElementById('metrics');metrics.replaceChildren();const c=data.completion||{};
for(const [label,value] of [[t.total,c.total||0],[t.done,c.completed||0],[t.in_progress,c.in_progress||0],[t.remaining,c.remaining||0]]){const div=el('div','','metric');div.append(el('strong',value),el('span',label));metrics.append(div);}
const list=document.getElementById('actions');list.replaceChildren();const plan=(data.action_plan||[]).filter(step=>{
 const p=filterNodes.priority.value,st=filterNodes.status.value,v=filterNodes.verification.value;
 return (p==='all'||String(step.priority).toLowerCase()===p)&&(st==='all'||step.status===st)&&(v==='all'||(v==='verified' ? verificationLoaded&&verifiedFindingIds.has(String(step.finding_id)) : verificationLoaded&&!verifiedFindingIds.has(String(step.finding_id))));
});
document.getElementById('filtered-count').textContent=filterText.shown+': '+plan.length+' / '+(data.action_plan||[]).length+(filterNodes.verification.value!=='all'&&!verificationLoaded?' · '+({en:'Load recheck results to filter verified fixes',ru:'Загрузите повторную проверку для фильтра подтверждений',uk:'Завантажте повторну перевірку для фільтра підтверджень'})[<?=json_encode($lang)?>]:'');
// Resolved issues disappear from the current action plan. Show their evidence without a status editor.
if(verificationLoaded&&filterNodes.verification.value==='verified'&&filterNodes.priority.value==='all'&&filterNodes.status.value==='all'){
 const current=new Set(plan.map(step=>String(step.finding_id)));
 for(const item of vDetails.querySelectorAll('[data-fixed]')){
  if(!current.has(item.dataset.fixed))list.append(item.cloneNode(true));
 }
 if(list.childElementCount){
  document.getElementById('filtered-count').textContent=vt.fixed+': '+(list.childElementCount+plan.length);
  if(!plan.length)return;
 }
}
if(!plan.length){list.append(el('p',data.action_plan.length?empty:t.no_findings));return;}
for(const raw of plan){const step=localStep(raw);const card=el('article','','item');card.id='action-'+step.finding_id;card.tabIndex=-1;card.append(el('div',(priority[step.priority]||step.priority)+' · '+step.finding_id,'priority'),el('h3',step.finding_id==='http_status'&&data.a01?data.a01.action:step.action),el('p',t.evidence+step.evidence),el('p',t.verify+step.verification,'meta'));
issueLinks(card,step.finding_id,data.factor_coverage?.factors||[]);
if(step.status==='DONE'&&step.status_updated_at){card.append(el('p',({en:'Marked complete: ',ru:'Отмечено выполненным: ',uk:'Позначено виконаним: '})[<?=json_encode($lang)?>]+step.status_updated_at+' · '+({en:'Not independently verified',ru:'Не подтверждено повторной проверкой',uk:'Не підтверджено повторною перевіркою'})[<?=json_encode($lang)?>],'meta'));}
const select=el('select','','status');select.setAttribute('aria-label',t.status+step.finding_id);
for(const [value,label] of Object.entries(labels)){const option=el('option',label);option.value=value;select.append(option);}select.value=labels[step.status]?step.status:'NOT_STARTED';
const readOnly=data.latest_check_id!==data.check_id;
select.disabled=readOnly||saving;
select.addEventListener('change',async()=>{
 if(saving||readOnly){select.value=step.status;return;}
 saving=true;
 const controls=()=>document.querySelectorAll('#actions select');
 controls().forEach(node=>node.disabled=true);
 msg.textContent=t.saving;msg.className='';
 try{
  const body=new URLSearchParams(scope);
  body.set('csrf',csrf);body.set('finding_id',step.finding_id);body.set('status',select.value);
  const updated=await request(body);
  render(updated);msg.textContent=t.saved;msg.className='ok';
 }catch(e){
  select.value=step.status;msg.textContent=e.message;msg.className='error';
  if(e.message===vt.outdated){
   try{render(await request(null));}catch{location.reload();}
  }
 }finally{
  saving=false;
  controls().forEach(node=>node.disabled=latestActionData.latest_check_id!==latestActionData.check_id);
  const target=document.getElementById(card.id)?.querySelector('select');
  (target&&!target.disabled?target:resetButton).focus({preventScroll:true});
 }
});
card.append(select);addVerificationBadge(card,step.finding_id);
const historical=findingHistory[String(step.finding_id)];
if(historical){const hLabel=({en:'History',ru:'История',uk:'Історія'})[<?=json_encode($lang)?>];const repeatLabel=({en:'Problem reappeared after a verified fix',ru:'Проблема появилась снова после подтверждённого исправления',uk:'Проблема з’явилася знову після підтвердженого виправлення'})[<?=json_encode($lang)?>];card.append(el('p',hLabel+': '+historical.transition_count+' · '+historical.last_checked_at,'meta'));if(historical.reappeared)card.append(el('p',repeatLabel,'error'));}
list.append(card);}
if((c.stale_progress||[]).length){list.prepend(el('p',t.stale,'error'));}}
function openFactorTarget(){
 const catalog=document.getElementById('factor-catalog');
 if(catalog.hidden||document.getElementById('factor-coverage').hidden)return;
 const modes={'#factor-catalog':'all','#factor-review':'NEEDS_REVIEW','#factor-missing':'NOT_MEASURED','#factor-measured':'measured'};
 const mode=modes[location.hash];
 if(!mode&&!/^#factor-[A-P][0-9]{2}$/.test(location.hash))return;
 const filter=document.getElementById('factor-status');
 const targetId=location.hash.slice(1);
 if(mode||!document.getElementById(targetId)){
  document.getElementById('factor-search').value='';
  filter.value=mode||'all';filter.dispatchEvent(new Event('change'));
 }
 const item=mode?catalog:document.getElementById(targetId);
 if(!item||!catalog.contains(item))return;
 catalog.open=true;item.open=true;
 (mode&&mode!=='all'?filter:item.querySelector('summary')).focus({preventScroll:true});
 item.scrollIntoView({block:'start'});
}
request(null).then(data=>{
 render(data);
 window.addEventListener('hashchange',openFactorTarget);
 openFactorTarget();
 if(location.hash==='#recheck-run')recheckButton.focus();
 if(location.hash==='#verification')document.getElementById('verification').scrollIntoView();
 if(location.hash.startsWith('#action-')){
  const target=document.getElementById(location.hash.slice(1));
  if(target?.parentNode===document.getElementById('actions'))target.focus();
 }
 msg.textContent=t.loaded;msg.className='ok';}).catch(e=>{msg.textContent=e.message;msg.className='error';});
})();
</script><script nonce="<?=htmlspecialchars($cspNonce,ENT_QUOTES,'UTF-8')?>">
/* v220: saved project progress. Opt-in, no provider calls. */
(function(){'use strict';
const params=new URLSearchParams(location.search), project=params.get('project_id');
if(!project || !/^[1-9][0-9]*$/.test(project))return;
const lang=document.documentElement.lang;
const i18n={
 en:['Project SEO progress','Show saved progress','Open issues','Verified fixes','Recurring issues','Analyzed URLs','Historical window: up to 25 URLs and 20 checks each. Technical checks do not prove traffic or revenue gains.','Unable to load project progress'],
 ru:['SEO-прогресс проекта','Показать сохранённый прогресс','Актуальные проблемы','Подтверждённые исправления','Повторные ошибки','Проверенные URL','История ограничена 25 URL и 20 проверками каждого. Технические проверки не доказывают рост трафика или дохода.','Не удалось загрузить прогресс'],
 uk:['SEO-прогрес проєкту','Показати збережений прогрес','Актуальні проблеми','Підтверджені виправлення','Повторні помилки','Перевірені URL','Історія обмежена 25 URL і 20 перевірками кожного. Технічні перевірки не доводять зростання трафіку чи доходу.','Не вдалося завантажити прогрес']
};const t=i18n[lang]||i18n.en;
const section=document.getElementById('project-progress'),button=document.getElementById('project-progress-load'),msg=document.getElementById('project-progress-message'),metrics=document.getElementById('project-progress-metrics');
if(!section||!button||!msg||!metrics)return;
section.hidden=false;document.getElementById('project-progress-title').textContent=t[0];button.textContent=t[1];document.getElementById('project-progress-limit').textContent=t[6];
button.addEventListener('click',async function(){button.disabled=true;msg.textContent='…';metrics.replaceChildren();
try{const response=await fetch('/aivisiory/project-effectiveness?'+new URLSearchParams({project_id:project}),{credentials:'same-origin',headers:{'Accept':'application/json'}});
if(!response.ok)throw Error('request');const payload=await response.json(),v=payload.summary;if(!v||typeof v!=='object')throw Error('response');
for(const [key,label] of [['current_open_issues',t[2]],['verified_resolved',t[3]],['recurring_issues',t[4]],['analyzed_urls',t[5]]]){const cell=document.createElement('div');cell.className='metric';const heading=document.createElement('strong');heading.textContent=label;const value=document.createElement('p');value.textContent=Number.isSafeInteger(v[key])?String(v[key]):'—';cell.append(heading,value);metrics.append(cell);}msg.textContent='';
}catch(e){msg.textContent=t[7];}finally{button.disabled=false;}});
})();
</script></body></html>
