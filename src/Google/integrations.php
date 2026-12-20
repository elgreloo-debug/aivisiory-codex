<?php
// Included inside the authenticated connection card. No identifiers are selected by default.
if (!isset($connection,$csrf,$enabled) || !$enabled) return;
$cid=(int)$connection['id'];
?>
<form method="post">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="project_id" value="<?=$project?>">
<input type="hidden" name="connection_id" value="<?=$cid?>">
<?php if($kind==='BOTH'): ?>
<?php if($pairId===$cid && $pair): ?>
<?php foreach($pair as $key=>[$items,$nonce]): ?>
<label><?=$e($services[$key])?>
<select required name="resources[<?=$key?>]">
<option value="" disabled selected><?=$e($choose)?></option>
<?php foreach($items as $item): ?>
<option value="<?=$e($item['id'])?>"><?=$e($item['name'].(isset($item['permissionLevel'])?' · '.$item['permissionLevel']:''))?></option>
<?php endforeach; ?>
</select></label>
<input type="hidden" name="choices[<?=$key?>]" value="<?=$e($nonce)?>">
<?php if(!$items): ?><p><?=$e($noResources.' '.$reconnect)?></p><?php endif; ?>
<?php endforeach; ?>
<button name="action" value="save_pair"<?=(!$pair['GSC'][0]||!$pair['GA4'][0])?' disabled':''?>><?=$e($savePair)?></button>
<?php else: ?>
<button name="action" value="choose_pair"><?=$e($choose)?> · GSC + GA4</button>
<?php endif; ?>
<?php endif; ?>
</form>
<?php if(getenv('AIVISIORY_GOOGLE_ALLOW_REVOKE')==='YES'): ?>
<details><summary><?=$e($revoke)?></summary>
<form method="post">
<input type="hidden" name="csrf" value="<?=$e($csrf)?>">
<input type="hidden" name="project_id" value="<?=$project?>">
<input type="hidden" name="connection_id" value="<?=$cid?>">
<label><input type="checkbox" name="confirm_revoke" value="yes" required> <?=$e($warning)?></label>
<button name="action" value="revoke"><?=$e($revoke)?></button>
</form></details>
<?php endif; ?>
