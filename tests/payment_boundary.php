<?php
declare(strict_types=1);
require_once 'src/ServiceWorkbench/Catalog.php';
require_once 'src/ServiceWorkbench/BillingPolicy.php';
use AIVisiory\ServiceWorkbench\{BillingPolicy,Catalog};

// The preview cannot debit a customer, including when approved rates are configured later.
$catalog=Catalog::all();
if(count($catalog)!==39)throw new RuntimeException('Review billing for changed service catalogue');
foreach(array_keys($catalog) as $id){
    $gate=BillingPolicy::describe($id);
    if($gate['billable']!==false||$gate['charged_cents']!==0
        ||!in_array($gate['state'],['DISABLED_UNPRICED','BILLING_CONFIGURATION_BLOCKED','QUOTE_REQUIRED'],true)
        ||($gate['state']==='QUOTE_REQUIRED'&&!in_array('explicit_confirmation',$gate['required_actions'],true)))
        throw new RuntimeException('Unexpected preview charge path '.$id);
}
// Detect changes to direct wallet SQL writers. Integration tests cover ledger semantics.
$writers=[];
foreach(['public','src'] as $dir){
    $files=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS));
    foreach($files as $file){
        if($file->isLink()||$file->getExtension()!=='php')continue;
        $php=file_get_contents($file->getPathname());
        // Password and Google registration create empty wallets only. Any other write must be reviewed.
        if(in_array($file->getPathname(),['src/Account/AccountLifecycle.php','src/Google/GoogleSignInRepository.php'],true)){
            $php=str_replace(["INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,'USD',0)",
                "INSERT INTO wallet_accounts(user_id,currency,available_cents) VALUES(?,?,0)"],'',$php,$removed);
            if($removed!==1)throw new RuntimeException('Check initial wallet balance');
        }
        if(preg_match('/\b(?:UPDATE\s+(?:IGNORE\s+)?|(?:REPLACE|INSERT)\s+(?:IGNORE\s+)?INTO\s+|DELETE\s+FROM\s+)\x60?(?:wallet_ledger|wallet_accounts)\b/i',$php))
            $writers[]=str_replace('\\','/',$file->getPathname());
    }
}
sort($writers);
$expected=array_map(fn($name)=>'src/Finance/'.$name.'.php',[
    'ConfirmedJobReservation','MockWorkflow','OfflineJobRecovery','OfflineJobSettlement',
    'SpendingLimit','WalletRefund','WalletReservationRepository','WalletTopUpRepository'
]);
if($writers!==$expected)throw new RuntimeException('Review direct wallet writes: '.implode(', ',array_merge(array_diff($writers,$expected),array_diff($expected,$writers))));
echo "PASS 39 preview gates, reviewed direct wallet SQL writers (static scope only)\n";
