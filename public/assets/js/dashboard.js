document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('sidebar');
    const navToggle = document.getElementById('navToggle');
  
    // Toggle sidebar
    navToggle.addEventListener('click', function () {
      sidebar.classList.toggle('collapsed');
    });
  
    // Handle dropdown menus
    const dropdowns = document.querySelectorAll('.nav-dropdown');
  
    dropdowns.forEach((dropdown) => {
      const dropdownBtn = dropdown.querySelector('.has-dropdown');
  
      // Toggle dropdown on click
      dropdownBtn.addEventListener('click', function (e) {
        e.preventDefault(); // Prevent default link behavior
  
        // Close other dropdowns
        dropdowns.forEach((d) => {
          if (d !== dropdown) d.classList.remove('show');
        });
  
        // Toggle current dropdown
        dropdown.classList.toggle('show');
      });
    });
  
    // Close dropdowns when clicking outside
    document.addEventListener('click', function (e) {
      if (!e.target.closest('.nav-dropdown')) {
        dropdowns.forEach((d) => d.classList.remove('show'));
      }
    });
  
    // Handle active state for navigation
    const currentPage = window.location.pathname.split('/').pop() || 'dashboard.php';
    const navLinks = document.querySelectorAll('.nav-menu a');
  
    navLinks.forEach((link) => {
      const href = link.getAttribute('href');
      if (href === currentPage) {
        link.classList.add('active');
        // If link is in dropdown, make parent active too
        const parentDropdown = link.closest('.nav-dropdown');
        if (parentDropdown) {
          parentDropdown.querySelector('.has-dropdown').classList.add('active');
        }
      }
    });
  });
  