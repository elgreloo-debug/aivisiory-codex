"""Check the entire saved decline table via the same button a customer uses."""
from playwright.sync_api import expect


def read_windows(page, expected_dates):
    grid=page.locator('#service-content [data-grid="detail_"]')
    expect(grid).to_have_attribute('data-ready','1')
    grid.evaluate('g=>{for(let n=g;n;n=n.parentElement)if(n.tagName==="DETAILS")n.open=true}')
    cards=grid.locator('details[data-decline-date]')
    expect(cards).to_have_count(20)
    assert not page.locator('#service-content details.recommendation').count()
    more=grid.locator('button[data-grid-more]')
    total=len(expected_dates)
    for start in range(20,total,20):
        with page.expect_response(lambda r:'detail_fragment=1' in r.url) as pending:
            more.click()
        response=pending.value
        assert response.ok and response.body().count(b'data-decline-date=')==min(20,total-start)
        expect(cards).to_have_count(min(start+20,total))
    expect(more).to_have_count(0)
    stamps=cards.evaluate_all("items=>items.map(i=>i.dataset.declineDate)")
    assert sorted(stamps)==expected_dates
    return cards
