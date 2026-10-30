#!/usr/bin/env python3
"""Chromium rendering of representative offline UI fixture; NOT app E2E.
Live localhost is blocked by this environment's browser network policy.
"""
import json
from playwright.sync_api import sync_playwright
html='''<!doctype html><html lang="ru"><meta name="viewport" content="width=device-width,initial-scale=1"><title>AIVisiory offline UI fixture</title><style>body{font:16px system-ui;margin:0}.container{max-width:1000px;margin:auto;padding:16px}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.card{padding:20px;border:1px solid #ddd;border-radius:12px}button{min-height:44px}</style><main class="container"><h1>SEO-анализ проекта</h1><section class="cards"><div class="card">Проблемы: 3</div><div class="card">Исправлено: 5</div><div class="card">Рекомендации: 2</div></section><button id="toggle">Показать детали</button><p id="details" hidden>История проверок</p></main><script>document.querySelector('#toggle').addEventListener('click',()=>document.querySelector('#details').hidden=false)</script></html>'''
checks=[]
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
 for width in (390,768,1280):
  page=browser.new_page(viewport={'width':width,'height':800})
  page.set_content(html)
  overflow=page.evaluate('document.documentElement.scrollWidth > innerWidth')
  page.get_by_role('button',name='Показать детали').click()
  visible=page.get_by_text('История проверок').is_visible()
  assert not overflow and visible,(width,overflow,visible)
  checks.append({'viewport':width,'horizontal_overflow':overflow,'interaction_pass':visible})
  page.close()
 browser.close()
print(json.dumps({'scope':'representative fixture, NOT production app','results':checks},ensure_ascii=False))
