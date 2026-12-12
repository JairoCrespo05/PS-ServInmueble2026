<?php

namespace App\Models;

use CodeIgniter\Model;

class OwnerConsumptionReportModel extends Model
{
    /**
     * @return list<array{id: int, nombre: string}>
     */
    public function findPropertiesForOwner(int $ownerId): array
    {
        $rows = $this->db->table('inmuebles i')
            ->select(['i.id', 'i.alias_nombre'])
            ->where('i.usuario_id', $ownerId)
            ->orderBy('i.alias_nombre', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'nombre' => (string) $row['alias_nombre'],
        ], $rows);
    }

    /**
     * @return list<int>
     */
    public function findAvailableYearsForProperty(int $ownerId, int $propertyId): array
    {
        $periods = $this->db->table('facturas f')
            ->select('f.periodo_facturacion')
            ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
            ->join('inmuebles i', 'i.id = isv.inmueble_id')
            ->where('i.usuario_id', $ownerId)
            ->where('i.id', $propertyId)
            ->where('f.consumo_periodo IS NOT NULL', null, false)
            ->get()
            ->getResultArray();

        $years = [];
        foreach ($periods as $period) {
            $year = (int) substr((string) $period['periodo_facturacion'], 0, 4);
            if ($year > 0) {
                $years[$year] = $year;
                $years[$year - 1] = $year - 1;
            }
        }

        $currentYear = (int) date('Y');
        $years[$currentYear] = $currentYear;
        $years[$currentYear - 1] = $currentYear - 1;
        rsort($years, SORT_NUMERIC);

        return array_values(array_unique($years));
    }

    /**
     * @return array{
     *     property: array{id: int, nombre: string},
     *     years: array{current: int, comparison: int},
     *     services: list<array{
     *         id: int, nombre: string, proveedor: string, unidad: string,
     *         annual: array{current: ?float, comparison: ?float},
     *         months: list<array{month: int, current: ?float, comparison: ?float}>
     *     }>
     * }|null
     */
    public function findAnnualMetricsForProperty(
        int $ownerId,
        int $propertyId,
        int $currentYear,
        int $comparisonYear
    ): ?array {
        $property = $this->db->table('inmuebles i')
            ->select(['i.id', 'i.alias_nombre'])
            ->where('i.usuario_id', $ownerId)
            ->where('i.id', $propertyId)
            ->get()
            ->getRowArray();

        if ($property === null) {
            return null;
        }

        $serviceRows = $this->db->table('inmueble_servicios isv')
            ->select([
                'isv.id AS asociacion_id',
                's.nombre AS servicio_nombre',
                's.proveedor',
                's.unidad_medida_std',
            ])
            ->join('inmuebles i', 'i.id = isv.inmueble_id')
            ->join('servicios s', 's.id = isv.servicio_id')
            ->where('i.usuario_id', $ownerId)
            ->where('i.id', $propertyId)
            ->orderBy('s.nombre', 'ASC')
            ->orderBy('s.proveedor', 'ASC')
            ->get()
            ->getResultArray();

        $services = [];
        foreach ($serviceRows as $row) {
            $associationId = (int) $row['asociacion_id'];
            $services[$associationId] = [
                'id' => $associationId,
                'nombre' => (string) $row['servicio_nombre'],
                'proveedor' => (string) $row['proveedor'],
                'unidad' => (string) $row['unidad_medida_std'],
                'annual_totals' => ['current' => 0.0, 'comparison' => 0.0],
                'annual_counts' => ['current' => 0, 'comparison' => 0],
                'monthly_totals' => [
                    'current' => array_fill(1, 12, 0.0),
                    'comparison' => array_fill(1, 12, 0.0),
                ],
                'monthly_counts' => [
                    'current' => array_fill(1, 12, 0),
                    'comparison' => array_fill(1, 12, 0),
                ],
            ];
        }

        if ($services !== []) {
            $startYear = min($currentYear, $comparisonYear);
            $endYear = max($currentYear, $comparisonYear);
            $invoiceRows = $this->db->table('facturas f')
                ->select([
                    'f.periodo_facturacion',
                    'f.consumo_periodo',
                    'isv.id AS asociacion_id',
                ])
                ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->where('i.usuario_id', $ownerId)
                ->where('i.id', $propertyId)
                ->where('f.consumo_periodo IS NOT NULL', null, false)
                ->where('f.periodo_facturacion >=', sprintf('%04d-01-01', $startYear))
                ->where('f.periodo_facturacion <', sprintf('%04d-01-01', $endYear + 1))
                ->get()
                ->getResultArray();

            foreach ($invoiceRows as $row) {
                $invoiceYear = (int) substr((string) $row['periodo_facturacion'], 0, 4);
                $periodType = match ($invoiceYear) {
                    $currentYear => 'current',
                    $comparisonYear => 'comparison',
                    default => null,
                };
                $month = (int) substr((string) $row['periodo_facturacion'], 5, 2);
                $associationId = (int) $row['asociacion_id'];
                if (
                    $periodType === null
                    || $month < 1
                    || $month > 12
                    || ! isset($services[$associationId])
                ) {
                    continue;
                }

                $consumption = (float) $row['consumo_periodo'];
                $services[$associationId]['annual_totals'][$periodType] += $consumption;
                $services[$associationId]['annual_counts'][$periodType]++;
                $services[$associationId]['monthly_totals'][$periodType][$month] += $consumption;
                $services[$associationId]['monthly_counts'][$periodType][$month]++;
            }
        }

        foreach ($services as &$service) {
            $annual = [];
            foreach (['current', 'comparison'] as $periodType) {
                $annual[$periodType] = $service['annual_counts'][$periodType] > 0
                    ? round($service['annual_totals'][$periodType], 3)
                    : null;
            }

            $months = [];
            for ($month = 1; $month <= 12; $month++) {
                $months[] = [
                    'month' => $month,
                    'current' => $service['monthly_counts']['current'][$month] > 0
                        ? round($service['monthly_totals']['current'][$month], 3)
                        : null,
                    'comparison' => $service['monthly_counts']['comparison'][$month] > 0
                        ? round($service['monthly_totals']['comparison'][$month], 3)
                        : null,
                ];
            }

            $service['annual'] = $annual;
            $service['months'] = $months;
            unset(
                $service['annual_totals'],
                $service['annual_counts'],
                $service['monthly_totals'],
                $service['monthly_counts']
            );
        }
        unset($service);

        return [
            'property' => [
                'id' => (int) $property['id'],
                'nombre' => (string) $property['alias_nombre'],
            ],
            'years' => [
                'current' => $currentYear,
                'comparison' => $comparisonYear,
            ],
            'services' => array_values($services),
        ];
    }

    /**
     * @return list<array{
     *     id: int,
     *     nombre: string,
     *     proveedor: string,
     *     unidad: string,
     *     inmuebles: list<array{id: int, nombre: string}>
     * }>
     */
    public function findServicesForOwner(int $ownerId): array
    {
        $rows = $this->db->table('servicios s')
            ->select([
                's.id AS servicio_id',
                's.nombre AS servicio_nombre',
                's.proveedor',
                's.unidad_medida_std',
                'i.id AS inmueble_id',
                'i.alias_nombre',
            ])
            ->join('inmueble_servicios isv', 'isv.servicio_id = s.id')
            ->join('inmuebles i', 'i.id = isv.inmueble_id')
            ->where('i.usuario_id', $ownerId)
            ->orderBy('s.nombre', 'ASC')
            ->orderBy('s.proveedor', 'ASC')
            ->orderBy('i.alias_nombre', 'ASC')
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
                    'inmuebles' => [],
                ];
            }

            $propertyId = (int) $row['inmueble_id'];
            $services[$serviceId]['inmuebles'][$propertyId] = [
                'id' => $propertyId,
                'nombre' => (string) $row['alias_nombre'],
            ];
        }

        foreach ($services as &$service) {
            $service['inmuebles'] = array_values($service['inmuebles']);
        }
        unset($service);

        return array_values($services);
    }

    /**
     * @return list<int>
     */
    public function findAvailableYearsForOwner(int $ownerId): array
    {
        $periods = $this->db->table('facturas f')
            ->select('f.periodo_facturacion')
            ->distinct()
            ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
            ->join('inmuebles i', 'i.id = isv.inmueble_id')
            ->where('i.usuario_id', $ownerId)
            ->get()
            ->getResultArray();

        $years = [];
        foreach ($periods as $period) {
            $year = (int) substr((string) $period['periodo_facturacion'], 0, 4);
            if ($year > 0) {
                $years[$year] = $year;
                $years[$year - 1] = $year - 1;
            }
        }

        $currentYear = (int) date('Y');
        $years[$currentYear] = $currentYear;
        $years[$currentYear - 1] = $currentYear - 1;

        rsort($years, SORT_NUMERIC);

        return array_values(array_unique($years));
    }

    /**
     * @return array{
     *     service: array{id: int, nombre: string, proveedor: string, unidad: string},
     *     years: array{current: int, comparison: int},
     *     months: list<array{month: int, current: ?float, comparison: ?float}>,
     *     annual: array{
     *         current: array{total: ?float, average_per_property: ?float, properties_with_data: int, invoice_count: int},
     *         comparison: array{total: ?float, average_per_property: ?float, properties_with_data: int, invoice_count: int}
     *     },
     *     properties: list<array{ id: int, nombre: string, current: ?float, comparison: ?float}>
     * }|null
     */
    public function findAnnualMetricsForOwner(
        int $ownerId,
        int $serviceId,
        int $currentYear,
        int $comparisonYear
    ): ?array {
        $service = null;
        foreach ($this->findServicesForOwner($ownerId) as $ownerService) {
            if ($ownerService['id'] === $serviceId) {
                $service = $ownerService;
                break;
            }
        }

        if ($service === null) {
            return null;
        }

        $years = [
            'current' => $currentYear,
            'comparison' => $comparisonYear,
        ];
        $yearTotals = ['current' => 0.0, 'comparison' => 0.0];
        $yearInvoiceCounts = ['current' => 0, 'comparison' => 0];
        $yearPropertyCounts = ['current' => [], 'comparison' => []];
        $monthlyTotals = [
            'current' => array_fill(1, 12, 0.0),
            'comparison' => array_fill(1, 12, 0.0),
        ];
        $monthlyCounts = [
            'current' => array_fill(1, 12, 0),
            'comparison' => array_fill(1, 12, 0),
        ];
        $propertyTotals = [];

        foreach ($service['inmuebles'] as $property) {
            $propertyTotals[$property['id']] = [
                'id' => $property['id'],
                'nombre' => $property['nombre'],
                'current' => 0.0,
                'comparison' => 0.0,
                'current_count' => 0,
                'comparison_count' => 0,
            ];
        }

        $query = $this->db->table('facturas f')
            ->select([
                'f.periodo_facturacion',
                'f.consumo_periodo',
                'i.id AS inmueble_id',
            ])
            ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
            ->join('inmuebles i', 'i.id = isv.inmueble_id')
            ->where('i.usuario_id', $ownerId)
            ->where('isv.servicio_id', $serviceId)
            ->groupStart()
                ->groupStart()
                    ->where('f.periodo_facturacion >=', sprintf('%04d-01-01', $currentYear))
                    ->where('f.periodo_facturacion <', sprintf('%04d-01-01', $currentYear + 1))
                ->groupEnd()
                ->orGroupStart()
                    ->where('f.periodo_facturacion >=', sprintf('%04d-01-01', $comparisonYear))
                    ->where('f.periodo_facturacion <', sprintf('%04d-01-01', $comparisonYear + 1))
                ->groupEnd()
            ->groupEnd();

        foreach ($query->get()->getResultArray() as $row) {
            if ($row['consumo_periodo'] === null) {
                continue;
            }

            $invoiceYear = (int) substr((string) $row['periodo_facturacion'], 0, 4);
            $periodType = match ($invoiceYear) {
                $currentYear => 'current',
                $comparisonYear => 'comparison',
                default => null,
            };
            if ($periodType === null) {
                continue;
            }

            $month = (int) substr((string) $row['periodo_facturacion'], 5, 2);
            $propertyId = (int) $row['inmueble_id'];
            $consumption = (float) $row['consumo_periodo'];
            if ($month < 1 || $month > 12 || ! isset($propertyTotals[$propertyId])) {
                continue;
            }

            $yearTotals[$periodType] += $consumption;
            $yearInvoiceCounts[$periodType]++;
            $yearPropertyCounts[$periodType][$propertyId] = true;
            $monthlyTotals[$periodType][$month] += $consumption;
            $monthlyCounts[$periodType][$month]++;
            $propertyTotals[$propertyId][$periodType] += $consumption;
            $propertyTotals[$propertyId][$periodType . '_count']++;
        }

        $annual = [];
        foreach ($years as $periodType => $year) {
            $invoiceCount = $yearInvoiceCounts[$periodType];
            $propertyCount = count($yearPropertyCounts[$periodType]);
            $annual[$periodType] = [
                'total' => $invoiceCount > 0 ? round($yearTotals[$periodType], 3) : null,
                'average_per_property' => $propertyCount > 0
                    ? round($yearTotals[$periodType] / $propertyCount, 3)
                    : null,
                'properties_with_data' => $propertyCount,
                'invoice_count' => $invoiceCount,
            ];
        }

        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $months[] = [
                'month' => $month,
                'current' => $monthlyCounts['current'][$month] > 0
                    ? round($monthlyTotals['current'][$month], 3)
                    : null,
                'comparison' => $monthlyCounts['comparison'][$month] > 0
                    ? round($monthlyTotals['comparison'][$month], 3)
                    : null,
            ];
        }

        $properties = [];
        foreach ($propertyTotals as $property) {
            $properties[] = [
                'id' => $property['id'],
                'nombre' => $property['nombre'],
                'current' => $property['current_count'] > 0
                    ? round($property['current'], 3)
                    : null,
                'comparison' => $property['comparison_count'] > 0
                    ? round($property['comparison'], 3)
                    : null,
            ];
        }

        return [
            'service' => [
                'id' => $service['id'],
                'nombre' => $service['nombre'],
                'proveedor' => $service['proveedor'],
                'unidad' => $service['unidad'],
            ],
            'years' => $years,
            'months' => $months,
            'annual' => $annual,
            'properties' => $properties,
        ];
    }
}
