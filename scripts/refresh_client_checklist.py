"""Refresh the owner's two checklist files from the current client queue.

Run from the checkout root with an output base path, without its extension.
Personal checkmarks stay in browser storage, keyed by the criterion ID.
"""
import csv,html,json,pathlib,sys
from datetime import date
P=pathlib.Path
with open('docs/CLIENT_QUEUE_RU.csv',encoding='utf-8-sig') as data:
 rows=list(csv.reader(data,delimiter=';'))[1:]
if len(rows)!=len({r[4] for r in rows}): raise ValueError('Duplicate release criterion')
# One pass per shared scenario. Keep the original IDs for saved checkmarks.
batches=[
 ('local', 'Кабинет и история', {'03'}, None),
 ('browser', 'Интерфейс сервисов', {'15','16','17','18'}, 'browser_all_locales'),
 ('access', 'Доступность сервисов и экспорт', {'15','16','17','18'}, 'accessibility_and_pdfua'),
 ('manual', 'Диктор, устройства и PDF', {'19'}, None),
 ('external', 'Внешние данные и Google', {'21'}, None),
 ('launch', 'Сервер, платежи и пилот', {'22','24','23'}, None),
]
meta={'ui:pages': ('Маршруты кабинета',
              'На временной MySQL проверены 29 маршрутов в Chromium, Firefox и WebKit на RU, UK и EN с включённым и выключенным импортом больших таблиц. '
              'Прошли все 522 сочетания, отмена смены домена и блокировка проекта после отзыва прав. '
              'Для 35 сервисов проверены 420 личных ссылок, 840 отказов при неверном проекте или пользователе и 420 запросов без входа. '
              'В 35 сервисах повтор запроса, новый запуск и доступ к личному результату проверены через API на трёх языках. 105 сценариев на синтетических данных. '
              'В 35 сервисах проверены 1 260 открытий сохранённых отчётов с данными и без них на трёх языках. По 630 на ширинах 360 и 1366 px. На 360 px дополнительно проверены 315 переключений языка с клавиатуры в Chromium, Firefox и WebKit. Один тайм-аут WebKit не повторился при повторной проверке. '
              'Safari на iPhone 14 прошёл 27 маршрутов на русском и украинском в двух ориентациях. В Chromium проверены 27 HTML-страниц на шести ширинах в трёх языках и два ответа JSON. Сверены ссылки на 13 разделов меню V8.13 при ширине 375 px. '
              '117 переходов в трёх браузерах на RU, UK и EN. «История изменений» в макете соответствует истории анализов в меню. '
              'Проверка переходов не охватывает все состояния экранов. Общий критерий включает и другие '
              'разделы. Блог и админка исключены из этой работы.'),
 'ui:states': ('Сеть и сохранность черновиков',
               'В таблице адресов проверены сброс пустого поиска с сохранением сортировки, повтор после повреждения ответа и отсутствие дублей после загрузки. '
               'Для 35 сервисов проверен доступ к 420 ссылкам на HTML, JSON, CSV и PDF на трёх языках. После отзыва доступа все запросы отклонены. '
               'В деталях позиций, падения трафика и выручки проверены закрытие отчёта и сохранность введённого текста при отказе сервера. '
               'В отчёте по ссылкам выбор для TXT сохраняется после 503. При 401 или 403 подтверждение снимается и форма закрывается. '
               'После перепроверки выбранного адреса кабинет предупреждает об изменении и восстанавливает доступные адреса для подтверждения. В сравнении 204 URL после 503 и повтора поиска сохраняются выбор и фокус. При первом ответе 401 или 403 после потери доступа обе таблицы, формы и открытый отчёт убираются с экрана. Фокус переходит на сообщение об отказе. Проверено на RU, UK и EN в трёх браузерах. '
               'При повреждённом ответе история сохраняет оба списка. В 9 сочетаниях языка и браузера проверены возврат из отчёта к поиску по номеру и сохранение сортировки SEO. '
               'Редактор ключевых слов сохраняет текст при устаревшем ответе. После повтора загрузки показаны все 40 разных фраз без потери фокуса поиска. '
               'Без сети сообщение сохраняет название открытого проекта. Проверено 27 сочетаний ширины, языка и браузера. В общем списке страниц при повреждённом ответе повтор возвращает все 23 URL. При зависании сохранения через 15 секунд кнопка снова доступна, черновик остаётся, автоматической отправки нет. Тайм-аут проверен на RU во всех трёх браузерах. '
               'После обрыва и повреждения ответа повтор возвращает все 22 проекта без потери фокуса. При дубле или пропуске идентификатора кабинет сохраняет прежние четыре страницы и после повтора показывает все восемь. Проверено в трёх браузерах на RU, UK и EN. '
               'В сравнении страниц отложенное чтение CSV и JSON не затирает свежие изменения. Проверено 99 сценариев на трёх языках. После потери ответа повтор не дублирует отчёт. Смена домена при свёрнутом черновике требует подтверждения. '
               'Повторный вход в той же вкладке возвращает владельцу отчёт и фильтры. Другой аккаунт или потеря доступа прерывают возврат. Проверены четыре вида отчётов и значения фильтров пяти списков. 63 сценария в трёх браузерах. Неполный сетевой отчёт показывает предупреждение на трёх языках. Копирование пустого плана исключено в 18 тестах пустых и заполненных отчётов. '
               'При истечении сессии массовое добавление адресов сохраняет текст и предлагает вход в новой вкладке. Поздний HTTP 401 не уводит фокус из поля. '
               'Потеря ответа после записи в MySQL проверена на трёх языках в трёх браузерах. Повторное сохранение добавило 0 дублей. '
               'После правки URL старый предпросмотр скрывается. При задержке сохранения следующий черновик остаётся в форме. Проверено восстановление кнопок после имитации зависания без повторной отправки. '
               'В импорте ключевых слов выбор по фильтру сохраняет отметки вне поиска. Запоздалый ответ после смены URL не переносит фразы на другую страницу. '
               'При смене проекта введённый URL сохраняется после отмены перехода даже в свёрнутой форме. '
               'После сбоя «Показать ещё» повтор загружает следующую порцию без повторной записи адреса. Проверены 10, 20 и 23 строки без дублей и сохранение фильтра. '
               'В 35 сервисах на трёх языках проверены 420 ссылок на отчёты, 840 отказов по пользователю или проекту и 420 отказов после отзыва прав. Ещё 420 запросов без сессии не раскрыли данные. Поиск по URL доступен оставшемуся участнику. '
               'Исправлена потеря обновления при возврате в список во время загрузки. Chromium прошёл 105 сценариев на трёх языках. На iPhone '
               'переключиться в другое приложение и вернуться. Убедиться, что не потерялись '
               'проект, URL и черновик, повтор не создаёт второй отчёт.'),
 'ui:accessibility': ('Доступность кабинета',
               'При переходе через Tab диктор Orca прочитал сравнение индексации и упоминаний в ИИ с первой попытки на трёх языках. Без Tab проверены 12 из 12 первых и повторных запусков. В 72 сравнениях проверены фокус и очистка описания после смены фильтра. '
               'При ширине 320 пикселей проверены перенос названий сервисов и типов данных, 756 вариантов в трёх браузерах. '
               '2 января 2027 · На ширине 320 и 375 пикселей проверен контраст подсказок в полях, минимум 6,19 к 1 на белом фоне. '
               '35 сервисов, три языка и три движка. В 630 случаях проверены видимость поля и сообщения об ошибке JSON, контур фокуса и очистка ошибки после редактирования. '
               'После сбоя загрузки отчётов повтор доступен по Enter. При переходе в поиск запоздалая ошибка не забирает фокус. Число результатов проверено в дереве доступности для 9 сочетаний языка и браузера. '
               'Ошибочная фраза выделяется, номер строки и причина связаны с полем ввода. Проверены строки 4 и 51 на трёх языках в Chromium, WebKit и Firefox. '
               'В форме добавления URL проверены клавиатура и связь сообщения с полем на RU, UK и EN в трёх браузерах. После правки адреса ошибка исчезает. Поздний отказ не помечает новый адрес. '
                      'В 35 сервисах проверено перемещение по списку с клавиатуры. В шести формах после смены типа данных фокус сохраняется. '
                      'Сортировка и «Показать ещё» больше не забирают фокус из поиска. Проверено в Chromium, Firefox и WebKit на трёх языках. '
                      'iPhone 14, RU и UK. На 32 полях в обеих ориентациях масштаб остался равным 1. '
                      'На одном защищённом поле клавиши скрыты на записи. Подтвердить динамические формы, '
                      'раскладки и закрытие касанием фона. Проверены поворот, поиск, вставка, жест увеличения и возврат в Safari. '
                      'VoiceOver на iPhone 16 проверен на входе. Осталось проверить диктор '
                      'на формах, фильтрах, окнах и графиках. Подтвердить видимость фокуса, '
                      'контраст и чтение ошибок.'),
 'history:presentation': ('История и версии расчёта',
                          'В трёх браузерах на русском, украинском и английском сверены старые ссылки после нового расчёта. '
                          'Проверено по 72 сравнения, PDF и пустых фильтра в каждом браузере. '
                          'В Orca сверены 72 показателя в интерфейсе и причины с единицами в шести PDF. Сертификация PDF/UA отдельно.'),
 'ui:manual': ('Safari, Firefox и диктор',
               'Повтор 2 января 2027 не получил Session ID. Бесплатное время Automate исчерпано. '
               'На физическом iPhone 15 с iOS 26.6 в BrowserStack проверены вход, меню и прокрутка отчёта. Исправлен и повторно проверен язык формы входа во всех трёх локалях. В поиске проекта устранено смещение поля на 202 px при фильтрации. Остались VoiceOver в кабинете, '
               'Firefox с клавиатурой и диктором. Записать версии, ориентацию и результат.'),
 'pdf:visual': ('Визуальная приёмка PDF',
                'Устранены 65 разрывов между заголовками и текстом. Сверены 161 PDF и 406 страниц при 72 и 144 dpi. '
                'В шести PDF на RU, UK и EN визуально и через Orca сверены важность в плане рекомендаций и приоритет в отчёте о конверсиях. Для '
                'формальной приёмки подтвердить финальные шаблоны в полном размере, отметить '
                'страницы с дефектами и повторить проверку исправленных шаблонов.'),
 'pdf:ua': ('Доступность PDF/UA',
            '2 января 2027 · veraPDF 1.30.4 принял 161 из 161 тестовых образцов с идентификатором. '
            'В 161 файле клиентского генератора отсутствует идентификатор. Провести ручную '
            'проверку диктором, затем повторно проверить выпуск до заявления соответствия PDF/UA.'),
 'imports:real-examples': ('Исходные CSV и JSON',
                           '2 января 2027 · Сверены 10 375 строк в восьми исходных файлах Google и '
                           'отдельно JSON Lighthouse. Проверены заголовки, UTF-8, единицы, пустая '
                           'выборка и привязка к домену.'),
 'factor:M11:source_contract': ('M11 · Цена в Merchant Center',
                                'В режиме «Только выбранные источники» можно загрузить цену отдельно от склада и воронки. '
                                'В форме объединения файлов проверены коды источников и сохранность черновика при отказе. '
                                'Одиночный импорт отклоняет неверную контрольную сумму и сохраняет новые правки при задержке чтения. Цена 6 306,18 грн совпала на экране и в Merchant Center. Ссылка '
                                'ведёт на поиск без Product/Offer. Нужны свежая выгрузка и '
                                'однозначное предложение с тем же SKU, вариантом, ценой и валютой. '
                                'Подойдёт другой разрешённый магазин.'),
 'factor:M18:source_contract': ('M18 · Складские остатки',
                                'Для отдельной проверки доступны M18.json и M18.manifest.json без Merchant Center и событий покупок. '
                                'Кабинет проверяет коды складов и артикулы до замены данных. Нужен датированный срез учётной системы для конкретного склада и '
                                'SKU. Сопоставить статус со страницей. Пометка «В наличии» в фиде '
                                'не подтверждает склад.'),
 'factor:M22:source_contract': ('M22 · Воронка покупки',
                                'Можно проверить M22.json и M22.manifest.json отдельно от цены и склада. '
                                'На локальных примерах проверены коды событий, посещений, когорт и заказов. Нужны обезличенные события одной группы с периодом и независимыми '
                                'итогами. Сверить просмотры, корзины, оформления и покупки, '
                                'исключить дубли заказов и нарушения последовательности.'),
 'integration:google': ('Подключения Google',
                        'Чтение в браузере ранее подтверждено. На HTTPS проверить внешний аккаунт '
                        'вне тестовой группы, выбор ресурса, сохранение привязки, квоты, отзыв и '
                        'повторный вход отдельно для GA4 и Search Console.'),
 'production:infrastructure': ('Сервер и оповещения',
                               'Отложено до переноса. Проверить DNS, HTTPS, почту, секреты, '
                               'задания, лимиты и журналы. Получить тестовое оповещение о сбое.'),
 'backup:offsite': ('Резервная копия вне сервера',
                    'Локальные проверки не подтверждают внешнее хранилище. Восстановить оттуда '
                    'копию с ключами в чистую среду, сверить записи, доступы и длительность.'),
 'pilot:real': ('Клиентский пилот',
                'Только после отдельного допуска. Пройти регистрацию, анализ, повтор и отчёт с '
                'реальными клиентами. Зафиксировать отказы, затраты, обращения и решение о '
                'запуске.'),
 'operators:refund-policy': ('Правила возврата',
                             'Владелец определяет основания, роли, сроки и порядок сверки. '
                             'Зафиксировать, кто может оформить возврат и как избежать повторного '
                             'списания.'),
 'payments:commercial': ('Тарифы и лимиты',
                         'Согласовать себестоимость, цены, лимиты по сервисам и условия списаний '
                         'до начала продаж.'),
 'payments:sandbox': ('Платежи в PayPal Sandbox',
                      'Виртуальные тесты не заменяют песочницу провайдера. В Sandbox сверить '
                      'оплату, отмену, повтор уведомления, возврат и баланс. Рабочие платежи не '
                      'включать.')}
