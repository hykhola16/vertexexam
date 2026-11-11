"""Portable integrity tests for user-supplied 2026-11-08 Haryana LGD reports.
No live MySQL migration or data import is implied by these tests.
"""
import csv, json, unittest
from pathlib import Path
BASE=Path(__file__).resolve().parents[1]
DATA=BASE/'backend/database/seed-data/gsm/lgd_haryana_2026_11_08'

def read(file):
    with (DATA/file).open(encoding='utf-8',newline='') as f:return list(csv.DictReader(f))

class LGDHaryanaSnapshot(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.master=read('haryana_all_villages_registry.csv')
        cls.safe=read('haryana_verified_directory_import.csv')
        cls.review=read('haryana_needs_admin_review.csv')
        cls.districts=read('haryana_districts.csv')
        cls.blocks=read('haryana_blocks.csv')
        cls.links=read('haryana_village_panchayat_links.csv')
        cls.blocklinks=read('haryana_village_block_links.csv')
        cls.manifest=json.loads((DATA/'manifest.json').read_text(encoding='utf-8'))

    def test_official_source_counts(self):
        self.assertEqual((len(self.districts),len(self.blocks),len(self.master)),(23,143,7090))
        self.assertEqual((len(self.links),len(self.blocklinks)),(7594,6609))
        self.assertEqual((len(self.safe),len(self.review)),(6124,966))
        self.assertEqual(len({(r['block_lgd_code'],r['panchayat_lgd_code']) for r in self.safe}),5405)
    def test_exact_master_partition(self):
        allc={r['village_lgd_code'] for r in self.master};good={r['village_lgd_code'] for r in self.safe};bad={r['village_lgd_code'] for r in self.review}
        self.assertEqual(len(allc),7090)
        self.assertEqual(good & bad,set())
        self.assertEqual(good|bad,allc)
    def test_authoritative_parent_codes(self):
        d={r['district_lgd_code']:r for r in self.districts}
        b={r['block_lgd_code']:r for r in self.blocks}
        village_block={r['village_lgd_code']:r['block_lgd_code'] for r in self.blocklinks}
        linksets={}
        for r in self.links:linksets.setdefault(r['village_lgd_code'],set()).add((r['panchayat_lgd_code'],r['panchayat_name']))
        for r in self.safe:
            code=r['village_lgd_code']
            self.assertIn(r['district_lgd_code'],d)
            self.assertEqual(village_block[code],r['block_lgd_code'])
            self.assertEqual(b[r['block_lgd_code']]['district_lgd_code'],r['district_lgd_code'])
            self.assertEqual(linksets[code],{(r['panchayat_lgd_code'],r['panchayat_official_name'])})
            self.assertTrue(r['panchayat_lgd_code'].isdigit())
            self.assertEqual(r['panchayat_display_name'],'')
    def test_unresolved_are_never_in_premium_import(self):
        counts={}
        for r in self.review:
            for why in r['mapping_status'].split('|'):counts[why]=counts.get(why,0)+1
        self.assertEqual(counts['MISSING_DEVELOPMENT_BLOCK_MAPPING'],481)
        self.assertEqual(counts['MULTIPLE_PANCHAYAT_LINKS'],394)
        self.assertEqual(counts['PANCHAYAT_LGD_CODE_MISSING'],557)
        self.assertEqual(counts['DISTRICT_BLOCK_MISMATCH'],1)
    def test_same_named_villages_keep_distinct_lgd(self):
        names={}
        for r in self.safe:names.setdefault((r['block_lgd_code'],r['village_name'].lower()),set()).add(r['village_lgd_code'])
        self.assertEqual(sum(len(v)>1 for v in names.values()),2)  # third collision is quarantined
        s=(BASE/'backend/app/Services/Gsm/GsmDirectoryImport.php').read_text()
        for marker in ["where('lgd_code',$vc)","'-lgd-'",'VILLAGE_LGD_CONFLICT','PANCHAYAT_LGD_CONFLICT','DUPLICATE_CSV_COLUMNS']:
            self.assertIn(marker,s)
    def test_archive_provenance_and_review_gate(self):
        self.assertEqual(self.manifest['source_captured_date'],'2026-11-08')
        self.assertEqual(len(self.manifest['source_reports']),5)
        for r in self.manifest['source_reports']:self.assertEqual(len(r['sha256']),64)
        self.assertIn('lgd-review',(BASE/'backend/routes/api.php').read_text())
        self.assertIn('gsm_lgd_village_registry',(BASE/'backend/database/migrations/2026_11_08_000001_create_gsm_lgd_reference_tables.php').read_text())
        self.assertIn('gsm:import-lgd-reference',(BASE/'backend/app/Console/Commands/GsmImportLGDReference.php').read_text())

if __name__=='__main__':unittest.main()
