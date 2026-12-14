<?php

namespace App\Controllers;

use App\Models\AdminDashboardModel;
use App\Models\FacturaModel;
use App\Models\OwnerConsumptionReportModel;
use App\Models\OwnerDashboardModel;
use App\Models\RolModel;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;

class Home extends BaseController
{
    private const ADMIN_OVERDUE_PER_PAGE = 10;

    public function home(): string|ResponseInterface
    {
        $user = [
            'id'       => session()->get('user_id'),
            'email'    => session()->get('user_email'),
            'nombre'   => session()->get('user_name'),
            'role'     => session()->get('user_role'),
            'requestStatus' => session()->get('user_request_status'),
        ];

        if ($user['role'] === RolModel::ROLE_PENDING) {
            return view('pending.php', ['user' => $user]);
        }

        if ($user['role'] === RolModel::ROLE_ADMINISTRATOR) {
            $overdueFilters = $this->adminOverdueFilters();
            $overduePageInput = $this->request->getGet('pagina_mora');
            $overduePage = is_string($overduePageInput) && ctype_digit($overduePageInput)
                ? max(1, (int) $overduePageInput)
                : 1;

            try {
                $dashboard = new AdminDashboardModel();
                $chartYears = $dashboard->findAvailableChartYears();
                $chartMetric = AdminDashboardModel::CHART_PROPERTIES;
                $chartYear = $chartYears[0];
                $consumptionYears = $dashboard->findAvailableConsumptionYears();
                $consumptionYear = $consumptionYears[0];
                $viewData = [
                    'user'                 => $user,
                    'isAdministrator'      => true,
                    'propertySummary'      => $dashboard->findPropertyServiceSummary(),
                    'adminMetrics'         => $dashboard->findGlobalMetrics(),
                    'adminChartYears'      => $chartYears,
                    'adminChartYear'       => $chartYear,
                    'adminChartData'       => $dashboard->findMonthlyChartData($chartYear, $chartMetric),
                    'adminOverdueInvoices' => $dashboard->findOverdueInvoiceDetails(
                        $overduePage,
                        self::ADMIN_OVERDUE_PER_PAGE,
                        $overdueFilters['buscar'],
                        $overdueFilters['desde'],
                        $overdueFilters['hasta']
                    ),
                    'adminOverdueFilters' => $overdueFilters,
                    'adminConsumptionYears' => $consumptionYears,
                    'adminConsumptionYear' => $consumptionYear,
                ];
            } catch (DatabaseException $exception) {
                log_message('error', 'No se pudieron cargar los datos del dashboard de administración ({exception}).', [
                    'exception' => get_class($exception),
                ]);

                return $this->response
                    ->setStatusCode(503)
                    ->setBody(view('admin_dashboard_error.php', ['user' => $user]));
            }

            return view('home.php', $viewData);
        }

        if ($user['role'] === RolModel::ROLE_OWNER) {
            $invoices = new FacturaModel();

            return view('home.php', [
                'user'            => $user,
                'isAdministrator' => false,
                'recentInvoices'  => $invoices->findRecentForOwner((int) $user['id']),
                'overdueInvoices' => $invoices->findOverdueForOwner((int) $user['id']),
                'upcomingInvoice' => $invoices->findNearestUpcomingForOwner((int) $user['id']),
                'dashboardMetrics' => (new OwnerDashboardModel())->findMetricsForOwner((int) $user['id']),
            ]);
        }

        return $this->response->setStatusCode(403)->setBody('El rol de esta cuenta no tiene acceso al sistema.');
    }

    public function adminChart(): ResponseInterface
    {
        $yearInput = $this->request->getGet('year');
        $metricInput = $this->request->getGet('metric');
        $year = is_string($yearInput) && ctype_digit($yearInput) ? (int) $yearInput : null;
        $allowedMetrics = [
            AdminDashboardModel::CHART_PROPERTIES,
            AdminDashboardModel::CHART_OWNERS,
            AdminDashboardModel::CHART_ASSOCIATIONS,
            AdminDashboardModel::CHART_SERVICE_TYPES,
        ];

        if ($year === null || ! is_string($metricInput) || ! in_array($metricInput, $allowedMetrics, true)) {
            return $this->response
                ->setStatusCode(400)
                ->setJSON(['error' => 'Los parámetros del gráfico no son válidos.']);
        }

        try {
            $dashboard = new AdminDashboardModel();
            if (! in_array($year, $dashboard->findAvailableChartYears(), true)) {
                return $this->response
                    ->setStatusCode(400)
                    ->setJSON(['error' => 'El año seleccionado no tiene información disponible.']);
            }

            return $this->response->setJSON(
                $dashboard->findMonthlyChartData($year, $metricInput)
            );
        } catch (DatabaseException $exception) {
            log_message('error', 'No se pudo cargar la serie del dashboard de administración ({exception}).', [
                'exception' => get_class($exception),
            ]);

            return $this->response
                ->setStatusCode(503)
                ->setJSON(['error' => 'No se pudo cargar el gráfico. Intentá nuevamente.']);
        }
    }

