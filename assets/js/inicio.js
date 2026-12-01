(function () {
  const overlay = document.getElementById('loadingOverlay');
  const message = document.getElementById('loadingMessage');

  function showLoading(text) {
    if (message) message.textContent = text || 'Carregando...';
    if (overlay) {
      overlay.classList.add('is-visible');
      overlay.setAttribute('aria-hidden', 'false');
    }
  }

  function hideLoading() {
    if (overlay) {
      overlay.classList.remove('is-visible');
      overlay.setAttribute('aria-hidden', 'true');
    }
  }

  document.querySelectorAll('form:not([data-no-loading])').forEach(function (form) {
    form.addEventListener('submit', function () {
      showLoading(form.id === 'printForm' ? 'Preparando impressão...' : 'Aplicando filtros...');
      if (form.id === 'printForm') window.setTimeout(hideLoading, 1000);
    });
  });

  const clearButton = document.getElementById('clearFilters');
  if (clearButton) {
    clearButton.addEventListener('click', function () {
      const form = document.getElementById('filterForm');
      form.querySelector('input[value="orcamento"]').checked = true;
      form.querySelectorAll('select').forEach(function (select) { select.value = ''; });
      const cidade = document.getElementById('cidadeFiltro');
      cidade.innerHTML = '<option value="">Selecione um estado primeiro</option>';
      cidade.disabled = true;
    });
  }

  const estado = document.getElementById('estadoFiltro');
  const cidade = document.getElementById('cidadeFiltro');
  if (estado && cidade) {
    estado.addEventListener('change', function () {
      cidade.disabled = true;
      cidade.innerHTML = '<option value="">Carregando cidades...</option>';
      if (estado.value === '') {
        cidade.innerHTML = '<option value="">Selecione um estado primeiro</option>';
        return;
      }

      const body = new URLSearchParams();
      body.append('estado', estado.value);
      fetch('../models/cidades.php', { method: 'POST', body: body })
        .then(function (response) {
          if (!response.ok) throw new Error('Falha ao carregar cidades.');
          return response.json();
        })
        .then(function (cidades) {
          cidade.innerHTML = '<option value="">Todas as cidades</option>';
          cidades.forEach(function (nome) {
            const option = document.createElement('option');
            option.value = nome;
            option.textContent = nome;
            cidade.appendChild(option);
          });
          cidade.disabled = false;
        })
        .catch(function () {
          cidade.innerHTML = '<option value="">Erro ao carregar cidades</option>';
          cidade.disabled = true;
        });
    });
  }

  window.addEventListener('pageshow', hideLoading);
}());

