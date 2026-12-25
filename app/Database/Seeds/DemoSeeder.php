<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\DemoLogStats;
use CodeIgniter\Database\Seeder;
use Config\Demo;
use RuntimeException;
use Throwable;

/**
 * 데모 컨테이너의 빈 DB 에 데모 계정과 메뉴별 예시 데이터를 넣는다. 다시 돌려도 안전하다.
 *
 * 계정은 로그인할 수 없는 상태로 만들고, 아이디와 비밀번호는 개방할 때 `demo:account issue` 가 발급한다.
 */
class DemoSeeder extends Seeder
{
    /**
     * 예시 신청·소진 내역을 흩뿌릴 기간(일). 통계 화면이 하루에 몰려 보이지 않게 한다
     */
    private const int SPREAD_DAYS = 45;

    public function run(): void
    {
        if (! config(Demo::class)->enabled) {
            throw new RuntimeException('데모 모드(demo.enabled)에서만 실행할 수 있습니다.');
        }

        $this->setSilent(true);
        $this->db->transException(true)->transStart();

        $accounts = $this->createAccounts();

        // 예시는 한 번만 넣는다. 데모에서 고친 내용을 다시 열 때 덮어쓰지 않는다
        if ($this->db->table('hospitals')->countAllResults() === 0) {
            $this->callQuietly(SampleDataSeeder::class);
            $this->callQuietly(SampleAppUserSeeder::class);
            $this->callQuietly(SampleReviewSeeder::class);
            $this->callQuietly(GuideSeeder::class);
            $this->linkAccounts($accounts);
            $this->spreadDates();
            $this->callQuietly(DemoExtraSeeder::class);
        }

        (new DemoLogStats($this->db))->fill();
        $this->db->transComplete();
    }

    /**
     * 기존 샘플 시더는 만든 계정의 비밀번호를 화면에 찍는다. 데모에서는 쓰지 않는 값이므로 출력을 버린다.
     *
     * @param class-string<Seeder> $seeder
     */
    private function callQuietly(string $seeder): void
    {
        ob_start();

        try {
            $this->call($seeder);
        } catch (Throwable $e) {
            throw new RuntimeException("예시 데이터를 넣지 못했습니다: {$seeder}", 0, $e);
        } finally {
            ob_end_clean();
        }
    }

    /**
     * @return array<string, int> username => 회원 번호
     */
    private function createAccounts(): array
    {
        $ids = [];
        $now = date('Y-m-d H:i:s');

        foreach (Demo::ACCOUNTS as $username => $profile) {
            $row = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
            if ($row === null) {
                $this->db->table('users')->insert([
                    'email'             => 'demo-' . bin2hex(random_bytes(5)) . '@demo.invalid',
                    'password'          => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                    'username'          => $username,
                    'user_type'         => $profile['user_type'],
                    'is_agency_account' => $profile['is_agency_account'],
                    'is_dormant'        => 0,
                    'is_active'         => 0,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
                $row = ['id' => $this->db->insertID()];
            }
            $ids[$username] = (int) $row['id'];
        }

        return $ids;
    }

    /**
     * 포털 계정은 연결된 광고주의 자료만 본다. 광고주 1번은 데모 광고주가, 1·2번은 데모 대행사가 맡는다.
     *
     * @param array<string, int> $accounts
     */
    private function linkAccounts(array $accounts): void
    {
        // 계약에 동의한 상태여야 수주계약 신청 화면이 열린다
        $this->db->table('advertisers')->where('id', 1)->update([
            'owner_user_id'      => $accounts['데모 광고주'],
            'contract_agreed_at' => date('Y-m-d H:i:s', strtotime('-55 days')),
        ]);
        $this->db->table('advertisers')->whereIn('id', [1, 2])->update(['agency_user_id' => $accounts['데모 대행사']]);
        $this->db->table('campaigns')->whereIn('hospital_id', [1, 2])->update(['agency_user_id' => $accounts['데모 대행사']]);

        // 게재 중인 광고는 검수를 마친 상태여야 공개 이벤트 화면에 나온다. 종료일은 비워 계속 보이게 한다
        $this->db->table('campaigns')->where('status', 'active')
            ->update(['review_status' => 'approved', 'ad_end_date' => null]);
    }

    private function spreadDates(): void
    {
        foreach ($this->db->table('call_requests')->select('id')->get()->getResultArray() as $row) {
            $id   = (int) $row['id'];
            $date = date('Y-m-d H:i:s', strtotime('-' . ($id * 7 % self::SPREAD_DAYS) . ' days -' . ($id % 9) . ' hours'));

            $this->db->table('call_requests')->where('id', $id)->update(['created_at' => $date, 'updated_at' => $date]);
            $this->db->table('deposits')->where('note', "CPA 소진 (call_request:{$id})")
                ->update(['created_at' => $date, 'updated_at' => $date]);
        }

        $charged = date('Y-m-d H:i:s', strtotime('-' . (self::SPREAD_DAYS + 5) . ' days'));
        $this->db->table('deposits')->where('status', 2)->update(['created_at' => $charged, 'updated_at' => $charged]);
        $this->db->table('contract_orders')->update(['deposit_date' => $charged]);
    }
}
