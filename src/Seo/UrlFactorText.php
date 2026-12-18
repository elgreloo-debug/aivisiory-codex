<?php
declare(strict_types=1);
namespace AIVisiory\Seo;

/** Transport, path and query observations are derived from the supplied address only. */
final class UrlFactorText {
    public static function dictionary(string $lang):array {
        $rows=match($lang){
            'ru'=>[
                'A10'=>['Проверен только адрес. TLS и перенаправления не измерены.','Проверьте сертификат HTTPS и конечный адрес в браузере.','Проверьте доступность HTTPS и переход с HTTP на тот же ресурс.'],
                'A12'=>['Длина пути в байтах. Сама длина не определяет качество.','Сверьте путь с основным адресом страницы. Не меняйте его только из-за длины.'],
                'A13'=>['Длина строки запроса в байтах без знака вопроса. Дубли не подтверждены.','При добавлении параметров проверьте, меняется ли содержимое.','Сравните страницу с параметрами и без них до изменения canonical.'],
                'missing'=>'Укажите полный адрес HTTP или HTTPS без логина и пароля.'
            ],
            'uk','ua'=>[
                'A10'=>['Перевірено лише адресу. TLS і перенаправлення не виміряно.','Перевірте сертифікат HTTPS і кінцеву адресу в браузері.','Перевірте доступність HTTPS та перехід з HTTP на той самий ресурс.'],
                'A12'=>['Довжина шляху в байтах. Сама довжина не визначає якість.','Звірте шлях з основною адресою сторінки. Не змінюйте його лише через довжину.'],
                'A13'=>['Довжина рядка запиту в байтах без знака питання. Дублі не підтверджені.','При додаванні параметрів перевірте, чи змінюється вміст.','Порівняйте сторінку з параметрами й без них перед зміною canonical.'],
                'missing'=>'Укажіть повну адресу HTTP або HTTPS без логіна й пароля.'
            ],
            default=>[
                'A10'=>['Address only. TLS and redirects were not measured.','Check the HTTPS certificate and final address in a browser.','Check HTTPS availability and whether HTTP redirects to the same resource.'],
                'A12'=>['Path length in bytes. Length alone does not determine quality.','Compare this path with the preferred page URL before considering a change.'],
                'A13'=>['Query length in bytes excluding the question mark. Duplicates are unconfirmed.','If adding parameters, check whether they change the content.','Compare the page with and without parameters before changing its canonical URL.'],
                'missing'=>'Provide an absolute HTTP or HTTPS URL without credentials.'
            ]
        };
        $out=[];
        foreach(['A10','A12','A13'] as $id){
            $row=$rows[$id];
            $out[$id]=['limitation'=>$row[0],'OBSERVED'=>$row[1],'NEEDS_REVIEW'=>$row[2]??$row[1],
                'query'=>$row[2]??$row[1],'NOT_MEASURED'=>$rows['missing']];
        }
        return $out;
    }
}
