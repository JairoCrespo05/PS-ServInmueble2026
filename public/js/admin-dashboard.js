(function () {
  const dashboard = document.getElementById('adminDashboardChart');
  if (!dashboard) return;

  const yearSelect = document.getElementById('adminChartYear');
  const metricSelect = document.getElementById('adminChartMetric');
  const monthsList = document.getElementById('adminChartMonths');
  const status = document.getElementById('adminChartStatus');
  const retryButton = document.getElementById('adminChartRetry');
  const monthLabels = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
  const metricLabels = {
    properties: 'inmuebles',
    owners: 'propietarios aprobados',
    associations: 'servicios asociados',
    service_types: 'tipos de servicio del catálogo',
  };
  let latestRequest = 0;

  function renderChart(values) {
    const maximum = Math.max(0, ...values);
    Array.from(monthsList.children).forEach(function (item, index) {
      const value = values[index];
      const bar = item.querySelector('.admin-chart-bar');
      item.querySelector('.admin-chart-value').textContent = String(value);
      bar.style.height = maximum > 0 ? Math.max(4, Math.round((value / maximum) * 120)) + 'px' : '0px';
      item.setAttribute('aria-label', monthLabels[index] + ': ' + value + ' altas');
    });
  }

  function restartChartAnimation() {
    monthsList.classList.remove('is-animating');
    requestAnimationFrame(function () {
      if (!monthsList.hidden) monthsList.classList.add('is-animating');
    });
  }

  async function loadChart() {
    const requestId = ++latestRequest;
    const year = yearSelect.value;
    const metric = metricSelect.value;
    const url = new URL(dashboard.dataset.chartUrl, window.location.origin);
    url.searchParams.set('year', year);
    url.searchParams.set('metric', metric);
    dashboard.setAttribute('aria-busy', 'true');
    monthsList.hidden = true;
    monthsList.classList.remove('is-animating');
    retryButton.hidden = true;
    status.textContent = 'Cargando gráfico…';

    try {
      const response = await fetch(url.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (!response.ok) throw new Error('No se pudo cargar el gráfico.');

      const result = await response.json();
      if (
        !Array.isArray(result.values)
        || result.values.length !== 12
        || !result.values.every(function (value) {
          return Number.isInteger(value) && value >= 0;
        })
      ) {
        throw new Error('La respuesta del gráfico no es válida.');
      }
      if (requestId !== latestRequest) return;

      renderChart(result.values);
      monthsList.hidden = false;
      restartChartAnimation();
      const total = result.values.reduce(function (sum, value) { return sum + value; }, 0);
      status.textContent = total === 0
        ? 'No hay altas de ' + metricLabels[metric] + ' para ' + year + '.'
        : 'Altas mensuales de ' + metricLabels[metric] + ' durante ' + year + '.';
    } catch {
      if (requestId !== latestRequest) return;
      status.textContent = 'No se pudo cargar el gráfico. Revisá tu conexión e intentá nuevamente.';
      retryButton.hidden = false;
    } finally {
      if (requestId === latestRequest) dashboard.setAttribute('aria-busy', 'false');
    }
  }

  yearSelect.addEventListener('change', loadChart);
  metricSelect.addEventListener('change', loadChart);
  retryButton.addEventListener('click', loadChart);

  const consumptionDashboard = document.getElementById('adminServiceConsumption');
  const consumptionYearSelect = document.getElementById('adminConsumptionYear');
  const consumptionServices = document.getElementById('adminConsumptionServices');
  const consumptionStatus = document.getElementById('adminConsumptionStatus');
  const consumptionRetry = document.getElementById('adminConsumptionRetry');
  const consumptionSearch = document.getElementById('adminConsumptionSearch');
  const consumptionResultCount = document.getElementById('adminConsumptionResultCount');
  const consumptionPagination = document.getElementById('adminConsumptionPagination');
  const invoiceDialog = document.getElementById('adminInvoiceHistoryDialog');
  const invoiceDialogTitle = document.getElementById('adminInvoiceHistoryTitle');
  const invoiceDialogOwner = document.getElementById('adminInvoiceHistoryOwner');
  const invoiceDialogStatus = document.getElementById('adminInvoiceHistoryStatus');
  const invoiceDialogContent = document.getElementById('adminInvoiceHistoryContent');
  const invoiceDialogPagination = document.getElementById('adminInvoiceHistoryPagination');
  const invoiceDialogFilters = document.getElementById('adminInvoiceHistoryFilters');
  const invoiceDialogSearch = document.getElementById('adminInvoiceHistorySearch');
  const invoiceDialogState = document.getElementById('adminInvoiceHistoryState');
  const invoiceDialogFrom = document.getElementById('adminInvoiceHistoryFrom');
  const invoiceDialogTo = document.getElementById('adminInvoiceHistoryTo');
  const invoiceDialogRetry = document.getElementById('adminInvoiceHistoryRetry');
  const invoiceDialogClose = document.getElementById('adminInvoiceHistoryClose');
  let latestConsumptionRequest = 0;
  let latestInvoiceHistoryRequest = 0;
  let invoiceHistoryPage = 1;
  let selectedPropertyId = null;
  let selectedPropertyName = '';
  let selectedPropertyOwner = '';
  let serviceConsumptionData = [];

  function formatConsumption(value, unit) {
    return new Intl.NumberFormat('es-AR', { maximumFractionDigits: 3 }).format(value) + ' ' + unit;
  }

  function renderServiceConsumption(services) {
    consumptionServices.replaceChildren();
    const query = consumptionSearch.value.trim().normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    const filteredServices = services.map(function (service) {
      const serviceMatches = [service.nombre, service.proveedor, service.unidad]
        .join(' ').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es')
        .includes(query);
      const matchingProperties = service.inmuebles.filter(function (property) {
        return [property.nombre, property.propietario].join(' ')
          .normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es')
          .includes(query);
      });
      return {
        ...service,
        inmuebles: query === '' || serviceMatches ? service.inmuebles : matchingProperties,
        matches: query === '' || serviceMatches || matchingProperties.length > 0,
      };
    }).filter(function (service) { return service.matches; });

    if (filteredServices.length === 0) {
      const empty = document.createElement('p');
      empty.className = 'admin-overdue-empty';
      empty.textContent = services.length === 0
        ? 'No hay consumos registrados para el año seleccionado.'
        : 'No hay servicios, inmuebles ni propietarios que coincidan con la búsqueda.';
      consumptionServices.appendChild(empty);
      consumptionPagination.hidden = true;
      consumptionResultCount.textContent = services.length === 0 ? '' : '0 servicios';
      return;
    }

    const serviceCards = [];
    const unitGroups = new Map();
    const unitRanks = new Map();
    filteredServices.forEach(function (service) {
        let unitGroup = unitGroups.get(service.unidad);
        if (!unitGroup) {
          unitGroup = document.createElement('section');
          unitGroup.className = 'admin-consumption-unit-group';
          const groupTitle = document.createElement('h3');
          groupTitle.className = 'admin-consumption-unit-heading';
          groupTitle.textContent = 'Consumos expresados en ' + service.unidad;
          unitGroup.appendChild(groupTitle);
          unitGroups.set(service.unidad, unitGroup);
          consumptionServices.appendChild(unitGroup);
        }
        const unitRank = (unitRanks.get(service.unidad) || 0) + 1;
        unitRanks.set(service.unidad, unitRank);
        const card = document.createElement('article');
        card.className = 'admin-consumption-service';
        card.dataset.consumptionService = '';
        const header = document.createElement('div');
        header.className = 'admin-consumption-service-header';
        const titleGroup = document.createElement('div');
        const serviceRank = document.createElement('span');
        serviceRank.className = 'admin-consumption-rank';
        serviceRank.textContent = unitRank === 1
          ? 'Mayor consumo en ' + service.unidad
          : 'Posición ' + unitRank + ' en ' + service.unidad;
        const title = document.createElement('h4');
        title.textContent = service.nombre;
        const provider = document.createElement('p');
        provider.textContent = service.proveedor;
        titleGroup.append(serviceRank, title, provider);
        const total = document.createElement('strong');
        total.className = 'admin-consumption-total';
        total.textContent = formatConsumption(service.consumo_total, service.unidad);
        const totalLabel = document.createElement('span');
        totalLabel.className = 'admin-consumption-total-label';
        totalLabel.textContent = 'Consumo anual';
        const totalGroup = document.createElement('div');
        totalGroup.className = 'admin-consumption-total-group';
        totalGroup.append(totalLabel, total);
        header.append(titleGroup, totalGroup);

        const propertyList = document.createElement('ul');
        propertyList.className = 'admin-consumption-property-list';

        service.inmuebles.forEach(function (property) {
          const item = document.createElement('li');
          item.className = 'admin-consumption-property';
          const identity = document.createElement('div');
          identity.className = 'admin-consumption-property-identity';
          const propertyName = document.createElement('strong');
          propertyName.textContent = property.nombre;
          const ownerName = document.createElement('span');
          ownerName.textContent = property.propietario;
          identity.append(propertyName, ownerName);

          const consumption = document.createElement('div');
          consumption.className = 'admin-consumption-property-value';
          const consumptionValue = document.createElement('strong');
          consumptionValue.textContent = formatConsumption(property.consumo, service.unidad);
          const invoiceCount = document.createElement('span');
          invoiceCount.textContent = property.facturas + (property.facturas === 1 ? ' factura' : ' facturas');
          consumption.append(consumptionValue, invoiceCount);

          const share = service.consumo_total > 0
            ? Math.max(0, Math.min(100, (property.consumo / service.consumo_total) * 100))
            : 0;
          const chart = document.createElement('div');
          chart.className = 'admin-consumption-share';
          chart.setAttribute(
            'role',
            'img',
          );
          chart.setAttribute(
            'aria-label',
            property.nombre + ' representa ' + new Intl.NumberFormat('es-AR', { maximumFractionDigits: 1 })
              .format(share) + '% del consumo anual de ' + service.nombre,
          );
          const track = document.createElement('span');
          track.className = 'admin-consumption-share-track';
          const fill = document.createElement('span');
          fill.className = 'admin-consumption-share-fill';
          fill.style.width = share + '%';
          track.appendChild(fill);
          const shareLabel = document.createElement('strong');
          shareLabel.textContent = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 1 })
            .format(share) + '%';
          chart.append(track, shareLabel);

          const actionCell = document.createElement('div');
          actionCell.className = 'admin-consumption-property-action';
          const historyButton = document.createElement('button');
          historyButton.type = 'button';
          historyButton.className = 'admin-history-button';
          historyButton.textContent = 'Ver facturas';
          historyButton.dataset.propertyId = String(property.id);
          historyButton.dataset.propertyName = property.nombre;
          historyButton.dataset.propertyOwner = property.propietario;
          actionCell.appendChild(historyButton);
          item.append(identity, consumption, chart, actionCell);
          propertyList.appendChild(item);
        });

        const propertySummary = document.createElement('p');
        propertySummary.className = 'list-pagination-summary';
        const propertyPagination = document.createElement('nav');
        propertyPagination.className = 'list-pagination';
        propertyPagination.setAttribute('aria-label', 'Páginas de inmuebles para ' + service.nombre);
        card.append(header, propertyList, propertySummary, propertyPagination);
        unitGroup.appendChild(card);
        window.createListPaginator(
          Array.from(propertyList.children),
          propertyPagination,
          propertySummary,
          'inmuebles',
        ).update(Array.from(propertyList.children), false);
        serviceCards.push(card);
    });

    window.createListPaginator(
      serviceCards,
      consumptionPagination,
      consumptionResultCount,
      'servicios',
    ).update(serviceCards, false);
    unitGroups.forEach(function (group) {
      group.hidden = !Array.from(group.querySelectorAll('.admin-consumption-service'))
        .some(function (card) { return !card.hidden; });
    });
  }

  async function loadServiceConsumption() {
    const requestId = ++latestConsumptionRequest;
    const url = new URL(consumptionDashboard.dataset.consumptionUrl, window.location.origin);
    url.searchParams.set('year', consumptionYearSelect.value);
    consumptionDashboard.setAttribute('aria-busy', 'true');
    consumptionServices.hidden = true;
    consumptionRetry.hidden = true;
    consumptionStatus.textContent = 'Cargando consumos del año ' + consumptionYearSelect.value + '…';

    try {
      const response = await fetch(url.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'No se pudo cargar el consumo anual.');
      if (!Array.isArray(result.services)) throw new Error('La respuesta del informe no es válida.');
      if (requestId !== latestConsumptionRequest) return;

      serviceConsumptionData = result.services;
      renderServiceConsumption(serviceConsumptionData);
      consumptionServices.hidden = false;
      consumptionStatus.textContent = result.services.length === 0
        ? 'No hay consumo registrado en ' + result.year + '.'
        : 'Consumo anual de ' + result.year + '. Los totales se presentan con la unidad propia de cada servicio.';
    } catch (error) {
      if (requestId !== latestConsumptionRequest) return;
      consumptionStatus.textContent = error instanceof Error
        ? error.message + ' Revisá tu conexión e intentá nuevamente.'
        : 'No se pudo cargar el consumo anual. Intentá nuevamente.';
      consumptionRetry.hidden = false;
    } finally {
      if (requestId === latestConsumptionRequest) consumptionDashboard.setAttribute('aria-busy', 'false');
    }
  }

  function formatPeriod(value) {
    if (typeof value !== 'string' || value.length < 7) return '—';
    return value.slice(5, 7) + '/' + value.slice(0, 4);
  }

  function formatDate(value) {
    if (typeof value !== 'string' || value.length < 10) return '—';
    return value.slice(8, 10) + '/' + value.slice(5, 7) + '/' + value.slice(0, 4);
  }

  function renderInvoiceHistory(history) {
    invoiceDialogContent.replaceChildren();
    invoiceDialogPagination.replaceChildren();
    invoiceDialogPagination.hidden = history.page_count <= 1;
    if (history.invoices.length === 0) {
      const empty = document.createElement('p');
      empty.className = 'admin-overdue-empty';
      empty.textContent = 'Este inmueble todavía no tiene facturas registradas.';
      invoiceDialogContent.appendChild(empty);
      return;
    }

    const table = document.createElement('table');
    table.className = 'admin-overdue-table admin-history-table';
    const tableHead = document.createElement('thead');
    const headRow = document.createElement('tr');
    ['Período', 'Servicio', 'Consumo', 'Monto', 'Estado', 'Vencimiento'].forEach(function (label) {
      const cell = document.createElement('th');
      cell.scope = 'col';
      cell.textContent = label;
      headRow.appendChild(cell);
    });
    tableHead.appendChild(headRow);
    const tableBody = document.createElement('tbody');
    history.invoices.forEach(function (invoice) {
      const row = document.createElement('tr');
      const consumption = invoice.consumo_periodo === null
        ? 'Sin dato'
        : formatConsumption(Number(invoice.consumo_periodo), invoice.unidad);
      [
        formatPeriod(invoice.periodo_facturacion),
        invoice.servicio_nombre + ' · ' + invoice.proveedor,
        consumption,
        '$ ' + new Intl.NumberFormat('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
          .format(Number(invoice.monto_total)) + ' ARS',
        invoice.estado_factura,
        formatDate(invoice.fecha_vencimiento_efectivo),
      ].forEach(function (value) {
        const cell = document.createElement('td');
        cell.textContent = value;
        row.appendChild(cell);
      });
      tableBody.appendChild(row);
    });
    table.append(tableHead, tableBody);
    invoiceDialogContent.appendChild(table);

    const addPageButton = function (label, page, disabled = false) {
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = label;
      button.disabled = disabled;
      button.addEventListener('click', function () {
        invoiceHistoryPage = page;
        loadInvoiceHistory();
      });
      invoiceDialogPagination.appendChild(button);
    };
    if (history.page_count > 1) {
      if (history.page > 1) addPageButton('Anterior', history.page - 1);
      const pageLabel = document.createElement('span');
      pageLabel.textContent = 'Página ' + history.page + ' de ' + history.page_count
        + ' · ' + history.total + ' facturas';
      invoiceDialogPagination.appendChild(pageLabel);
      if (history.page < history.page_count) addPageButton('Siguiente', history.page + 1);
    }
  }

  async function loadInvoiceHistory() {
    if (selectedPropertyId === null) return;
    const requestId = ++latestInvoiceHistoryRequest;
    const url = new URL(
      consumptionDashboard.dataset.invoiceHistoryUrl + '/' + encodeURIComponent(selectedPropertyId) + '/facturas',
      window.location.origin,
    );
    url.searchParams.set('page', String(invoiceHistoryPage));
    if (invoiceDialogSearch.value.trim()) url.searchParams.set('buscar', invoiceDialogSearch.value.trim());
    if (invoiceDialogState.value) url.searchParams.set('estado', invoiceDialogState.value);
    if (invoiceDialogFrom.value) url.searchParams.set('desde', invoiceDialogFrom.value);
    if (invoiceDialogTo.value) url.searchParams.set('hasta', invoiceDialogTo.value);
    invoiceDialogStatus.textContent = 'Cargando facturas…';
    invoiceDialogContent.hidden = true;
    invoiceDialogPagination.hidden = true;
    invoiceDialogRetry.hidden = true;

    try {
      const response = await fetch(url.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'No se pudo cargar el historial.');
      if (requestId !== latestInvoiceHistoryRequest) return;

      renderInvoiceHistory(result);
      invoiceDialogTitle.textContent = 'Facturas · ' + result.property.nombre;
      invoiceDialogOwner.textContent = 'Propietario: ' + result.property.propietario;
      invoiceDialogContent.hidden = false;
      invoiceDialogStatus.textContent = result.total === 0
        ? 'No hay facturas que coincidan con los filtros de este inmueble.'
        : result.total + ' facturas encontradas · página ' + result.page + ' de ' + result.page_count + '.';
    } catch (error) {
      if (requestId !== latestInvoiceHistoryRequest) return;
      invoiceDialogStatus.textContent = error instanceof Error
        ? error.message + ' Intentá nuevamente.'
        : 'No se pudo cargar el historial. Intentá nuevamente.';
      invoiceDialogRetry.hidden = false;
    }
  }

  consumptionServices.addEventListener('click', function (event) {
    const button = event.target.closest('.admin-history-button');
    if (!button) return;

    selectedPropertyId = button.dataset.propertyId;
    selectedPropertyName = button.dataset.propertyName;
    selectedPropertyOwner = button.dataset.propertyOwner;
    invoiceDialogSearch.value = '';
    invoiceDialogState.value = '';
    invoiceDialogFrom.value = '';
    invoiceDialogTo.value = '';
    invoiceHistoryPage = 1;
    invoiceDialogTitle.textContent = 'Facturas · ' + selectedPropertyName;
    invoiceDialogOwner.textContent = 'Propietario: ' + selectedPropertyOwner;
    invoiceDialogStatus.textContent = 'Cargando facturas…';
    invoiceDialogContent.hidden = true;
    invoiceDialogRetry.hidden = true;
    invoiceDialog.showModal();
    loadInvoiceHistory();
  });
  consumptionSearch.addEventListener('input', function () {
    renderServiceConsumption(serviceConsumptionData);
  });
  consumptionYearSelect.addEventListener('change', loadServiceConsumption);
  consumptionRetry.addEventListener('click', loadServiceConsumption);
  invoiceDialogFilters.addEventListener('submit', function (event) {
    event.preventDefault();
    invoiceHistoryPage = 1;
    loadInvoiceHistory();
  });
  invoiceDialogFilters.addEventListener('reset', function () {
    invoiceHistoryPage = 1;
    window.setTimeout(loadInvoiceHistory, 0);
  });
  invoiceDialogClose.addEventListener('click', function () { invoiceDialog.close(); });
  invoiceDialogRetry.addEventListener('click', loadInvoiceHistory);
  invoiceDialog.addEventListener('click', function (event) {
    if (event.target === invoiceDialog) invoiceDialog.close();
  });
  loadServiceConsumption();
})();
