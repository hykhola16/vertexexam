#!/usr/bin/env python3
"""Independent static-only VDAE checks. This is NOT an Android compile/device test."""
import csv, json, re, sys, hashlib
from pathlib import Path
ROOT=Path(__file__).resolve().parent.parent
results={}
errors=[]
def check(label,fn):
    try:results[label]=fn()
    except Exception as exc: errors.append(f"{label}: {exc}")
def mapping():
    with (ROOT/'docs/vdae/screen_route_reference_mapping.csv').open(encoding='utf-8-sig') as f:
        rows=list(csv.DictReader(f))
    src=(ROOT/'android/app/src/main/java/in/vertexexam/app/ui/NativeState.kt').read_text()
    portion=src.split('enum class Page(',1)[1].split('}',1)[0]
    keys=re.findall(r'\b([A-Z][A-Z_]+)\("',portion)
    assert len(keys)==28 and len(rows)==28,(len(keys),len(rows))
    assert [r['native_page_route'] for r in rows]==keys
    png=[r['reference_png'] for r in rows if r['reference_png']]
    assert len(png)==25 and len(set(png))==25
    assert all((ROOT/'assets/reference-screens'/p).is_file() for p in png)
    missing=[r['native_page_route'] for r in rows if not r['reference_png']]
    assert missing==['ADDRESS','ADDRESS_CHANGE','BOOKMARKS'],missing
    return {'routes':len(keys),'mapped_reference_pngs':len(png),'missing_png_routes':missing}
def pilot():
    path=ROOT/'android/app/src/main/assets/vdae/home_pilot.json'
    d=json.loads(path.read_text())
    assert d['schemaVersion']==1 and d['screenId']=='HOME' and d['minAppVersionCode']==36
    components=set(); routes=[]; ids=set(); slots=set(); maxdepth=0
    def walk(n,depth):
        nonlocal maxdepth
        maxdepth=max(maxdepth,depth)
        assert n['id'] not in ids
        ids.add(n['id']);components.add(n['type'])
        if n['type']=='exam_card':
            assert n['action']['type']=='navigate'
            routes.append(n['action']['route'])
        if n['type']=='native_slot':slots.add(n['slot'])
        for x in n.get('children',[]):walk(x,depth+1)
    walk(d['layout'],0)
    assert set(routes)=={'CENTER','PRACTICE','WEAKNESS'}
    assert slots=={'home_exam_picker','home_active_mocks','home_continue_learning','home_learning_tools'}
    assert all(x+'.v1' in d['requiredCapabilities'] for x in components)
    assert 'navigate.v1' in d['requiredCapabilities']
    assert maxdepth<=7 and len(ids)<=96 and path.stat().st_size<=131072
    return {'components':sorted(components),'nodes':len(ids),'max_depth':maxdepth,'routes':routes,'slots':sorted(slots)}
def guard():
    host=(ROOT/'android/app/src/main/java/in/vertexexam/app/ui/SduiHomeHost.kt').read_text()
    assert 'BuildConfig.DEBUG && BuildConfig.VDAE_HOME_PILOT' in host
    assert 'if (screen == null)' in host and 'HomeScreen(s, vm, go)' in host
    grad=(ROOT/'android/app/build.gradle.kts').read_text()
    assert 'val homePilot = (project.findProperty("vertexSduiHomePilot") as? String) == "true"' in grad
    assert 'implementation(project(":core:sdui"))' in grad
    assert 'Page.HOME -> SduiHomeHost(s,vm,go)' in (ROOT/'android/app/src/main/java/in/vertexexam/app/ui/NativeScreens.kt').read_text()
    screen=(ROOT/'android/core/sdui/src/main/java/in/vertexexam/core/sdui/UiSchema.kt').read_text()
    for req in ['MAX_BYTES','MAX_DEPTH','MAX_NODES','Duplicate or invalid node id','Forbidden route','Unknown component','Unknown action','App too old']:
        assert req in screen,req
    assert ':core:sdui' in (ROOT/'android/settings.gradle.kts').read_text()
    return {'pilot_default_off':True,'release_guard':True,'native_fallback':True}
check('route_reference_mapping',mapping)
check('bundled_home_schema',pilot)
check('pilot_safety_gates',guard)
print(json.dumps({'result':'STATIC_PASS' if not errors else 'STATIC_FAIL','checks':results,'errors':errors},ensure_ascii=False,indent=2))
sys.exit(0 if not errors else 1)
