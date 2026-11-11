#!/usr/bin/env python3
"""Reference vs rendered screenshot visual difference image for manual QA.
Both input images must be SAME viewport. This is NOT a proof of pixel identity.
"""
from pathlib import Path
import sys
try:
 from PIL import Image, ImageChops, ImageStat
except ImportError:
 sys.exit('Install Pillow: pip install pillow')
if len(sys.argv)!=4:sys.exit('Usage: python3 scripts/compare_ui.py reference.png rendered.png output_diff.png')
a=Image.open(sys.argv[1]).convert('RGBA')
b=Image.open(sys.argv[2]).convert('RGBA')
if a.size!=b.size:sys.exit(f'Viewport mismatch: reference {a.size} vs rendered {b.size}; compare matching device sizes only')
diff=ImageChops.difference(a.convert('RGB'),b.convert('RGB'))
scores=ImageStat.Stat(diff)
mae=sum(scores.mean)/3
out=Path(sys.argv[3]);out.parent.mkdir(parents=True,exist_ok=True)
diff.save(out)
print(f'Difference visualization: {out}, mean absolute RGB difference {mae:.2f}/255.')
print('Human inspection and semantic/component completeness are REQUIRED. This is not an automatic 100%-fidelity certificate.')
