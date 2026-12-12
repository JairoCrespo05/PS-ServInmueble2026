<?php

namespace App\Controllers;

use App\Models\RolModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class PerfilController extends BaseController
{
    public function index(): string|ResponseInterface
    {
        return $this->profilePage(false);
    }

    public function security(): string|ResponseInterface
    {
        return $this->profilePage(true);
    }

    private function profilePage(bool $security): string|ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $profile = (new UserModel())->findPersonalProfile($userId);

        if ($profile === null) {
            return $this->response->setStatusCode(404)->setBody('No se encontró el perfil solicitado.');
        }

        return view('perfil/index.php', [
            'profile' => $profile,
            'isAdministrator' => session()->get('user_role') === RolModel::ROLE_ADMINISTRATOR,
            'errors' => session()->getFlashdata('profileErrors') ?? [],
            'formData' => session()->getFlashdata('profileFormData') ?? [],
            'profileMessage' => session()->getFlashdata('profileMessage'),
            'security' => $security,
            'passwordErrors' => session()->getFlashdata('passwordErrors') ?? [],
            'passwordMessage' => session()->getFlashdata('passwordMessage'),
        ]);
    }

    public function updatePassword(): RedirectResponse
    {
        $data = [];
        foreach (['current_password', 'new_password', 'confirm_password'] as $field) {
            $value = $this->request->getPost($field);
            $data[$field] = is_string($value) ? $value : '';
        }

        $rules = [
            'current_password' => 'required',
            'new_password' => \Config\Validation::PASSWORD_RULE,
            'confirm_password' => 'required|matches[new_password]',
        ];
        $messages = [
            'current_password' => ['required' => 'Ingresá tu contraseña actual.'],
            'new_password' => [
                'required' => 'Ingresá una contraseña nueva.',
                'min_length' => 'La contraseña debe tener al menos 8 caracteres.',
                'max_length' => 'La contraseña no puede superar los 72 caracteres.',
                'regex_match' => 'La contraseña debe incluir al menos un número y un símbolo especial.',
            ],
            'confirm_password' => [
                'required' => 'Confirmá tu contraseña nueva.',
                'matches' => 'Las contraseñas nuevas no coinciden.',
            ],
        ];

        if (! $this->validateData($data, $rules, $messages)) {
            return redirect()->to(site_url('perfil/seguridad'))
                ->with('passwordErrors', $this->validator->getErrors());
        }

        if (strlen($data['new_password']) > 72 || str_contains($data['new_password'], "\0")) {
            return redirect()->to(site_url('perfil/seguridad'))
                ->with('passwordErrors', [
                    'new_password' => 'La contraseña no puede superar los 72 bytes ni contener caracteres nulos.',
                ]);
        }

        $result = (new UserModel())->changePersonalPassword(
            (int) session()->get('user_id'),
            $data['current_password'],
            $data['new_password']
        );

        if ($result === UserModel::PASSWORD_CHANGE_SUCCESS) {
            session()->regenerate(true);

            return redirect()->to(site_url('perfil/seguridad'))
                ->with('passwordMessage', ['type' => 'success', 'text' => 'Tu contraseña se actualizó correctamente.']);
        }

        if ($result === UserModel::PASSWORD_CHANGE_INVALID) {
            return redirect()->to(site_url('perfil/seguridad'))
                ->with('passwordErrors', ['current_password' => 'No se pudo verificar la contraseña actual.']);
        }

        log_message('error', 'No se pudo actualizar la contraseña del perfil.');

        return redirect()->to(site_url('perfil/seguridad'))
            ->with('passwordMessage', ['type' => 'error', 'text' => 'No se pudo actualizar la contraseña. Intentá nuevamente.']);
    }

    public function update(): RedirectResponse|ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        $users = new UserModel();
        $profile = $users->findPersonalProfile($userId);

        if ($profile === null) {
            return $this->response
                ->setStatusCode(404)
                ->setBody('No se encontró el perfil solicitado.');
        }

        $submittedData = [];
        foreach (['nombre', 'apellido', 'email', 'telefono'] as $field) {
            $value = $this->request->getPost($field);
            $submittedData[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        $rules = [
            'nombre'   => 'required|max_length[100]',
            'apellido' => 'required|max_length[100]',
            'email'    => 'required|valid_email|max_length[150]|is_unique[usuarios.email,id,' . $userId . ']',
            'telefono' => 'permit_empty|max_length[30]|regex_match[/^[0-9+() -]{8,30}$/]',
        ];

        if (! $this->validateData($submittedData, $rules)) {
            return redirect()->to(site_url('perfil'))
                ->with('profileErrors', $this->validator->getErrors())
                ->with('profileFormData', $submittedData);
        }

        if (! $users->updatePersonalProfile($userId, $submittedData)) {
            session()->setFlashdata('profileMessage', [
                'type' => 'error',
                'text' => 'No se pudieron guardar los cambios. Intentá nuevamente.',
            ]);

            return redirect()->to(site_url('perfil'));
        }

        session()->setFlashdata('profileMessage', [
            'type' => 'success',
            'text' => 'Tus datos personales se actualizaron correctamente.',
        ]);

        return redirect()->to(site_url('perfil'));
    }
}
