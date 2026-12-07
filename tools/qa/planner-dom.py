#!/usr/bin/env python3
"""Offline DOM/layout checks against sanitized HTML from planner-http.py.
No browser navigation, networking or server form submission is performed.
Requires playwright, beautifulsoup4, and a Chromium executable.
"""
import argparse, json, time
from pathlib import Path
from bs4 import BeautifulSoup
from playwright.sync_api import sync_playwright


def main():
    args=argparse.ArgumentParser()
    args.add_argument('--fixtures',required=True)
    args.add_argument('--out',default='docs/qa-2026')
    args.add_argument('--chromium',default='/usr/bin/chromium')
    opts=args.parse_args();root=Path(__file__).resolve().parents[2];out=Path(opts.out);out.mkdir(parents=True,exist_ok=True)
    shots=out/'screenshots';shots.mkdir(exist_ok=True)
    css='\n'.join((root/'public/assets'/name).read_text() for name in ['tailwind.css','app.css'])
    js=(root/'public/assets/app.js').read_text()
    results=[];errors=[];start=time.time()
    def check(name,value):
        results.append({'name':name,'passed':bool(value)})
        if not value:raise AssertionError(name)
    with sync_playwright() as p:
        browser=p.chromium.launch(executable_path=opts.chromium,headless=True,args=['--no-sandbox'])
        def load(name,width=1440,height=1000):
            doc=BeautifulSoup((Path(opts.fixtures)/(name+'.html')).read_text(),'html.parser')
            for el in doc.select('link,script'):el.decompose()
            for el in doc.select('a[href]'):
                if not el['href'].startswith('#'):el['href']='#'
            for form in doc.select('form'):form['action']='#'
            page=browser.new_page(viewport={'width':width,'height':height},device_scale_factor=1)
            page.route('**/*',lambda route:route.abort())
            page.on('pageerror',lambda error:errors.append(str(error)))
            page.set_content(str(doc))
            page.add_style_tag(content=css)
            page.add_script_tag(content=js)
            return page
        try:
            page=load('planner-results')
            check('Five explicit workflow steps',page.locator('.planner-flow a').count()==5)
            check('Desktop no horizontal page overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'))
            page.screenshot(path=str(shots/'planner-desktop.png'),full_page=True)
            page.locator('[data-open-catalog]').click()
            check('Catalog anchor expands details',page.locator('#curriculum-catalog').evaluate('(el)=>el.open'))
            page.locator('[data-catalog-search]').fill('CSF702')
            check('Code search locates 15-credit internship',page.locator('[data-catalog-row]:visible').count()==1 and 'Magang' in page.locator('[data-catalog-row]:visible').inner_text())
            page.locator('[data-catalog-search]').fill('tidak-ada-kuliah-ini')
            check('No-result message is visible',page.locator('[data-catalog-empty]').is_visible())
            page.locator('[data-catalog-reset]').click()
            check('Reset restores all 69 entries',page.locator('[data-catalog-row]:visible').count()==69)
            page.locator('[data-catalog-semester]').select_option('7');page.locator('[data-catalog-kind]').select_option('wajib')
            check('Combined filters show four semester-seven mandatory courses',page.locator('[data-catalog-row]:visible').count()==4)
            page.locator('.elective-picker').evaluate('(el)=>el.open=true')
            electives=page.locator('[data-elective-sks]')
            selected=page.locator('[data-elective-sks]:checked').count()
            box=page.locator('[data-elective-sks]:not(:checked):not(:disabled)').first
            box.check()
            check('Elective selection updates total',f'{selected+1} dipilih' in page.locator('[data-elective-count]').inner_text())
            page.evaluate("document.querySelectorAll('.semester-panel').forEach(el=>el.open=false);window.dispatchEvent(new Event('beforeprint'))")
            check('Print preparation expands all semester cards',page.locator('.semester-panel:not([open])').count()==0)
            page.evaluate("window.dispatchEvent(new Event('afterprint'))")
            check('Print restores collapsed state',page.locator('.semester-panel[open]').count()==0)
            page.close()
            for width in [360,390,768]:
                mobile=load('planner-results',width,844)
                check(f'Planner layout has no page overflow at {width}px',mobile.evaluate('document.documentElement.scrollWidth<=innerWidth'))
                check(f'All five workflow links fit viewport at {width}px',mobile.locator('.planner-flow a').evaluate_all('(items)=>items.every(el=>{const r=el.getBoundingClientRect();return r.left>=0 && r.right<=innerWidth;})'))
                if width==390:
                    mobile.locator('[data-nav-toggle]').click()
                    check('Mobile navigation opens with accessible state',mobile.locator('[data-nav-toggle]').get_attribute('aria-expanded')=='true')
                    mobile.locator('[data-nav-toggle]').click()
                    mobile.screenshot(path=str(shots/'planner-mobile.png'),full_page=True)
                mobile.close()
            krs=load('krs-draft')
            check('KRS initially displays 18 selected credits','18 /' in krs.locator('#sks-counter').inner_text())
            krs.locator('[data-clear-krs]').click()
            check('Clear KRS empties selection and disables submit',krs.locator('input[data-sks]:checked').count()==0 and krs.locator('button[value=submit]').is_disabled())
            krs.locator('[data-use-recommended]').click()
            check('Recommended-class action selects six classes',krs.locator('input[data-sks]:checked').count()==6)
            check('Valid recommendations enable submit',not krs.locator('button[value=submit]').is_disabled())
            krs.screenshot(path=str(shots/'krs-desktop.png'),full_page=True)
            # Deliberately mutate DOM-only fixtures to exercise client feedback, not database rules.
            krs.evaluate("""const boxes=[...document.querySelectorAll('input[data-sks]:checked')];boxes[1].dataset.day=boxes[0].dataset.day;boxes[1].dataset.start=boxes[0].dataset.start;boxes[1].dataset.end=boxes[0].dataset.end;boxes[1].dispatchEvent(new Event('change',{bubbles:true}));""")
            check('Client conflict warning disables submission','Bentrok:' in krs.locator('[data-krs-feedback]').inner_text() and krs.locator('button[value=submit]').is_disabled())
            krs.close()
            mobile=load('krs-draft',390,844)
            check('KRS mobile table scroll does not overflow page',mobile.evaluate('document.documentElement.scrollWidth<=innerWidth'))
            mobile.screenshot(path=str(shots/'krs-mobile.png'),full_page=True);mobile.close()
            for name in ['planner-empty','planner-approved','planner-review','curriculum-admin','schedule-final']:
                page=load(name)
                check(name+' desktop no overflow',page.evaluate('document.documentElement.scrollWidth<=innerWidth'))
                page.screenshot(path=str(shots/(name+'.png')),full_page=True);page.close()
            check('No uncaught JavaScript exceptions',not errors)
        finally:
            browser.close()
            report={'mode':'Chromium offline DOM/layout only using sanitized HTTP-rendered HTML and local assets. All browser networking blocked. Not full browser end-to-end.','checks':len(results),'failures':sum(not r['passed'] for r in results),'javascript_errors':errors,'duration_seconds':round(time.time()-start,3),'results':results}
            (out/'dom-layout.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
            print(json.dumps({k:v for k,v in report.items() if k!='results'},indent=2))

if __name__=='__main__':main()
