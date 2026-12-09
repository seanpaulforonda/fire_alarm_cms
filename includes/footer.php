        </main>
    </div>
</div>

<div id="cms-toast-region" class="cms-toast-region no-print" aria-live="polite" aria-atomic="true"></div>

<script src="assets/vendor/bootstrap.bundle.min.js"></script>
<script src="assets/vendor/chart.umd.min.js"></script>
<script src="assets/js/app.js"></script>
<?php if (isset($extraScripts) && is_string($extraScripts) && $extraScripts !== ''): ?>
<?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
