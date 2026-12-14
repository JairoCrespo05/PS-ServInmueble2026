<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use DateTimeImmutable;
use InvalidArgumentException;

class AdminDashboardModel extends Model
{
    public const CHART_PROPERTIES          = 'properties';
    public const CHART_OWNERS              = 'owners';
    public const CHART_ASSOCIATIONS        = 'associations';
    public const CHART_SERVICE_TYPES       = 'service_types';

    /**
     * @return list<array<string, mixed>>
     */
    public function findPropertyServiceSummary(): array
    {
        $rows = $this->db->table('inmuebles i')
            ->select([
                'i.id AS inmueble_id',
                'i.alias_nombre',
                'i.tipo',
                'i.estado AS estado_inmueble',
                'i.estado_actividad',
                'i.usuario_id',
                'u.nombre AS usuario_nombre',
                'u.apellido AS usuario_apellido',
                'u.activo AS usuario_activo',
                'r.nombre AS usuario_rol',
                'isv.id AS asociacion_id',
                'isv.estado AS estado_asociacion',
                'isv.estado_vinculacion',
                "CASE WHEN i.estado_actividad = 'Inactivo' OR LOWER(TRIM(isv.estado)) = 'inactivo' THEN 'Inactivo' ELSE isv.estado_vinculacion END AS estado_efectivo",
                's.nombre AS servicio_nombre',
                's.tipo_servicio AS servicio_tipo',
                's.categoria AS servicio_categoria',
                's.proveedor AS servicio_proveedor',
            ])
            ->join('usuarios u', 'u.id = i.usuario_id', 'left')
            ->join('rol_usuario ru', 'ru.usuario_id = u.id', 'left')
            ->join('roles r', 'r.id = ru.rol_id', 'left')
            ->join('inmueble_servicios isv', 'isv.inmueble_id = i.id', 'left')
            ->join('servicios s', 's.id = isv.servicio_id', 'left')
            ->orderBy('i.id', 'DESC')
            ->orderBy('isv.id', 'ASC')
            ->get()
            ->getResultArray();

        $properties = [];
        foreach ($rows as $row) {
            $propertyId = (int) $row['inmueble_id'];
            if (! isset($properties[$propertyId])) {
                $hasOwner = $row['usuario_id'] !== null;
                $properties[$propertyId] = [
                    'id' => $propertyId,
                    'alias_nombre' => $row['alias_nombre'],
                    'tipo' => $row['tipo'],
                    'estado' => $row['estado_inmueble'],
                    'estado_actividad' => $row['estado_actividad'],
                    'usuario_nombre' => $hasOwner
                        ? trim((string) $row['usuario_nombre'] . ' ' . (string) $row['usuario_apellido'])
                        : 'Sin usuario asignado',
                    'usuario_rol' => $row['usuario_rol'],
                    'usuario_estado' => ! $hasOwner
                        ? 'Sin asignar'
                        : ((bool) $row['usuario_activo'] ? 'Activa' : 'Baja'),
                    'servicios' => [],
                ];
            }

            if ($row['asociacion_id'] !== null) {
                $properties[$propertyId]['servicios'][] = [
                    'nombre' => $row['servicio_nombre'],
                    'tipo_servicio' => $row['servicio_tipo'],
                    'categoria' => $row['servicio_categoria'],
                    'proveedor' => $row['servicio_proveedor'],
                    'estado' => $row['estado_asociacion'],
                    'estado_vinculacion' => $row['estado_vinculacion'],
                    'estado_efectivo' => $row['estado_efectivo'],
                ];
            }
        }

        return array_values($properties);
    }

