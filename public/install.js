(function () {
  var envSel = document.querySelector('select[name="app_env"]');
  var drv = document.getElementById('db_driver');
  var remote = document.getElementById('remote-db-fields');
  var pgTls = document.getElementById('pg-tls-wrap');
  var note = document.getElementById('sqlite-note');
  var port = document.getElementById('db_port');
  if (!envSel || !drv || !remote || !pgTls || !note || !port) return;
  function sync() {
    var v = drv.value;
    remote.style.display = (v === 'sqlite') ? 'none' : 'block';
    note.style.display = (v === 'sqlite') ? 'block' : 'none';
    pgTls.style.display = (v === 'pgsql') ? 'block' : 'none';
    if (v === 'pgsql' && port.value === '3306') port.value = '5432';
    if (v === 'mysql' && port.value === '5432') port.value = '3306';
  }
  envSel.addEventListener('change', function () {
    if (envSel.value === 'dev') drv.value = 'sqlite';
    else if (envSel.value === 'production' && drv.value === 'sqlite') drv.value = 'mysql';
    sync();
  });
  drv.addEventListener('change', sync);
  sync();
})();
