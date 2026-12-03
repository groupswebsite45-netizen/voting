        </main>

        <div class="print-credit">Developed by Najiib and Farah</div>

        <footer class="app-footer no-print">
            <div class="footer-col footer-left">
                <strong>&copy; <?= date('Y') ?> <?= e($schoolName) ?></strong>
                <span>Voting Management System</span>
            </div>
            <div class="footer-col footer-center">
                <span>Version 1.0.0</span>
                <span>Developed By <strong>SCIENCE-BATCH04</strong></span>
            </div>
            <div class="footer-col footer-right">
                <span class="footer-status"><span class="status-dot"></span> System Status: <strong>Online</strong></span>
                <span>Last Backup: <strong><?= e(getSetting($pdo, 'last_backup', 'Today 08:30 AM')) ?></strong></span>
                <a href="mailto:<?= e(getSetting($pdo, 'support_email', '')) ?>"><?= e(getSetting($pdo, 'support_email', '')) ?></a>
            </div>
        </footer>
    </div>
</div>

<!-- Shared confirm modal -->
<div class="modal fade" id="confirmModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-exclamation-triangle text-warning"></i> Please Confirm</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="confirmModalBody">Are you sure?</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmModalBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/lucide@0.469.0/dist/umd/lucide.min.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/app.js?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
<?php if (!empty($extraScripts)) echo $extraScripts; ?>
</body>
</html>