    /**
     * @return array{
     *     owners: int,
     *     properties_active: int,
     *     properties_inactive: int,
     *     associations_active: int,
     *     associations_inactive: int,
     *     invoices_pending: int,
     *     invoices_paid: int,
     *     invoices_overdue: int,
     *     overdue_percentage: ?float
     * }
     */
    public function findGlobalMetrics(): array
    {
        // Joined builders share the connection's alias tracking, so count without resetting each clone.
        $owners = $this->scopeApprovedOwners($this->db->table('usuarios u'));
        $ownerCount = (clone $owners)->countAllResults(false);

        $properties = $this->scopeApprovedOwners(
            $this->db->table('inmuebles i')->join('usuarios u', 'u.id = i.usuario_id')
        );
        $propertyCount = (clone $properties)->countAllResults(false);
        $activeProperties = (clone $properties)
            ->where('i.estado_actividad', 'Activo')
            ->countAllResults(false);

        $associations = $this->scopeApprovedOwners(
            $this->db->table('inmueble_servicios isv')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->join('usuarios u', 'u.id = i.usuario_id')
        );
        $associationCount = (clone $associations)->countAllResults(false);
        $activeAssociations = (clone $associations)
            ->where('isv.estado !=', 'Inactivo')
            ->where('i.estado_actividad !=', 'Inactivo')
            ->countAllResults(false);

        $invoices = $this->scopeApprovedOwners(
            $this->db->table('facturas f')
                ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->join('usuarios u', 'u.id = i.usuario_id')
        );
        $pendingCount = (clone $invoices)
            ->where('f.estado_factura', 'Pendiente')
            ->countAllResults(false);
        $paidCount = (clone $invoices)
            ->where('f.estado_factura', 'Pagada')
            ->countAllResults(false);

        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $overdueCount = (clone $invoices)
            ->where('f.estado_factura', 'Pendiente')
            ->where(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' <', $today)
            ->countAllResults(false);

        return [
            'owners' => $ownerCount,
            'properties_active' => $activeProperties,
            'properties_inactive' => $propertyCount - $activeProperties,
            'associations_active' => $activeAssociations,
            'associations_inactive' => $associationCount - $activeAssociations,
            'invoices_pending' => $pendingCount,
            'invoices_paid' => $paidCount,
            'invoices_overdue' => $overdueCount,
            'overdue_percentage' => $pendingCount === 0
                ? null
                : ($overdueCount / $pendingCount) * 100,
        ];
    }

    /**
     * @return list<int>
     */
    public function findAvailableChartYears(): array
    {
        $years = [];
        $this->appendDistinctYears(
            $years,
            $this->scopeApprovedOwners($this->db->table('usuarios u')),
            'u.created_at'
        );
        $this->appendDistinctYears(
            $years,
            $this->scopeApprovedOwners(
                $this->db->table('inmuebles i')->join('usuarios u', 'u.id = i.usuario_id')
            ),
            'i.created_at'
        );
        $this->appendDistinctYears(
            $years,
            $this->scopeApprovedOwners(
                $this->db->table('inmueble_servicios isv')
                    ->join('inmuebles i', 'i.id = isv.inmueble_id')
                    ->join('usuarios u', 'u.id = i.usuario_id')
            ),
            'isv.created_at'
        );
        $this->appendDistinctYears($years, $this->db->table('servicios s'), 's.created_at');

        $years = array_values(array_unique($years));
        rsort($years, SORT_NUMERIC);

        return $years === [] ? [(int) date('Y')] : $years;
    }

