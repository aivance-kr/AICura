<?php

declare(strict_types=1);

namespace Config;

use App\Models\UserModel;
use CodeIgniter\Config\BaseConfig;

/**
 * 닫힌 테스트 사이트를 컨테이너로 잠깐 여는 데모 모드. env `demo.enabled` 로만 켠다.
 */
class Demo extends BaseConfig
{
    /**
     * 데모 계정 행을 가리키는 username(화면에 보이는 이름). 개방할 때마다 이메일(로그인 아이디)과 비밀번호는
     * 바꾸지만 예시 광고주·계약이 회원 번호에 묶여 있어 행은 그대로 둔다.
     */
    public const array ACCOUNTS = [
        '데모 관리자' => ['label' => '관리자', 'user_type' => UserModel::TYPE_ADMIN, 'is_agency_account' => 0, 'login' => 'admin/login'],
        '데모 광고주' => ['label' => '광고주', 'user_type' => UserModel::TYPE_HOSPITAL_AD, 'is_agency_account' => 0, 'login' => 'portal/login'],
        '데모 대행사' => ['label' => '대행사', 'user_type' => UserModel::TYPE_USER, 'is_agency_account' => 1, 'login' => 'portal/login'],
    ];

    public bool $enabled = false;
}
