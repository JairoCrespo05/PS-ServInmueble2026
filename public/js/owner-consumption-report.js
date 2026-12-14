(function () {
  const dashboard = document.getElementById('ownerConsumptionReport');
  if (!dashboard) return;

  const propertySelect = document.getElementById('consumptionProperty');
  const currentYearSelect = document.getElementById('consumptionCurrentYear');
  const comparisonYearSelect = document.getElementById('consumptionComparisonYear');
  const status = document.getElementById('consumptionReportStatus');
  const emptyState = document.getElementById('consumptionReportEmpty');
  const emptyAction = document.getElementById('consumptionReportEmptyAction');
  const content = document.getElementById('consumptionReportContent');
  const retryButton = document.getElementById('consumptionReportRetry');
  const serviceSearch = document.getElementById('consumptionServiceSearch');
  const serviceResultCount = document.getElementById('consumptionServiceResultCount');
  const servicePagination = document.getElementById('consumptionReportPagination');
  const monthLabels = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
  ];
  let latestRequest = 0;
  let currentReport = null;

  function formatConsumption(value, unit) {
    if (value === null || !Number.isFinite(value)) return 'Sin datos';
    return new Intl.NumberFormat('es-AR', { maximumFractionDigits: 3 }).format(value) + ' ' + unit;
  }

  function addOption(select, value, label) {
    const option = document.createElement('option');
    option.value = String(value);
    option.textContent = label;
    select.appendChild(option);
  }

  function updateOptions(result) {
    propertySelect.replaceChildren();
    result.properties.forEach(function (property) {
      addOption(propertySelect, property.id, property.nombre);
    });

    [currentYearSelect, comparisonYearSelect].forEach(function (select) {
      select.replaceChildren();
      result.years.forEach(function (year) {
        addOption(select, year, String(year));
      });
    });

    propertySelect.value = result.selected.property_id === null ? '' : String(result.selected.property_id);
    currentYearSelect.value = String(result.selected.current_year);
    comparisonYearSelect.value = String(result.selected.comparison_year);
    propertySelect.disabled = result.properties.length === 0;
    currentYearSelect.disabled = result.properties.length === 0;
    comparisonYearSelect.disabled = result.properties.length === 0;
  }

  function keepSelectedYearsDistinct(changedSelect) {
    if (currentYearSelect.value !== comparisonYearSelect.value) return;

    const otherSelect = changedSelect === currentYearSelect
      ? comparisonYearSelect
      : currentYearSelect;
    const replacement = Array.from(otherSelect.options).find(function (option) {
      return option.value !== changedSelect.value;
    });
    if (replacement) otherSelect.value = replacement.value;
  }

  function renderServiceChart(service, years) {
    const card = document.createElement('article');
    card.className = 'consumption-report-card';

    const heading = document.createElement('div');
    heading.className = 'consumption-report-card-heading';
    const serviceTitle = document.createElement('div');
    const title = document.createElement('h3');
    title.textContent = service.nombre;
    const description = document.createElement('p');
    description.textContent = service.proveedor + ' · Unidad: ' + service.unidad;
    serviceTitle.append(title, description);
    const legend = document.createElement('div');
    legend.className = 'consumption-report-legend';
    legend.setAttribute('aria-label', 'Años comparados');

    [
      { year: years.current, className: 'current' },
      { year: years.comparison, className: 'comparison' },
    ].forEach(function (entry) {
      const item = document.createElement('span');
      item.className = entry.className;
      const swatch = document.createElement('i');
      swatch.setAttribute('aria-hidden', 'true');
      const label = document.createElement('span');
      label.textContent = String(entry.year);
      item.append(swatch, label);
      legend.appendChild(item);
    });
    heading.append(serviceTitle, legend);

    const annualMetrics = document.createElement('div');
    annualMetrics.className = 'consumption-report-metrics';
    [
      { year: years.current, value: service.annual.current, className: '' },
      { year: years.comparison, value: service.annual.comparison, className: 'comparison' },
    ].forEach(function (entry) {
      const metric = document.createElement('div');
      metric.className = 'consumption-report-metric ' + entry.className;
      const label = document.createElement('span');
      label.textContent = 'Consumo total ' + entry.year;
      const value = document.createElement('strong');
      value.textContent = formatConsumption(entry.value, service.unidad);
      metric.append(label, value);
      annualMetrics.appendChild(metric);
    });

    const chart = document.createElement('ol');
    chart.className = 'consumption-report-months';
    chart.setAttribute('aria-label', 'Consumo mensual de ' + service.nombre);
    const maximum = Math.max(
      0,
      ...service.months.flatMap(function (month) {
        return [month.current, month.comparison].filter(function (value) {
          return value !== null;
        });
      }),
    );

    service.months.forEach(function (month, index) {
      const item = document.createElement('li');
      item.className = 'consumption-report-month';
      item.style.setProperty('--month-delay', (index * 35) + 'ms');
      const bars = document.createElement('div');
      bars.className = 'consumption-report-bars';
      const accessibleValues = [];

      [
        { value: month.current, year: years.current, className: 'current' },
        { value: month.comparison, year: years.comparison, className: 'comparison' },
      ].forEach(function (entry) {
        const bar = document.createElement('span');
        bar.className = 'consumption-report-bar ' + entry.className;
        bar.style.height = entry.value === null || maximum === 0
          ? '0%'
          : Math.max(3, Math.round((entry.value / maximum) * 100)) + '%';
        const valueLabel = entry.value === null
          ? 'Sin datos'
          : formatConsumption(entry.value, service.unidad);
        bar.title = entry.year + ': ' + valueLabel;
        bar.setAttribute('aria-label', entry.year + ': ' + valueLabel);
        bars.appendChild(bar);
        accessibleValues.push(entry.year + ': ' + valueLabel);
      });

      item.setAttribute(
        'aria-label',
        monthLabels[month.month - 1] + '. ' + accessibleValues.join('; '),
      );
      const label = document.createElement('span');
      label.className = 'consumption-report-month-label';
      label.textContent = monthLabels[month.month - 1].slice(0, 3);
      item.append(bars, label);
      chart.appendChild(item);
    });

    card.append(heading, annualMetrics, chart);
    return card;
  }

  function renderReport(report) {
    content.replaceChildren();
    const query = serviceSearch.value.trim().normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
    const services = report.services.filter(function (service) {
      return [service.nombre, service.proveedor, service.unidad].join(' ')
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es')
        .includes(query);
    });
    services.forEach(function (service) {
      content.appendChild(renderServiceChart(service, report.years));
    });
    window.createListPaginator(
      Array.from(content.children),
      servicePagination,
      serviceResultCount,
      'servicios',
    ).update(Array.from(content.children), false);
    if (services.length === 0) {
      const empty = document.createElement('p');
      empty.className = 'consumption-report-empty';
      empty.textContent = 'No hay servicios que coincidan con la búsqueda.';
      content.appendChild(empty);
      serviceResultCount.textContent = 'Mostrando 0 servicios';
      servicePagination.hidden = true;
    }
    content.hidden = false;
    content.classList.remove('is-animating');
    requestAnimationFrame(function () {
      if (!content.hidden) content.classList.add('is-animating');
    });
  }

  async function loadReport(resetYears) {
    const requestId = ++latestRequest;
    const url = new URL(dashboard.dataset.reportUrl, window.location.origin);
    if (propertySelect.value) url.searchParams.set('property_id', propertySelect.value);
    if (!resetYears && currentYearSelect.value) {
      url.searchParams.set('current_year', currentYearSelect.value);
    }
    if (!resetYears && comparisonYearSelect.value) {
      url.searchParams.set('comparison_year', comparisonYearSelect.value);
    }

    dashboard.setAttribute('aria-busy', 'true');
    content.hidden = true;
    content.classList.remove('is-animating');
    emptyState.hidden = true;
    emptyAction.hidden = true;
    retryButton.hidden = true;
    status.textContent = 'Cargando el informe de consumo…';

    try {
      const response = await fetch(url.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'No se pudo cargar el informe.');
      if (
        !Array.isArray(result.properties)
        || !Array.isArray(result.years)
        || result.selected === undefined
      ) {
        throw new Error('La respuesta del informe no es válida.');
      }
      if (requestId !== latestRequest) return;

      updateOptions(result);
      if (result.report === null) {
        emptyState.textContent = result.properties.length === 0
          ? 'Todavía no tenés inmuebles registrados. Cuando agregues uno, vas a poder consultar sus consumos.'
          : 'El inmueble seleccionado no está disponible en tu cuenta.';
        emptyState.hidden = false;
        status.textContent = '';
        return;
      }

      currentReport = result.report;
      renderReport(currentReport);
      const hasConsumption = result.report.services.some(function (service) {
        return service.annual.current !== null || service.annual.comparison !== null;
      });
      if (result.report.services.length === 0) {
        emptyState.textContent = 'Este inmueble todavía no tiene servicios asociados.';
        emptyState.hidden = false;
        emptyAction.hidden = false;
        status.textContent = 'No hay servicios asociados para analizar.';
      } else if (!hasConsumption) {
        status.textContent = 'No hay consumos registrados para los años elegidos. Los servicios asociados se muestran sin datos.';
      } else {
        status.textContent = 'Consumo anual y mensual de ' + result.report.property.nombre
          + ' para ' + result.report.years.current + ', comparado con '
          + result.report.years.comparison + '.';
      }
    } catch (error) {
      if (requestId !== latestRequest) return;
      status.textContent = error instanceof Error
        ? error.message + ' Revisá tu conexión e intentá nuevamente.'
        : 'No se pudo cargar el informe. Revisá tu conexión e intentá nuevamente.';
      retryButton.hidden = false;
    } finally {
      if (requestId === latestRequest) dashboard.setAttribute('aria-busy', 'false');
    }
  }

  propertySelect.addEventListener('change', function () { loadReport(true); });
  currentYearSelect.addEventListener('change', function () {
    keepSelectedYearsDistinct(currentYearSelect);
    loadReport(false);
  });
  comparisonYearSelect.addEventListener('change', function () {
    keepSelectedYearsDistinct(comparisonYearSelect);
    loadReport(false);
  });
  retryButton.addEventListener('click', function () { loadReport(false); });
  serviceSearch.addEventListener('input', function () {
    if (currentReport !== null) renderReport(currentReport);
  });
  loadReport(false);
})();
