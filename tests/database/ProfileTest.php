<?php

use App\Models\RolModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class ProfileTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $refresh = false;

    public function testOwnerCanUpdateOnlyTheirPersonalProfileData(): void
    {
        $owner = $this->createApprovedUser('self-profile-owner@example.test', RolModel::ROLE_OWNER);
        $otherOwner = $this->createApprovedUser('other-profile-owner@example.test', RolModel::ROLE_OWNER);

        $profilePage = $this->withSession(['user_id' => $owner])->get('perfil');
        $profilePage->assertOK();
        $profilePage->assertSee('Mi perfil');
        $body = $profilePage->response()->getBody();
        $this->assertStringContainsString('self-profile-owner@example.test', $body);
        $this->assertStringContainsString('No informado', $body);
        $footerStart = strpos($body, 'class="sidebar-footer"');
        $profileLink = strpos($body, 'title="Mi perfil"', $footerStart);
        $logoutButton = strpos($body, 'title="Cerrar Sesión"', $footerStart);
        $this->assertNotFalse($footerStart);
        $this->assertNotFalse($profileLink);
        $this->assertNotFalse($logoutButton);
        $this->assertLessThan($logoutButton, $profileLink);
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $body, $tokenMatches);
        $this->assertNotEmpty($tokenMatches[1] ?? null);

        $updated = $this->withSession(['user_id' => $owner])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $tokenMatches[1]])
            ->post('perfil', [
                'nombre'           => 'Nombre actualizado',
                'apellido'         => 'Apellido actualizado',
                'email'            => 'self-profile-updated@example.test',
                'telefono'         => '11 5555-0103',
                'role'             => RolModel::ROLE_ADMINISTRATOR,
                'estado_solicitud' => UserModel::REQUEST_APPROVED,
                'user_id'          => $otherOwner,
                'csrf_test_name'   => $tokenMatches[1],
            ]);
        $updated->assertRedirectTo(site_url('perfil'));

        $users = new UserModel();
        $ownerProfile = $users->findPersonalProfile($owner);
        $otherOwnerProfile = $users->findPersonalProfile($otherOwner);
        $ownerIdentity = $users->findAccessIdentityById($owner);
        $otherOwnerIdentity = $users->findAccessIdentityById($otherOwner);

        $this->assertSame('Nombre actualizado', $ownerProfile['nombre']);
        $this->assertSame('self-profile-updated@example.test', $ownerProfile['email']);
        $this->assertSame('11 5555-0103', $ownerProfile['telefono']);
        $this->assertSame(RolModel::ROLE_OWNER, $ownerIdentity['role']);
        $this->assertSame('other-profile-owner@example.test', $otherOwnerProfile['email']);
        $this->assertSame(RolModel::ROLE_OWNER, $otherOwnerIdentity['role']);
    }

    public function testAdministratorCanViewTheirPersonalProfile(): void
    {
        $administrator = $this->createApprovedUser('self-profile-admin@example.test', RolModel::ROLE_ADMINISTRATOR);

        $response = $this->withSession(['user_id' => $administrator])->get('perfil');

        $response->assertOK();
        $response->assertSee('Datos personales');
        $response->assertSee('self-profile-admin@example.test');
    }

    public function testInvalidEmailIsRejectedWithoutChangingTheStoredProfile(): void
    {
        $owner = $this->createApprovedUser('invalid-profile-email@example.test', RolModel::ROLE_OWNER);
        $profilePage = $this->withSession(['user_id' => $owner])->get('perfil');
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $profilePage->response()->getBody(), $tokenMatches);
        $this->assertNotEmpty($tokenMatches[1] ?? null);

        $response = $this->withSession(['user_id' => $owner])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $tokenMatches[1]])
            ->post('perfil', [
                'nombre'          => 'Persona',
                'apellido'        => 'De Prueba',
                'email'           => 'no-es-un-email',
                'telefono'        => '',
                'csrf_test_name'  => $tokenMatches[1],
            ]);
        $response->assertRedirectTo(site_url('perfil'));

        $profile = (new UserModel())->findPersonalProfile($owner);
        $this->assertSame('invalid-profile-email@example.test', $profile['email']);

        $pageWithErrors = $this->withSession()->get('perfil');
        $pageWithErrors->assertSee('data-has-errors="true"');
        $pageWithErrors->assertSee('value="no-es-un-email"');
        $pageWithErrors->assertSee('aria-invalid="true" aria-describedby="emailError"');
    }

    public function testPendingUserCannotOpenPersonalProfile(): void
    {
        $pendingUser = $this->createPendingUser('pending-profile@example.test');

        $response = $this->withSession(['user_id' => $pendingUser])->get('perfil');

        $response->assertStatus(403);
    }

    private function createApprovedUser(string $email, string $role): int
    {
        $userId = $this->createPendingUser($email);

        $this->assertSame(
            UserModel::APPROVAL_SUCCESS,
            (new UserModel())->approvePendingUser($userId, $role)
        );

        return $userId;
    }

    private function createPendingUser(string $email): int
    {
        $result = (new UserModel())->registerWithDefaultRole([
            'nombre'   => 'Persona',
            'apellido' => 'De Prueba',
            'email'    => $email,
            'password' => password_hash('Passw0rd!', PASSWORD_DEFAULT),
            'telefono' => '',
        ]);

        $this->assertSame(UserModel::REGISTRATION_SUCCESS, $result['status']);

        return $result['userId'];
    }
}
