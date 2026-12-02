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
      form.querySelectorAll('.autocomplete-filter').forEach(function (input) { input.value = ''; });
      form.querySelectorAll('.period-input').forEach(function (input) { input.value = input.dataset.default; });
      const cidade = document.getElementById('cidadeFiltro');
      cidade.disabled = true;
      cidade.placeholder = 'Digite primeiro o estado';
      const cidadesLista = document.getElementById('cidadesLista');
      if (cidadesLista) cidadesLista.innerHTML = '';
    });
  }

  const estado = document.getElementById('estadoFiltro');
  const cidade = document.getElementById('cidadeFiltro');
  const cidadesLista = document.getElementById('cidadesLista');
  if (estado && cidade) {
    let cityLoadTimer = null;
    let cityRequestId = 0;
    estado.addEventListener('input', function () {
      cityRequestId += 1;
      const currentRequestId = cityRequestId;
      window.clearTimeout(cityLoadTimer);
      cidade.value = '';
      cidade.disabled = true;
      cidade.placeholder = 'Carregando cidades...';
      if (cidadesLista) cidadesLista.innerHTML = '';
      if (estado.value === '') {
        cidade.placeholder = 'Digite primeiro o estado';
        return;
      }

      cityLoadTimer = window.setTimeout(function () {
        const body = new URLSearchParams();
        body.append('estado', estado.value);
        fetch('../models/cidades.php', { method: 'POST', body: body })
          .then(function (response) {
            if (!response.ok) throw new Error('Falha ao carregar cidades.');
            return response.json();
          })
          .then(function (cidades) {
            if (currentRequestId !== cityRequestId) return;
            if (cidadesLista) {
              cidades.forEach(function (nome) {
                const option = document.createElement('option');
                option.value = nome;
                cidadesLista.appendChild(option);
              });
            }
            cidade.placeholder = 'Digite a cidade';
            cidade.disabled = false;
          })
          .catch(function () {
            if (currentRequestId !== cityRequestId) return;
            cidade.placeholder = 'Erro ao carregar cidades';
            cidade.disabled = true;
          });
      }, 250);
    });
  }

  const documentChecks = Array.from(document.querySelectorAll('.document-check'));
  const checkAllDocuments = document.getElementById('checkAllDocuments');
  const printSelectedButton = document.getElementById('printSelectedButton');
  const printSelectionCount = document.getElementById('printSelectionCount');

  function updateDocumentSelection() {
    const selected = documentChecks.filter(function (checkbox) { return checkbox.checked; }).length;
    if (printSelectionCount) printSelectionCount.textContent = selected + ' selecionado(s)';
    if (printSelectedButton) printSelectedButton.disabled = selected === 0;
    if (checkAllDocuments) {
      checkAllDocuments.checked = documentChecks.length > 0 && selected === documentChecks.length;
      checkAllDocuments.indeterminate = selected > 0 && selected < documentChecks.length;
    }
  }

  if (checkAllDocuments) {
    checkAllDocuments.addEventListener('change', function () {
      documentChecks.forEach(function (checkbox) { checkbox.checked = checkAllDocuments.checked; });
      updateDocumentSelection();
    });
  }
  documentChecks.forEach(function (checkbox) {
    checkbox.addEventListener('change', updateDocumentSelection);
  });
  updateDocumentSelection();

  const columnFilterInputs = Array.from(document.querySelectorAll('.column-filters input[data-column]'));
  const documentRows = Array.from(document.querySelectorAll('.document-row'));
  const visibleDocumentCount = document.getElementById('visibleDocumentCount');
  const noColumnResults = document.getElementById('noColumnResults');

  function normalizeSearchText(value) {
    return (value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();
  }

  const searchableRows = documentRows.map(function (row) {
    return {
      element: row,
      columns: Array.from(row.cells).map(function (cell) { return normalizeSearchText(cell.textContent); })
    };
  });

  function applyColumnFilters() {
    const activeFilters = columnFilterInputs.map(function (input) {
      return { column: Number(input.dataset.column), value: normalizeSearchText(input.value) };
    }).filter(function (filter) { return filter.value !== ''; });

    let visible = 0;
    searchableRows.forEach(function (entry) {
      const matches = activeFilters.every(function (filter) {
        return (entry.columns[filter.column] || '').includes(filter.value);
      });
      entry.element.hidden = !matches;
      if (matches) visible += 1;
    });

    if (visibleDocumentCount) visibleDocumentCount.textContent = visible + ' visível(is)';
    if (noColumnResults) noColumnResults.hidden = visible !== 0;
  }

  let columnFilterTimer = null;
  columnFilterInputs.forEach(function (input) {
    input.addEventListener('input', function () {
      window.clearTimeout(columnFilterTimer);
      columnFilterTimer = window.setTimeout(applyColumnFilters, 120);
    });
  });

  window.addEventListener('pageshow', hideLoading);
}());

