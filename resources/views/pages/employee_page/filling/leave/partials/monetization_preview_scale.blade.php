<script>
(() => {
  const root = document.documentElement;
  const fitPaperToViewport = () => {
    const availableWidth = Math.max(0, root.clientWidth - 32);
    const scale = Math.min(1, availableWidth / (8.5 * 96));
    root.style.setProperty('--monetization-paper-scale', String(scale));
  };

  fitPaperToViewport();
  window.addEventListener('resize', fitPaperToViewport, { passive: true });
})();
</script>
