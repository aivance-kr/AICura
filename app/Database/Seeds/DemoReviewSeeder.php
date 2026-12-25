<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Models\ComplianceCheckModel;
use CodeIgniter\Database\Seeder;

/**
 * 소재 검수·심의 사전검사·캠페인 이력·임시저장 화면의 예시 데이터. DemoExtraSeeder 가 부른다.
 * 심의 결과는 미리 써 둔 예시이며 실제 AI 호출 결과가 아니다.
 */
class DemoReviewSeeder extends Seeder
{
    private const array COPIED = [
        'ad_title', 'ad_type', 'ad_start_date', 'ad_end_date', 'cost_type', 'general_cost', 'discount_cost',
        'db_cost', 'category', 'exposure', 'contract_id', 'contract_order_id', 'channel',
    ];

    public function run(): void
    {
        $admin     = $this->db->table('users')->select('id')->where('username', '데모 관리자')->get()->getRowArray();
        $adminId   = (int) ($admin['id'] ?? 0);
        $campaigns = $this->db->table('campaigns')->orderBy('id')->get()->getResultArray();
        $created   = date('Y-m-d H:i:s', strtotime('-20 days'));
        $reviewed  = date('Y-m-d H:i:s', strtotime('-18 days'));

        foreach ($campaigns as $campaign) {
            $approved = $campaign['status'] === 'active';
            $content  = array_intersect_key($campaign, array_flip(self::COPIED));
            $detail   = '<p>전문의와 충분히 상담한 뒤 결정하세요. 결과와 회복 기간은 개인마다 다를 수 있습니다.</p>';

            $this->db->table('campaigns')->where('id', $campaign['id'])->update(['ad_detail_info' => $detail]);
            $this->db->table('campaign_review_requests')->insert($content + [
                'campaign_id'    => $campaign['id'],
                'request_type'   => 'create',
                'ad_detail_info' => $detail,
                'review_status'  => $approved ? 'approved' : 'pending',
                'reviewed_by'    => $approved ? $adminId : null,
                'reviewed_at'    => $approved ? $reviewed : null,
                'created_by'     => $adminId,
                'created_at'     => $created,
                'updated_at'     => $approved ? $reviewed : $created,
            ]);
            $this->insertCheck((int) $campaign['id'], (int) $this->db->insertID(), $approved, $created);
            $this->insertHistory((int) $campaign['id'], 'create', null, 'pending', $adminId, $created);
            if ($approved) {
                $this->insertHistory((int) $campaign['id'], 'approve', 'pending', 'active', $adminId, $reviewed);
            }
        }

        $this->db->table('campaign_temps')->insert(
            ['ad_title'         => '작성 중인 리프팅 이벤트', 'general_cost' => 400000, 'discount_cost' => 320000,
                'admin_user_id' => $adminId, 'is_deleted' => 0, 'created_at' => $reviewed, 'updated_at' => $reviewed]
            + array_intersect_key($campaigns[0], array_flip([
                'hospital_id', 'hospital_type', 'ad_type', 'cost_type', 'db_cost', 'category', 'exposure',
                'contract_id', 'contract_order_id', 'channel',
            ])),
        );
    }

    private function insertCheck(int $campaignId, int $requestId, bool $safe, string $date): void
    {
        $flags = $safe ? [] : [[
            'rule'       => '치료 효과 보장 금지',
            'severity'   => 'medium',
            'quote'      => '확실한 효과',
            'reason'     => '효과를 보장하는 것처럼 읽힐 수 있습니다.',
            'suggestion' => '"개인에 따라 결과가 다를 수 있습니다"로 바꿔 보세요.',
        ]];

        $this->db->table('creative_compliance_checks')->insert([
            'campaign_id'       => $campaignId,
            'review_request_id' => $requestId,
            'risk_level'        => $safe ? ComplianceCheckModel::RISK_SAFE : ComplianceCheckModel::RISK_WARNING,
            'flags'             => json_encode($flags, JSON_UNESCAPED_UNICODE),
            'checked_text'      => '예시 심의 문구',
            'model'             => 'demo-sample',
            'created_at'        => $date,
            'updated_at'        => $date,
        ]);
    }

    private function insertHistory(int $campaignId, string $action, ?string $from, string $to, int $adminId, string $date): void
    {
        $this->db->table('campaign_histories')->insert([
            'campaign_id'   => $campaignId,
            'action'        => $action,
            'status_from'   => $from,
            'status_to'     => $to,
            'admin_user_id' => $adminId,
            'created_at'    => $date,
            'updated_at'    => $date,
        ]);
    }
}
