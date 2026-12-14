<?php

use App\Database\Migrations\AddAssociationPropertySuspension;
use App\Database\Migrations\AddEstadoVinculacion;
use App\Database\Migrations\AddProvinciaToDirecciones;
use App\Database\Migrations\AddUserManagementState;
use App\Database\Migrations\ConvertirEstadoActivoInmuebles;
use App\Database\Migrations\CreateServiInmuebleSchema;
use App\Models\OwnerConsumptionReportModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

require_once APPPATH . 'Database/Migrations/2026-11-10-214318_CreateServiInmuebleSchema.php';
require_once APPPATH . 'Database/Migrations/2026-11-14-020000_AddUserManagementState.php';
require_once APPPATH . 'Database/Migrations/2026-11-17-190000_AddProvinciaToDirecciones.php';
require_once APPPATH . 'Database/Migrations/2026-11-18-180000_AddEstadoVinculacion.php';
require_once APPPATH . 'Database/Migrations/2026-11-18-190000_ConvertirEstadoActivoInmuebles.php';
require_once APPPATH . 'Database/Migrations/2026-11-19-120000_AddAssociationPropertySuspension.php';

/**
 * @internal
 */
final class OwnerConsumptionReportTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = db_connect('tests');
        $forge = Database::forge($this->db);
        $tables = [
            'facturas',
            'inmueble_servicios',
            'servicios',
            'inmuebles',
            'direcciones',
            'rol_usuario',
            'roles',
            'usuarios',
        ];
        foreach ($tables as $table) {
            $forge->dropTable($table, true, true);
        }
        (new CreateServiInmuebleSchema($forge))->up();
        (new AddUserManagementState($forge))->up();
        (new AddProvinciaToDirecciones($forge))->up();
        (new AddEstadoVinculacion($forge))->up();
        (new ConvertirEstadoActivoInmuebles($forge))->up();
        (new AddAssociationPropertySuspension($forge))->up();
    }

    protected function tearDown(): void
    {
        $this->db->close();
        parent::tearDown();
    }

    public function testAnnualReportIsScopedToSelectedPropertyAndKeepsMissingMonthsWithoutData(): void
    {
        $ownerId = $this->createUser('consumption-owner@example.test');
        $otherOwnerId = $this->createUser('consumption-other@example.test');
        $adminId = $this->createUser('consumption-admin@example.test', 1);
        $propertyOne = $this->createProperty($ownerId, 'Casa Norte');
        $propertyTwo = $this->createProperty($ownerId, 'Casa Sur');
        $otherProperty = $this->createProperty($otherOwnerId, 'Casa ajena');
        $serviceId = $this->createService('Agua', 'Aguas de Prueba', 'm3');
        $this->createAssociation($propertyOne, $serviceId);
        $this->createAssociation($propertyTwo, $serviceId);
        $this->createAssociation($otherProperty, $serviceId);

        $this->createInvoice($propertyOne, $serviceId, '2025-01-01', '10.000');
        $this->createInvoice($propertyOne, $serviceId, '2025-03-01', '20.000');
        $this->createInvoice($propertyTwo, $serviceId, '2025-01-01', '30.000');
        $this->createInvoice($propertyOne, $serviceId, '2026-03-01', '0.000');
        $this->createInvoice($propertyTwo, $serviceId, '2026-02-01', '40.000');
        $this->createInvoice($otherProperty, $serviceId, '2025-01-01', '500.000');

        $model = new OwnerConsumptionReportModel();
        $properties = $model->findPropertiesForOwner($ownerId);
        $report = $model->findAnnualMetricsForProperty($ownerId, $propertyOne, 2025, 2026);

        $this->assertCount(2, $properties);
        $this->assertSame('Casa Norte', $report['property']['nombre']);
        $this->assertCount(1, $report['services']);
        $this->assertSame('Agua', $report['services'][0]['nombre']);
        $this->assertSame(30.0, $report['services'][0]['annual']['current']);
        $this->assertSame(0.0, $report['services'][0]['annual']['comparison']);
        $this->assertSame(10.0, $report['services'][0]['months'][0]['current']);
        $this->assertNull($report['services'][0]['months'][0]['comparison']);
        $this->assertNull($report['services'][0]['months'][1]['current']);
        $this->assertSame(20.0, $report['services'][0]['months'][2]['current']);
        $this->assertSame(0.0, $report['services'][0]['months'][2]['comparison']);
        $this->assertNull($model->findAnnualMetricsForProperty($ownerId, $otherProperty, 2025, 2026));

        $response = $this->withSession(['user_id' => $ownerId])
            ->get('home/consumos?property_id=' . $propertyOne . '&current_year=2025&comparison_year=2024');
        $response->assertStatus(200);
        $responseData = json_decode($response->response()->getBody(), true);
        $this->assertEquals(30.0, $responseData['report']['services'][0]['annual']['current']);
        $this->assertSame('Casa Norte', $responseData['report']['property']['nombre']);

        $foreignPropertyResponse = $this->withSession(['user_id' => $ownerId])
            ->get('home/consumos?property_id=' . $otherProperty . '&current_year=2025&comparison_year=2024');
        $foreignPropertyResponse->assertStatus(404);

        $sameYearResponse = $this->withSession(['user_id' => $ownerId])
            ->get('home/consumos?property_id=' . $propertyOne . '&current_year=2025&comparison_year=2025');
        $sameYearResponse->assertStatus(400);

        $anonymousResponse = $this->withSession([])->get('home/consumos');
        $anonymousResponse->assertRedirectTo(base_url());

        $administratorResponse = $this->withSession(['user_id' => $adminId])->get('home/consumos');
        $administratorResponse->assertStatus(403);

        $ownerHome = $this->withSession(['user_id' => $ownerId])->get('home');
        $ownerHome->assertStatus(200);
        $ownerHome->assertSee('Consumo anual por inmueble');

        $adminHome = $this->withSession(['user_id' => $adminId])->get('home');
        $adminHome->assertStatus(200);
        $adminHome->assertDontSee('Consumo anual por inmueble');
    }

    private function createUser(string $email, int $roleId = 2): int
    {
        $this->db->table('usuarios')->insert([
            'nombre' => 'Propietario',
            'apellido' => 'Consumos',
            'email' => $email,
            'password' => 'test',
            'activo' => 1,
            'estado_solicitud' => 'Aprobada',
        ]);
        $ownerId = (int) $this->db->insertID();
        $this->db->table('rol_usuario')->insert(['usuario_id' => $ownerId, 'rol_id' => $roleId]);

        return $ownerId;
    }

    private function createProperty(int $ownerId, string $name): int
    {
        $this->db->table('direcciones')->insert([
            'calle' => 'Calle de prueba',
            'numero' => '1',
            'ciudad' => 'Localidad de prueba',
        ]);
        $addressId = (int) $this->db->insertID();

        $this->db->table('inmuebles')->insert([
            'alias_nombre' => $name,
            'tipo' => 'Casa',
            'superficie' => 100,
            'estado' => 'Disponible',
            'estado_actividad' => 'Activo',
            'usuario_id' => $ownerId,
            'direccion_id' => $addressId,
        ]);

        return (int) $this->db->insertID();
    }

    private function createService(string $name, string $provider, string $unit): int
    {
        $this->db->table('servicios')->insert([
            'nombre' => $name,
            'unidad_medida_std' => $unit,
            'proveedor' => $provider,
            'categoria' => $name,
        ]);

        return (int) $this->db->insertID();
    }

    private function createAssociation(int $propertyId, int $serviceId): void
    {
        $this->db->table('inmueble_servicios')->insert([
            'inmueble_id' => $propertyId,
            'servicio_id' => $serviceId,
            'titular_inmueble' => 'Titular de prueba',
            'estado' => 'Activo',
            'estado_vinculacion' => 'Activo',
        ]);
    }

    private function createInvoice(int $propertyId, int $serviceId, string $period, string $consumption): void
    {
        $associationId = (int) $this->db->table('inmueble_servicios')
            ->select('id')
            ->where('inmueble_id', $propertyId)
            ->where('servicio_id', $serviceId)
            ->get()
            ->getRow()
            ->id;

        $this->db->table('facturas')->insert([
            'inmueble_servicio_id' => $associationId,
            'periodo_facturacion' => $period,
            'fecha_emision' => $period,
            'fecha_primer_vencimiento' => $period,
            'monto_total' => '100.00',
            'consumo_periodo' => $consumption,
            'estado_factura' => 'Pendiente',
        ]);
    }
}
