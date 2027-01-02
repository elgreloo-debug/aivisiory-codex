<?php
declare(strict_types=1);
// php tests/launch_report_consistency.php < kpi.json [previous report via argv[1]]
function verifyArchivePlans(array $plans):void
{
    foreach (['tenant'=>'idx_login_tenant_cursor','tickets'=>'idx_ticket_priority_time','ticket_stable'=>'PRIMARY',
              'decisions'=>'idx_operator_operation','audit'=>'idx_admin_audit_time','refunds_asc'=>'PRIMARY','refunds_desc'=>'PRIMARY'] as $name=>$index) {
        if (($plans[$name][0][1]??null)!==$index || str_contains(json_encode($plans[$name]),'filesort'))
            throw new RuntimeException("Missing ordered read $name");
    }
}

function auditRows(string $text):array{
    $rows=[];
    foreach(explode("\n",$text) as $line){
        $cells=array_map('trim',explode('|',$line));
        if(count($cells)!==9||!preg_match('/^\d+ %$/D',$cells[4]))continue;
        $id=$cells[1];
        if(isset($rows[$id]))throw new RuntimeException("Duplicate report ID $id");
        foreach([3,4,6] as $n)if(!preg_match('/^\d+ %$/D',$cells[$n])||(int)$cells[$n]>100)
            throw new RuntimeException("Invalid percentage $id");
        if(!preg_match('/^[+-]?\d+$/D',$cells[5])||(int)$cells[5]!==((int)$cells[4]-(int)$cells[3])
            ||(int)$cells[6]!==100-(int)$cells[4])throw new RuntimeException("Incorrect change or remainder $id");
        $rows[$id]=[(int)$cells[3],(int)$cells[4]];
    }
    if(count($rows)!==31+33+35+349)throw new RuntimeException('Incomplete launch report inventory');
    return $rows;
}
$kpi=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
if(($kpi['errors']??null)!==[])throw new RuntimeException('Stale or missing KPI proof');
$reportText=file_get_contents(__DIR__.'/../docs/LAUNCH_REPORT_RU.md');
$current=auditRows($reportText);
foreach ([
    1 => ['service', 'сервис'],
    2 => ['factor', 'фактор'],
] as $priority => [$kind, $label]) {
    $lines=array_values(array_filter(explode("\n",$reportText),static fn($line)=>
        preg_match('/^\|\s*'.$priority.'\s*\|\s*№\d+\s+—\s*/u',$line)===1));
    if(count($lines)!==1)throw new RuntimeException("Missing current $label acceptance summary");
    $line=$lines[0];
    $bucket=$kpi[$kind];
    foreach ([
        $bucket['accepted'].'/'.$bucket['total'],
        $bucket['verified_gates'].'/'.$bucket['total_gates'],
    ] as $value) {
        if(!str_contains($line,$value))throw new RuntimeException("Stale current $label acceptance summary: expected $value");
    }
}
// A local backup pass must stay tied to the exact scheduler and restore drill.
$root=dirname(__DIR__);
$overlay=json_decode(file_get_contents($root.'/config/local_acceptance_overlay_20261116.json'),true,512,JSON_THROW_ON_ERROR);
$general = array_filter($current, static fn($id)=>str_contains($id,':'), ARRAY_FILTER_USE_KEY);
if (count($general)!==33) throw new RuntimeException('General criteria inventory mismatch');
$confirmed = $kpi['service']['verified_gates'] + $kpi['factor']['verified_gates'];
foreach ($general as $id=>[, $score]) {
    $entry = $overlay['overrides'][$id] ?? [];
    $accepted = ($entry['status']??null)==='COMPLETE_LOCAL';
    if ($score!==($accepted?100:0)) throw new RuntimeException("General status mismatch $id");
    if (!$accepted) continue;
    $confirmed++;
    if ($id==='history:presentation') {
        $path=$entry['evidence'];
        if (!preg_match('~^verification/history-reader-([0-9a-f]{8})/review\.json$~D',$path,$m))
            throw new RuntimeException('History reader evidence missing');
        $proof=json_decode(file_get_contents("$root/$path"),true,512,JSON_THROW_ON_ERROR);
        if ($proof['criterion']!==$id || $proof['status']!=='COMPLETE_LOCAL'
            || !str_starts_with($proof['revision'],$m[1]) || $proof['local']['group_options']!==132
            || $proof['local']['html_pdf_contexts']!==240 || $proof['orca']['scalar_comparisons']!==72
            || array_column($proof['ci'],'path')!==['.github/workflows/history-presentation.yml','.github/workflows/customer-path.yml'])
            throw new RuntimeException('Incomplete history presentation checks');
        foreach ($proof['ci'] as $run) {
            if ($run['head_sha']!==$proof['revision'] || $run['conclusion']!=='success')
                throw new RuntimeException('Unverified history reader revision');
        }
        $dir=dirname($path);
        foreach (['public/assets/js/dataset-comparison.js','src/ServiceWorkbench/DatasetComparisonStore.php',
                  'src/ServiceWorkbench/ComparisonPresentation.php',"$dir/metric-reader.json","$dir/pdf-reader.json"] as $file)
            if (!isset($proof['sources'][$file])) throw new RuntimeException("Missing history dependency $file");
        foreach ($proof['sources'] as $file=>$digest)
            if (!hash_equals($digest,hash_file('sha256',"$root/$file"))) throw new RuntimeException("Stale reader evidence $file");
        $readings=json_decode(file_get_contents("$root/$dir/metric-reader.json"),true,512,JSON_THROW_ON_ERROR);
        $pdfReadings=json_decode(file_get_contents("$root/$dir/pdf-reader.json"),true,512,JSON_THROW_ON_ERROR);
        if (count($readings)!==72 || count(array_unique(array_column($readings,'service')))!==24)
            throw new RuntimeException('Incomplete comparison inventory');
        foreach (['en','ru','ua'] as $lang) {
            foreach (array_unique(array_column($readings,'service')) as $service) {
                $row=$readings["$service-$lang"]??[];
                if (empty($row['metric']) || !str_contains($row['display_and_speech'],'['.$row['metric'].']')
                    || !str_contains($row['display_and_speech'],' → '))
                    throw new RuntimeException("Incomplete spoken value $service $lang");
            }
            foreach (['ga4','gsc'] as $source) {
                $row=$pdfReadings["$source-$lang"]??[];
                if (empty($row['group']) || empty($row['reason']) || empty($row['metric']))
                    throw new RuntimeException("Missing spoken dimension $source $lang");
            }
        }
        echo "PASS comparison reader evidence, 72 values and 6 PDFs\n";
    }
    if (in_array($id,['operators:finance','operators:archives'],true)) {
        $path=$entry['evidence'];
        if (!preg_match('~^verification/operator-review-([a-f0-9]{8})/review\.json$~D',$path,$parts))
            throw new RuntimeException('Missing financial review');
        $proof=json_decode(file_get_contents("$root/$path"),true,32,JSON_THROW_ON_ERROR);
        if ($proof['criteria']!==['operators:finance','operators:archives'] || $proof['status']!=='COMPLETE_LOCAL' || $proof['scope']!=='synthetic_mysql'
            || $proof['external_payments']!==false || $proof['production_verified']!==false
            || !preg_match('/^[a-f0-9]{40}$/D',$proof['revision']) || substr($proof['revision'],0,8)!==$parts[1]
            || array_column($proof['ci'],'name')!==['Customer path from registration to report recovery','Launch report consistency'])
            throw new RuntimeException('Invalid financial review');
        foreach ($proof['ci'] as $run)
            if ($run['conclusion']!=='success'||$run['headSha']!==$proof['revision']
                || $run['url']!=='https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/'.$run['databaseId'])
                throw new RuntimeException('Unverified workflow in financial review');
        $archive=$proof['archive'];
        $nav=$archive['ticket_navigation'];
        if ($archive['large']['checks']<1148 || $archive['new']['checks']<867 || $archive['new']['rows']!==205
            || !str_contains($nav['after'],'209 tickets and 209 audit rows, two sessions')
            || !str_contains($archive['navigation']['after'],'PASS wallet navigation with two connections'))
            throw new RuntimeException('Incomplete archive coverage');
        foreach (['ru','ua','en'] as $locale) foreach (['support','audit','refunds'] as $section)
            if (!in_array("$locale $section PASS",$nav['screens'],true)) throw new RuntimeException('Missing archive screen');
        $plans=$archive['large']['plans'];
        verifyArchivePlans($plans);
        if ($archive['production']!==false || $archive['release_authorized']!==false
            || $archive['large']['rows']!==100000
            || count($archive['finance_checks'])!==4
            || !str_contains($archive['balance']['after'],'gross, credit, net, replay, reserve, cap and one-cent drift'))
            throw new RuntimeException('Incomplete billing scenarios');
        $roles=$archive['balance']['role_checks'];
        $names=array_column($roles,'test');
        if (count(array_unique($names))!==78 || array_column($roles,'status')!==array_fill(0,78,'PASS'))
            throw new RuntimeException('Incomplete role matrix');
        foreach (['owner billing returns 200, got 200','auditor billing returns 200, got 200','operator billing returns 403, got 403'] as $case)
            if (!in_array($case,$names,true)) throw new RuntimeException("Missing access control case $case");
        foreach (['src/Platform/ArchivePage.php','tests/integration/archive_pages_20261217.php',
            'tests/integration/ticket_navigation.php','tests/integration/wallet_navigation.php',
            'tests/integration/archive_import_ui_20261217.py','public/platform-admin/support.php',
            'src/Platform/AdminLocale.php','public/platform-admin/providers.php','src/Finance/OperatorWalletActions.php','src/Finance/OperatorWalletQuery.php','src/Finance/WalletIntegrityAudit.php',
            'src/Finance/WalletReservationRepository.php','src/Finance/WalletRefund.php','src/Finance/WalletReadRepository.php',
            'src/Platform/OperationsReadModel.php','public/platform-admin/operations.php','tests/integration/wallet_report_balance.php',
            'tests/integration/platform_admin_http_v486.py','tests/integration/wallet_reconciliation_mysql_v143.php'] as $file)
            if (!isset($proof['sources'][$file])) throw new RuntimeException("Missing financial evidence $file");
        // A wallet change needs its own revision-bound access and recovery runs.
        // Keep the original release proof and its archive plans independently verifiable.
        if (isset($entry['wallet_review'])) {
            $walletPath=$entry['wallet_review'];
            if(!preg_match('~^verification/operator-review-([a-f0-9]{8})/wallet\.json$~D',$walletPath,$walletParts))
                throw new RuntimeException('Invalid wallet supplement');
            $wallet=json_decode(file_get_contents("$root/$walletPath"),true,32,JSON_THROW_ON_ERROR);
            if(!hash_equals($wallet['base_sha256'],hash_file('sha256',"$root/$path"))
                || !preg_match('/^[a-f0-9]{40}$/D',$wallet['revision']) || substr($wallet['revision'],0,8)!==$walletParts[1]
                || array_column($wallet['ci'],'name')!==['Customer path from registration to report recovery','Isolated wallet recovery']
                || array_column($wallet['archives'],'rows')!==[205,100000]
                || $wallet['archives'][0]['checks']<867 || $wallet['archives'][1]['checks']<1148
                || array_column($wallet['roles'],'status')!==array_fill(0,78,'PASS')
                || count(array_unique(array_column($wallet['roles'],'test')))!==78 || count($wallet['checks'])<7)
                throw new RuntimeException('Incomplete wallet supplement');
            foreach($wallet['ci'] as $run)
                if($run['headSha']!==$wallet['revision']||$run['status']!=='completed'||$run['conclusion']!=='success'
                    ||$run['url']!=='https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/'.$run['databaseId'])
                    throw new RuntimeException('Invalid wallet run');
            // Bind the new query and archive implementations to the same role and wallet runs.
            // Retain the original review, require fresh SQL plans and all nine locale checks.
            if (($wallet['external_payments']??null)!==false || ($wallet['release_authorized']??null)!==false)
                throw new RuntimeException('Missing isolated wallet scope');
            verifyArchivePlans($wallet['plans']??[]);
            foreach (['PASS 49 query integration checks', 'PASS refund snapshot cap', 'PASS two wallet statements',
                      'PASS 209 tickets', 'PASS wallet navigation', 'PASS: MySQL wallet reserve', 'PASS: manual reconciliation'] as $prefix) {
                if (!preg_grep('~^'.preg_quote($prefix,'~').'~',$wallet['checks']))
                    throw new RuntimeException("Missing wallet control $prefix");
            }
            foreach (['ru','ua','en'] as $locale) {
                foreach (['support','audit','refunds'] as $section)
                    if (!in_array("$locale $section PASS",$wallet['screens']??[],true)) throw new RuntimeException('Missing current archive screen');
                foreach ([360,1280] as $width)
                    if (!preg_grep("~^PASS archive $locale $width ~",$wallet['archive_ui']??[])) throw new RuntimeException('Missing archive controls');
            }
            $required=array_unique(array_merge(array_keys($proof['sources']),[
                'tests/integration/operator_scope.php','tests/integration/wallet_refund_snapshot.php','tests/integration/wallet_mysql_v142.php',
                'src/Finance/WalletReadRepository.php','src/Finance/WalletReservationRepository.php',
                'src/Finance/SpendingLimit.php','src/Finance/ConfirmedJobReservation.php','src/Finance/CommercialReport.php',
                'sql/069_wallet_month_limit.sql','tests/integration/operation_budget.php','src/Db.php']));
            foreach ($required as $file) {
                if(!preg_match('~^(?:src|public/platform-admin|tests|sql)/[a-zA-Z0-9_/-]+\.(?:php|py|sql)$~D',$file)
                    || !isset($wallet['sources'][$file])||!hash_equals($wallet['sources'][$file],hash_file('sha256',"$root/$file")))
                    throw new RuntimeException("Stale wallet supplement $file");
                $proof['sources'][$file]=$wallet['sources'][$file];
            }
        }
        foreach ($proof['sources'] as $file=>$digest)
            if (!preg_match('~^(?:src|public/platform-admin|tests|sql)/[a-zA-Z0-9_/-]+\.(?:php|py|sql)$~D',$file)
                || !hash_equals($digest,hash_file('sha256',"$root/$file"))) throw new RuntimeException("Stale financial review $file");
    }
    if ($id==='data:account') {
        $path=$entry['evidence']??'';
        if (!preg_match('~^verification/account-([a-f0-9]{8})/review\.json$~D',$path,$parts))
            throw new RuntimeException('Missing lifecycle drill');
        $proof=json_decode(file_get_contents("$root/$path"),true,32,JSON_THROW_ON_ERROR);
        if ($proof['criterion']!==$id || $proof['status']!=='COMPLETE_LOCAL' || $proof['scope']!=='synthetic_mysql'
            || $proof['automatic_deletion']!==false || $proof['production_verified']!==false
            || !preg_match('/^[a-f0-9]{40}$/D',$proof['revision']) || substr($proof['revision'],0,8)!==$parts[1]
            || array_column($proof['ci'],'name')!==['Account closure and text retention','Local retention and access']
            || count($proof['local'])!==4 || !str_contains($proof['local'][0],'10 free text fields, closure, purge, neighbor, same URL across tenants, event isolation, 5 trigger guards'))
            throw new RuntimeException('Invalid account evidence');
        foreach ($proof['ci'] as $run)
            if ($run['conclusion']!=='success' || $run['headSha']!==$proof['revision']
                || $run['url']!=='https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/'.$run['databaseId'])
                throw new RuntimeException('Unverified account run');
        foreach (['.github/workflows/account-lifecycle.yml','config/erasure_fields.json','config/retention_payload_fields.json',
            'src/DataLifecycle/AccountErasure.php','src/DataLifecycle/AccountScope.php','src/DataLifecycle/ProjectErasure.php',
            'src/DataLifecycle/DeletionEdges.php','tests/integration/account_personal_rows.php',
            'tests/integration/free_text_lifecycle.py','tests/integration/closed_account_restore.py'] as $file)
            if (!isset($proof['sources'][$file])) throw new RuntimeException("Missing account evidence $file");
        foreach ($proof['sources'] as $file=>$digest) {
            if (!preg_match('~^(?:\.github/workflows|src|tests|config)/[a-zA-Z0-9_/-]+\.(?:php|py|json|yml)$~D',$file)
                || !hash_equals($digest,hash_file('sha256',"$root/$file"))) throw new RuntimeException("Stale account evidence $file");
        }
    }
    if ($id==='data:cleanup') {
        $path=$entry['evidence']??'';
        if (!preg_match('~^verification/retention-([a-f0-9]{8})/review\.json$~D',$path,$parts))
            throw new RuntimeException('Missing local retention drill');
        $proof=json_decode(file_get_contents("$root/$path"),true,32,JSON_THROW_ON_ERROR);
        $run=$proof['ci'];
        if ($proof['criterion']!==$id || $proof['status']!=='COMPLETE_LOCAL' || $proof['scope']!=='synthetic_mysql'
            || $proof['automatic_deletion']!==false || $proof['production_verified']!==false
            || $proof['scheduled_mode']!=='PREVIEW' || $run['conclusion']!=='success'
            || $run['name']!=='Local retention and access' || $run['headSha']!==$proof['revision']
            || !preg_match('/^[a-f0-9]{40}$/D',$proof['revision']) || substr($proof['revision'],0,8)!==$parts[1]
            || $run['url']!=='https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/'.$run['databaseId']
            || $proof['local']!=='PASS 8 tenants, 12 expired + purged, 4 preserved, 24 audit events, 9 reviews, mixed retry, PITR, 3 schedule previews')
            throw new RuntimeException('Invalid cleanup evidence or release scope');
        foreach (['.github/workflows/retention-access.yml','config/customer_retention_review.json',
            'config/data_lifecycle_policy.json','src/DataLifecycle/LegalHold.php','src/DataLifecycle/ReviewSchedule.php',
            'src/ServiceWorkbench/BatchImport.php','src/ServiceWorkbench/StagingFiles.php','scripts/operations_schedule.php',
            'tests/integration/retention_concurrency.py','tests/integration/project_purge_restore.py',
            'tests/integration/retention_atomicity_20261117.php','tests/integration/review_thresholds.php'] as $file)
            if (!isset($proof['sources'][$file])) throw new RuntimeException("Missing cleanup evidence $file");
        foreach ($proof['sources'] as $file=>$digest) {
            if (!preg_match('~^(?:\.github/workflows|src|tests|config|scripts)/[a-zA-Z0-9_/-]+\.(?:php|py|json|yml)$~D',$file)
                || !hash_equals($digest,hash_file('sha256',"$root/$file"))) throw new RuntimeException("Stale cleanup evidence $file");
        }
    }
    if ($id==='imports:real-examples') {
        $path=$entry['evidence']??'';
        if (!preg_match('~^verification/private-import-([a-f0-9]{8})/review\.json$~D',$path,$parts))
            throw new RuntimeException('Missing private export review');
        $proof=json_decode(file_get_contents("$root/$path"),true,16,JSON_THROW_ON_ERROR);
        if ($proof['criterion']!==$id || $proof['status']!=='COMPLETE_LOCAL'
            || !preg_match('/^[a-f0-9]{40}$/D',$proof['revision']) || substr($proof['revision'],0,8)!==$parts[1]
            || !$proof['source'] || !$proof['privacy'] || count($proof['negative'])<4)
            throw new RuntimeException('Incomplete private export review');
        $checks=array_count_values($proof['checks']);
        foreach (['PASS GSC dimensions and daily totals'=>2,'PASS GA4 empty report'=>1,
            'PASS GA4 ga4 2283'=>1,'PASS GA4 landing 1275'=>1,'PASS GA4 landing 1'=>1,
            'links 4512 162 total 10375'=>1,'PASS desktop lab JSON, three locales, wrong page rejected'=>1] as $label=>$n)
            if (($checks[$label]??0)!==$n) throw new RuntimeException('Missing private batch check');
        foreach (['tests/private_export_review.php','tests/private_export_review.py','src/Google/StandardExport.php',
            'src/Google/LinkingPages.php','src/ServiceWorkbench/LighthouseImport.php','src/ServiceWorkbench/Executor.php',
            'src/Google/LandingFactors.php','src/Google/SearchExportScope.php','src/ServiceWorkbench/Input.php'] as $file)
            if (!hash_equals($proof['sources'][$file]??'',hash_file('sha256',"$root/$file")))
                throw new RuntimeException("Stale private import evidence $file");
    }
    if ($id==='imports:schemas') {
        $path=$entry['evidence']??'';
        if (!preg_match('~^verification/import-schemas-([a-f0-9]{8})/review\.json$~D',$path,$parts))
            throw new RuntimeException('Missing import matrix');
        $proof=json_decode(file_get_contents("$root/$path"),true,32,JSON_THROW_ON_ERROR);
        $run=$proof['ci'];
        $lines=$proof['checks'];
        if ($proof['criterion']!==$id || $proof['status']!=='COMPLETE_LOCAL'
            || $run['name']!=='Google import schema matrix' || $run['conclusion']!=='success'
            || $run['headSha']!==$proof['revision'] || !str_starts_with($run['headSha'],$parts[1])
            || $run['url']!=='https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/'.$run['databaseId']
            || count($lines)!==15 || hash('sha256',implode("\n",$lines)."\n")!==$proof['output_sha256']
            || !str_starts_with($lines[0],'PASS GA4 73440 combinations, 146880 expected rows')
            || !str_starts_with($lines[1],'PASS GSC 1566 combinations')
            || !preg_match('/^PASS ([0-9]+) canonical timezones/',$lines[2],$zones) || (int)$zones[1]<350
            || !str_starts_with($lines[13],'PASS 97 checks, 16 MySQL imports and replays')
            || !str_starts_with($lines[14],'PASS 587 checks, 20 imports and replays'))
            throw new RuntimeException('Incomplete import matrix');
        foreach ($lines as $line) {
            if (!str_starts_with($line,'PASS ') && (json_decode($line,true)['status']??null)!=='PASS')
                throw new RuntimeException('Unsuccessful schema check');
        }
        foreach (['config/import_contracts_v511.json','tests/native_schema_product.php',
            'tests/integration/native_schema_storage.php','src/ServiceWorkbench/NativeImport.php',
            'src/ServiceWorkbench/NativeBatchImport.php','src/ServiceWorkbench/RawSourceImport.php',
            'src/ServiceWorkbench/StagingFiles.php',
            'src/ServiceWorkbench/Analytics.php'] as $file)
            if (!isset($proof['sources'][$file])) throw new RuntimeException("Missing import source $file");
        foreach ($proof['sources'] as $file=>$digest)
            if (!is_file("$root/$file")||!hash_equals($digest,hash_file('sha256',"$root/$file")))
                throw new RuntimeException("Stale schema evidence $file");
        echo "PASS native import matrix, MySQL replay and schema dependencies\n";
    }
    if ($id==='imports:factor-chain') {
        $path=$entry['evidence']??'';
        if (!preg_match('~^verification/import-factors-([a-f0-9]{8})/review\.json$~D',$path,$parts))
            throw new RuntimeException('Missing import factor proof');
        $proof=json_decode(file_get_contents("$root/$path"),true,32,JSON_THROW_ON_ERROR);
        $run=$proof['ci'];
        if ($run['conclusion']!=='success' || $run['name']!=='Imported report factor parity'
            || $run['headSha']!==($proof['revision']??null)
            || $run['url']!=='https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/'.$run['databaseId']
            || !str_starts_with($run['headSha'],$parts[1])
            || !preg_match('~^https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/[0-9]+$~D',$run['url']))
            throw new RuntimeException('Unconfirmed import test run');
        foreach (['comparisons'=>8022,'format_checks'=>587,'pilot_rows_per_source'=>10000,
            'mobile'=>['ru','ua','en'],'O11'=>'NOT_MEASURED'] as $control=>$value)
            if (($proof[$control]??null)!==$value) throw new RuntimeException("Missing import control $control");
        $checks=$proof['verified_checks']??[];
        if (count($checks)!==11
            || !str_starts_with($checks[1]??'', 'PASS '.$proof['format_checks'].' checks, 20 imports and replays')
            || !str_starts_with($checks[2]??'', 'PASS '.$proof['comparisons'].' comparisons, 751 rows'))
            throw new RuntimeException('Inconsistent import check totals');
        foreach ($checks as $line) {
            if (!str_starts_with($line,'PASS ')) throw new RuntimeException('Unsuccessful import check');
        }
        foreach (['src/ServiceWorkbench/LargeDataset.php','src/Seo/DatasetFactorEvidence.php',
            'public/api/large_datasets.php','public/assets/js/large-datasets.js','config/large_dataset_text_20261106.json',
            'tests/integration/batch_archive.php','src/ServiceWorkbench/BatchImport.php','src/Dashboard/ProjectRepository.php',
            'tests/integration/import_equivalence.php','tests/integration/large_factor_limit.php',
            'tests/integration/large_factor_parity.php','tests/integration/large_factor_ui.py',
            '.github/workflows/import-factors.yml','docs/IMPORT_FACTORS_RU.md'] as $file)
            if (!hash_equals($proof['sources'][$file]??'',hash_file('sha256',"$root/$file")))
                throw new RuntimeException("Stale import factor proof $file");
    }
    if ($id==='backup:recovery') {
        $path=$entry['evidence']??'';
        if (!preg_match('~^verification/recovery-[a-f0-9]{8}/review\.json$~D',$path)) throw new RuntimeException('Missing PITR proof');
        $proof=json_decode(file_get_contents("$root/$path"),true,32,JSON_THROW_ON_ERROR);
        $drill=$proof['local'];
        $objectives=json_decode(file_get_contents("$root/config/backup_objectives.json"),true,16,JSON_THROW_ON_ERROR);
        foreach (['workspace_switched'=>true,'network'=>false,'source_offline'=>true,'retention_replay'=>true,
            'journal_segments'=>2,'writable'=>true,'import_payloads'=>2,'import_digests'=>2,'status'=>'PASS'] as $field=>$value) {
            if (($drill[$field]??null)!==$value) throw new RuntimeException("Missing recovery control $field");
        }
        foreach (['recovery_seconds'=>'rto_hours','checkpoint_age_seconds'=>'rpo_hours'] as $metric=>$limit) {
            if (!is_numeric($drill[$metric]) || $drill[$metric]<0 || $drill[$metric]>3600*$objectives[$limit])
                throw new RuntimeException("Recovery time outside local objective $metric");
        }
        if ($proof['ci']['conclusion']!=='success') throw new RuntimeException('Recovery run failed');
        foreach (['tests/integration/disposable_pitr.py','tests/integration/closed_account_restore.py',
            'src/Research/Page.php','src/DataLifecycle/AccountErasure.php','src/AI/ModelRegistryReviewStore.php',
            'docs/CUSTOMER_RECOVERY_RU.md','config/backup_objectives.json',
            '.github/workflows/customer-recovery.yml',$overlay['overrides']['backup:local']['evidence']] as $file) {
            if (!hash_equals($proof['sources'][$file]??'',hash_file('sha256',"$root/$file"))) throw new RuntimeException("Stale recovery proof $file");
        }
    }
    if ($id==='production:local') {
        $path=$entry['evidence']??'';
        if (!preg_match('~^verification/client-security-[a-f0-9]{8}/review\.json$~D',$path)) throw new RuntimeException('Missing local security record');
        $review=json_decode(file_get_contents("$root/$path"),true,32,JSON_THROW_ON_ERROR);
        if ($review['criterion']!==$id || $review['external_audit']!==false || $review['release_authorized']!==false
            || $review['decision']!=='NO_GO' || count($review['commands'])<17 || count($review['ci'])<4)
            throw new RuntimeException('Invalid local security scope');
        foreach (['docs/CLIENT_SECURITY_REVIEW_RU.md','src/Security.php','src/Research/GoogleSerp.php',
            'tests/integration/serp_access.php','tests/production_preflight.php','scripts/deployment_preflight_v278.php'] as $file) {
            if (!isset($review['sources'][$file])) throw new RuntimeException("Missing security evidence $file");
        }
        foreach ($review['sources'] as $file=>$digest) {
            if (!preg_match('~^(?:docs|src|tests|scripts)/[a-zA-Z0-9_/]+\.(?:php|md|py)$~D',$file)
                || !hash_equals($digest,hash_file('sha256',"$root/$file"))) throw new RuntimeException("Stale security evidence $file");
        }
        foreach ($review['ci'] as $run) {
            if ($run['conclusion']!=='success') throw new RuntimeException('Unverified security run');
        }
    }
    if ($id==='data:retention-approval') {
        if ($entry['evidence']!=='config/customer_retention_review.json') throw new RuntimeException('Missing retention decision');
        $decision=json_decode(file_get_contents("$root/config/customer_retention_review.json"),true,512,JSON_THROW_ON_ERROR);
        $policy=json_decode(file_get_contents("$root/config/data_lifecycle_policy.json"),true,512,JSON_THROW_ON_ERROR);
        $days=array_fill_keys(['reports','source_files','logs','financial_records'],180);
        foreach (['criterion'=>$id,'status'=>'OWNER_APPROVED','scope'=>'policy_only','review_days'=>$days,
            'automatic_deletion'=>false,'deletion_authorized'=>false,'protected_audit_records'=>true,
            'archive_policy_changed'=>false,'legal_hold'=>'BLOCK_MANUAL_AND_AUTOMATIC_ERASURE',
            'financial_links'=>'BLOCK_PURGE_UNTIL_SEPARATE_FINANCIAL_RETENTION_PROCEDURE'] as $key=>$value) {
            if (($decision[$key]??null)!==$value) throw new RuntimeException("Retention decision mismatch $key");
        }
        if ($policy['retention_days']!==$days || $policy['legal_hold']!==$decision['legal_hold']
            || $policy['financial_links']!==$decision['financial_links']
            || array_diff(['PROJECT_LIFECYCLE_AUDIT','OPERATOR_PROJECT_AUDIT','DATA_DELETION_AUDIT',
                'RELEASED_LEGAL_HOLD_METADATA'],$policy['retained_categories']))
            throw new RuntimeException('Retention policy mismatch');
    }
    if ($id==='backup:objectives') {
        if ($entry['evidence']!=='config/backup_objectives.json') throw new RuntimeException('Missing owner decision');
        $policy=json_decode(file_get_contents("$root/config/backup_objectives.json"),true,512,JSON_THROW_ON_ERROR);
        foreach (['criterion'=>$id,'status'=>'OWNER_APPROVED','rpo_hours'=>24,'rto_hours'=>4,
            'archive_retention_days'=>30,'key_storage'=>'separate_secure_store','emergency_access'=>'owner',
            'scope'=>'policy_only','deletion_authorized'=>false] as $field=>$value) {
            if (($policy[$field]??null)!==$value) throw new RuntimeException("Review backup objective $field");
        }
    }
    if (!in_array($id,['history:dimensions','history:identity'],true)) continue;
    if ($entry['evidence']!=='verification/history-review/review.json') throw new RuntimeException('History proof missing');
    $proof=json_decode(file_get_contents("$root/".$entry['evidence']),true,512,JSON_THROW_ON_ERROR);
    $checks=$proof['checks'];
    $digest=hash('sha256',implode("\n",$checks)."\n");
    if ($proof['ci']['conclusion']!=='success' || $proof['ci']['steps'][0]['conclusion']!=='success'
        || $proof['ci']['head_sha']!==$proof['local']['ci']['runtime_revision']
        || $proof['local']['ci']['output_sha256']!==$digest || $proof['local']['main']['output_sha256']!==$digest
        || count($checks)!==10 || !str_starts_with($checks['tests/history_matrix.php'],'PASS history pairs=492 refusals=22 sha256=')
        || $checks['tests/integration/dataset_comparison_20261105.php']!=='PASS 51 MySQL comparison assertions')
        throw new RuntimeException("Incomplete history checks $id");
    $review=$proof['presentation_recheck']??[];
    $run=$review['ci']??[];
    if (($run['conclusion']??null)!=='success' || ($run['name']??null)!=='History presentation'
        || !preg_match('/^[0-9a-f]{40}$/D',$run['headSha']??'')
        || !is_int($run['databaseId']??null)
        || ($run['url']??null)!=='https://github.com/elgreloo-debug/aivisiory-codex/actions/runs/'.$run['databaseId']
        || ($review['prior_revision']??null)!==$proof['ci']['head_sha']
        || ($review['local']['readable_context']??0)!==16 || ($review['local']['original_checks']??0)!==count($checks)
        || !isset($proof['shared']['src/ServiceWorkbench/DatasetComparisonStore.php'],
            $proof['current']['src/ServiceWorkbench/ComparisonContextText.php'],
            $proof['current']['tests/history_readable_context.php'],$proof['current']['.github/workflows/history-presentation.yml']))
        throw new RuntimeException("Incomplete presentation recheck $id");
    $pageReview=$proof['page_history_local']??[];
    if (($pageReview['page_services']??0)!==11 || ($pageReview['html_pdf_views']??0)!==192
        || ($pageReview['dataset_services']??0)!==13 || ($pageReview['scope_refusals']??0)!==77
        || ($pageReview['binding_services']??0)!==30
        || ($pageReview['identity_refusals']??0)!==72 || ($pageReview['unchanged_original_results']??0)!==count($checks)
        || ($pageReview['browser']??null)!=='PASS 72 comparisons at 375px, 72 PDF exports, 72 empty filters'
        || ($pageReview['binding']['status']??null)!=='PASS'
        || !str_contains($pageReview['binding']['scope']??'','all 30 services')
        || !isset($proof['shared']['src/ServiceWorkbench/DatasetComparisonText.php'],
            $proof['current']['src/ServiceWorkbench/SavedMetricComparison.php'],
            $proof['current']['src/ServiceWorkbench/SavedDatasetScope.php'],
            $proof['current']['tests/support/SavedScopeCases.php'],
            $proof['current']['public/assets/js/dataset-comparison.js'],
            $proof['current']['tests/integration/page_history.php'],$proof['current']['tests/integration/page_history_ui.py']))
        throw new RuntimeException("Missing page history evidence $id");
    $sources=$proof['shared']+$proof['current'];
    foreach ([...array_keys($checks),'src/ServiceWorkbench/DatasetComparison.php','src/ServiceWorkbench/ReportComparison.php',
        'src/ServiceWorkbench/Analytics.php','src/ServiceWorkbench/Executor.php'] as $file)
        if (!isset($sources[$file])) throw new RuntimeException("Missing history source $file");
    foreach ($sources as $file=>$digest) {
        if (!is_file("$root/$file") || !hash_equals($digest,hash_file('sha256',"$root/$file")))
            throw new RuntimeException("Stale history source $file");
    }
}
$total = count($general)+$kpi['service']['total_gates']+$kpi['factor']['total_gates'];
$reportText=file_get_contents("$root/docs/LAUNCH_REPORT_RU.md");
$indicator=static fn($n)=>'**'.number_format(100*$n/$total,2,',',' ').' %** · '.number_format($n,0,',',' ').' ';
if (!preg_match('/^\| 🔴 Не подтверждено .*\n.*\n([^\n]+)/mu',$reportText,$matches)
    || !str_starts_with($matches[1],'| '.$indicator($total-$confirmed))
    || !str_contains($matches[1],'| '.$indicator($confirmed)))
    throw new RuntimeException('Incorrect launch indicators');
