<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The admin pages: account-level support, and every change carries the admin's password. */
class AdminPagesTest extends TestCase
{
    private function admin(): static
    {
        return $this->signedIn(['is_admin' => true, 'name' => 'Hudson', 'email' => 'owner@example.com']);
    }

    private function fakeUser(): void
    {
        Http::fake([
            'api.test/api/dashboard/budgets' => Http::response(self::budgets()),
            'api.test/api/admin/users/9' => Http::response([
                'user' => ['id' => 9, 'name' => 'Sipho Dlamini', 'email' => 'sipho@example.com', 'joined_at' => '2026-10-31', 'verified' => false, 'plan' => 'premium', 'subscriber' => false, 'premium_budgets' => 1, 'budgets_count' => 1, 'app_platform' => 'ios', 'app_version' => '4.0.4', 'last_seen_at' => '2026-11-09T08:52:00+00:00', 'referral_code' => 'SIPHO7', 'invited_by' => ['id' => 1, 'name' => 'Hudson'], 'friends_invited' => 0, 'sessions' => 1],
                'subscription' => ['active' => false, 'until' => null, 'renews' => false, 'store' => null, 'product' => null, 'period' => null, 'synced_at' => null, 'covered_budget_ids' => [], 'months_paid' => 0, 'since' => null, 'data' => []],
                'budgets' => [['id' => 30, 'name' => 'Sipho’s budget', 'role' => 'owner', 'members_count' => 1, 'premium' => ['active' => true, 'status' => 'premium', 'until' => '2026-12-02', 'forever' => false], 'history' => [['id' => 1, 'source' => 'referral', 'action' => 'months', 'months' => 1, 'until' => '2026-12-02', 'forever' => false, 'from' => null, 'created_at' => '2026-11-02T00:00:00+00:00', 'note' => null, 'granted_by' => null]], 'owner' => ['id' => 9, 'name' => 'Sipho Dlamini']]],
                'support' => [['id' => 4, 'kind' => 'Something’s not working', 'status' => 'answered', 'messages_count' => 2, 'created_at' => '2026-11-09T06:12:00+00:00', 'last_message_at' => '2026-11-09T08:40:00+00:00']],
                'log' => [],
            ]),
        ]);
    }

    public function test_the_users_list_with_search_kept_out_of_the_address(): void
    {
        Http::fake([
            'api.test/api/dashboard/budgets' => Http::response(self::budgets()),
            'api.test/api/admin/users*' => Http::response(['data' => [['id' => 9, 'name' => 'Sipho Dlamini', 'email' => 'sipho@example.com', 'joined_at' => '2026-10-31', 'verified' => true, 'plan' => 'subscriber', 'app_platform' => 'ios', 'app_version' => '4.0.4', 'last_seen_at' => null]], 'current_page' => 1, 'last_page' => 1, 'total' => 1, 'counts' => ['all' => 1284, 'subscribers' => 96, 'unverified' => 12]]),
        ]);

        $this->admin()->post('/admin/users', ['q' => 'sipho@example.com'])->assertRedirect('/admin/users');
        $this->get('/admin/users')->assertOk()->assertSee('1,284 people')->assertSee('Subscriber')->assertSee('iOS 4.0.4');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/admin/users') && ($r->data()['q'] ?? null) === 'sipho@example.com');
    }

    public function test_one_user_shows_no_money(): void
    {
        $this->fakeUser();

        $this->admin()->get('/admin/users/9')->assertOk()
            ->assertSee('Sipho Dlamini')
            ->assertSee('Premium until 2 Dec')
            ->assertSee('Send a new verification code')
            ->assertSee('Change Premium')
            ->assertSee('Envelopes, amounts, transactions, notes and receipts are never shown here.');
    }

    public function test_one_user_shows_their_devices_and_the_lock(): void
    {
        $this->fakeUser();

        $this->admin()->get('/admin/users/9')->assertOk()
            ->assertSee('Devices and access')
            ->assertSee('Not signed in anywhere.')
            ->assertSee('Lock the account');
    }

