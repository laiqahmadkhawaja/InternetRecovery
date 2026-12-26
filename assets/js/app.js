/**
 * IRMS Core Client Script
 * - PWA Service Worker Registration
 * - Online/Offline Status Indicator
 * - CSRF-safe Fetch Helper
 * - Mobile Sidebar Toggle
 */

(function () {
  'use strict';

  const baseMeta = document.querySelector('meta[name="irms-base-url"]');
  const BASE_URL = baseMeta ? baseMeta.getAttribute('content') : '';

  // Register Service Worker
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register(BASE_URL + '/sw.js', { scope: BASE_URL + '/' })
        .catch((err) => console.warn('SW registration failed:', err));
    });
  }

  // Online/Offline UI Indicator (uses Android ConnectivityManager inside APK)
  function isActuallyOnline() {
    if (window.IRMSAndroid && typeof window.IRMSAndroid.isNetworkConnected === 'function') {
      return Boolean(window.IRMSAndroid.isNetworkConnected());
    }
    return navigator.onLine;
  }

  function updateNetworkStatus() {
    const pills = document.querySelectorAll('[data-network-pill]');
    const isOnline = isActuallyOnline();
    pills.forEach((pill) => {
      pill.classList.toggle('offline', !isOnline);
      const label = pill.querySelector('[data-network-label]');
      if (label) {
        label.textContent = isOnline ? 'Online' : 'Offline';
      }
    });
  }

  window.addEventListener('online', updateNetworkStatus);
  window.addEventListener('offline', updateNetworkStatus);
  document.addEventListener('DOMContentLoaded', () => {
    updateNetworkStatus();
    setInterval(updateNetworkStatus, 4000);
  });

  // Mobile Sidebar Drawer
  document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn = document.getElementById('irmsSidebarToggle');
    const sidebar = document.getElementById('irmsSidebar');
    const backdrop = document.getElementById('irmsSidebarBackdrop');

    if (toggleBtn && sidebar) {
      const closeSidebar = () => {
        sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.add('d-none');
      };
      toggleBtn.addEventListener('click', () => {
        const isOpen = sidebar.classList.toggle('open');
        if (backdrop) backdrop.classList.toggle('d-none', !isOpen);
      });
      if (backdrop) {
        backdrop.addEventListener('click', closeSidebar);
      }
    }
  });

  // Auto-initialize DataTables on any .irms-datatable
  document.addEventListener('DOMContentLoaded', () => {
    if (window.jQuery && window.jQuery.fn && window.jQuery.fn.DataTable) {
      window.jQuery('.irms-datatable').each(function () {
        if (!window.jQuery.fn.DataTable.isDataTable(this)) {
          window.jQuery(this).DataTable({
            pageLength: 25,
            order: [],
            language: {
              search: '',
              searchPlaceholder: 'Quick search...',
            },
          });
        }
      });
    }
  });

  // Global Print helper (Android WebView PrintManager + Browser window.print)
  window.irmsPrint = function () {
    if (window.IRMSAndroid && typeof window.IRMSAndroid.printPage === 'function') {
      window.IRMSAndroid.printPage();
    } else {
      window.print();
    }
  };

  // Global Excel/CSV Table Export helper
  window.irmsExportCsv = function (tableSelector, filename) {
    const table = document.querySelector(tableSelector);
    if (!table) return;
    const rows = Array.from(table.querySelectorAll('tr'));
    const csv = rows.map((tr) => {
      const cells = Array.from(tr.querySelectorAll('th, td')).filter((el) => !el.classList.contains('no-print'));
      return cells.map((el) => {
        const text = (el.innerText || '').replace(/\s+/g, ' ').trim().replace(/"/g, '""');
        return `"${text}"`;
      }).join(',');
    }).join('\r\n');

    const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename || 'export.csv';
    a.click();
    URL.revokeObjectURL(url);
  };

  // Global CSRF-aware Fetch helper
  window.irmsFetch = async function (path, options = {}) {
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    const headers = Object.assign(
      {
        'Accept': 'application/json',
        'X-CSRF-Token': csrfToken,
      },
      options.headers || {}
    );

    if (options.body && !(options.body instanceof FormData) && !headers['Content-Type']) {
      headers['Content-Type'] = 'application/json';
      if (typeof options.body !== 'string') {
        options.body = JSON.stringify(options.body);
      }
    }

    const url = path.startsWith('http') || path.startsWith('/') ? path : (BASE_URL + '/' + path);
    const res = await fetch(url, Object.assign({}, options, { headers }));
    const data = await res.json().catch(() => ({ ok: false, error: 'Invalid server response' }));
    if (!res.ok) {
      throw new Error(data.error || `HTTP ${res.status}`);
    }
    return data;
  };
})();
