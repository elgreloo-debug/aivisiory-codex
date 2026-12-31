<?php
declare(strict_types=1);
namespace AIVisiory\Account;

require_once __DIR__.'/../Finance/WalletPage.php';
use AIVisiory\Finance\WalletPage;

final class CabinetMenu
{
    public static function load(\PDO $db,int $user):array
    {
        $query=$db->prepare("SELECT u.email,p.first_name,p.last_name,w.available_cents
            FROM users u LEFT JOIN user_preferences p ON p.user_id=u.id
            LEFT JOIN wallet_accounts w ON w.user_id=u.id AND w.currency='USD'
            WHERE u.id=?");
        $query->execute([$user]);
        $row=$query->fetch(\PDO::FETCH_ASSOC);
        if(!$row)throw new \RuntimeException('UNAUTHENTICATED');
        $name=trim($row['first_name'].' '.$row['last_name']);
        return [
            'name'=>$name,
            'initial'=>mb_strtoupper(mb_substr($name!==''?$name:$row['email'],0,1)),
            'balance'=>WalletPage::money((int)($row['available_cents']??0))
        ];
    }

    public static function render(array $account,string $lang,string $role,string $csrf,int $project=0):string
    {
        $e=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        [$profile,$money,$wallet,$settings,$security,$support,$notifications,$logout,$home,$admin,$demo]=match($lang){
            'ru'=>['Профиль','Баланс','Баланс и платежи','Настройки','Безопасность аккаунта','Поддержка','Уведомления','Выйти','Личный кабинет','Управление','Демо ИИ'],
            'uk'=>['Профіль','Баланс','Баланс і платежі','Налаштування','Безпека облікового запису','Підтримка','Сповіщення','Вийти','Особистий кабінет','Керування','Демо ШІ'],
            default=>['Profile','Balance','Balance & billing','Settings','Account security','Support','Notifications','Sign out','Dashboard','Operations','AI Demo']
        };
        $name=$e(($account['name']??'')?:$profile);
        $amount=$e($account['balance']??'—');
        $initial=$e($account['initial']??mb_substr($profile,0,1));
        $suffix='?lang='.$lang;
        $link=static fn($path,$label)=>'<a href="/aivisiory/'.$path.'">'.$label.'</a>';
        $links=$link('dashboard/settings'.$suffix.'#profile',$profile)
            .$link('dashboard/wallet'.$suffix,$wallet)
            .$link('dashboard/settings'.$suffix.'#preferences',$settings)
            .$link('account-security'.$suffix,$security)
            .$link('dashboard/notifications'.$suffix,$notifications)
            .$link('dashboard/support'.$suffix,$support)
            .$link('dashboard'.$suffix.($project?'&amp;project_id='.$project:''),$home);
        if(in_array($role,['owner','admin'],true))$links.=$link('account/admin'.$suffix,$admin);
        $links.=$link('ai-demo'.$suffix,$demo);
        if($lang==='ru')$links.=$link('dashboard?lang=ru&amp;demo=overview','Демо кабинета');
        $links.=$link(($lang==='en'?'':($lang==='uk'?'ua':'ru').'/').'blog',$lang==='en'?'Blog':'Блог');
        return '<a class="av-balance" href="/aivisiory/dashboard/wallet'.$suffix.'" aria-label="'.$money.' '.$amount.'"><span>'.$money.'</span><strong>'.$amount.'</strong></a>'
            .'<details class="account-links"><summary aria-label="'.$profile.' · '.$name.'"><span class="av-initial" aria-hidden="true">'.$initial.'</span><span class="av-name">'.$name.'</span></summary>'
            .'<div class="av-pop"><strong>'.$name.'</strong><nav aria-label="'.$profile.'">'.$links.'</nav>'
            .'<form method="post" action="/aivisiory/logout"><input type="hidden" name="csrf" value="'.$e($csrf).'"><button type="submit">'.$logout.'</button></form></div></details>';
    }
}
