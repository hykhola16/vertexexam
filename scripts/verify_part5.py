#!/usr/bin/env python3
"""Part 05 reproducible source/asset contracts; not a substitute for Laravel MySQL tests."""
from pathlib import Path
import json,re,sys,zipfile,hashlib
P=Path(__file__).resolve().parents[1]
assert P.name
checks=[]
def c(label,ok):
 checks.append((label,bool(ok)));print(('PASS' if ok else 'FAIL'),label)
backend=P/'backend';routes=(backend/'routes/api.php').read_text()
for name in ['QuestionBankController','QuestionPatternController','QuestionImportController','QuestionReportController','QuestionPoolController']:
 c(f'admin controller route {name}',name in routes and (backend/f'app/Http/Controllers/Api/V1/Admin/{name}.php').exists())
for permission in ['questions.read','questions.manage','questions.review','questions.import']:
 c('permission '+permission,permission in routes and permission in (backend/'database/seeders/RolePermissionSeeder.php').read_text())
s=(backend/'app/Services/Questions/ApprovedQuestionPool.php').read_text()
for fragment in ["where('exam_id',$exam->id)","where('status','approved')","where('approved_syllabus_version_id',$syllabusVersionId)","where('pattern_version_id',$patternVersionId)"]:
 c('pool strict filter '+fragment,fragment in s)
q=(backend/'app/Services/Questions/QuestionManager.php').read_text()
for item in ['REVIEWER_MUST_DIFFER_FROM_AUTHOR','QUESTION_PATTERN_INCOMPATIBLE','CONCEPT_MAPPING_REQUIRED_FOR_APPROVAL','SHARED_QUESTION_CANNOT_BE_REWRITTEN','DUPLICATE_IN_EXAM']:
 c('question manager '+item,item in q)
for x in ['2026_11_05_000010_create_exam_question_bank.php','2026_11_05_000011_create_question_imports_reports.php']:
 c('migration '+x,(backend/'database/migrations'/x).is_file())
m=(backend/'database/migrations/2026_11_05_000010_create_exam_question_bank.php').read_text()
for x in ['fk_q_assign_subject','fk_q_assign_concept','fk_q_assign_revision','exam_question_pattern_versions','question_revision_options','question_exam_assignments']:
 c('schema constraint '+x,x in m)
c('no unprotected student question route',not re.search(r'Route::get\([\'\"]questions',routes))
c('no hardcoded fifth answer for decline',"$mode===self::DECLINE && $response==='E'" in (backend/'app/Domain/QuestionBank/ResponsePolicy.php').read_text())
c('PHPSpreadsheet Excel reader',"IOFactory::createReader('Xlsx')" in (backend/'app/Services/Questions/ImportFileReader.php').read_text())
c('import transactional commit',"DB::transaction(function()use($batch,$actor)" in (backend/'app/Services/Questions/QuestionImportManager.php').read_text())
c('responsive question admin',(P/'web/question-bank-admin.html').is_file() and (P/'web/assets/question-bank.css').is_file())
c('frontend fifth option E handling','Not Attempted' in (P/'web/assets/question-bank.js').read_text())
imgs=list((P/'assets/reference-screens').glob('screen??.png'))
c('25 screen pngs',len(imgs)==25)
for x in imgs:
 with x.open('rb') as f:c(x.name+' PNG magic',f.read(8)==b'\x89PNG\r\n\x1a\n')
orig=P/'assets/reference-25-screens/Vertex_Exam_25_Screens_PNG.zip'
c('25-screen archive not embedded',not orig.exists())
c('content package composer valid',isinstance(json.loads((backend/'composer.json').read_text()),dict))
failed=[name for name,ok in checks if not ok]
print(f'Part 05 source verification: {len(checks)-len(failed)}/{len(checks)} passed')
if failed:sys.exit(1)
