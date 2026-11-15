<?php
declare(strict_types=1);
namespace AIVisiory\Seo;
final class ReportListText {
 public static function locale(mixed $value):string{return $value==='ua'?'uk':(is_string($value)&&in_array($value,['en','ru','uk'],true)?$value:'en');}
 public static function words(string $lang):array{return match(self::locale($lang)){
 'ru'=>['title'=>'Последние SEO-отчёты','empty'=>'Сохранённых SEO-отчётов пока нет.','open'=>'Открыть план действий','date'=>'Проверен','issues'=>'Проблемы','passed'=>'Пройдено','back'=>'Личный кабинет','analysis'=>'Локальный HTML-анализ и сохранённые рекомендации','invalid'=>'Проверьте выбранный проект.','denied'=>'Нет доступа к этому проекту.','unauthenticated'=>'Сеанс завершён. Войдите снова.','unavailable'=>'Отчёты временно недоступны. Повторите попытку позже.'],
 'uk'=>['title'=>'Останні SEO-звіти','empty'=>'Збережених SEO-звітів поки немає.','open'=>'Відкрити план дій','date'=>'Перевірено','issues'=>'Проблеми','passed'=>'Пройдено','back'=>'Кабінет','analysis'=>'Локальний HTML-аналіз і збережені рекомендації','invalid'=>'Перевірте вибраний проєкт.','denied'=>'Немає доступу до цього проєкту.','unauthenticated'=>'Сеанс завершено. Увійдіть знову.','unavailable'=>'Звіти тимчасово недоступні. Спробуйте пізніше.'],
 default=>['title'=>'Recent SEO reports','empty'=>'No saved SEO reports yet.','open'=>'Open action plan','date'=>'Checked','issues'=>'Issues','passed'=>'Passed','back'=>'Dashboard','analysis'=>'Local HTML analysis and saved recommendations','invalid'=>'Check the selected project.','denied'=>'You do not have access to this project.','unauthenticated'=>'Your session expired. Sign in again.','unavailable'=>'Reports are temporarily unavailable. Try again later.']};}
}
