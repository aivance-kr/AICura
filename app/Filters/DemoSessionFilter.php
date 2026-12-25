<?php

declare(strict_types=1);

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Demo;

/**
 * 데모 계정은 예시 데이터를 지키려고 같은 회원 행을 다시 발급한다. 그래서 회원 번호만으로는
 * 지난번 개방 때 로그인한 사람을 가려낼 수 없어, 계정이 바뀌었으면 여기서 로그인을 푼다.
 */
class DemoSessionFilter implements FilterInterface
{
    private const array SESSION_KEYS = ['admin_user', 'portal_user'];

    public function before(RequestInterface $request, $arguments = null)
    {
        if (! config(Demo::class)->enabled) {
            return null;
        }

        $session = session();

        foreach (self::SESSION_KEYS as $key) {
            $login = $session->get($key);
            if (is_array($login) && ! $this->isCurrent($login)) {
                $session->remove($key);
            }
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }

    /**
     * 이메일은 발급할 때마다 새로 만들므로, 로그인할 때의 이메일이 그대로면 이번 개방의 로그인이다.
     *
     * @param array<string, mixed> $login
     */
    private function isCurrent(array $login): bool
    {
        return model(UserModel::class)
            ->where('id', (int) ($login['id'] ?? 0))
            ->where('email', (string) ($login['email'] ?? ''))
            ->where('is_active', 1)
            ->countAllResults() === 1;
    }
}
