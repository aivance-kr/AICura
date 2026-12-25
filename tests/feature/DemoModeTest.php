<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Seeds\DemoSeeder;
use App\Filters\DemoGuardFilter;
use Config\Database;
use Config\Demo;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\DemoTestCase;

/**
 * 데모 모드에서 막는 경로와 열어 두는 화면.
 *
 * @internal
 */
final class DemoModeTest extends DemoTestCase
{
    #[DataProvider('provideBlocksPathForEveryAccount')]
    public function testBlocksPathForEveryAccount(string $label, string $method, string $path): void
    {
        $this->loginAs($label);

        $this->request($method, $path)->assertStatus(403);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideBlocksPathForEveryAccount(): iterable
    {
        $paths = [
            '관리자 GET'  => ['api/docs', 'api/v1/health', 'api/v1/campaigns', 'indexnow-key.txt', 'BingSiteAuth.xml'],
            '관리자 POST' => [
                'api/v1/auth/login', 'api/v1/auth/register', 'admin/settings/profile', 'admin/settings/password',
                'admin/settings/system', 'admin/users/1/status', 'admin/campaigns/suggest-copy',
                'admin/reports/ai/generate', 'admin/reviews/1/recheck', 'admin/boards/1/reanalyze',
            ],
            '광고주 POST' => ['portal/profile', 'portal/profile/password'],
            '대행사 POST' => ['portal/profile', 'portal/profile/password'],
        ];

        foreach ($paths as $key => $list) {
            [$label, $method] = explode(' ', $key);

            foreach ($list as $path) {
                yield "{$key} {$path}" => [$label, $method, $path];
            }
        }
    }

    #[DataProvider('provideScreensStayOpen')]
    public function testScreensStayOpen(string $label, string $path): void
    {
        $this->loginAs($label);

        $this->request('GET', $path)->assertStatus(200);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideScreensStayOpen(): iterable
    {
        $admin = [
            'dashboard', 'advertisers', 'advertisers/1', 'campaigns', 'campaigns/1', 'campaigns/1/history', 'campaigns/temp',
            'creatives', 'creatives/1', 'reviews', 'reviews/1', 'reports', 'reports/campaigns', 'reports/app-logs',
            'reports/ai/1', 'reports/ai-list/revenue', 'contracts', 'contracts/1', 'contracts/orders', 'contracts/orders/1',
            'call-requests', 'call-requests/1', 'boards', 'boards/1', 'payments', 'payments/1', 'refund-requests', 'users',
            'users/1', 'users/1/events', 'users/1/reviews', 'hospitals', 'guides', 'departments', 'settings',
        ];
        $portal = [
            '광고주' => ['call-requests', 'call-requests/1', 'contracts/orders/new'],
            '대행사' => ['advertisers', 'advertisers/1', 'advertisers/new'],
        ];
        $shared = ['dashboard', 'contracts', 'profile', 'reports', 'reports/ai-list/revenue'];

        foreach ($admin as $path) {
            yield "관리자 {$path}" => ['관리자', "admin/{$path}"];
        }

        foreach ($portal as $label => $own) {
            foreach ([...$shared, ...$own] as $path) {
                yield "{$label} {$path}" => [$label, "portal/{$path}"];
            }
        }

        foreach (['/', 'events', 'events/1', 'hospitals', 'hospitals/1', 'reviews', 'guides'] as $path) {
            yield "공개 {$path}" => ['관리자', $path];
        }
    }

    public function testGuardPassesOutsideDemoMode(): void
    {
        config(Demo::class)->enabled = false;

        $this->assertNull((new DemoGuardFilter())->before(service('request')));
        $this->request('GET', 'api/docs')->assertStatus(200);
    }

    public function testBlockedFetchGetsJsonAndPageGetsHtml(): void
    {
        $this->loginAs('관리자');

        $json = $this->request('POST', 'admin/reports/ai/generate', [], ['Accept' => '*/*']);
        $json->assertStatus(403);
        $body = json_decode((string) $json->response()->getBody(), true);
        $this->assertFalse($body['success']);
        $this->assertSame(DemoGuardFilter::MESSAGE, $body['message']);
        // 토큰을 돌려주지 않으면 같은 화면의 다음 저장이 CSRF 오류로 실패한다
        $this->assertNotEmpty($body['csrf']);

        $html = $this->request('POST', 'admin/settings/system', [], ['Accept' => 'text/html,application/xhtml+xml']);
        $html->assertStatus(403);
        $html->assertSee(DemoGuardFilter::MESSAGE);
    }

    public function testSeederRefusesOutsideDemoMode(): void
    {
        config(Demo::class)->enabled = false;

        $this->expectException(RuntimeException::class);
        Database::seeder()->call(DemoSeeder::class);
    }

    public function testSeederRunsTwiceWithoutDuplicates(): void
    {
        $count  = static fn (string $table): int => db_connect()->table($table)->countAllResults();
        $before = array_map($count, ['users', 'campaigns', 'payments', 'ai_reports', 'hourly_event_stats']);

        Database::seeder()->call(DemoSeeder::class);

        $this->assertSame($before, array_map($count, ['users', 'campaigns', 'payments', 'ai_reports', 'hourly_event_stats']));
    }
}
