<?php
declare(strict_types=1);
require_once __DIR__.'/../src/Platform/AdminLocale.php';
use AIVisiory\Platform\AdminLocale;
$checks=0;$failures=[];
$assert=static function(bool $ok,string $name)use(&$checks,&$failures):void{$checks++;if(!$ok)$failures[]=$name;};
$assert(AdminLocale::resolve('en')==='en','en locale resolves');
$assert(AdminLocale::resolve('ru')==='ru','ru locale resolves');
$assert(AdminLocale::resolve('ua')==='uk','ua alias maps to uk');
$assert(AdminLocale::resolve('uk')==='uk','uk locale resolves');
$assert(AdminLocale::resolve('xx')==='ru','unknown locale safely defaults to ru');
$screens=['login'=>['crumb','email','password','submit'],'overview'=>['heading','role','menu'],'support'=>['title','queue','send'],'providers'=>['title','status','field','switch'],'pricing'=>['title','save','cost','switch','unavailable','denied']];
foreach($screens as $screen=>$keys){$translations=[];foreach(['en','ru','uk'] as $locale){$copy=AdminLocale::copy($screen,$locale);foreach($keys as $key)$assert(array_key_exists($key,$copy),$screen.'/'.$locale.'/'.$key.' key exists');$translations[]=(string)$copy[$keys[0]];} $assert(count(array_unique($translations))===3,$screen.' has three distinct localized titles');}
$root=dirname(__DIR__);$pages=['index.php','login.php','support.php','providers.php','pricing.php'];
foreach($pages as $page){$source=(string)file_get_contents($root.'/public/platform-admin/'.$page);$assert(str_contains($source,"AdminLocale::copy('".match($page){'index.php'=>'overview','login.php'=>'login','support.php'=>'support','providers.php'=>'providers',default=>'pricing'}),$page.' uses shared locale catalog');$assert(str_contains($source,'lang="<?=$h($lang)?>"')||str_contains($source,'lang="<?=$e($lang)?>"')||str_contains($source,'lang="<?= $h($lang) ?>"'),$page.' sets document locale');$staticSwitch=str_contains($source,'?lang=en')&&str_contains($source,'?lang=ru')&&str_contains($source,'?lang=uk');$dynamicSupportSwitch=$page==='support.php'&&str_contains($source,"'lang'=>'en'")&&str_contains($source,"'lang'=>'ru'")&&str_contains($source,"'lang'=>'uk'");$assert($staticSwitch||$dynamicSupportSwitch,$page.' offers EN RU UA switch');}
foreach(['support.php','providers.php','pricing.php','login.php','index.php'] as $page){$source=(string)file_get_contents($root.'/public/platform-admin/'.$page);$assert(str_contains($source,"name=\"lang\""),$page.' preserves locale in forms or logout');}
$operations=(string)file_get_contents($root.'/public/platform-admin/operations.php');
$readiness=(string)file_get_contents($root.'/public/platform-admin/readiness.php');
$assert(str_contains($operations,"'url'=>'/aivisiory/admin?lang='.\$locale"),'operations breadcrumb preserves locale');
$assert(str_contains($operations,'href="/aivisiory/admin?lang=<?=$e($locale)?>"'),'operations return link preserves locale');
$assert(str_contains($readiness,"'url'=>'/aivisiory/admin?lang='.\$lang"),'readiness breadcrumb preserves locale');
$assert(str_contains($readiness,'href="/aivisiory/admin?lang=<?=$e($lang)?>"'),'readiness return link preserves locale');
$providers=(string)file_get_contents($root.'/public/platform-admin/providers.php');
$support=(string)file_get_contents($root.'/public/platform-admin/support.php');
$assert(str_contains($support, "'ticket_id'=>\$localeTicket"),'support language switch retains the selected ticket');
$assert(str_contains($providers,"'probe_disabled'"),'provider disabled explanation is localized');
$assert(!str_contains($providers,'ProviderLiveProbe::run('),'provider live probe cannot dispatch without separate approval');
$assert(!str_contains($providers,'action" value="live_probe"'),'disabled live probe is not offered as an actionable button');
if($failures){fwrite(STDERR,"FAIL ".count($failures)."/".$checks."\n".implode("\n",$failures)."\n");exit(1);}echo "PASS {$checks} admin locale assertions\n";
