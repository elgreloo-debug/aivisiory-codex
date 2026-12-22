"""Build a local, read-only catalogue beside the synthetic screenshots."""
import json
from pathlib import Path

LABELS = {
    'demo-home':'Панель управления', 'demo-audit':'Аудит страницы',
    'dashboard':'Ваши проекты', 'projects':'Выбор проекта', 'project':'Аудит проекта',
    'pages':'Список страниц', 'page_report':'Отчёт по странице',
    'monitoring':'Мониторинг', 'reports':'История SEO-проверок', 'history':'Локальные отчёты',
    'transactions':'Операции и платежи', 'site':'Позиции · нет совпадений',
    'google':'GA4, Search Console и Merchant Center', 'welcome':'До выбора проекта',
    'pick-project':'Выбор домена','google-setup':'Google · выбор сайта',
    'ticket':'Переписка с поддержкой','create':'Создание проекта','plan-fixed':'Подтверждённые исправления'
}


def build(out: Path, titles: dict):
    rows=[]
    for key in dict.fromkeys(['demo-home','demo-audit','site-44','project','page_report',*titles]):
        title=LABELS.get(key) or titles[key]
        if key.startswith('demo-'):
            group='Обзор'
        elif key.startswith('site-'):
            group='Отчёты проекта'
        elif key.startswith('import-'):
            group='Импорт'
        elif key.isdigit():
            group='Исследования' if int(key)<44 else 'Примеры инструментов'
        elif key in ('login','register','forgot-password','resend-verification','verify-email','reset-password'):
            group='Вход'
        else:
            group='Кабинет'
        for width in (1536,390):
            if not (out/f'{key}-{width}.jpg').is_file():
                raise FileNotFoundError(key)
        rows.append([key,title,group])
    template=Path(__file__).with_name('showcase.html')
    html=template.read_text().replace('{{count}}',str(len(rows)))
    script='const data='+json.dumps(rows,ensure_ascii=False)+';\n'+template.with_suffix('.js').read_text()
    (out/'index.html').write_text(html)
    (out/'gallery.js').write_text(script)
