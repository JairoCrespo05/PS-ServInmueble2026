(function () {
  const searchInput = document.getElementById('usersSearch');
  const roleFilter = document.getElementById('usersRoleFilter');
  const statusFilter = document.getElementById('usersStatusFilter');
  const resetButtons = [
    document.getElementById('usersResetFilters'),
    document.getElementById('usersClearFilters'),
  ].filter(Boolean);
  const userRows = Array.from(document.querySelectorAll('#all-users-table [data-user-row]'));
  const noResults = document.getElementById('usersNoResults');
  const visibleCount = document.getElementById('usersVisibleCount');
  const userPagination = document.getElementById('usersPagination');
  const userPageSummary = document.getElementById('usersPageSummary');
  const pendingSearch = document.getElementById('pendingUsersSearch');
  const pendingRows = Array.from(document.querySelectorAll('#pending-users-table [data-pending-user-row]'));
  const pendingNoResults = document.getElementById('pendingUsersNoResults');
  const pendingPagination = document.getElementById('pendingUsersPagination');
  const pendingPageSummary = document.getElementById('pendingUsersPageSummary');

  if (!searchInput || !roleFilter || !statusFilter || !visibleCount) {
    return;
  }

  function normalize(value) {
    return value
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLocaleLowerCase()
      .trim();
  }

  const usersPager = window.createListPaginator(userRows, userPagination, userPageSummary, 'usuarios');
  const pendingPager = window.createListPaginator(
    pendingRows,
    pendingPagination,
    pendingPageSummary,
    'solicitudes',
  );

  function filterUsers() {
    const query = normalize(searchInput.value);
    const selectedRole = normalize(roleFilter.value);
    const selectedStatus = normalize(statusFilter.value);
    const filteredRows = userRows.filter((row) => {
      const matchesSearch = normalize(row.textContent).includes(query);
      const matchesRole = selectedRole === 'all' || normalize(row.dataset.userRole) === selectedRole;
      const matchesStatus = selectedStatus === 'all' || normalize(row.dataset.userStatus) === selectedStatus;
      return matchesSearch && matchesRole && matchesStatus;
    });

    usersPager.update(filteredRows);
    visibleCount.textContent = String(filteredRows.length);
    if (noResults) {
      noResults.hidden = userRows.length === 0 || filteredRows.length > 0;
    }
  }

  function filterPendingUsers() {
    const query = normalize(pendingSearch.value);
    const filteredRows = pendingRows.filter((row) => normalize(row.textContent).includes(query));
    pendingPager.update(filteredRows);
    if (pendingNoResults) {
      pendingNoResults.hidden = pendingRows.length === 0 || filteredRows.length > 0;
    }
  }

  function resetFilters() {
    searchInput.value = '';
    roleFilter.value = 'all';
    statusFilter.value = 'all';
    filterUsers();
    searchInput.focus();
  }

  searchInput.addEventListener('input', filterUsers);
  roleFilter.addEventListener('change', filterUsers);
  statusFilter.addEventListener('change', filterUsers);
  pendingSearch.addEventListener('input', filterPendingUsers);
  resetButtons.forEach((button) => button.addEventListener('click', resetFilters));
  filterUsers();
  filterPendingUsers();
})();
