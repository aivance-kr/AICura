<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Models\AiReportModel;
use App\Models\BoardModel;
use App\Models\BookingModel;
use App\Models\CallRequestModel;
use App\Models\RefundRequestModel;
use CodeIgniter\Database\Seeder;

/**
 * 기존 샘플 시더에 없는 메뉴(결제·환불·예약·상담 분석·후기 분석·AI 보고서)의 예시 데이터.
 * DemoSeeder 가 샘플 시더들을 돌린 직후 한 번만 부른다. AI 결과는 미리 써 둔 예시이며 실제 호출 결과가 아니다.
 */
class DemoExtraSeeder extends Seeder
{
    public function run(): void
    {
        $this->insertPayments();
        $this->analyzeLeads();
        $this->insertBookings();
        $this->insertRefundRequests();
        $this->analyzeReviews();
        $this->call(DemoReviewSeeder::class);
        $this->insertAiReports();
    }

    private function insertPayments(): void
    {
        $statuses = ['paid', 'paid', 'pending', 'paid', 'partial_refunded', 'paid', 'failed', 'paid', 'paid'];
        $orders   = $this->db->table('contract_orders co')->select('co.id, co.hospital_id, co.ad_price, cc.contract_id')
            ->join('contract_order_connects cc', 'cc.contract_order_id = co.id')->orderBy('co.id')->get()->getResultArray();

        foreach ($orders as $i => $order) {
            $status = $statuses[$i % count($statuses)];
            $date   = $this->ago(50 - $i * 5);
            $card   = $i % 2 === 1;
            // 계약·입금·결제가 같은 날이어야 대시보드의 월별 차트와 결제 목록이 서로 맞는다
            $this->db->table('contract_orders')->where('id', $order['id'])
                ->update(['created_at' => $date, 'updated_at' => $date, 'deposit_date' => $date]);
            $this->db->table('deposits')->where('contract_order_id', $order['id'])->where('status', 2)
                ->update(['created_at' => $date, 'updated_at' => $date]);
            $this->db->table('payments')->insert([
                'hospital_id'       => $order['hospital_id'],
                'contract_id'       => $order['contract_id'],
                'contract_order_id' => $order['id'],
                'type'              => $card ? 2 : 1,
                'amount'            => $order['ad_price'],
                'result_code'       => $status === 'failed' ? '9999' : '0000',
                'trans_no'          => sprintf('DEMO-%06d', $order['id']),
                'fn_name'           => $card ? '데모카드' : '데모은행',
                'status'            => $status,
                'created_at'        => $date,
                'updated_at'        => $date,
            ]);

            if ($status === 'partial_refunded') {
                $this->db->table('refunds')->insert([
                    'user_id'           => $this->adminId(),
                    'payment_id'        => $this->db->insertID(),
                    'trans_no'          => sprintf('DEMO-R%05d', $order['id']),
                    'term_type'         => 2,
                    'contract_id'       => $order['contract_id'],
                    'contract_order_id' => $order['id'],
                    'type'              => $card ? 2 : 1,
                    'amount'            => intdiv((int) $order['ad_price'], 4),
                    'result_code'       => 1,
                    'created_at'        => $this->ago(3),
                    'updated_at'        => $this->ago(3),
                ]);
            }
        }
    }

    private function analyzeLeads(): void
    {
        $results = [
            [88, '시술 시기와 예산이 구체적이라 전환 가능성이 높습니다.', '오늘 안에 전화해 상담 예약을 잡으세요.'],
            [64, '관심은 있으나 가격을 비교하고 있습니다.', '비용 안내와 후기 링크를 문자로 보내세요.'],
            [35, '단순 문의로 보이며 일정이 정해지지 않았습니다.', '일주일 뒤 다시 연락하세요.'],
        ];

        foreach ($this->ids('call_requests') as $i => $id) {
            [$score, $summary, $action] = $results[$i % 3];
            $this->db->table('call_requests')->where('id', $id)->update([
                'ai_score'       => $score,
                'ai_summary'     => $summary,
                'ai_next_action' => $action,
                'ai_status'      => CallRequestModel::AI_STATUS_DONE,
            ]);
            if ($i % 3 === 0) {
                $this->db->table('call_memos')->insert([
                    'call_request_id' => $id,
                    'user_id'         => $this->adminId(),
                    'memo'            => '평일 오후 통화를 원함. 상담 가능 시간 안내 완료.',
                    'created_at'      => $this->ago(1),
                    'updated_at'      => $this->ago(1),
                ]);
            }
        }
    }

