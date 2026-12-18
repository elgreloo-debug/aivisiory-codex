<?php
declare(strict_types=1);
$src=file_get_contents(__DIR__.'/../public/seo_action_workspace.php');
function ensure(bool $ok,string $why):void {if(!$ok)throw new RuntimeException($why);}
ensure(str_contains($src,'$cspNonce=base64_encode(random_bytes(18))'),'random per-response nonce');
ensure(str_contains($src,"script-src 'self' 'nonce-"),'strict script CSP with nonce');
ensure(str_contains($src,"style-src 'self' 'nonce-"),'strict style CSP with nonce');
ensure(substr_count($src,'<script nonce=')===substr_count(str_replace('<script src="/aivisiory/assets/js/seo-check-text.js"></script>','',$src),'<script'),'all inline scripts nonce-tagged');
ensure(substr_count($src,'<style nonce=')===substr_count($src,'<style'),'all inline styles nonce-tagged');
ensure(!preg_match('/\\bon(?:click|change|load|error)\\s*=/i',$src),'no inline event attributes');
ensure(str_contains($src,"header('Cache-Control: no-store')"),'private page no-store');
echo "PASS seo_workspace_csp_v223\\n";