    public function ownerConsumptionReport(): ResponseInterface
    {
        $ownerId = (int) session()->get('user_id');
        $reportModel = new OwnerConsumptionReportModel();

        try {
            $properties = $reportModel->findPropertiesForOwner($ownerId);
            $defaultPropertyId = $properties[0]['id'] ?? null;
            $propertyId = $this->getPositiveIntegerQueryParameter('property_id', $defaultPropertyId);
            if ($propertyId === false) {
                return $this->response
                    ->setStatusCode(400)
                    ->setJSON(['error' => 'El inmueble seleccionado no es válido.']);
            }
            if (
                $propertyId !== null
                && ! in_array($propertyId, array_column($properties, 'id'), true)
            ) {
                return $this->response
                    ->setStatusCode(404)
                    ->setJSON(['error' => 'El inmueble seleccionado no está disponible en tu cuenta.']);
            }

            $availableYears = $propertyId === null
                ? [(int) date('Y'), (int) date('Y') - 1]
                : $reportModel->findAvailableYearsForProperty($ownerId, $propertyId);
            $defaultCurrentYear = $availableYears[0] ?? (int) date('Y');
            $defaultComparisonYear = $availableYears[1] ?? $defaultCurrentYear - 1;

            $currentYear = $this->getYearQueryParameter('current_year', $defaultCurrentYear);
            $comparisonYear = $this->getYearQueryParameter('comparison_year', $defaultComparisonYear);

            if (
                $currentYear === null
                || $comparisonYear === null
                || $currentYear === $comparisonYear
            ) {
                return $this->response
                    ->setStatusCode(400)
                    ->setJSON(['error' => 'Los filtros del informe de consumo no son válidos.']);
            }

            if (
                ! in_array($currentYear, $availableYears, true)
                || ! in_array($comparisonYear, $availableYears, true)
            ) {
                return $this->response
                    ->setStatusCode(400)
                    ->setJSON(['error' => 'Seleccioná años disponibles para el inmueble elegido.']);
            }

            $report = $propertyId === null
                ? null
                : $reportModel->findAnnualMetricsForProperty(
                    $ownerId,
                    $propertyId,
                    $currentYear,
                    $comparisonYear
                );

            if ($propertyId !== null && $report === null) {
                return $this->response
                    ->setStatusCode(404)
                    ->setJSON(['error' => 'El inmueble seleccionado no está disponible en tu cuenta.']);
            }

            return $this->response->setJSON([
                'properties' => $properties,
                'years' => $availableYears,
                'selected' => [
                    'property_id' => $propertyId,
                    'current_year' => $currentYear,
                    'comparison_year' => $comparisonYear,
                ],
                'report' => $report,
            ]);
        } catch (DatabaseException $exception) {
            log_message('error', 'No se pudo cargar el informe de consumo del propietario ({exception}).', [
                'exception' => get_class($exception),
            ]);

            return $this->response
                ->setStatusCode(503)
                ->setJSON(['error' => 'No se pudo cargar el informe de consumo. Intentá nuevamente.']);
        }
    }

