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
   'Каждый клиент самостоятельно подключает свои Google Search Console и GA4 с разрешениями только на чтение. Выбор ресурсов доступен после подключения.'=>['Кожен клієнт самостійно підключає Google Search Console та GA4 з доступом лише для читання. Вибір ресурсів доступний після підключення.','Connect your own Google Search Console and GA4 with read-only access. Select properties after connecting.'],
   'Подключить Google'=>['Підключити Google','Connect Google'],
   'После подключения выберите ресурс в разделе '=>['Після підключення виберіть ресурс у розділі ','After connecting, select a property in '],
   'Реальные показатели Google'=>['Реальні показники Google','Real Google metrics'],
   'Данные запрашиваются только для выбранного проекта и только после подключения соответствующего ресурса. По умолчанию выбраны последние 28 полных дней. Ответ API содержит реальные дневные значения, без демо-цифр.'=>['Дані запитуються лише для вибраного проєкту після підключення ресурсу. За замовчуванням: останні 28 повних днів. Без демонстраційних значень.','Data is requested only for the selected project after connecting a property. Default: last 28 complete days. No demo metrics.'],
   'Проект'=>['Проєкт','Project'],
   'Источник'=>['Джерело','Source'],
   'Период'=>['Період','Period'],
   '7 дней'=>['7 днів','7 days'],
   '28 дней'=>['28 днів','28 days'],
   '90 дней'=>['90 днів','90 days'],
   'Сравнить с предыдущим периодом'=>['Порівняти з попереднім періодом','Compare with previous period'],
   'Показать показатели'=>['Показати показники','Show metrics'],
   'Выберите проект и источник, затем запросите данные.'=>['Виберіть проєкт і джерело, потім запитайте дані.','Choose a project and source, then request data.'],
   'Growth Opportunities · возможности роста'=>['Growth Opportunities · можливості зростання','Growth Opportunities'],
   'Анализ до 250 ведущих страниц из подключённого Google Search Console. Показываем факты, а не выдуманные прогнозы. Результат не является полным аудитом всех страниц.'=>['Аналіз до 250 провідних сторінок із підключеного Google Search Console. Лише фактичні дані, не прогнози. Це не повний аудит сайту.','Analyze up to 250 leading pages from connected Google Search Console. Evidence, not invented forecasts. This is not a full-site audit.'],
   'Найти возможности роста'=>['Знайти можливості зростання','Find growth opportunities'],
   'Подключите GSC и выберите проект для анализа.'=>['Підключіть GSC і виберіть проєкт для аналізу.','Connect GSC and select a project to analyze.'],
   'Сохранённые рекомендации'=>['Збережені рекомендації','Saved recommendations'],
   'Показать задачи'=>['Показати завдання','Show tasks'],
   'Показать ещё'=>['Показати ще','Show more'],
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
