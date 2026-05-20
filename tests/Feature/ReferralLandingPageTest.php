<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralLandingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'http://localhost');
        url()->forceRootUrl('http://localhost');
    }

    public function test_referral_landing_page_renders_for_valid_code(): void
    {
        $referrer = User::factory()->create([
            'name' => 'Harsh Kumar',
            'referral_code' => 'HARSH123',
        ]);

        $response = $this->get(route('referrals.show', ['referralCode' => $referrer->referral_code]));

        $response->assertOk();
        $response->assertSee('Register With This Code');
        $response->assertSee($referrer->referral_code);
        $response->assertSee(route('register', ['ref' => $referrer->referral_code]), false);
        $response->assertSee('refer-and-earn-poster.webp');
    }

    public function test_referral_landing_page_returns_not_found_for_unknown_code(): void
    {
        $this->get(route('referrals.show', ['referralCode' => 'UNKNOWN123']))
            ->assertNotFound();
    }
}