    public function adminServiceConsumption(): ResponseInterface
    {
        $yearInput = $this->request->getGet('year');
        if (
            ! is_string($yearInput)
            || preg_match('/\A\d{4}\z/', $yearInput) !== 1
            || (int) $yearInput < 1
            || (int) $yearInput > 9998
        ) {
            return $this->response
                ->setStatusCode(400)
                ->setJSON(['error' => 'El año seleccionado no es válido.']);
        }

        try {
            $dashboard = new AdminDashboardModel();
            $year = (int) $yearInput;
            if (! in_array($year, $dashboard->findAvailableConsumptionYears(), true)) {
                return $this->response
                    ->setStatusCode(400)
                    ->setJSON(['error' => 'El año seleccionado no tiene consumos disponibles.']);
            }

            return $this->response->setJSON([
                'year' => $year,
                'services' => $dashboard->findServiceConsumptionByYear($year),
            ]);
        } catch (DatabaseException $exception) {
            log_message('error', 'No se pudo cargar el consumo global por servicio ({exception}).', [
                'exception' => get_class($exception),
            ]);

            return $this->response
                ->setStatusCode(503)
                ->setJSON(['error' => 'No se pudo cargar el consumo global. Intentá nuevamente.']);
        }
    }

    public function adminPropertyInvoiceHistory(int $propertyId): ResponseInterface
    {
        $page = $this->getPositiveIntegerQueryParameter('page', 1);
        $statusInput = $this->request->getGet('estado');
        $status = is_string($statusInput) ? trim($statusInput) : '';
        $searchInput = $this->request->getGet('buscar');
        $search = is_scalar($searchInput) ? mb_substr(trim((string) $searchInput), 0, 100) : '';
        $from = $this->readOptionalDate('desde');
        $to = $this->readOptionalDate('hasta');

        if (
            $page === false
            || $from === false
            || $to === false
            || ($from !== '' && $to !== '' && $from > $to)
            || ! in_array($status, ['', 'Pendiente', 'Vencida', 'Pagada'], true)
        ) {
            return $this->response
                ->setStatusCode(400)
                ->setJSON(['error' => 'Los filtros del historial de facturas no son válidos.']);
        }

        try {
            $history = (new AdminDashboardModel())->findPropertyInvoiceHistory(
                $propertyId,
                $page,
                self::ADMIN_OVERDUE_PER_PAGE,
                [
                    'buscar' => $search,
                    'estado' => $status,
                    'desde' => $from,
                    'hasta' => $to,
                ]
            );
            if ($history === null) {
                return $this->response
                    ->setStatusCode(404)
                    ->setJSON(['error' => 'No se encontró el historial del inmueble solicitado.']);
            }

            return $this->response->setJSON($history);
        } catch (DatabaseException $exception) {
            log_message('error', 'No se pudo cargar el historial de facturas del inmueble ({exception}).', [
                'exception' => get_class($exception),
            ]);

            return $this->response
                ->setStatusCode(503)
                ->setJSON(['error' => 'No se pudo cargar el historial de facturas. Intentá nuevamente.']);
        }
    }

    private function getPositiveIntegerQueryParameter(string $name, ?int $default): int|false|null
    {
        $input = $this->request->getGet($name);
        if ($input === null) {
            return $default;
        }

        if (! is_string($input) || ! ctype_digit($input) || (int) $input < 1) {
            return false;
        }

        return (int) $input;
    }

    /**
     * @return array{buscar: string, desde: string, hasta: string, errores: list<string>}
     */
    private function adminOverdueFilters(): array
    {
        $searchInput = $this->request->getGet('buscar_mora');
        $search = is_scalar($searchInput) ? mb_substr(trim((string) $searchInput), 0, 100) : '';
        $from = $this->readOptionalDate('desde_mora');
        $to = $this->readOptionalDate('hasta_mora');
        $errors = [];

        if ($from === false || $to === false) {
            $errors[] = 'Ingresá fechas de vencimiento válidas.';
            $from = '';
            $to = '';
        } elseif ($from !== '' && $to !== '' && $from > $to) {
            $errors[] = 'La fecha desde no puede ser posterior a la fecha hasta.';
            $from = '';
            $to = '';
        }

        return [
            'buscar' => $search,
            'desde' => $from,
            'hasta' => $to,
            'errores' => $errors,
        ];
    }

    private function readOptionalDate(string $name): string|false
    {
        $input = $this->request->getGet($name);
        if ($input === null || $input === '') {
            return '';
        }
        if (! is_string($input)) {
            return false;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d') !== $input
        ) {
            return false;
        }

        return $input;
    }

    private function getYearQueryParameter(string $name, int $default): ?int
    {
        $input = $this->request->getGet($name);
        if ($input === null) {
            return $default;
        }

        if (
            ! is_string($input)
            || preg_match('/\A\d{4}\z/', $input) !== 1
            || (int) $input < 1
            || (int) $input > 9998
        ) {
            return null;
        }

        return (int) $input;
    }
}
