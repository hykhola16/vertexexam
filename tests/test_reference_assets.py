import unittest,json,hashlib,zipfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
class ReferenceAssetsTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.manifest=json.loads((ROOT/'assets/reference-25-screens/SCREEN_ASSET_MANIFEST.json').read_text())
        cls.registry=json.loads((ROOT/'manifests/screen_registry.json').read_text())
    def test_exact_25_screen_ids(self):
        self.assertEqual([r['screen_number'] for r in self.manifest['screens']],list(range(1,26)))
    def test_registry_all_linked(self):
        self.assertTrue(self.registry['source_assets_in_zip'])
        self.assertTrue(all(s['file_in_package'] for s in self.registry['screens']))
        self.assertEqual([s['archive_filename'] for s in self.registry['screens']],[r['archive_filename'] for r in self.manifest['screens']])
    def test_no_nested_zip_and_exact_members(self):
        self.assertFalse(self.manifest['archive_embedded'])
        self.assertIsNone(self.manifest['archive_path'])
        self.assertFalse((ROOT/'assets/reference-25-screens/Vertex_Exam_25_Screens_PNG.zip').exists())
        self.assertEqual(len({r['archive_filename'] for r in self.manifest['screens']}),25)
    def test_extracted_png_hashes(self):
        for r in self.manifest['screens']:
            with self.subTest(screen=r['screen_number']):
                b=(ROOT/r['file_path']).read_bytes()
                self.assertEqual(hashlib.sha256(b).hexdigest(),r['sha256'])
                self.assertEqual(b[:8],b'\x89PNG\r\n\x1a\n')
if __name__=='__main__':unittest.main()
