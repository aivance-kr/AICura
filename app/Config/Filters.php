<?php

declare(strict_types=1);

namespace Config;

use App\Filters\AdminAuthFilter;
use App\Filters\AdminSuperAuthFilter;
use App\Filters\AuthContextFilter;
use App\Filters\DemoGuardFilter;
use App\Filters\DemoSessionFilter;
use App\Filters\JwtAuthFilter;
use App\Filters\OptionalJwtAuthFilter;
use App\Filters\PortalAuthFilter;
use App\Filters\RateLimitFilter;
use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\Cors;
use CodeIgniter\Filters\CSRF;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\ForceHTTPS;
use CodeIgniter\Filters\Honeypot;
use CodeIgniter\Filters\InvalidChars;
use CodeIgniter\Filters\PageCache;
use CodeIgniter\Filters\PerformanceMetrics;
use CodeIgniter\Filters\SecureHeaders;

class Filters extends BaseFilters
{
    /**
     * Configures aliases for Filter classes to
     * make reading things nicer and simpler.
     *
     * @var array<string, class-string|list<class-string>>
     *
     * [filter_name => classname]
     * or [filter_name => [classname1, classname2, ...]]
     */
    public array $aliases = [
        'csrf'          => CSRF::class,
        'toolbar'       => DebugToolbar::class,
        'honeypot'      => Honeypot::class,
        'invalidchars'  => InvalidChars::class,
        'secureheaders' => SecureHeaders::class,
        'cors'          => Cors::class,
        'forcehttps'    => ForceHTTPS::class,
        'pagecache'     => PageCache::class,
        'performance'   => PerformanceMetrics::class,
        'admin_auth'    => AdminAuthFilter::class,
        'admin_super'   => AdminSuperAuthFilter::class,
        'auth_context'  => AuthContextFilter::class,
        'jwt_auth'      => JwtAuthFilter::class,
        'jwt_optional'  => OptionalJwtAuthFilter::class,
        'portal_auth'   => PortalAuthFilter::class,
        'ratelimit'     => RateLimitFilter::class,
        'demo_guard'    => DemoGuardFilter::class,
        'demo_session'  => DemoSessionFilter::class,
    ];

    /**
     * List of special required filters.
     *
     * The filters listed here are special. They are applied before and after
     * other kinds of filters, and always applied even if a route does not exist.
     *
     * Filters set by default provide framework functionality. If removed,
     * those functions will no longer work.
     *
     * @see https://codeigniter.com/user_guide/incoming/filters.html#provided-filters
     *
     * @var array{before: list<string>, after: list<string>}
     */
    public array $required = [
        'before' => [
            'auth_context',
            'forcehttps', // Force Global Secure Requests
            'pagecache',  // Web Page Caching
        ],
        'after' => [
            'auth_context',
            'pagecache',   // Web Page Caching
            'performance', // Performance Metrics
            'toolbar',     // Debug Toolbar
        ],
    ];

    /**
     * List of filter aliases that are always
     * applied before and after every request.
     *
     * @var array{
     *     before: array<string, array{except: list<string>|string}>|list<string>,
     *     after: array<string, array{except: list<string>|string}>|list<string>
     * }
     */
    public array $globals = [
        'before' => [
            // 라우트별 인증 필터보다 먼저 돌아, 지난번 개방 때의 데모 로그인을 푼다
            'demo_session',
            // 'honeypot',
            'csrf' => ['except' => ['api/*']],
            // 'invalidchars',
        ],
        'after' => [
            // 'honeypot',
            // 'secureheaders',
        ],
    ];

    /**
     * List of filter aliases that works on a
     * particular HTTP method (GET, POST, etc.).
     *
     * Example:
     * 'POST' => ['foo', 'bar']
     *
     * If you use this, you should disable auto-routing because auto-routing
     * permits any HTTP method to access a controller. Accessing the controller
     * with a method you don't expect could bypass the filter.
     *
     * @var array<string, list<string>>
     */
    public array $methods = [];

    /**
     * List of filter aliases that should run on any
     * before or after URI patterns.
     *
     * Example:
     * 'isLoggedIn' => ['before' => ['account/*', 'profiles/*']]
     *
     * @var array<string, array<string, list<string>>>
     */
    public array $filters = [
        // 공개 로그 수집 엔드포인트 — IP 당 분당 60회 (이슈 #115)
        'ratelimit' => ['before' => ['api/v1/logs']],
        // 데모 모드에서 관리자에게도 막는 경로(데모 모드가 아니면 아무것도 하지 않는다)
        'demo_guard' => ['before' => ['api', 'api/*', 'indexnow-key.txt', 'BingSiteAuth.xml']],
        // 데모 모드에서 화면은 보여 주고 저장·AI 호출만 막는 경로
        'demo_guard:write' => ['before' => [
            'admin/settings/*', 'portal/profile', 'portal/profile/*', 'admin/users/*',
            'admin/campaigns/suggest-copy', 'admin/reports/ai/generate',
            'admin/reviews/*/recheck', 'admin/boards/*/reanalyze',
        ]],
    ];
}