services={'page_seo': 'SEO-анализ страницы',
 'technical_seo': 'Технический SEO',
 'metadata': 'Мета-теги и сниппеты',
 'content': 'Анализ контента',
 'images': 'Изображения',
 'internal_links': 'Внутренние ссылки',
 'broken_links': 'Битые ссылки и редиректы',
 'robots_sitemap': 'Robots и Sitemap',
 'indexability': 'Индексируемость',
 'schema': 'Schema.org',
 'mobile': 'Мобильная оптимизация',
 'pagespeed': 'PageSpeed / CWV',
 'keyword_recommendations': 'Рекомендации по ключевым словам',
 'search_intent': 'Поисковое намерение',
 'competitor_analysis': 'Анализ конкурентов',
 'content_gaps': 'Контентные пробелы',
 'backlinks': 'Backlinks',
 'gsc': 'Google Search Console',
 'gsc_queries': 'Текущие запросы Google',
 'ga4': 'Google Analytics 4',
 'rank_tracking': 'Проверка позиций',
 'growth_opportunities': 'Новые возможности роста',
 'ranking_opportunities': 'Возможности позиций',
 'ctr_opportunities': 'Возможности CTR',
 'conversion_opportunities': 'Трафик без результата',
 'geo_readiness': 'AI Visibility / GEO',
 'ai_page_analysis': 'AI-анализ страницы',
 'ai_mentions': 'Мониторинг AI-упоминаний',
 'decline_detection': 'Обнаружение падений',
 'monitoring': 'Мониторинг и уведомления',
 'action_plan': 'План рекомендаций',
 'fix_verification': 'Проверка исправлений',
 'post_fix_impact': 'Результаты оптимизации',
 'history': 'История анализов',
 'reports': 'Отчёты и PDF'}
