"""Functional legacy JSONL -> human-review CSV smoke, no DB needed."""
import csv
import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
ROOT = Path(__file__).resolve().parents[1]

class LegacyExport(unittest.TestCase):
    def test_taxonomy_question_requires_editor_review(self):
        fixtures = [
            ('taxonomy_exams',1,{'slug':'hssc-group-d'}),
            ('taxonomy_subjects',2,{'taxonomy_exam_id':1,'name':'English','slug':'english'}),
            ('taxonomy_master_topics',3,{'taxonomy_subject_id':2,'name':'Grammar','slug':'grammar'}),
            ('taxonomy_category_topics',4,{'taxonomy_master_topic_id':3,'name':'Tense','slug':'tense'}),
            ('taxonomy_questions',5,{'taxonomy_category_topic_id':4,'question_text':'They ____ cricket.',
                'difficulty':'medium','language':'english','payload':{'options':['play','plays','playing','played'],
                    'answer':'A','explanation':'Plural subject takes play.'}}),
        ]
        with tempfile.TemporaryDirectory() as td:
            path=Path(td)
            snapshot=path/'snapshot.jsonl'; result=path/'review.csv'
            snapshot.write_text(''.join(json.dumps({'entity':e,'id':i,'data':d})+'\n' for e,i,d in fixtures))
            p=subprocess.run([sys.executable,str(ROOT/'scripts/legacy_question_review_export.py'),str(snapshot),str(result)],
                text=True,capture_output=True)
            self.assertEqual(0,p.returncode,p.stderr)
            with result.open(newline='') as f: rows=list(csv.DictReader(f))
            self.assertEqual(1,len(rows))
            self.assertEqual('hssc-group-d',rows[0]['exam_code'])
            self.assertEqual('NEEDS_EDITOR_REVIEW',rows[0]['review_status'])
            self.assertEqual('A',rows[0]['correct_label'])
            self.assertIn('MICRO_CONCEPT_REQUIRED',rows[0]['review_issues'])
            self.assertFalse(rows[0]['micro_concept_name_en'])
            p=subprocess.run([sys.executable,str(ROOT/'scripts/legacy_question_review_export.py'),str(snapshot),str(result)],
                text=True,capture_output=True)
            self.assertNotEqual(0,p.returncode,'Review export must never overwrite an existing file')

if __name__=='__main__': unittest.main()
