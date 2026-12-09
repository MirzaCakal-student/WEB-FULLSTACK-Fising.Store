<?php

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for AuthService (register + login).
 * AuthDAO is a mock, so no user is ever written to the real database.
 */
#[AllowMockObjectsWithoutExpectations]
final class AuthServiceTest extends TestCase
{
    private AuthDAO&MockObject $authDao;
    private AuthService $service;

    protected function setUp(): void
    {
        $this->authDao = $this->createMock(AuthDAO::class);
        // The service keeps the DAO in two properties; both get the same mock.
        $this->service = make_service(AuthService::class, [
            'auth_dao' => $this->authDao,
            'dao' => $this->authDao,
        ]);
    }

    private static function storedUser(string $password): array
    {
        return [
            'user_id' => 5,
            'email' => 'ana@example.com',
            'role' => 'user',
            'password_hash' => password_hash($password, PASSWORD_BCRYPT),
        ];
    }

    // ---------- login ----------

    public function testLoginWithUnknownEmailFails(): void
    {
        $this->authDao->method('get_user_by_email')->willReturn(false);

        $result = $this->service->login(['email' => 'nobody@example.com', 'password' => 'Secret1']);

        $this->assertSame(['success' => false, 'error' => 'Invalid credentials'], $result);
    }

    public function testLoginWithWrongPasswordFails(): void
    {
        $this->authDao->method('get_user_by_email')->willReturn(self::storedUser('Secret1'));

        $result = $this->service->login(['email' => 'ana@example.com', 'password' => 'secret1']);

        $this->assertFalse($result['success']);
        $this->assertSame('Invalid credentials', $result['error']);
    }

    public function testSuccessfulLoginReturnsTokenAndHidesPasswordHash(): void
    {
        $this->authDao->method('get_user_by_email')->willReturn(self::storedUser('Secret1'));

        $result = $this->service->login(['email' => 'ana@example.com', 'password' => 'Secret1']);

        $this->assertTrue($result['success']);
        $this->assertArrayNotHasKey('password_hash', $result['data']['user']);
        $this->assertMatchesRegularExpression('/^[\w-]+\.[\w-]+\.[\w-]+$/', $result['data']['token']);
    }

    public function testLoginTokenIsValidFor48HoursAndContainsNoHash(): void
    {
        $this->authDao->method('get_user_by_email')->willReturn(self::storedUser('Secret1'));

        $token = $this->service->login(['email' => 'ana@example.com', 'password' => 'Secret1'])['data']['token'];
        $payload = JWT::decode($token, new Key(Config::JWT_SECRET(), 'HS256'));

        $this->assertSame(48 * 60 * 60, $payload->exp - $payload->iat);
        $this->assertSame('ana@example.com', $payload->user->email);
        $this->assertObjectNotHasProperty('password_hash', $payload->user);
    }

    // ---------- register ----------

    public function testRegisterWithoutPasswordFails(): void
    {
        $this->authDao->expects($this->never())->method('insert');

        $result = $this->service->register(['email' => 'ana@example.com']);

        $this->assertSame(['success' => false, 'error' => 'Email and password are required.'], $result);
    }

    public function testRegisterWithExistingEmailFails(): void
    {
        $this->authDao->method('get_user_by_email')->willReturn(self::storedUser('Secret1'));
        $this->authDao->expects($this->never())->method('insert');

        $result = $this->service->register(['email' => 'ana@example.com', 'password' => 'Secret1']);

        $this->assertSame('Email already registered.', $result['error']);
    }

    public function testRegisterStoresOnlyAHashAndDefaultUserRole(): void
    {
        $inserted = null;
        $this->authDao->method('get_user_by_email')
            ->willReturnOnConsecutiveCalls(false, ['user_id' => 9, 'email' => 'new@example.com', 'role' => 'user', 'password_hash' => 'x']);
        $this->authDao->expects($this->once())->method('insert')
            ->willReturnCallback(function (array $row) use (&$inserted) {
                $inserted = $row;
                return 9;
            });

        $result = $this->service->register([
            'email' => 'new@example.com',
            'password' => 'Secret1',
            'confirm_password' => 'Secret1',
        ]);

        $this->assertTrue($result['success']);
        $this->assertArrayNotHasKey('password', $inserted);
        $this->assertArrayNotHasKey('confirm_password', $inserted);
        $this->assertTrue(password_verify('Secret1', $inserted['password_hash']));
        $this->assertSame('user', $inserted['role']);
        $this->assertArrayNotHasKey('password_hash', $result['data']['user']);
    }

    #[Group('known-defect')]
    public function testClientCannotRegisterItselfAsAdmin(): void
    {
        // POST /auth/register passes the request body straight to register().
        // If the body contains "role": "admin", that role is saved unchanged.
        $inserted = null;
        $this->authDao->method('get_user_by_email')
            ->willReturnOnConsecutiveCalls(false, ['user_id' => 9, 'email' => 'evil@example.com', 'role' => 'admin']);
        $this->authDao->method('insert')
            ->willReturnCallback(function (array $row) use (&$inserted) {
                $inserted = $row;
                return 9;
            });

        $this->service->register(['email' => 'evil@example.com', 'password' => 'Secret1', 'role' => 'admin']);

        $this->assertSame('user', $inserted['role']);
    }

    #[Group('known-defect')]
    public function testJwtSecretIsAtLeast256Bits(): void
    {
        // RFC 7518 3.2: an HS256 key must be at least 256 bits (32 bytes).
        // The secret value itself is never printed by this test.
        $this->assertGreaterThanOrEqual(32, strlen(Config::JWT_SECRET()), 'JWT secret is shorter than 32 bytes');
    }
}
