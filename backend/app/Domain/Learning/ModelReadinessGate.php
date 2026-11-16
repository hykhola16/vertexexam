<?php
namespace App\Domain\Learning;

/** Verify evidence AND validation; data volume alone never promotes a model. */
final class ModelReadinessGate {
    public static function status(string $type,array $metrics,array $approval=[]):array {
        $rules=match($type){
            'bkt'=>['min_events'=>10000,'min_students'=>200,'max_log_loss'=>0.65,'max_drift'=>0.05],
            'irt1pl'=>['min_events'=>30000,'min_students'=>500,'max_log_loss'=>0.68,'max_drift'=>0.05],
            'irt2pl'=>['min_events'=>75000,'min_students'=>1000,'max_log_loss'=>0.65,'max_drift'=>0.04],
            'predictive'=>['min_events'=>2000,'min_students'=>500,'max_log_loss'=>0.70,'max_drift'=>0.05],
            default=>null,
        };
        if($rules===null)return ['state'=>'COLLECTING','reason'=>'unknown_model'];
        if(($metrics['events']??0)<$rules['min_events']||($metrics['students']??0)<$rules['min_students'])
            return ['state'=>'COLLECTING','reason'=>'minimum_data_not_met'];
        if(empty($metrics['held_out_validation_completed']))return ['state'=>'SHADOW','reason'=>'held_out_validation_pending'];
        foreach(['log_loss','drift'] as $k){
            $number=$metrics[$k]??null;
            if(!is_numeric($number)||!is_finite((float)$number)||$number<0||$number>$rules['max_'.$k])
                return ['state'=>'VALIDATING','reason'=>$k.'_quality_gate_failed'];
        }
        if(empty($metrics['fairness_pass'])||empty($metrics['stability_pass'])||empty($metrics['calibration_pass']))
            return ['state'=>'VALIDATING','reason'=>'safety_validation_pending'];
        if(empty($approval['signed_policy'])||empty($approval['automatic_promotion_preapproved']))
            return ['state'=>'ELIGIBLE','reason'=>'authorized_activation_policy_required'];
        return ['state'=>'ACTIVE','reason'=>'all_preapproved_gates_passed'];
    }
}
