<?php

namespace Tests\Feature\Auth;

use App\Jobs\DeliverRegistrationOtp;
use App\Models\Partner;
use App\Models\RegistrationVerification;
use App\Models\TaxonomyExam;
use App\Models\User;
use App\Services\PartnerPricingService;
use App\Services\Payments\CoinWalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered_with_exam_and_legal_links(): void
    {
        $exam = $this->createExam();

        $response = $this->get('/register');

        $response->assertOk();
        $response->assertSee('Create your Vertex Exam account');
        $response->assertSee('Select your target exam');
        $response->assertSee('<option value="" disabled hidden selected>Select your target exam</option>', false);
        $response->assertSee($exam->name);
        $response->assertSee(route('legal.terms'));
        $response->assertSee(route('legal.privacy'));
    }

    public function test_registration_starts_otp_flow_and_falls_back_to_email_when_whatsapp_fails(): void
    {
        Mail::fake();
        Queue::fake();
        $exam = $this->createExam();

        $response = $this->post('/register', [
            'name' => 'Test User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'test@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => '1',
        ]);

        $verification = RegistrationVerification::query()->latest('id')->first();

        $response->assertRedirect(route('register.verify', $verification->public_token));
        $response->assertSessionHas('status', 'OTP delivery started. WhatsApp is checked first, then email fallback is used if needed.');

        $this->assertSame('queued', $verification->delivery_status);
        $this->assertNull($verification->delivery_channel);
        $this->assertNull($verification->delivery_destination);
        $this->assertSame('+91', $verification->phone_country_code);
        $this->assertNull($verification->otp_hash);
        $this->assertNull($verification->otp_expires_at);

        Mail::assertNothingSent();
        Queue::assertPushed(DeliverRegistrationOtp::class, 1);
    }

    public function test_verified_otp_creates_user_and_authenticates_them(): void
    {
        Mail::fake();
        Queue::fake();
        config()->set('vini.credits.default_free', 25);
        $exam = $this->createExam();

        $this->post('/register', [
            'name' => 'Test User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'test@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => '1',
        ]);

        $verification = RegistrationVerification::query()->latest('id')->first();
        $verification->forceFill([
            'delivery_status' => 'sent_email',
            'otp_hash' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $response = $this->post(route('register.verify', $verification->public_token), [
            'otp' => '123456',
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'phone' => '9876543210',
            'phone_country_code' => '+91',
            'selected_exam_id' => $exam->id,
            'vini_credits' => 0,
        ]);
        $user = User::query()->where('email', 'test@example.com')->firstOrFail();
        $this->assertSame(0, app(CoinWalletService::class)->balanceFor($user));
        $this->assertSame('verified', $verification->fresh()->status);
    }

    public function test_partner_referral_code_can_be_entered_during_web_registration(): void
    {
        Mail::fake();
        Queue::fake();
        $exam = $this->createExam();
        $partner = Partner::query()->create([
            'partner_uid' => 'VEX-PART-100001',
            'name' => 'Portal Partner',
            'email' => 'partner@example.com',
            'phone_country_code' => '+91',
            'phone' => '9000000001',
            'normalized_phone' => '919000000001',
            'password' => 'Password@123',
            'referral_code' => 'PARTNER9',
            'status' => 'approved',
        ]);

        $this->post('/register', [
            'name' => 'Test User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'test@example.com',
            'referral_code' => $partner->referral_code,
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => '1',
        ]);

        $verification = RegistrationVerification::query()->latest('id')->firstOrFail();
        $verification->forceFill([
            'delivery_status' => 'sent_email',
            'otp_hash' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->post(route('register.verify', $verification->public_token), [
            'otp' => '123456',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
            'referred_by_code' => null,
        ]);
        $this->assertDatabaseHas('partner_referred_users', [
            'partner_id' => $partner->id,
            'referral_code' => $partner->referral_code,
        ]);
    }

    public function test_blank_web_referral_code_falls_back_to_vertex33(): void
    {
        Mail::fake();
        Queue::fake();
        $exam = $this->createExam();
        $partner = Partner::query()->create([
            'partner_uid' => 'VEX-PART-100004',
            'name' => 'Vertex Default Partner',
            'email' => 'vertex33-partner@example.com',
            'phone_country_code' => '+91',
            'phone' => '9000000004',
            'normalized_phone' => '919000000004',
            'password' => 'Password@123',
            'referral_code' => 'VERTEX33',
            'status' => 'approved',
        ]);

        $this->post('/register', [
            'name' => 'Fallback User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543220',
            'email' => 'fallback@example.com',
            'referral_code' => '',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => '1',
        ]);

        $verification = RegistrationVerification::query()->latest('id')->firstOrFail();
        $this->assertSame('VERTEX33', $verification->referral_code);

        $verification->forceFill([
            'delivery_status' => 'sent_email',
            'otp_hash' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->post(route('register.verify', $verification->public_token), [
            'otp' => '123456',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertDatabaseHas('partner_referred_users', [
            'partner_id' => $partner->id,
            'referral_code' => 'VERTEX33',
        ]);
    }

    public function test_pending_partner_referral_code_is_accepted_but_pricing_stays_inactive_until_approval(): void
    {
        Mail::fake();
        Queue::fake();
        $exam = $this->createExam();
        $partner = Partner::query()->create([
            'partner_uid' => 'VEX-PART-100003',
            'name' => 'Pending Partner',
            'email' => 'pending-partner@example.com',
            'phone_country_code' => '+91',
            'phone' => '9000000003',
            'normalized_phone' => '919000000003',
            'password' => 'Password@123',
            'referral_code' => 'PENDING9',
            'status' => 'pending_admin_review',
        ]);

        $this->post('/register', [
            'name' => 'Test User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543211',
            'email' => 'pending-student@example.com',
            'referral_code' => $partner->referral_code,
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => '1',
        ]);

        $verification = RegistrationVerification::query()->latest('id')->firstOrFail();
        $verification->forceFill([
            'delivery_status' => 'sent_email',
            'otp_hash' => Hash::make('123456'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->post(route('register.verify', $verification->public_token), [
            'otp' => '123456',
        ])->assertRedirect(route('dashboard', absolute: false));

        $user = User::query()->where('email', 'pending-student@example.com')->firstOrFail();

        $this->assertDatabaseHas('partner_referred_users', [
            'partner_id' => $partner->id,
            'user_id' => $user->id,
            'referral_code' => $partner->referral_code,
        ]);

        $pricingState = app(PartnerPricingService::class)->pricingStateForUser($user->fresh());

        $this->assertFalse($pricingState['active']);
        $this->assertSame('default_discount', $pricingState['source']);
    }

    public function test_resend_is_blocked_until_cooldown_ends(): void
    {
        Mail::fake();
        Queue::fake();
        $exam = $this->createExam();

        $this->post('/register', [
            'name' => 'Test User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'test@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => '1',
        ]);

        $verification = RegistrationVerification::query()->latest('id')->first();

        $response = $this->post(route('register.resend', $verification->public_token));

        $response->assertSessionHasErrors('otp');
        $this->assertStringContainsString(
            'Please wait',
            session('errors')->get('otp')[0]
        );
    }

    public function test_registration_rejects_a_phone_number_that_is_already_registered(): void
    {
        Mail::fake();
        $exam = $this->createExam();
        User::query()->create([
            'name' => 'Existing Student',
            'email' => 'existing@example.com',
            'phone' => '9876543210',
            'phone_country_code' => '+91',
            'password' => 'Password@123',
        ]);

        $response = $this->from('/register')->post('/register', [
            'name' => 'Test User',
            'selected_exam_id' => $exam->id,
            'phone' => '+91 9876543210',
            'email' => 'test@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => '1',
        ]);

        $response->assertRedirect('/register');
        $response->assertSessionHasErrors('phone');
        $this->assertDatabaseCount('registration_verifications', 0);
        Mail::assertNothingSent();
    }

    protected function createExam(): TaxonomyExam
    {
        return TaxonomyExam::query()->create([
            'name' => 'SSC CGL',
            'slug' => 'ssc-cgl',
            'is_active' => true,
        ]);
    }
}
