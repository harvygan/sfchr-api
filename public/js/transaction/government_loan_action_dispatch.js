(() => {
  const actions = [
    ['view', 'view'],
    ['process', 'process'],
    ['reject', 'reject'],
  ];

  window.GovernmentLoanActionDispatch = {
    fromTarget(target, container) {
      if (!target || typeof target.closest !== 'function') return null;

      const element = target.closest('[data-view], [data-process], [data-reject]');
      if (!element || (container && !container.contains(element))) return null;

      for (const [type, key] of actions) {
        if (element.dataset[key] !== undefined) {
          const id = String(element.dataset[key] ?? '').trim();
          return { element, type, id: id || null };
        }
      }

      return null;
    },
  };
})();
