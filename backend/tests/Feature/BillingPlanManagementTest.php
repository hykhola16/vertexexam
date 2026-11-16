<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BillingPlanSeeder;
use Database\Seeders\RolePermissionSeeder;
use App\Services\Billing\BillingCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class BillingPlanManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = $this->user('Billing Administrator', '+919822220001');
        $this->admin->roles()->attach(Role::where('slug', 'super_admin')->firstOrFail());
        $this->student = $this->user('Billing Student', '+919822220002');
        $this->completeStudentAddress($this->student);
        Sanctum::actingAs($this->admin, ['admin']);
    }

    private function user(string $name, string $phone): User
    {
        return User::create(['name'=>$name,'phone_e164'=>$phone,'status'=>'active','phone_verified_at'=>now()]);
    }

    private function payload(array $changes = []): array
    {
        return $changes + [
            'name'=>'Quarterly Premium','slug'=>'quarterly','duration_days'=>90,
            'web_price_paise'=>24900,'play_product_id'=>'premium_quarterly',
            'play_base_plan_id'=>'quarterly-auto','active'=>false,
            'reason'=>'Approved billing catalog test change','confirmed'=>true,
        ];
    }

    public function test_admin_can_create_edit_list_and_delete_an_unused_plan_with_audit(): void
    {
        $created=$this->postJson('/api/v1/admin/billing/plans',$this->payload())
            ->assertCreated()->assertJsonPath('data.status','inactive')
            ->assertJsonPath('data.android_client_supported',false)->json('data');
        $this->assertSame(1,$created['revision']);
        $this->assertDatabaseHas('audit_logs',['action'=>'billing.plan.created','entity_id'=>(string)$created['id']]);

        $this->postJson('/api/v1/admin/billing/plans',$this->payload(['play_product_id'=>'another_product']))
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson('/api/v1/admin/billing/plans',$this->payload(['slug'=>'quarterly_two']))
            ->assertUnprocessable()->assertJsonValidationErrors('play_product_id');
        $this->postJson('/api/v1/admin/billing/plans',$this->payload(['slug'=>'bad-plan','play_product_id'=>'bad-plan','play_base_plan_id'=>'']))
            ->assertUnprocessable()->assertJsonValidationErrors(['play_product_id','play_base_plan_id']);

        $updated=$this->patchJson('/api/v1/admin/billing/plans/quarterly',$this->payload([
            'name'=>'Quarterly Premium Plus','web_price_paise'=>27900,'active'=>true,
            'expected_revision'=>1,
        ]))->assertOk()->assertJsonPath('data.status','active')->json('data');
        $this->assertSame(2,$updated['revision']);
        $this->getJson('/api/v1/admin/billing/plans')->assertOk()
            ->assertJsonPath('data.0.name','Quarterly Premium Plus');

        $this->deleteJson('/api/v1/admin/billing/plans/quarterly',[
            'expected_revision'=>2,'reason'=>'Unused test plan is no longer required','confirmed'=>true,
        ])->assertOk()->assertJsonPath('data.deleted',true);
        $this->assertDatabaseMissing('billing_plans',['slug'=>'quarterly']);
        $this->assertDatabaseHas('audit_logs',['action'=>'billing.plan.updated','entity_id'=>(string)$created['id']]);
        $this->assertDatabaseHas('audit_logs',['action'=>'billing.plan.deleted','entity_id'=>(string)$created['id']]);
    }

    public function test_used_plan_identity_is_locked_and_archive_preserves_orders_purchases_and_entitlement(): void
    {
        $plan=$this->postJson('/api/v1/admin/billing/plans',$this->payload(['active'=>true]))->assertCreated()->json('data');
        $order=(string)Str::uuid();
        DB::table('billing_orders')->insert(['id'=>$order,'user_id'=>$this->student->id,'billing_plan_id'=>$plan['id'],
            'provider'=>'cashfree','amount_paise'=>24900,'currency'=>'INR','status'=>'paid','created_at'=>now(),'updated_at'=>now()]);
        DB::table('billing_purchases')->insert(['user_id'=>$this->student->id,'billing_plan_id'=>$plan['id'],
            'provider'=>'cashfree','provider_ref_hash'=>hash('sha256','quarterly-paid-reference'),'billing_order_id'=>$order,
            'status'=>'active','starts_at'=>now(),'expires_at'=>now()->addDays(90),'last_verified_at'=>now(),
            'created_at'=>now(),'updated_at'=>now()]);

        $this->patchJson('/api/v1/admin/billing/plans/quarterly',[
            'duration_days'=>120,'expected_revision'=>1,'reason'=>'Unsafe identity change must be blocked','confirmed'=>true,
        ])->assertUnprocessable()->assertJsonValidationErrors('duration_days');
        $updated=$this->patchJson('/api/v1/admin/billing/plans/quarterly',[
            'name'=>'Quarterly Premium Updated','web_price_paise'=>29900,'active'=>false,
            'expected_revision'=>1,'reason'=>'Future website orders use approved new price','confirmed'=>true,
        ])->assertOk()->json('data');
        $this->assertSame(2,$updated['revision']);

        $this->postJson('/api/v1/admin/billing/plans/quarterly/archive',[
            'expected_revision'=>2,'reason'=>'Retire plan without changing existing access','confirmed'=>true,
        ])->assertOk()->assertJsonPath('data.status','archived');
        $this->deleteJson('/api/v1/admin/billing/plans/quarterly',[
            'expected_revision'=>3,'reason'=>'Used plan deletion must remain blocked','confirmed'=>true,
        ])->assertUnprocessable();
        $this->assertDatabaseHas('billing_orders',['id'=>$order,'status'=>'paid']);
        $this->assertDatabaseHas('billing_purchases',['billing_plan_id'=>$plan['id'],'status'=>'active']);
        $this->assertDatabaseHas('billing_plans',['id'=>$plan['id'],'active'=>false]);
        $this->assertDatabaseHas('audit_logs',['action'=>'billing.plan.archived','entity_id'=>(string)$plan['id']]);
        $this->assertNotNull(app(BillingCatalog::class)->byProduct('premium_quarterly'));

        Sanctum::actingAs($this->student,['student']);
        $this->getJson('/api/v1/billing/plans')->assertOk()->assertJsonMissing(['slug'=>'quarterly']);
        $this->getJson('/api/v1/billing/entitlement')->assertOk()->assertJsonPath('data.premium',true);
    }

    public function test_compiled_products_are_protected_and_inactive_plans_remain_visible_to_admin(): void
    {
        $this->seed(BillingPlanSeeder::class);
        $monthly=DB::table('billing_plans')->where('slug','monthly')->first();
        $this->patchJson('/api/v1/admin/billing/plans/monthly',[
            'active'=>false,'expected_revision'=>1,'reason'=>'Temporarily pause new monthly sales','confirmed'=>true,
        ])->assertOk()->assertJsonPath('data.status','inactive')->assertJsonPath('data.android_client_supported',true);
        $this->getJson('/api/v1/admin/billing/plans')->assertOk()->assertJsonFragment(['slug'=>'monthly','status'=>'inactive']);
        $this->deleteJson('/api/v1/admin/billing/plans/monthly',[
            'expected_revision'=>2,'reason'=>'Compiled plans must never hard delete','confirmed'=>true,
        ])->assertUnprocessable();
        $this->assertDatabaseHas('billing_plans',['id'=>$monthly->id,'slug'=>'monthly']);
    }

    public function test_billing_manage_permission_and_confirmation_are_required(): void
    {
        $finance=$this->user('Finance Reader', '+919822220003');
        $finance->roles()->attach(Role::where('slug','finance')->firstOrFail());
        Sanctum::actingAs($finance,['admin']);
        $this->getJson('/api/v1/admin/billing/plans')->assertOk();
        $this->postJson('/api/v1/admin/billing/plans',$this->payload())->assertForbidden();

        Sanctum::actingAs($this->admin,['admin']);
        $payload=$this->payload();unset($payload['confirmed']);
        $this->postJson('/api/v1/admin/billing/plans',$payload)
            ->assertUnprocessable()->assertJsonValidationErrors('confirmed');
    }
}
