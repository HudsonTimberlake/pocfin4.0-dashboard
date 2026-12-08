<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The idle lock, the response headers, admin pages, and what happens when the API is down. */
class SecurityTest extends TestCase
{
    public function test_pages_are_never_cached_or_framed(): void
    {
        $response = $this->get('/sign-in')->assertOk();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("script-src 'self'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('unsafe-eval', $response->headers->get('Content-Security-Policy'));
    }

    public function test_it_can_be_installed_as_a_desktop_app_from_sign_in(): void
    {
        $this->get('/sign-in')->assertOk()
            ->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)
            ->assertSee('<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">', false);

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/', $manifest['start_url']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertContains('maskable', array_column($manifest['icons'], 'purpose'));

        // The worker only meets install rules: it must never answer requests or keep money data.
        $worker = file_get_contents(public_path('sw.js'));
        $this->assertStringNotContainsString("'fetch'", $worker);
        $this->assertStringNotContainsString('caches.', $worker);
    }

    public function test_it_locks_after_fifteen_minutes_without_use(): void
    {
        $this->signedIn(session: ['last_activity' => time() - 16 * 60])->get('/budget')->assertRedirect('/lock');
        $this->assertTrue(session('locked'));
        $this->get('/lock')->assertOk()->assertSee('Locked while you were away');
    }

    public function test_unlocking_checks_the_password_with_the_api(): void
    {
        Http::fake(['api.test/api/user/password/check' => Http::sequence()
            ->push(['message' => 'x', 'errors' => ['password' => ['Your password is incorrect.']]], 422)
            ->push(null, 204)]);
        $this->signedIn(session: ['locked' => true])->from('/lock')->post('/lock', ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertTrue(session('locked'));

        $this->post('/lock', ['password' => 'right'])->assertRedirect('/');
        $this->assertNull(session('locked'));
    }

    public function test_admin_pages_are_404_for_everyone_else(): void
    {
        $this->signedIn()->get('/admin/users')->assertNotFound();
        $this->signedIn()->get('/admin/log')->assertNotFound();
        $this->signedIn()->get('/admin/habits')->assertNotFound();
    }

    public function test_admin_pages_lock_sooner(): void
    {
        $this->signedIn(['is_admin' => true], ['last_activity' => time() - 11 * 60])->get('/admin/users')->assertRedirect('/lock');
    }

    public function test_the_api_asking_for_the_admin_code_sends_them_to_it(): void
    {
        Http::fake(['api.test/api/admin/users*' => Http::response(['code' => 'admin_code_required'], 403)]);

        $this->signedIn(['is_admin' => true])->get('/admin/users')->assertRedirect('/code');
        $this->assertSame('admin', session('pending_code'));
    }

    public function test_a_calm_page_when_the_api_is_down(): void
    {
        Http::fake(['api.test/api/*' => Http::response('', 500)]);

        $this->signedIn()->get('/')->assertStatus(503)->assertSee('We can’t reach PocFin right now');
    }
}
