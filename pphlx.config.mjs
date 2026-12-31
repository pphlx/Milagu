// Root PPHLX Configuration for Milagu
// Runs BOTH live .pphx -> .php compilation AND the full PHP backend on ONE port (:6321).
export default {
  srcDir: 'modules/cms/admin-src/src',
  outDir: 'modules/cms/views/admin',
  generator: false,
  output: {
    target: 'php'
  }
};
