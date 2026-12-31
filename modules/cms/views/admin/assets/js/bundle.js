
// Require shim for browser CDN compatibility
window.require = window.require || function(mod) {
  if (mod === 'react') return window.React;
  if (mod === 'react-dom') return window.ReactDOM;
  return undefined;
};

// Process environment shim for Vue/Svelte compatibility
window.process = window.process || { env: { NODE_ENV: 'production' } };

// PPHLX Desktop App API Bridge
window.pphlx = window.pphlx || {};
window.pphlx.desktop = {
  openFileDialog: async function(options) {
    if (window.pphlxDesktopOpenFile) {
      return await window.pphlxDesktopOpenFile();
    }
    console.warn("pphlx.desktop.openFileDialog is only available in native desktop target.");
    return null;
  },
  saveFileDialog: async function(options) {
    if (window.pphlxDesktopSaveFile) {
      return await window.pphlxDesktopSaveFile();
    }
    console.warn("pphlx.desktop.saveFileDialog is only available in native desktop target.");
    return null;
  },
  showNotification: function(title, message) {
    if (window.pphlxDesktopShowNotification) {
      window.pphlxDesktopShowNotification(title, message);
    } else {
      alert(title + ": " + message);
    }
  },
  window: {
    minimize: function() {
      if (window.pphlxDesktopMinimize) {
        window.pphlxDesktopMinimize();
      } else {
        console.warn("window.minimize is only available in native desktop target.");
      }
    },
    maximize: function() {
      if (window.pphlxDesktopMaximize) {
        window.pphlxDesktopMaximize();
      } else {
        console.warn("window.maximize is only available in native desktop target.");
      }
    },
    close: function() {
      if (window.pphlxDesktopClose) {
        window.pphlxDesktopClose();
      } else {
        window.close();
      }
    }
  }
};
(function(){
    function initMilaguAdmin(){
      var toggle = document.getElementById('mlg-theme-toggle');
      if (toggle && !toggle.dataset.bound) {
        toggle.dataset.bound = '1';
        toggle.addEventListener('click', function(){
          var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
          if (isDark) { document.documentElement.removeAttribute('data-theme'); localStorage.setItem('mlg-theme','light'); }
          else { document.documentElement.setAttribute('data-theme','dark'); localStorage.setItem('mlg-theme','dark'); }
        });
      }
      var bd = document.getElementById('mlg-cmd-backdrop');
      var openBtn = document.getElementById('mlg-cmd-open');
      var inp = document.getElementById('mlg-cmd-input');
      var items = bd ? Array.from(bd.querySelectorAll('.mlg-cmd-item')) : [];
      function openCmd(){ if(!bd) return; bd.classList.add('open'); if(inp){ inp.value=''; items.forEach(function(el){el.style.display='flex';}); setTimeout(function(){inp.focus();},20); } }
      function closeCmd(){ if(bd) bd.classList.remove('open'); }
      if (openBtn && !openBtn.dataset.bound) { openBtn.dataset.bound = '1'; openBtn.addEventListener('click', openCmd); }
      if (bd && !bd.dataset.bound) { bd.dataset.bound = '1'; bd.addEventListener('click', function(e){ if(e.target===bd) closeCmd(); }); }
      if (inp && !inp.dataset.bound) { inp.dataset.bound = '1'; inp.addEventListener('input', function(){
        var q = inp.value.toLowerCase();
        items.forEach(function(el){ el.style.display = el.textContent.toLowerCase().includes(q) ? 'flex' : 'none'; });
      }); }
      if (!document.documentElement.dataset.mlgKeysBound) {
        document.documentElement.dataset.mlgKeysBound = '1';
        document.addEventListener('keydown', function(e){
          if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openCmd(); }
          if (e.key === 'Escape') closeCmd();
        });
        document.addEventListener('click', function(e){
          var dismiss = e.target.closest ? e.target.closest('[data-dismiss="flash"]') : null;
          if (dismiss && dismiss.parentElement) { dismiss.parentElement.remove(); return; }
          var copyBtn = e.target.closest ? e.target.closest('[data-copy-url]') : null;
          if (copyBtn && navigator.clipboard) {
            navigator.clipboard.writeText(copyBtn.getAttribute('data-copy-url') || '');
            copyBtn.textContent = 'Copied!';
          }
        });
        document.addEventListener('submit', function(e){
          var form = e.target;
          var msg = form && form.getAttribute ? form.getAttribute('data-confirm') : null;
          if (msg && !window.confirm(msg)) { e.preventDefault(); }
        });
      }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initMilaguAdmin);
    else initMilaguAdmin();
  })();

// PPHLX Islands Runtime
document.addEventListener("DOMContentLoaded", () => {
  document.querySelectorAll(".pphlx-island").forEach(island => {
    const compName = island.getAttribute("data-component");
    const framework = island.getAttribute("data-framework") || "";
    const islandId = island.id;
    const props = window.pphlxProps ? window.pphlxProps[islandId] : {};
    
    let ComponentModule = window[compName];
    if (!ComponentModule && window.PphlxViteComponents && window.PphlxViteComponents[compName]) {
      ComponentModule = window.PphlxViteComponents[compName];
    }
    if (ComponentModule) {
      const Component = ComponentModule.default || ComponentModule;
      
      if (framework === "react" && window.ReactDOM && window.ReactDOM.createRoot) {
        // React 18+ Mount
        const root = window.ReactDOM.createRoot(island);
        root.render(window.React.createElement(Component, props));
      } else if (framework === "vue" && window.Vue && window.Vue.createApp) {
        // Vue 3 Mount
        window.Vue.createApp(Component, props).mount(island);
      } else if (framework === "svelte") {
        // Support Svelte 4 classes and Svelte 5 functions
        if (Component.prototype && Component.prototype.$destroy) {
          new Component({ target: island, props: props });
        } else if (window.Svelte && window.Svelte.mount) {
          window.Svelte.mount(Component, { target: island, props: props });
        } else if (typeof Component === "function") {
          Component(island, props);
        }
      } else if (framework === "solid" && window.SolidJS && window.SolidJS.render) {
        // SolidJS Mount
        window.SolidJS.render(() => Component(props), island);
      } else if (framework === "preact" && window.preact && window.preact.render) {
        // Preact Mount
        window.preact.render(window.preact.h(Component, props), island);
      } else if (Component.render) {
        Component.render(island, props);
      } else {
        // Backwards compatibility fallback if data-framework not set
        if (window.ReactDOM && window.ReactDOM.createRoot) {
          const root = window.ReactDOM.createRoot(island);
          root.render(window.React.createElement(Component, props));
        } else if (window.Vue && window.Vue.createApp) {
          window.Vue.createApp(Component, props).mount(island);
        } else if (typeof Component === "function") {
          if (Component.prototype && Component.prototype.$destroy) {
            new Component({ target: island, props: props });
          } else if (window.Svelte && window.Svelte.mount) {
            window.Svelte.mount(Component, { target: island, props: props });
          } else {
            Component(island, props);
          }
        } else {
          console.warn("No runtime renderer found for component " + compName);
        }
      }
    } else {
      console.error("Component " + compName + " not found in window scope.");
    }
  });
});

