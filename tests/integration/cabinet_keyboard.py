"""Tab through the open cabinet menus. A focusable item can still be behind another control."""


def check_header(page, locale, key):
    profile = page.locator('.av-mast details.account-links')
    language = page.locator('.av-mast details.av-language')
    previous = page.viewport_size
    def tab_to(entries, index, chord):
        page.keyboard.press(chord)
        if not entries.nth(index).evaluate('e=>e===document.activeElement'):
            active = page.evaluate('''() => {const a = document.activeElement;
                return [a.tagName, a.className, a.getAttribute("aria-label")]}''')
            raise AssertionError((locale, key, page.viewport_size, chord, index, active))
        hit_test(profile)

    profile.locator('.av-more-links').wait_for(state='attached')
    page.evaluate('document.fonts.ready')
    page.evaluate('window.scrollTo(0, 0)')

    def hit_test(section):
        result = section.evaluate("""root => {
            const el = document.activeElement;
            const r = el.getBoundingClientRect();
            const under = document.elementFromPoint(r.left+r.width/2, r.top+r.height/2);
            const inside = root.contains(el) && el.contains(under)
                && r.top >= -1 && r.bottom <= innerHeight+1 && r.left >= -1 && r.right <= innerWidth+1;
            const nav = el.closest('.av-pop nav');
            const bounds = nav?.getBoundingClientRect();
            return [inside && (!nav || (r.top >= bounds.top-1 && r.bottom <= bounds.bottom+1)),
                    el.tagName, el.innerText.slice(0, 40), Math.round(r.top), Math.round(r.bottom), under?.tagName];
        }""")
        assert result[0], (locale, key, page.viewport_size, result)

    def open_menu(menu):
        summary = menu.locator(':scope > summary')
        summary.focus()
        page.keyboard.press('Enter')
        assert menu.evaluate('el => el.open'), (locale, key)
        return summary

    def close_menu(menu, summary):
        page.keyboard.press('Escape')
        assert menu.evaluate('el => !el.open') and summary.evaluate('el => el === document.activeElement'), (locale, key)

    try:
        for width, height in [(375, 667), (667, 320), (1366, 768)]:
            page.set_viewport_size(dict(width=width, height=height))
            summary = open_menu(profile)
            more = profile.locator('.av-more-links')
            assert more.get_attribute('aria-expanded') == 'false'
            entries = profile.locator('nav a, nav button, form button[type=submit]')
            count = entries.count()
            assert count >= 10, (key, count)
            for index in range(count):
                tab_to(entries, index, 'Tab')
                if more.evaluate('e=>e===document.activeElement'):
                    page.keyboard.press('Enter')
                    assert more.get_attribute('aria-expanded') == 'true'
            # Tab backwards across the scroll boundary without submitting sign-out.
            for index in reversed(range(count-1)):
                tab_to(entries, index, 'Shift+Tab')
            close_menu(profile, summary)
            summary = open_menu(language)
            assert language.locator('a[aria-current="page"]').get_attribute('lang') == locale
            for code in ['ru', 'uk', 'en']:
                page.keyboard.press('Tab')
                assert language.locator('a:focus').get_attribute('lang') == code
                hit_test(language)
            close_menu(language, summary)
    finally:
        page.set_viewport_size(previous)
