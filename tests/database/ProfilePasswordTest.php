<?php

use App\Models\RolModel;
use App\Models\UserModel;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class ProfilePasswordTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $refresh = false;

    public function testOwnerCanChangeOnlyTheirPassword(): void
    {
        $owner = $this->createUser('password-owner@example.test', RolModel::ROLE_OWNER);
        $other = $this->createUser('password-other@example.test', RolModel::ROLE_OWNER);
        $token = $this->securityToken($owner);
        service('session')->didRegenerate = false;

        $response = $this->withSession(['user_id' => $owner])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $token])
            ->post('perfil/seguridad', [
                'current_password' => 'Passw0rd!',
                'new_password' => 'Nuev0Clave!',
                'confirm_password' => 'Nuev0Clave!',
                'user_id' => $other,
                'csrf_test_name' => $token,
            ]);

        $response->assertRedirectTo(site_url('perfil/seguridad'));
        $this->assertTrue(service('session')->didRegenerate);
        $users = new UserModel();
        $this->assertSame(UserModel::LOGIN_SUCCESS, $users->authenticate('password-owner@example.test', 'Nuev0Clave!')['status']);
        $this->assertSame(UserModel::LOGIN_INVALID_CREDENTIALS, $users->authenticate('password-owner@example.test', 'Passw0rd!')['status']);
        $this->assertSame(UserModel::LOGIN_SUCCESS, $users->authenticate('password-other@example.test', 'Passw0rd!')['status']);
        $page = $this->withSession()->get('perfil/seguridad');
        $page->assertSee('Tu contraseña se actualizó correctamente.');
        $this->assertStringNotContainsString('Nuev0Clave!', $page->response()->getBody());
    }

    public function testInvalidInputsNeverChangePasswordOrPersistSecretsInFormState(): void
    {
        $owner = $this->createUser('password-invalid@example.test', RolModel::ROLE_OWNER);
        $cases = [
            ['wrong', 'Nuev0Clave!', 'Nuev0Clave!', 'current_password'],
            ['Passw0rd!', 'corta', 'corta', 'new_password'],
            ['Passw0rd!', 'Nuev0Clave!', 'Distint0!', 'confirm_password'],
            ['Passw0rd!', str_repeat('á', 36) . '1!', str_repeat('á', 36) . '1!', 'new_password'],
            ['Passw0rd!', "Clave0!\0abc", "Clave0!\0abc", 'new_password'],
        ];

        foreach ($cases as [$current, $new, $confirm, $errorField]) {
            $token = $this->securityToken($owner);
            $response = $this->withSession(['user_id' => $owner])
                ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $token])
                ->post('perfil/seguridad', [
                    'current_password' => $current,
                    'new_password' => $new,
                    'confirm_password' => $confirm,
                    'csrf_test_name' => $token,
                ]);
            $response->assertRedirectTo(site_url('perfil/seguridad'));
            $this->assertArrayHasKey($errorField, session()->getFlashdata('passwordErrors'));
            $this->assertArrayNotHasKey('passwordFormData', $_SESSION);
            $this->assertSame(UserModel::LOGIN_SUCCESS, (new UserModel())->authenticate('password-invalid@example.test', 'Passw0rd!')['status']);
            $errorPage = $this->withSession()->get('perfil/seguridad');
            $errorPage->assertSee('aria-describedby="' . $errorField . 'Error"');
            $this->assertStringNotContainsString('value="Passw0rd!"', $errorPage->response()->getBody());
        }
    }

    public function testSecurityPageRequiresApprovedRoleAndSupportsAdministrator(): void
    {
        $pending = $this->createUser('password-pending@example.test');
        $admin = $this->createUser('password-admin@example.test', RolModel::ROLE_ADMINISTRATOR);

        $this->withSession([])->get('perfil/seguridad')->assertRedirectTo(base_url());
        $this->withSession(['user_id' => $pending])->get('perfil/seguridad')->assertStatus(403);
        $adminPage = $this->withSession(['user_id' => $admin])->get('perfil/seguridad');
        $adminPage->assertOK();
        $adminPage->assertSee('Cambiar contraseña');
        $this->assertStringNotContainsString('Sesiones Activas', $adminPage->response()->getBody());
        $this->assertStringNotContainsString('Autenticación en dos pasos', $adminPage->response()->getBody());

        $token = $this->securityToken($admin);
        $this->withSession([])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $token])
            ->post('perfil/seguridad', [
                'current_password' => 'Passw0rd!',
                'new_password' => 'Nuev0Clave!',
                'confirm_password' => 'Nuev0Clave!',
                'csrf_test_name' => $token,
            ])->assertRedirectTo(base_url());

        $token = $this->securityToken($admin);
        $this->withSession(['user_id' => $pending])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $token])
            ->post('perfil/seguridad', [
                'current_password' => 'Passw0rd!',
                'new_password' => 'Nuev0Clave!',
                'confirm_password' => 'Nuev0Clave!',
                'csrf_test_name' => $token,
            ])->assertStatus(403);

        $token = $this->securityToken($admin);
        $this->withSession(['user_id' => $admin])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $token])
            ->post('perfil/seguridad', [
                'current_password' => 'Passw0rd!',
                'new_password' => 'Nuev0Clave!',
                'confirm_password' => 'Nuev0Clave!',
                'csrf_test_name' => $token,
            ])->assertRedirectTo(site_url('perfil/seguridad'));
        $this->assertSame(
            UserModel::LOGIN_SUCCESS,
            (new UserModel())->authenticate('password-admin@example.test', 'Nuev0Clave!')['status']
        );
    }

    public function testPasswordChangeRequiresCsrf(): void
    {
        $owner = $this->createUser('password-csrf@example.test', RolModel::ROLE_OWNER);
        $this->expectException(SecurityException::class);

        $this->withSession(['user_id' => $owner])->post('perfil/seguridad', [
            'current_password' => 'Passw0rd!',
            'new_password' => 'Nuev0Clave!',
            'confirm_password' => 'Nuev0Clave!',
        ]);
    }

    private function securityToken(int $userId): string
    {
        $page = $this->withSession(['user_id' => $userId])->get('perfil/seguridad');
        $page->assertOK();
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $page->response()->getBody(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        return $matches[1];
    }

    private function createUser(string $email, ?string $role = null): int
    {
        $users = new UserModel();
        $result = $users->registerWithDefaultRole([
            'nombre' => 'Persona',
            'apellido' => 'De Prueba',
            'email' => $email,
            'password' => password_hash('Passw0rd!', PASSWORD_DEFAULT),
            'telefono' => '',
        ]);
        $this->assertSame(UserModel::REGISTRATION_SUCCESS, $result['status']);
        if ($role !== null) {
            $this->assertSame(UserModel::APPROVAL_SUCCESS, $users->approvePendingUser($result['userId'], $role));
        }

        return $result['userId'];
    }
}
