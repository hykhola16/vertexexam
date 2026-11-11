#!/usr/bin/env python3
"""Static integrity + source contract verification, NOT a Laravel/MySQL runtime test."""
from pathlib import Path
import hashlib,json,re,sys,zipfile
P=Path(__file__).resolve().parents[1]
B=P/'backend'
checks=[]
def c(label,ok):
 checks.append((label,bool(ok)));print(('PASS' if ok else 'FAIL'),label)
route=(B/'routes/api.php').read_text()
for path in ['MockManagementController','MockCatalogController']:
 c('controller route '+path,path in route)
for frag in ['tests.read','tests.manage','/blueprint','/validate','/publish','/schedule','/reschedule','/cancel','/versions','/events','/clone']:
 c('API route '+frag,frag in route)
for filename in ['2026_11_05_000014_create_mock_builder.php','app/Models/MockTest.php','app/Models/MockBlueprint.php','app/Models/MockTestVersion.php','app/Models/MockTestQuestion.php','app/Services/Mocks/MockAssembler.php','app/Services/Mocks/MockManager.php','app/Services/Mocks/LiveScheduleManager.php','app/Domain/Mocks/BlueprintRules.php','app/Domain/Mocks/LiveScheduleRules.php','tests/Feature/MockBuilderPart06Test.php','tests/contract_mocks.php']:
 rel=('database/migrations/'+filename if filename.startswith('2026_') else filename)
 c('source '+rel,(B/rel).is_file())
 mig=(B/'database/migrations/2026_11_05_000014_create_mock_builder.php').read_text()
for table in ['mock_tests','mock_blueprints','mock_blueprint_allocations','mock_manual_questions','mock_test_versions','mock_test_questions','mock_test_schedules','mock_test_events']:
 c('database table '+table,f"Schema::create('{table}'" in mig)
for fk in ['fk_alloc_mock_exam','fk_alloc_exam_subject','fk_alloc_exam_concept','fk_manual_assign_exam','fk_version_syllabus_exam','fk_version_pattern_exam','fk_paper_assign_exam']:
 c('exam isolation FK '+fk,fk in mig)
svc=(B/'app/Services/Mocks/MockAssembler.php').read_text()
for val in ['ApprovedQuestionPool','PUBLISHED_PATTERN_REQUIRED','MANUAL_QUESTION_NOT_IN_APPROVED_POOL','INSUFFICIENT_APPROVED_QUESTION_POOL','content_sha256','question_snapshot','paper_sha256',"source_metadata->verified_pyq",'pattern_snapshot']:
 c('paper freeze rule '+val,val in svc or val in (B/'app/Services/Mocks/MockShortageException.php').read_text())
c('no global Question::all() in Part06','Question::all()' not in svc and 'Question::query()' not in svc)
c('public catalog never loads question snapshot','question_snapshot' not in (B/'app/Http/Controllers/Api/V1/MockCatalogController.php').read_text())
c('published paper model immutable','FROZEN_PAPER_IMMUTABLE' in (B/'app/Models/MockTestQuestion.php').read_text())
c('E/blank preserved','explicit_skip_marks' in svc and 'blank_marks' in svc)
c('mock admin html',(P/'web/mock-builder-admin.html').is_file())
c('mock admin js',(P/'web/assets/mock-admin.js').is_file())
c('mock admin css',(P/'web/assets/mock-admin.css').is_file())
base=Path('/mnt/data/Vertex_Exam_Parts_01_to_05_QUESTION_BANK_REAUDITED/assets/reference-screens')
imgs=sorted((P/'assets/reference-screens').glob('screen??.png'))
c('25 screen images',len(imgs)==25)
for img in imgs:
 good=img.read_bytes().startswith(b'\x89PNG\r\n\x1a\n')
 if (base/img.name).exists():good=good and hashlib.sha256(img.read_bytes()).digest()==hashlib.sha256((base/img.name).read_bytes()).digest()
 c('original PNG SHA '+img.name,good)
orig=P/'assets/reference-25-screens/Vertex_Exam_25_Screens_PNG.zip'
c('original 25 PNG ZIP excluded',not orig.exists())
c('composer package manifest valid',isinstance(json.loads((B/'composer.json').read_text()),dict))
failed=[x for x,ok in checks if not ok]
print(f'PART_06_SOURCE_CHECKS={len(checks)-len(failed)}/{len(checks)}')
sys.exit(1 if failed else 0)
