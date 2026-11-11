from pathlib import Path
import os,hashlib,csv,re,json,subprocess,sys,zipfile,datetime
P=Path(__file__).resolve().parents[1]
R=P/'reports';R.mkdir(exist_ok=True)
code_ext={'.php','.py','.js','.kt','.kts','.css','.html','.xml','.json','.yaml','.yml','.md','.sql','.gradle','.properties','.sh','.ps1','.txt','.example','.gitignore','.toml'}
ignore_path={'reports/PART_06_DEEP_LINE_SCAN.csv','reports/PART_06_DEEP_FILE_AUDIT.csv','reports/PART_06_DEEP_AUDIT_RESULTS.json','FILE_INVENTORY.md'}
records=[];line_rows=[];flag_counts={};php_files=[];js_files=[];json_files=[]
for f in sorted(P.rglob('*')):
 if not f.is_file():continue
 rel=f.relative_to(P).as_posix()
 if '__pycache__/' in rel or rel.endswith('.pyc') or rel in ignore_path:continue
 raw=f.read_bytes();digest=hashlib.sha256(raw).hexdigest()
 source=(f.suffix.lower() in code_ext or f.name in {'.env.example','.gitignore','artisan','gradlew','gradlew.bat','Dockerfile','composer.json'}) and b'\x00' not in raw and len(raw)<3_000_000
 lines=0;manual='targeted_code_review' if rel in {
 'backend/app/Services/Mocks/MockAssembler.php','backend/app/Services/Mocks/MockManager.php',
 'backend/app/Services/Mocks/FrozenPaperVerifier.php','backend/app/Services/Mocks/LiveScheduleManager.php',
 'backend/app/Domain/Mocks/BlueprintRules.php','backend/app/Domain/Mocks/LiveScheduleRules.php',
 'backend/app/Domain/Mocks/ExamBlueprintCoverage.php','backend/app/Domain/Mocks/FrozenPaperHash.php',
 'backend/database/migrations/2026_11_05_000014_create_mock_builder.php',
 'backend/database/migrations/2026_11_05_000015_add_mock_publication_integrity.php',
 'backend/app/Http/Controllers/Api/V1/Admin/MockManagementController.php',
 'backend/app/Http/Controllers/Api/V1/MockCatalogController.php',
 'backend/app/Models/MockTestVersion.php', 'backend/app/Models/MockTestQuestion.php',
 'backend/app/Models/QuestionRevisionMedia.php','backend/routes/api.php',
 'web/assets/mock-admin.js','web/mock-builder-admin.html',
 'backend/tests/Feature/MockBuilderPart06Test.php'} else 'automated_structural_scan'
 if source:
  text=raw.decode('utf-8','replace')
  for n,line in enumerate(text.splitlines(),1):
   lines+=1
   flags=[]
   if re.search(r'\bTODO\b|\bFIXME\b|\bNOT_IMPLEMENTED\b|\bthrow\s+new\s+\\?LogicException\([\'\"]Not implemented',line,re.I):flags.append('review_marker')
   if re.search(r'\b(dd|dump|var_dump)\s*\(',line) and f.suffix.lower()=='.php':flags.append('debug_call_review')
   if 'Question::all()' in line and ('Mock' in rel or '/Mocks/' in rel):flags.append('global_question_selection_risk')
   if re.search(r'\b(eval|exec)\s*\(',line) and f.suffix.lower()=='.php':flags.append('dynamic_execution_review')
   for fl in flags:flag_counts[fl]=flag_counts.get(fl,0)+1
   line_rows.append([rel,n,hashlib.sha256(line.encode()).hexdigest()[:16],len(line),';'.join(flags)])
 if f.suffix=='.php':php_files.append(f)
 elif f.suffix=='.js':js_files.append(f)
 elif f.suffix=='.json':json_files.append(f)
 records.append([rel,len(raw),lines,'text/source' if source else 'binary/asset',digest,manual])
with (R/'PART_06_DEEP_FILE_AUDIT.csv').open('w',newline='') as o:
 w=csv.writer(o);w.writerow(['path','bytes','lines','type','sha256','review_method']);w.writerows(records)
with (R/'PART_06_DEEP_LINE_SCAN.csv').open('w',newline='') as o:
 w=csv.writer(o);w.writerow(['path','line','line_sha256_prefix','characters','flags']);w.writerows(line_rows)
for f in php_files:
 v=subprocess.run(['php','-l',str(f)],capture_output=True,text=True)
 if v.returncode:raise RuntimeError('PHP SYNTAX '+str(f)+' '+v.stderr+v.stdout)
for f in js_files:
 v=subprocess.run(['node','--check',str(f)],capture_output=True,text=True)
 if v.returncode:raise RuntimeError('JS SYNTAX '+str(f)+' '+v.stderr+v.stdout)
for f in json_files:
 json.loads(f.read_text())
# References are distributed as verified PNGs; redundant ZIP intentionally excluded.
assert not (P/'assets/reference-25-screens/Vertex_Exam_25_Screens_PNG.zip').exists()
screens=[P/f'assets/reference-screens/screen{i:02d}.png' for i in range(1,26)]
from PIL import Image
for screen in screens:
 with Image.open(screen) as img:img.verify()
print(json.dumps({'files_scanned':len(records),'source_lines_scanned':len(line_rows),'php_syntax':len(php_files),'js_syntax':len(js_files),'json_parse':len(json_files),'image_checks':len(screens),'flags':flag_counts}))
(R/'PART_06_DEEP_AUDIT_RESULTS.json').write_text(json.dumps({'file_inventory_count':len(records),'text_line_count':len(line_rows),
 'php_syntax_files':len(php_files),'js_syntax_files':len(js_files),'json_files_parsed':len(json_files),
 'screens_png_verified':25,'original_png_zip_crc':'not applicable (archive excluded)','line_scan_flags':flag_counts,
 'composer_vendor_available':False,'mysql_phpunit_executed':False,'android_gradle_executed':False},indent=2))