    /**
     * @return array{year: int, metric: string, values: list<int>}
     */
    public function findMonthlyChartData(int $year, string $metric): array
    {
        $chartSources = [
            self::CHART_PROPERTIES => [
                $this->scopeApprovedOwners(
                    $this->db->table('inmuebles i')->join('usuarios u', 'u.id = i.usuario_id')
                ),
                'i.created_at',
            ],
            self::CHART_OWNERS => [
                $this->scopeApprovedOwners($this->db->table('usuarios u')),
                'u.created_at',
            ],
            self::CHART_ASSOCIATIONS => [
                $this->scopeApprovedOwners(
                    $this->db->table('inmueble_servicios isv')
                        ->join('inmuebles i', 'i.id = isv.inmueble_id')
                        ->join('usuarios u', 'u.id = i.usuario_id')
                ),
                'isv.created_at',
            ],
            self::CHART_SERVICE_TYPES => [
                $this->db->table('servicios s'),
                's.created_at',
            ],
        ];

        if (! isset($chartSources[$metric])) {
            throw new InvalidArgumentException('La métrica solicitada no es válida.');
        }

        $start = sprintf('%04d-01-01', $year);
        $end = sprintf('%04d-01-01', $year + 1);
        [$query, $createdAtField] = $chartSources[$metric];
        $rows = $query
            ->select($createdAtField)
            ->where($createdAtField . ' >=', $start)
            ->where($createdAtField . ' <', $end)
            ->get()
            ->getResultArray();

        $values = array_fill(0, 12, 0);
        foreach ($rows as $row) {
            $month = (int) substr((string) $row['created_at'], 5, 2);
            if ($month >= 1 && $month <= 12) {
                $values[$month - 1]++;
            }
        }

        return [
            'year' => $year,
            'metric' => $metric,
            'values' => $values,
        ];
    }

