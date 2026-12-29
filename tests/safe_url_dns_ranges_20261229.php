<?php
declare(strict_types=1);
require_once __DIR__.'/../src/SafeUrlPolicy.php';
use AIVisiory\Security\SafeUrlPolicy;

// Synthetic addresses only; no DNS or HTTP requests.
$denied = [
    '0.0.0.0','127.0.0.1','10.0.0.1','169.254.169.254','100.64.0.1',
    '192.0.0.1','192.0.2.1','192.88.99.1','198.18.0.1','198.51.100.1',
    '203.0.113.1','224.0.0.1','240.0.0.1','255.255.255.255',
    '::','::1','::ffff:127.0.0.1','::ffff:8.8.8.8','64:ff9b::7f00:1',
    '64:ff9b:1::1','100::1','fc00::1','fe80::1','ff02::1',
    '2001::1','2001:1ff::1','2001:db8::1','2002:7f00:1::','3fff::1',
    '3fff:fff::1','4000::1','not-an-ip',
];
$allowed = ['8.8.8.8','1.1.1.1','2606:4700:4700::1111','2001:4860:4860::8888','2a00:1450::1'];
$failure = [];
foreach ($denied as $ip) if (SafeUrlPolicy::publicIp($ip)) $failure[] = "accepted $ip";
foreach ($allowed as $ip) if (!SafeUrlPolicy::publicIp($ip)) $failure[] = "rejected $ip";
foreach ([[], ['8.8.8.8','64:ff9b::7f00:1'], ['2606:4700:4700::1111','192.88.99.1'], ['8.8.8.8',null]] as $answer) {
    try { SafeUrlPolicy::verifyAddresses($answer); $failure[] = 'accepted unsafe DNS answer'; }
    catch (RuntimeException $e) {}
}
if (SafeUrlPolicy::verifyAddresses(['8.8.8.8','8.8.8.8', '2606:4700:4700::1111']) !== ['8.8.8.8','2606:4700:4700::1111']) $failure[] = 'deduplication failed';
if ($failure) { fwrite(STDERR,implode("\n",$failure)."\n"); exit(1); }
echo 'PASS DNS address policy: '.(count($denied)+count($allowed)+5)." cases\n";
