<?php
declare(strict_types=1);
require_once __DIR__.'/../support/LargeDatasetFixture.php';
require_once __DIR__.'/../../src/Security.php';
use AIVisiory\Security\Security;
if (PHP_SAPI!=='cli'||getenv('AIVISIORY_ENV')!=='test'||getenv('AIVISIORY_DISPOSABLE_DB')!=='YES') exit(77);
$f=new LargeDatasetFixture();
try {
    $sessions=[];
    foreach ([$f->user,$f->other] as $user) {
        session_id('');
        session_start(Security::sessionOptions(false));
        $_SESSION=['tenant_id'=>$f->tenant,'user_id'=>$user,'credentials_version'=>1,'csrf'=>bin2hex(random_bytes(32)),
            'authenticated_at'=>time(),'last_seen_at'=>time()];
        $sessions[]=session_id();
        session_write_close();
    }
    require_once __DIR__.'/../../src/Seo/TrustedVisibleText.php';
    $db=$f->db;
    $p=$f->projects[0];
    $uk='Щоб дізнатися більше про співпрацю, зв’яжіться з відділом підтримки клієнтів нашої компанії.';
    $ru='Чтобы получить подробные условия сотрудничества, свяжитесь с отделом поддержки клиентов нашей компании.';
    $urls=$db->prepare('INSERT INTO project_urls(tenant_id,project_id,url,url_hash) VALUES(?,?,?,?)');
    require_once __DIR__.'/../../src/Seo/PageReportPipeline.php';
    require_once __DIR__.'/../../src/Seo/PageCheckHistory.php';
    require_once __DIR__.'/../../src/Seo/ProjectTextSnapshotRepository.php';
    $ids=[];
    $analyze=function(string $path,string $lang,string $text)use($db,$f,$p,$urls,&$ids){
        $url='https://large.example'.$path;
        if(!isset($ids[$path])){
            $urls->execute([$f->tenant,$p,$url,hash('sha256',$url,true)]);
            $ids[$path]=(int)$db->lastInsertId();
        }
        $html='<html lang="'.$lang.'"><head><meta charset="utf-8"></head><body><main>'.$text.'</main></body></html>';
        if($path==='/ru/contacts/'){
            $head='<title>Как связаться с отделом продаж</title><meta name="viewport" content="width=device-width, initial-scale=1">'.
                '<meta name="description" content="Адрес, телефон и часы работы отдела продаж, информация об оформлении заказа и доставке.">'.
                '<link rel="canonical" href="'.$url.'">';
            $html=str_replace('</head><body>',$head.'</head><body><h1>Контакты</h1>',$html);
        }
        $report=AIVisiory\Seo\PageReportPipeline::analyze($html,$url);
        if($path==='/ru/contacts/' && $report['issues']!==0)throw new RuntimeException('Expected passing base HTML checks');
        AIVisiory\Seo\PageCheckHistory::save($db,$f->tenant,$p,$ids[$path],$f->user,$report);
        AIVisiory\Seo\ProjectTextSnapshotRepository::storeAnalyzedText($db,$f->tenant,$p,$f->user,$ids[$path],$report,
            AIVisiory\Seo\TrustedVisibleText::extract($html));
    };
    $analyze('/contacts/','uk',$uk);
    $analyze('/ru/contacts/','ru',$uk);
    $analyze('/news/','uk-UA',$ru.' Новые запчасти уже доступны, выберите подходящие товары.');
    $analyze('/ru/empty/','uk-UA','Контакти');
    $target=$ids['/ru/contacts/'];
    echo json_encode([$sessions,$p,$target,$ids['/news/']],JSON_THROW_ON_ERROR),"\n";
    while($cmd=fgets(STDIN)){
        switch(trim($cmd)){
            case 'batch':
                for($i=1;$i<=8;$i++)$analyze("/queue-$i/",'uk',"$uk $i");
                break;
            case 'recheck':
                $analyze('/queue-1/','uk',"$uk ".bin2hex(random_bytes(6)));
                break;
            case 'alternates':
                $analyze('/catalog/','uk',$uk);
                $analyze('/ru/catalog','ru',$uk);
                $analyze('/catalog/?type=oil','uk',$uk);
                $analyze('/','uk',$uk);
                $analyze('/ru','ru',$uk);
                break;
            case 'wrong-address':
                // An inconsistent report must not identify either side as a duplicate.
                $db->prepare("UPDATE seo_page_checks SET report_json=JSON_SET(report_json,'$.url','https://large.example/ru/Catalog')
                    WHERE tenant_id=? AND project_id=? AND url_id=?")->execute([$f->tenant,$p,$ids['/ru/catalog']]);
                break;
            case 'translated':
                $analyze('/ru/catalog','ru',$ru);
                $analyze('/ru','ru',$ru);
                break;
            case 'english':
                $en='You can find the right parts for your car and check whether they are available from our warehouse. We will help you with the order.';
                $analyze('/en-GB/parts/','en-GB',$uk);
                $analyze('/uk/parts/','uk',$uk);
                $analyze('/en/shipping/','en',$ru.' Новые запчасти уже доступны, выберите подходящие товары.');
                $analyze('/ru/delivery/','ru',$en);
                $analyze('/uk/delivery/','uk-UA',$en.' Today.');
                $analyze('/en/correct/','en',$en);
                $analyze('/ru/brands/','ru','Toyota Lexus Mazda Subaru Opel Citroen Mercedes Ford Renault Hyundai Volvo Audi Volkswagen BMW Suzuki Honda Nissan Seat Peugeot Skoda');
                $analyze('/uk/bilingual/','uk',$uk.' '.$en);
                break;
            case 'instructions':
                $orderUk='Якщо товару немає на складі, ви можете замовити його через сайт або звернутися до нас за телефоном.';
                $orderRu='Если товара нет на складе, вы можете заказать его через сайт или обратиться к нам по телефону.';
                $analyze('/ru/instructions-order/','ru',$orderUk);
                $analyze('/uk/instructions-order/','uk',$orderRu);
                $analyze('/ru/instructions-pickup/','ru','Щоб отримати товар, вкажіть номер замовлення та оберіть спосіб доставки.');
                $analyze('/uk/instructions-pickup/','uk','Чтобы получить товар, укажите номер заказа и выберите способ доставки.');
                $analyze('/uk/neutral-repeat/','uk',str_repeat('если или ',10));
                $analyze('/ru/neutral-mixed/','ru',$orderRu.' '.$orderUk);
                $analyze('/ru/neutral-order/','ru',$orderRu);
                $analyze('/uk/neutral-order/','uk',$orderUk);

                $switch='Українська Русский English ';
                $analyze('/uk/nav-order/','uk',$switch.$orderRu);
                $analyze('/ru/nav-order/','ru','Контакты '.$switch.$orderUk);
                $analyze('/uk/nav-mixed/','uk',$switch.$orderUk.' '.$orderRu);
                $analyze('/ru/nav-short/','ru',str_repeat($switch,6));
                break;
            case 'regional':
                $analyze('/uk-UA/offers/','uk-UA',$uk);
                $analyze('/ru-UA/offers/','uk-UA',$uk);
                $analyze('/ru/mixed/','ru',$uk.' '.$ru);
                $analyze('/unknown/','',$uk);
                break;
            case 'partial':
                $analyze('/ru/empty/','ru','Контакты');
                $analyze('/ru/contacts/','ru',$uk.' Інша назва сторінки.');
                $analyze('/news/','uk-UA',$uk.' Замовляйте запчастини.');
                break;
            case 'stale':
                $db->prepare("UPDATE seo_page_text_snapshots SET captured_at='2001-01-01' WHERE url_id=?")->execute([$target]);
                break;
            case 'delayed-text':
                // A late write from the old check shares the new report's timestamp.
                $db->prepare('UPDATE seo_page_text_snapshots SET visible_text=?,captured_at=(
                    SELECT checked_at FROM seo_page_checks WHERE tenant_id=? AND project_id=? AND url_id=?
                    ORDER BY id DESC LIMIT 1) WHERE tenant_id=? AND project_id=? AND url_id=?')
                    ->execute([$uk,$f->tenant,$p,$target,$f->tenant,$p,$target]);
                break;
            case 'fixed':
                $analyze('/ru/contacts/','ru',$ru);
                break;
            default: throw new RuntimeException('Invalid command');
        }
        echo "ok\n";
    }
}finally{
    foreach(['seo_page_text_snapshots','seo_page_checks','project_urls'] as $table)
        $f->db->prepare("DELETE FROM $table WHERE tenant_id=?")->execute([$f->tenant]);
    $f->cleanup();
}