    public function test_devices_are_listed_and_a_locked_account_says_so(): void
    {
        Http::fake([
            'api.test/api/dashboard/budgets' => Http::response(self::budgets()),
            'api.test/api/admin/users/9' => Http::response([
                'user' => ['id' => 9, 'name' => 'Sipho Dlamini', 'email' => 'sipho@example.com', 'joined_at' => '2026-10-31', 'verified' => true, 'plan' => 'free', 'subscriber' => false, 'premium_budgets' => 0, 'budgets_count' => 0, 'app_platform' => 'ios', 'app_version' => '4.0.4', 'last_seen_at' => null, 'referral_code' => 'SIPHO7', 'invited_by' => null, 'friends_invited' => 0, 'sessions' => 2, 'locked' => ['at' => '2026-11-18T09:00:00+00:00', 'by' => 'Hudson'], 'is_admin' => false],
                'devices' => [
                    ['id' => 51, 'name' => 'iPhone 16', 'client' => 'app', 'created_at' => '2026-11-01T08:00:00+00:00', 'last_used_at' => '2026-11-17T20:00:00+00:00', 'expires_at' => null],
                    ['id' => 52, 'name' => 'Dashboard · Safari', 'client' => 'web', 'created_at' => '2026-11-17T08:00:00+00:00', 'last_used_at' => null, 'expires_at' => '2026-11-17T20:00:00+00:00'],
                ],
                'subscription' => ['active' => false, 'until' => null, 'renews' => false, 'store' => null, 'product' => null, 'period' => null, 'synced_at' => null, 'covered_budget_ids' => [], 'months_paid' => 0, 'since' => null, 'data' => []],
                'budgets' => [], 'support' => [], 'log' => [],
            ]),
        ]);

        $this->admin()->get('/admin/users/9')->assertOk()
            ->assertSee('iPhone 16')->assertSee('Dashboard · Safari')
            ->assertSee('value="device:51"', false)
            ->assertSee('Sign out everywhere')
            ->assertSee('Unlock the account')->assertDontSee('Lock the account')
            ->assertSee('No sign-in works');
    }

    public function test_each_access_button_calls_its_own_path_with_the_password(): void
    {
        Http::fake(['api.test/api/admin/users/9/*' => Http::response(['devices' => [], 'locked' => null])]);
        $paths = ['device:51' => 'devices/51/sign-out', 'all' => 'devices/sign-out', 'lock' => 'lock', 'unlock' => 'unlock'];

        foreach ($paths as $do => $path) {
            $this->admin()->post('/admin/users/9/access', ['do' => $do, 'note' => 'Breach', 'password' => 'admin-pass'])
                ->assertRedirect('/admin/users/9')->assertSessionHas('status');
            Http::assertSent(fn (Request $r) => $r->url() === "https://api.test/api/admin/users/9/$path" && $r['password'] === 'admin-pass' && $r['note'] === 'Breach');
        }

        $this->admin()->post('/admin/users/9/access', ['do' => 'delete', 'password' => 'admin-pass'])->assertSessionHasErrors('do');
    }