    private function insertBookings(): void
    {
        $members = $this->db->table('users')->select('id, username, phone')->like('email', 'appuser', 'after')
            ->orderBy('id')->limit(9)->get()->getResultArray();
        $requests = $this->db->table('call_requests')->select('id, hospital_id')
            ->where('status', CallRequestModel::STATUS_RESERVED)->orderBy('id')->get()->getResultArray();
        $statuses = [BookingModel::STATUS_PENDING, BookingModel::STATUS_CONFIRMED, BookingModel::STATUS_CANCELLED];

        foreach ($members as $i => $member) {
            $status  = $statuses[$i % 3];
            $request = $requests[$i % count($requests)];
            $visit   = date('Y-m-d 05:00:00', strtotime('+' . ($i + 1) . ' days'));

            // 회원 상세의 신청 이력도 함께 보이게 신청을 회원과 잇는다
            $this->db->table('call_requests')->where('id', $request['id'])->update(['user_id' => $member['id']]);
            $this->db->table('bookings')->insert([
                'user_id'         => $member['id'],
                'hospital_id'     => $request['hospital_id'],
                'call_request_id' => $request['id'],
                'status'          => $status,
                'name'            => $member['username'],
                'phone'           => $member['phone'],
                'book_date'       => $visit,
                'confirm_date'    => $status === BookingModel::STATUS_CONFIRMED ? $visit : null,
                'created_at'      => $this->ago(2),
                'updated_at'      => $this->ago(2),
            ]);
        }
    }

    private function insertRefundRequests(): void
    {
        $requests = $this->db->table('call_requests')->select('id, hospital_id')->where('is_charged', 1)
            ->where('status', CallRequestModel::STATUS_UNCONFIRMED)->orderBy('id')->get()->getResultArray();
        $cases = [
            [RefundRequestModel::STATUS_PENDING, 9, '없는 번호로 연결되지 않습니다.', null],
            [RefundRequestModel::STATUS_REJECTED, 8, '이미 신청한 고객입니다.', '신청 이벤트가 서로 달라 중복이 아닙니다.'],
            [RefundRequestModel::STATUS_PENDING, 3, '고객이 신청을 취소했습니다.', null],
        ];

        foreach (array_slice($requests, 0, count($cases)) as $i => $request) {
            [$status, $requested, $reason, $rejected] = $cases[$i];
            $this->db->table('refund_requests')->insert([
                'call_request_id'  => $request['id'],
                'hospital_id'      => $request['hospital_id'],
                'requested_status' => $requested,
                'reason'           => $reason,
                'status'           => $status,
                'reject_reason'    => $rejected,
                'processed_by'     => $rejected === null ? null : $this->adminId(),
                'processed_at'     => $rejected === null ? null : $this->ago(1),
                'created_at'       => $this->ago(3),
                'updated_at'       => $this->ago(1),
            ]);
        }
    }

