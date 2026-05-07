<?php

namespace Tests\Feature;

use App\Models\FooterPage;
use App\Models\User;
use App\Services\FooterPageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FooterSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_a_system_footer_page_and_public_route_renders_saved_html(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $termsPage = app(FooterPageService::class)->defaultPage('terms_and_conditions');
        $this->assertNotNull($termsPage);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.footer-section.index', ['page' => $termsPage->slug]))
            ->put(route('admin.footer-section.update', $termsPage), [
                'title' => 'Terms & Conditions',
                'slug' => $termsPage->slug,
                'nav_label' => 'Terms & Conditions',
                'footer_section' => 'legal',
                'show_in_footer' => '1',
                'sort_order' => 10,
                'html_content' => '<div class="policy-shell"><h2>Updated Terms Block</h2><p>Admin managed HTML.</p></div>',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.footer-section.index', ['page' => $termsPage->slug]));

        $this->assertDatabaseHas('footer_pages', [
            'key' => 'terms_and_conditions',
            'html_content' => '<div class="policy-shell"><h2>Updated Terms Block</h2><p>Admin managed HTML.</p></div>',
        ]);

        $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('Updated Terms Block', false)
            ->assertSee('Admin managed HTML.', false);
    }

    public function test_admin_can_create_custom_footer_sub_screen_and_it_appears_on_landing_page(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
        ]);

        $response = $this
            ->actingAs($admin)
            ->from(route('admin.footer-section.index', ['create' => 1]))
            ->post(route('admin.footer-section.store'), [
                'title' => 'Scholarship Policy',
                'slug' => 'scholarship-policy',
                'nav_label' => 'Scholarship Policy',
                'footer_section' => 'legal',
                'html_content' => '<div><h2>Scholarship Policy</h2><p>Custom footer page content.</p></div>',
                'show_in_footer' => '1',
                'is_active' => '1',
                'sort_order' => 40,
            ]);

        $page = FooterPage::query()->where('slug', 'scholarship-policy')->first();

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.footer-section.index', ['page' => 'scholarship-policy']));

        $this->assertNotNull($page);

        $this->get(route('footer-pages.show', $page))
            ->assertOk()
            ->assertSee('Scholarship Policy', false)
            ->assertSee('Custom footer page content.', false);

        $this->get('/')
            ->assertOk()
            ->assertSee('Scholarship Policy');
    }
}
