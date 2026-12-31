(function () {
  try {
    if (localStorage.getItem('mlg-theme') === 'dark') {
      document.documentElement.setAttribute('data-theme', 'dark');
    }
  } catch (e) {}
})();
