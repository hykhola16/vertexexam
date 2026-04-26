<?php

namespace Tests\Feature\Admin;

use App\Mail\AdminOutboundMessageMail;
use App\Models\AdminMailMessage;
use App\Models\AdminMailThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminMailControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_mail_desk(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.mail.index'));

        $response->assertOk();
        $response->assertSeeText('Mail desk');
        $response->assertSeeText('Compose Mail');
        $response->assertSeeText('Inbox');
        $response->assertSeeText('Reply');
    }

    public function test_admin_can_compose_mail_to_filtered_students(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $trial = User::factory()->create([
            'role' => 'student',
            'plan_type' => 'trial',
            'status' => 'active',
            'email' => 'trial@example.com',
        ]);

        User::factory()->create([
            'role' => 'student',
            'plan_type' => 'free',
            'status' => 'blocked',
            'email' => 'free@example.com',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.mail.store'), [
            'subject' => 'Trial Update',
            'body' => 'Your next practice pack is ready.',
            'audience_plan_types' => ['trial'],
            'audience_statuses' => ['active'],
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status', 'Mail compose finished. Sent 1, failed 0.');

        $thread = AdminMailThread::query()->first();
        $this->assertNotNull($thread);
        $this->assertSame('trial@example.com', $thread->recipient_email);
        $this->assertSame('Trial Update', $thread->subject);

        $message = AdminMailMessage::query()->first();
        $this->assertNotNull($message);
        $this->assertSame('sent', $message->status);
        $this->assertSame($trial->id, $message->recipient_user_id);

        Mail::assertSent(AdminOutboundMessageMail::class, function (AdminOutboundMessageMail $mail) use ($trial) {
            return $mail->hasTo($trial->email) && $mail->subjectLine === 'Trial Update';
        });
    }

    public function test_admin_can_reply_to_existing_thread(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $student = User::factory()->create([
            'role' => 'student',
            'status' => 'active',
            'email' => 'student@example.com',
        ]);

        $thread = AdminMailThread::query()->create([
            'recipient_user_id' => $student->id,
            'created_by_admin_id' => $admin->id,
            'recipient_name' => $student->name,
            'recipient_email' => $student->email,
            'subject' => 'Welcome',
            'status' => 'active',
            'sync_status' => 'local_only',
            'last_direction' => 'outgoing',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.mail.reply', $thread), [
            'body' => 'Thanks for reaching out.',
        ]);

        $response->assertRedirect(route('admin.mail.index', ['thread' => $thread->id]));
        $response->assertSessionHas('status', 'Reply sent successfully.');

        $reply = $thread->messages()->latest()->first();
        $this->assertSame('sent', $reply->status);
        $this->assertStringStartsWith('Re: ', $reply->subject);

        Mail::assertSent(AdminOutboundMessageMail::class, function (AdminOutboundMessageMail $mail) use ($student) {
            return $mail->hasTo($student->email);
        });
    }
}
