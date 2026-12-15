<?php

$formatAmount = static fn ($value): string => '$ ' . number_format((float) $value, 2, ',', '.');
$formatDate = static fn ($value): string => $value ? date('d/m/Y', strtotime($value)) : '—';
$formatPeriod = static fn ($value): string => $value ? date('m/Y', strtotime($value)) : '—';
$pageUrl = static function (int $page, string $pageParameter, string $anchor) use ($buscar, $estado, $desde, $hasta): string {
    $query = array_filter([
        'buscar' => $buscar,
        'estado' => $estado,
        'desde' => $desde,
        'hasta' => $hasta,
    ], static fn (string $value): bool => $value !== '');
    $query[$pageParameter] = $page;

    return site_url('facturas/informe') . '?' . http_build_query($query) . '#' . $anchor;
};
$renderPagination = static function (array $pageData, string $pageParameter, string $anchor, string $label) use ($pageUrl): void {
    if ($pageData['page_count'] <= 1) {
        return;
    }
    ?>
    <nav class="invoice-pagination" aria-label="Páginas de <?= esc($label) ?>">
      <?php if ($pageData['page'] > 1): ?>
        <a href="<?= esc($pageUrl($pageData['page'] - 1, $pageParameter, $anchor), 'attr') ?>">Anterior</a>
      <?php endif ?>
      <span>Página <?= esc((string) $pageData['page']) ?> de <?= esc((string) $pageData['page_count']) ?> · <?= esc((string) $pageData['total']) ?> registros</span>
      <?php if ($pageData['page'] < $pageData['page_count']): ?>
        <a href="<?= esc($pageUrl($pageData['page'] + 1, $pageParameter, $anchor), 'attr') ?>">Siguiente</a>
      <?php endif ?>
    </nav>
    <?php
};

$renderRows = static function (array $invoices, string $dateField = 'fecha_vencimiento_efectivo') use ($formatAmount, $formatDate, $formatPeriod): void {
    foreach ($invoices as $invoice): ?>
      <tr>
        <td><?= esc($formatPeriod($invoice['periodo_facturacion'])) ?></td>
        <td>
          <strong><?= esc($invoice['alias_nombre']) ?></strong>
          <span class="invoice-secondary"><?= esc($invoice['servicio_nombre'] . ' · ' . $invoice['proveedor']) ?></span>
        </td>
        <td><?= esc($formatAmount($invoice['monto_total'])) ?></td>

        <td><?= esc($formatDate($invoice[$dateField] ?? null)) ?></td>

        <td>
          <a class="crud-button crud-button--icon crud-button--detail"
            href="<?= site_url('facturas/' . $invoice['factura_id']) ?>"
            title="Ver detalle de factura"
            aria-label="Ver detalle de <?= esc($invoice['servicio_nombre'] . ' ' . $formatPeriod($invoice['periodo_facturacion']), 'attr') ?>">
            <?= view('partials/crud_icon', ['entity' => 'receipt_long', 'action' => 'visibility']) ?>
          </a>
        </td>

      </tr>
    <?php endforeach;
};

?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Informe de facturación | ServiInmueble</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= base_url('css/sidebar.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/servicios.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/invoice-shell.css') ?>?v=<?= filemtime(FCPATH . 'css/invoice-shell.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/facturas.css') ?>?v=<?= filemtime(FCPATH . 'css/facturas.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/brand.css') ?>?v=<?= filemtime(FCPATH . 'css/brand.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/crud-buttons.css') ?>?v=1">
  <?= view('partials/theme') ?>
