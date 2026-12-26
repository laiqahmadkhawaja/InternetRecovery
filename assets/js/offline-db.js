/**
 * IRMS IndexedDB Offline Storage & Sync Queue
 * Stores:
 *  - customers: cached customer records for offline search
 *  - sync_queue: pending, synced, and failed operations with unique client_uuid
 */
(function () {
  'use strict';

  const DB_NAME = 'irms_offline_db';
  const DB_VERSION = 1;

  function openDB() {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(DB_NAME, DB_VERSION);
      req.onupgradeneeded = (e) => {
        const db = e.target.result;
        if (!db.objectStoreNames.contains('customers')) {
          db.createObjectStore('customers', { keyPath: 'id' });
        }
        if (!db.objectStoreNames.contains('sync_queue')) {
          const qs = db.createObjectStore('sync_queue', { keyPath: 'client_uuid' });
          qs.createIndex('status', 'status', { unique: false });
        }
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }

  function generateUUID() {
    if (window.crypto && crypto.randomUUID) {
      return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
      const r = (Math.random() * 16) | 0;
      return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
    });
  }

  async function cacheCustomers(customers) {
    if (!Array.isArray(customers) || customers.length === 0) return;
    const db = await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('customers', 'readwrite');
      const store = tx.objectStore('customers');
      customers.forEach((c) => store.put(c));
      tx.oncomplete = () => resolve();
      tx.onerror = () => reject(tx.error);
    });
  }

  async function searchCachedCustomers(query) {
    const db = await openDB();
    const q = (query || '').trim().toLowerCase();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('customers', 'readonly');
      const req = tx.objectStore('customers').getAll();
      req.onsuccess = () => {
        const all = req.result || [];
        if (!q) {
          resolve(all.slice(0, 30));
          return;
        }
        const filtered = all.filter((c) =>
          (c.full_name || '').toLowerCase().includes(q) ||
          (c.phone || '').toLowerCase().includes(q) ||
          (c.account_no || '').toLowerCase().includes(q)
        );
        resolve(filtered.slice(0, 30));
      };
      req.onerror = () => reject(req.error);
    });
  }

  async function enqueueOperation(operationType, payload) {
    const db = await openDB();
    const clientUuid = payload.client_uuid || generateUUID();
    const item = {
      client_uuid: clientUuid,
      operation_type: operationType,
      payload: Object.assign({}, payload, { client_uuid: clientUuid }),
      status: 'pending',
      error_message: null,
      receipt_no: null,
      created_at: new Date().toISOString(),
      synced_at: null,
    };
    return new Promise((resolve, reject) => {
      const tx = db.transaction('sync_queue', 'readwrite');
      tx.objectStore('sync_queue').put(item);
      tx.oncomplete = () => resolve(item);
      tx.onerror = () => reject(tx.error);
    });
  }

  async function getQueueItems(statusFilter = null) {
    const db = await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('sync_queue', 'readonly');
      const store = tx.objectStore('sync_queue');
      const req = store.getAll();
      req.onsuccess = () => {
        let items = req.result || [];
        if (statusFilter) {
          items = items.filter((i) => i.status === statusFilter);
        }
        items.sort((a, b) => (b.created_at || '').localeCompare(a.created_at || ''));
        resolve(items);
      };
      req.onerror = () => reject(req.error);
    });
  }

  async function updateQueueItem(clientUuid, patch) {
    const db = await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('sync_queue', 'readwrite');
      const store = tx.objectStore('sync_queue');
      const getReq = store.get(clientUuid);
      getReq.onsuccess = () => {
        const item = getReq.result;
        if (!item) {
          resolve(null);
          return;
        }
        Object.assign(item, patch);
        store.put(item);
      };
      tx.oncomplete = () => resolve();
      tx.onerror = () => reject(tx.error);
    });
  }

  async function syncPending() {
    if (!navigator.onLine) {
      return { synced: 0, failed: 0, offline: true };
    }
    const items = await getQueueItems();
    const toSync = items.filter((i) => i.status === 'pending' || i.status === 'failed');
    if (toSync.length === 0) {
      return { synced: 0, failed: 0 };
    }

    const res = await window.irmsFetch('api/sync.php', {
      method: 'POST',
      body: {
        operations: toSync.map((i) => ({
          client_uuid: i.client_uuid,
          operation_type: i.operation_type,
          payload: i.payload,
        })),
      },
    });

    let synced = 0;
    let failed = 0;
    for (const r of res.results || []) {
      if (r.status === 'synced' || r.status === 'duplicate') {
        await updateQueueItem(r.client_uuid, {
          status: 'synced',
          error_message: null,
          receipt_no: r.receipt_no || null,
          synced_at: new Date().toISOString(),
        });
        synced++;
      } else {
        await updateQueueItem(r.client_uuid, {
          status: 'failed',
          error_message: r.error || 'Sync failed',
        });
        failed++;
      }
    }
    updatePendingBadges();
    return { synced, failed };
  }

  async function updatePendingBadges() {
    try {
      const items = await getQueueItems();
      const pendingCount = items.filter((i) => i.status === 'pending' || i.status === 'failed').length;
      document.querySelectorAll('[data-sync-badge]').forEach((el) => {
        el.textContent = pendingCount;
        el.classList.toggle('d-none', pendingCount === 0);
      });
    } catch (_) {}
  }

  window.addEventListener('online', () => {
    syncPending().catch(() => {});
  });
  document.addEventListener('DOMContentLoaded', updatePendingBadges);

  window.irmsOffline = {
    generateUUID,
    cacheCustomers,
    searchCachedCustomers,
    enqueueOperation,
    getQueueItems,
    updateQueueItem,
    syncPending,
    updatePendingBadges,
  };
})();
