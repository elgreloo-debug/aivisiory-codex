<?php
declare(strict_types=1);
$view=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
foreach(['id="recheck-run"','/aivisiory/page-check',"method:'POST'",'csrf','SAVED_CHECK',"searchParams.set('check_id'",'location.assign(next.href)','recheckButton.disabled=true'] as $needle){if(!str_contains($view,$needle)){fwrite(STDERR,"Missing: $needle\n");exit(1);}}
$endpoint=file_get_contents(__DIR__.'/../public/page_check.php');
foreach(['Security::requireCsrf','ProjectRepository::activeProject','Security::urlAccess','PageCheckLimiter::reserve','SafePageFetcher::fetch','PageCheckHistory::save'] as $needle){if(!str_contains($endpoint,$needle)){fwrite(STDERR,"Missing gate: $needle\n");exit(1);}}
echo "PASS action workspace live recheck contract v195\n";
