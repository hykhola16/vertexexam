<?php
require __DIR__.'/../backend/sync.php';require __DIR__.'/../backend/reliability.php';
function eq($a,$b,$label){if($a!==$b)throw new RuntimeException($label.' failed: '.json_encode($a));echo "PASS $label\n";}
eq(vcSyncList(['data'=>[],'logs'=>[['id'=>'x']]],['data','logs']),[['id'=>'x']],'empty envelope fallback');
eq(vcStatus('read','accepted'),'read','read survives late accepted');eq(vcStatus('delivered','failed'),'delivered','delivered survives late failure');eq(vcStatus('sending','unknown'),'unknown','ambiguous outcome visible');eq(vcStatus('failed','delivered'),'delivered','delivery resolves failure');
eq(vcFingerprint('inbound',['b'=>2,'a'=>1]),vcFingerprint('inbound',['a'=>1,'b'=>2]),'canonical replay fingerprint');eq(vcFingerprint('inbound',['a'=>1])===vcFingerprint('outbound',['a'=>1]),false,'direction isolates events');eq(vcRender('Hello {{1}} and {{2}}',['body_1'=>['text'=>'Sir'],'body_2'=>['value'=>'Village']],'body'),'Hello Sir and Village','template rendering');eq(vcRender('Hello {{1}}',[],'body'),'Hello {{1}}','unresolved value visible');eq(vcId(str_repeat('a',192)),null,'oversize provider ID rejected');
