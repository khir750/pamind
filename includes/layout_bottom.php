    </div><!-- /page-content -->
  </div><!-- /main -->
</div><!-- /layout -->

<script>
let collapsed = false;

function toggleSidebar() {
  const sidebar = document.getElementById('sidebar');
  const isMobile = window.innerWidth <= 768;
  if (isMobile) {
    sidebar.classList.toggle('mobile-open');
  } else {
    collapsed = !collapsed;
    sidebar.classList.toggle('collapsed', collapsed);
  }
}

// Close mobile sidebar on outside click
document.addEventListener('click', e => {
  const sidebar = document.getElementById('sidebar');
  if (window.innerWidth <= 768 && sidebar.classList.contains('mobile-open')) {
    if (!sidebar.contains(e.target) && !e.target.closest('.toggle-btn')) {
      sidebar.classList.remove('mobile-open');
    }
  }
});

// Animate stat numbers
document.querySelectorAll('.stat-value[data-count]').forEach(el => {
  const target = parseFloat(el.dataset.count);
  const isFloat = String(el.dataset.count).includes('.');
  let current = 0;
  const step = target / 50;
  const timer = setInterval(() => {
    current = Math.min(current + step, target);
    el.textContent = isFloat ? current.toFixed(1) : Math.round(current);
    if (current >= target) clearInterval(timer);
  }, 20);
});
</script>
</body>
</html>
