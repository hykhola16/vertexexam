from pathlib import Path
from tempfile import TemporaryDirectory
import subprocess,sys
root=Path(__file__).resolve().parents[1]
with TemporaryDirectory() as t:
 d=Path(t)/'repo';b=d/'backend';(b/'routes').mkdir(parents=True);(b/'composer.json').write_text('{}');(b/'routes/api.php').write_text('<?php\n');(b/'routes/console.php').write_text('<?php\n');args=[sys.executable,str(root/'install.py'),str(d),'--apply'];subprocess.run(args,check=True,capture_output=True);assert (b/'routes/vertex-connect-console.php').exists();subprocess.run(args,check=True,capture_output=True);assert (b/'routes/api.php').read_text().count('vertex-connect.php')==1;(b/'routes/vertex-connect.php').write_text('old');assert subprocess.run(args,capture_output=True).returncode!=0;subprocess.run(args+['--upgrade'],check=True,capture_output=True);assert (b/'routes/vertex-connect.php').read_bytes()==(root/'backend/routes.php').read_bytes();assert any(Path(t).glob('vertex-connect-backup-*/backend/routes/vertex-connect.php'))
print('PASS installer fresh install, idempotency, conflict refusal and backed-up upgrade')
