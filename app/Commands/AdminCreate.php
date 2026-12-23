<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * 관리자(user_type=401) 계정을 만들거나 비밀번호를 다시 발급한다.
 * 비밀번호는 셸 기록에 남지 않도록 인자로 받지 않고 무작위로 만들어 한 번만 보여 준다.
 */
class AdminCreate extends BaseCommand
{
    protected $group       = 'AICura';
    protected $name        = 'admin:create';
    protected $description = '관리자 계정을 만들고 임시 비밀번호를 한 번 출력합니다.';
    protected $usage       = 'admin:create <email> [--reset]';
    protected $arguments   = ['email' => '관리자 이메일'];
    protected $options     = ['--reset' => '기존 관리자의 비밀번호를 새로 발급합니다.'];

    public function run(array $params): int
    {
        $email = trim((string) ($params[0] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            CLI::error('올바른 이메일을 지정하세요. 예: php spark admin:create me@example.com');

            return EXIT_USER_INPUT;
        }

        $users = db_connect()->table('users');
        $user  = $users->where('email', $email)->get()->getRowArray();
        $error = $this->refusal($user, array_key_exists('reset', $params));
        if ($error !== null) {
            CLI::error($error);

            return EXIT_USER_INPUT;
        }

        $password = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $now      = date('Y-m-d H:i:s');
        $account  = ['password' => password_hash($password, PASSWORD_DEFAULT), 'updated_at' => $now];

        $isSaved = $user === null
            ? $users->insert([
                ...$account,
                'email'             => $email,
                'username'          => '관리자',
                'user_type'         => UserModel::TYPE_ADMIN,
                'where_from'        => 4, // 어드민
                'provider'          => 9, // 이메일
                'is_agency_account' => 0,
                'is_dormant'        => 1, // 1 이 비휴면
                'is_active'         => 1,
                'created_at'        => $now,
            ])
            : $users->where('id', $user['id'])->update($account);

        if ($isSaved === false) {
            CLI::error('계정을 저장하지 못했습니다.');

            return EXIT_DATABASE;
        }

        CLI::write("완료: {$email}", 'green');
        CLI::write("임시 비밀번호(지금만 표시): {$password}");
        CLI::write('바로 로그인해 설정 화면에서 비밀번호를 바꾸세요.', 'yellow');

        return EXIT_SUCCESS;
    }

    /**
     * @param array<string, mixed>|null $user
     */
    private function refusal(?array $user, bool $isReset): ?string
    {
        return match (true) {
            $user === null                                     => $isReset ? '해당 이메일의 관리자가 없습니다.' : null,
            $user['deleted_at'] !== null                       => '삭제된 계정의 이메일입니다. 다른 이메일을 쓰세요.',
            (int) $user['user_type'] !== UserModel::TYPE_ADMIN => '관리자가 아닌 계정입니다. 다른 이메일을 쓰세요.',
            (int) $user['is_active'] !== 1                     => '비활성화된 관리자입니다. 먼저 다른 관리자가 활성화해야 합니다.',
            ! $isReset                                         => '이미 있는 관리자입니다. 비밀번호를 다시 발급하려면 --reset 을 붙이세요.',
            default                                            => null,
        };
    }
}
