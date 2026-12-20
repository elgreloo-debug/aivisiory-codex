<?php
declare(strict_types=1);
namespace AIVisiory\Dashboard;
final class DashboardLocalization {
 public static function locale(mixed $value):string {
  return $value==='ua'?'uk':(is_string($value)&&in_array($value,['en','ru','uk'],true)?$value:'ru');
 }
 public static function translate(string $html,string $locale):string {
  if($locale==='ru')return $html;
  $map=[
   'Один сайт — один проект. Создание проекта не списывает средства.'=>['Один сайт — один проєкт. Створення проєкту не списує кошти.','One website per project. Creating a project does not charge your wallet.'],
   'Проект'=>['Проєкт','Project'],
   'Добавить URL в проект'=>['Додати URL до проєкту','Add URLs to a project'],
   'Вставьте список адресов, каждый с новой строки, или загрузите TXT/CSV/XLSX. Сначала проверьте список; сохранение не запускает анализ и не списывает деньги.'=>['Вставте URL по одному в рядку або завантажте TXT/CSV/XLSX. Спочатку перевірте список; збереження не запускає аналіз і не списує кошти.','Enter one URL per line or upload TXT/CSV/XLSX. Preview first; saving does not run analysis or charge your wallet.'],
   'URL (по одному в строке)'=>['URL (по одному в рядку)','URLs (one per line)'],
   'TXT, CSV или XLSX'=>['TXT, CSV або XLSX','TXT, CSV or XLSX'],
   'Проверить URL'=>['Перевірити URL','Preview URLs'],
   'Сохранить проверенные URL'=>['Зберегти перевірені URL','Save validated URLs'],
   'Предварительная цена и запуск анализа появятся после подключения проверенного расчёта стоимости.'=>['Попередня ціна та запуск аналізу стануть доступні після перевірки розрахунку вартості.','Pricing and analysis execution will become available after verified cost estimation is implemented.'],
   'Демо-расчёт стоимости'=>['Демо-розрахунок вартості','Demo cost estimate'],
   'ДЕМО — не платёжное предложение.'=>['ДЕМО — не платіжна пропозиція.','DEMO — not a payment quote.'],
   'Расчёт по сохранённым URL. Изменить условные расходы можно в панели управления аккаунтом.'=>['Розрахунок за збереженими URL. Умовні витрати можна змінити в панелі керування.','Estimate based on saved URLs. Demo costs can be adjusted in account operations.'],
   'Выберите сервисы'=>['Виберіть сервіси','Select services'],
   'SEO-анализ'=>['SEO-аналіз','SEO analysis'],
   'Техническое SEO'=>['Технічне SEO','Technical SEO'],
   'AI-анализ'=>['AI-аналіз','AI analysis'],
   'Ключевые слова'=>['Ключові слова','Keywords'],
   'Показать демо-расчёт (JSON)'=>['Показати демо-розрахунок (JSON)','Show demo estimate (JSON)'],
   'Данные проектов поступают из MySQL с проверкой принадлежности пользователю. Демо-показатели не используются.'=>['Дані проєктів надходять із MySQL із перевіркою доступу користувача. Демо-показники не використовуються.','Project data comes from MySQL with membership checks. No demo metrics are shown.'],
   'Безопасность аккаунта'=>['Безпека облікового запису','Account security'],
   'Блог'=>['Блог','Blog'],
   'Управление'=>['Керування','Operations'],
  ];
  $replacements=[];
  foreach($map as $original=>$localized){$replacements[$original]=$localized[$locale==='uk'?0:1];}
  return strtr($html,$replacements);
 }
}
