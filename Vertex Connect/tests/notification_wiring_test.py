"""Static integration checks plus SQLite model of the feed predicates; not a Laravel or Android runtime test."""
from pathlib import Path
import sqlite3
import xml.etree.ElementTree as ET
root=Path(__file__).resolve().parents[1]
a=root/'android/app/src/main'; ns='{http://schemas.android.com/apk/res/android}'
m=ET.parse(a/'AndroidManifest.xml').getroot()
permissions={p.get(ns+'name') for p in m.findall('uses-permission')}
for name in ('POST_NOTIFICATIONS','VIBRATE','FOREGROUND_SERVICE','FOREGROUND_SERVICE_SPECIAL_USE','RECEIVE_BOOT_COMPLETED','INTERNET'):
    assert 'android.permission.'+name in permissions
service=m.find('application/service'); assert service.get(ns+'exported')=='false' and service.get(ns+'stopWithTask')=='false' and service.get(ns+'foregroundServiceType')=='specialUse'
receiver=m.find('application/receiver'); assert receiver.get(ns+'exported')=='false' and any(x.get(ns+'name')=='android.intent.action.BOOT_COMPLETED' for x in receiver.findall('intent-filter/action'))
ET.parse(a/'res/drawable/ic_message_notification.xml')
s=(a/'java/in/vertexexam/connect/MessageMonitorService.kt').read_text(); act=(a/'java/in/vertexexam/connect/MainActivity.kt').read_text(); routes=(root/'backend/routes.php').read_text(); feed=(root/'backend/notifications.php').read_text()
for k in ['setSound(RingtoneManager.getDefaultUri','enableVibration(true)','IMPORTANCE_HIGH','START_STICKY','setOnlyAlertOnce(true)','/notifications?device=','/notifications/ack','setVisibility(Notification.VISIBILITY_PRIVATE)','FOREGROUND_SERVICE_TYPE_SPECIAL_USE','stillAllowed(token)','http.dispatcher.cancelAll()']:
    assert k in s,k
for k in ['Monitor.stop(context)','ActivityResultContracts.RequestPermission','onNewIntent','/chats/$notificationChat/messages','Monitor.test(context)','Monitor.batterySettings(context)']: assert k in act,k
assert 'firebase' not in (root/'android/app/build.gradle.kts').read_text().lower()
for line in routes.splitlines():
    if "Route::get('/notifications'" in line or "Route::post('/notifications/ack'" in line:
        assert '$auth($r)' in line and "$operatorSettings($r,$settings())['numbers']" in line and 'no-store' in line
assert 'whereNotExists' in feed and 'whereIn(\'c.sender\',$senders)' in feed and 'insertOrIgnore' in feed
print('PASS manifest, permissions, native channel, service lifecycle wiring, deep-link and auth-scope static checks; no Firebase dependency.')
# Model the SQL predicate and device receipt behavior with a portable SQLite fixture.
c=sqlite3.connect(':memory:')
c.executescript('''CREATE TABLE chats(id INT PRIMARY KEY,sender TEXT,last_read_id INT);CREATE TABLE messages(id INT PRIMARY KEY,chat_id INT,direction TEXT,sent_at INT);CREATE TABLE receipts(device_id INT,message_id INT,PRIMARY KEY(device_id,message_id));INSERT INTO chats VALUES(1,'A',0),(2,'B',0);INSERT INTO messages VALUES(1,1,'in',100),(2,1,'in',900),(3,1,'out',1000),(4,2,'in',1000),(5,1,'in',1000),(7,1,'in',1000);''')
def fetch(device=1,sender='A',floor=3,now=1000):
    return [r[0] for r in c.execute('''SELECT m.id FROM messages m JOIN chats c ON c.id=m.chat_id WHERE m.direction='in' AND c.sender=? AND (m.id>? OR (m.sent_at>=? AND m.id>c.last_read_id)) AND NOT EXISTS(SELECT 1 FROM receipts n WHERE n.device_id=? AND n.message_id=m.id) ORDER BY m.id LIMIT 50''',(sender,floor,now-300,device))]
assert fetch()==[2,5,7] # only recent unread overlap and inbound after baseline, no unauthorized sender
for i in (2,5,7,7):c.execute('INSERT OR IGNORE INTO receipts VALUES(1,?)',(i,))
assert fetch()==[] and fetch(2)==[2,5,7] # duplicate ack, device isolation
c.execute("INSERT INTO messages VALUES(6,1,'in',500)")
assert fetch()==[6] # late commit below a higher already acknowledged ID is not lost
assert fetch(sender='B')==[4]
for i in range(8,68):c.execute("INSERT INTO messages VALUES(?,1,'in',1000)",(i,))
page=fetch();assert len(page)==50
for i in page:c.execute('INSERT OR IGNORE INTO receipts VALUES(1,?)',(i,))
assert len(fetch())==11
print('PASS SQLite model: baseline, recent overlap, inbound-only, sender/device isolation, repeat ACK, late ID and >50 record pagination (not actual Laravel query execution).')