    public function test_changing_premium_sends_the_password(): void
    {
        Http::fake(['api.test/api/admin/premium/budgets/30' => Http::response(['id' => 30])]);

        $this->admin()->post('/admin/users/9/premium', ['budget_id' => 30, 'action' => 'months', 'months' => '3', 'note' => 'Sorry', 'password' => 'admin-pass'])
            ->assertRedirect('/admin/users/9');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.test/api/admin/premium/budgets/30'
            && $r['action'] === 'months' && $r['months'] === 3 && $r['password'] === 'admin-pass' && ! isset($r['until']));
    }

    public function test_a_wrong_password_shows_on_the_form(): void
    {
        Http::fake(['api.test/api/admin/premium/budgets/30' => Http::response(['message' => 'x', 'errors' => ['password' => ['Your password is incorrect.']]], 422)]);

        $this->admin()->from('/admin/users/9')->post('/admin/users/9/premium', ['budget_id' => 30, 'action' => 'forever', 'password' => 'nope'])
            ->assertRedirect('/admin/users/9')->assertSessionHasErrors(['password' => 'Your password is incorrect.']);
    }

    public function test_support_inbox_and_reply(): void
    {
        Http::fake([
            'api.test/api/dashboard/budgets' => Http::response(self::budgets()),
            'api.test/api/admin/support/threads/4/messages' => Http::response(['id' => 4], 201),
            'api.test/api/admin/support/threads/4' => Http::response(['id' => 4, 'subject' => 'Account or Premium', 'status' => 'open', 'created_at' => '2026-11-09T07:14:00+00:00', 'user' => ['id' => 9, 'name' => 'Ayesha Patel', 'email' => 'a@example.com'],
                'messages' => [['id' => 1, 'from_admin' => false, 'author' => 'Ayesha Patel', 'body' => 'My husband says our budget is paused.', 'device' => ['app_version' => '4.0.4', 'platform' => 'ios', 'os_version' => '26.1', 'device_model' => 'iPhone 15'], 'attachments' => [['id' => 70, 'mime' => 'image/png']], 'created_at' => '2026-11-09T07:14:00+00:00']],
                'about' => ['joined_at' => '2026-09-28', 'verified' => true, 'app_version' => '4.0.4', 'app_platform' => 'ios', 'budgets' => [['id' => 31, 'name' => 'Our budget', 'role' => 'owner', 'members_count' => 2, 'premium' => 'free']]]]),
            'api.test/api/admin/support/threads*' => Http::response(['data' => [['id' => 4, 'kind' => 'account', 'subject' => 'Account or Premium', 'status' => 'open', 'preview' => 'My husband says…', 'last_from_admin' => false, 'unread' => true, 'last_message_at' => '2026-11-09T07:14:00+00:00', 'created_at' => '2026-11-09T07:14:00+00:00', 'user' => ['id' => 9, 'name' => 'Ayesha Patel', 'email' => 'a@example.com']]], 'counts' => ['open' => 1, 'answered' => 12]]),
            'api.test/api/support/attachments/70' => Http::response('png-bytes', 200, ['Content-Type' => 'image/png']),
        ]);

        $this->admin()->get('/admin/support')->assertOk()
            ->assertSee('Ayesha Patel')->assertSee('My husband says our budget is paused.')->assertSee('PocFin 4.0.4 · iPhone 15 · iOS 26.1')->assertSee('About Ayesha');
        $this->get('/admin/support/attachments/70')->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->post('/admin/support/4/reply', ['body' => 'Fixed it.', 'password' => 'admin-pass'])->assertRedirect();
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.test/api/admin/support/threads/4/messages' && $r['body'] === 'Fixed it.' && $r['password'] === 'admin-pass');
    }

    public function test_habits_shows_the_figures_and_passes_the_filters(): void
    {
        Http::fake([
            'api.test/api/dashboard/budgets' => Http::response(self::budgets()),
            'api.test/api/admin/habits*' => Http::response([
                'filters' => ['platform' => 'android', 'version' => '4.1.4'], 'versions' => ['4.1.4', '4.1.2'], 'timezone' => 'UTC', 'generated_at' => '2026-12-08T09:00:00+00:00',
                'tiles' => ['activation' => ['percent' => 46, 'people' => 553], 'active_this_week' => ['budgets' => 312, 'last_week_same_point' => 300, 'change_percent' => 4],
                    'week_12' => ['percent' => 24, 'people' => 515], 'comebacks' => ['percent' => null, 'gaps' => 0]],
                'groups' => [['month' => '2026-09', 'people' => 205, 'weeks' => ['1' => 73, '4' => 45, '13' => null, '26' => null, '52' => null]]],
                'curve' => [['month' => '2026-09', 'points' => [['week' => 1, 'percent' => 73], ['week' => 2, 'percent' => 62]]]],
                'onboarding' => ['people' => 612, 'steps' => [['key' => 'budget', 'people' => 496, 'percent' => 81], ['key' => 'income', 'people' => 392, 'percent' => 64]], 'biggest_drop' => ['from' => 'budget', 'to' => 'income', 'points' => 17]],
                'features' => ['active_budgets' => 940, 'items' => [['key' => 'plans', 'budgets' => 207, 'percent' => 22]]],
                'notifications' => ['people' => 1020, 'percent' => 61, 'ios' => 66, 'android' => null],
                'reminders' => null, 'premium_taps' => null, 'check_ins' => null,
            ]),
        ]);

        $this->admin()->get('/admin/habits?platform=android&version=4.1.4')->assertOk()
            ->assertSee('Habits')->assertSee('46%')->assertSee('up 4% on last week')->assertSee('September 2026')
            ->assertSee('Biggest drop: Budget made → First income added, 17 points', false)
            ->assertSee('Envelope plans')->assertSee('iPhone 66% · Android —', false)->assertSee('Starts with 4.2')->assertDontSee('Once subscriptions are on')->assertSee('polyline', false)
            ->assertSee('data-habits-chart', false)->assertSee('/admin/habits/export?platform=android&amp;version=4.1.4', false);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/admin/habits') && $r->data() === ['platform' => 'android', 'version' => '4.1.4']);

        $this->get('/admin/habits?platform=windows')->assertSessionHasErrors('platform');
    }

    public function test_habits_downloads_as_one_figure_per_row(): void
    {
        Http::fake([
            'api.test/api/admin/habits*' => Http::response([
                'filters' => ['platform' => 'ios', 'version' => null], 'versions' => ['4.1.4'], 'timezone' => 'UTC', 'generated_at' => '2026-12-08T09:00:00+00:00',
                'tiles' => ['activation' => ['percent' => 46, 'people' => 553], 'active_this_week' => ['budgets' => 312, 'last_week_same_point' => 0, 'change_percent' => null],
                    'week_12' => ['percent' => 24, 'people' => 515], 'comebacks' => ['percent' => 18, 'gaps' => 207]],
                'groups' => [['month' => '2026-09', 'people' => 205, 'weeks' => ['1' => 73, '4' => 45, '13' => null, '26' => null, '52' => null]]],
                'curve' => [['month' => '2026-09', 'points' => [['week' => 1, 'percent' => 73]]]],
                'onboarding' => ['people' => 612, 'steps' => [['key' => 'account', 'people' => 612, 'percent' => 100], ['key' => 'income', 'people' => 392, 'percent' => 64]], 'biggest_drop' => ['from' => 'account', 'to' => 'income', 'points' => 36]],
                'features' => ['active_budgets' => 940, 'items' => [['key' => 'plans', 'budgets' => 207, 'percent' => 22]]],
                'notifications' => ['people' => 1020, 'percent' => 61, 'ios' => 66, 'android' => null],
                'reminders' => null, 'premium_taps' => null, 'check_ins' => null,
            ]),
        ]);

        $r = $this->admin()->get('/admin/habits/export?platform=ios')->assertOk();
        $this->assertStringContainsString('attachment; filename=pocfin-habits-', $r->headers->get('Content-Disposition'));
        $this->assertStringContainsString('-ios.csv', $r->headers->get('Content-Disposition'));
        $csv = $r->streamedContent();
        $lines = explode("\n", trim($csv));

        $this->assertSame('section,item,month,week,measure,value', $lines[0]);
        $this->assertContains('about,platform,,,filter,ios', $lines);
        $this->assertContains('about,generated_at,,,time,"2026-12-08 09:00 UTC"', $lines);
        $this->assertContains('tiles,activation,,,percent,46', $lines);
        $this->assertContains('tiles,active_this_week,,,change_percent,', $lines);
        $this->assertContains('groups,signed_up,2026-09,,people,205', $lines);
        $this->assertContains('groups,active,2026-09,4,percent,45', $lines);
        $this->assertContains('groups,active,2026-09,13,percent,', $lines);
        $this->assertContains('curve,active,2026-09,1,percent,73', $lines);
        $this->assertContains('onboarding,income,,2,percent,64', $lines);
        $this->assertContains('onboarding,biggest_drop,,,points,36', $lines);
        $this->assertContains('features,plans,,,budgets,207', $lines);
        $this->assertContains('notifications,allowed,,,android,', $lines);
        $this->assertContains('premium_taps,status,,,note,"starts with 4.2"', $lines);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/admin/habits') && $r->data() === ['platform' => 'ios']);

        $this->signedIn()->get('/admin/habits/export')->assertNotFound();
    }

    public function test_the_log(): void
    {
        Http::fake([
            'api.test/api/dashboard/budgets' => Http::response(self::budgets()),
            'api.test/api/admin/log*' => Http::response(['data' => [['id' => 1, 'action' => 'premium_months', 'admin' => 'Hudson', 'user' => ['id' => 9, 'name' => 'Sipho Dlamini', 'email' => 's@example.com'], 'details' => ['budget' => 'Sipho’s budget', 'until' => '2027-03-02'], 'note' => 'Sorry for the bug', 'created_at' => '2026-11-09T09:02:00+00:00']], 'current_page' => 1, 'last_page' => 1]),
        ]);

        $this->admin()->get('/admin/log')->assertOk()->assertSee('Premium months')->assertSee('until 2 Mar 2027')->assertSee('Sorry for the bug');
    }
}
