    (function() {
      // 1. Manejo del colapso/expansión del Sidebar interactivo
      const sidebar = document.getElementById('sidebar');
      const mainWrapper = document.getElementById('mainWrapper');
      const btnToggle = document.getElementById('btnToggleSidebar');
      const btnMiniExpand = document.getElementById('btnMiniExpand');
      const collapseArrow = document.getElementById('collapseArrow');

      function toggleSidebar() {
        sidebar.classList.toggle('collapsed');
        mainWrapper.classList.toggle('expanded');
        
        const isCollapsed = sidebar.classList.contains('collapsed');
        try {
          localStorage.setItem('sidebar_collapsed_home', isCollapsed ? 'true' : 'false');
        } catch(e) {}
      }

      if (btnToggle) btnToggle.addEventListener('click', toggleSidebar);
      if (btnMiniExpand) btnMiniExpand.addEventListener('click', toggleSidebar);

      // Restaurar estado previo si existe
      try {
        if (localStorage.getItem('sidebar_collapsed_home') === 'true') {
          sidebar.classList.add('collapsed');
          mainWrapper.classList.add('expanded');
        }
      } catch(e) {}

      // 2. Filtro de búsqueda en tabla en tiempo real (Client-side)
      const searchInput = document.getElementById('globalSearch');
      const tableRows = Array.from(document.querySelectorAll('#invoicesTable tbody tr[data-invoice-row]'));
      const propertySelect = document.getElementById('propertySelect');
      const noInvoiceResults = document.getElementById('invoiceFilterNoResults');
      function filterInvoiceRows() {
        const query = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const propertyId = propertySelect ? propertySelect.value : 'all';
        let visibleCount = 0;

        tableRows.forEach(row => {
          const matchesQuery = row.textContent.toLowerCase().includes(query);
          const matchesProperty = propertyId === 'all' || row.dataset.propertyId === propertyId;
          row.hidden = !matchesQuery || !matchesProperty;
          if (!row.hidden) visibleCount++;
        });

        if (noInvoiceResults) noInvoiceResults.hidden = visibleCount > 0 || tableRows.length === 0;
      }

      if (searchInput) searchInput.addEventListener('input', filterInvoiceRows);
      if (propertySelect) propertySelect.addEventListener('change', filterInvoiceRows);

      // 4. Interacción de botones de acción
      const btnExport = document.getElementById('btnExportSummary');
      if (btnExport) {
        btnExport.addEventListener('click', function() {
          alert('Generando exportación de informe sumario consolidado (PDF/CSV)...');
        });
      }

      const propertySummaryTable = document.getElementById('adminPropertySummaryTable');
      if (propertySummaryTable) {
        const serviceTypeFilter = document.getElementById('adminSummaryServiceFilter');
        const propertyStateFilter = document.getElementById('adminSummaryPropertyStateFilter');
        const accountStateFilter = document.getElementById('adminSummaryAccountStateFilter');
        const searchInput = document.getElementById('adminSummarySearch');
        const resetFilters = document.getElementById('adminSummaryResetFilters');
        const resultCount = document.getElementById('adminSummaryPageSummary');
        const pagination = document.getElementById('adminSummaryPagination');
        const noResultsRow = document.getElementById('adminSummaryNoResults');
        const rows = Array.from(propertySummaryTable.querySelectorAll('tbody tr[data-summary-row]'));
        const paginator = window.createListPaginator(rows, pagination, resultCount, 'inmuebles');
        const servicePagers = new Map();
        rows.forEach(row => {
          const list = row.querySelector('[data-summary-services]');
          if (!list) return;
          const serviceRows = Array.from(list.querySelectorAll('[data-summary-service-row]'));
          servicePagers.set(row, {
            rows: serviceRows,
            pager: window.createListPaginator(
              serviceRows,
              row.querySelector('.list-pagination'),
              row.querySelector('.list-pagination-summary'),
              'servicios',
            ),
          });
        });

        function applySummaryFilters() {
          const query = searchInput.value.trim().normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
          const matchingRows = rows.filter(row => {
            const matchesServiceType = !serviceTypeFilter.value
              || Array.from(row.querySelectorAll('[data-service-category]'))
                .some(service => service.dataset.serviceCategory === serviceTypeFilter.value);
            const matchesPropertyState = !propertyStateFilter.value
              || row.dataset.propertyState === propertyStateFilter.value;
            const matchesAccountState = !accountStateFilter.value
              || row.dataset.accountState === accountStateFilter.value;
            const matchesSearch = row.textContent.normalize('NFD')
              .replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es').includes(query);
            const serviceData = servicePagers.get(row);
            if (serviceData) {
              const propertyText = Array.from(row.cells).slice(0, 4)
                .map(cell => cell.textContent).join(' ').normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es');
              const propertyMatches = propertyText.includes(query);
              const matchingServices = propertyMatches || query === ''
                ? serviceData.rows
                : serviceData.rows.filter(service => service.textContent.normalize('NFD')
                  .replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es').includes(query));
              serviceData.pager.update(matchingServices);
            }
            return matchesServiceType && matchesPropertyState && matchesAccountState && matchesSearch;
          });

          paginator.update(matchingRows);
          noResultsRow.hidden = matchingRows.length > 0 || rows.length === 0;
        }

        [searchInput, serviceTypeFilter, propertyStateFilter, accountStateFilter].forEach(filter => {
          filter.addEventListener('change', applySummaryFilters);
          filter.addEventListener('input', applySummaryFilters);
        });
        resetFilters.addEventListener('click', function() {
          searchInput.value = '';
          serviceTypeFilter.value = '';
          propertyStateFilter.value = '';
          accountStateFilter.value = '';
          applySummaryFilters();
        });
        applySummaryFilters();
      }



      // Accesos rápidos
      /*
      document.getElementById('scAddProperty')?.addEventListener('click', (e) => {
        e.preventDefault();
        alert('Abriendo formulario de Alta de Inmueble (US-05)');
      });
      document.getElementById('scAddService')?.addEventListener('click', (e) => {
        e.preventDefault();
        alert('Abriendo modal de Vinculación de Servicio (US-06)');
      });
      document.getElementById('scReports')?.addEventListener('click', (e) => {
        e.preventDefault();
        alert('Redirigiendo al módulo de Informes Tabulares (US-09)');
      });
      */
    })();
