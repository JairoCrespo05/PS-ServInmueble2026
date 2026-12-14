<?php

namespace App\Controllers;

use App\Models\FacturaModel;
use App\Models\InmuebleServicioModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;

class Facturas extends BaseController
{
    private const ESTADO_PENDIENTE = 'Pendiente';
    private const ESTADO_PAGADA = 'Pagada';
    private const ESTADO_VENCIDA = 'Vencida';
    private const MAX_RECEIPT_BYTES = 5 * 1024 * 1024;
    private const RECEIPT_DIRECTORY = WRITEPATH . 'uploads/comprobantes';
    private const RECEIPT_MIME_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
    ];
    private const MEDIOS_PAGO = [
        'Transferencia',
        'Débito Automático',
        'Efectivo',
        'Billetera Virtual',
    ];
    private const PER_PAGE = 10;

    private function currentUserId(): int
    {
        $userId = session()->get('user_id');

        return is_numeric($userId) ? (int) $userId : 0;
    }

    private function ownedInvoicesQuery(bool $selectDetails = true): BaseBuilder
    {
        $query = db_connect()
            ->table('facturas f')
            ->join('inmueble_servicios isv', 'isv.id = f.inmueble_servicio_id')
            ->join('inmuebles i', 'i.id = isv.inmueble_id')
            ->join('direcciones d', 'd.id = i.direccion_id')
            ->join('servicios s', 's.id = isv.servicio_id')
            ->where('i.usuario_id', $this->currentUserId());

        if ($selectDetails) {
            $query->select([
                'f.id AS factura_id',
                'f.inmueble_servicio_id',
                'f.periodo_facturacion',
                'f.fecha_emision',
                'f.fecha_primer_vencimiento',
                'f.fecha_segundo_vencimiento',
                'f.monto_total',
                'f.consumo_periodo',
                'f.lectura_anterior',
                'f.lectura_actual',
                'f.estado_factura',
                'f.fecha_pago_realizado',
                'f.monto_abonado',
                'f.medio_pago',
                'f.comprobante_factura',
                'f.comprobante_pago',
                'i.id AS inmueble_id',
                'i.alias_nombre',
                'i.tipo AS tipo_inmueble',
                'd.calle',
                'd.numero',
                'd.piso_dpto',
                'd.ciudad',
                's.nombre AS servicio_nombre',
                's.proveedor',
                's.unidad_medida_std',
            ]);
            $query->select(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' AS fecha_vencimiento_efectivo', false);
        }

        return $query;
    }

    private function invoiceSearchTerm(): string
    {
        $searchInput = $this->request->getGet('buscar');
        $search = is_scalar($searchInput) ? trim((string) $searchInput) : '';

        return mb_substr($search, 0, 100);
    }

    private function applyInvoiceSearch(BaseBuilder $query, string $search): BaseBuilder
    {
        if ($search !== '') {
            $query->groupStart()
                ->like('i.alias_nombre', $search)
                ->orLike('s.nombre', $search)
                ->orLike('s.proveedor', $search)
                ->groupEnd();
        }

        return $query;
    }

    /**
     * @return array{desde: string, hasta: string, errores: list<string>}
     */
    private function invoiceDateFilters(): array
    {
        $errors = [];
        $from = $this->readDateFilter('desde', $errors);
        $to = $this->readDateFilter('hasta', $errors);

        if ($from !== '' && $to !== '' && $from > $to) {
            $errors[] = 'La fecha desde no puede ser posterior a la fecha hasta.';
            $from = '';
            $to = '';
        }

        return ['desde' => $from, 'hasta' => $to, 'errores' => $errors];
    }

    /**
     * @param list<string> $errors
     */
    private function readDateFilter(string $field, array &$errors): string
    {
        $value = $this->request->getGet($field);
        if ($value === null) {
            return '';
        }

        if (! is_scalar($value)) {
            $errors[] = 'Ingresá una fecha válida para el filtro de vencimiento.';

            return '';
        }

        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            $errors[] = 'Ingresá una fecha válida para el filtro de vencimiento.';

            return '';
        }

        return $value;
    }

    private function applyInvoiceDateRange(BaseBuilder $query, string $from, string $to): BaseBuilder
    {
        if ($from !== '') {
            $query->where(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' >=', $from);
        }
        if ($to !== '') {
            $query->where(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' <=', $to);
        }

        return $query;
    }

    private function applyInvoiceStatus(BaseBuilder $query, string $status): BaseBuilder
    {
        if ($status === self::ESTADO_PAGADA) {
            return $query->where('f.estado_factura', self::ESTADO_PAGADA);
        }

        if ($status === self::ESTADO_VENCIDA) {
            return $query
                ->where('f.estado_factura', self::ESTADO_PENDIENTE)
                ->where(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' <', date('Y-m-d'));
        }

        if ($status === self::ESTADO_PENDIENTE) {
            return $query
                ->where('f.estado_factura', self::ESTADO_PENDIENTE)
                ->where(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' >=', date('Y-m-d'));
        }

        return $query;
    }

    private function applyInvoiceFilters(
        BaseBuilder $query,
        string $search,
        string $from,
        string $to
    ): BaseBuilder {
        $this->applyInvoiceSearch($query, $search);

        return $this->applyInvoiceDateRange($query, $from, $to);
    }

    /**
     * @param list<array<string, mixed>> $invoices
     * @return list<array<string, mixed>>
     */
    private function addInvoiceDisplayState(array $invoices): array
    {
        $today = new DateTimeImmutable('today');
        foreach ($invoices as &$invoice) {
            $dueDate = (string) $invoice['fecha_vencimiento_efectivo'];
            $isOverdue = $invoice['estado_factura'] === self::ESTADO_PENDIENTE && $dueDate < $today->format('Y-m-d');
            $invoice['estado_visual'] = $isOverdue ? self::ESTADO_VENCIDA : $invoice['estado_factura'];
            $invoice['dias_mora'] = $isOverdue
                ? (int) (new DateTimeImmutable($dueDate))->diff($today)->format('%a')
                : 0;
            $invoice['dias_restantes'] = $invoice['estado_factura'] === self::ESTADO_PENDIENTE && $dueDate >= $today->format('Y-m-d')
                ? (int) $today->diff(new DateTimeImmutable($dueDate))->format('%a')
                : 0;
        }
        unset($invoice);

        return $invoices;
    }

    /**
     * @return array{
     *     cantidadPendiente: int,
     *     cantidadPagada: int,
     *     cantidadVencida: int,
     *     porcentajeMora: ?float,
     *     cantidadProxima: int,
     *     vencidas: list<array<string, mixed>>,
     *     proximas: list<array<string, mixed>>
     * }
     */
    private function invoiceDashboardData(string $search, string $from, string $to): array
    {
        $baseQuery = $this->applyInvoiceFilters(
            $this->ownedInvoicesQuery(false),
            $search,
            $from,
            $to
        );
        $total = (clone $baseQuery)->countAllResults();
        $pendingCount = (clone $this->applyInvoiceStatus(clone $baseQuery, self::ESTADO_PENDIENTE))
            ->countAllResults();
        $paidCount = (clone $this->applyInvoiceStatus(clone $baseQuery, self::ESTADO_PAGADA))
            ->countAllResults();
        $overdueCount = (clone $this->applyInvoiceStatus(clone $baseQuery, self::ESTADO_VENCIDA))
            ->countAllResults();

        $overdueQuery = $this->applyInvoiceFilters(
            $this->applyInvoiceStatus($this->ownedInvoicesQuery(), self::ESTADO_VENCIDA),
            $search,
            $from,
            $to
        );
        $overdueInvoices = $overdueQuery
            ->orderBy(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA, 'ASC', false)
            ->orderBy('f.id', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        $today = date('Y-m-d');
        $lastEligibleDate = (new DateTimeImmutable('today'))->modify('+7 days')->format('Y-m-d');
        $upcomingQuery = $this->applyInvoiceFilters(
            $this->ownedInvoicesQuery(),
            $search,
            $from,
            $to
        );
        $upcomingInvoices = $upcomingQuery
            ->where('f.estado_factura', self::ESTADO_PENDIENTE)
            ->where(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' >=', $today)
            ->where(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA . ' <=', $lastEligibleDate);
        $upcomingCount = (clone $upcomingQuery)->countAllResults();
        $upcomingInvoices = $upcomingQuery
            ->orderBy(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA, 'ASC', false)
            ->orderBy('f.id', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        return [
            'cantidadPendiente' => $pendingCount,
            'cantidadPagada' => $paidCount,
            'cantidadVencida' => $overdueCount,
            'porcentajeMora' => $total > 0 ? round($overdueCount * 100 / $total, 1) : null,
            'cantidadProxima' => $upcomingCount,
            'vencidas' => $this->addInvoiceDisplayState($overdueInvoices),
            'proximas' => $this->addInvoiceDisplayState($upcomingInvoices),
        ];
    }

    private function serviceAssociationsForCurrentUser(): array
    {
        return (new InmuebleServicioModel())->facturablesParaPropietario($this->currentUserId())
            ->join('direcciones d', 'd.id = i.direccion_id')
            ->join('servicios s', 's.id = isv.servicio_id')
            ->select([
                'isv.id',
                'i.alias_nombre',
                'd.calle',
                'd.numero',
                'd.ciudad',
                's.nombre AS servicio_nombre',
                's.proveedor',
                's.unidad_medida_std',
            ])
            ->orderBy('i.alias_nombre', 'ASC')
            ->orderBy('s.nombre', 'ASC')
            ->get()
            ->getResultArray();
    }

    private function submittedInvoiceData(): array
    {
        $data = [];

        foreach ([
            'inmueble_servicio_id',
            'periodo_facturacion',
            'fecha_emision',
            'fecha_primer_vencimiento',
            'fecha_segundo_vencimiento',
            'monto_total',
            'consumo_periodo',
            'lectura_anterior',
            'lectura_actual',
        ] as $field) {
            $value = $this->request->getPost($field);
            $data[$field] = is_scalar($value) ? trim((string) $value) : '';
        }

        return $data;
    }

    private function invoiceValidationRules(): array
    {
        return [
            'inmueble_servicio_id'       => 'required|is_natural_no_zero',
            'periodo_facturacion'        => 'required',
            'fecha_emision'              => 'required|valid_date[Y-m-d]',
            'fecha_primer_vencimiento'   => 'required|valid_date[Y-m-d]',
            'fecha_segundo_vencimiento'  => 'permit_empty|valid_date[Y-m-d]',
            'monto_total'                => 'required|decimal|greater_than[0]|less_than_equal_to[9999999999.99]',
            'consumo_periodo'            => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[999999999.999]',
            'lectura_anterior'           => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[999999999.999]',
            'lectura_actual'             => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[999999999.999]',
        ];
    }

    private function validateInvoiceRelations(array $data, array $errors): array
    {
        if (
            $data['periodo_facturacion'] !== ''
            && preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $data['periodo_facturacion']) !== 1
        ) {
            $errors['periodo_facturacion'] = 'Ingresá un período válido en formato mes y año.';
        }

        if (
            $data['fecha_segundo_vencimiento'] !== ''
            && ! isset($errors['fecha_segundo_vencimiento'])
            && ! isset($errors['fecha_primer_vencimiento'])
            && $data['fecha_segundo_vencimiento'] < $data['fecha_primer_vencimiento']
        ) {
            $errors['fecha_segundo_vencimiento'] = 'El segundo vencimiento no puede ser anterior al primero.';
        }

        $hasPreviousReading = $data['lectura_anterior'] !== '';
        $hasCurrentReading = $data['lectura_actual'] !== '';

        if ($hasPreviousReading !== $hasCurrentReading) {
            $errors['lectura_actual'] = 'Completá ambas lecturas o dejá las dos vacías.';
        } elseif (
            $hasPreviousReading
            && ! isset($errors['lectura_anterior'])
            && ! isset($errors['lectura_actual'])
            && (float) $data['lectura_actual'] < (float) $data['lectura_anterior']
        ) {
            $errors['lectura_actual'] = 'La lectura actual no puede ser menor que la anterior.';
        }

        return $errors;
    }

    private function invoiceAlreadyExists(int $associationId, string $period): bool
    {
        $periodStart = $period . '-01';
        $periodEnd = (new DateTimeImmutable($periodStart))
            ->modify('first day of next month')
            ->format('Y-m-d');

        return db_connect()
            ->table('facturas')
            ->where('inmueble_servicio_id', $associationId)
            ->where('periodo_facturacion >=', $periodStart)
            ->where('periodo_facturacion <', $periodEnd)
            ->countAllResults() > 0;
    }

    private function redirectWithInvoiceErrors(array $data, array $errors): RedirectResponse
    {
        return redirect()->to(site_url('facturas/nueva'))
            ->withInput()
            ->with('invoiceErrors', $errors)
            ->with('invoiceFormData', $data);
    }

    public function index(): string
    {
        $search = $this->invoiceSearchTerm();
        $dateFilters = $this->invoiceDateFilters();

        $statusInput = $this->request->getGet('estado');
        $status = is_scalar($statusInput) ? trim((string) $statusInput) : '';
        if (! in_array($status, [self::ESTADO_PENDIENTE, self::ESTADO_PAGADA, self::ESTADO_VENCIDA], true)) {
            $status = '';
        }

        $query = $this->ownedInvoicesQuery();
        $totalFacturas = (clone $query)->countAllResults();
        $this->applyInvoiceFilters($query, $search, $dateFilters['desde'], $dateFilters['hasta']);
        $this->applyInvoiceStatus($query, $status);

        $total = (clone $query)->countAllResults();
        $pageInput = $this->request->getGet('page');
        $page = max(1, is_scalar($pageInput) ? (int) $pageInput : 1);
        $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pageCount);

        if ($status === self::ESTADO_VENCIDA) {
            $query->orderBy(FacturaModel::FECHA_VENCIMIENTO_EFECTIVA, 'ASC', false);
        } else {
            $query->orderBy('f.periodo_facturacion', 'DESC');
        }
        $invoices = $query
            ->orderBy('f.id', 'DESC')
            ->limit(self::PER_PAGE, ($page - 1) * self::PER_PAGE)
            ->get()
            ->getResultArray();
        $invoices = $this->addInvoiceDisplayState($invoices);
        $pagerLinks = $total > self::PER_PAGE
            ? service('pager')->makeLinks($page, self::PER_PAGE, $total, 'default_full', 0, 'default')
            : '';

        return view('facturas/index', [
            'facturas' => $invoices,
            'dashboard' => $this->invoiceDashboardData($search, $dateFilters['desde'], $dateFilters['hasta']),
            'pagerLinks' => $pagerLinks,
            'totalFacturas' => $totalFacturas,
            'totalResultados' => $total,
            'buscar' => $search,
            'estado' => $status,
            'desde' => $dateFilters['desde'],
            'hasta' => $dateFilters['hasta'],
            'filterErrors' => $dateFilters['errores'],
            'success' => session()->getFlashdata('invoiceSuccess'),
            'error' => session()->getFlashdata('invoiceError'),
        ]);
    }

    public function new(): string
    {
        return view('facturas/new', [
            'asociaciones' => $this->serviceAssociationsForCurrentUser(),
            'formData' => session()->getFlashdata('invoiceFormData') ?? [],
            'errors' => session()->getFlashdata('invoiceErrors') ?? [],
            'error' => session()->getFlashdata('invoiceError'),
        ]);
    }

    public function create(): RedirectResponse
    {
        $data = $this->submittedInvoiceData();
        $valid = $this->validateData($data, $this->invoiceValidationRules(), [
            'inmueble_servicio_id' => [
                'required' => 'Seleccioná un servicio asociado.',
                'is_natural_no_zero' => 'Seleccioná un servicio válido.',
            ],
            'periodo_facturacion' => [
                'required' => 'Ingresá el período de facturación.',
            ],
            'fecha_emision' => [
                'required' => 'Ingresá la fecha de emisión.',
                'valid_date' => 'Ingresá una fecha de emisión válida.',
            ],
            'fecha_primer_vencimiento' => [
                'required' => 'Ingresá la fecha del primer vencimiento.',
                'valid_date' => 'Ingresá una fecha de primer vencimiento válida.',
            ],
            'fecha_segundo_vencimiento' => [
                'valid_date' => 'Ingresá una fecha de segundo vencimiento válida.',
            ],
            'monto_total' => [
                'required' => 'Ingresá el monto de la factura.',
                'decimal' => 'Ingresá un monto numérico válido.',
                'greater_than' => 'El monto debe ser mayor que cero.',
                'less_than_equal_to' => 'El monto supera el máximo permitido.',
            ],
            'consumo_periodo' => [
                'required' => 'Ingresá el consumo del período.',
                'decimal' => 'Ingresá un consumo numérico válido.',
                'greater_than_equal_to' => 'El consumo no puede ser negativo.',
                'less_than_equal_to' => 'El consumo supera el máximo permitido.',
            ],
            'lectura_anterior' => [
                'decimal' => 'Ingresá una lectura anterior numérica válida.',
                'greater_than_equal_to' => 'La lectura anterior no puede ser negativa.',
                'less_than_equal_to' => 'La lectura anterior supera el máximo permitido.',
            ],
            'lectura_actual' => [
                'decimal' => 'Ingresá una lectura actual numérica válida.',
                'greater_than_equal_to' => 'La lectura actual no puede ser negativa.',
                'less_than_equal_to' => 'La lectura actual supera el máximo permitido.',
            ],
        ]);

        $errors = $valid ? [] : $this->validator->getErrors();
        $errors = $this->validateInvoiceRelations($data, $errors);

        if ($errors !== []) {
            return $this->redirectWithInvoiceErrors($data, $errors);
        }

        $associationId = (int) $data['inmueble_servicio_id'];
        $association = (new InmuebleServicioModel())->facturablesParaPropietario($this->currentUserId())
            ->where('isv.id', $associationId)
            ->countAllResults();

        if ($association === 0) {
            return $this->redirectWithInvoiceErrors($data, [
                'inmueble_servicio_id' => 'El vínculo seleccionado no está activo, fue dado de baja o no corresponde a un inmueble habilitado tuyo.',
            ]);
        }

        if ($this->invoiceAlreadyExists($associationId, $data['periodo_facturacion'])) {
            return $this->redirectWithInvoiceErrors($data, [
                'periodo_facturacion' => 'Ya existe una factura para ese servicio y período.',
            ]);
        }

        $invoiceData = [
            'inmueble_servicio_id' => $associationId,
            'periodo_facturacion' => $data['periodo_facturacion'] . '-01',
            'fecha_emision' => $data['fecha_emision'],
            'fecha_primer_vencimiento' => $data['fecha_primer_vencimiento'],
            'fecha_segundo_vencimiento' => $data['fecha_segundo_vencimiento'] ?: null,
            'monto_total' => $data['monto_total'],
            'consumo_periodo' => $data['consumo_periodo'],
            'lectura_anterior' => $data['lectura_anterior'] !== '' ? $data['lectura_anterior'] : null,
            'lectura_actual' => $data['lectura_actual'] !== '' ? $data['lectura_actual'] : null,
            'estado_factura' => self::ESTADO_PENDIENTE,
        ];

        try {
            $inserted = (new FacturaModel())->insert($invoiceData);
        } catch (DatabaseException $exception) {
            if ($this->invoiceAlreadyExists($associationId, $data['periodo_facturacion'])) {
                return $this->redirectWithInvoiceErrors($data, [
                    'periodo_facturacion' => 'Ya existe una factura para ese servicio y período.',
                ]);
            }

            log_message('error', 'No se pudo guardar la factura: {message}', [
                'message' => $exception->getMessage(),
            ]);

            return redirect()->to(site_url('facturas/nueva'))
                ->with('invoiceFormData', $data)
                ->with('invoiceError', 'No se pudo guardar la factura. Revisá los datos e intentá nuevamente.');
        }

        if (! $inserted) {
            log_message('error', 'No se pudo guardar la factura por un error de validación del modelo o de persistencia.');

            return redirect()->to(site_url('facturas/nueva'))
                ->with('invoiceFormData', $data)
                ->with('invoiceError', 'No se pudo guardar la factura. Revisá los datos e intentá nuevamente.');
        }

        return redirect()->to(site_url('facturas'))
            ->with('invoiceSuccess', 'La factura se registró correctamente como pendiente.');
    }

    public function show(int $invoiceId): string
    {
        $invoice = $this->ownedInvoicesQuery()
            ->where('f.id', $invoiceId)
            ->get()
            ->getRowArray();

        if ($invoice === null) {
            throw PageNotFoundException::forPageNotFound('No se encontró la factura solicitada.');
        }
        $invoice = $this->addInvoiceDisplayState([$invoice])[0];

        return view('facturas/show', [
            'factura' => $invoice,
            'errors' => session()->getFlashdata('paymentErrors') ?? [],
            'formData' => session()->getFlashdata('paymentFormData') ?? [],
            'success' => session()->getFlashdata('paymentSuccess'),
            'error' => session()->getFlashdata('paymentError'),
            'receiptSuccess' => session()->getFlashdata('receiptSuccess'),
            'receiptError' => session()->getFlashdata('receiptError'),
            'mediosPago' => self::MEDIOS_PAGO,
        ]);
    }

    public function attachReceipt(int $invoiceId, string $type): RedirectResponse
    {
        if (! in_array($type, ['factura', 'pago'], true)) {
            throw PageNotFoundException::forPageNotFound('No se encontró el comprobante solicitado.');
        }

        $column = $type === 'factura' ? 'comprobante_factura' : 'comprobante_pago';
        $invoice = $this->ownedInvoicesQuery()
            ->where('f.id', $invoiceId)
            ->get()
            ->getRowArray();

        if ($invoice === null) {
            throw PageNotFoundException::forPageNotFound('No se encontró la factura solicitada.');
        }

        if ($type === 'pago' && $invoice['estado_factura'] !== self::ESTADO_PAGADA) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'Primero registrá el pago para adjuntar su comprobante.');
        }

        $file = $this->request->getFile('comprobante');
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'Seleccioná un archivo PDF o JPG.');
        }

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'El archivo no puede superar los 5 MB.');
        }

        if (! $file->isValid()) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'No se pudo recibir el archivo. Intentá nuevamente.');
        }

        if ($file->getSize() > self::MAX_RECEIPT_BYTES) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'El archivo no puede superar los 5 MB.');
        }

        $mimeType = $file->getMimeType();
        $clientExtension = strtolower($file->getClientExtension());
        $extension = match (true) {
            $mimeType === self::RECEIPT_MIME_TYPES['pdf'] && $clientExtension === 'pdf' => 'pdf',
            $mimeType === self::RECEIPT_MIME_TYPES['jpg'] && in_array($clientExtension, ['jpg', 'jpeg'], true) => 'jpg',
            default => null,
        };

        if ($extension === null) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'El archivo debe ser un PDF o una imagen JPG válida.');
        }

        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        try {
            $file->move(self::RECEIPT_DIRECTORY, $storedName);
        } catch (HTTPException $exception) {
            log_message('error', 'No se pudo almacenar un comprobante para la factura {id}: {message}', [
                'id' => $invoiceId,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'No se pudo guardar el archivo. Intentá nuevamente.');
        }

        $oldName = $invoice[$column] ?? null;
        try {
            $ownedAssociations = db_connect()
                ->table('inmueble_servicios isv')
                ->select('isv.id')
                ->join('inmuebles i', 'i.id = isv.inmueble_id')
                ->where('i.usuario_id', $this->currentUserId());

            $update = db_connect()
                ->table('facturas')
                ->where('id', $invoiceId)
                ->whereIn('inmueble_servicio_id', $ownedAssociations);

            if ($type === 'pago') {
                $update->where('estado_factura', self::ESTADO_PAGADA);
            }

            $saved = $update->update([
                $column => $storedName,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (DatabaseException $exception) {
            $this->removeStoredReceipt($storedName);
            log_message('error', 'No se pudo asociar el comprobante a la factura {id}: {message}', [
                'id' => $invoiceId,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'No se pudo asociar el comprobante. Intentá nuevamente.');
        }

        if (! $saved || db_connect()->affectedRows() !== 1) {
            $this->removeStoredReceipt($storedName);

            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('receiptError', 'La factura cambió y no se pudo asociar el comprobante. Actualizá la página.');
        }

        if (is_string($oldName)) {
            $this->removeStoredReceipt($oldName);
        }

        return redirect()->to(site_url('facturas/' . $invoiceId))
            ->with('receiptSuccess', 'El comprobante se adjuntó correctamente.');
    }

    public function receiptViewer(int $invoiceId, string $type): string
    {
        $receipt = $this->findOwnedReceipt($invoiceId, $type);

        return view('facturas/receipt', [
            'factura' => $receipt['invoice'],
            'tipoComprobante' => $type,
            'extension' => $receipt['extension'],
            'mimeType' => $receipt['mimeType'],
            'archivoUrl' => site_url('facturas/' . $invoiceId . '/comprobante/' . $type . '/archivo'),
            'descargaUrl' => site_url('facturas/' . $invoiceId . '/comprobante/' . $type . '/descargar'),
        ]);
    }

    public function viewReceipt(int $invoiceId, string $type): ResponseInterface
    {
        return $this->receiptFileResponse($this->findOwnedReceipt($invoiceId, $type), false);
    }

    public function downloadReceipt(int $invoiceId, string $type): ResponseInterface
    {
        return $this->receiptFileResponse($this->findOwnedReceipt($invoiceId, $type), true);
    }

    /**
     * @return array{
     *     invoice: array<string, mixed>,
     *     path: string,
     *     extension: string,
     *     mimeType: string,
     *     type: string
     * }
     */
    private function findOwnedReceipt(int $invoiceId, string $type): array
    {
        if (! in_array($type, ['factura', 'pago'], true)) {
            throw PageNotFoundException::forPageNotFound('No se encontró el comprobante solicitado.');
        }

        $column = $type === 'factura' ? 'comprobante_factura' : 'comprobante_pago';
        $invoice = $this->ownedInvoicesQuery()
            ->where('f.id', $invoiceId)
            ->get()
            ->getRowArray();

        if (
            $invoice === null
            || ($type === 'pago' && $invoice['estado_factura'] !== self::ESTADO_PAGADA)
        ) {
            throw PageNotFoundException::forPageNotFound('No se encontró el comprobante solicitado.');
        }

        $storedName = $invoice[$column] ?? null;
        $path = is_string($storedName) ? $this->storedReceiptPath($storedName) : null;
        if ($path === null || ! is_file($path)) {
            throw PageNotFoundException::forPageNotFound('No se encontró el comprobante solicitado.');
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return [
            'invoice' => $invoice,
            'path' => $path,
            'extension' => $extension,
            'mimeType' => self::RECEIPT_MIME_TYPES[$extension],
            'type' => $type,
        ];
    }

    /**
     * @param array{path: string, extension: string, mimeType: string, type: string, invoice: array<string, mixed>} $receipt
     */
    private function receiptFileResponse(array $receipt, bool $download): ResponseInterface
    {
        $contents = file_get_contents($receipt['path']);
        if ($contents === false) {
            log_message('error', 'No se pudo leer el comprobante de la factura {id}.', [
                'id' => $receipt['invoice']['factura_id'],
            ]);
            throw PageNotFoundException::forPageNotFound('No se pudo consultar el comprobante solicitado.');
        }

        $disposition = $download ? 'attachment' : 'inline';
        $filename = 'comprobante-' . $receipt['type'] . '.' . $receipt['extension'];

        return $this->response
            ->setHeader('Content-Type', $receipt['mimeType'])
            ->setHeader('Content-Disposition', $disposition . '; filename="' . $filename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store, max-age=0')
            ->setBody($contents);
    }

    private function storedReceiptPath(string $storedName): ?string
    {
        if (preg_match('/\A[a-f0-9]{32}\.(?:pdf|jpg)\z/', $storedName) !== 1) {
            return null;
        }

        return self::RECEIPT_DIRECTORY . DIRECTORY_SEPARATOR . $storedName;
    }

    private function removeStoredReceipt(string $storedName): void
    {
        $path = $this->storedReceiptPath($storedName);
        if ($path !== null && is_file($path) && ! unlink($path)) {
            log_message('error', 'No se pudo eliminar un comprobante reemplazado: {file}', ['file' => $storedName]);
        }
    }

    public function report(): string
    {
        $search = $this->invoiceSearchTerm();
        $dateFilters = $this->invoiceDateFilters();
        $statusInput = $this->request->getGet('estado');
        $status = is_scalar($statusInput) ? trim((string) $statusInput) : '';
        if (! in_array($status, [self::ESTADO_PENDIENTE, self::ESTADO_PAGADA, self::ESTADO_VENCIDA], true)) {
            $status = '';
        }

        $baseQuery = $this->applyInvoiceDateRange(
            $this->ownedInvoicesQuery(),
            $dateFilters['desde'],
            $dateFilters['hasta']
        );
        $pendingQuery = clone $baseQuery;
        $overdueQuery = clone $baseQuery;
        $paidQuery = clone $baseQuery;

        if ($status === '' || $status === self::ESTADO_PENDIENTE) {
            $pendingQuery = $this->applyInvoiceStatus($pendingQuery, self::ESTADO_PENDIENTE);
        } else {
            $pendingQuery->where('f.id', 0);
        }
        if ($status === '' || $status === self::ESTADO_VENCIDA) {
            $overdueQuery = $this->applyInvoiceStatus($overdueQuery, self::ESTADO_VENCIDA);
        } else {
            $overdueQuery->where('f.id', 0);
        }
        if ($status === '' || $status === self::ESTADO_PAGADA) {
            $paidQuery = $this->applyInvoiceStatus($paidQuery, self::ESTADO_PAGADA);
        } else {
            $paidQuery->where('f.id', 0);
        }
        $pendingCount = (clone $pendingQuery)->countAllResults();
        $overdueCount = (clone $overdueQuery)->countAllResults();
        $paidCount = (clone $paidQuery)->countAllResults();
        $pendingSearchQuery = $this->applyInvoiceSearch(clone $pendingQuery, $search);
        $overdueSearchQuery = $this->applyInvoiceSearch(clone $overdueQuery, $search);
        $paidSearchQuery = $this->applyInvoiceSearch(clone $paidQuery, $search);
        $pendingMatches = (clone $pendingSearchQuery)->countAllResults();
        $overdueMatches = (clone $overdueSearchQuery)->countAllResults();
        $paidMatches = (clone $paidSearchQuery)->countAllResults();

        $pendingPage = $this->invoiceReportPage(
            $pendingSearchQuery,
            'pendientes_page',
            FacturaModel::FECHA_VENCIMIENTO_EFECTIVA,
            'ASC'
        );
        $overduePage = $this->invoiceReportPage(
            $overdueSearchQuery,
            'vencidas_page',
            FacturaModel::FECHA_VENCIMIENTO_EFECTIVA,
            'ASC'
        );
        $paidPage = $this->invoiceReportPage(
            $paidSearchQuery,
            'pagadas_page',
            'f.fecha_pago_realizado',
            'DESC'
        );
        $pending = $this->addInvoiceDisplayState($pendingPage['items']);
        $overdue = $this->addInvoiceDisplayState($overduePage['items']);
        $paid = $this->addInvoiceDisplayState($paidPage['items']);
        $sumByStatus = function (string $targetStatus, string $amountField) use ($dateFilters, $status): float {
            $query = $this->applyInvoiceDateRange(
                $this->ownedInvoicesQuery(false),
                $dateFilters['desde'],
                $dateFilters['hasta']
            );
            if ($status !== '' && $status !== $targetStatus) {
                $query->where('f.id', 0);
            } else {
                $this->applyInvoiceStatus($query, $targetStatus);
            }

            $total = $query->selectSum($amountField, 'total')->get()->getRowArray()['total'] ?? '0.00';

            return (float) $total;
        };
        $pendingTotal = $sumByStatus(self::ESTADO_PENDIENTE, 'f.monto_total');
        $overdueTotal = $sumByStatus(self::ESTADO_VENCIDA, 'f.monto_total');
        $paidTotal = $sumByStatus(self::ESTADO_PAGADA, 'f.monto_abonado');

        return view('facturas/report', [
            'pendientes' => $pending,
            'vencidas' => $overdue,
            'pagadas' => $paid,
            'cantidadPendiente' => $pendingCount,
            'cantidadVencida' => $overdueCount,
            'cantidadPagada' => $paidCount,
            'coincidenciasPendientes' => $pendingMatches,
            'coincidenciasVencidas' => $overdueMatches,
            'coincidenciasPagadas' => $paidMatches,
            'totalCoincidencias' => $pendingMatches + $overdueMatches + $paidMatches,
            'totalFacturas' => $pendingCount + $overdueCount + $paidCount,
            'buscar' => $search,
            'estado' => $status,
            'desde' => $dateFilters['desde'],
            'hasta' => $dateFilters['hasta'],
            'filterErrors' => $dateFilters['errores'],
            'totalPendiente' => $pendingTotal,
            'totalVencido' => $overdueTotal,
            'totalPagado' => $paidTotal,
            'dashboard' => $this->invoiceDashboardData($search, $dateFilters['desde'], $dateFilters['hasta']),
            'pagePendientes' => $pendingPage,
            'pageVencidas' => $overduePage,
            'pagePagadas' => $paidPage,
        ]);
    }

    /**
     * @return array{items: list<array<string, mixed>>, page: int, page_count: int, total: int}
     */
    private function invoiceReportPage(
        BaseBuilder $query,
        string $pageParameter,
        string $orderField,
        string $direction
    ): array {
        $total = (clone $query)->countAllResults();
        $pageInput = $this->request->getGet($pageParameter);
        $page = max(1, is_scalar($pageInput) ? (int) $pageInput : 1);
        $pageCount = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pageCount);

        $items = (clone $query)
            ->orderBy($orderField, $direction, false)
            ->orderBy('f.id', 'DESC')
            ->limit(self::PER_PAGE, ($page - 1) * self::PER_PAGE)
            ->get()
            ->getResultArray();

        return [
            'items' => $items,
            'page' => $page,
            'page_count' => $pageCount,
            'total' => $total,
        ];
    }

    private function amountInCents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    public function registerPayment(int $invoiceId): RedirectResponse
    {
        $paymentDate = $this->request->getPost('fecha_pago_realizado');
        $amount = $this->request->getPost('monto_abonado');
        $paymentMethod = $this->request->getPost('medio_pago');
        $data = [
            'fecha_pago_realizado' => is_scalar($paymentDate) ? trim((string) $paymentDate) : '',
            'monto_abonado' => is_scalar($amount) ? trim((string) $amount) : '',
            'medio_pago' => is_scalar($paymentMethod) ? trim((string) $paymentMethod) : '',
        ];
        $invoice = $this->ownedInvoicesQuery()
            ->where('f.id', $invoiceId)
            ->get()
            ->getRowArray();

        if ($invoice === null) {
            throw PageNotFoundException::forPageNotFound('No se encontró la factura solicitada.');
        }

        if ($invoice['estado_factura'] !== self::ESTADO_PENDIENTE) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('paymentError', 'Solo se puede registrar el pago de una factura pendiente.');
        }

        $valid = $this->validateData($data, [
            'fecha_pago_realizado' => 'required|valid_date[Y-m-d]',
            'monto_abonado' => 'required|decimal|greater_than[0]|less_than_equal_to[9999999999.99]',
            'medio_pago' => 'required|max_length[50]',
        ], [
            'fecha_pago_realizado' => [
                'required' => 'Ingresá la fecha del pago.',
                'valid_date' => 'Ingresá una fecha de pago válida.',
            ],
            'monto_abonado' => [
                'required' => 'Ingresá el monto abonado.',
                'decimal' => 'Ingresá un monto numérico válido.',
                'greater_than' => 'El monto abonado debe ser mayor que cero.',
                'less_than_equal_to' => 'El monto abonado supera el máximo permitido.',
            ],
            'medio_pago' => [
                'required' => 'Seleccioná el medio de pago.',
                'max_length' => 'El medio de pago no es válido.',
            ],
        ]);

        $errors = $valid ? [] : $this->validator->getErrors();
        if ($valid && ! in_array($data['medio_pago'], self::MEDIOS_PAGO, true)) {
            $errors['medio_pago'] = 'Seleccioná un medio de pago válido.';
        }
        if (
            $valid
            && ! isset($errors['monto_abonado'])
            && preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', $data['monto_abonado']) !== 1
        ) {
            $errors['monto_abonado'] = 'Ingresá el importe con hasta dos decimales y sin separador de miles.';
        }
        if (
            $valid
            && ! isset($errors['fecha_pago_realizado'])
            && $data['fecha_pago_realizado'] > date('Y-m-d')
        ) {
            $errors['fecha_pago_realizado'] = 'La fecha de pago no puede ser futura.';
        }
        if (
            $valid
            && ! isset($errors['monto_abonado'])
            && $this->amountInCents($data['monto_abonado']) !== $this->amountInCents((string) $invoice['monto_total'])
        ) {
            $errors['monto_abonado'] = 'El pago debe cubrir el importe total de la factura. No se admiten pagos parciales.';
        }

        if ($errors !== []) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->withInput()
                ->with('paymentErrors', $errors)
                ->with('paymentFormData', $data);
        }

        try {
            $updated = db_connect()
                ->table('facturas')
                ->where('id', $invoiceId)
                ->where('estado_factura', self::ESTADO_PENDIENTE)
                ->update([
                    'estado_factura' => self::ESTADO_PAGADA,
                    'fecha_pago_realizado' => $data['fecha_pago_realizado'],
                    'monto_abonado' => $invoice['monto_total'],
                    'medio_pago' => $data['medio_pago'],
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
        } catch (DatabaseException $exception) {
            log_message('error', 'No se pudo registrar el pago de la factura {id}: {message}', [
                'id' => $invoiceId,
                'message' => $exception->getMessage(),
            ]);

            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('paymentError', 'No se pudo registrar el pago. Intentá nuevamente.');
        }

        if (! $updated || db_connect()->affectedRows() !== 1) {
            return redirect()->to(site_url('facturas/' . $invoiceId))
                ->with('paymentError', 'La factura cambió de estado y no se pudo registrar el pago. Actualizá la página.');
        }

        return redirect()->to(site_url('facturas/' . $invoiceId))
            ->with('paymentSuccess', 'El pago total quedó registrado y la factura figura como pagada.');
    }
}