    /**
     * @return array{
     *     items: list<array<string, mixed>>,
     *     total: int,
     *     page: int,
     *     page_count: int
     * }
     */
    public function findOverdueInvoiceDetails(
        int $page = 1,
        int $perPage = 10,
        string $search = '',
        string $from = '',
        string $to = ''
    ): array
    {
        $today = new DateTimeImmutable('today');
        $todayString = $today->format('Y-m-d');
        $effectiveDueDate = FacturaModel::FECHA_VENCIMIENTO_EFECTIVA;
        $query = $this->scopeApprovedOwners(
            $this->db->table('facturas f')
                ->select([
                    'f.id AS factura_id',
                    'f.periodo_facturacion',
                    'f.monto_total',
                    'i.alias_nombre',
                    's.nombre AS servicio_nombre',
                    's.proveedor',
                    'u.nombre AS propietario_nombre',
                    'u.apellido AS propietario_apellido',
                ])
                ->select($effectiveDueDate . ' AS fecha_vencimiento_efectivo', false)
                ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->join('servicios s', 's.id = isv.servicio_id')
                ->join('usuarios u', 'u.id = i.usuario_id')
        )
            ->where('f.estado_factura', 'Pendiente')
            ->where($effectiveDueDate . ' <', $todayString);
        if ($search !== '') {
            $query->groupStart()
                ->like('u.nombre', $search)
                ->orLike('u.apellido', $search)
                ->orLike('i.alias_nombre', $search)
                ->orLike('s.nombre', $search)
                ->orLike('s.proveedor', $search)
                ->groupEnd();
        }
        if ($from !== '') {
            $query->where($effectiveDueDate . ' >=', $from);
        }
        if ($to !== '') {
            $query->where($effectiveDueDate . ' <=', $to);
        }

        $total = (clone $query)->countAllResults(false);
        $perPage = max(1, $perPage);
        $pageCount = (int) ceil($total / $perPage);
        $page = min(max(1, $page), max(1, $pageCount));

        $items = (clone $query)
            ->orderBy($effectiveDueDate, 'ASC', false)
            ->orderBy('f.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        foreach ($items as &$invoice) {
            $invoice['dias_mora'] = (int) (new DateTimeImmutable($invoice['fecha_vencimiento_efectivo']))
                ->diff($today)
                ->format('%a');
        }
        unset($invoice);

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'page_count' => $pageCount,
        ];
    }

    /**
     * @return list<int>
     */
    public function findAvailableConsumptionYears(): array
    {
        $rows = $this->scopeApprovedOwners(
            $this->db->table('facturas f')
                ->select('f.periodo_facturacion')
                ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->join('usuarios u', 'u.id = i.usuario_id')
        )
            ->where('f.consumo_periodo IS NOT NULL', null, false)
            ->get()
            ->getResultArray();

        $years = [];
        foreach ($rows as $row) {
            $year = (int) substr((string) $row['periodo_facturacion'], 0, 4);
            if ($year > 0) {
                $years[$year] = $year;
            }
        }

        if ($years === []) {
            return [(int) date('Y')];
        }

        rsort($years, SORT_NUMERIC);

        return array_values($years);
    }

    /**
     * @return list<array{
     *     id: int, nombre: string, proveedor: string, unidad: string,
     *     consumo_total: float, facturas: int,
     *     inmuebles: list<array{
     *         id: int, nombre: string, propietario: string,
     *         consumo: float, facturas: int
     *     }>
     * }>
     */
    public function findServiceConsumptionByYear(int $year): array
    {
        $rows = $this->scopeApprovedOwners(
            $this->db->table('facturas f')
                ->select([
                    's.id AS servicio_id',
                    's.nombre AS servicio_nombre',
                    's.proveedor',
                    's.unidad_medida_std',
                    'i.id AS inmueble_id',
                    'i.alias_nombre',
                    'u.nombre AS propietario_nombre',
                    'u.apellido AS propietario_apellido',
                    'SUM(f.consumo_periodo) AS consumo_total',
                    'COUNT(f.id) AS cantidad_facturas',
                ])
                ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->join('usuarios u', 'u.id = i.usuario_id')
                ->join('servicios s', 's.id = isv.servicio_id')
        )
            ->where('f.consumo_periodo IS NOT NULL', null, false)
            ->where('f.periodo_facturacion >=', sprintf('%04d-01-01', $year))
            ->where('f.periodo_facturacion <', sprintf('%04d-01-01', $year + 1))
            ->groupBy([
                's.id',
                's.nombre',
                's.proveedor',
                's.unidad_medida_std',
                'i.id',
                'i.alias_nombre',
                'u.nombre',
                'u.apellido',
            ])
            ->orderBy('s.unidad_medida_std', 'ASC')
            ->orderBy('consumo_total', 'DESC')
            ->orderBy('s.nombre', 'ASC')
            ->get()
            ->getResultArray();

        $services = [];
        foreach ($rows as $row) {
            $serviceId = (int) $row['servicio_id'];
            if (! isset($services[$serviceId])) {
                $services[$serviceId] = [
                    'id' => $serviceId,
                    'nombre' => (string) $row['servicio_nombre'],
                    'proveedor' => (string) $row['proveedor'],
                    'unidad' => (string) $row['unidad_medida_std'],
                    'consumo_total' => 0.0,
                    'facturas' => 0,
                    'inmuebles' => [],
                ];
            }

            $propertyId = (int) $row['inmueble_id'];
            $propertyConsumption = (float) $row['consumo_total'];
            $invoiceCount = (int) $row['cantidad_facturas'];
            $services[$serviceId]['consumo_total'] += $propertyConsumption;
            $services[$serviceId]['facturas'] += $invoiceCount;
            $services[$serviceId]['inmuebles'][] = [
                'id' => $propertyId,
                'nombre' => (string) $row['alias_nombre'],
                'propietario' => trim(
                    (string) $row['propietario_nombre'] . ' ' . (string) $row['propietario_apellido']
                ),
                'consumo' => round($propertyConsumption, 3),
                'facturas' => $invoiceCount,
            ];
        }

        foreach ($services as &$service) {
            $service['consumo_total'] = round($service['consumo_total'], 3);
            usort($service['inmuebles'], static fn (array $a, array $b): int =>
                $b['consumo'] <=> $a['consumo'] ?: strcmp($a['nombre'], $b['nombre'])
            );
        }
        unset($service);

        $services = array_values($services);
        usort($services, static fn (array $a, array $b): int =>
            strcmp($a['unidad'], $b['unidad'])
                ?: ($b['consumo_total'] <=> $a['consumo_total'])
                ?: strcmp($a['nombre'], $b['nombre'])
        );

        return $services;
    }

    /**
     * @return array{
     *     property: array{id: int, nombre: string, propietario: string},
     *     invoices: list<array<string, mixed>>,
     *     total: int, page: int, page_count: int
     * }|null
     */
    public function findPropertyInvoiceHistory(
        int $propertyId,
        int $page = 1,
        int $perPage = 10,
        array $filters = []
    ): ?array
    {
        $property = $this->scopeApprovedOwners(
            $this->db->table('inmuebles i')
                ->select([
                    'i.id',
                    'i.alias_nombre',
                    'u.nombre AS propietario_nombre',
                    'u.apellido AS propietario_apellido',
                ])
                ->join('usuarios u', 'u.id = i.usuario_id')
        )
            ->where('i.id', $propertyId)
            ->get()
            ->getRowArray();

        if ($property === null) {
            return null;
        }

        $query = $this->scopeApprovedOwners(
            $this->db->table('facturas f')
                ->select([
                    'f.id AS factura_id',
                    'f.periodo_facturacion',
                    'f.monto_total',
                    'f.consumo_periodo',
                    'f.estado_factura',
                    's.nombre AS servicio_nombre',
                    's.proveedor',
                    's.unidad_medida_std AS unidad',
                ])
                ->select(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' AS fecha_vencimiento_efectivo', false)
                ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->join('usuarios u', 'u.id = i.usuario_id')
                ->join('servicios s', 's.id = isv.servicio_id')
        )
            ->where('i.id', $propertyId);

        $search = trim((string) ($filters['buscar'] ?? ''));
        if ($search !== '') {
            $query->groupStart()
                ->like('s.nombre', $search)
                ->orLike('s.proveedor', $search)
                ->orLike('f.periodo_facturacion', $search)
                ->groupEnd();
        }

        $effectiveDueDate = FacturaModel::FECHA_VENCIMIENTO_EFECTIVA;
        $from = (string) ($filters['desde'] ?? '');
        $to = (string) ($filters['hasta'] ?? '');
        if ($from !== '') {
            $query->where($effectiveDueDate . ' >=', $from);
        }
        if ($to !== '') {
            $query->where($effectiveDueDate . ' <=', $to);
        }

        $status = (string) ($filters['estado'] ?? '');
        if ($status === 'Pagada') {
            $query->where('f.estado_factura', 'Pagada');
        } elseif ($status === 'Vencida') {
            $query->where('f.estado_factura', 'Pendiente')
                ->where($effectiveDueDate . ' <', date('Y-m-d'));
        } elseif ($status === 'Pendiente') {
            $query->where('f.estado_factura', 'Pendiente')
                ->where($effectiveDueDate . ' >=', date('Y-m-d'));
        }

        $total = (clone $query)->countAllResults();
        $perPage = max(1, $perPage);
        $pageCount = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pageCount);
        $invoices = (clone $query)
            ->orderBy('f.periodo_facturacion', 'DESC')
            ->orderBy('f.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        return [
            'property' => [
                'id' => (int) $property['id'],
                'nombre' => (string) $property['alias_nombre'],
                'propietario' => trim(
                    (string) $property['propietario_nombre'] . ' ' . (string) $property['propietario_apellido']
                ),
            ],
            'invoices' => $invoices,
            'total' => $total,
            'page' => $page,
            'page_count' => $pageCount,
        ];
    }

    private function scopeApprovedOwners(BaseBuilder $query): BaseBuilder
    {
        return $query
            ->join('rol_usuario ru', 'ru.usuario_id = u.id')
            ->join('roles r', 'r.id = ru.rol_id')
            ->where('r.nombre', RolModel::ROLE_OWNER)
            ->where('u.estado_solicitud', UserModel::REQUEST_APPROVED);
    }

    /**
     * @param list<int> $years
     */
    private function appendDistinctYears(array &$years, BaseBuilder $query, string $createdAtField): void
    {
        $yearExpression = $this->db->DBDriver === 'SQLite3'
            ? "CAST(strftime('%Y', {$createdAtField}) AS INTEGER)"
            : "YEAR({$createdAtField})";
        $rows = $query
            ->select($yearExpression . ' AS year', false)
            ->distinct()
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $year = (int) $row['year'];
            if ($year > 0) {
                $years[] = $year;
            }
        }
    }
}
