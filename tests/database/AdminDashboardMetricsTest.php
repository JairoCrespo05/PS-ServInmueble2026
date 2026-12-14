<?php

use App\Models\AdminDashboardModel;
use App\Models\RolModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * @internal
 */
final class AdminDashboardMetricsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    public function testAdministratorDashboardConsolidatesApprovedOwnerMetricsAndOverdueInvoices(): void
    {
        $adminId = $this->createUser('admin-dashboard@example.test', 'Admin', 'Pruebas', RolModel::ROLE_ADMINISTRATOR);
        $ownerId = $this->createUser('dashboard-owner@example.test', 'Ana', 'Propietaria', RolModel::ROLE_OWNER);
        $otherOwnerId = $this->createUser('dashboard-other-owner@example.test', 'Beto', 'Propietario', RolModel::ROLE_OWNER);
        $pendingUserId = $this->createUser('dashboard-pending@example.test', 'Pendiente', 'Pruebas');

        $createdAt = '2025-02-12 12:00:00';
        $activeAssociationId = $this->createAssociation($ownerId, 'Casa activa dashboard', 'Agua', 'Aguas SA', $createdAt);
        $inactivePropertyAssociationId = $this->createAssociation($ownerId, 'Casa baja dashboard', 'Gas', 'Gas SA', $createdAt);
        $inactiveAssociationId = $this->createAssociation($ownerId, 'Casa servicio baja', 'Internet', 'Red SA', $createdAt);
        $otherOwnerAssociationId = $this->createAssociation($otherOwnerId, 'Casa otro propietario', 'Electricidad', 'Luz SA', $createdAt);
        $pendingAssociationId = $this->createAssociation($pendingUserId, 'Casa cuenta pendiente', 'Telefonía', 'Tel SA', $createdAt);

        $this->db->table('inmuebles')
            ->where('id', $this->propertyId($inactivePropertyAssociationId))
            ->update(['estado_actividad' => 'Inactivo', 'estado' => 'Desconocido']);
        $this->db->table('inmueble_servicios')
            ->where('id', $inactiveAssociationId)
            ->update(['estado' => 'Inactivo']);

        $today = new DateTimeImmutable('today');
        $overdueInvoiceId = $this->createInvoice($activeAssociationId, '2025-01-01', 'Pendiente');
        $this->setDueDates($overdueInvoiceId, $today->modify('-10 days'), $today->modify('-2 days'));
        $futureInvoiceId = $this->createInvoice($activeAssociationId, '2025-02-01', 'Pendiente');
        $this->setDueDates($futureInvoiceId, $today->modify('+10 days'));
        $inactivePropertyInvoiceId = $this->createInvoice($inactivePropertyAssociationId, '2025-03-01', 'Pendiente');
        $this->setDueDates($inactivePropertyInvoiceId, $today->modify('-5 days'));
        $paidLateInvoiceId = $this->createInvoice($inactiveAssociationId, '2025-04-01', 'Pagada');
        $this->setDueDates($paidLateInvoiceId, $today->modify('-8 days'));
        $this->db->table('facturas')
            ->where('id', $paidLateInvoiceId)
            ->update(['fecha_pago_realizado' => $today->format('Y-m-d')]);
        $otherOwnerInvoiceId = $this->createInvoice($otherOwnerAssociationId, '2025-05-01', 'Pendiente');
        $this->setDueDates($otherOwnerInvoiceId, $today->modify('+12 days'));
        $pendingOwnerInvoiceId = $this->createInvoice($pendingAssociationId, '2025-06-01', 'Pendiente');
        $this->setDueDates($pendingOwnerInvoiceId, $today->modify('-20 days'));

        $metrics = (new AdminDashboardModel())->findGlobalMetrics();

        $this->assertSame(2, $metrics['owners']);
        $this->assertSame(3, $metrics['properties_active']);
        $this->assertSame(1, $metrics['properties_inactive']);
        $this->assertSame(2, $metrics['associations_active']);
        $this->assertSame(2, $metrics['associations_inactive']);
        $this->assertSame(4, $metrics['invoices_pending']);
        $this->assertSame(1, $metrics['invoices_paid']);
        $this->assertSame(2, $metrics['invoices_overdue']);
        $this->assertSame(50.0, $metrics['overdue_percentage']);

        $dashboard = (new AdminDashboardModel())->findOverdueInvoiceDetails();
        $this->assertSame(2, $dashboard['total']);
        $this->assertSame($metrics['invoices_overdue'], $dashboard['total']);
        $this->assertSame(
            ($metrics['invoices_overdue'] / $metrics['invoices_pending']) * 100,
            $metrics['overdue_percentage']
        );
        $this->assertSame(
            [$inactivePropertyInvoiceId, $overdueInvoiceId],
            array_map(static fn (array $invoice): int => (int) $invoice['factura_id'], $dashboard['items'])
        );
        $this->assertSame('Ana', $dashboard['items'][0]['propietario_nombre']);
        $this->assertSame('Gas', $dashboard['items'][0]['servicio_nombre']);
        $this->assertSame('Casa baja dashboard', $dashboard['items'][0]['alias_nombre']);
        $this->assertSame($today->modify('-5 days')->format('Y-m-d'), $dashboard['items'][0]['fecha_vencimiento_efectivo']);
        $this->assertSame($today->modify('-2 days')->format('Y-m-d'), $dashboard['items'][1]['fecha_vencimiento_efectivo']);
        $this->assertSame(2, $dashboard['items'][1]['dias_mora']);

        $home = $this->withSession(['user_id' => $adminId])->get('home');
        $home->assertStatus(200);
        $home->assertSee('Dashboard de administración');
        $home->assertSee('Propietarios aprobados');
        $home->assertSee('Facturas pendientes vencidas');
        $home->assertSee('2 vencidas de');
        $home->assertSee('4 pendientes');
        $home->assertSee('Casa baja dashboard');
        $home->assertSee('Ana Propietaria');
        $home->assertSee('Servicios asociados');
        $home->assertSee('Tipos de servicio del catálogo');
        $home->assertSee('Consumo anual de servicios');
        $home->assertSee('invoice-mora-chart');
        $home->assertSee('groups');
        $home->assertSee('adminInvoiceHistoryDialog');
        $this->assertStringContainsString('tabindex="0"', $home->response()->getBody());
        $this->assertStringContainsString(
            'title="Vencidas&#x3A;&#x20;2',
            $home->response()->getBody()
        );
    }

    public function testChartReturnsMonthlyCountsForApprovedOwnersAssociationsAndCatalogTypes(): void
    {
        $adminId = $this->createUser('chart-admin@example.test', 'Admin', 'Gráfico', RolModel::ROLE_ADMINISTRATOR);
        $ownerId = $this->createUser('chart-owner@example.test', 'Propietario', 'Gráfico', RolModel::ROLE_OWNER);
        $pendingUserId = $this->createUser('chart-pending@example.test', 'Pendiente', 'Gráfico');
        $createdAt = '2025-02-12 12:00:00';
        $this->createAssociation($ownerId, 'Casa gráfico uno', 'Agua', 'Aguas SA', $createdAt);
        $this->createAssociation($ownerId, 'Casa gráfico dos', 'Gas', 'Gas SA', $createdAt);
        $this->createAssociation($pendingUserId, 'Casa gráfico pendiente', 'Luz', 'Luz SA', $createdAt);

        $dashboard = new AdminDashboardModel();
        $associationSeries = $dashboard->findMonthlyChartData(2025, AdminDashboardModel::CHART_ASSOCIATIONS);
        $catalogSeries = $dashboard->findMonthlyChartData(2025, AdminDashboardModel::CHART_SERVICE_TYPES);
        $ownerSeries = $dashboard->findMonthlyChartData(2025, AdminDashboardModel::CHART_OWNERS);

        $this->assertCount(12, $associationSeries['values']);
        $this->assertSame(2, $associationSeries['values'][1]);
        $this->assertSame(0, $associationSeries['values'][0]);
        $this->assertSame(3, $catalogSeries['values'][1]);
        $this->assertSame(1, $ownerSeries['values'][1]);

        $response = $this->withSession(['user_id' => $adminId])
            ->get('admin/dashboard/grafico?year=2025&metric=owners');
        $response->assertStatus(200);
        $responseData = json_decode($response->response()->getBody(), true);
        $this->assertSame(1, $responseData['values'][1]);

        $invalidMetric = $this->withSession(['user_id' => $adminId])
            ->get('admin/dashboard/grafico?year=2025&metric=unknown');
        $invalidMetric->assertStatus(400);

        $ownerResponse = $this->withSession(['user_id' => $ownerId])
            ->get('admin/dashboard/grafico?year=2025&metric=owners');
        $ownerResponse->assertStatus(403);
    }

    public function testDashboardShowsNoDataForMoraWhenThereAreNoPendingInvoices(): void
    {
        $adminId = $this->createUser('empty-dashboard-admin@example.test', 'Admin', 'Vacío', RolModel::ROLE_ADMINISTRATOR);

        $home = $this->withSession(['user_id' => $adminId])->get('home');

        $home->assertStatus(200);
        $home->assertSee('Sin datos');
        $home->assertSee('No hay facturas pendientes vencidas.');
    }

    public function testAdministratorCanViewAnnualServiceConsumptionAndPropertyInvoiceHistory(): void
    {
        $adminId = $this->createUser('consumption-admin@example.test', 'Admin', 'Consumo', RolModel::ROLE_ADMINISTRATOR);
        $ownerId = $this->createUser('consumption-owner@example.test', 'Ana', 'Consumo', RolModel::ROLE_OWNER);
        $otherOwnerId = $this->createUser('consumption-other@example.test', 'Beto', 'Consumo', RolModel::ROLE_OWNER);
        $pendingOwnerId = $this->createUser('consumption-pending@example.test', 'Pendiente', 'Consumo');

        $ownerAssociation = $this->createAssociation($ownerId, 'Casa Ana', 'Agua', 'Aguas SA', '2025-01-01 10:00:00');
        $otherAssociation = $this->createAssociation($otherOwnerId, 'Casa Beto', 'Agua', 'Aguas SA', '2025-01-01 10:00:00');
        $pendingAssociation = $this->createAssociation($pendingOwnerId, 'Casa pendiente', 'Agua', 'Aguas SA', '2025-01-01 10:00:00');
        $serviceId = (int) $this->db->table('inmueble_servicios')
            ->select('servicio_id')
            ->where('id', $ownerAssociation)
            ->get()
            ->getRow()
            ->servicio_id;
        $this->db->table('inmueble_servicios')
            ->where('id', $otherAssociation)
            ->update(['servicio_id' => $serviceId]);
        $this->db->table('inmueble_servicios')
            ->where('id', $pendingAssociation)
            ->update(['servicio_id' => $serviceId]);

        $ownerInvoiceId = $this->createInvoice($ownerAssociation, '2025-02-01', 'Pendiente');
        $this->db->table('facturas')->where('id', $ownerInvoiceId)->update(['consumo_periodo' => '12.500']);
        $ownerPreviousInvoiceId = $this->createInvoice($ownerAssociation, '2024-12-01', 'Pagada');
        $this->db->table('facturas')->where('id', $ownerPreviousInvoiceId)->update(['consumo_periodo' => '5.000']);
        $otherInvoiceId = $this->createInvoice($otherAssociation, '2025-03-01', 'Pagada');
        $this->db->table('facturas')->where('id', $otherInvoiceId)->update(['consumo_periodo' => '7.500']);
        $pendingInvoiceId = $this->createInvoice($pendingAssociation, '2025-04-01', 'Pendiente');
        $this->db->table('facturas')->where('id', $pendingInvoiceId)->update(['consumo_periodo' => '100.000']);

        $dashboard = new AdminDashboardModel();
        $serviceMetrics = $dashboard->findServiceConsumptionByYear(2025);
        $this->assertCount(1, $serviceMetrics);
        $this->assertSame(20.0, $serviceMetrics[0]['consumo_total']);
        $this->assertCount(2, $serviceMetrics[0]['inmuebles']);
        $this->assertSame(['Ana Consumo', 'Beto Consumo'], array_column($serviceMetrics[0]['inmuebles'], 'propietario'));
        $this->assertContains(2025, $dashboard->findAvailableConsumptionYears());

        $ownerPropertyId = $this->propertyId($ownerAssociation);
        $history = $dashboard->findPropertyInvoiceHistory($ownerPropertyId);
        $this->assertSame('Casa Ana', $history['property']['nombre']);
        $this->assertSame('Ana Consumo', $history['property']['propietario']);
        $this->assertCount(2, $history['invoices']);

        $adminResponse = $this->withSession(['user_id' => $adminId])
            ->get('admin/dashboard/consumo?year=2025');
        $adminResponse->assertStatus(200);
        $adminResponseData = json_decode($adminResponse->response()->getBody(), true);
        $this->assertEquals(20.0, $adminResponseData['services'][0]['consumo_total']);

        $ownerResponse = $this->withSession(['user_id' => $ownerId])
            ->get('admin/dashboard/consumo?year=2025');
        $ownerResponse->assertStatus(403);

        $historyResponse = $this->withSession(['user_id' => $adminId])
            ->get('admin/inmuebles/' . $ownerPropertyId . '/facturas');
        $historyResponse->assertStatus(200);
        $historyResponseData = json_decode($historyResponse->response()->getBody(), true);
        $this->assertCount(2, $historyResponseData['invoices']);

        $ownerHistoryResponse = $this->withSession(['user_id' => $ownerId])
            ->get('admin/inmuebles/' . $ownerPropertyId . '/facturas');
        $ownerHistoryResponse->assertStatus(403);

        $notFoundHistory = $this->withSession(['user_id' => $adminId])
            ->get('admin/inmuebles/999999/facturas');
        $notFoundHistory->assertStatus(404);
    }

    public function testOverdueDetailsAndAnnualInvoiceHistoryUseTenRowsAndKeepFilters(): void
    {
        $adminId = $this->createUser('dashboard-pagination-admin@example.test', 'Admin', 'Paginación', RolModel::ROLE_ADMINISTRATOR);
        $ownerId = $this->createUser('dashboard-pagination-owner@example.test', 'Ana', 'Paginación', RolModel::ROLE_OWNER);
        $associationId = $this->createAssociation(
            $ownerId,
            'Casa con muchas facturas',
            'Electricidad',
            'Luz de Prueba',
            '2025-01-01 10:00:00'
        );
        $today = new DateTimeImmutable('today');

        for ($month = 1; $month <= 12; $month++) {
            $invoiceId = $this->createInvoice(
                $associationId,
                sprintf('2025-%02d-01', $month),
                'Pendiente'
            );
            $this->setDueDates($invoiceId, $today->modify('-' . $month . ' days'));
        }

        $dashboard = new AdminDashboardModel();
        $firstPage = $dashboard->findOverdueInvoiceDetails(1);
        $secondPage = $dashboard->findOverdueInvoiceDetails(2);
        $filteredPage = $dashboard->findOverdueInvoiceDetails(
            1,
            10,
            'Ana',
            $today->modify('-5 days')->format('Y-m-d'),
            $today->modify('-3 days')->format('Y-m-d')
        );
        $propertyId = $this->propertyId($associationId);
        $historyPage = $dashboard->findPropertyInvoiceHistory($propertyId, 2);
        $filteredHistory = $dashboard->findPropertyInvoiceHistory($propertyId, 1, 10, [
            'buscar' => 'Electricidad',
            'estado' => 'Vencida',
            'desde' => $today->modify('-5 days')->format('Y-m-d'),
            'hasta' => $today->modify('-3 days')->format('Y-m-d'),
        ]);

        $this->assertSame(12, $firstPage['total']);
        $this->assertCount(10, $firstPage['items']);
        $this->assertSame(2, $secondPage['page']);
        $this->assertCount(2, $secondPage['items']);
        $this->assertSame(3, $filteredPage['total']);
        $this->assertSame(12, $historyPage['total']);
        $this->assertCount(2, $historyPage['invoices']);
        $this->assertSame(3, $filteredHistory['total']);
        $this->assertCount(3, $filteredHistory['invoices']);

        $response = $this->withSession(['user_id' => $adminId])
            ->get('admin/inmuebles/' . $propertyId . '/facturas?page=2&estado=Vencida&buscar=Electricidad');
        $response->assertStatus(200);
        $responseData = json_decode($response->response()->getBody(), true);
        $this->assertSame(12, $responseData['total']);
        $this->assertCount(2, $responseData['invoices']);

        $invalidFilter = $this->withSession(['user_id' => $adminId])
            ->get('admin/inmuebles/' . $propertyId . '/facturas?desde=2025-02-31');
        $invalidFilter->assertStatus(400);

        $filteredDashboard = $this->withSession(['user_id' => $adminId])
            ->get('home?buscar_mora=Ana&desde_mora=' . $today->modify('-5 days')->format('Y-m-d')
                . '&hasta_mora=' . $today->modify('-3 days')->format('Y-m-d'));
        $filteredDashboard->assertStatus(200);
        $filteredDashboard->assertSee('3 registros');
        $filteredDashboard->assertSee('Casa con muchas facturas');
    }

    private function createUser(
        string $email,
        string $firstName,
        string $lastName,
        ?string $role = null
    ): int {
        $result = (new UserModel())->registerWithDefaultRole([
            'nombre' => $firstName,
            'apellido' => $lastName,
            'email' => $email,
            'password' => password_hash('Passw0rd!', PASSWORD_DEFAULT),
            'telefono' => '',
        ]);
        $this->assertSame(UserModel::REGISTRATION_SUCCESS, $result['status']);

        if ($role !== null) {
            $this->assertSame(
                UserModel::APPROVAL_SUCCESS,
                (new UserModel())->approvePendingUser($result['userId'], $role)
            );
        }

        $this->db->table('usuarios')
            ->where('id', $result['userId'])
            ->update(['created_at' => '2025-02-12 12:00:00']);

        return (int) $result['userId'];
    }

    private function createAssociation(
        int $ownerId,
        string $propertyName,
        string $serviceName,
        string $provider,
        string $createdAt
    ): int {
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
            'estado' => 'Disponible',
            'estado_actividad' => 'Activo',
            'usuario_id' => $ownerId,
            'direccion_id' => $addressId,
            'created_at' => $createdAt,
        ]);
        $propertyId = (int) $this->db->insertID();

        $unit = match ($serviceName) {
            'Agua', 'Gas' => 'm3',
            'Electricidad' => 'kWh',
            default => 'Mes',
        };
        $this->db->table('servicios')->insert([
            'nombre' => $serviceName,
            'tipo_servicio' => $serviceName,
            'unidad_medida_std' => $unit,
            'proveedor' => $provider,
            'categoria' => 'Publico',
            'created_at' => $createdAt,
        ]);
        $serviceId = (int) $this->db->insertID();

        $this->db->table('inmueble_servicios')->insert([
            'inmueble_id' => $propertyId,
            'servicio_id' => $serviceId,
            'titular_inmueble' => 'Propietario de Prueba',
            'estado' => 'Activo',
            'estado_vinculacion' => 'Activo',
            'created_at' => $createdAt,
        ]);

        return (int) $this->db->insertID();
    }

    private function propertyId(int $associationId): int
    {
        return (int) $this->db->table('inmueble_servicios')
            ->select('inmueble_id')
            ->where('id', $associationId)
            ->get()
            ->getRow()
            ->inmueble_id;
    }

    private function createInvoice(int $associationId, string $period, string $status): int
    {
        $this->db->table('facturas')->insert([
            'inmueble_servicio_id' => $associationId,
            'periodo_facturacion' => $period,
            'fecha_emision' => substr($period, 0, 7) . '-05',
            'fecha_primer_vencimiento' => substr($period, 0, 7) . '-20',
            'fecha_segundo_vencimiento' => null,
            'monto_total' => '1000.00',
            'estado_factura' => $status,
            'fecha_pago_realizado' => $status === 'Pagada' ? '2025-05-20' : null,
        ]);

        return (int) $this->db->insertID();
    }

    private function setDueDates(int $invoiceId, DateTimeImmutable $firstDueDate, ?DateTimeImmutable $secondDueDate = null): void
    {
        $this->db->table('facturas')
            ->where('id', $invoiceId)
            ->update([
                'fecha_primer_vencimiento' => $firstDueDate->format('Y-m-d'),
                'fecha_segundo_vencimiento' => $secondDueDate?->format('Y-m-d'),
            ]);
    }
}
