#!/usr/bin/env python3
"""Verify the checked-in transcription against the exact user-supplied PDF.
Requires PyMuPDF. The PDF is not copied into the release.
Usage: python tools/qa/verify-curriculum.py /path/to/source.pdf --out docs/qa-2026/source-verification.json
"""
import argparse, hashlib, json, re
from collections import Counter
from pathlib import Path
import fitz

def main():
    p=argparse.ArgumentParser();p.add_argument('pdf',type=Path);p.add_argument('--out',type=Path,default=Path('docs/qa-2026/source-verification.json'));args=p.parse_args()
    root=Path(__file__).resolve().parents[2]
    data=json.loads((root/'database/data/kurikulum-si-2026.json').read_text())
    actual=[]
    with fitz.open(args.pdf) as doc:
        for page,semester in [(3,1),(4,2),(5,3),(6,4),(8,5),(10,6),(11,7),(12,8)]:
            for match in re.finditer(r'\n([A-Z]{3}\d{3})\n([^\n]+)\n(\d+)\n(Wajib|Pilihan)\n',doc[page-1].get_text()):
                code,name,credits,kind=match.groups()
                actual.append({'kode':code,'nama':name,'sks':int(credits),'semester':semester,'sifat':kind,'source_page':page})
    sha=hashlib.sha256(args.pdf.read_bytes()).hexdigest()
    checks={'source_hash_matches':sha==data['source_sha256'],'exact_rows_match':actual==data['courses'],'row_count_69':len(actual)==69,'unique_codes':len({r['kode'] for r in actual})==69}
    result={'source_filename':data['source_filename'],'source_sha256':sha,'method':'Embedded PDF text extraction; no OCR; exact list comparison, preserving source spelling and page/semester positions. Source page images were also inspected during development.','rows':len(actual),'rows_per_semester':dict(sorted(Counter(r['semester'] for r in actual).items())),'catalog_gross_credits_not_graduation_requirement':sum(r['sks'] for r in actual),'checks':checks,'passed':all(checks.values())}
    args.out.parent.mkdir(parents=True,exist_ok=True);args.out.write_text(json.dumps(result,ensure_ascii=False,indent=2))
    print(json.dumps(result,ensure_ascii=False,indent=2))
    raise SystemExit(0 if result['passed'] else 1)
if __name__=='__main__':main()
