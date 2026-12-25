<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Demo;

/**
 * 데모 DB 에 DemoSeeder 가 넣은 예시만 남기는 안전장치. 빈 DB 로 시작하므로 보통은 지울 것이 없다.
 * 새 테이블이 생겨도 새지 않도록, 남길 테이블만 적고 나머지는 모두 비운다.
 *
 * 상담 신청·결제 같은 행에는 예시인지 가릴 표시가 없다. 예시가 아닌 회원이 한 명이라도 있으면 다른 DB 의
 * 데이터가 섞인 것으로 보고 전부 비운다. 그러면 기본 데이터 확인에서 걸려 데모가 만들어지지 않는다.
 */
final class DemoSanitizer
{
    /**
     * DemoSeeder 가 채우는 테이블. 하나라도 비어 있으면 빈 화면으로 열린다
     */
    private const array SAMPLE_TABLES = [
        'advertisers', 'ai_reports', 'boards', 'bookings', 'call_memos', 'call_requests', 'campaign_histories',
        'campaign_review_requests', 'campaign_temps', 'campaigns', 'contract_order_connects', 'contract_orders',
        'contracts', 'creative_compliance_checks', 'department_hospital', 'departments', 'deposits',
        'event_categories', 'guides', 'hospitals', 'hourly_event_stats', 'payments', 'refund_requests', 'refunds',
        'users',
    ];

    /**
     * 저장소의 샘플 시더가 만드는 회원의 이메일 도메인
     */
    private const string SAMPLE_DOMAIN = '@aicura.test';

    /**
     * @param BaseConnection<object, object> $db
     */
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @return list<string> 비운 테이블
     */
    public function run(): array
    {
        $emptied = [];
        $keep    = $this->hasForeignUsers() ? [] : self::SAMPLE_TABLES;
        $this->db->disableForeignKeyChecks();

        try {
            foreach ($this->db->listTables() as $table) {
                $name = substr((string) $table, strlen($this->db->getPrefix()));
                if ($name !== 'migrations' && ! in_array($name, $keep, true)) {
                    $this->db->table($name)->truncate();
                    $emptied[] = $name;
                }
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }

        return $emptied;
    }

    /**
     * 시더가 조용히 실패하면 빈 화면으로 열리므로 예시와 데모 계정이 있는지 확인한다.
     *
     * @return list<string> 비어 있는 항목
     */
    public function missingReferenceData(): array
    {
        $missing = array_values(array_filter(
            self::SAMPLE_TABLES,
            fn (string $table): bool => ! $this->db->tableExists($table)
                || $this->db->table($table)->countAllResults() === 0,
        ));

        foreach (array_keys(Demo::ACCOUNTS) as $username) {
            if ($this->db->table('users')->where('username', $username)->countAllResults() === 0) {
                $missing[] = "users({$username})";
            }
        }

        return $missing;
    }

    private function hasForeignUsers(): bool
    {
        return $this->db->table('users')
            ->whereNotIn('username', array_keys(Demo::ACCOUNTS))
            ->notLike('email', self::SAMPLE_DOMAIN, 'before')
            ->countAllResults() > 0;
    }
}
