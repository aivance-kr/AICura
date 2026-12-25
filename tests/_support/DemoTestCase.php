<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Controllers\Portal\BasePortalController;
use App\Database\Seeds\DemoSeeder;
use App\Models\AdvertiserModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\StreamFilterTrait;
use CodeIgniter\Test\TestResponse;
use Config\Database;
use Config\Demo;

/**
 * 데모 모드 공용 베이스. 마이그레이션과 시딩이 무거워 클래스당 한 번만 한다.
 *
 * @internal
 */
abstract class DemoTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use StreamFilterTrait;

    protected const array USERNAMES = ['관리자' => '데모 관리자', '광고주' => '데모 광고주', '대행사' => '데모 대행사'];

    private static bool $seeded = false;
    protected $migrateOnce      = true;
    protected $refresh          = true;
    protected $namespace;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$seeded = false;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(Demo::class)->enabled = true;

        if (! self::$seeded) {
            Database::seeder()->call(DemoSeeder::class);
            self::$seeded = true;
        }
    }

    protected function tearDown(): void
    {
        config(Demo::class)->enabled = false;
        $_SESSION                    = [];
        parent::tearDown();
    }

    /**
     * 앞 요청이 남긴 세션을 이어서 부른다.
     *
     * @param array<string, mixed>  $params
     * @param array<string, string> $headers
     */
    protected function request(string $method, string $path, array $params = [], array $headers = []): TestResponse
    {
        if ($method !== 'GET') {
            $params[csrf_token()] = csrf_hash();
        }

        return $this->withSession()->withHeaders($headers)->call($method, $path, $params);
    }

    /**
     * 데모 계정으로 바로 로그인한다. 발급은 비밀번호 해시가 여러 번 들어 느리므로 발급 자체를 볼 때만 issue() 를 쓴다.
     */
    protected function loginAs(string $label): void
    {
        db_connect()->table('users')->where('username', self::USERNAMES[$label])->update(['is_active' => 1]);
        $user = $this->demoUser($label);
        unset($user['password']);

        if ($label === '관리자') {
            $_SESSION = ['admin_user' => $user];

            return;
        }

        $owned    = $label === '광고주' ? model(AdvertiserModel::class)->findByOwner((int) $user['id']) : null;
        $_SESSION = ['portal_user' => $user + [
            'role'          => $label === '대행사' ? BasePortalController::ROLE_AGENCY : BasePortalController::ROLE_ADVERTISER,
            'advertiser_id' => $owned['id'] ?? null,
            'hospital_id'   => $owned['hospital_id'] ?? null,
        ]];
    }

    /**
     * @return array<string, array{path: string, email: string, password: string}> 라벨 => 로그인 주소와 계정
     */
    protected function issue(): array
    {
        $this->resetStreamFilterBuffer();
        command('demo:account issue');
        $count = preg_match_all(
            '/\[(\S+)\]\R로그인: \S+?((?:admin|portal)\/login)\R아이디: (\S+)\R비밀번호: (\S+)/u',
            $this->getStreamFilterBuffer(),
            $matches,
            PREG_SET_ORDER,
        );
        $this->assertSame(3, $count);
        $accounts = [];

        foreach ($matches as $match) {
            $accounts[$match[1]] = ['path' => $match[2], 'email' => $match[3], 'password' => $match[4]];
        }

        return $accounts;
    }

    /**
     * @return array<string, mixed>
     */
    protected function demoUser(string $label): array
    {
        return (array) model(UserModel::class)->where('username', self::USERNAMES[$label])->first();
    }
}