out=[];h=html.escape
if len(sys.argv)!=2: raise SystemExit('Expected an output base path')
blocks=[]
today=date.today().strftime('%d.%m.%Y')
initial={k:v[0] for k,v in meta.items()}
for service, title in services.items():
    for gate in ('browser_all_locales','accessibility_and_pdfua'):
        initial[f'service:{service}:{gate}']=title
if len(initial)!=88:
    raise ValueError('Initial checklist inventory changed')
remaining={x[4] for x in rows}
# Personal marks never change the reviewed evidence. A stale queue must not
# turn a missing gate into an accepted one.
import acceptance_kpi
audit = acceptance_kpi.report(acceptance_kpi.ROOT)
inventory = acceptance_kpi.expected_objects(acceptance_kpi.ROOT)
pending = {f"{obj.replace('/', ':')}:{gate}"
           for obj, gates in audit['missing'].items() if obj.startswith('service/')
           for gate in gates}
if pending != {k for k in remaining if k.startswith('service:')} or audit['errors']:
    raise ValueError('Сверьте очередь кабинета с протоколами приёмки перед публикацией')
totals = audit['service']
score = (f"Критерии приёмки сервисов · {totals['verified_gates']} из {totals['total_gates']}. "
         f"Полностью принятые сервисы · {totals['accepted']} из {totals['total']}. "
         "Личные отметки на эти показатели не влияют.")


