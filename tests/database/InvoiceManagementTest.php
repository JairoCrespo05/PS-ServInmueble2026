<?php

use App\Models\FacturaModel;
use App\Models\RolModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class InvoiceManagementTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    public function testOwnerHomeShowsRecentInvoicesFromDatabaseOnly(): void
    {
        $ownerId = $this->createOwner('invoice-home-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-home-other@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa del Panel');
        $otherAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa ajena del Panel');
        $paidInvoiceId = $this->createInvoice($associationId, '2026-10-01', 'Pagada', '800.00', [
            'fecha_pago_realizado' => '2026-10-15',
            'monto_abonado' => '800.00',
            'medio_pago' => 'Transferencia',
        ]);
        $pendingInvoiceId = $this->createInvoice($associationId, '2026-11-01', 'Pendiente', '1234.50');
        $this->createInvoice($otherAssociationId, '2026-11-01', 'Pendiente', '9900.00');

        $home = $this->withSession(['user_id' => $ownerId])->get('home');

        $home->assertStatus(200);
        $home->assertSee('Casa del Panel');
        $home->assertSee('Proveedor de Prueba');
        $home->assertSee('Electricidad');
        $home->assertSee('11/2026');
        $home->assertSee('20/11/2026');
        $home->assertSee('$ 1.234,50');
        $home->assertSee('Pendiente');
        $home->assertSee('Pagada');
        $home->assertDontSee('Casa ajena del Panel');
        $home->assertSee(site_url('facturas/' . $pendingInvoiceId) . '#payment-title');
        $home->assertSee(site_url('facturas/' . $paidInvoiceId));

        $body = $home->response()->getBody();
        $this->assertLessThan(strpos($body, '10/2026'), strpos($body, '11/2026'));
    }

    public function testOwnerHomeShowsLiveMetricsScopedToTheOwner(): void
    {
        $ownerId = $this->createOwner('invoice-metrics-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-metrics-other@example.test');
        $month = new DateTimeImmutable('first day of this month');
        $previousMonth = $month->modify('-1 month');

        $activeAssociationId = $this->createServiceAssociation($ownerId, 'Casa activa métricas');
        $inactivePropertyAssociationId = $this->createServiceAssociation($ownerId, 'Casa inactiva métricas');
        $pausedAssociationId = $this->createServiceAssociation($ownerId, 'Servicio pausado métricas');
        $foreignAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa ajena métricas');

        $this->db->table('inmuebles')
            ->where('id', $this->propertyIdForAssociation($inactivePropertyAssociationId))
            ->update(['estado_actividad' => 'Inactivo']);
        $this->db->table('inmueble_servicios')
            ->where('id', $pausedAssociationId)
            ->update(['estado_vinculacion' => 'Pausado']);

        $pendingThisMonthId = $this->createInvoice(
            $activeAssociationId,
            $month->format('Y-m-d'),
            'Pendiente',
            '1234.50'
        );
        $pendingOutsideMonthId = $this->createInvoice(
            $inactivePropertyAssociationId,
            $month->format('Y-m-d'),
            'Pendiente',
            '500.00'
        );
        $paidThisMonthId = $this->createInvoice(
            $pausedAssociationId,
            $month->format('Y-m-d'),
            'Pagada',
            '600.00'
        );
        $foreignInvoiceId = $this->createInvoice(
            $foreignAssociationId,
            $month->format('Y-m-d'),
            'Pendiente',
            '9999.00'
        );

        $this->setInvoiceDueDates($pendingThisMonthId, $previousMonth, $month->modify('+5 days'));
        $this->setInvoiceDueDates($pendingOutsideMonthId, $previousMonth);
        $this->setInvoiceDueDates($paidThisMonthId, $month->modify('+5 days'));
        $this->setInvoiceDueDates($foreignInvoiceId, $month->modify('+5 days'));

        $home = $this->withSession(['user_id' => $ownerId])->get('home');

        $home->assertStatus(200);
        $body = $home->response()->getBody();
        $this->assertMatchesRegularExpression('/id="kpiProperties">\s*2\s*<small>propiedades/s', $body);
        $this->assertMatchesRegularExpression('/id="kpiServices">\s*1\s*<small>contratos/s', $body);
        $this->assertMatchesRegularExpression('/id="kpiToPay">\s*\$\s*1\.234,50/s', $body);
        $this->assertMatchesRegularExpression('/id="kpiOverdue">\s*1\s*<small>factura/s', $body);
        $home->assertSee('$ 500,00 ARS pendientes');
        $this->assertMatchesRegularExpression('/1\s*factura pendiente\s*con vencimiento este mes/s', $body);
        $this->assertMatchesRegularExpression('/id="kpiCompliance">\s*33,3%/s', $body);
        $this->assertMatchesRegularExpression('/1\s*de 3 facturas del período pagadas/s', $body);
        $home->assertDontSee('$ 9.999,00');
    }

    public function testOwnerHomeShowsEmptyMetricStateWhenThereIsNoData(): void
    {
        $ownerId = $this->createOwner('invoice-metrics-empty@example.test');

        $home = $this->withSession(['user_id' => $ownerId])->get('home');
        $body = $home->response()->getBody();

        $home->assertStatus(200);
        $home->assertSee('id="kpiCompliance">—');
        $home->assertSee('Sin facturas del período actual');
        $this->assertMatchesRegularExpression('/id="kpiProperties">\s*0\s*<small>propiedades/s', $body);
        $this->assertMatchesRegularExpression('/id="kpiServices">\s*0\s*<small>contratos/s', $body);
        $this->assertMatchesRegularExpression('/>\s*0\s*facturas pendientes\s*con vencimiento este mes/s', $body);
        $this->assertMatchesRegularExpression('/id="kpiOverdue">\s*0\s*<small>facturas/s', $body);
        $home->assertDontSee('overdue-home-alert');
    }

    public function testOwnerHomeHighlightsOverdueInvoicesAndDoesNotShowOtherOwnersInvoices(): void
    {
        $ownerId = $this->createOwner('invoice-home-overdue-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-home-overdue-other@example.test');
        $overdueAssociationId = $this->createServiceAssociation($ownerId, 'Casa mora');
        $oldOverdueAssociationId = $this->createServiceAssociation($ownerId, 'Departamento mora');
        $paidAssociationId = $this->createServiceAssociation($ownerId, 'Casa pagada');
        $foreignAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa ajena mora');
        $today = new DateTimeImmutable('today');
        $overdueInvoiceId = $this->createInvoice($overdueAssociationId, '2026-01-01', 'Pendiente', '1000.00');
        $oldOverdueInvoiceId = $this->createInvoice($oldOverdueAssociationId, '2026-02-01', 'Pendiente', '750.00');
        $paidInvoiceId = $this->createInvoice($paidAssociationId, '2026-03-01', 'Pagada', '300.00', [
            'fecha_pago_realizado' => $today->format('Y-m-d'),
            'monto_abonado' => '300.00',
            'medio_pago' => 'Transferencia',
        ]);
        $foreignInvoiceId = $this->createInvoice($foreignAssociationId, '2026-04-01', 'Pendiente', '9000.00');
        $this->setInvoiceDueDates($overdueInvoiceId, $today->modify('-10 days'));
        $this->setInvoiceDueDates($oldOverdueInvoiceId, $today->modify('-30 days'), $today->modify('-20 days'));
        $this->setInvoiceDueDates($paidInvoiceId, $today->modify('-20 days'));
        $this->setInvoiceDueDates($foreignInvoiceId, $today->modify('-40 days'));

        $home = $this->withSession(['user_id' => $ownerId])->get('home');
        $body = $home->response()->getBody();

        $home->assertStatus(200);
        $home->assertSee('2 facturas vencidas');
        $home->assertSee('$ 1.750,00 ARS');
        $home->assertSee('20 días de mora');
        $home->assertSee('10 días de mora');
        $home->assertSee('Casa mora');
        $home->assertSee('Departamento mora');
        $home->assertDontSee('Casa ajena mora');
        $home->assertDontSee('$ 9.000,00');
        $home->assertSee(site_url('facturas/' . $oldOverdueInvoiceId . '#payment-title'));
        $this->assertStringContainsString('status-badge overdue', $body);
    }

    public function testUpcomingInvoiceBannerShowsNearestPendingDueDateWithinSevenDays(): void
    {
        $ownerId = $this->createOwner('invoice-upcoming-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-upcoming-other@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa con vencimientos');
        $otherAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa ajena con vencimiento');
        $today = new DateTimeImmutable('today');

        $secondDueInvoiceId = $this->createInvoice($associationId, '2026-03-01');
        $firstDueInvoiceId = $this->createInvoice($associationId, '2026-04-01');
        $paidInvoiceId = $this->createInvoice($associationId, '2026-05-01', 'Pagada');
        $overdueInvoiceId = $this->createInvoice($associationId, '2026-06-01');
        $outsideWindowInvoiceId = $this->createInvoice($associationId, '2026-07-01');
        $foreignInvoiceId = $this->createInvoice($otherAssociationId, '2026-08-01');

        $this->setInvoiceDueDates($secondDueInvoiceId, $today->modify('-2 days'), $today->modify('+2 days'));
        $this->setInvoiceDueDates($firstDueInvoiceId, $today->modify('+5 days'));
        $this->setInvoiceDueDates($paidInvoiceId, $today->modify('+1 day'));
        $this->setInvoiceDueDates($overdueInvoiceId, $today->modify('-1 day'));
        $this->setInvoiceDueDates($outsideWindowInvoiceId, $today->modify('+8 days'));
        $this->setInvoiceDueDates($foreignInvoiceId, $today->modify('+1 day'));

        $nearestInvoice = (new FacturaModel())->findNearestUpcomingForOwner($ownerId);

        $this->assertNotNull($nearestInvoice);
        $this->assertSame($secondDueInvoiceId, (int) $nearestInvoice['factura_id']);
        $this->assertSame($today->modify('+2 days')->format('Y-m-d'), $nearestInvoice['proximo_vencimiento']);
        $this->assertSame(2, $nearestInvoice['dias_restantes']);

        $home = $this->withSession(['user_id' => $ownerId])->get('home');
        $home->assertStatus(200);
        $home->assertSee('vence en 2 días');
        $home->assertSee($today->modify('+2 days')->format('d/m/Y'));
        $home->assertSee(
            'id="upcomingInvoiceAction" href="' . site_url('facturas/' . $secondDueInvoiceId . '#payment-title') . '"'
        );
    }

    public function testUpcomingInvoiceDueExactlyInSevenDaysIsIncluded(): void
    {
        $ownerId = $this->createOwner('invoice-seven-day-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa vence en siete días');
        $invoiceId = $this->createInvoice($associationId, '2026-03-01');
        $dueDate = (new DateTimeImmutable('today'))->modify('+7 days');
        $this->setInvoiceDueDates($invoiceId, $dueDate);

        $home = $this->withSession(['user_id' => $ownerId])->get('home');

        $home->assertStatus(200);
        $home->assertSee('vence en 7 días');
        $home->assertSee($dueDate->format('d/m/Y'));
    }

    public function testUpcomingInvoiceBannerIsHiddenWhenNoPendingInvoiceIsDueWithinSevenDays(): void
    {
        $ownerId = $this->createOwner('invoice-no-upcoming-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa sin vencimiento próximo');
        $invoiceId = $this->createInvoice($associationId, '2026-03-01');
        $this->setInvoiceDueDates($invoiceId, (new DateTimeImmutable('today'))->modify('+8 days'));

        $home = $this->withSession(['user_id' => $ownerId])->get('home');

        $home->assertStatus(200);
        $home->assertDontSee('Aviso de Próximo Vencimiento');
        $home->assertDontSee('upcomingInvoiceAction');
    }

    public function testInvoiceListAndDetailAreLimitedToCurrentOwner(): void
    {
        $ownerId = $this->createOwner('invoice-list-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-list-other@example.test');
        $ownAssociationId = $this->createServiceAssociation($ownerId, 'Casa Propia');
        $otherAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa Ajena');
        $ownInvoiceId = $this->createInvoice($ownAssociationId, '2026-10-01');
        $otherInvoiceId = $this->createInvoice($otherAssociationId, '2026-10-01');

        $list = $this->withSession(['user_id' => $ownerId])->get('facturas');
        $list->assertStatus(200);
        $list->assertSee('Casa Propia');
        $list->assertDontSee('Casa Ajena');

        $detail = $this->withSession(['user_id' => $ownerId])->get('facturas/' . $ownInvoiceId);
        $detail->assertStatus(200);
        $detail->assertSee('Electricidad');

        $foreignDetail = $this->withSession(['user_id' => $ownerId])->get('facturas/' . $otherInvoiceId);
        $foreignDetail->assertStatus(404);
    }

    public function testInvoiceDetailOffersSeparateReceiptActionsForInvoiceAndPaidPayment(): void
    {
        $ownerId = $this->createOwner('invoice-receipts-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Comprobantes');
        $pendingInvoiceId = $this->createInvoice($associationId, '2026-10-01');
        $paidInvoiceId = $this->createInvoice($associationId, '2026-09-01', 'Pagada', '800.00', [
            'fecha_pago_realizado' => '2026-09-15',
            'monto_abonado' => '800.00',
            'medio_pago' => 'Transferencia',
        ]);

        $pending = $this->withSession(['user_id' => $ownerId])->get('facturas/' . $pendingInvoiceId);
        $pending->assertStatus(200);
        $pending->assertSee(site_url('facturas/' . $pendingInvoiceId . '/comprobante/factura'));
        $pending->assertDontSee(site_url('facturas/' . $pendingInvoiceId . '/comprobante/pago'));
        $pending->assertSee('Después de registrarlo vas a poder adjuntar su comprobante.');

        $paid = $this->withSession(['user_id' => $ownerId])->get('facturas/' . $paidInvoiceId);
        $paid->assertStatus(200);
        $paid->assertSee(site_url('facturas/' . $paidInvoiceId . '/comprobante/factura'));
        $paid->assertSee(site_url('facturas/' . $paidInvoiceId . '/comprobante/pago'));
        $paid->assertDontSee('Registrar pago total');
    }

    public function testReceiptViewIsPrivateToTheInvoiceOwner(): void
    {
        $ownerId = $this->createOwner('invoice-receipt-access-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-receipt-access-other@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa con comprobante');
        $foreignAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa con comprobante ajeno');
        $invoiceId = $this->createInvoice($associationId, '2026-10-01');
        $foreignInvoiceId = $this->createInvoice($foreignAssociationId, '2026-10-01');
        $storedName = bin2hex(random_bytes(16)) . '.pdf';
        $directory = WRITEPATH . 'uploads/comprobantes';
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        $path = $directory . DIRECTORY_SEPARATOR . $storedName;
        file_put_contents($path, '%PDF-1.4 comprobante de prueba');

        try {
            $this->db->table('facturas')->where('id', $invoiceId)->update(['comprobante_factura' => $storedName]);
            $this->db->table('facturas')->where('id', $foreignInvoiceId)->update(['comprobante_factura' => $storedName]);

            $detail = $this->withSession(['user_id' => $ownerId])->get('facturas/' . $invoiceId);
            $detail->assertStatus(200);
            $detail->assertSee('Ver comprobante de factura');

            $receiptViewer = $this->withSession(['user_id' => $ownerId])
                ->get('facturas/' . $invoiceId . '/comprobante/factura');
            $receiptViewer->assertStatus(200);
            $receiptViewer->assertSee('Comprobante de factura');
            $receiptViewer->assertSee(site_url('facturas/' . $invoiceId . '/comprobante/factura/descargar'));
            $receiptViewer->assertSee(site_url('facturas/' . $invoiceId . '/comprobante/factura/archivo'));

            $receiptFile = $this->withSession(['user_id' => $ownerId])
                ->get('facturas/' . $invoiceId . '/comprobante/factura/archivo');
            $receiptFile->assertStatus(200);
            $this->assertSame('application/pdf', $receiptFile->response()->getHeaderLine('Content-Type'));
            $this->assertStringContainsString('%PDF-1.4', $receiptFile->response()->getBody());

            $download = $this->withSession(['user_id' => $ownerId])
                ->get('facturas/' . $invoiceId . '/comprobante/factura/descargar');
            $download->assertStatus(200);
            $this->assertSame('application/pdf', $download->response()->getHeaderLine('Content-Type'));
            $this->assertStringStartsWith(
                'attachment;',
                $download->response()->getHeaderLine('Content-Disposition')
            );

            $foreignReceipt = $this->withSession(['user_id' => $ownerId])
                ->get('facturas/' . $foreignInvoiceId . '/comprobante/factura');
            $foreignReceipt->assertStatus(404);

            $foreignDownload = $this->withSession(['user_id' => $ownerId])
                ->get('facturas/' . $foreignInvoiceId . '/comprobante/factura/descargar');
            $foreignDownload->assertStatus(404);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function testPaymentReceiptCannotBeViewedBeforePaymentIsRegistered(): void
    {
        $ownerId = $this->createOwner('invoice-unpaid-receipt-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa pago pendiente');
        $invoiceId = $this->createInvoice($associationId, '2026-10-01');

        $this->db->table('facturas')
            ->where('id', $invoiceId)
            ->update(['comprobante_pago' => bin2hex(random_bytes(16)) . '.pdf']);

        $response = $this->withSession(['user_id' => $ownerId])
            ->get('facturas/' . $invoiceId . '/comprobante/pago');

        $response->assertStatus(404);

        $download = $this->withSession(['user_id' => $ownerId])
            ->get('facturas/' . $invoiceId . '/comprobante/pago/descargar');
        $download->assertStatus(404);
    }

    public function testInvoiceListCanSearchPropertyServiceAndProviderAndFilterStatus(): void
    {
        $ownerId = $this->createOwner('invoice-filter-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-filter-other@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Filtrable');
        $otherAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa Ajena Filtrable');
        $pendingInvoiceId = $this->createInvoice($associationId, '2026-11-01', 'Pendiente');
        $this->createInvoice($associationId, '2026-10-01', 'Pagada', '1000.00', [
            'fecha_pago_realizado' => '2026-10-15',
            'monto_abonado' => '1000.00',
            'medio_pago' => 'Transferencia',
        ]);
        $this->createInvoice($otherAssociationId, '2026-11-01', 'Pendiente');
        $this->setInvoiceDueDates($pendingInvoiceId, (new DateTimeImmutable('today'))->modify('+5 days'));

        $initialList = $this->withSession(['user_id' => $ownerId])->get('facturas');
        $initialList->assertStatus(200);
        $initialList->assertDontSee('Ingresá una fecha válida para el filtro de vencimiento.');

        foreach (['Casa Filtrable', 'Electricidad', 'Proveedor de Prueba'] as $term) {
            $search = $this->withSession(['user_id' => $ownerId])
                ->get('facturas?buscar=' . rawurlencode($term));

            $search->assertStatus(200);
            $search->assertSee('Casa Filtrable');
            $search->assertDontSee('Casa Ajena Filtrable');
        }

        $pending = $this->withSession(['user_id' => $ownerId])
            ->get('facturas?estado=Pendiente');

        $pending->assertStatus(200);
        $pending->assertSee('11/2026');
        $pending->assertDontSee('10/2026');
        $pending->assertDontSee('Casa Ajena Filtrable');

        $noResults = $this->withSession(['user_id' => $ownerId])
            ->get('facturas?buscar=sin-resultados');

        $noResults->assertStatus(200);
        $noResults->assertSee('No hay facturas que coincidan con esos filtros.');
        $noResults->assertSee('Limpiar filtros');
        $noResults->assertDontSee('Todavía no registraste facturas');
    }

    public function testInvoiceDashboardClassifiesByEffectiveDueDateAndScopesOwnerData(): void
    {
        $ownerId = $this->createOwner('invoice-dashboard-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-dashboard-other@example.test');
        $overdueAssociationId = $this->createServiceAssociation($ownerId, 'Casa vencida');
        $secondDueAssociationId = $this->createServiceAssociation($ownerId, 'Casa con segundo vencimiento');
        $paidAssociationId = $this->createServiceAssociation($ownerId, 'Casa pagada');
        $foreignAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa ajena vencida');
        $overdueInvoiceId = $this->createInvoice($overdueAssociationId, '2026-01-01');
        $secondDueInvoiceId = $this->createInvoice($secondDueAssociationId, '2026-02-01');
        $paidInvoiceId = $this->createInvoice($paidAssociationId, '2026-03-01', 'Pagada', '500.00', [
            'fecha_pago_realizado' => date('Y-m-d'),
            'monto_abonado' => '500.00',
            'medio_pago' => 'Transferencia',
        ]);
        $foreignInvoiceId = $this->createInvoice($foreignAssociationId, '2026-01-01');
        $today = new DateTimeImmutable('today');
        $overdueDate = $today->modify('-10 days');

        $this->setInvoiceDueDates($overdueInvoiceId, $today->modify('-20 days'), $overdueDate);
        $this->setInvoiceDueDates($secondDueInvoiceId, $today->modify('-3 days'), $today->modify('+3 days'));
        $this->setInvoiceDueDates($paidInvoiceId, $today->modify('-30 days'), $today->modify('-20 days'));
        $this->setInvoiceDueDates($foreignInvoiceId, $today->modify('-50 days'));

        $overdueList = $this->withSession(['user_id' => $ownerId])->get('facturas?estado=Vencida');

        $overdueList->assertStatus(200);
        $overdueList->assertSee('Casa vencida');
        $overdueList->assertSee('10 días de mora');
        $overdueList->assertSee('33,3%');
        $overdueList->assertSee('class="invoice-mora-chart"');
        $overdueList->assertSee('Vencidas <strong>1</strong>');
        $overdueList->assertSee('Casa con segundo vencimiento');
        $overdueList->assertDontSee('Casa ajena vencida');
        $overdueList->assertSee(site_url('facturas/' . $overdueInvoiceId));

        $pendingList = $this->withSession(['user_id' => $ownerId])->get('facturas?estado=Pendiente');
        $pendingList->assertStatus(200);
        $pendingList->assertSee('Casa con segundo vencimiento');
        preg_match(
            '/<section class="service-card invoice-list-card".*?<tbody>(.*?)<\/tbody>/s',
            $pendingList->response()->getBody(),
            $pendingRows
        );
        $this->assertStringContainsString('Casa con segundo vencimiento', $pendingRows[1] ?? '');
        $this->assertStringNotContainsString('Casa vencida', $pendingRows[1] ?? '');
        $this->assertStringNotContainsString('Casa pagada', $pendingRows[1] ?? '');

        $report = $this->withSession(['user_id' => $ownerId])
            ->get('facturas/informe?estado=Vencida&desde=' . $overdueDate->format('Y-m-d') . '&hasta=' . $overdueDate->format('Y-m-d'));
        $report->assertStatus(200);
        $report->assertSee('Facturas vencidas');
        $report->assertSee('100,0%');
        $report->assertSee('Casa vencida');
        $report->assertDontSee('Casa ajena vencida');
    }

    public function testInvoiceDashboardReportsInvalidDueDateFilter(): void
    {
        $ownerId = $this->createOwner('invoice-dashboard-invalid-date@example.test');

        $response = $this->withSession(['user_id' => $ownerId])->get('facturas?desde=2026-02-31');

        $response->assertStatus(200);
        $response->assertSee('Ingresá una fecha válida para el filtro de vencimiento.');
    }

    public function testReportSeparatesInvoiceStatesAndShowsOwnerTotals(): void
    {
        $ownerId = $this->createOwner('invoice-report-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-report-other@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Informe');
        $otherAssociationId = $this->createServiceAssociation($otherOwnerId, 'Casa Informe Ajena');
        $pendingInvoiceId = $this->createInvoice($associationId, '2026-09-01', 'Pendiente', '1200.00');
        $this->createInvoice($associationId, '2026-10-01', 'Pagada', '800.00', [
            'fecha_pago_realizado' => '2026-10-15',
            'monto_abonado' => '800.00',
            'medio_pago' => 'Transferencia',
        ]);
        $this->createInvoice($otherAssociationId, '2026-10-01', 'Pendiente', '9900.00');
        $this->setInvoiceDueDates($pendingInvoiceId, (new DateTimeImmutable('today'))->modify('+5 days'));

        $report = $this->withSession(['user_id' => $ownerId])->get('facturas/informe');

        $report->assertStatus(200);
        $report->assertSee('Facturas pendientes');
        $report->assertSee('Facturas pagadas');
        $report->assertSee('$ 1.200,00');
        $report->assertSee('$ 800,00');
        $report->assertDontSee('Casa Informe Ajena');
    }

    public function testInvoiceReportSearchFiltersBothTablesAndKeepsOwnerTotalsGlobal(): void
    {
        $ownerId = $this->createOwner('invoice-report-search-owner@example.test');
        $otherOwnerId = $this->createOwner('invoice-report-search-other@example.test');
        $waterAssociationId = $this->createServiceAssociation($ownerId, 'Casa Mistral', 'Agua', 'Aguas del Sur');
        $electricityAssociationId = $this->createServiceAssociation(
            $ownerId,
            'Departamento Norte',
            'Electricidad',
            'Luz del Sur'
        );
        $otherAssociationId = $this->createServiceAssociation(
            $otherOwnerId,
            'Casa Mistral Ajena',
            'Agua',
            'Aguas del Sur'
        );
        $waterPendingId = $this->createInvoice($waterAssociationId, '2026-09-01', 'Pendiente', '1200.00');
        $this->createInvoice($waterAssociationId, '2026-10-01', 'Pagada', '800.00', [
            'fecha_pago_realizado' => '2026-10-15',
            'monto_abonado' => '800.00',
            'medio_pago' => 'Transferencia',
        ]);
        $electricityPendingId = $this->createInvoice($electricityAssociationId, '2026-07-01', 'Pendiente', '300.00');
        $this->createInvoice($electricityAssociationId, '2026-08-01', 'Pagada', '400.00', [
            'fecha_pago_realizado' => '2026-08-15',
            'monto_abonado' => '400.00',
            'medio_pago' => 'Efectivo',
        ]);
        $this->createInvoice($otherAssociationId, '2026-11-01', 'Pendiente', '9900.00');
        $today = new DateTimeImmutable('today');
        $this->setInvoiceDueDates($waterPendingId, $today->modify('+5 days'));
        $this->setInvoiceDueDates($electricityPendingId, $today->modify('+10 days'));

        foreach ([
            'Casa Mistral' => ['Casa Mistral', 'Departamento Norte'],
            'Electricidad' => ['Departamento Norte', 'Casa Mistral'],
            'Luz del Sur' => ['Departamento Norte', 'Casa Mistral'],
        ] as $term => [$expectedProperty, $excludedProperty]) {
            $report = $this->withSession(['user_id' => $ownerId])
                ->get('facturas/informe?buscar=' . rawurlencode($term));

            $report->assertStatus(200);
            $report->assertSee($expectedProperty);
            $report->assertDontSee($excludedProperty);
            $report->assertDontSee('Casa Mistral Ajena');
            $report->assertSee('La búsqueda coincide con 2 de 4 facturas:');
            $report->assertSee('$ 1.500,00');
            $report->assertSee('$ 1.200,00');
        }

        $noResults = $this->withSession(['user_id' => $ownerId])
            ->get('facturas/informe?buscar=sin-resultados');

        $noResults->assertStatus(200);
        $noResults->assertSee('No hay facturas pendientes que coincidan con esta búsqueda.');
        $noResults->assertSee('No hay facturas pagadas que coincidan con esta búsqueda.');
        $noResults->assertSee('$ 1.500,00');
        $noResults->assertSee('$ 1.200,00');
    }

    public function testInvoiceListsAndEachReportStateShowAtMostTenRowsPerPage(): void
    {
        $ownerId = $this->createOwner('invoice-pagination-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Facturas Paginadas');
        $futureDueDate = (new DateTimeImmutable('today'))->modify('+30 days');

        for ($month = 1; $month <= 12; $month++) {
            $invoiceId = $this->createInvoice(
                $associationId,
                sprintf('2025-%02d-01', $month),
                'Pendiente',
                '100.00'
            );
            $this->setInvoiceDueDates($invoiceId, $futureDueDate);
        }

        $invoicePage = $this->withSession(['user_id' => $ownerId])
            ->get('facturas?buscar=Casa%20Facturas%20Paginadas&estado=Pendiente&page=2');
        $invoicePage->assertStatus(200);
        $invoicePage->assertSee('Mostrando 2 de 12 resultados');
        preg_match('/<section class="service-card invoice-list-card".*?<tbody>(.*?)<\/tbody>/s', $invoicePage->response()->getBody(), $invoiceRows);
        preg_match_all('/<tr>/', $invoiceRows[1] ?? '', $invoiceMatches);
        $this->assertCount(2, $invoiceMatches[0]);

        $reportPage = $this->withSession(['user_id' => $ownerId])
            ->get('facturas/informe?buscar=Casa%20Facturas%20Paginadas&estado=Pendiente&pendientes_page=2');
        $reportPage->assertStatus(200);
        $reportPage->assertSee('Página 2 de 2');
        $reportPage->assertSee('href="' . site_url('facturas/informe?buscar=Casa+Facturas+Paginadas&estado=Pendiente&pendientes_page=1#pending-invoices-title') . '"');
        preg_match('/aria-label="Listado de facturas pendientes".*?<tbody>(.*?)<\/tbody>/s', $reportPage->response()->getBody(), $reportRows);
        preg_match_all('/<tr>/', $reportRows[1] ?? '', $reportMatches);
        $this->assertCount(2, $reportMatches[0]);
    }

    public function testOwnerCanRegisterFullPaymentAndInvoiceBecomesPaid(): void
    {
        $ownerId = $this->createOwner('invoice-payment-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Pago');
        $invoiceId = $this->createInvoice($associationId, '2026-10-01', 'Pendiente', '800.00');

        $response = $this->postPayment($ownerId, $invoiceId, [
            'fecha_pago_realizado' => date('Y-m-d'),
            'monto_abonado' => '800.00',
            'medio_pago' => 'Transferencia',
        ]);
        $response->assertRedirectTo(site_url('facturas/' . $invoiceId));

        $invoice = $this->db->table('facturas')->where('id', $invoiceId)->get()->getRowArray();
        $this->assertSame('Pagada', $invoice['estado_factura']);
        $this->assertSame('Transferencia', $invoice['medio_pago']);
        $this->assertSame('800.00', number_format((float) $invoice['monto_abonado'], 2, '.', ''));
    }

    public function testPartialPaymentIsRejectedAndInvoiceRemainsPending(): void
    {
        $ownerId = $this->createOwner('invoice-partial-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Pago Parcial');
        $invoiceId = $this->createInvoice($associationId, '2026-10-01', 'Pendiente', '800.00');

        $this->postPayment($ownerId, $invoiceId, [
            'fecha_pago_realizado' => date('Y-m-d'),
            'monto_abonado' => '400.00',
            'medio_pago' => 'Efectivo',
        ])->assertRedirectTo(site_url('facturas/' . $invoiceId));

        $invoice = $this->db->table('facturas')->where('id', $invoiceId)->get()->getRowArray();
        $this->assertSame('Pendiente', $invoice['estado_factura']);
        $this->assertNull($invoice['fecha_pago_realizado']);
    }

    public function testNewInvoiceCanBeRegisteredFromDedicatedForm(): void
    {
        $ownerId = $this->createOwner('invoice-create-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Nueva');
        $form = $this->withSession(['user_id' => $ownerId])->get('facturas/nueva');
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $form->response()->getBody(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        $response = $this->withSession(['user_id' => $ownerId])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $matches[1]])
            ->post('facturas', [
                'csrf_test_name' => $matches[1],
                'inmueble_servicio_id' => (string) $associationId,
                'periodo_facturacion' => '2026-11',
                'fecha_emision' => '2026-11-02',
                'fecha_primer_vencimiento' => '2026-11-20',
                'fecha_segundo_vencimiento' => '',
                'monto_total' => '1234.50',
                'consumo_periodo' => '42.125',
                'lectura_anterior' => '',
                'lectura_actual' => '',
            ]);

        $response->assertRedirectTo(site_url('facturas'));
        $invoice = $this->db->table('facturas')
            ->where('inmueble_servicio_id', $associationId)
            ->get()
            ->getRowArray();

        $this->assertNotNull($invoice);
        $this->assertSame('2026-11-01', $invoice['periodo_facturacion']);
        $this->assertSame('Pendiente', $invoice['estado_factura']);
    }

    public function testNewInvoiceRejectsMissingRequiredValuesAndIncompleteReadings(): void
    {
        $ownerId = $this->createOwner('invoice-invalid-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Incompleta');
        $form = $this->withSession(['user_id' => $ownerId])->get('facturas/nueva');
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $form->response()->getBody(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        $response = $this->withSession(['user_id' => $ownerId])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $matches[1]])
            ->post('facturas', [
                'csrf_test_name' => $matches[1],
                'inmueble_servicio_id' => (string) $associationId,
                'periodo_facturacion' => '2026-11',
                'fecha_emision' => '2026-11-02',
                'fecha_primer_vencimiento' => '2026-11-20',
                'fecha_segundo_vencimiento' => '',
                'monto_total' => '',
                'consumo_periodo' => '',
                'lectura_anterior' => '100',
                'lectura_actual' => '',
            ]);

        $response->assertRedirectTo(site_url('facturas/nueva'));
        $this->assertSame(0, $this->db->table('facturas')->countAllResults());
    }

    public function testNewInvoiceRejectsDuplicateServiceAndPeriod(): void
    {
        $ownerId = $this->createOwner('invoice-duplicate-owner@example.test');
        $associationId = $this->createServiceAssociation($ownerId, 'Casa Duplicada');
        $this->createInvoice($associationId, '2026-11-01');

        $form = $this->withSession(['user_id' => $ownerId])->get('facturas/nueva');
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $form->response()->getBody(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        $response = $this->withSession(['user_id' => $ownerId])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $matches[1]])
            ->post('facturas', [
                'csrf_test_name' => $matches[1],
                'inmueble_servicio_id' => (string) $associationId,
                'periodo_facturacion' => '2026-11',
                'fecha_emision' => '2026-11-02',
                'fecha_primer_vencimiento' => '2026-11-20',
                'fecha_segundo_vencimiento' => '',
                'monto_total' => '1234.50',
                'consumo_periodo' => '42.125',
                'lectura_anterior' => '',
                'lectura_actual' => '',
            ]);

        $response->assertRedirectTo(site_url('facturas/nueva'));
        $this->assertSame(1, $this->db->table('facturas')->countAllResults());
    }

    private function createOwner(string $email): int
    {
        $user = (new UserModel())->registerWithDefaultRole([
            'nombre' => 'Propietario',
            'apellido' => 'De Prueba',
            'email' => $email,
            'password' => password_hash('Passw0rd!', PASSWORD_DEFAULT),
            'telefono' => '',
        ]);

        $this->assertSame(UserModel::REGISTRATION_SUCCESS, $user['status']);
        $this->assertSame(
            UserModel::APPROVAL_SUCCESS,
            (new UserModel())->approvePendingUser($user['userId'], RolModel::ROLE_OWNER)
        );

        return $user['userId'];
    }

    private function createServiceAssociation(
        int $ownerId,
        string $propertyName,
        string $serviceName = 'Electricidad',
        string $provider = 'Proveedor de Prueba'
    ): int
    {
        $this->db->table('direcciones')->insert([
            'calle' => 'Calle de Prueba',
            'numero' => '123',
            'ciudad' => 'Ciudad de Prueba',
        ]);
        $addressId = (int) $this->db->insertID();

        $this->db->table('inmuebles')->insert([
            'alias_nombre' => $propertyName,
            'tipo' => 'Casa',
            'superficie' => 80,
            'estado' => 'Activo',
            'usuario_id' => $ownerId,
            'direccion_id' => $addressId,
        ]);
        $propertyId = (int) $this->db->insertID();

        $this->db->table('servicios')->insert([
            'nombre' => $serviceName,
            'tipo_servicio' => $serviceName,
            'unidad_medida_std' => 'kWh',
            'proveedor' => $provider,
            'categoria' => 'Publico',
        ]);
        $serviceId = (int) $this->db->insertID();

        $this->db->table('inmueble_servicios')->insert([
            'inmueble_id' => $propertyId,
            'servicio_id' => $serviceId,
            'titular_inmueble' => 'Propietario de Prueba',
            'estado' => 'Activo',
            'estado_vinculacion' => 'Activo',
        ]);

        return (int) $this->db->insertID();
    }

    private function propertyIdForAssociation(int $associationId): int
    {
        return (int) $this->db->table('inmueble_servicios')
            ->select('inmueble_id')
            ->where('id', $associationId)
            ->get()
            ->getRow()
            ->inmueble_id;
    }

    private function createInvoice(
        int $associationId,
        string $period,
        string $status = 'Pendiente',
        string $amount = '1000.00',
        array $paymentData = []
    ): int {
        $this->db->table('facturas')->insert([
            'inmueble_servicio_id' => $associationId,
            'periodo_facturacion' => $period,
            'fecha_emision' => substr($period, 0, 7) . '-05',
            'fecha_primer_vencimiento' => substr($period, 0, 7) . '-20',
            'fecha_segundo_vencimiento' => null,
            'monto_total' => $amount,
            'consumo_periodo' => '20.000',
            'lectura_anterior' => null,
            'lectura_actual' => null,
            'estado_factura' => $status,
            'fecha_pago_realizado' => $paymentData['fecha_pago_realizado'] ?? null,
            'monto_abonado' => $paymentData['monto_abonado'] ?? null,
            'medio_pago' => $paymentData['medio_pago'] ?? null,
        ]);

        return (int) $this->db->insertID();
    }

    private function setInvoiceDueDates(int $invoiceId, DateTimeImmutable $firstDueDate, ?DateTimeImmutable $secondDueDate = null): void
    {
        $this->db->table('facturas')
            ->where('id', $invoiceId)
            ->update([
                'fecha_primer_vencimiento' => $firstDueDate->format('Y-m-d'),
                'fecha_segundo_vencimiento' => $secondDueDate?->format('Y-m-d'),
            ]);
    }

    private function postPayment(int $userId, int $invoiceId, array $data)
    {
        $page = $this->withSession(['user_id' => $userId])->get('facturas/' . $invoiceId);
        preg_match('/name="csrf_test_name" value="([^"]+)"/', $page->response()->getBody(), $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        return $this->withSession(['user_id' => $userId])
            ->withHeaders(['Cookie' => 'csrf_cookie_name=' . $matches[1]])
            ->post('facturas/' . $invoiceId . '/pago', [
                ...$data,
                'csrf_test_name' => $matches[1],
            ]);
    }
}