echo "PASS general evidence and indicators $confirmed/$total\n";
// The client overview and the queue must agree with the same reviewed inventory.
$first=file_get_contents("$root/docs/CLIENT_FIRST_RU.md");
$number=static fn(int $value)=>number_format($value,0,',',' ');
$generalDone=$confirmed-$kpi['service']['verified_gates']-$kpi['factor']['verified_gates'];
$remaining=$total-$confirmed;
foreach ([
    "ещё ".count($general)." условия, из них подтверждены $generalDone.",
    "## Что остаётся из $remaining критериев",
    "Общий показатель — ".$number($confirmed)." из ".$number($total)." критериев (".number_format(100*$confirmed/$total,2,',',' ')." %)",
] as $expected){
    if(!str_contains($first,$expected))throw new RuntimeException("Client overview out of date: $expected");
}
$packages=[];
$queue=fopen("$root/docs/CLIENT_QUEUE_RU.csv",'rb');
fgetcsv($queue,0,';','"','');
while(($row=fgetcsv($queue,0,';','"',''))!==false){
    $package=in_array($row[0],['15','16','17','18'],true)?'15–18':$row[0];
    $packages[$package]=($packages[$package]??0)+1;
}
fclose($queue);
preg_match_all('/^\| (\d\d(?:–\d\d)?) \| (\d+) \| /mu',$first,$summary);
if(array_sum($packages)!==$remaining||array_map('strval',array_keys($packages))!==$summary[1]
   ||array_values($packages)!==array_map('intval',$summary[2]))
    throw new RuntimeException('Client release packages disagree with the open queue');
