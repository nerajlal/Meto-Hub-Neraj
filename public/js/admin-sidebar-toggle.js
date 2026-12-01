function setSidebarOpen(open) {
    const sidebar = document.getElementById('adminSidebar');
    if (!sidebar) return;
    sidebar.classList.toggle('d-none', !open);
    sidebar.classList.toggle('d-flex', open);
    document.querySelectorAll('[data-mobile-menu-toggle]').forEach(btn => {
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
}

function toggleSidebar() {
    const sidebar = document.getElementById('adminSidebar');
    if (!sidebar) return;
    setSidebarOpen(sidebar.classList.contains('d-none'));
}

document.addEventListener('click', function (event) {
    if (window.innerWidth >= 768) return;
    const sidebar = document.getElementById('adminSidebar');
    if (!sidebar || sidebar.classList.contains('d-none')) return;
    if (sidebar.contains(event.target)) return;
    if (event.target.closest('[onclick*="toggleSidebar"], [data-mobile-menu-toggle]')) return;
    setSidebarOpen(false);
});

document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape' || window.innerWidth >= 768) return;
    const sidebar = document.getElementById('adminSidebar');
    if (sidebar && !sidebar.classList.contains('d-none')) {
        setSidebarOpen(false);
    }
});
