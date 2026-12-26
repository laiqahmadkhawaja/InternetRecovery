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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
<script src="<?= e(url('assets/js/offline-db.js')) ?>"></script>
</body>
</html>
