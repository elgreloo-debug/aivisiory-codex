<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!isset($argv[1])||!is_dir($argv[1]))exit(77);
require_once __DIR__.'/support/PdfOrder.php';
$dir=realpath($argv[1]);
$files=glob($dir.'/*.pdf');
$expected=($argv[2]??"")==="--extra"?36:125;
pdfCheck(count($files)===$expected && count(scandir($dir))===$expected+2,'expected isolated catalog directory');
require_once __DIR__.'/support/PdfPacket.php';
pdfCheckPacket($expected===36?'extra':'catalog',$files);
$rows=[];
foreach($files as $file){
    $name=basename($file);
    pdfCheck(!is_link($file)&&preg_match('/^(en|ru|uk|ua)-[a-z0-9_-]+\.pdf$/D',$name)===1,'unexpected input');
    $info=pdfRead('pdfinfo',$file);
    pdfCheck(preg_match('/^Pages:\s+([1-9][0-9]*)$/m',$info,$match)===1,$name);
    $rows[]=[$name,$match[1],hash_file('sha256',$file),'PENDING','PENDING','','','',''];
}
$out=fopen($dir.'/review.csv','xb');
fwrite($out,"\xEF\xBB\xBF");
fputcsv($out,['Файл','Страниц','SHA256','Вид','Диктор','Устройство и версии','Страница','Ошибка или результат','Проверил'],',','"','');
foreach($rows as $row)fputcsv($out,$row,',','"','');
fclose($out);
$guide=<<<'GUIDE'
Синтетические отчёты AIVisiory. Содержат идентификатор PDF/UA-1; визуальную и экранно-дикторскую проверку фиксируйте отдельно.
В review.csv отмечайте PASS или FAIL отдельно для вида и диктора. Оставьте PENDING для непроверенного.
1. Откройте файл. Сверьте заголовок, переносы, числа и длинные адреса при обычном масштабе и увеличении. Поверните экран.
2. Включите экранный диктор. Сверьте язык, переходы между заголовками, порядок значений с единицами, группами и рекомендациями. Проверьте переход через границы страниц.
3. Пропуск, наложение, обрезание, повтор или подмена значения означают FAIL. Запишите страницу, ожидаемое и фактическое поведение, устройство, ОС, приложение, версию и имя проверяющего.
4. На iPhone дополнительно откройте экспорт из Safari и в «Файлах» с VoiceOver. Повторите для каждого языка. Проверка скачивания в кабинете проводится отдельно.
GUIDE;
pdfCheck(file_put_contents($dir.'/README.txt',$guide)===strlen($guide),'instructions');
echo "PASS $expected synthetic reports indexed for visual and screen reader checks\n";
