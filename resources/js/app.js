import './bootstrap';
console.log("Sidebar JS loaded");

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.nav-toggle').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();

      const group = btn.closest('.nav-group');
      if (!group) return;

      group.classList.toggle('open');
    });
  });
});
