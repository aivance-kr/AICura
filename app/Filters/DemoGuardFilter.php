<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Demo;

/**
 * 데모 모드에서 앱 API·AI 호출·계정 변경 경로를 관리자에게도 막는다. 대상 경로는 Config\Filters 에 둔다.
 * 인자 `write` 를 주면 화면(GET)은 열어 두고 저장 요청만 막는다.
 */
class DemoGuardFilter implements FilterInterface
{
    public const string MESSAGE = '데모 사이트에서는 사용할 수 없는 기능입니다.';

    public function before(RequestInterface $request, $arguments = null)
    {
        if (! config(Demo::class)->enabled) {
            return null;
        }

        $isRead = in_array(strtoupper((string) $request->getMethod()), ['GET', 'HEAD'], true);
        if ($isRead && in_array('write', $arguments ?? [], true)) {
            return null;
        }

        $response = service('response')->setStatusCode(403);
        // 화면 이동이 아닌 fetch 요청은 Accept 에 text/html 을 넣지 않는다
        if (str_contains($request->getHeaderLine('Accept'), 'text/html')) {
            return $response->setBody(view('errors/demo_blocked', ['message' => self::MESSAGE]));
        }

        // CSRF 필터가 먼저 돌아 토큰이 바뀌었으므로 새 값을 함께 줘야 같은 화면의 다음 요청이 통과한다
        return $response->setJSON([
            'success' => false,
            'message' => self::MESSAGE,
            'csrf'    => csrf_hash(),
        ]);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
