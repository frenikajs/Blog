<script>
(function () {
  var toggle  = document.querySelector('[data-sidebar-toggle]');
  var sidebar = document.getElementById('admin-sidebar');
  var overlay = document.querySelector('[data-sidebar-overlay]');
  if (!toggle || !sidebar) return;

  function open() {
    sidebar.classList.add('open');
    if (overlay) { overlay.hidden = false; overlay.classList.add('show'); }
    toggle.setAttribute('aria-expanded', 'true');
  }
  function close() {
    sidebar.classList.remove('open');
    if (overlay) { overlay.classList.remove('show'); overlay.hidden = true; }
    toggle.setAttribute('aria-expanded', 'false');
  }
  toggle.addEventListener('click', function () {
    sidebar.classList.contains('open') ? close() : open();
  });
  if (overlay) overlay.addEventListener('click', close);
  // Close after tapping a nav link on mobile.
  sidebar.querySelectorAll('a').forEach(function (a) {
    a.addEventListener('click', close);
  });
})();
</script>
<?php if (!empty($adminFootScripts)) echo $adminFootScripts; ?>
</body>
</html>
