  </div><!-- /sg-content -->
</div><!-- /sg-main -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/app.js"></script>
<script>
  function toggleSidebar() {
    document.getElementById('sg-sidebar').classList.toggle('open');
  }
  window.addEventListener('offline', () => { document.getElementById('offline-banner').style.display='block'; });
  window.addEventListener('online',  () => { document.getElementById('offline-banner').style.display='none'; });
</script>
</body>
</html>
