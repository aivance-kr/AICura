<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * 앱 로그 통계 화면은 오늘 날짜를 먼저 보여 준다. 데모는 앱 로그를 받지 않으므로 최근 날짜의 예시 통계를 채운다.
 * 데모를 며칠 뒤에 다시 열어도 비지 않게, 시더와 계정 발급 때마다 빠진 날짜만 채운다.
 */
final class DemoLogStats
{
    private const int PAST_DAYS = 14;

    /**
     * 개방 시간이 자정을 넘길 수 있어 다음 날까지 채운다
     */
    private const int AHEAD_DAYS = 1;

    private const array EVENTS = ['screen_view' => 40, 'event_click' => 14, 'apply_submit' => 3];

    /**
     * @param BaseConnection<object, object> $db
     */
    public function __construct(private readonly BaseConnection $db)
    {
    }

    public function fill(): void
    {
        for ($offset = -self::PAST_DAYS; $offset <= self::AHEAD_DAYS; $offset++) {
            $date = date('Y-m-d', strtotime("{$offset} days"));
            if ($this->db->table('hourly_event_stats')->where('stat_date', $date)->countAllResults() === 0) {
                $this->db->table('hourly_event_stats')->insertBatch($this->rows($date));
            }
        }
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function rows(string $date): array
    {
        $rows = [];
        $seed = (int) date('j', strtotime($date));

        foreach (range(0, 23) as $hour) {
            // 낮 시간에 많고 새벽에 적은 모양
            $weight = 1 + 9 * max(0.0, sin(($hour - 5) / 19 * M_PI));

            foreach (self::EVENTS as $event => $base) {
                $count  = (int) round($base * $weight / 5) + ($seed * ($hour + 3)) % 4;
                $rows[] = [
                    'stat_date'   => $date,
                    'stat_hour'   => $hour,
                    'event'       => $event,
                    'campaign_id' => 0,
                    'count'       => $count,
                    'uniq_users'  => (int) ceil($count * 0.6),
                ];
            }
        }

        return $rows;
    }
}
