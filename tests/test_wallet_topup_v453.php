<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Finance/WalletTopUpRepository.php';
require_once __DIR__.'/../src/Finance/WalletPage.php';
use AIVisiory\Finance\WalletTopUpRepository as TopUp;
use AIVisiory\Finance\WalletPage;
$checks=0;
function check453(bool $v):void{global $checks;$checks++;if(!$v)throw new RuntimeException('Assertion '.$checks);}
foreach(['10'=>1000,'10.0'=>1000,'10.01'=>1001,'1000000.00'=>100000000] as $v=>$c)check453(TopUp::amount((string)$v)===$c);
foreach(['9.99','0','-10','+10','1e3','10.001',' 10','10 ','01.00','10,00','1000000.01','99999999',10,10.0,[],null,'10\n'] as $v){try{TopUp::amount($v);check453(false);}catch(InvalidArgumentException){check453(true);}}
check453(WalletPage::money(1001)==='$10.01');check453(WalletPage::money(-101)==='-$1.01');check453(WalletPage::money(PHP_INT_MAX)==='$92233720368547758.07');
$data=['available_cents'=>1000,'reserved_cents'=>15,'next'=>0,'topups'=>[],'rows'=>[['created_at'=>'<script>alert(1)</script>','event_type'=>'<svg onload=alert(1)>','available_delta_cents'=>-1,'reserved_delta_cents'=>1]]];
foreach(['en','ru','uk'] as $lang){$t=WalletPage::text($lang);check453(array_keys($t)===array_keys(WalletPage::text('en')));$html=WalletPage::render($data,$lang,str_repeat('a',64));check453(!str_contains($html,'<script>')&&!str_contains($html,'<svg'));check453(str_contains($html,'disabled')&&str_contains($html,$t['disabled']));check453(str_contains($html,'<html lang="'.$lang.'">'));}
try{(new \AIVisiory\Finance\DisabledTopUpGateway())->capturedPayment('anything');check453(false);}catch(DomainException $e){check453($e->getMessage()==='PAYMENTS_NOT_CONNECTED');}
echo "PASS wallet unit checks=$checks\n";