    /**
     * 샘플 후기는 없는 회원·대상을 가리키고 분석 대기로 남아 있다. 실제 회원·광고·병원에 잇고 분석 결과를 채운다.
     */
    private function analyzeReviews(): void
    {
        // 샘플 후기 순서(1부터) => 플래그. 나머지는 문제없는 후기다
        $flags = [
            6  => ['advertisement'], 7 => ['advertisement'], 8 => ['exaggeration'], 9 => ['exaggeration', 'fake'],
            10 => ['medical_overclaim'], 11 => ['medical_overclaim'], 12 => ['fake'], 13 => ['fake'],
            14 => ['duplicate'], 15 => ['duplicate'], 16 => ['spam'], 20 => ['advertisement', 'exaggeration'],
        ];
        $members = array_column($this->db->table('users')->select('id')->like('email', 'appuser', 'after')
            ->orderBy('id')->get()->getResultArray(), 'id');
        $campaigns = array_column($this->db->table('campaigns')->select('id')->where('status', 'active')
            ->orderBy('id')->get()->getResultArray(), 'id');
        $hospitals = $this->ids('hospitals');

        foreach ($this->db->table('boards')->select('id, type')->orderBy('id')->get()->getResultArray() as $i => $board) {
            $found   = $flags[$i + 1] ?? [];
            $targets = (int) $board['type'] === BoardModel::TYPE_EVENT ? $campaigns : $hospitals;
            $date    = $this->ago($i * 2 + 1);
            $this->db->table('boards')->where('id', $board['id'])->update([
                'user_id'        => $members[$i % count($members)],
                'target_id'      => $targets[$i % count($targets)],
                'ai_sentiment'   => in_array($i + 1, [16, 17, 18], true) ? 'negative' : ($i === 18 ? 'neutral' : 'positive'),
                'ai_trust_score' => $found === [] ? 78 + $i : 12 + $i,
                'ai_flags'       => json_encode($found, JSON_UNESCAPED_UNICODE),
                'ai_reason'      => $found === [] ? '경과와 단점을 함께 적은 구체적인 후기입니다.' : '표현이 과하거나 경험이 구체적이지 않아 확인이 필요합니다.',
                'ai_status'      => BoardModel::AI_STATUS_DONE,
                'created_at'     => $date,
                'updated_at'     => $date,
            ]);
        }
    }

    private function insertAiReports(): void
    {
        $advertiser = (int) ($this->db->table('advertisers')->select('hospital_id')->where('id', 1)->get()->getRowArray()['hospital_id'] ?? 0);
        $agency     = (int) ($this->db->table('advertisers')->select('agency_user_id')->where('id', 1)->get()->getRowArray()['agency_user_id'] ?? 0);
        $scopes     = [[AiReportModel::SCOPE_GLOBAL, null], [AiReportModel::SCOPE_HOSPITAL, $advertiser], [AiReportModel::SCOPE_AGENCY, $agency]];
        $contents   = [
            AiReportModel::TYPE_REVENUE     => ['매출 현황 보고서', "## 요약\n이번 달 충전액은 지난달과 비슷합니다.\n\n## 확인할 점\n- 입금 대기 중인 결제가 있습니다.\n- 신청이 많은 광고에 예산을 더 배분해 보세요."],
            AiReportModel::TYPE_CONSUMPTION => ['광고 소진 보고서', "## 요약\n눈성형 이벤트가 소진의 대부분을 차지합니다.\n\n## 확인할 점\n- 잔액이 줄어드는 속도를 매주 확인하세요.\n- 부재중 신청은 다시 연락하면 전환될 수 있습니다."],
        ];

        foreach ([1, 2, 3] as $days) {
            foreach ($scopes as [$scope, $scopeId]) {
                foreach ($contents as $type => [$title, $content]) {
                    $date = date('Y-m-d', strtotime("-{$days} days"));
                    $this->db->table('ai_reports')->insert([
                        'scope_type'  => $scope,
                        'scope_id'    => $scopeId,
                        'type'        => $type,
                        'title'       => "[예시] {$date} {$title}",
                        'content'     => $content,
                        'report_date' => $date,
                        'meta'        => json_encode(['demo' => true]),
                        'created_at'  => $this->ago($days - 1),
                        'updated_at'  => $this->ago($days - 1),
                    ]);
                }
            }
        }
    }

    private function adminId(): int
    {
        $row = $this->db->table('users')->select('id')->where('username', '데모 관리자')->get()->getRowArray();

        return (int) ($row['id'] ?? 0);
    }

    /**
     * @return list<int>
     */
    private function ids(string $table): array
    {
        return array_map(intval(...), array_column($this->db->table($table)->select('id')->orderBy('id')->get()->getResultArray(), 'id'));
    }

    private function ago(int $days): string
    {
        return date('Y-m-d H:i:s', strtotime("-{$days} days"));
    }
}
