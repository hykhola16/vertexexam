<?php
namespace App\Console\Commands;
use App\Domain\Auth\PhoneNormalizer;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditWriter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
final class GrantExamContentRole extends Command {
    protected $signature='vertex:admin:grant-exam-role {phone : Existing verified mobile number} {--yes : Confirm the local shell-only action}';
    protected $description='Grant an existing verified account the exam content manager role (trusted server shell only)';
    public function handle(AuditWriter $audit):int {
        try{$phone=PhoneNormalizer::indianMobile((string)$this->argument('phone'));}
        catch(\InvalidArgumentException){$this->error('A valid Indian mobile number is required.');return self::FAILURE;}
        $user=User::where('phone_e164',$phone)->where('status','active')->whereNotNull('phone_verified_at')->first();
        if(!$user){$this->error('Verified active account not found. No changes made.');return self::FAILURE;}
        if(!$this->option('yes')&&!$this->confirm('Grant content_manager role to account #'.$user->id.' ('.$user->name.')?',false)){
            $this->warn('Cancelled.');return self::FAILURE;
        }
        $role=Role::where('slug','content_manager')->first();
        if(!$role){$this->error('Run php artisan db:seed --class=RolePermissionSeeder first.');return self::FAILURE;}
        DB::transaction(function()use($user,$role,$audit){
            $user->roles()->syncWithoutDetaching([$role->id]);
            $audit->record(null,'admin.role.granted_by_trusted_cli','user',(string)$user->id,['role'=>'content_manager']);
        });
        $this->info('Role granted. Ask the administrator to log in again to receive an admin-ability token.');
        return self::SUCCESS;
    }
}
