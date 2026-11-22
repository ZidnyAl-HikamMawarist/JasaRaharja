<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'username' => 'admin',
            'password' => 'StrongPass2026!',
        ]);
    }

    public function test_security_headers_are_present_on_public_and_admin_responses(): void
    {
        $public = $this->get('/');
        $public->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $admin = $this->actingAs($this->admin())->get('/admin');
        $admin->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_admin_idle_session_timeout_logs_out_expired_session(): void
    {
        $admin = $this->admin();
        $lifetime = (int) config('session.lifetime', 120);

        $this->actingAs($admin)
            ->withSession(['last_activity' => now()->subMinutes($lifetime + 5)->toDateTimeString()])
            ->get('/admin')
            ->assertRedirect(route('login'))
            ->assertSessionHas('error');

        $this->assertGuest();
    }

    public function test_admin_active_session_within_timeout_remains_authenticated(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->withSession(['last_activity' => now()->subMinutes(10)->toDateTimeString()])
            ->get('/admin')
            ->assertOk();

        $this->assertAuthenticatedAs($admin);
    }

    public function test_secondary_account_cannot_login_or_access_admin(): void
    {
        $primary = $this->admin();
        $secondary = User::factory()->create([
            'username' => 'staff2',
            'password' => 'StaffPass2026!',
        ]);

        $this->post('/login', [
            'login' => 'staff2',
            'password' => 'StaffPass2026!',
        ])->assertSessionHasErrors('login');

        $this->assertGuest();
        $this->assertNull($secondary->fresh()->last_login_at);

        $this->actingAs($secondary)
            ->get('/admin')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNotNull($primary);
    }

    public function test_stored_xss_in_article_content_is_sanitized_on_save_and_render(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post('/admin/berita', [
                'title' => 'Berita Uji Keamanan XSS',
                'content' => '<p>Konten resmi Jasa Raharja Tasikmalaya.</p><script>alert("xss")</script><img src="x" onerror="alert(1)">',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.berita.index'));

        $article = Article::where('title', 'Berita Uji Keamanan XSS')->firstOrFail();
        $this->assertStringNotContainsString('<script', $article->content);
        $this->assertStringNotContainsString('onerror', $article->content);
        $this->assertStringContainsString('<p>Konten resmi Jasa Raharja Tasikmalaya.</p>', $article->content);

        // Even if raw unsanitized HTML already existed in DB, public render must still sanitize it.
        $article->update([
            'content' => '<p>Konten lama aman.</p><script>window.pwned=1</script><a href="javascript:alert(9)">Link</a>',
        ]);

        $this->get('/berita/'.$article->slug)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('public/ArticleShow')
                ->where('article.content', fn (string $html) => ! str_contains($html, '<script') && ! str_contains($html, 'javascript:') && str_contains($html, 'Konten lama aman.'))
            );
    }

    public function test_settings_reject_unsafe_maps_embed_and_cta_urls(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/pengaturan', [
                'kontak_maps_embed' => 'javascript:alert(1)',
                'hero_cta_utama_url' => 'javascript:alert(2)',
                'hero_cta_kedua_url' => '//evil.example/redirect',
            ])
            ->assertSessionHasErrors([
                'kontak_maps_embed',
                'hero_cta_utama_url',
                'hero_cta_kedua_url',
            ]);

        $this->actingAs($admin)
            ->put('/admin/pengaturan', [
                'kontak_maps_embed' => 'https://www.google.com/maps/embed?pb=!1m18!1m12',
                'hero_cta_utama_url' => '#alur-santunan',
                'hero_cta_kedua_url' => '/kontak',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('https://www.google.com/maps/embed?pb=!1m18!1m12', Setting::text('kontak_maps_embed'));
    }

    public function test_track_visitor_ignores_404_and_untrusted_proxy_spoofing(): void
    {
        // 404 must not be logged
        $this->get('/halaman-tidak-ada-404')->assertNotFound();
        $this->assertSame(0, VisitorLog::count());

        // Untrusted remote IP trying to spoof CF-Connecting-IP / X-Forwarded-For
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])
            ->withHeaders([
                'CF-Connecting-IP' => '1.2.3.4',
                'X-Forwarded-For' => '5.6.7.8',
                'CF-IPCountry' => 'XX',
            ])
            ->get('/kontak')
            ->assertOk();

        $this->assertDatabaseHas('visitor_logs', [
            'ip_address' => '203.0.113.50',
            'url' => '/kontak',
            'country' => 'ID',
        ]);
        $this->assertDatabaseMissing('visitor_logs', ['ip_address' => '1.2.3.4']);

        // Invalid IP header from trusted proxy falls back safely to request IP
        $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['CF-Connecting-IP' => 'not-an-ip<script>'])
            ->get('/galeri')
            ->assertOk();

        $this->assertDatabaseHas('visitor_logs', [
            'ip_address' => '127.0.0.1',
            'url' => '/galeri',
        ]);
    }

    public function test_login_page_does_not_expose_hardcoded_credentials_and_public_hides_raw_settings(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('JasaRaharja2026!');

        Setting::put(['pdf_pejabat' => 'Kepala Rahasia Internal']);

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('settings')
            );
    }

    public function test_password_change_requires_current_password_and_regenerates_session(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put('/admin/pengaturan/profil', [
                'name' => $admin->name,
                'username' => $admin->username,
                'email' => $admin->email,
                'current_password' => 'WrongPassword!',
                'password' => 'NewStrongPass2026!',
                'password_confirmation' => 'NewStrongPass2026!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($admin)
            ->startSession();
        $oldSessionId = session()->getId();

        $this->actingAs($admin)
            ->put('/admin/pengaturan/profil', [
                'name' => $admin->name,
                'username' => $admin->username,
                'email' => $admin->email,
                'current_password' => 'StrongPass2026!',
                'password' => 'NewStrongPass2026!',
                'password_confirmation' => 'NewStrongPass2026!',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertTrue(Hash::check('NewStrongPass2026!', $admin->fresh()->password));
    }

    public function test_visitor_index_rejects_malformed_array_query_instead_of_500(): void
    {
        $this->actingAs($this->admin())
            ->get('/admin/pengunjung?q[]=evil')
            ->assertStatus(302)
            ->assertSessionHasErrors('q');
    }
}
