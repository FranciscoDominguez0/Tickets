(function() {
  // Lista de usuarios: seleccionar todos / ninguno
  var selectAll = document.getElementById('selectAll');
  var rowCbs = document.querySelectorAll('.user-row-cb');
  if (selectAll) {
    selectAll.addEventListener('change', function() {
      rowCbs.forEach(function(cb) { cb.checked = selectAll.checked; });
    });
  }
  document.querySelectorAll('.select-links a[data-select="all"]').forEach(function(a) {
    a.addEventListener('click', function(e) {
      e.preventDefault();
      rowCbs.forEach(function(cb) { cb.checked = true; });
      if (selectAll) selectAll.checked = true;
    });
  });
  document.querySelectorAll('.select-links a[data-select="none"]').forEach(function(a) {
    a.addEventListener('click', function(e) {
      e.preventDefault();
      rowCbs.forEach(function(cb) { cb.checked = false; });
      if (selectAll) selectAll.checked = false;
    });
  });
})();

(function() {
  // Exportar seleccionados
  var btn = document.getElementById('exportSelectedUsers');
  if (!btn) return;

  function showNeedSelect() {
    try {
      var el = document.getElementById('exportNeedSelectModal');
      if (el && window.bootstrap && window.bootstrap.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(el).show();
        return;
      }
    } catch (e) {}
    alert('Debe seleccionar al menos un usuario para exportar.');
  }

  btn.addEventListener('click', function(e) {
    e.preventDefault();
    var ids = [];
    document.querySelectorAll('.user-row-cb:checked').forEach(function(cb) {
      var v = (cb && cb.value ? cb.value : '').toString().trim();
      if (/^\d+$/.test(v)) ids.push(v);
    });
    if (!ids.length) {
      showNeedSelect();
      return;
    }

    try {
      var url = new URL(window.location.href);
      url.searchParams.set('a', 'export_selected');
      url.searchParams.set('ids', ids.join(','));
      // Evitar paginación en export
      url.searchParams.delete('p');
      window.location.href = url.toString();
    } catch (err) {
      var qs = (window.location.search || '').replace(/^\?/, '');
      var prefix = qs ? ('?' + qs + '&') : '?';
      window.location.href = 'users.php' + prefix + 'a=export_selected&ids=' + encodeURIComponent(ids.join(','));
    }
  });
})();

(function() {
  // Pestañas en la vista de usuario
  var tab = null;
  if (document.body && document.body.dataset && document.body.dataset.userActiveTab) {
    tab = document.body.dataset.userActiveTab;
  } else if (typeof USER_ACTIVE_TAB !== 'undefined') {
    tab = USER_ACTIVE_TAB;
  }
  if (!tab) return;
  document.querySelectorAll('.user-view-tabs .tab').forEach(function(el) {
    var href = (el.getAttribute('href') || '').toString();
    if (href.indexOf('t=' + tab) !== -1) el.classList.add('active');
    else el.classList.remove('active');
  });
})();

(function () {
  // Búsqueda de organizaciones (user view)
  var input = document.getElementById('orgSearch');
  var suggestions = document.getElementById('orgSuggestions');
  if (!input || !suggestions) return;

  var lastController = null;
  input.addEventListener('input', function () {
    var query = (input.value || '').toString().trim();
    if (query.length < 2) {
      suggestions.replaceChildren();
      return;
    }

    if (lastController && typeof lastController.abort === 'function') {
      lastController.abort();
    }
    lastController = (typeof AbortController !== 'undefined') ? new AbortController() : null;

    var url = 'users.php?ajax=search_orgs&q=' + encodeURIComponent(query);
    fetch(url, lastController ? { signal: lastController.signal } : undefined)
      .then(function (response) { return response.json(); })
      .then(function (data) {
        suggestions.replaceChildren();
        if (!Array.isArray(data)) return;
        data.forEach(function (org) {
          var item = document.createElement('a');
          item.href = '#';
          item.className = 'list-group-item list-group-item-action';
          item.textContent = (org && org.name ? org.name : '').toString();
          item.addEventListener('click', function (e) {
            e.preventDefault();
            input.value = item.textContent;
            suggestions.replaceChildren();
          });
          suggestions.appendChild(item);
        });
      })
      .catch(function () {
        // Ignorar errores de abort / red
      });
  });
})();

