(function () {
  'use strict';

  const storageKey = 'serviinmueble-theme';
  const root = document.documentElement;
  let theme = 'light';
  let toggle;

  try {
    theme = localStorage.getItem(storageKey) === 'dark' ? 'dark' : 'light';
  } catch (error) {
    console.warn('No se pudo leer la preferencia de apariencia:', error);
  }

  function applyTheme(value) {
    theme = value;
    root.dataset.theme = theme;
    if (toggle) {
      toggle.setAttribute('aria-pressed', String(theme === 'dark'));
      toggle.title = theme === 'dark' ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro';
      toggle.textContent = theme === 'dark' ? '☀' : '☾';
    }
  }

  applyTheme(theme);

  document.addEventListener('DOMContentLoaded', function () {
    const header = document.querySelector('header.topbar, header.landing-header, header.receipt-toolbar');
    if (!header) {
      return;
    }

    toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'theme-toggle';
    toggle.setAttribute('aria-label', 'Modo oscuro');
    toggle.addEventListener('click', function () {
      applyTheme(theme === 'dark' ? 'light' : 'dark');
      try {
        localStorage.setItem(storageKey, theme);
      } catch (error) {
        console.warn('No se pudo guardar la preferencia de apariencia:', error);
      }
    });
    header.appendChild(toggle);
    applyTheme(theme);
  });

  window.addEventListener('storage', function (event) {
    if (event.key === storageKey || event.key === null) {
      applyTheme(event.newValue === 'dark' ? 'dark' : 'light');
    }
  });
}());
