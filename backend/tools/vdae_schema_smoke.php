<?php
/** Lightweight native-contract smoke checks that run WITHOUT Laravel/vendor. */
namespace Illuminate\Validation {
    class ValidationException extends \RuntimeException
    {
        public static function withMessages(array $messages): self
        {
            return new self(json_encode($messages, JSON_UNESCAPED_UNICODE));
        }
    }
}
namespace {
    require __DIR__.'/../app/Services/DynamicApp/ScreenSchema.php';
    $validator = new \App\Services\DynamicApp\ScreenSchema();
    $baseline = json_decode(file_get_contents(__DIR__.'/../resources/vdae/home_default.json'), true, 512, JSON_THROW_ON_ERROR);
    $cases = [];
    $check = function (string $name, callable $factory, bool $expectedValid) use ($baseline, $validator, &$cases): void {
        $doc = $factory($baseline);
        try {
            $validator->validate($doc);
            $isValid = true;
        } catch (\Illuminate\Validation\ValidationException $e) {
            $isValid = false;
        }
        $cases[$name] = $isValid === $expectedValid ? 'PASS' : 'FAIL';
    };
    $identity = fn($doc) => $doc;
    $check('bundled_home_contract', $identity, true);
    $check('unknown_root_field', function ($d) {$d['javascript']='run()'; return $d;}, false);
    $check('unknown_node_field', function ($d) {$d['layout']['children'][0]['html']='<script>'; return $d;}, false);
    $check('unsupported_route', function ($d) {$d['layout']['children'][3]['children'][0]['action']['route']='PLAYER'; return $d;}, false);
    $check('unsupported_action', function ($d) {$d['layout']['children'][3]['children'][0]['action']['type']='call_api'; return $d;}, false);
    $check('unknown_capability', function ($d) {$d['requiredCapabilities'][]='execute_dex.v1'; return $d;}, false);
    $check('duplicate_capability', function ($d) {$d['requiredCapabilities'][]='hero.v1'; return $d;}, false);
    $check('undeclared_action_capability', function ($d) {$d['requiredCapabilities']=array_values(array_diff($d['requiredCapabilities'],['navigate.v1'])); return $d;}, false);
    $check('duplicate_node_id', function ($d) {$d['layout']['children'][1]['id']='welcome'; return $d;}, false);
    $check('required_native_slot_deleted', function ($d) {unset($d['layout']['children'][1]); $d['layout']['children']=array_values($d['layout']['children']); return $d;}, false);
    $check('duplicate_native_slot', function ($d) {$d['layout']['children'][4]['slot']='home_exam_picker'; return $d;}, false);
    $check('missing_native_capability', function ($d) {$d['requiredCapabilities']=array_values(array_diff($d['requiredCapabilities'],['native_slot.v1'])); return $d;}, false);
    $check('old_version_code', function ($d) {$d['minAppVersionCode']=35; return $d;}, false);
    $check('wrong_schema', function ($d) {$d['schemaVersion']=2; return $d;}, false);
    $check('bad_revision', function ($d) {$d['revision']=0; return $d;}, false);
    $check('long_text_utf16', function ($d) {$d['layout']['children'][0]['titleEn']=str_repeat('🚀', 100); return $d;}, false);
    $check('invalid_spacer', function ($d) {$d['requiredCapabilities'][]='spacer.v1'; $d['layout']['children'][]=['type'=>'spacer','id'=>'space1','heightDp'=>65]; return $d;}, false);
    $check('too_many_nodes', function ($d) {$d['requiredCapabilities'][]='divider.v1'; for ($i=0;$i<100;$i++) $d['layout']['children'][]=['type'=>'divider','id'=>'divider'.$i]; return $d;}, false);
    $check('too_deep_tree', function ($d) {$n=['type'=>'divider','id'=>'deep_final']; for ($i=8;$i>=1;$i--) $n=['type'=>'vertical_list','id'=>'deep'.$i,'children'=>[$n]]; $d['layout']['children'][]=$n; return $d;}, false);
    $check('blank_and_unknown_ids', function ($d) {$d['layout']['children'][0]['id']=''; return $d;}, false);
    $check('safe_spacer', function ($d) {$d['requiredCapabilities'][]='spacer.v1'; $d['layout']['children'][]=['type'=>'spacer','id'=>'space1','heightDp'=>32]; return $d;}, true);

    $passed = count(array_filter($cases, fn($x) => $x === 'PASS'));
    $result = ['contract' => 'Android SduiSchema HOME v1', 'passed' => $passed,
        'total' => count($cases), 'cases' => $cases,
        'status' => $passed === count($cases) ? 'PASS' : 'FAIL'];
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($passed === count($cases) ? 0 : 1);
}
