<?php
declare(strict_types=1);
namespace AIVisiory\Account;
final class AccountText {
 public static function locale(mixed $value):string {return is_string($value)&&in_array($value,['en','ru','uk','ua'],true)?($value==='ua'?'uk':$value):'en';}
 public static function get(string $locale):array {
  return match(self::locale($locale)) {
   'ru'=>[
    'language'=>'Язык','account_nav'=>'Аккаунт',
    'login'=>'Вход в AIVisiory','register'=>'Создать аккаунт','forgot'=>'Восстановить пароль','verify'=>'Подтвердить email','reset'=>'Задать новый пароль','resend'=>'Повторить письмо подтверждения',
    'intro_login'=>'Войдите, чтобы управлять проектами и анализами.','intro_register'=>'Создайте личный кабинет и подтвердите email. Кошелёк создаётся с нулевым балансом.',
    'intro_forgot'=>'Укажите email аккаунта. Если восстановление доступно, мы подготовим письмо со ссылкой на один час.',
    'intro_verify'=>'Подтвердите действие кнопкой ниже. Простое открытие ссылки не активирует аккаунт.',
    'intro_reset'=>'Создайте новый пароль. После изменения все прежние сессии будут завершены.',
    'intro_resend'=>'Укажите email, чтобы получить новую ссылку подтверждения. Предыдущая ссылка перестанет работать.',
    'email'=>'Email','password'=>'Пароль (от 12 символов)','password_confirm'=>'Повторите пароль','tenant'=>'ID аккаунта (необязательно)','submit'=>'Продолжить','google'=>'Войти через Google',
    'accepted'=>'Если действие доступно для этого адреса, письмо добавлено в очередь доставки. Проверьте почту.',
    'verified'=>'Email подтверждён. Теперь можно войти.','changed'=>'Пароль изменён. Войдите с новым паролем.',
    'invalid'=>'Проверьте данные. Пароль должен содержать не менее 12 символов; повтор должен совпадать.',
    'invalid_token'=>'Ссылка недействительна, истекла или уже использована. Запросите новую.',
    'login_error'=>'Не удалось войти. Проверьте данные и подтверждение email.','csrf'=>'Сессия формы истекла. Обновите страницу и повторите действие.',
    'limited'=>'Слишком много попыток. Повторите через 15 минут.','unavailable'=>'Действие временно недоступно. Повторите позже.',
    'mail_verify_subject'=>'AIVisiory — подтвердите email','mail_reset_subject'=>'AIVisiory — восстановление пароля',
    'mail_verify_text'=>'Для подтверждения email откройте ссылку и подтвердите действие. Ссылка действует 24 часа. Если вы не создавали аккаунт, проигнорируйте письмо.',
    'mail_reset_text'=>'Для изменения пароля откройте ссылку. Ссылка действует один час. Если вы не запрашивали изменение, не используйте её.',
   ],
   'uk'=>[
    'language'=>'Мова','account_nav'=>'Обліковий запис',
    'login'=>'Вхід до AIVisiory','register'=>'Створити обліковий запис','forgot'=>'Відновити пароль','verify'=>'Підтвердити email','reset'=>'Установити новий пароль','resend'=>'Повторити лист підтвердження',
    'intro_login'=>'Увійдіть, щоб керувати проєктами й аналізами.','intro_register'=>'Створіть особистий кабінет і підтвердьте email. Гаманець створюється з нульовим балансом.',
    'intro_forgot'=>'Укажіть email облікового запису. Якщо відновлення доступне, ми підготуємо лист із посиланням на одну годину.',
    'intro_verify'=>'Підтвердьте дію кнопкою нижче. Відкриття посилання не активує обліковий запис.',
    'intro_reset'=>'Створіть новий пароль. Після зміни всі попередні сесії будуть завершені.',
    'intro_resend'=>'Укажіть email, щоб отримати нове посилання підтвердження. Попереднє посилання втратить чинність.',
    'email'=>'Email','password'=>'Пароль (від 12 символів)','password_confirm'=>'Повторіть пароль','tenant'=>'ID облікового запису (необов’язково)','submit'=>'Продовжити','google'=>'Увійти через Google',
    'accepted'=>'Якщо дія доступна для цієї адреси, лист додано до черги доставки. Перевірте пошту.',
    'verified'=>'Email підтверджено. Тепер можна увійти.','changed'=>'Пароль змінено. Увійдіть із новим паролем.',
    'invalid'=>'Перевірте дані. Пароль має містити щонайменше 12 символів; повтор має збігатися.',
    'invalid_token'=>'Посилання недійсне, прострочене або вже використане. Запросіть нове.',
    'login_error'=>'Не вдалося увійти. Перевірте дані та підтвердження email.','csrf'=>'Сесія форми завершилася. Оновіть сторінку й повторіть дію.',
    'limited'=>'Забагато спроб. Повторіть через 15 хвилин.','unavailable'=>'Дія тимчасово недоступна. Повторіть пізніше.',
    'mail_verify_subject'=>'AIVisiory — підтвердьте email','mail_reset_subject'=>'AIVisiory — відновлення пароля',
    'mail_verify_text'=>'Щоб підтвердити email, відкрийте посилання та підтвердьте дію. Посилання діє 24 години. Якщо ви не створювали обліковий запис, проігноруйте лист.',
    'mail_reset_text'=>'Щоб змінити пароль, відкрийте посилання. Воно діє одну годину. Якщо ви не запитували зміну, не використовуйте його.',
   ],
   default=>[
    'language'=>'Language','account_nav'=>'Account',
    'login'=>'Sign in to AIVisiory','register'=>'Create an account','forgot'=>'Recover your password','verify'=>'Verify your email','reset'=>'Set a new password','resend'=>'Resend verification email',
    'intro_login'=>'Sign in to manage your projects and analyses.','intro_register'=>'Create your account and verify your email. Your wallet starts with a zero balance.',
    'intro_forgot'=>'Enter your account email. If recovery is available, we will queue an email with a link valid for one hour.',
    'intro_verify'=>'Confirm using the button below. Opening this link alone does not activate your account.',
    'intro_reset'=>'Choose a new password. All earlier sessions will expire after this change.',
    'intro_resend'=>'Enter your email to request a new verification link. The previous link will stop working.',
    'email'=>'Email','password'=>'Password (at least 12 characters)','password_confirm'=>'Repeat password','tenant'=>'Account ID (optional)','submit'=>'Continue','google'=>'Sign in with Google',
    'accepted'=>'If this action is available for that address, an email has been queued for delivery. Check your inbox.',
    'verified'=>'Email verified. You can now sign in.','changed'=>'Password changed. Sign in with your new password.',
    'invalid'=>'Check your details. Use at least 12 password characters and a matching confirmation.',
    'invalid_token'=>'This link is invalid, expired or already used. Request a new one.',
    'login_error'=>'Unable to sign in. Check your credentials and email verification.','csrf'=>'This form session expired. Reload the page and try again.',
    'limited'=>'Too many attempts. Please try again in 15 minutes.','unavailable'=>'This action is temporarily unavailable. Please try again later.',
    'mail_verify_subject'=>'AIVisiory — verify your email','mail_reset_subject'=>'AIVisiory — password recovery',
    'mail_verify_text'=>'Open the link and confirm the action to verify your email. This link expires in 24 hours. If you did not create an account, ignore this email.',
    'mail_reset_text'=>'Open the link to change your password. It expires in one hour. If you did not request this change, do not use it.',
   ]
  };
 }
}
