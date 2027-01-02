<?php
declare(strict_types=1);
$src=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
function ensure(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
ensure(str_contains($src,'$cspNonce=base64_encode(random_bytes(18))'),'random per-response nonce');
ensure(str_contains($src,"script-src 'self' 'nonce-"),'strict script CSP with nonce');
ensure(str_contains($src,"style-src 'self' 'nonce-"),'strict style CSP with nonce');
// Only the two exact, same-origin assets can run without an inline nonce.
function trustedScripts(string $source):bool {
    $inline = <<<'TAG'
<script nonce="<?=htmlspecialchars($cspNonce,ENT_QUOTES,'UTF-8')?>">
TAG;
    $assets = [
        '<script src="/aivisiory/assets/js/seo-check-text.js"></script>',
        '<script src="/aivisiory/assets/js/factor-list.js"></script>',
        '<script defer src="/aivisiory/assets/js/vision.js"></script>',
    ];
    foreach ($assets as $tag) {
        if (substr_count($source,$tag)!==1) return false;
    }
    $remaining=str_replace($assets,'',$source);
    return substr_count($remaining,$inline)===2
        && preg_match('~<script\b~i',str_replace($inline,'',$remaining))===0;
}
ensure(trustedScripts($src),'verify both assets and all inline nonce expressions');
foreach (['<script>', '<SCRIPT defer>', '<script src="/unexpected.js">', '<script nonce="fixed">'] as $bad) {
    ensure(!trustedScripts($src.$bad.'</script>'),'reject untrusted script');
}
ensure(substr_count($src,'<style nonce=')===substr_count($src,'<style'),'all inline styles nonce-tagged');
ensure(!preg_match('~<[^>]*\\bon(?:click|change|load|error)\\s*=~is',$src),'no inline event attributes');
ensure(str_contains($src,"header('Cache-Control: no-store')"),'private page no-store');
echo "PASS seo_workspace_csp_v223\\n";
