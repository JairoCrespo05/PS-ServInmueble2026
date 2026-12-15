<?php
$recentInvoiceProperties = [];
foreach ($recentInvoices ?? [] as $invoice) {
    $recentInvoiceProperties[(int) $invoice['inmueble_id']] = $invoice['alias_nombre'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $isAdministrator ? 'Administración - ServiInmueble' : 'ServiInmueble 2026 — Home / Resumen General' ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= base_url('css/sidebar.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/home.css') ?>?v=<?= hash_file('sha256', FCPATH . 'css/home.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/admin-home.css') ?>?v=<?= hash_file('sha256', FCPATH . 'css/admin-home.css') ?>">
  <?php if ($isAdministrator): ?>
    <link rel="stylesheet" href="<?= base_url('css/facturas.css') ?>?v=<?= filemtime(FCPATH . 'css/facturas.css') ?>">
  <?php endif ?>
  <link rel="stylesheet" href="<?= base_url('css/brand.css') ?>?v=<?= filemtime(FCPATH . 'css/brand.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/support-modal.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/list-pagination.css') ?>?v=<?= filemtime(FCPATH . 'css/list-pagination.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/crud-buttons.css') ?>?v=1">
  <link rel="stylesheet" href="<?= base_url('css/state-colors.css') ?>?v=1">
  <?= view('partials/theme') ?>
</head>
<body>

  <?= view('partials/sidebar', ['activeNav' => 'home', 'isAdministrator' => $isAdministrator]) ?>

  <!-- ================= CONTENEDOR PRINCIPAL ================= -->
  <div class="main-wrapper" id="mainWrapper">
    
    <!-- TOPBAR -->
    <header class="topbar">
      <?= view('partials/brand') ?>
      <?php if (! $isAdministrator): ?>
        <div class="topbar-left">
          <div class="search-box">
            <svg class="icon" style="color: var(--color-text-muted);" viewBox="0 0 24 24">
              <circle cx="11" cy="11" r="8"></circle>
              <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
            <input type="text" id="globalSearch" placeholder="Buscar inmueble, servicio, número de factura..." autocomplete="off">
          </div>
        </div>
      <?php endif ?>

      <div class="topbar-right">
        <?php if (! $isAdministrator): ?>
          <!-- Selector de Inmueble Contextual -->
          <div class="property-picker">
            <svg class="icon" style="color: var(--color-primary-medium);" viewBox="0 0 24 24">
              <path d="M3 21h18"></path>
              <path d="M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"></path>
            </svg>
            <select id="propertySelect" aria-label="Seleccionar inmueble activo">
              <option value="all">Todos los Inmuebles (Cartera Global)</option>
              <?php foreach ($recentInvoiceProperties as $propertyId => $propertyName): ?>
                <option value="<?= esc((string) $propertyId, 'attr') ?>"><?= esc($propertyName) ?></option>
              <?php endforeach ?>
            </select>
          </div>

          <!-- Notificaciones 
          <button class="icon-btn" title="Notificaciones" aria-label="Notificaciones">
            <svg class="icon" viewBox="0 0 24 24">
              <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
              <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
            </svg>
            <span class="notification-dot"></span>
          </button>
          -->
        <?php endif ?>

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

    <!-- ÁREA DE CONTENIDO -->
    <main class="content-area">

      <?php if ($isAdministrator): ?>
        <section class="page-header">
          <div>
            <div class="welcome-badge">Administración</div>
            <h1 class="page-title">Dashboard de administración</h1>
            <p class="page-subtitle">Consultá métricas globales de propietarios, inmuebles, servicios y facturas.</p>
          </div>
        </section>


        <?php
        $adminMonthLabels = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
        $adminChartValues = $adminChartData['values'];
        $adminChartMaximum = max($adminChartValues);
        $adminChartTotal = array_sum($adminChartValues);
        $adminOverdueItems = $adminOverdueInvoices['items'];
        $adminOverduePage = $adminOverdueInvoices['page'];
        $adminOverduePageCount = $adminOverdueInvoices['page_count'];
        $adminOverdueCount = (int) $adminMetrics['invoices_overdue'];
        $adminPendingCount = (int) $adminMetrics['invoices_pending'];
        $adminPendingOnTimeCount = $adminPendingCount - $adminOverdueCount;
        $adminOverduePageUrl = static function (int $page) use ($adminOverdueFilters): string {
            $query = array_filter([
                'buscar_mora' => $adminOverdueFilters['buscar'],
                'desde_mora' => $adminOverdueFilters['desde'],
                'hasta_mora' => $adminOverdueFilters['hasta'],
            ], static fn (string $value): bool => $value !== '');
            $query['pagina_mora'] = $page;

            return site_url('home') . '?' . http_build_query($query) . '#overdue-invoices';
        };
        ?>

        <section class="admin-metric-grid" aria-label="Indicadores globales del sistema">
          <article class="admin-metric-card admin-metric-card-owners">
            <span class="admin-metric-icon material-symbol" aria-hidden="true">groups</span>
            <span class="admin-metric-label">Propietarios aprobados</span>
            <strong id="adminOwnerCount"><?= esc((string) $adminMetrics['owners']) ?></strong>
            <span class="admin-metric-note">Cuentas con rol Propietario</span>
          </article>
          <article class="admin-metric-card admin-metric-card-properties">
            <span class="admin-metric-icon material-symbol" aria-hidden="true">apartment</span>
            <span class="admin-metric-label">Inmuebles</span>
            <strong id="adminPropertyCount"><?= esc((string) ($adminMetrics['properties_active'] + $adminMetrics['properties_inactive'])) ?></strong>
            <span class="admin-metric-note">
              <?= esc((string) $adminMetrics['properties_active']) ?> activos ·
              <?= esc((string) $adminMetrics['properties_inactive']) ?> inactivos
            </span>
          </article>
          <article class="admin-metric-card admin-metric-card-services">
            <span class="admin-metric-icon material-symbol" aria-hidden="true">electrical_services</span>
            <span class="admin-metric-label">Servicios asociados</span>
            <strong id="adminAssociationCount"><?= esc((string) ($adminMetrics['associations_active'] + $adminMetrics['associations_inactive'])) ?></strong>
            <span class="admin-metric-note">
              <?= esc((string) $adminMetrics['associations_active']) ?> activos ·
              <?= esc((string) $adminMetrics['associations_inactive']) ?> inactivos
            </span>
          </article>
          <article class="admin-metric-card admin-metric-card-invoices">
            <span class="admin-metric-icon material-symbol" aria-hidden="true">receipt_long</span>
            <span class="admin-metric-label">Facturas</span>
            <strong id="adminInvoiceCount"><?= esc((string) ($adminMetrics['invoices_pending'] + $adminMetrics['invoices_paid'])) ?></strong>
            <span class="admin-metric-note">
              <?= esc((string) $adminMetrics['invoices_pending']) ?> pendientes ·
              <?= esc((string) $adminMetrics['invoices_paid']) ?> pagadas
            </span>
          </article>
          <article class="admin-metric-card admin-metric-card-danger admin-metric-card-overdue">
            <div class="admin-metric-heading">
              <span class="admin-metric-icon material-symbol" aria-hidden="true">warning</span>
              <span class="admin-metric-label">Mora pendiente</span>
            </div>
            <?php $overdueRate = $adminMetrics['overdue_percentage'] ?? 0; ?>
            <div class="admin-mora-visual">
              <div
                class="invoice-mora-chart<?= $adminMetrics['overdue_percentage'] === null ? ' is-empty' : '' ?>"
                role="img"
                tabindex="0"
                aria-label="<?= esc(
                    ($adminMetrics['overdue_percentage'] === null
                        ? 'Sin datos para calcular la mora. '
                        : number_format($overdueRate, 1, ',', '.') . '% de las facturas pendientes están vencidas. ')
                    . 'Vencidas: ' . number_format($adminOverdueCount, 0, ',', '.')
                    . '. Al día: ' . number_format($adminPendingOnTimeCount, 0, ',', '.')
                    . '. Total pendientes: ' . number_format($adminPendingCount, 0, ',', '.'),
                    'attr'
                ) ?>"
                title="<?= esc(
                    'Vencidas: ' . number_format($adminOverdueCount, 0, ',', '.')
                    . ' | Al día: ' . number_format($adminPendingOnTimeCount, 0, ',', '.')
                    . ' | Total pendientes: ' . number_format($adminPendingCount, 0, ',', '.'),
                    'attr'
                ) ?>"
                style="--mora-porcentaje: <?= esc((string) $overdueRate, 'attr') ?>%"
              >
                <span><?= $adminMetrics['overdue_percentage'] === null
                    ? 'Sin datos'
                    : esc(number_format($overdueRate, 1, ',', '.') . '%') ?></span>
              </div>
            </div>
            <span class="admin-metric-note">
              <?php if ($adminMetrics['overdue_percentage'] === null): ?>
                Sin facturas pendientes para calcular la mora
              <?php else: ?>
                <?= esc((string) $adminMetrics['invoices_overdue']) ?> vencidas de
                <?= esc((string) $adminMetrics['invoices_pending']) ?> pendientes
              <?php endif ?>
            </span>
          </article>
        </section>

        <section
          class="admin-dashboard-card admin-consumption-dashboard"
          aria-labelledby="adminConsumptionTitle"
          id="adminServiceConsumption"
          data-consumption-url="<?= esc(site_url('admin/dashboard/consumo'), 'attr') ?>"
          data-invoice-history-url="<?= esc(site_url('admin/inmuebles'), 'attr') ?>"
        >
          <div class="admin-dashboard-card-header">
            <div class="admin-consumption-heading">
              <span class="admin-feature-icon material-symbol" aria-hidden="true">monitoring</span>
              <div>
                <span class="admin-consumption-eyebrow">Indicador prioritario · <?= esc((string) $adminConsumptionYear) ?></span>
                <h2 id="adminConsumptionTitle">Consumo anual de servicios</h2>
                <p>Identificá de un vistazo qué servicios registran mayor consumo y dónde se concentra.</p>
              </div>
            </div>
            <label class="admin-chart-controls">
              <span>Consultar año</span>
              <select id="adminConsumptionYear">
                <?php foreach ($adminConsumptionYears as $year): ?>
                  <option value="<?= esc((string) $year, 'attr') ?>"<?= $year === $adminConsumptionYear ? ' selected' : '' ?>>
                    <?= esc((string) $year) ?>
                  </option>
                <?php endforeach ?>
              </select>
            </label>
          </div>
          <p id="adminConsumptionStatus" class="admin-chart-status admin-consumption-status" role="status" aria-live="polite">
            Cargando consumos del año <?= esc((string) $adminConsumptionYear) ?>…
          </p>
          <div class="admin-consumption-filters" role="search">
            <label for="adminConsumptionSearch">Buscar servicio, proveedor, unidad, inmueble o propietario</label>
            <input id="adminConsumptionSearch" type="search" maxlength="100" autocomplete="off">
            <span id="adminConsumptionResultCount" aria-live="polite"></span>
          </div>
          <div id="adminConsumptionServices" class="admin-consumption-services"></div>
          <nav id="adminConsumptionPagination" class="list-pagination" aria-label="Páginas de consumos anuales" hidden></nav>
          <button type="button" class="admin-chart-retry" id="adminConsumptionRetry" hidden>Reintentar</button>
        </section>

        <section class="admin-dashboard-card admin-annual-chart" aria-labelledby="adminAnnualChartTitle">
          <div class="admin-dashboard-card-header">
            <div>
              <h2 id="adminAnnualChartTitle">Altas mensuales</h2>
              <p>Compará el movimiento anual por tipo de registro.</p>
            </div>
            <div class="admin-chart-controls">
              <label>
                <span>Año</span>
                <select id="adminChartYear">
                  <?php foreach ($adminChartYears as $year): ?>
                    <option value="<?= esc((string) $year, 'attr') ?>"<?= $year === $adminChartYear ? ' selected' : '' ?>>
                      <?= esc((string) $year) ?>
                    </option>
                  <?php endforeach ?>
                </select>
              </label>
              <label>
                <span>Mostrar</span>
                <select id="adminChartMetric">
                  <option value="properties">Inmuebles</option>
                  <option value="owners">Propietarios aprobados</option>
                  <option value="associations">Servicios asociados</option>
                  <option value="service_types">Tipos de servicio del catálogo</option>
                </select>
              </label>
            </div>
          </div>
          <div
            id="adminDashboardChart"
            class="admin-monthly-chart"
            data-chart-url="<?= esc(site_url('admin/dashboard/grafico'), 'attr') ?>"
          >
            <p id="adminChartStatus" class="admin-chart-status" role="status" aria-live="polite">
              <?= $adminChartTotal === 0
                  ? 'No hay altas de inmuebles para ' . esc((string) $adminChartYear) . '.'
                  : 'Altas mensuales de inmuebles durante ' . esc((string) $adminChartYear) . '.' ?>
            </p>
            <ol id="adminChartMonths" class="admin-chart-months is-animating" aria-label="Altas por mes">
              <?php foreach ($adminMonthLabels as $index => $monthLabel): ?>
                <?php
                $chartValue = $adminChartValues[$index];
                $barHeight = $adminChartMaximum > 0
                    ? max(4, (int) round(($chartValue / $adminChartMaximum) * 120))
                    : 0;
                ?>
                <li class="admin-chart-month" aria-label="<?= esc($monthLabel . ': ' . $chartValue . ' altas', 'attr') ?>">
                  <strong class="admin-chart-value"><?= esc((string) $chartValue) ?></strong>
                  <span class="admin-chart-bar" aria-hidden="true" style="--chart-delay: <?= esc((string) ($index * 35), 'attr') ?>ms; height: <?= esc((string) $barHeight, 'attr') ?>px"></span>
                  <span class="admin-chart-month-label"><?= esc($monthLabel) ?></span>
                </li>
              <?php endforeach ?>
            </ol>
            <button type="button" class="admin-chart-retry" id="adminChartRetry" hidden>Reintentar</button>
          </div>
        </section>

        <section class="admin-dashboard-card" aria-labelledby="adminOverdueTitle" id="overdue-invoices">
          <div class="admin-dashboard-card-header">
            <div>
              <h2 id="adminOverdueTitle">Facturas pendientes vencidas</h2>
              <p>Listado global de propietarios aprobados; incluye facturas vinculadas a registros inactivos.</p>
            </div>
            <span class="admin-overdue-count"><?= esc((string) $adminOverdueInvoices['total']) ?> registros</span>
          </div>
          <form class="admin-overdue-filters" method="get" action="<?= site_url('home') ?>">
            <label>
              <span>Buscar propietario, inmueble o servicio</span>
              <input type="search" name="buscar_mora" maxlength="100" value="<?= esc($adminOverdueFilters['buscar'], 'attr') ?>">
            </label>
            <label>
              <span>Vencimiento desde</span>
              <input type="date" name="desde_mora" value="<?= esc($adminOverdueFilters['desde'], 'attr') ?>">
            </label>
            <label>
              <span>Vencimiento hasta</span>
              <input type="date" name="hasta_mora" value="<?= esc($adminOverdueFilters['hasta'], 'attr') ?>">
            </label>
            <div class="admin-overdue-filter-actions">
              <button type="submit">Buscar</button>
              <a href="<?= esc(site_url('home#overdue-invoices'), 'attr') ?>">Limpiar</a>
            </div>
            <span class="admin-overdue-state-note">Estado incluido: Pendiente vencida</span>
          </form>
          <?php if ($adminOverdueFilters['errores'] !== []): ?>
            <p class="admin-overdue-filter-error" role="alert"><?= esc(implode(' ', $adminOverdueFilters['errores'])) ?></p>
          <?php endif ?>
          <div class="admin-overdue-table-wrapper">
            <table class="admin-overdue-table">
              <thead>
                <tr>
                  <th scope="col">Propietario</th>
                  <th scope="col">Inmueble</th>
                  <th scope="col">Servicio / proveedor</th>
                  <th scope="col">Período</th>
                  <th scope="col">Monto</th>
                  <th scope="col">Vencimiento</th>
                  <th scope="col">Mora</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($adminOverdueItems === []): ?>
                  <tr><td colspan="7" class="admin-overdue-empty">No hay facturas pendientes vencidas.</td></tr>
                <?php else: ?>
                  <?php foreach ($adminOverdueItems as $invoice): ?>
                    <tr>
                      <td><?= esc(trim($invoice['propietario_nombre'] . ' ' . $invoice['propietario_apellido'])) ?></td>
                      <td><?= esc($invoice['alias_nombre']) ?></td>
                      <td>
                        <strong><?= esc($invoice['servicio_nombre']) ?></strong>
                        <small><?= esc($invoice['proveedor']) ?></small>
                      </td>
                      <td><?= esc(date('m/Y', strtotime($invoice['periodo_facturacion']))) ?></td>
                      <td>$ <?= esc(number_format((float) $invoice['monto_total'], 2, ',', '.')) ?> ARS</td>
                      <td><?= esc(date('d/m/Y', strtotime($invoice['fecha_vencimiento_efectivo']))) ?></td>
                      <td><?= esc((string) $invoice['dias_mora']) ?> <?= $invoice['dias_mora'] === 1 ? 'día' : 'días' ?></td>
                    </tr>
                  <?php endforeach ?>
                <?php endif ?>
              </tbody>
            </table>
          </div>
          <?php if ($adminOverduePageCount > 1): ?>
            <nav class="admin-overdue-pagination" aria-label="Paginación de facturas vencidas">
              <?php if ($adminOverduePage > 1): ?>
                <a href="<?= esc($adminOverduePageUrl($adminOverduePage - 1), 'attr') ?>">Anterior</a>
              <?php endif ?>
              <span>Página <?= esc((string) $adminOverduePage) ?> de <?= esc((string) $adminOverduePageCount) ?></span>
              <?php if ($adminOverduePage < $adminOverduePageCount): ?>
                <a href="<?= esc($adminOverduePageUrl($adminOverduePage + 1), 'attr') ?>">Siguiente</a>
              <?php endif ?>
            </nav>
          <?php endif ?>
        </section>

        <dialog
          id="adminInvoiceHistoryDialog"
          class="admin-invoice-history-dialog"
          aria-labelledby="adminInvoiceHistoryTitle"
          aria-describedby="adminInvoiceHistoryStatus"
        >
          <div class="admin-invoice-history-header">
            <div>
              <p class="admin-invoice-history-owner" id="adminInvoiceHistoryOwner"></p>
              <h2 id="adminInvoiceHistoryTitle">Historial de facturas</h2>
            </div>
            <button type="button" id="adminInvoiceHistoryClose" class="admin-dialog-close">Cerrar</button>
          </div>
          <p id="adminInvoiceHistoryStatus" role="status" aria-live="polite"></p>
          <form id="adminInvoiceHistoryFilters" class="admin-invoice-history-filters">
            <label>
              <span>Buscar por servicio, proveedor o período</span>
              <input id="adminInvoiceHistorySearch" type="search" maxlength="100">
            </label>
            <label>
              <span>Estado</span>
              <select id="adminInvoiceHistoryState">
                <option value="">Todos</option>
                <option value="Pendiente">Pendiente</option>
                <option value="Vencida">Vencida</option>
                <option value="Pagada">Pagada</option>
              </select>
            </label>
            <label>
              <span>Vencimiento desde</span>
              <input id="adminInvoiceHistoryFrom" type="date">
            </label>
            <label>
              <span>Vencimiento hasta</span>
              <input id="adminInvoiceHistoryTo" type="date">
            </label>
            <button type="submit">Buscar</button>
            <button type="reset" id="adminInvoiceHistoryReset">Limpiar</button>
          </form>
          <div id="adminInvoiceHistoryContent" class="admin-overdue-table-wrapper" hidden></div>
          <nav id="adminInvoiceHistoryPagination" class="admin-overdue-pagination list-pagination" aria-label="Paginación del historial de facturas" hidden></nav>
          <button type="button" id="adminInvoiceHistoryRetry" class="admin-chart-retry" hidden>Reintentar</button>
        </dialog>


        <section class="admin-shortcuts" aria-label="Funciones administrativas">
          <article class="card admin-shortcut">
            <div>
              <h2 class="card-title">Gestión de usuarios</h2>
              <p class="page-subtitle">Consultá las cuentas registradas y revisá solicitudes pendientes.</p>
            </div>
            <a class="btn btn-primary" href="<?= site_url('usuarios') ?>">Abrir usuarios</a>
          </article>
          <article class="card admin-shortcut">
            <div>
              <h2 class="card-title">Tipos de servicios</h2>
              <p class="page-subtitle">Mantené el catálogo de servicios disponible para los propietarios.</p>
            </div>
            <a class="btn btn-secondary" href="<?= site_url('tipos-servicio') ?>">Abrir catálogo</a>
          </article>
        </section>

        <?php
        $summaryServiceTypes = [];
        $summaryPropertyStates = [];
        $summaryAccountStates = [];
        foreach ($propertySummary as $summaryProperty) {
            $propertyState = $summaryProperty['estado_actividad'] === 'Inactivo' ? 'Dado de baja' : trim((string) $summaryProperty['estado']);
            $accountState = trim((string) $summaryProperty['usuario_estado']);
            $summaryPropertyStates[mb_strtolower($propertyState)] = $propertyState;
            $summaryAccountStates[mb_strtolower($accountState)] = $accountState;

            foreach ($summaryProperty['servicios'] as $summaryService) {
                $serviceType = trim((string) ($summaryService['tipo_servicio'] ?? ''));
                if ($serviceType !== '') {
                    $summaryServiceTypes[mb_strtolower($serviceType)] = $serviceType;
                }
            }
        }
        asort($summaryServiceTypes, SORT_NATURAL | SORT_FLAG_CASE);
        asort($summaryPropertyStates, SORT_NATURAL | SORT_FLAG_CASE);
        asort($summaryAccountStates, SORT_NATURAL | SORT_FLAG_CASE);
        ?>

        <section class="card" aria-labelledby="systemPropertySummaryTitle">
          <div class="card-header">
            <div class="card-title-group">
              <div>
                <h2 class="card-title" id="systemPropertySummaryTitle">Inmuebles, usuarios y servicios</h2>
                <p class="page-subtitle">Relaciones registradas en el sistema, incluidas las bajas lógicas.</p>
              </div>
              <span class="badge-subtle"><?= count($propertySummary ?? []) ?> inmuebles</span>
            </div>
          </div>
          <div class="admin-summary-filter-panel">
            <div class="admin-summary-filter-heading">
              <div>
                <h3>Filtros</h3>
                <p>Combiná criterios para acotar el listado.</p>
              </div>
              <span class="admin-summary-result-count" id="adminSummaryResultCount" aria-live="polite"></span>
            </div>
            <div class="admin-summary-filters" role="group" aria-label="Filtros del listado de inmuebles">
              <label>
                <span>Buscar inmueble, propietario o servicio</span>
                <input id="adminSummarySearch" type="search" maxlength="100" autocomplete="off">
              </label>
              <label>
                <span>Tipo de servicio</span>
                <select id="adminSummaryServiceFilter">
                  <option value="">Todos</option>
                  <?php foreach ($summaryServiceTypes as $value => $label): ?>
                    <option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option>
                  <?php endforeach ?>
                </select>
              </label>
              <label>
                <span>Estado de inmueble</span>
                <select id="adminSummaryPropertyStateFilter">
                  <option value="">Todos</option>
                  <?php foreach ($summaryPropertyStates as $value => $label): ?>
                    <option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option>
                  <?php endforeach ?>
                </select>
              </label>
              <label>
                <span>Estado de cuenta</span>
                <select id="adminSummaryAccountStateFilter">
                  <option value="">Todos</option>
                  <?php foreach ($summaryAccountStates as $value => $label): ?>
                    <option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option>
                  <?php endforeach ?>
                </select>
              </label>
              <button type="button" class="admin-summary-reset" id="adminSummaryResetFilters">Limpiar filtros</button>
            </div>
          </div>
          <div class="table-container">
            <table class="data-table" id="adminPropertySummaryTable">
              <thead>
                <tr>
                  <th scope="col">Inmueble</th>
                  <th scope="col">Estado del inmueble</th>
                  <th scope="col">Usuario asociado</th>
                  <th scope="col">Estado de cuenta</th>
                  <th scope="col">Servicios relacionados</th>
                </tr>
              </thead>
              <tbody>
                <?php if (($propertySummary ?? []) === []): ?>
                  <tr><td colspan="5">Todavía no hay inmuebles registrados.</td></tr>
                <?php else: ?>
                  <?php foreach ($propertySummary as $property): ?>
                    <tr
                      data-summary-row
                      data-property-state="<?= esc(mb_strtolower($property['estado_actividad'] === 'Inactivo' ? 'Dado de baja' : trim((string) $property['estado'])), 'attr') ?>"
                      data-account-state="<?= esc(mb_strtolower(trim((string) $property['usuario_estado'])), 'attr') ?>"
                    >
                      <td>
                        <strong><?= esc($property['alias_nombre']) ?></strong>
                        <br><small><?= esc($property['tipo']) ?></small>
                      </td>
                      <td><?= esc($property['estado'] ?? 'Desconocido') ?><?= $property['estado_actividad'] === 'Inactivo' ? ' (Dado de baja)' : '' ?></td>
                      <td>
                        <?= esc($property['usuario_nombre']) ?>
                        <?php if ($property['usuario_rol'] !== null): ?>
                          <br><small><?= esc($property['usuario_rol']) ?></small>
                        <?php endif ?>
                      </td>
                      <td><?= esc($property['usuario_estado']) ?></td>
                      <td>
                        <?php if ($property['servicios'] === []): ?>
                          Sin servicios asociados.
                        <?php else: ?>
                          <ul data-summary-services>
                            <?php foreach ($property['servicios'] as $service): ?>
                              <li
                                  data-summary-service-row
                                  data-service-category="<?= esc(mb_strtolower(trim((string) ($service['categoria'] ?? ''))), 'attr') ?>"
                                  data-service-type="<?= esc(mb_strtolower(trim((string) ($service['tipo_servicio'] ?? ''))), 'attr') ?>"
                              >
                                <?= esc($service['nombre']) ?>
                                <?php if ($service['tipo_servicio'] !== null): ?>· <?= esc($service['tipo_servicio']) ?><?php endif ?>
                                (<?= esc(trim((string) ($service['categoria'] ?? '')) !== '' ? $service['categoria'] : 'Sin clasificar') ?>)
                                — <?= mb_strtolower(trim((string) $service['estado'])) === 'inactivo' ? 'De baja' : 'Vigente' ?>
                                · Estado operativo efectivo: <?= esc(trim((string) ($service['estado_efectivo'] ?? '')) !== '' ? $service['estado_efectivo'] : 'Desconocido') ?>
                              </li>
                            <?php endforeach ?>
                          </ul>
                          <p class="list-pagination-summary" role="status" aria-live="polite"></p>
                          <nav class="list-pagination" aria-label="Páginas de servicios del inmueble" hidden></nav>
                        <?php endif ?>
                      </td>
                    </tr>
                  <?php endforeach ?>
                <?php endif ?>
                <tr id="adminSummaryNoResults" hidden>
                  <td colspan="5">No se encontraron inmuebles con esos filtros.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p id="adminSummaryPageSummary" class="list-pagination-summary" role="status" aria-live="polite"></p>
          <nav id="adminSummaryPagination" class="list-pagination" aria-label="Páginas de inmuebles y servicios relacionados" hidden></nav>
        </section>
      <?php else: ?>

      <!-- Header de la Pantalla -->
      <section class="page-header">
        <div>
          <div class="welcome-badge">
            <span style="display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--color-status-info);"></span>
            Sincronización Operativa Activa
          </div>
          <h1 class="page-title">Resumen y Control Operativo</h1>
          <p class="page-subtitle">Supervisión integral de consumos, vencimientos de servicios y estado de cuentas en tiempo real.</p>
        </div>

        <div class="header-actions">
          <!--
          <button class="btn btn-secondary" id="btnExportSummary">
            <svg class="icon" viewBox="0 0 24 24">
              <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
              <polyline points="7 10 12 15 17 10"></polyline>
              <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
            Exportar Informe
          </button>
           -->
          <a class="crud-button crud-button--create" id="btnNewInvoice" href="<?= site_url('facturas/nueva') ?>">
            <span class="crud-symbol" aria-hidden="true">add</span>
            Cargar Factura
          </a>
        </div>
      </section>

      <!-- Alerta de Vencimiento Próximo -->
      <?php if ($upcomingInvoice !== null): ?>
        <?php
        $daysUntilDue = (int) $upcomingInvoice['dias_restantes'];
        $dueMessage = $daysUntilDue === 0
            ? 'vence hoy'
            : 'vence en ' . $daysUntilDue . ' ' . ($daysUntilDue === 1 ? 'día' : 'días');
        $upcomingInvoiceUrl = site_url('facturas/' . $upcomingInvoice['factura_id'] . '#payment-title');
        ?>
        <div class="banner-warning">
          <div class="banner-content">
            <svg class="icon" style="color: #D97706; width:22px; height:22px;" viewBox="0 0 24 24">
              <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
              <line x1="12" y1="9" x2="12" y2="13"></line>
              <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
            <div>
              <div class="banner-title">Aviso de Próximo Vencimiento</div>
              <div class="banner-text">
                La factura de <strong><?= esc($upcomingInvoice['alias_nombre'] . ' · ' . $upcomingInvoice['proveedor'] . ' — ' . $upcomingInvoice['servicio_nombre']) ?></strong>
                <?= esc($dueMessage) ?> (<?= esc(date('d/m/Y', strtotime($upcomingInvoice['proximo_vencimiento']))) ?>).
                Importe: <strong>$ <?= esc(number_format((float) $upcomingInvoice['monto_total'], 2, ',', '.')) ?> ARS</strong>.
              </div>
            </div>
          </div>
          <a class="btn-warning-action" id="upcomingInvoiceAction" href="<?= esc($upcomingInvoiceUrl, 'attr') ?>">Pagar Ahora</a>
        </div>
      <?php endif ?>

      <?php if ($dashboardMetrics['overdue_invoice_count'] > 0): ?>
        <section class="overdue-home-alert" aria-labelledby="overdue-home-title">
          <div class="overdue-home-heading">
            <div class="overdue-home-icon material-symbol" aria-hidden="true">priority_high</div>
            <div>
              <p class="overdue-home-eyebrow">Requieren atención</p>
              <h2 id="overdue-home-title">
                <?= esc((string) $dashboardMetrics['overdue_invoice_count']) ?>
                <?= $dashboardMetrics['overdue_invoice_count'] === 1 ? 'factura vencida' : 'facturas vencidas' ?>
              </h2>
              <p>
                Saldo pendiente: <strong>$ <?= esc(number_format($dashboardMetrics['overdue_invoice_amount'], 2, ',', '.')) ?> ARS</strong>
              </p>
            </div>
          </div>
          <ul class="overdue-home-list">
            <?php foreach ($overdueInvoices as $invoice): ?>
              <?php $overdueInvoiceUrl = site_url('facturas/' . $invoice['factura_id'] . '#payment-title'); ?>
              <li>
                <div class="overdue-home-invoice">
                  <strong><?= esc($invoice['alias_nombre']) ?> · <?= esc($invoice['servicio_nombre']) ?></strong>
                  <span><?= esc($invoice['proveedor']) ?> · venció el <?= esc(date('d/m/Y', strtotime($invoice['fecha_vencimiento_efectivo']))) ?></span>
                </div>
                <span class="overdue-home-days"><?= esc((string) $invoice['dias_mora']) ?> <?= $invoice['dias_mora'] === 1 ? 'día' : 'días' ?> de mora</span>
                <a class="overdue-home-action" href="<?= esc($overdueInvoiceUrl, 'attr') ?>">Ver y pagar</a>
              </li>
            <?php endforeach ?>
          </ul>
          <?php if ($dashboardMetrics['overdue_invoice_count'] > count($overdueInvoices)): ?>
            <a class="overdue-home-all" href="<?= site_url('facturas?estado=Vencida') ?>">Ver todas las facturas vencidas</a>
          <?php endif ?>
        </section>
      <?php endif ?>

      <!-- Tarjetas de Métricas Principales (KPIs) -->
      <section class="kpi-grid">
        <!-- KPI 1 -->
        <div class="kpi-card metric-properties">
          <div>
            <div class="kpi-label"><span class="material-symbol" aria-hidden="true">apartment</span>Inmuebles en Gestión</div>
            <div class="kpi-value" id="kpiProperties">
              <?= esc((string) $dashboardMetrics['property_count']) ?>
              <small><?= $dashboardMetrics['property_count'] === 1 ? 'propiedad' : 'propiedades' ?></small>
            </div>
            <div class="kpi-detail" style="color:var(--color-text-muted);">
              Inmuebles activos
            </div>
          </div>
          <div class="kpi-icon-wrap">
            <svg class="icon" viewBox="0 0 24 24"><path d="M3 21h18"></path><path d="M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"></path></svg>
          </div>
        </div>

        <!-- KPI 2 -->
        <div class="kpi-card metric-services">
          <div>
            <div class="kpi-label"><span class="material-symbol" aria-hidden="true">electric_bolt</span>Servicios Activos</div>
            <div class="kpi-value" id="kpiServices">
              <?= esc((string) $dashboardMetrics['active_service_count']) ?>
              <small>contratos</small>
            </div>
            <div class="kpi-detail" style="color:var(--color-text-muted);">
              Asociación activa en inmuebles activos
            </div>
          </div>
          <div class="kpi-icon-wrap">
            <svg class="icon" viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
          </div>
        </div>

        <!-- KPI 3 -->
        <div class="kpi-card metric-payments">
          <div>
            <div class="kpi-label"><span class="material-symbol" aria-hidden="true">receipt_long</span>A Pagar Este Mes</div>
            <div class="kpi-value" id="kpiToPay">
              $ <?= esc(number_format($dashboardMetrics['pending_invoice_amount'], 2, ',', '.')) ?>
              <small>ARS</small>
            </div>
            <div class="kpi-detail warning">
              <svg class="icon" style="width:14px;height:14px;" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
              <?= esc((string) $dashboardMetrics['pending_invoice_count']) ?>
              <?= $dashboardMetrics['pending_invoice_count'] === 1 ? 'factura pendiente' : 'facturas pendientes' ?>
              con vencimiento este mes
            </div>
          </div>
          <div class="kpi-icon-wrap" style="color:var(--color-status-warning); background:var(--color-status-warning-bg);">
            <svg class="icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
          </div>
        </div>

        <!-- KPI 4 -->
        <div class="kpi-card metric-overdue">
          <div>
            <div class="kpi-label"><span class="material-symbol" aria-hidden="true">notification_important</span>Facturas Vencidas</div>
            <div class="kpi-value" id="kpiOverdue">
              <?= esc((string) $dashboardMetrics['overdue_invoice_count']) ?>
              <small><?= $dashboardMetrics['overdue_invoice_count'] === 1 ? 'factura' : 'facturas' ?></small>
            </div>
            <div class="kpi-detail overdue-kpi-detail">
              $ <?= esc(number_format($dashboardMetrics['overdue_invoice_amount'], 2, ',', '.')) ?> ARS pendientes
            </div>
            <a class="kpi-card-link" href="<?= site_url('facturas?estado=Vencida') ?>">Revisar mora <span aria-hidden="true">→</span></a>
          </div>
          <div class="kpi-icon-wrap">
            <span class="material-symbol" aria-hidden="true">warning</span>
          </div>
        </div>

        <!-- KPI 5 -->
        <div class="kpi-card metric-compliance">
          <div>
            <div class="kpi-label"><span class="material-symbol" aria-hidden="true">donut_small</span>Tasa de Cumplimiento</div>
            <?php if ($dashboardMetrics['invoice_count'] === 0): ?>
              <div class="kpi-value" id="kpiCompliance">—</div>
              <div class="kpi-detail" id="kpiComplianceDetail" style="color:var(--color-text-muted);">
                Sin facturas del período actual
              </div>
            <?php else: ?>
              <div class="kpi-value" id="kpiCompliance">
                <?= esc(number_format(
                    $dashboardMetrics['paid_invoice_count'] / $dashboardMetrics['invoice_count'] * 100,
                    1,
                    ',',
                    '.'
                )) ?>%
              </div>
              <div class="kpi-detail" style="color:var(--color-text-muted);">
                <svg class="icon" style="width:14px;height:14px;" viewBox="0 0 24 24"><path d="M3 3v18h18"></path><path d="M18 17V9"></path><path d="M13 17V5"></path><path d="M8 17v-3"></path></svg>
                <span id="kpiComplianceDetail">
                  <?= esc((string) $dashboardMetrics['paid_invoice_count']) ?>
                  de <?= esc((string) $dashboardMetrics['invoice_count']) ?> facturas del período pagadas
                </span>
              </div>
              <div
                class="kpi-compliance-track"
                role="progressbar"
                aria-label="Tasa de cumplimiento de pagos"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="<?= esc((string) round($dashboardMetrics['paid_invoice_count'] / $dashboardMetrics['invoice_count'] * 100, 1), 'attr') ?>"
              >
                <span style="width: <?= esc((string) min(100, max(0, $dashboardMetrics['paid_invoice_count'] / $dashboardMetrics['invoice_count'] * 100)), 'attr') ?>%"></span>
              </div>
            <?php endif ?>
          </div>
          <div class="kpi-icon-wrap">
            <svg class="icon" viewBox="0 0 24 24"><path d="M3 3v18h18"></path><path d="M18 17V9"></path><path d="M13 17V5"></path><path d="M8 17v-3"></path></svg>
          </div>
        </div>
      </section>

      <!-- Layout Central en 2 Columnas -->
      <section class="dashboard-layout">
        
        <!-- Columna Izquierda: Tabla de Facturas Recientes y Vencimientos -->
        <div class="card">
          <div class="card-header">
            <div class="card-title-group">
              <h2 class="card-title">Facturación y Vencimientos Recientes</h2>
              <span class="badge-subtle"><?= count($recentInvoices) ?> <?= count($recentInvoices) === 1 ? 'factura' : 'facturas' ?></span>
            </div>
            <a href="<?= site_url('facturas') ?>" class="card-action-link" id="linkViewAllInvoices">Ver todas las facturas →</a>
          </div>

          <div class="table-container">
            <table class="data-table" id="invoicesTable">
              <thead>
                <tr>
                  <th>Inmueble / Suministro</th>
                  <th>Período</th>
                  <th>Vencimiento</th>
                  <th>Monto</th>
                  <th>Estado</th>
                  <th style="text-align: right;">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php if ($recentInvoices === []): ?>
                  <tr>
                    <td colspan="6">Todavía no hay facturas cargadas. <a href="<?= site_url('facturas/nueva') ?>">Cargar factura</a>.</td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($recentInvoices as $invoice): ?>
                    <?php
                    $status = trim((string) $invoice['estado_visual']);
                    $statusClass = match (mb_strtolower($status)) {
                        'pagada' => 'paid',
                        'pendiente' => 'pending',
                        'vencida' => 'overdue',
                        default => '',
                    };
                    $invoiceUrl = site_url('facturas/' . $invoice['factura_id']);
                    $consumption = $invoice['consumo_periodo'] === null
                        ? ''
                        : number_format((float) $invoice['consumo_periodo'], 3, ',', '.') . ' '
                            . (string) ($invoice['unidad_medida_std'] ?? '');
                    ?>
                    <tr data-invoice-row data-property-id="<?= esc((string) $invoice['inmueble_id'], 'attr') ?>">
                      <td>
                        <div class="property-cell">
                          <span class="property-name"><?= esc($invoice['alias_nombre']) ?></span>
                          <span class="service-tag">
                            <svg class="icon" style="width:12px;height:12px;color:var(--color-status-info);" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path></svg>
                            <?= esc($invoice['proveedor'] . ' · ' . $invoice['servicio_nombre'] . ($consumption !== '' ? ' · ' . $consumption : '')) ?>
                          </span>
                        </div>
                      </td>
                      <td><?= esc(date('m/Y', strtotime($invoice['periodo_facturacion']))) ?></td>
                      <td><strong><?= esc(date('d/m/Y', strtotime($invoice['fecha_vencimiento_efectivo']))) ?></strong></td>
                      <td><strong>$ <?= esc(number_format((float) $invoice['monto_total'], 2, ',', '.')) ?></strong> ARS</td>
                      <td>
                        <span class="status-badge state-color <?= esc($statusClass, 'attr') ?>" data-state-domain="factura" data-state="<?= esc(mb_strtolower($status), 'attr') ?>">
                          <span class="dot"></span> <?= esc($status) ?>
                        </span>
                        <?php if ($status === 'Vencida'): ?>
                          <span class="invoice-overdue-days"><?= esc((string) $invoice['dias_mora']) ?> <?= $invoice['dias_mora'] === 1 ? 'día' : 'días' ?> de mora</span>
                        <?php endif ?>
                      </td>
                      <td style="text-align: right;">
                        <div class="action-icons" style="justify-content: flex-end;">
                          <a class="table-icon-btn" href="<?= esc($invoiceUrl, 'attr') ?>" title="Ver detalle de factura" aria-label="Ver detalle de factura">
                            <svg class="icon" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                          </a>
                          <?php if (mb_strtolower($status) !== 'pagada'): ?>
                            <a class="table-icon-btn" href="<?= esc($invoiceUrl . '#payment-title', 'attr') ?>" title="Registrar pago" aria-label="Registrar pago">
                              <svg class="icon" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2-2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                            </a>
                          <?php endif ?>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach ?>
                <?php endif ?>
                <tr id="invoiceFilterNoResults" hidden>
                  <td colspan="6">No se encontraron facturas con esos filtros.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Columna Derecha: Gráfico de Consumo Semestral y Accesos Rápidos -->
        <div class="side-stack">

          <!-- Gráfico de Consumos (Barras CSS Nativas) 
          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Evolución de Consumo Eléctrico</h2>
              <span class="badge-subtle">Últimos 6 meses</span>
            </div>
            
            <div class="chart-container">
              <div class="chart-bars-wrap">
                <div class="bar-group">
                  <div class="bar-pill" style="height: 55%;" title="Dic: 280 kWh"></div>
                  <span class="bar-label">Dic</span>
                </div>
                <div class="bar-group">
                  <div class="bar-pill" style="height: 70%;" title="Ene: 360 kWh"></div>
                  <span class="bar-label">Ene</span>
                </div>
                <div class="bar-group">
                  <div class="bar-pill" style="height: 85%;" title="Feb: 410 kWh"></div>
                  <span class="bar-label">Feb</span>
                </div>
                <div class="bar-group">
                  <div class="bar-pill" style="height: 60%;" title="Mar: 310 kWh"></div>
                  <span class="bar-label">Mar</span>
                </div>
                <div class="bar-group">
                  <div class="bar-pill" style="height: 50%;" title="Abr: 290 kWh"></div>
                  <span class="bar-label">Abr</span>
                </div>
                <div class="bar-group">
                  <div class="bar-pill active" style="height: 65%;" title="May: 325 kWh (Actual)"></div>
                  <span class="bar-label" style="font-weight:700;color:var(--color-primary-medium);">May</span>
                </div>
              </div>

              <div class="chart-summary">
                <div class="summary-item">
                  <span class="summary-key">Consumo Promedio</span>
                  <span class="summary-val">329 kWh / mes</span>
                </div>
                <div class="summary-item" style="text-align: right;">
                  <span class="summary-key">Variación vs Abr</span>
                  <span class="summary-val" style="color:var(--color-status-success);">+12% Estacional</span>
                </div>
              </div>
            </div>
          </div>

                          -->

          <!-- Accesos Rápidos Operativos -->
          <div class="card">
            <div class="card-header">
              <h2 class="card-title">Acciones Frecuentes</h2>
            </div>
            <div class="shortcuts-grid">
              <a href="<?= esc(site_url('inmuebles'), 'attr') ?>" class="shortcut-card" id="scAddProperty">
                <div class="shortcut-icon">
                  <svg class="icon" viewBox="0 0 24 24"><path d="M3 21h18"></path><path d="M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="10" y1="11" x2="14" y2="11"></line></svg>
                </div>
                <div class="shortcut-title">Gestionar Inmuebles</div>
                <div class="shortcut-desc">ABMC</div>
              </a>

              <a href="<?= esc(site_url('servicios/asociaciones'), 'attr') ?>" class="shortcut-card" id="scAddService">
                <div class="shortcut-icon">
                  <svg class="icon" viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                </div>
                <div class="shortcut-title">Asociar Suministro</div>
                <div class="shortcut-desc">Vincular contrato</div>
              </a>

              <a href="<?= esc(site_url('facturas/informe'), 'attr') ?>" class="shortcut-card" id="scReports">
                <div class="shortcut-icon">
                  <svg class="icon" viewBox="0 0 24 24"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                </div>
                <div class="shortcut-title">Informes de Pago</div>
                <div class="shortcut-desc">Listado de pendientes y pagas </div>
              </a>

              <a href="#supportModal" class="shortcut-card" id="scSupport" data-open-support>
                <div class="shortcut-icon">
                  <svg class="icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                </div>
                <div class="shortcut-title">Centro de Ayuda</div>
                <div class="shortcut-desc">Guía y soporte técnico</div>
              </a>
            </div>

            <div class="info-box">
              <svg class="icon" style="color:var(--color-primary-medium); width:20px;height:20px;" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="16" x2="12" y2="12"></line>
                <line x1="12" y1="8" x2="12.01" y2="8"></line>
              </svg>
              <span>El sistema audita automáticamente saltos atípicos de lectura física para prevenir facturaciones erróneas de los prestadores.</span>
            </div>
          </div>

        </div>

      </section>

      <section
        id="ownerConsumptionReport"
        class="owner-consumption-report"
        aria-labelledby="ownerConsumptionReportTitle"
        data-report-url="<?= esc(site_url('home/consumos'), 'attr') ?>"
      >
        <div class="owner-consumption-report-header">
          <div>
            <p class="consumption-report-eyebrow">Análisis anual</p>
            <h2 id="ownerConsumptionReportTitle">Consumo anual por inmueble</h2>
            <p>Elegí un inmueble para consultar el consumo anual y mensual de cada servicio que utilizó.</p>
          </div>
          <div class="owner-consumption-report-filters">
            <div class="consumption-report-filter">
              <label for="consumptionProperty">Inmueble</label>
              <select id="consumptionProperty" disabled>
                <option value="">Cargando inmuebles…</option>
              </select>
            </div>
            <div class="consumption-report-filter">
              <label for="consumptionCurrentYear">Año a analizar</label>
              <select id="consumptionCurrentYear" disabled>
                <option value="">Cargando años…</option>
              </select>
            </div>
            <div class="consumption-report-filter">
              <label for="consumptionComparisonYear">Comparar con</label>
              <select id="consumptionComparisonYear" disabled>
                <option value="">Cargando años…</option>
              </select>
            </div>
          </div>
        </div>
        <div class="consumption-report-service-filter">
          <label for="consumptionServiceSearch">Buscar servicio, proveedor o unidad</label>
          <input id="consumptionServiceSearch" type="search" maxlength="100" autocomplete="off">
          <span id="consumptionServiceResultCount" role="status" aria-live="polite"></span>
        </div>
        <p id="consumptionReportStatus" class="consumption-report-status" role="status" aria-live="polite">
          Cargando el informe de consumo…
        </p>
        <p id="consumptionReportEmpty" class="consumption-report-empty" hidden></p>
        <a
          id="consumptionReportEmptyAction"
          class="consumption-report-empty-action"
          href="<?= esc(site_url('servicios/asociaciones'), 'attr') ?>"
          hidden
        >Asociar un servicio</a>
        <div id="consumptionReportContent" class="consumption-report-services" hidden></div>
        <nav id="consumptionReportPagination" class="list-pagination" aria-label="Páginas de consumos por servicio" hidden></nav>
        <p class="consumption-report-note">
          Los períodos sin consumo registrado aparecen como “Sin datos”; no se interpretan como cero.
          La comparación suma los consumos de las facturas por período de facturación y conserva la unidad
          de cada servicio.
        </p>
        <button type="button" id="consumptionReportRetry" class="consumption-report-retry" hidden>
          Reintentar
        </button>
      </section>

      <?php endif ?>

    </main>

    <!-- FOOTER -->
    <footer class="app-footer">
      <div>© 2026 ServiInmueble Corp. Todos los derechos reservados. Arquitectura y Gestión Operativa.</div>
      <div class="footer-links">
        <a href="#">Términos del Servicio</a>
        <a href="#">Políticas de Privacidad</a>
        <a href="#supportModal" data-open-support>Centro de Ayuda</a>
      </div>
    </footer>

  </div>

  <?= view('partials/support_modal') ?>
  <!-- ================= JAVASCRIPT VANILLA PURO ================= -->
  <script src="<?= base_url('js/list-pagination.js') ?>?v=<?= hash_file('sha256', FCPATH . 'js/list-pagination.js') ?>"></script>
  <script src="<?= base_url('js/home.js') ?>?v=<?= hash_file('sha256', FCPATH . 'js/home.js') ?>"></script>
  <?php if ($isAdministrator): ?>
    <script src="<?= base_url('js/admin-dashboard.js') ?>?v=<?= hash_file('sha256', FCPATH . 'js/admin-dashboard.js') ?>"></script>
  <?php else: ?>
    <script src="<?= base_url('js/owner-consumption-report.js') ?>?v=<?= hash_file('sha256', FCPATH . 'js/owner-consumption-report.js') ?>"></script>
  <?php endif ?>
  <script src="<?= base_url('js/support-modal.js') ?>"></script>
</body>
</html>
