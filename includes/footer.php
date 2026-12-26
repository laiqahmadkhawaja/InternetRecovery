<?php
/**
 * Shared HTML Footer & Scripts
 */
declare(strict_types=1);
?>
    </main>
  </div>
</div>

<?php require __DIR__ . '/mobile_nav.php'; ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<script src="<?= e(url('assets/js/offline-db.js')) ?>"></script>
</body>
</html>
