(function () {
  document.querySelectorAll('.password-visibility').forEach(function (button) {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    const label = button.getAttribute('aria-label').replace(/^Mostrar /, '');
    button.hidden = false;
    button.addEventListener('click', function () {
      const visible = input.type === 'password';
      input.type = visible ? 'text' : 'password';
      button.setAttribute('aria-pressed', visible ? 'true' : 'false');
      button.setAttribute('aria-label', (visible ? 'Ocultar ' : 'Mostrar ') + label);
      button.querySelector('.material-symbols-outlined').textContent = visible ? 'visibility_off' : 'visibility';
    });
  });
})();
