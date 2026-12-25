<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\DemoSanitizer;
use App\Models\UserModel;
use Config\Demo;
use Tests\Support\DemoTestCase;

/**
 * 데모 계정 발급·회수와 데모 DB 정리.
 *
 * @internal
 */
final class DemoAccountTest extends DemoTestCase
{
    public function testIssuedAccountsLogInAndSeeSamples(): void
    {
        foreach ($this->issue() as $label => $account) {
            $_SESSION = [];
            $area     = $label === '관리자' ? 'admin' : 'portal';
            $screen   = ['관리자' => 'admin/advertisers', '광고주' => 'portal/call-requests', '대행사' => 'portal/advertisers'][$label];

            $this->request('POST', $account['path'], $account)->assertRedirectTo("/{$area}/dashboard");
            $this->request('GET', $screen)->assertStatus(200);
            $this->assertSame(1, (int) $this->demoUser($label)['is_dormant'], '1 이 비휴면이다');
        }

        $links = db_connect()->table('advertisers');
        $this->assertSame(1, $links->where('owner_user_id', $this->demoUser('광고주')['id'])->countAllResults());
        $this->assertSame(2, $links->where('agency_user_id', $this->demoUser('대행사')['id'])->countAllResults());
    }

    public function testReissueReplacesIdAndPasswordButKeepsUser(): void
    {
        $first  = $this->issue();
        $userId = $this->demoUser('광고주')['id'];
        $second = $this->issue();

        $this->assertNotSame($first['광고주']['email'], $second['광고주']['email']);
        $this->assertNotSame($first['광고주']['password'], $second['광고주']['password']);
        $this->assertSame($userId, $this->demoUser('광고주')['id']);

        $_SESSION = [];
        $this->request('POST', 'portal/login', $first['광고주']);
        $this->assertNull(session('portal_user'));
    }

    public function testSessionFromPreviousOpeningIsLoggedOut(): void
    {
        $this->loginAs('관리자');
        $this->request('GET', 'admin/users')->assertStatus(200);

        $this->issue();

        $this->request('GET', 'admin/users')->assertRedirectTo('/admin/login');
    }

    public function testRevokeStopsEveryLoginAndOpenSession(): void
    {
        $account = $this->issue()['광고주'];
        $this->request('POST', 'portal/login', $account);
        $this->request('GET', 'portal/dashboard')->assertStatus(200);

        command('demo:account revoke');

        $this->request('GET', 'portal/dashboard')->assertRedirectTo('/portal/login');
        $this->assertSame(0, model(UserModel::class)->where('is_active', 1)->countAllResults());
        $this->request('POST', 'portal/login', $account);
        $this->assertNull(session('portal_user'));
    }

    public function testCommandsRefuseOutsideDemoMode(): void
    {
        $this->issue();
        $before                      = $this->demoUser('관리자');
        config(Demo::class)->enabled = false;

        command('demo:account issue');
        command('demo:account revoke');
        command('demo:sanitize');

        $this->assertSame($before, $this->demoUser('관리자'));
    }

    public function testSanitizerKeepsSamplesAndEmptiesTheRest(): void
    {
        $db = db_connect();
        $db->table('settings')->insert(['setting_key' => 'site_name', 'setting_value' => '다른 사이트']);

        $sanitizer = new DemoSanitizer($db);
        $emptied   = $sanitizer->run();

        $this->assertContains('settings', $emptied);
        $this->assertNotContains('migrations', $emptied);
        $this->assertSame([], $sanitizer->missingReferenceData());
    }

    public function testSanitizerEmptiesEverythingWhenRealUserIsMixedIn(): void
    {
        $db = db_connect();
        $db->table('users')->insert(['username' => '실제 회원', 'email' => 'real@example.com', 'user_type' => 1]);

        $sanitizer = new DemoSanitizer($db);
        $sanitizer->run();

        $this->assertSame(0, $db->table('users')->countAllResults());
        $this->assertSame(0, $db->table('call_requests')->countAllResults());
        $this->assertContains('call_requests', $sanitizer->missingReferenceData());
    }
}
