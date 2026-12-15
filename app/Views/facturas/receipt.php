<?php

$receiptTypeLabel = $tipoComprobante === 'pago' ? 'Comprobante de pago' : 'Comprobante de factura';
$receiptDescription = $factura['servicio_nombre'] . ' · ' . $factura['alias_nombre']
    . ' · ' . date('m/Y', strtotime($factura['periodo_facturacion']));

?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= esc($receiptTypeLabel) ?> | ServiInmueble</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700&family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= base_url('css/brand.css') ?>?v=<?= filemtime(FCPATH . 'css/brand.css') ?>">
  <link rel="stylesheet" href="<?= base_url('css/receipt-viewer.css') ?>?v=<?= filemtime(FCPATH . 'css/receipt-viewer.css') ?>">
  <?= view('partials/theme') ?>
</head>
<body>
  <header class="receipt-toolbar">
    <a class="receipt-brand-link" href="<?= site_url('home') ?>" aria-label="ServiInmueble, inicio">
      <?= view('partials/brand') ?>
    </a>
    <nav class="receipt-actions" aria-label="Acciones del comprobante">
      <a class="receipt-button receipt-button--secondary" href="<?= site_url('facturas/' . $factura['factura_id']) ?>">
        <span class="icon" aria-hidden="true">arrow_back</span>
        Volver a la factura
      </a>
      <a class="receipt-button receipt-button--primary" href="<?= esc($descargaUrl, 'attr') ?>">
        <span class="icon" aria-hidden="true">download</span>
        Descargar
      </a>
    </nav>
  </header>

  <main class="receipt-page">
    <section class="receipt-heading" aria-labelledby="receipt-title">
      <p class="receipt-eyebrow">Factura <?= esc(date('m/Y', strtotime($factura['periodo_facturacion']))) ?></p>
      <h1 id="receipt-title"><?= esc($receiptTypeLabel) ?></h1>
      <p><?= esc($receiptDescription) ?></p>
    </section>

    <section class="receipt-document" aria-label="Vista previa del comprobante">
      <?php if ($mimeType === 'application/pdf'): ?>
        <iframe
          class="receipt-pdf"
          src="<?= esc($archivoUrl, 'attr') ?>"
          title="<?= esc($receiptTypeLabel) ?> en formato PDF">
        </iframe>
      <?php else: ?>
        <img
          class="receipt-image"
          src="<?= esc($archivoUrl, 'attr') ?>"
          alt="<?= esc($receiptTypeLabel . ' de ' . $receiptDescription, 'attr') ?>">
      <?php endif ?>
    </section>
  </main>
</body>
</html>
