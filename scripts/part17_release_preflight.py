#!/usr/bin/env python3
"""Vertex Exam Part 17: source integrity and FAIL-CLOSED production evidence gate.
No live provider or production claim is inferred from static results.
"""
from __future__ import annotations
import argparse, csv, hashlib, json, re, subprocess, sys
from pathlib import Path
from datetime import datetime, timezone

ROOT=Path(__file__).resolve().parent.parent
DATA=ROOT/'backend/database/seed-data/gsm/lgd_haryana_2026_11_08'
GATES={
  'mysql_migrations':'Real Laravel + MySQL staging migrations and rollback',
  'lgd_staging':'6,124 verified village import + 7,090 reference and 966 review cases on staging DB',
  'auth_otp':'Authenticated MSG91 OTP, login/logout, throttling and token revocation E2E',
  'student_admin_e2e':'Real Student Web and Admin roles/endpoints, address, syllabus and learning E2E',
  'mock_practice':'Real DB attempt scoring, Option E, 3-decimal marks and review privacy',
  'question_concurrency':'Central/question import concurrency, queue retries and unique identity',
  'cashfree_sandbox':'Cashfree website and GSM sandbox purchase/refund/webhook/replay E2E',
  'play_billing':'Android Google Play license test purchase/restore/renewal/RTDN/refund',
  'android_build_device':'Signed Android build, real device navigation and screenshot/a11y checks',
  'legacy_reconciliation':'Legacy users, questions, results and paid accounts reconciled against backup',
  'security_performance':'Authorization, security, concurrency, load and resilience tests',
  'legal_signoff':'Verified business identity, grievance officer, retention, tax and legal sign-off',
  'backup_rollback':'Staging deployment, backup restoration, rollback and monitoring drill',
}

def count_csv(path,code_col=None):
    with path.open(encoding='utf-8-sig',newline='') as f:
        rows=list(csv.DictReader(f))
    if code_col:
        codes=[r[code_col] for r in rows]
        if not all(c.isdigit() for c in codes) or len(set(codes))!=len(codes):
            raise AssertionError(f'Invalid/duplicate code in {path.name}')
    return len(rows)