echo "PASS client overview and $remaining open criteria by package\n";
$local=$overlay['overrides']['backup:local']??[];
$complete=($local['status']??null)==='COMPLETE_LOCAL';
if($current['backup:local'][1]!==($complete?100:0))throw new RuntimeException('Local backup status mismatch');
if($complete){
    $path=$local['evidence']??'';
    if(!preg_match('~^verification/backup-local-[0-9]+/review\.json$~D',$path))throw new RuntimeException('Missing local backup review');
    $proof=json_decode(file_get_contents("$root/$path"),true,512,JSON_THROW_ON_ERROR);
    if(($proof['ci']['conclusion']??null)!=='success'||!preg_match('/^[a-f0-9]{40}$/D',$proof['ci']['headSha']??'')
        ||($proof['restore']['fixture_rows']??0)!==1000000||($proof['restore']['local_drill']['within_rto']??null)!==true)
        throw new RuntimeException('Missing backup drill');
    foreach(['src/Operations/LocalSchedule.php','src/Operations/ScheduleHealth.php','src/Operations/StreamSnapshot.php',
        'src/Operations/StreamBackupRotation.php','src/Operations/BackupAlert.php','tests/integration/backup_local.php',
        'tests/integration/stream_snapshot_restore_20261106.php','tests/integration/stream_backup_rotation_20261106.php',
        'scripts/operations_schedule.php','scripts/operations_health.php'] as $file){
        if(!isset($proof['sources'][$file]))throw new RuntimeException("Missing backup source $file");
    }
    foreach($proof['sources'] as $file=>$digest){
        if(!preg_match('~^(?:config|scripts|src|tests)/[a-zA-Z0-9_/]+\.(?:php|json)$~D',$file)
            ||!hash_equals($digest,hash_file('sha256',"$root/$file")))throw new RuntimeException("Stale backup evidence $file");
    }
    echo "PASS local backup evidence and source hashes\n";
}
foreach(['imports:native-cli'=>[],'imports:million-json'=>[],'resilience:faults'=>['worker','wallet'],'resilience:observability'=>['alerts'],'resilience:soak'=>['worker','services']] as $id=>$suites){
    $entry=$overlay['overrides'][$id]??[];
    $accepted=($entry['status']??null)==='COMPLETE_LOCAL';
    if($current[$id][1]!==($accepted?100:0))throw new RuntimeException("Report mismatch $id");
    if(!$accepted)continue;
    $proof=json_decode(file_get_contents($root.'/'.$entry['evidence']),true,512,JSON_THROW_ON_ERROR);
    if ($id==='imports:million-json' || $id==='imports:native-cli') {
        $archive='verification/local-pack-20261218/review.json';
        if (($proof['historical_only']??null)!==$archive || !hash_equals(hash_file('sha256',"$root/$archive"),$proof['historical_sha256'])
            || $proof['cloud_on_new_revision']!==false) throw new RuntimeException('Missing historical import evidence');
        $old=json_decode(file_get_contents("$root/$archive"),true,512,JSON_THROW_ON_ERROR);
        if ($old['ci']['import']['conclusion']!=='success' || empty($old['checks']['import']))
            throw new RuntimeException('Missing original scale checks');
        $sources=$proof['general']['imports:million-json'];
        foreach ([...array_keys($old['general']['imports:million-json']),'src/ServiceWorkbench/NativeCliPreflight.php','src/ServiceWorkbench/StagingFiles.php',
            'tests/integration/native_cli_replay.php','tests/integration/server_file_preflight_20261115.php'] as $file) {
            if (!isset($sources[$file])) throw new RuntimeException("Missing import dependency $file");
        }
        $runs=$proof['checks']['import'];
        foreach (['native'=>50000,'canonical'=>1000000] as $format=>$rows) {
            $lines=$runs[$format];
            if (!str_starts_with(array_pop($lines),"PASS $format $rows and limit+1, input bytes ")
                || !str_starts_with(array_pop($lines),"PASS stored $rows rows, total clicks and impressions,"))
                throw new RuntimeException("Missing local scale test $format");
        }
        foreach (['gsc preflight (INVALID_NATIVE_INTEGER)','ga4 preflight (MONEY_PRECISION_LOSS)'] as $index=>$label) {
            if ($runs['native'][$index]!=="PASS $label, resume, replay, conflict, 1101 unique rows, 4 factors, zero denominators, quotas and revocation")
                throw new RuntimeException("Missing replay test $label");
        }
        $boundary=json_decode($runs['native'][2],true,512,JSON_THROW_ON_ERROR);
        if ($boundary['status']!=='PASS' || $boundary['checks']!==16) throw new RuntimeException('Missing pilot limits');
        $proof['general'][$id]=$sources;
    }
    foreach($suites as $suite){
        if(($proof['ci'][$suite]['conclusion']??null)!=='success'||empty($proof['checks'][$suite]))
            throw new RuntimeException("Missing CI results $suite");
    }
    if(empty($proof['general'][$id]))throw new RuntimeException("No source hashes $id");
    if($id==='resilience:soak'){
        $run=$proof['soak']??[];
        $samples=$run['samples_bytes']??[];
        if(($run['seconds']??0)<300||($run['cases']??0)!==51||($run['cycles']??0)<30
            ||($run['executions']??0)!==51*$run['cycles']||($run['peak_bytes']??INF)>128*1048576
            ||($run['slowest_seconds']??INF)>60||count($samples)<11||end($samples)-$samples[1]>8*1048576)
            throw new RuntimeException('Missing or failed 300 second local load profile');
    }
    foreach($proof['general'][$id] as $file=>$digest){
        if(!is_file("$root/$file")||!hash_equals($digest,hash_file('sha256',"$root/$file")))
            throw new RuntimeException("Stale evidence $id $file");
    }
    echo "PASS $id evidence and source hashes\n";
}
if(isset($argv[1])){
    $old=auditRows(file_get_contents($argv[1]));
    foreach($current as $id=>[$previous])if(($old[$id][1]??null)!==$previous)
        throw new RuntimeException("Incorrect previous percentage $id");
}
foreach(['service'=>10,'factor'=>4] as $group=>$total){
    $expected=0;
    foreach($kpi[$group]['ids'] as $key){
        if(!str_starts_with($key,$group.'/'))throw new RuntimeException("Wrong group $key");
        $id=explode('/',$key,2)[1];
        if(($current[$id][1]??null)!==100)throw new RuntimeException("Accepted ID missing $key");
        $expected++;
    }
    foreach($kpi['missing'] as $key=>$missing){
        if(!str_starts_with($key,$group.'/'))continue;
        $id=explode('/',$key,2)[1];
        $percent=(int)round(100*($total-count($missing))/$total);
        if(($current[$id][1]??null)!==$percent)throw new RuntimeException("Unproven percentage $key");
        $expected++;
    }
    if($expected!==$kpi[$group]['total'])throw new RuntimeException("Incomplete $group inventory");
}
echo "PASS 448 report rows, changes, remaining percentages and service/factor KPI agreement\n";

// The detailed registry and the priority queue must enumerate the same work once.
foreach(['LAUNCH_PRIORITY_PLAN_RU.md','LAUNCH_REPORT_RU.md'] as $document){
    $body=file_get_contents(__DIR__.'/../docs/'.$document);
    preg_match_all('/^\| *(\d+) *\| *№([0-9,]+) +—/m',$body,$rows);
    $ids=array_map('intval',explode(',',implode(',',$rows[2])));
    sort($ids);
    if(array_map('intval',$rows[1])!==range(1,34)||$ids!==range(1,45))
        throw new RuntimeException("Missing, duplicated or misnumbered tasks in $document");
    if(isset($groups)&&$groups!==$rows[2])throw new RuntimeException('Plan and report priorities diverged');
    $groups=$rows[2];
}
echo "PASS 45 tasks in 34 matching priority groups\n";
