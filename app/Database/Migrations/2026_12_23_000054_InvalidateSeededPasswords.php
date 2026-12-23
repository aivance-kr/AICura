<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 저장소에 공개돼 있던 시드 비밀번호를 아직 쓰는 계정의 비밀번호를 무효화한다.
 * 다른 데이터가 계정을 참조하므로 계정은 남긴다. 관리자 복구: `php spark admin:create <이메일> --reset`
 */
final class InvalidateSeededPasswords extends Migration
{
    // 과거 시드 값. 이미 공개된 값이라 비교용으로만 남긴다
    private const ADMIN_PASSWORD  = 'Admin@2026!';
    private const SAMPLE_PASSWORD = 'password1234';
    private const TYPE_USER       = 1;

    public function up(): void
    {
        $users = $this->db->table('users');

        // 일반 회원은 직접 고른 비밀번호일 수 있어 운영 계정과 샘플 계정만 본다
        $staff = $users->select('id, password')->where('user_type !=', self::TYPE_USER)->get()->getResultArray();
        $this->invalidate($staff, self::ADMIN_PASSWORD);

        $samples = $users->select('id, password')->like('email', '@aicura.test', 'before')->get()->getResultArray();
        $this->invalidate($samples, self::SAMPLE_PASSWORD);
    }

    public function down(): void
    {
        // 공개된 비밀번호를 되살리지 않는다
    }

    /**
     * @param list<array<string, mixed>> $accounts
     */
    private function invalidate(array $accounts, string $leakedPassword): void
    {
        foreach ($accounts as $account) {
            if (! password_verify($leakedPassword, (string) $account['password'])) {
                continue;
            }

            // 토큰 버전을 올려 이미 발급된 앱 토큰도 끊는다
            $this->db->table('users')
                ->set('auth_token_version', 'auth_token_version + 1', false)
                ->set('password', password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT))
                ->set('updated_at', date('Y-m-d H:i:s'))
                ->where('id', $account['id'])
                ->update();
        }
    }
}
