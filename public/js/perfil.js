(function () {
  const form = document.getElementById('profileForm');
  const editButton = document.getElementById('profileEditButton');
  const mode = document.getElementById('profileMode');
  const actions = document.getElementById('profileActions');
  const fields = form.querySelectorAll('input[name="nombre"], input[name="apellido"], input[name="email"], input[name="telefono"]');

  function setEditing(editing) {
    fields.forEach(function (field) {
      field.readOnly = !editing;
    });
    actions.hidden = !editing;
    editButton.hidden = editing;
    mode.hidden = false;
    mode.textContent = editing ? 'Modo edición activo' : 'Solo lectura';
  }

  editButton.addEventListener('click', function () {
    setEditing(true);
    document.getElementById('nombre').focus();
  });

  setEditing(form.dataset.hasErrors === 'true');
})();
