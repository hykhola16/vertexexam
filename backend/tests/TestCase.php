<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function completeStudentAddress(User $user): void
    {
        DB::table('gsm_student_addresses')->updateOrInsert(['user_id'=>$user->id],[
            'area'=>'other','district_id'=>null,'block_id'=>null,'village_group_id'=>null,
            'city'=>null,'sector'=>null,'other_state'=>'Test State','other_district'=>'Test District',
            'verified_at'=>null,'verified_by'=>null,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    protected function grantStudentPremium(User $user): void
    {
        DB::table('admin_premium_grants')->updateOrInsert(['user_id'=>$user->id,'status'=>'active'],[
            'starts_at'=>now()->subMinute(),'expires_at'=>now()->addYear(),
            'reason'=>'Automated feature-test entitlement','granted_by'=>null,
            'revoked_at'=>null,'revoked_by'=>null,'revocation_reason'=>null,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }
}
