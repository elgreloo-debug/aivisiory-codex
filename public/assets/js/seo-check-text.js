(() => {
'use strict';
// Translate known analyzer templates only. Never translate user titles, URLs or custom recommendations.
const locale=document.documentElement.lang;
const advice={
 http_status:['Проверьте HTTP-статус и доступность страницы.','Check the HTTP status and page availability.','Перевірте HTTP-статус і доступність сторінки.'],
 title:['Добавьте уникальный информативный title ориентировочно 15–65 символов.','Write a unique, informative title of about 15–65 characters.','Додайте унікальний інформативний заголовок title обсягом приблизно 15–65 символів.'],
 meta_description:['Добавьте содержательное meta description (ориентир 50–170 символов).','Write a meaningful meta description of about 50–170 characters.','Додайте змістовний метаопис обсягом приблизно 50–170 символів.'],
 h1:['Используйте один основной заголовок H1 на странице.','Use one main H1 heading on the page.','Використовуйте один основний заголовок H1 на сторінці.'],
 canonical:['Проверьте необходимость и добавьте корректный canonical URL.','Check whether a canonical URL is needed and add the correct one.','Перевірте потребу в канонічній URL-адресі та додайте її за потреби.'],
 image_alt:['Добавьте осмысленный alt информативным изображениям; декоративным допустим пустой alt.','Describe informative images with alt text. Decorative images can have empty alt text.','Додайте змістовний alt до інформативних зображень. Для декоративних зображень alt може бути порожнім.'],
 html_lang:['Укажите lang на элементе html.','Set the lang attribute on the html element.','Укажіть атрибут lang для елемента html.'],
 viewport:['Добавьте meta viewport для адаптивного отображения.','Add a viewport meta tag for responsive display.','Додайте метатег viewport для адаптивного відображення.']
};
function localCheck(c,report){
 const column=locale==='en'?1:locale==='uk'?2:0;
 if(!column||!Object.hasOwn(advice,c.id))return c;
 const copy={...c},phrases=advice[c.id],uk=column===2;
 if(c.recommendation===phrases[0])copy.recommendation=phrases[column];
 const text=String(c.evidence);
 if(c.id==='h1'&&/^Количество H1: [0-9]+$/.test(text))copy.evidence=text.replace('Количество H1:',uk?'Кількість H1:':'H1 count:');
 if(c.id==='image_alt'&&/^Изображений: [0-9]+, без атрибута alt: [0-9]+$/.test(text)){
  copy.evidence=text.replace('Изображений:',uk?'Зображень:':'Images:').replace('без атрибута alt:',uk?'без атрибута alt:':'missing alt:');
 }
 if(c.id==='html_lang'&&text.startsWith('Язык HTML: ')){
  copy.evidence=text==='Язык HTML: не указан'?(uk?'Мову HTML не вказано':'HTML language not specified'):text.replace('Язык HTML:',uk?'Мова HTML:':'HTML language:');
 }
 const prefix={title:'Title',meta_description:'Description',canonical:'Canonical',viewport:'Viewport'}[c.id];
 const value=c.id==='meta_description'?report.description:report[c.id];
 if(prefix&&text===prefix+': отсутствует'&&value!=='отсутствует')copy.evidence=prefix+(uk?': немає':': missing');
 return copy;
}

const instructions={
 http_status:['Repeat the HTTP request and verify an intended successful status.','Повторите HTTP-запрос и проверьте статус ответа.','Повторіть HTTP-запит і перевірте статус відповіді.'],
 title:['Re-fetch the page and verify its title element.','Повторно загрузите страницу и проверьте title.','Повторно завантажте сторінку та перевірте title.'],
 h1:['Re-fetch the page and inspect H1 structure.','Повторно загрузите страницу и проверьте структуру H1.','Повторно завантажте сторінку та перевірте структуру H1.'],
 meta_description:['Re-fetch HTML and inspect meta description.','Заново загрузите HTML и проверьте метаописание.','Знову завантажте HTML і перевірте метаопис.'],
 image_alt:['Re-fetch HTML and review image alt attributes.','Проверьте атрибуты alt в обновлённом HTML.','Перевірте атрибути alt в оновленому HTML.'],
 canonical:['Re-fetch HTML and verify exactly one intended canonical URL.','Проверьте, что в обновлённом HTML один правильный канонический URL.','Перевірте, що в оновленому HTML одна правильна канонічна URL-адреса.'],
 html_lang:['Re-fetch HTML and inspect the html lang attribute.','Проверьте атрибут lang в обновлённом HTML.','Перевірте атрибут lang в оновленому HTML.'],
 viewport:['Re-fetch HTML and inspect the viewport meta element.','Проверьте метатег viewport в обновлённом HTML.','Перевірте метатег viewport в оновленому HTML.']
};
function localStep(step){
 const id=step.finding_id;
 const check=localCheck({id,evidence:step.evidence,recommendation:step.action},{});
 const row=instructions[id];
 const verification=row&&step.verification===row[0]?row[locale==='ru'?1:locale==='uk'?2:0]:step.verification;
 return {...step,verification,action:check.recommendation,evidence:check.evidence};
}
const meanings={
 http_status:[['Доступность страницы','Доступність сторінки','Page availability'],['При ошибке сервера посетитель и поисковый робот могут не получить содержимое страницы.','Через помилку сервера відвідувач і пошуковий робот можуть не отримати вміст сторінки.','A failed response can prevent people and crawlers from accessing the page.']],
 title:[['Заголовок вкладки','Заголовок вкладки','Page title'],['Заголовок помогает отличить страницу в поиске и среди открытых вкладок.','Заголовок допомагає розрізняти сторінки в пошуку й серед вкладок.','The title helps people identify this page in search and in browser tabs.']],
 meta_description:[['Описание страницы','Опис сторінки','Page description'],['Поисковик может показать это описание под ссылкой в результатах поиска.','Пошуковик може показати цей опис під посиланням у результатах пошуку.','Search engines may display this description below your link.']],
 h1:[['Главный заголовок','Головний заголовок','Main heading'],['По главному заголовку читатель понимает, о чём страница.','Головний заголовок допомагає читачеві зрозуміти тему сторінки.','The main heading tells readers what the page is about.']],
 canonical:[['Основной адрес','Основна адреса','Canonical URL'],['Если контент доступен по разным адресам, этот тег подсказывает поисковику предпочтительный адрес.','Якщо вміст доступний за різними адресами, цей тег підказує пошуковику основну адресу.','When several URLs have the same content, this tag suggests a preferred address to search engines.']],
 image_alt:[['Описания изображений','Описи зображень','Image descriptions'],['Текст alt передаёт смысл изображения тем, кто его не видит. Для декора оставьте alt пустым.','Текст alt передає зміст зображення тим, хто його не бачить. Для декору залиште alt порожнім.','Alt text explains images to people who cannot see them. Use empty alt text for decorative images.']],
 html_lang:[['Язык страницы','Мова сторінки','Page language'],['Язык страницы помогает программам чтения с экрана выбрать произношение.','Мова сторінки допомагає екранним читачам обрати вимову.','The page language helps screen readers choose the right pronunciation.']],
 viewport:[['Отображение на телефоне','Вигляд на телефоні','Mobile layout'],['Без настройки ширины экрана текст на телефоне может выглядеть слишком мелким.','Без налаштування ширини екрана текст на телефоні може бути надто дрібним.','Without a viewport setting, text can appear too small on phones.']]
};
function describe(id){
 const i=locale==='ru'?0:locale==='uk'?1:2;
 return Object.hasOwn(meanings,id)?{name:meanings[id][0][i],impact:meanings[id][1][i]}:{name:id,impact:''};
}
window.AIVisioryCheckText=Object.freeze({localCheck,localStep,describe});
})();
