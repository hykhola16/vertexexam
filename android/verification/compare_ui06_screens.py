#!/usr/bin/env python3
"""Manual visual QA helper: approved reference against ACTUAL post-build device PNG.
Image difference is informational, NOT a pixel-parity pass/fail test because data,
fonts, system bars, density, locale, viewport and screen states can differ.
Usage: python verification/compare_ui06_screens.py --captures ui06-qa/captures
"""
import argparse,csv,json
from pathlib import Path
try:
    from PIL import Image, ImageOps, ImageChops, ImageStat, ImageDraw
except ImportError:
    raise SystemExit('Pillow needed for screenshot comparison: python -m pip install Pillow')

ROUTES={
 'WELCOME':1,'LOGIN':2,'REGISTER':3,'OTP':4,'FORGOT':5,'HOME':6,
 'CENTER':7,'MOCKS':8,'INSTRUCTIONS':9,'PLAYER':10,'RESULT':11,'REVIEW':12,
 'LEADERBOARD':13,'HISTORY':14,'WEAKNESS':15,'CONCEPT':16,'PRACTICE':17,
 'RECOVERY':18,'REVISION':19,'ANALYTICS':20,'PROFILE':21,'EDIT_PROFILE':22,
 'PLANS':23,'NOTIFICATIONS':24,'SETTINGS':25}
PROTECTED={'PLAYER','PRACTICE','RESULT','REVIEW'}

def run(captures,out,root):
    refdir=root/'verification/reference';out.mkdir(parents=True,exist_ok=True)
    rows=[]
    for route,num in ROUTES.items():
        reference=next(iter(sorted(refdir.glob(f'*screen{num:02}.png'))),None)
        actual=captures/f'{route}.png'
        row={'route':route,'ref':num,'protected':route in PROTECTED,
             'capture_present':actual.is_file(),'reference_present':reference is not None,
             'visual_acceptance':'PENDING_MANUAL_REVIEW','difference_mae_fraction':''}
        if not (reference and actual.is_file()):
            rows.append(row);continue
        with Image.open(reference) as ri, Image.open(actual) as ai:
            ref=ri.convert('RGB');test=ai.convert('RGB')
            # Letterbox to reference dimensions rather than distort phone image.
            target=ref.size
            fitted=ImageOps.pad(test,target,color=(245,247,252),method=Image.Resampling.LANCZOS)
            diff=ImageChops.difference(ref,fitted)
            mean=sum(ImageStat.Stat(diff).mean)/(3*255)
            row['difference_mae_fraction']=round(mean,5)
            canvas=Image.new('RGB',(target[0]*3,target[1]+46),'#f6f8fb')
            for x,label,im in [(0,'APPROVED REFERENCE',ref),(target[0],'ACTUAL DEVICE',fitted),
                               (target[0]*2,'ABSOLUTE PIXEL DIFFERENCE',diff)]:
                canvas.paste(im,(x,46)); ImageDraw.Draw(canvas).text((x+16,16),label,fill='#111827')
            canvas.save(out/f'{route}_comparison.jpg',quality=84,optimize=True)
        rows.append(row)
    with (out/'UI06_Visual_Comparison.csv').open('w',newline='',encoding='utf-8-sig') as f:
        writer=csv.DictWriter(f,fieldnames=list(rows[0]));writer.writeheader();writer.writerows(rows)
    summary={'screens_with_approved_references':len(rows),
             'device_captures_available':sum(r['capture_present'] for r in rows),
             'comparisons_generated':sum(bool(r['difference_mae_fraction']!='') for r in rows),
             'device_visual_acceptance':'PENDING_REVIEW',
             'notice':'No automatic pixel similarity threshold guarantees approved visual parity.'}
    (out/'UI06_Visual_Comparison.json').write_text(json.dumps(summary,indent=2)+'\n')
    print(json.dumps(summary,indent=2))

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--captures',type=Path,required=True)
    parser.add_argument('--out',type=Path,default=Path('ui06-qa/visual'))
    args=parser.parse_args()
    run(args.captures,args.out,Path(__file__).resolve().parents[1])
