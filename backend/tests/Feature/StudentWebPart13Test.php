<?php
namespace Tests\Feature;
use App\Models\{Role,StudentNotification,User};
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
final class StudentWebPart13Test extends TestCase {
    use RefreshDatabase;
    private function student(string $phone):User {
        $student=User::create(['name'=>'Student Web','phone_e164'=>$phone,'status'=>'active','phone_verified_at'=>now()]);
        $this->completeStudentAddress($student);
        return $student;
    }
    public function test_public_site_and_student_page_are_served_from_same_laravel_origin():void {
        $this->get('/')->assertOk()->assertSee('Vertex Exam');
        $this->get('/student')->assertOk()->assertHeader('content-type','text/html; charset=UTF-8');
        $this->assertStringContainsString('Student Workspace',file_get_contents(public_path('student.html')));
        $this->get('/admin')->assertOk()->assertHeader('content-type','text/html; charset=UTF-8');
        $adminHtml=file_get_contents(public_path('admin.html'));
        $adminScript=file_get_contents(public_path('assets/admin-panel.js'));
        $this->assertStringContainsString('Advanced Admin Console',$adminHtml);
        $this->assertStringNotContainsString('Laravel API URL',$adminHtml);
        $this->assertStringNotContainsString('name="api"',$adminHtml);
        $this->assertStringContainsString('automaticApiBase()',$adminScript);
        $this->assertStringNotContainsString("d.get('api')",$adminScript);
        foreach(['/about','/features','/exams','/pricing','/contact','/help','/privacy','/terms',
            '/refunds','/cancellation','/delivery','/grievance','/data-rights','/gsm'] as $path){
            $this->get($path)->assertOk();
        }
        $this->get('/gsm/register')->assertOk()->assertHeader('content-type','text/html; charset=UTF-8');
        $this->assertStringContainsString('gsmApp',file_get_contents(public_path('gsm/register.html')));
        $this->get('/not-a-real-page')->assertNotFound();
    }
    public function test_public_contact_requires_valid_fields_without_auth():void {
        $this->postJson('/api/v1/public/contact',['name'=>'A','message'=>'too short'])->assertUnprocessable();
        $this->postJson('/api/v1/public/contact',['name'=>'Test Sender','message'=>'Please contact me about available exam preparation.'])->assertUnprocessable();
        $this->postJson('/api/v1/public/contact',['name'=>'Test Sender','email'=>'sender@example.com',
            'message'=>'Please contact me about available exam preparation.',
            'category'=>'general','privacy_notice_acknowledged'=>true])->assertCreated()->assertJsonPath('data.status','received');
         $this->assertSame(1,DB::table('public_contact_inquiries')->count());
        $this->assertNotNull(DB::table('public_contact_inquiries')->first()->privacy_notice_acknowledged_at);
    }
    public function test_private_notifications_are_scoped_and_support_receipt_is_persisted():void {
        $a=$this->student('+919850000200');$b=$this->student('+919850000201');
        Sanctum::actingAs($a,['student']);
        $response=$this->postJson('/api/v1/student/support/tickets',[
            'subject'=>'Live test error','description'=>'The examination UI did not allow me to resume.'
        ])->assertCreated();
        $this->assertSame(1,StudentNotification::where('user_id',$a->id)->count());
        $id=StudentNotification::where('user_id',$a->id)->firstOrFail()->id;
        $this->getJson('/api/v1/student/notifications')->assertOk()->assertJsonCount(1,'data.data');
        Sanctum::actingAs($b,['student']);
        $this->getJson('/api/v1/student/notifications')->assertOk()->assertJsonCount(0,'data.data');
        $this->postJson('/api/v1/student/notifications/'.$id.'/read')->assertNotFound();
        Sanctum::actingAs($a,['student']);
        $this->postJson('/api/v1/student/notifications/'.$id.'/read')->assertOk();
        $this->assertNotNull(StudentNotification::findOrFail($id)->read_at);
    }
    public function test_student_cannot_open_admin_inquiry_inbox():void {
        $this->getJson('/api/v1/admin/contact-inquiries')->assertUnauthorized();
        $student=$this->student('+919850000202');Sanctum::actingAs($student,['student']);
        $this->getJson('/api/v1/admin/contact-inquiries')->assertForbidden();
    }
    public function test_authorized_staff_can_read_and_manage_inquiries():void {
        $this->seed(RolePermissionSeeder::class);
        $admin=$this->student('+919850000203');$admin->roles()->attach(Role::where('slug','super_admin')->firstOrFail());
        Sanctum::actingAs($admin,['admin']);
        $id=DB::table('public_contact_inquiries')->insertGetId(['name'=>'Person','email'=>'test@example.com',
            'message'=>'An inquiry regarding my examination test.', 'status'=>'new','created_at'=>now(),'updated_at'=>now()]);
        $this->getJson('/api/v1/admin/contact-inquiries')->assertOk()->assertJsonCount(1,'data.data');
        $this->patchJson('/api/v1/admin/contact-inquiries/'.$id,['status'=>'resolved'])->assertOk()->assertJsonPath('data.status','resolved');
    }
}
