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
<?php
[$heading,$other,$back,$missingSite]=match($lang){
    'ru'=>['Выберите сайт и ресурс GA4 для проекта','Другие домены · выберите соответствующий проект','Вернуться к подключениям','В Search Console нет сайта для этого проекта. Проверьте права или выберите другой аккаунт.'],
    'uk'=>['Виберіть сайт і ресурс GA4 для проєкту','Інші домени · виберіть відповідний проєкт','Повернутися до підключень','У Search Console немає сайту для цього проєкту. Перевірте права або виберіть інший обліковий запис.'],
    default=>['Select a site and GA4 property for','Other domains · switch to the matching project','Back to connections','No Search Console site matches this project. Check permissions or choose another account.'],
};
?>
<h2><?=$e($heading.' '.$activeProject['hostname'])?></h2>
<?php foreach($pair as $key=>[$items,$nonce]): ?>
<label><?=$e($services[$key])?>
<select autocomplete="off" required name="resources[<?=$key?>]">
<option value="" disabled selected><?=$e($choose)?></option>
<?php foreach($items as $item): ?>
<option value="<?=$e($item['id'])?>"><?=$e($item['name'].(isset($item['permissionLevel'])?' · '.$item['permissionLevel']:''))?></option>
<?php endforeach; ?>
<?php if(!empty($pair[$key]['otherSites'])): ?>
<optgroup disabled label="<?=$e($other)?>">
<?php foreach($pair[$key]['otherSites'] as $site): ?>
<option disabled value=""><?=$e($site)?></option>
<?php endforeach; ?>
</optgroup>
<?php endif; ?>
</select></label>
<input type="hidden" name="choices[<?=$key?>]" value="<?=$e($nonce)?>">
<?php if(!$items): ?><p><?=$e($key==='GSC'?$missingSite:$noResources.' '.$reconnect)?></p><?php endif; ?>
<?php endforeach; ?>
<button name="action" value="save_pair"<?=(!$pair['GSC'][0]||!$pair['GA4'][0])?' disabled':''?>><?=$e($savePair)?></button>
<p><a href="?project_id=<?=$project?>&amp;lang=<?=$e($lang)?>"><?=$e($back)?></a></p>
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