def service_progress(key):
    obj = 'service/' + key.split(':')[1]
    total = len(inventory[obj])
    count = len(audit['missing'].get(obj, []))
    return f'Принято критериев · {total-count} из {total}.'


closed=[k for k in initial if k not in remaining]
history=[]
for k in closed:
    if k in meta:
        title,detail=meta[k]
        history.append(title+(' · '+detail if k in {'imports:real-examples','history:presentation'} else ''))
    else:
        history.append(initial[k]+' · '+('интерфейс' if k.endswith('browser_all_locales') else 'доступность и PDF'))
service_count=sum(x.startswith('service:') for x in remaining)
if not remaining.issubset(initial):
    raise ValueError('New release criteria require checklist review')
summary=f'Обновлено {today}. Открыто {len(rows)} из {len(initial)}. Проверки сервисов — {service_count}, общие критерии — {len(rows)-service_count}.'

# Локальные браузерные доказательства не закрывают ручные критерии.
sys.path.insert(0, str(P(__file__).resolve().parents[1]/'tests'))
import catalog_repeat_evidence
import catalog_saved_evidence


def evidence_line(module, text):
    try:
        module.validate(json.loads(module.PROOF.read_text(encoding='utf-8')))
    except catalog_repeat_evidence.ChangedSources:
        return 'Повтор анализа · изменились файлы проекта. Нужно повторить проверку в трёх браузерах.'
    except (OSError, ValueError, TypeError, KeyError):
        return 'Нужна повторная сверка · ' + text.split(' — ')[0]
    return 'Подтверждено · ' + text


