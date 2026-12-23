<?php

use App\Database\Migrations\InvalidateSeededPasswords;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Database;

/**
 * `admin:create` 와 시드 비밀번호 무효화.
 *
 * @internal
 */
final class AdminCreateCommandTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use StreamFilterTrait;

    protected $migrate = true;
    protected $refresh = true;
    protected $namespace;

    public function testCreatesLoginableAdminWithPrintedPassword(): void
    {
        command('admin:create new-admin@example.com');

        $user = model(UserModel::class)->findAdminForAuth('new-admin@example.com');
        $this->assertNotNull($user);
        $this->assertSame(UserModel::TYPE_ADMIN, (int) $user['user_type']);
        $this->assertTrue(password_verify($this->printedPassword(), (string) $user['password']));
    }

    public function testExistingAdminNeedsResetOption(): void
    {
        $this->insertUser('admin@example.com', UserModel::TYPE_ADMIN, 'current-pass');

        command('admin:create admin@example.com');
        $this->assertTrue($this->hasPassword('admin@example.com', 'current-pass'));

        command('admin:create admin@example.com --reset');
        $this->assertTrue($this->hasPassword('admin@example.com', $this->printedPassword()));
    }

    public function testMemberIsNeverPromoted(): void
    {
        $this->insertUser('member@example.com', UserModel::TYPE_USER, 'current-pass');

        command('admin:create member@example.com --reset');

        $this->assertNull(model(UserModel::class)->findAdminForAuth('member@example.com'));
        $this->assertTrue($this->hasPassword('member@example.com', 'current-pass'));
    }

    public function testMigrationInvalidatesOnlySeededPasswords(): void
    {
        $this->insertUser('admin@example.com', UserModel::TYPE_ADMIN, 'Admin@2026!');
        $this->insertUser('safe@example.com', UserModel::TYPE_ADMIN, 'changed-already');
        $this->insertUser('sample@aicura.test', UserModel::TYPE_USER, 'password1234');
        $this->insertUser('member@example.com', UserModel::TYPE_USER, 'password1234');

        require_once APPPATH . 'Database/Migrations/2026_12_23_000054_InvalidateSeededPasswords.php';
        (new InvalidateSeededPasswords(Database::forge($this->db)))->up();

        $this->assertFalse($this->hasPassword('admin@example.com', 'Admin@2026!'));
        $this->assertTrue($this->hasPassword('safe@example.com', 'changed-already'));
        $this->assertFalse($this->hasPassword('sample@aicura.test', 'password1234'));
        $this->assertTrue($this->hasPassword('member@example.com', 'password1234'));
    }

    private function insertUser(string $email, int $type, string $password): void
    {
        $this->db->table('users')->insert([
            'email'      => $email, 'username' => '테스트', 'user_type' => $type, 'is_active' => 1,
            'password'   => password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]),
            'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function hasPassword(string $email, string $password): bool
    {
        $user = $this->db->table('users')->where('email', $email)->get()->getRowArray();

        return password_verify($password, (string) $user['password']);
    }

    private function printedPassword(): string
    {
        $this->assertSame(1, preg_match('/\(지금만 표시\): (\S+)/', $this->getStreamFilterBuffer(), $matches));

        return $matches[1];
    }
}
