<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Mi perfil - ServiInmueble</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= base_url('css/sidebar.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/home.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/brand.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/perfil.css') ?>">
  <?= view('partials/theme') ?>
</head>
<body>
  <?= view('partials/sidebar', ['activeNav' => 'perfil', 'isAdministrator' => $isAdministrator]) ?>

  <div class="main-wrapper" id="mainWrapper">
    <header class="topbar">
      <div class="topbar-left"><?= view('partials/brand') ?></div>
      <div class="topbar-right">
        <div class="user-profile">
          <div class="user-avatar"><?= esc(strtoupper(substr(session()->get('user_name') ?? 'U', 0, 1))) ?></div>
          <div class="user-info">
            <div class="user-name"><?= esc(session()->get('user_name') ?? '') ?></div>
            <div class="user-role"><?= esc(session()->get('user_role') ?? '') ?></div>
          </div>
        </div>
      </div>
    </header>

    <main class="content-area profile-page">
      <section class="profile-header">
        <div>
          <div class="profile-eyebrow"><span aria-hidden="true"></span> Configuración de cuenta</div>
          <h1>Mi perfil</h1>
          <p><?= $security ? 'Administrá la contraseña de acceso a tu cuenta.' : 'Consultá y actualizá tus datos personales y de contacto.' ?></p>
        </div>
        <?php if (! $security): ?>
        <button id="profileEditButton" class="btn btn-primary profile-edit-button" type="button" hidden>
          <span class="material-symbols-outlined" aria-hidden="true">edit</span>
          Modificar datos
        </button>
        <?php endif ?>
      </section>

      <?php if (! empty($profileMessage)): ?>
        <div class="access-alert <?= esc($profileMessage['type'], 'attr') ?>" role="status"><?= esc($profileMessage['text']) ?></div>
      <?php endif ?>
      <?php if (! empty($passwordMessage)): ?>
        <div class="access-alert <?= esc($passwordMessage['type'], 'attr') ?>" role="status"><?= esc($passwordMessage['text']) ?></div>
      <?php endif ?>

      <div class="profile-grid">
        <section class="profile-card profile-identity" aria-label="Resumen de la cuenta">
          <div class="profile-avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($profile['nombre'], 0, 1))) ?></div>
          <div class="profile-identity-heading">
            <h2><?= esc(trim($profile['nombre'] . ' ' . $profile['apellido'])) ?></h2>
            <p><?= esc($profile['email']) ?></p>
            <span class="profile-role"><?= esc(session()->get('user_role')) ?></span>
          </div>
          <div class="profile-contact">
            <span><span class="material-symbols-outlined" aria-hidden="true">call</span> Teléfono</span>
            <strong><?= esc($profile['telefono'] ?: 'No informado') ?></strong>
          </div>
        </section>

        <section class="profile-card profile-details" aria-labelledby="profileTitle">
          <nav class="profile-tabs" aria-label="Secciones del perfil">
            <a href="<?= site_url('perfil') ?>" class="profile-section-tab<?= ! $security ? ' active' : '' ?>"<?= ! $security ? ' aria-current="page"' : '' ?>>
              <span class="material-symbols-outlined" aria-hidden="true">person</span> Datos personales
            </a>
            <a href="<?= site_url('perfil/seguridad') ?>" class="profile-section-tab<?= $security ? ' active' : '' ?>"<?= $security ? ' aria-current="page"' : '' ?>>
              <span class="material-symbols-outlined" aria-hidden="true">lock</span> Seguridad y contraseña
            </a>
          </nav>
          <?php if ($security): ?>
          <form method="post" action="<?= site_url('perfil/seguridad') ?>">
            <?= csrf_field() ?>
            <div class="profile-form-heading">
              <div>
                <h2 id="profileTitle">Seguridad y acceso</h2>
                <p>Para cambiar tu contraseña, confirmá primero la contraseña actual.</p>
              </div>
            </div>
            <div class="password-panel">
              <h3>Cambiar contraseña</h3>
              <p>Usá al menos 8 caracteres, un número y un símbolo especial. Máximo 72 bytes.</p>
              <div class="password-fields">
                <?php foreach ([
                    'current_password' => ['Contraseña actual', 'current-password', 'contraseña actual'],
                    'new_password' => ['Nueva contraseña', 'new-password', 'nueva contraseña'],
                    'confirm_password' => ['Confirmar contraseña', 'new-password', 'confirmación de contraseña'],
                ] as $field => [$label, $autocomplete, $visibilityLabel]): ?>
                  <div class="profile-field">
                    <label for="<?= esc($field, 'attr') ?>"><?= esc($label) ?></label>
                    <div class="password-input">
                      <input id="<?= esc($field, 'attr') ?>" name="<?= esc($field, 'attr') ?>" type="password" autocomplete="<?= esc($autocomplete, 'attr') ?>" required<?= $field !== 'current_password' ? ' minlength="8" maxlength="72"' : '' ?><?= isset($passwordErrors[$field]) ? ' aria-invalid="true" aria-describedby="' . esc($field, 'attr') . 'Error"' : '' ?>>
                      <button type="button" class="password-visibility" aria-label="Mostrar <?= esc($visibilityLabel, 'attr') ?>" aria-controls="<?= esc($field, 'attr') ?>" aria-pressed="false" hidden>
                        <span class="material-symbols-outlined" aria-hidden="true">visibility</span>
                      </button>
                    </div>
                    <?php if (isset($passwordErrors[$field])): ?><span class="profile-field-error" id="<?= esc($field, 'attr') ?>Error"><?= esc($passwordErrors[$field]) ?></span><?php endif ?>
                  </div>
                <?php endforeach ?>
              </div>
              <div class="password-actions">
                <button type="submit" class="btn btn-primary">
                  <span class="material-symbols-outlined" aria-hidden="true">lock_reset</span>
                  Actualizar contraseña
                </button>
              </div>
            </div>
          </form>
          <?php else: ?>
          <form id="profileForm" method="post" action="<?= site_url('perfil') ?>" data-has-errors="<?= empty($errors) ? 'false' : 'true' ?>">
            <?= csrf_field() ?>
            <div class="profile-form-heading">
              <div>
                <h2 id="profileTitle">Información personal</h2>
                <p>Actualizá tus datos personales y de contacto.</p>
              </div>
              <span class="profile-mode" id="profileMode" hidden></span>
            </div>
            <div class="profile-fields">
              <div class="profile-field">
                <label for="nombre">Nombre</label>
                <input id="nombre" name="nombre" maxlength="100" autocomplete="given-name" required value="<?= esc($formData['nombre'] ?? $profile['nombre'], 'attr') ?>"<?= isset($errors['nombre']) ? ' aria-invalid="true" aria-describedby="nombreError"' : '' ?>>
                <?php if (isset($errors['nombre'])): ?><span class="profile-field-error" id="nombreError"><?= esc($errors['nombre']) ?></span><?php endif ?>
              </div>
              <div class="profile-field">
                <label for="apellido">Apellido</label>
                <input id="apellido" name="apellido" maxlength="100" autocomplete="family-name" required value="<?= esc($formData['apellido'] ?? $profile['apellido'], 'attr') ?>"<?= isset($errors['apellido']) ? ' aria-invalid="true" aria-describedby="apellidoError"' : '' ?>>
                <?php if (isset($errors['apellido'])): ?><span class="profile-field-error" id="apellidoError"><?= esc($errors['apellido']) ?></span><?php endif ?>
              </div>
              <div class="profile-field">
                <label for="email">Correo electrónico</label>
                <input id="email" name="email" type="email" maxlength="150" autocomplete="email" required value="<?= esc($formData['email'] ?? $profile['email'], 'attr') ?>"<?= isset($errors['email']) ? ' aria-invalid="true" aria-describedby="emailError"' : '' ?>>
                <?php if (isset($errors['email'])): ?><span class="profile-field-error" id="emailError"><?= esc($errors['email']) ?></span><?php endif ?>
              </div>
              <div class="profile-field">
                <label for="telefono">Teléfono <span>(opcional)</span></label>
                <input id="telefono" name="telefono" type="tel" maxlength="30" autocomplete="tel" value="<?= esc($formData['telefono'] ?? $profile['telefono'] ?? '', 'attr') ?>"<?= isset($errors['telefono']) ? ' aria-invalid="true" aria-describedby="telefonoError"' : '' ?>>
                <?php if (isset($errors['telefono'])): ?><span class="profile-field-error" id="telefonoError"><?= esc($errors['telefono']) ?></span><?php endif ?>
              </div>
              <div class="profile-field">
                <label for="profileRole">Rol asignado</label>
                <input id="profileRole" value="<?= esc(session()->get('user_role'), 'attr') ?>" readonly>
              </div>
            </div>
            <div class="profile-actions" id="profileActions">
              <a class="btn btn-secondary" href="<?= site_url('perfil') ?>">Cancelar</a>
              <button type="submit" class="btn btn-primary">
                <span class="material-symbols-outlined" aria-hidden="true">save</span>
                Guardar cambios
              </button>
            </div>
          </form>
          <?php endif ?>
        </section>
      </div>
    </main>
  </div>

  <script src="<?= base_url('js/home.js') ?>"></script>
  <script src="<?= base_url($security ? 'js/perfil-seguridad.js' : 'js/perfil.js') ?>"></script>
</body>
</html>