browser_lines = [
    evidence_line(catalog_repeat_evidence, 'Повтор анализа — 630 сценариев. В каждом проверены новый номер, сохранность первого отчёта и отсутствие списания.'),
    evidence_line(catalog_saved_evidence, 'Сохранённые отчёты — 1 260 открытий с данными и без них, 315 переключений языка.'),
]
browser_caption = score+' 35 сервисов на тестовых данных. Chromium, Firefox и WebKit на русском, украинском и английском. Отдельно от ручной приёмки и Safari на iPhone.'
browser_title = 'Автоматические проверки сервисов'
browser_html = '<h2>'+browser_title+'</h2><p>'+browser_caption+'</p><ul>'+''.join('<li>'+h(line)+'</li>' for line in browser_lines)+'</ul>'

sections=[]
for g,name,codes,criterion in batches:
 group=[x for x in rows if x[0] in codes and (not criterion or x[4].endswith(':'+criterion))]
 if not group:continue
 sections.append((g,name,len(group)))
 items=[]
 seen=set()
 for x in group:
  k=x[4];service=k.startswith('service:')
  if service:
   title=x[5]
   note=service_progress(k)+' '+x[8]
   label='Интерфейс' if k.endswith('browser_all_locales') else 'Доступность и PDF'
   if title not in seen:seen.add(title);items.append('<h3>'+h(title)+'</h3><p>'+h(note)+'</p>')
   line=label+' · '+('RU, UK, EN, мобильный и настольный режимы' if label=='Интерфейс' else 'фокус, диктор, контраст и экспорт')
  else:
   title,note=meta[k]
   line=title
  items.append(f'<label><input type="checkbox" data-id="{h(k)}"><span>{h(line)}</span></label>')
  if not service:items.append('<p>'+h(note)+'</p>')
  out.append((name,title,line,note,k))
 desc='Запишите версию браузера, язык, устройство и результат отдельно для каждого сервиса.' if criterion else ''
 out_html=f'<details id="{g}" {"open" if g=="local" else ""}><summary>{name}<b>0 / {len(group)}</b></summary><article><p>{desc}</p>'+''.join(items)+'</article></details>'

 blocks.append(out_html)
if sorted(item[-1] for item in out)!=sorted(remaining): raise ValueError('Unmapped checklist section')
guide='Сначала проверяем кабинет. Общие исправления проверяем сразу во всех затронутых сервисах. Устройства и внешние данные учитываем отдельно. Сервер, платежи и пилот идут последними.'
jump='<nav aria-label="Порядок проверки"><ol>'+''.join(f'<li><a href="#{g}">{h(name)} ({n})</a></li>' for g,name,n in sections)+'</ol></nav>'
path=P(sys.argv[1])
with path.with_suffix('.md').open('w') as f:
 print('# AIVisiory · Приёмка кабинета\n\n'+summary+'\n\n'+guide+'\n',file=f)
 for i,(_,name,n) in enumerate(sections,1):print(f'{i}. {name} ({n})', file=f)
 print('\n## Закрыто по реестру\n',file=f)
 for item in history: print('- [x] '+item,file=f)
 print('\n## '+browser_title+'\n\n'+browser_caption+'\n',file=f)
 for line in browser_lines: print('- '+line,file=f)
 print('',file=f)
 last=prev=None
 for g,title,line,note,k in out:
  if last!=g:print('## '+g+'\n',file=f)
  if k.startswith('service:'):
   if prev!=title:print('### '+title+'\n\n'+note+'\n',file=f)
   print('- [ ] '+line,file=f)
  else:print('- [ ] **'+title+'** — '+note+'\n',file=f)
  last,prev=g,title
