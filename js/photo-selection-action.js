(function(window, document) {
  function getIds(ids) {
    if (ids && ids.length) return ids;
    if (window.PhotoSelection && window.PhotoSelection.getIds) return window.PhotoSelection.getIds();
    return [];
  }

  function openSelection(ids) {
    ids = getIds(ids);
    if (!ids.length) return false;
    if (!window.PedraAI || typeof window.PedraAI.openSelection !== 'function') return false;
    return window.PedraAI.openSelection(ids) !== false;
  }

  function registerAction() {
    if (!window.PhotoSelection || !window.PhotoSelection.registerAction) return;
    window.PhotoSelection.registerAction({
      id: 'pedra_ai',
      label: 'Pedra AI',
      icon: 'bolt',
      handler: function(ids) {
        return openSelection(ids);
      }
    });
  }

  registerAction();
  document.addEventListener('photo-selection:ready', registerAction);
})(window, document);
