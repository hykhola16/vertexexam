#!/usr/bin/env python3
"""Deterministic Part 04 contract/source asset audit; not a replacement for Laravel runtime tests."""
import sys,subprocess,unittest
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
if __name__=='__main__':
 tests=unittest.defaultTestLoader.discover(start_dir=str(ROOT/'tests'),pattern='test_part4_source.py')
 result=unittest.TextTestRunner(verbosity=2).run(tests)
 raise SystemExit(0 if result.wasSuccessful() else 1)
