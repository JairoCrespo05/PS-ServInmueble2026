<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Inmuebles del usuario - ServiInmueble</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= base_url('css/home.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/sidebar.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/brand.css') ?>?v=<?= filemtime(FCPATH . 'css/brand.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/usuarios.css') ?>?v=3">
  <link rel="stylesheet" href="<?= base_url('css/list-pagination.css') ?>?v=<?= filemtime(FCPATH . 'css/list-pagination.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/state-colors.css') ?>?v=1">
  <?= view('partials/theme') ?>
</head>
<body class="user-properties-page">
  <?= view('partials/sidebar', ['activeNav' => 'usuarios', 'isAdministrator' => true]) ?>

  <div class="main-wrapper" id="mainWrapper">
    <header class="topbar">
      <div class="topbar-left"><?= view('partials/brand') ?></div>
      <div class="topbar-right">
        <!-- Perfil Usuario -->
        <div class="user-profile">
          <div class="user-avatar"><?= esc(strtoupper(substr(session()->get('user_name') ?? 'U', 0, 1))) ?></div>
          <div class="user-info">
          <div class="user-name"><?= esc(session()->get('user_name') ?? '') ?></div>
            <div class="user-role"><?= esc(session()->get('user_role') ?? '') ?></div>
          </div>
        </div>
      </div>
    </header>

    <main class="content-area">
      <section class="page-header">
        <div>
          <div class="welcome-badge">Inmuebles asociados</div>
          <h1 class="page-title"><?= esc(trim($user['nombre'] . ' ' . $user['apellido'])) ?></h1>
          <p class="page-subtitle"><?= esc($user['email']) ?></p>
          <div class="user-properties-summary">
            <span><?= count($properties) ?> <?= count($properties) === 1 ? 'inmueble asociado' : 'inmuebles asociados' ?></span>
            <?php if (! $user['activo']): ?><span class="user-account-inactive">Cuenta dada de baja</span><?php endif ?>
          </div>
        </div>
        <a class="btn btn-secondary" href="<?= site_url('usuarios') ?>">Volver al listado</a>
      </section>

      <section class="user-property-list" aria-labelledby="userPropertiesTitle">
        <div class="user-property-list-header">
          <div>
            <h2 id="userPropertiesTitle">Inmuebles e historial</h2>
            <p>Detalle de las propiedades y los servicios asociados a esta cuenta.</p>
          </div>
        </div>
        <?php if ($properties === []): ?>
          <div class="user-property-empty">
            <span class="user-property-empty-icon" aria-hidden="true">apartment</span>
            <h3>Sin inmuebles asociados</h3>
            <p>Este usuario todavía no tiene propiedades para mostrar.</p>
          </div>
        <?php else: ?>
          <div class="user-properties-filters" role="search">
            <label for="userPropertiesSearch">Buscar inmueble, ubicación o servicio</label>
            <input id="userPropertiesSearch" type="search" maxlength="100" autocomplete="off">
            <span id="userPropertiesPageSummary" class="list-pagination-summary" role="status" aria-live="polite"></span>
          </div>
          <div class="user-property-grid">
            <?php foreach ($properties as $property): ?>
              <?php
                $propertyServices = $servicesByProperty[(int) $property['id']] ?? [];
                $isInactive = $property['estado_actividad'] === 'Inactivo';
                $propertyType = (string) $property['tipo'];
                $propertyIcon = match (mb_strtolower($propertyType)) {
                    'casa' => 'home',
                    'departamento' => 'apartment',
                    default => 'storefront',
                };
                $address = trim(
                    $property['calle'] . ' ' . $property['numero']
                    . (trim((string) ($property['piso_dpto'] ?? '')) !== '' ? ', ' . $property['piso_dpto'] : '')
                    . ' · ' . $property['ciudad']
                    . (! empty($property['provincia']) ? ', ' . $property['provincia'] : '')
                );
                $propertyState = trim((string) ($property['estado'] ?? ''));
              ?>
              <article class="user-property-card" data-user-property-card>
                <header class="user-property-card-header">
                  <div class="user-property-identity">
                    <span class="user-property-icon" aria-hidden="true"><?= esc($propertyIcon) ?></span>
                    <div class="user-property-title">
                      <h3><?= esc($property['alias_nombre']) ?></h3>
                      <span>ID: INM-<?= esc(str_pad((string) $property['id'], 4, '0', STR_PAD_LEFT)) ?></span>
                    </div>
                  </div>
                  <div class="user-property-statuses">
                    <?php if ($isInactive): ?>
                      <span class="user-property-badge state-color" data-state-domain="inmueble" data-state="dado de baja">Dado de baja</span>
                    <?php else: ?>
                      <span class="user-property-badge state-color" data-state-domain="inmueble" data-state="<?= esc(mb_strtolower($propertyState !== '' ? $propertyState : 'desconocido'), 'attr') ?>">
                        <?= esc($propertyState !== '' ? $propertyState : 'Desconocido') ?>
                      </span>
                    <?php endif ?>
                  </div>
                </header>

                <p class="user-property-address">
                  <span class="user-property-symbol" aria-hidden="true">location_on</span>
                  <span><?= esc($address) ?></span>
                </p>

                <dl class="user-property-facts">
                  <div>
                    <dt>Tipo de inmueble</dt>
                    <dd><?= esc($propertyType) ?></dd>
                  </div>
                  <div>
                    <dt>Superficie</dt>
                    <dd><?= esc(number_format((float) $property['superficie'], 2, ',', '.')) ?> m²</dd>
                  </div>
                </dl>

                <section class="user-property-services" aria-label="Servicios asociados">
                  <div class="user-property-services-heading">
                    <h4>Servicios asociados</h4>
                    <span><?= count($propertyServices) ?></span>
                  </div>
                  <?php if ($propertyServices === []): ?>
                    <p class="user-property-no-services">Sin servicios asociados.</p>
                  <?php else: ?>
                    <ul data-user-property-services>
                      <?php foreach ($propertyServices as $service): ?>
                        <?php $associationInactive = mb_strtolower(trim((string) $service['estado_asociacion'])) === 'inactivo'; ?>
                        <li data-user-property-service-row>
                          <span class="user-property-service-name"><?= esc($service['servicio_nombre']) ?></span>
                          <small><?= esc($service['servicio_tipo'] ?? '') ?> · <?= esc(trim((string) ($service['servicio_categoria'] ?? '')) !== '' ? $service['servicio_categoria'] : 'Sin clasificar') ?></small>
                          <span class="user-property-badge state-color" data-state-domain="vinculo" data-state="<?= $associationInactive ? 'inactivo' : 'activo' ?>">
                            <?= $associationInactive ? 'De baja' : 'Vigente' ?>
                          </span>
                          <span class="user-property-service-state">
                            Estado operativo: <?= esc(trim((string) ($service['estado_efectivo'] ?? '')) !== '' ? $service['estado_efectivo'] : 'Desconocido') ?>
                          </span>
                        </li>
                      <?php endforeach ?>
                    </ul>
                    <p class="list-pagination-summary" role="status" aria-live="polite"></p>
                    <nav class="list-pagination" aria-label="Páginas de servicios asociados" hidden></nav>
                  <?php endif ?>
                </section>
              </article>
            <?php endforeach ?>
          </div>
          <p id="userPropertiesNoResults" class="user-property-empty" hidden>No se encontraron inmuebles con ese criterio.</p>
          <nav id="userPropertiesPagination" class="list-pagination" aria-label="Páginas de inmuebles del usuario" hidden></nav>
        <?php endif ?>
      </section>
    </main>
  </div>

  <script src="<?= base_url('js/home.js') ?>"></script>
  <script src="<?= base_url('js/list-pagination.js') ?>?v=<?= hash_file('sha256', FCPATH . 'js/list-pagination.js') ?>"></script>
  <script src="<?= base_url('js/user-properties.js') ?>?v=<?= hash_file('sha256', FCPATH . 'js/user-properties.js') ?>"></script>
</body>
</html>
