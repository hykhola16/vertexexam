#!/usr/bin/env python3
"""Read-only validation of legacy exam/subject/topic export. NEVER alters DB.
Usage: python3 scripts/legacy_exam_taxonomy_dry_run.py legacy_taxonomy.csv --report /tmp/legacy-report.json
CSV columns: exam_id,exam_slug,subject_id,subject_code,topic_id,topic_code,concept_id,concept_code
Blank fields allowed for a shallower hierarchy; full DB migration belongs to Part 15.
"""
import argparse,csv,json,re
from pathlib import Path
REQUIRED=['exam_id','exam_slug','subject_id','subject_code','topic_id','topic_code','concept_id','concept_code']
def audit(filename):
    warnings=[];rows=[]; seen_by_old_id={};seen_code={}; counts={'rows':0,'exams':0,'subjects':0,'topics':0,'concepts':0}
    with Path(filename).open(encoding='utf-8-sig',newline='') as f:
        reader=csv.DictReader(f)
        missing=set(REQUIRED)-set(reader.fieldnames or [])
        if missing:raise ValueError('Missing CSV fields: '+', '.join(sorted(missing)))
        for i,row in enumerate(reader,2):
            counts['rows']+=1
            exam=(row.get('exam_slug') or '').strip().lower()
            if not exam or not re.fullmatch(r'[a-z][a-z0-9_-]{2,79}',exam):warnings.append({'row':i,'type':'invalid_exam_slug'})
            for prefix in ['exam','subject','topic','concept']:
                idv=(row.get(prefix+'_id') or '').strip()
                code=(row.get(prefix+'_code' if prefix!='exam' else 'exam_slug') or '').strip()
                if prefix!='exam' and idv and not code:warnings.append({'row':i,'type':'missing_'+prefix+'_code'})
                if prefix!='exam' and code and not idv:warnings.append({'row':i,'type':'orphan_'+prefix+'_code'})
                if idv:
                    k=(prefix,idv);value=(exam,code)
                    if k in seen_by_old_id and seen_by_old_id[k]!=value:warnings.append({'row':i,'type':'conflicting_legacy_id','entity':prefix,'id':idv})
                    seen_by_old_id[k]=value
            # Reused same subject name across different exams is EXPECTED, not a collision.
            # Duplicate subject *within the same exam* maps to a single exam_subject row.
            if row.get('subject_id'):
                k=(exam,row.get('subject_code','').strip().lower())
                seen_code.setdefault(k,set()).add(row['subject_id'])
            rows.append(row)
    for (exam,code),old_ids in sorted(seen_code.items()):
        if len(old_ids)>1:warnings.append({'type':'duplicate_subject_codes_within_exam','exam':exam,'code':code,'source_ids':sorted(old_ids)})
    counts['exams']=len({r['exam_slug'] for r in rows if r['exam_slug']})
    counts['subjects']=len({(r['exam_slug'],r['subject_id']) for r in rows if r['subject_id']})
    counts['topics']=len({(r['exam_slug'],r['topic_id']) for r in rows if r['topic_id']})
    counts['concepts']=len({(r['exam_slug'],r['concept_id']) for r in rows if r['concept_id']})
    return {'status':'dry_run_only','counts':counts,'warnings':warnings,
            'critical_note':'Never merge exam-specific subjects, question pools or difficulty by matching names alone.'}
if __name__=='__main__':
 p=argparse.ArgumentParser();p.add_argument('csv');p.add_argument('--report');args=p.parse_args();o=audit(args.csv)
 rendered=json.dumps(o,ensure_ascii=False,indent=2)
 if args.report:Path(args.report).write_text(rendered,encoding='utf8')
 print(rendered)