path.with_suffix('.html').write_text('''<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory · Что осталось</title>
<style>*{box-sizing:border-box}body{margin:0 auto;max-width:930px;font:16px/1.48 system-ui;color:#202440;background:#f3f5fb;padding:clamp(12px,3vw,30px);overflow-wrap:anywhere}header,details{background:white;border:1px solid #dde2f1;border-radius:14px;margin-bottom:12px}header,article{padding:18px}small{color:#5441cb;font-weight:700}h1{font-size:clamp(23px,4vw,32px);margin:10px 0}h3{font-size:17px;border-top:1px solid #e3e6f2;padding-top:15px}p{color:#485473;margin:6px 0 15px;font-size:15px}summary{cursor:pointer;padding:16px;font-weight:700;display:flex;align-items:center;justify-content:space-between;gap:10px}summary:before{content:"+";color:#5240d0}details[open] summary:before{content:"−"}b{margin-left:auto;white-space:nowrap;font-size:14px;color:#5544bf}label{display:flex;align-items:flex-start;gap:12px;padding:11px 8px;background:#f5f6fc;border-radius:8px;margin:5px 0;cursor:pointer;font-weight:550}input{margin:3px 0 0;width:19px;height:19px;flex:none;accent-color:#087455}input:checked+span{color:#067155;text-decoration:line-through}button{font:inherit;cursor:pointer;background:#5947cb;color:#fff;border:0;padding:9px 13px;border-radius:8px}progress{width:100%;accent-color:#087455}article{padding-top:0}p:empty{display:none}nav{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap}strong{color:#087455}</style>
<header><small>AIVisiory.com · Приёмка кабинета</small><h1>Что осталось до запуска</h1><p>'''+h(summary)+'''</p><p>'''+h(guide)+'''</p>'''+jump+'''<strong>Закрыто по реестру · '''+str(len(history))+'''</strong>'''+''.join('<p>✓ '+h(entry)+'</p>' for entry in history)+browser_html+'''<nav><strong id="count" aria-live="polite"></strong><button id="expand">Раскрыть все</button></nav><progress max="'''+str(max(1,len(rows)))+'''"  value="0" aria-label="Личные отметки"></progress><p id="save">Ваши отметки сохраняются только в этом браузере. Официальный реестр они не меняют.</p></header>'''+''.join(blocks)+'''
<script>
const boxes=Array.from(document.querySelectorAll('input')),groups=Array.from(document.querySelectorAll('details')),key='av-todo-88-e8b4677b';
function refresh(){
 const active=boxes.filter(b=>b.checked).map(b=>b.dataset.id);
 document.querySelector('#count').textContent='Ваши отметки в этом браузере · '+active.length+' из '+boxes.length+' открытых пунктов';
 document.querySelector('progress').value=active.length;
 groups.forEach(d=>d.querySelector('b').textContent=d.querySelectorAll('input:checked').length+' / '+d.querySelectorAll('input').length);
 try{const shown=new Set(boxes.map(b=>b.dataset.id));const prior=JSON.parse(localStorage.getItem(key)||'[]');localStorage.setItem(key,JSON.stringify([...prior.filter(id=>!shown.has(id)),...active]))}catch{document.querySelector('#save').textContent='Браузер не разрешил сохранение. Отметки действуют до перезагрузки.'}
}
try{const ids=JSON.parse(localStorage.getItem(key)||'[]');boxes.forEach(b=>b.checked=ids.includes(b.dataset.id))}catch{}
document.addEventListener('change',refresh);
function reveal(){
 const group=groups.find(item=>'#'+item.id===location.hash);
 if(group)group.open=true;
}
window.addEventListener('hashchange',reveal);
document.querySelectorAll('a[href^="#"]').forEach(link=>link.addEventListener('click',()=>{
 document.getElementById(link.hash.slice(1)).open=true;
}));
reveal();
const btn=document.querySelector('button');
function update(){btn.textContent=groups.every(d=>d.open)?'Свернуть все':'Раскрыть все'}
groups.forEach(d=>d.addEventListener('toggle',update));
btn.onclick=()=>{const open=!groups.every(d=>d.open);groups.forEach(d=>d.open=open);update()};refresh()
</script></html>''')