def source_checks():
    errors=[];checks={}
    def verify(name,fn):
        try:checks[name]=fn()
        except Exception as e:errors.append(f'{name}: {e}')
    def lgd():
        counts={
         'districts':count_csv(DATA/'haryana_districts.csv'),
         'blocks':count_csv(DATA/'haryana_blocks.csv'),
         'all_villages':count_csv(DATA/'haryana_all_villages_registry.csv','village_lgd_code'),
         'verified':count_csv(DATA/'haryana_verified_directory_import.csv','village_lgd_code'),
         'review':count_csv(DATA/'haryana_needs_admin_review.csv'),
         'village_panchayat_links':count_csv(DATA/'haryana_village_panchayat_links.csv'),
        }
        expected={'districts':23,'blocks':143,'all_villages':7090,'verified':6124,'review':966,'village_panchayat_links':7594}
        assert counts==expected, f'{counts} != {expected}'
        return counts
    verify('lgd_counts_unique_codes',lgd)
    def code_requirements():
        files=['backend/app/Console/Commands/GsmImportLGDReference.php','backend/app/Services/Gsm/GsmDirectoryImport.php','backend/database/migrations/2026_11_08_000001_create_gsm_lgd_reference_tables.php','backend/database/migrations/2026_11_08_000101_add_legal_consent_evidence.php','scripts/publish_verified_legal.py','backend/app/Services/Gsm/GsmPayment.php','backend/app/Services/Gsm/GsmPolicy.php']
        assert all((ROOT/f).is_file() for f in files), 'Required merged LGD + Legal implementation missing'
        api=(ROOT/'backend/routes/api.php').read_text(encoding='utf-8')
        assert "Route::get('lgd-review'" in api and "Route::post('supporter/draft/complete'" in api
        assert 'SPONSORSHIP_RECONCILIATION_REQUIRED' in (ROOT/'backend/app/Http/Controllers/Api/V1/Gsm/GsmPublicController.php').read_text(encoding='utf-8')
        return {'mandatory_components':len(files),'lgd_admin_review_api':True}
    verify('merged_backend_and_legal',code_requirements)
    def copies():
        paths=[]
        # The static Apache router and PHP dev router intentionally differ from the
        # Laravel public document root; all deployable HTML/JS/CSS/media stay identical.
        static_only={Path('.htaccess'),Path('router.php'),Path('README.md')}
        for src in (ROOT/'web').rglob('*'):
            if not src.is_file():continue
            relative=src.relative_to(ROOT/'web')
            if relative in static_only:continue
            dst=ROOT/'backend/public'/relative
            assert dst.is_file(), f'Missing deployed counterpart {src.relative_to(ROOT)}'
            assert hashlib.sha256(src.read_bytes()).digest()==hashlib.sha256(dst.read_bytes()).digest(),f'Deployed counterpart differs: {src.relative_to(ROOT)}'
            paths.append(src)
        return {'identical_web_public_files':len(paths)}
    verify('web_to_backend_public_parity',copies)
    def routes():
        src=(ROOT/'backend/routes/api.php').read_text(encoding='utf-8')
        imports={}
        for spec in re.findall(r'\buse\s+([^;]+);',src):
            if not spec.startswith('App\\'):continue
            if '{' in spec:
                prefix,names=spec.split('{',1)
                for name in names.rstrip('}').split(','):
                    full=prefix+name.strip(); imports[full.split('\\')[-1]]=full
            else:imports[spec.split('\\')[-1]]=spec
        total=0
        for cls,method in re.findall(r'\[\s*(\w+)::class\s*,\s*[\'\"](\w+)[\'\"]\s*\]',src):
            total+=1
            name=imports.get(cls)
            assert name, f'Missing import for {cls}'
            path=ROOT/'backend/app'/(name.replace('App\\','').replace('\\','/')+'.php')
            assert path.is_file(),f'Missing Controller {path}'
            assert re.search(r'\bfunction\s+'+re.escape(method)+r'\s*\(',path.read_text(encoding='utf-8')),f'Missing {cls}::{method}'
        return {'api_method_references_checked':total}
    verify('api_routes_to_methods',routes)
    def public():
        for filename in ['index.html','about.html','features.html','exams.html','pricing.html','help.html','contact.html','privacy.html','terms.html','refunds.html','cancellation.html','delivery.html','grievance.html','data-rights.html','gsm/index.html','gsm/register.html']:
            html=(ROOT/'web'/filename).read_text(encoding='utf-8')
            assert 'site-footer' in html, f'Missing unified footer on {filename}'
            assert 'Vertex Exam 2.0' not in html, f'Old display brand {filename}'
        return {'public_pages_with_unified_footer':16}
    verify('public_footer_brand',public)
    def security():
        dangerous=[]
        # In a Git working tree, local ignored keystores/.env files are expected and
        # must never make a source-commit audit fail. Audit the packaged/tracked source.
        # An extracted source archive has no .git metadata, so scan every file there.
        tracked=None
        if (ROOT/'.git').exists():
            result=subprocess.run(['git','ls-files','-z'],cwd=ROOT,capture_output=True)
            if result.returncode==0:
                tracked=[ROOT/item.decode('utf-8') for item in result.stdout.split(b'\0') if item]
        candidates=tracked if tracked is not None else ROOT.rglob('*')
        for p in candidates:
            if p.is_file() and (p.name=='.env' or p.suffix.lower() in {'.pem','.p12','.pfx','.jks','.keystore','.key'} or p.name=='google-services.json'):
                dangerous.append(str(p.relative_to(ROOT)))
        assert not dangerous,'Private config/credentials packaged: '+', '.join(dangerous)
        return {'private_key_or_env_files':0}
    verify('source_secret_file_hygiene',security)
    return checks,errors

def production_gates(evidence_path):
    if not evidence_path or not evidence_path.is_file():
        return {k:'NO VERIFIED EVIDENCE' for k in GATES}
    try: evidence=json.loads(evidence_path.read_text(encoding='utf-8'))
    except Exception:
        return {k:'INVALID EVIDENCE FILE' for k in GATES}
    gates={}
    for key in GATES:
        item=(evidence.get('gates') or {}).get(key) or {}
        location=item.get('evidence_file')
        verified=bool(item.get('passed') is True and item.get('verified_by') and item.get('verified_at') and location)
        if verified:
            path=(evidence_path.parent/location).resolve()
            verified=path.is_file() and len(path.read_bytes())>0
        gates[key]='EVIDENCED' if verified else 'NOT VERIFIED'
    return gates

def main():
    arg=argparse.ArgumentParser(description=__doc__)
    arg.add_argument('--mode',choices=['source','production'],default='source')
    arg.add_argument('--evidence',type=Path,help='Reviewed staging evidence manifest (not provider credentials)')
    arg.add_argument('--json',type=Path,help='Write human-readable JSON audit to path')
    a=arg.parse_args()
    checks,errors=source_checks()
    gates=production_gates(a.evidence) if a.mode=='production' else {}
    release_ready=not errors and (a.mode=='source' or all(x=='EVIDENCED' for x in gates.values()))
    report={'product':'Vertex Exam','part':17,'mode':a.mode,'checked_at_utc':datetime.now(timezone.utc).isoformat(),
            'source_checks':checks,'source_errors':errors,'production_evidence':gates,
            'result':'SOURCE_CHECKS_PASS' if a.mode=='source' and release_ready else ('GO_CANDIDATE_REQUIRES_OPERATOR_SIGNOFF' if release_ready else 'NO_GO')}
    payload=json.dumps(report,indent=2,ensure_ascii=False)
    if a.json:a.json.parent.mkdir(parents=True,exist_ok=True);a.json.write_text(payload+'\n',encoding='utf-8')
    print(payload)
    return 0 if release_ready else 2
if __name__=='__main__':sys.exit(main())