</head>
<body>
  <?= view('partials/sidebar', ['activeNav' => 'informe-facturas', 'isAdministrator' => false]) ?>
  <div class="workspace">
    <header class="topbar">
      <?= view('partials/brand') ?>
      <span class="top-context">Gestión patrimonial&nbsp; / &nbsp;Informe de facturación</span>
      <div class="user-profile">
        <div class="user-avatar"><?= esc(strtoupper(substr(session()->get('user_name') ?? 'U', 0, 1))) ?></div>
        <div class="user-info">
          <div class="user-name"><?= esc(session()->get('user_name') ?? '') ?></div>
          <div class="user-role"><?= esc(session()->get('user_role') ?? '') ?></div>
        </div>
      </div>
    </header>
    <main class="page">
      <section class="page-head">
        <div>
          <p class="eyebrow">Facturas</p>
          <h1>Informe de facturación</h1>
          <p class="subtitle">Importes y estados de las facturas de tus inmuebles.</p>
        </div>
        <div class="actions">
          <a class="button secondary" href="<?= site_url('facturas') ?>"><span class="icon" aria-hidden="true">arrow_back</span>Volver a facturas</a>
        </div>
      </section>

      <?= view('facturas/_dashboard', ['dashboard' => $dashboard]) ?>

      <p class="invoice-results-count invoice-report-results-count" role="status">
        <?php if ($buscar !== ''): ?>
          La búsqueda coincide con <?= esc($totalCoincidencias) ?> de <?= esc($totalFacturas) ?> facturas:
          <?= esc($coincidenciasPendientes) ?> <?= $coincidenciasPendientes === 1 ? 'pendiente' : 'pendientes' ?>
          , <?= esc($coincidenciasVencidas) ?> <?= $coincidenciasVencidas === 1 ? 'vencida' : 'vencidas' ?>
          y <?= esc($coincidenciasPagadas) ?> <?= $coincidenciasPagadas === 1 ? 'pagada' : 'pagadas' ?>.
        <?php else: ?>
          <?= esc($totalFacturas) ?> <?= $totalFacturas === 1 ? 'factura' : 'facturas' ?> en total:
          <?= esc($cantidadPendiente) ?> <?= $cantidadPendiente === 1 ? 'pendiente' : 'pendientes' ?>
          , <?= esc($cantidadVencida) ?> <?= $cantidadVencida === 1 ? 'vencida' : 'vencidas' ?>
          y <?= esc($cantidadPagada) ?> <?= $cantidadPagada === 1 ? 'pagada' : 'pagadas' ?>.
        <?php endif ?>
        Los importes resumen los estados y fechas seleccionados; la búsqueda se aplica a los listados.
      </p>

      <section class="invoice-report-totals" aria-label="Totales de facturación">
        <article class="service-card invoice-total-card pending">
          <div class="invoice-total-heading">
            <span class="invoice-total-icon icon" aria-hidden="true">schedule</span>
            <span class="invoice-total-label">Total pendiente</span>
          </div>
          <strong><?= esc($formatAmount($totalPendiente)) ?></strong>
          <span class="invoice-total-count"><?= esc($cantidadPendiente) ?> <?= $cantidadPendiente === 1 ? 'factura' : 'facturas' ?> en total</span>
        </article>
        <article class="service-card invoice-total-card overdue">
          <div class="invoice-total-heading">
            <span class="invoice-total-icon icon" aria-hidden="true">warning</span>
            <span class="invoice-total-label">Total vencido</span>
          </div>
          <strong><?= esc($formatAmount($totalVencido)) ?></strong>
          <span class="invoice-total-count"><?= esc($cantidadVencida) ?> <?= $cantidadVencida === 1 ? 'factura' : 'facturas' ?> en total</span>
        </article>
        <article class="service-card invoice-total-card paid">
          <div class="invoice-total-heading">
            <span class="invoice-total-icon icon" aria-hidden="true">task_alt</span>
            <span class="invoice-total-label">Total pagado</span>
          </div>
          <strong><?= esc($formatAmount($totalPagado)) ?></strong>
          <span class="invoice-total-count"><?= esc($cantidadPagada) ?> <?= $cantidadPagada === 1 ? 'factura' : 'facturas' ?> en total</span>
        </article>
      </section>

      
      <?= view('facturas/_filters', [
        'action' => site_url('facturas/informe'),
        'buscar' => $buscar,
        'estado' => $estado,
        'desde' => $desde,
        'hasta' => $hasta,
        'filterErrors' => $filterErrors,
      ]) ?>

      <section class="service-card invoice-report-section" aria-labelledby="pending-invoices-title">
        <div class="invoice-list-head">
          <div class="invoice-report-heading">
            <span class="invoice-section-icon pending icon" aria-hidden="true">schedule</span>
            <div>
              <h2 id="pending-invoices-title">Facturas pendientes</h2>
              <p>Total filtrado: <strong><?= esc($formatAmount($totalPendiente)) ?></strong></p>
            </div>
          </div>
        </div>
        <?php if ($pendientes === []): ?>
          <p class="invoice-report-empty" role="status">
            <?php if ($buscar !== ''): ?>
              No hay facturas pendientes que coincidan con esta búsqueda.
            <?php elseif ($cantidadPendiente === 0): ?>
              No tenés facturas pendientes dentro de los filtros seleccionados.
            <?php else: ?>
              No hay facturas pendientes que coincidan con esta búsqueda.
            <?php endif ?>
          </p>
        <?php else: ?>
          <div class="table-scroll" role="region" aria-label="Listado de facturas pendientes" tabindex="0">
            <table class="invoice-table">
              <thead><tr><th scope="col">Período</th><th scope="col">Inmueble y servicio</th><th scope="col">Importe</th><th scope="col">Vencimiento</th><th scope="col">Detalle</th></tr></thead>
              <tbody><?php $renderRows($pendientes) ?></tbody>
            </table>
          </div>
        <?php endif ?>
        <?php $renderPagination($pagePendientes, 'pendientes_page', 'pending-invoices-title', 'facturas pendientes') ?>
      </section>

      <section class="service-card invoice-report-section" aria-labelledby="overdue-invoices-title">
        <div class="invoice-list-head">
          <div class="invoice-report-heading">
            <span class="invoice-section-icon overdue icon" aria-hidden="true">warning</span>
            <div>
              <h2 id="overdue-invoices-title">Facturas vencidas</h2>
              <p>Total filtrado: <strong><?= esc($formatAmount($totalVencido)) ?></strong></p>
            </div>
          </div>
        </div>
        <?php if ($vencidas === []): ?>
          <p class="invoice-report-empty" role="status">
            <?php if ($buscar !== ''): ?>
              No hay facturas vencidas que coincidan con esta búsqueda.
            <?php elseif ($cantidadVencida === 0): ?>
              No tenés facturas vencidas dentro de los filtros seleccionados.
            <?php else: ?>
              No hay facturas vencidas que coincidan con esta búsqueda.
            <?php endif ?>
          </p>
        <?php else: ?>
          <div class="table-scroll" role="region" aria-label="Listado de facturas vencidas" tabindex="0">
            <table class="invoice-table">
              <thead><tr><th scope="col">Período</th><th scope="col">Inmueble y servicio</th><th scope="col">Importe</th><th scope="col">Vencimiento</th><th scope="col">Mora</th><th scope="col">Detalle</th></tr></thead>
              <tbody>
                <?php foreach ($vencidas as $invoice): ?>
                  <tr>
                    <td><?= esc($formatPeriod($invoice['periodo_facturacion'])) ?></td>
                    <td>
                      <strong><?= esc($invoice['alias_nombre']) ?></strong>
                      <span class="invoice-secondary"><?= esc($invoice['servicio_nombre'] . ' · ' . $invoice['proveedor']) ?></span>
                    </td>
                    <td><?= esc($formatAmount($invoice['monto_total'])) ?></td>
                    <td><?= esc($formatDate($invoice['fecha_vencimiento_efectivo'])) ?></td>
                    <td><span class="invoice-status overdue"><?= esc($invoice['dias_mora']) ?> <?= $invoice['dias_mora'] === 1 ? 'día' : 'días' ?></span></td>
                    <td><a class="invoice-detail-link" href="<?= site_url('facturas/' . $invoice['factura_id']) ?>" aria-label="Ver detalle de factura vencida de <?= esc($invoice['servicio_nombre'] . ' ' . $formatPeriod($invoice['periodo_facturacion']), 'attr') ?>"><span class="icon" aria-hidden="true">visibility</span></a></td>
                  </tr>
                <?php endforeach ?>
              </tbody>
            </table>
          </div>
        <?php endif ?>
        <?php $renderPagination($pageVencidas, 'vencidas_page', 'overdue-invoices-title', 'facturas vencidas') ?>
      </section>

      <section class="service-card invoice-report-section" aria-labelledby="paid-invoices-title">
        <div class="invoice-list-head">
          <div class="invoice-report-heading">
            <span class="invoice-section-icon paid icon" aria-hidden="true">task_alt</span>
            <div>
              <h2 id="paid-invoices-title">Facturas pagadas</h2>
              <p>Total filtrado: <strong><?= esc($formatAmount($totalPagado)) ?></strong></p>
            </div>
          </div>
        </div>
        <?php if ($pagadas === []): ?>
          <p class="invoice-report-empty" role="status">
            <?php if ($buscar !== ''): ?>
              No hay facturas pagadas que coincidan con esta búsqueda.
            <?php elseif ($cantidadPagada === 0): ?>
              No tenés facturas pagadas dentro de los filtros seleccionados.
            <?php else: ?>
              No hay facturas pagadas que coincidan con esta búsqueda.
            <?php endif ?>
          </p>
        <?php else: ?>
          <div class="table-scroll" role="region" aria-label="Listado de facturas pagadas" tabindex="0">
            <table class="invoice-table">
              <thead><tr><th scope="col">Período</th><th scope="col">Inmueble y servicio</th><th scope="col">Importe</th><th scope="col">Fecha de pago</th><th scope="col">Detalle</th></tr></thead>
              <tbody><?php $renderRows($pagadas, 'fecha_pago_realizado') ?></tbody>
            </table>
          </div>
        <?php endif ?>
        <?php $renderPagination($pagePagadas, 'pagadas_page', 'paid-invoices-title', 'facturas pagadas') ?>
      </section>
    </main>
  </div>
  <script src="<?= base_url('js/sidebar.js') ?>"></script>
</body>
</html>
