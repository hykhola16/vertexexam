"""Exercise the catalog's SQL expressions with two students and short pages."""
from pathlib import Path
import re
import sqlite3
import unittest


class CatalogOrder(unittest.TestCase):
    def test_pagination_and_student_scope(self):
        source = (Path(__file__).resolve().parents[1] / 'backend/app/Http/Controllers/Api/V1/MockCatalogController.php').read_text()
        aggregate = re.search(r'selectRaw\("(COUNT.+?)"\)', source, re.S)[1]
        rank = re.search(r'orderByRaw\("(CASE.+?)"\)', source, re.S)[1]
        self.assertIn("orderBy('mock_tests.id')->paginate",source)
        self.assertIn("where('user_id',$request->user()->id)",source)
        db = sqlite3.connect(':memory:')
        db.executescript("""
            CREATE TABLE mock_tests(id INTEGER,active_version_id INTEGER);
            CREATE TABLE versions(id INTEGER,test_type TEXT,blueprint_snapshot TEXT);
            CREATE TABLE history(id INTEGER,mock_test_id INTEGER,user_id INTEGER,status TEXT);
            INSERT INTO history VALUES (11,1,1,'submitted'),(12,5,1,'paused'),
                (13,6,1,'auto_submitted'),(14,7,1,'active'),(15,2,2,'active'),
                (16,5,1,'submitted');
        """)
        for i in range(1,10):
            db.execute('INSERT INTO mock_tests VALUES(?,?)',(i,50-i))
            db.execute('INSERT INTO versions VALUES(?,?,?)',(50-i,'expert' if i==8 else 'full',
                        '{"is_free":true}' if i in (1,3,4,7,8) else '{"is_free":false}'))
        query = f"""SELECT mock_tests.id FROM mock_tests JOIN versions v ON v.id=mock_tests.active_version_id
            LEFT JOIN (SELECT mock_test_id,{aggregate} FROM history WHERE user_id=? GROUP BY mock_test_id) attempts
            ON attempts.mock_test_id=mock_tests.id ORDER BY {rank},mock_tests.id LIMIT 2 OFFSET ?"""
        def pages(user):
            return [row[0] for offset in range(0,10,2) for row in db.execute(query,(user,offset))]
        self.assertEqual(pages(1),[5,7,3,4,2,8,9,1,6])
        self.assertEqual(pages(2),[2,1,3,4,7,5,6,8,9])
        db.close()
