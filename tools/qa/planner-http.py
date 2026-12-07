#!/usr/bin/env python3
"""Real HTTP workflow against an isolated, fresh demo server (never production).
Usage: python tools/qa/planner-http.py --base http://127.0.0.1:8765 --out /tmp/siakad-http
Requires requests and beautifulsoup4. Does not access the database directly.
"""
import argparse, csv, io, json, re, time
from pathlib import Path
from urllib.parse import urlparse
import requests
from bs4 import BeautifulSoup


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--base', default='http://127.0.0.1:8765')
    parser.add_argument('--out', default='/tmp/siakad-http')
    args = parser.parse_args()
    if urlparse(args.base).hostname not in ('127.0.0.1', 'localhost'):
        raise SystemExit('Only an isolated localhost demo is allowed.')
    out = Path(args.out); out.mkdir(parents=True, exist_ok=True)
    results = []; started = time.time()
    def check(name, value):
        results.append({'name': name, 'passed': bool(value)})
        if not value:
            raise AssertionError(name)
    def soup(response): return BeautifulSoup(response.text, 'html.parser')
    def get(session, path): return session.get(args.base + path, timeout=15)
    def token(response):
        field = soup(response).select_one('input[name="_token"]')
        if not field: raise AssertionError('CSRF token missing')
        return field['value']
    def post(session, path, data, origin='/planner'):
        response = get(session, origin)
        return session.post(args.base + path, data={'_token': token(response), **data}, timeout=20)
    def no_errors(response):
        return response.status_code == 200 and not soup(response).select_one('[data-error-summary]')
    def login(role):
        s = requests.Session(); page = get(s, '/login')
        response = s.post(args.base + '/login', data={'_token':token(page), 'email':role+'@siakad.test', 'password':'DemoSiakad2026!'}, timeout=15)
        check('Login '+role+' with real session cookie', response.status_code==200 and '/dashboard' in response.url)
        return s
    def fixture(name, response):
        doc = soup(response)
        for el in doc.select('input[name="_token"], meta[name="csrf-token"]'):
            if el.name == 'input': el['value'] = 'REDACTED_QA'
            else: el['content'] = 'REDACTED_QA'
        (out/(name+'.html')).write_text(str(doc), encoding='utf-8')
    try:
        anonymous = requests.Session()
        check('Anonymous planner redirects to login', '/login' in get(anonymous,'/planner').url)
        check('Missing CSRF returns 419', anonymous.post(args.base+'/login',data={'email':'x@example.test'},timeout=15).status_code==419)
        student = login('mahasiswa')
        for path in ['/dashboard','/planner','/krs','/nilai','/jadwal','/biodata','/skripsi','/pembayaran']:
            check('Student page '+path, get(student,path).status_code==200)
        planner = get(student,'/planner'); fixture('planner-empty',planner)
        doc=soup(planner); religion=doc.select_one('[name="religion_course_id"] option[selected]')['value']
        elective=next(label.select_one('input')['value'] for label in doc.select('.elective-option') if 'CBI501' in label.get_text())
        key=doc.select_one('[name="request_key"]')['value']
        payload={'request_key':key, 'target_lulus':'10','future_limit':'24','religion_course_id':religion,'respect_recommended':'1','elective_ids[]':elective,'preferences_submitted':'1'}
        bad=post(student,'/planner',{**payload,'target_lulus':'0'})
        check('Invalid target shows actionable validation', bool(soup(bad).select_one('[data-error-summary]')))
        planner=post(student,'/planner',payload)
        check('Generate saved 2026 roadmap',no_errors(planner) and 'Roadmap #' in planner.text)
        fixture('planner-results',planner)
        rid=max(int(x) for x in re.findall(r'/roadmap/(\d+)',planner.text))
        retry=post(student,'/planner',payload)
        check('Same request key reuses same roadmap',no_errors(retry) and max(map(int,re.findall(r'/roadmap/(\d+)',retry.text)))==rid)
        bad=post(student,'/planner',{**payload,'target_lulus':'11'})
        check('Same request key refuses changed payload',bool(soup(bad).select_one('[data-error-summary]')))
        submitted=post(student,f'/planner/{rid}/submit',{})
        check('Student submits roadmap to PA',no_errors(submitted) and 'Menunggu review' in submitted.text)
        other=login('nadia')
        check('Another student cannot export roadmap',get(other,f'/roadmap/{rid}/export').status_code==403)
        denied=post(other,f'/roadmap/{rid}/review',{'status':'approved'})
        check('Student cannot act as PA',denied.status_code==403)
        pa=login('dosen');review=get(pa,f'/roadmap/{rid}');fixture('planner-review',review)
        approved=post(pa,f'/roadmap/{rid}/review',{'status':'approved'},origin=f'/roadmap/{rid}')
        check('PA approves submitted roadmap',no_errors(approved))
        planner=get(student,'/planner');fixture('planner-approved',planner)
        check('Approved plan exposes safe KRS handoff', 'Buat draft KRS dari roadmap' in planner.text)
        exported=get(student,f'/roadmap/{rid}/export')
        rows=list(csv.reader(io.StringIO(exported.content.decode('utf-8-sig'))))
        check('Authorized snapshot CSV is downloadable',exported.status_code==200 and 'text/csv' in exported.headers.get('Content-Type','') and len(rows)>10)
        copied=post(student,f'/planner/{rid}/krs-draft',{})
        check('Approved roadmap becomes draft KRS',no_errors(copied) and '/krs' in copied.url)
        fixture('krs-draft',copied)
        again=post(student,f'/planner/{rid}/krs-draft',{})
        check('Repeated handoff is safe',no_errors(again))
        ids=[x['value'] for x in soup(again).select('input[name="kelas_ids[]"][checked]')]
        check('Draft carries six exact recommended classes',len(ids)==6)
        sent=post(student,'/krs',{'kelas_ids[]':ids,'action':'submit'},origin='/krs')
        check('Student submits selected KRS',no_errors(sent))
        kid=max(map(int,re.findall(r'/krs/(\d+)',get(student,'/krs').text)))
        final=post(pa,f'/krs/{kid}/review',{'status':'approved'},origin=f'/krs/{kid}')
        check('PA finalizes KRS',no_errors(final))
        schedule=get(student,'/jadwal')
        check('Final schedule contains approved course',schedule.status_code==200 and 'E-Business' in schedule.text)
        fixture('schedule-final',schedule)
        bad=post(other,'/planner',{'target_lulus':'10','future_limit':'24','preferences_submitted':'1'})
        check('First-year student must choose one religion option',bool(soup(bad).select_one('[data-error-summary]')))
        admin=login('admin')
        adminpage=get(admin,'/kurikulum-2026');fixture('curriculum-admin',adminpage)
        program=soup(adminpage).select_one('select[name="prodi_id"] option[value]:not([value=""])')['value']
        imported=post(admin,'/kurikulum-2026/import',{'prodi_id':program,'confirm':'1'},origin='/kurikulum-2026')
        check('Admin can safely reimport existing catalog',no_errors(imported))
        for role, paths in [('dosen',['/dashboard','/mengajar','/laporan','/jadwal','/skripsi']),('admin',['/dashboard','/kurikulum-2026','/master/mahasiswa','/master/kurikulum','/master/mata-kuliah','/laporan','/pembayaran'])]:
            s=pa if role=='dosen' else admin
            for path in paths: check(role+' page '+path,get(s,path).status_code==200)
        finance=login('keuangan');check('Finance dashboard',get(finance,'/dashboard').status_code==200)
        check('Finance cannot access planner',get(finance,'/planner').status_code==403)
        head=login('kaprodi');check('Head of program reports',get(head,'/laporan').status_code==200)
        check('Head can inspect roadmap',get(head,f'/roadmap/{rid}').status_code==200)
    finally:
        report={'mode':'Real HTTP via requests; Laravel local environment; file sessions; CSRF active; isolated SQLite via QA-only FFI adapter. Not browser navigation and not native PDO.', 'checks':len(results),'failures':sum(not r['passed'] for r in results),'duration_seconds':round(time.time()-started,3),'results':results}
        (out/'http-workflow.json').write_text(json.dumps(report,indent=2,ensure_ascii=False),encoding='utf-8')
        print(json.dumps({k:v for k,v in report.items() if k!='results'},indent=2))

if __name__=='__main__':main()
