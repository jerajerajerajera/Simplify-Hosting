// "Changes made" without Simplify (P-38, V57; resources/views/partials/unsaved.blade.php): the bar's own logic, read
// from the partial and run in Node with a small stand-in for Livewire, no panel and no browser. It checks that a
// change shows the bar, a save takes it away (also one with errors keeps it), leaving through a menu click
// (wire:navigate) or closing the tab asks first, Discard then goes on, and that with Simplify installed the partial
// does nothing (Simplify draws its own bar). Usage: node tests/unsaved-standalone.cjs
const fs = require('fs');
const path = require('path');
const blade = fs.readFileSync(path.join(__dirname, '../resources/views/partials/unsaved.blade.php'), 'utf8');
let failed = 0;
const check = (label, ok, detail) => {
  if (!ok) failed++;
  console.log(`${ok ? 'PASS' : 'FAIL'} ${label}${ok ? '' : ': ' + JSON.stringify(detail)}`);
};
const start = blade.indexOf('x-data="{');
const expr = blade.slice(start + 'x-data="'.length, blade.indexOf('}">', start) + 1)
  .replace(/@js\(\$watch \?\? 'data'\)/g, "'data'")
  .replace(/@js\(\$save \?\? 'save'\)/g, "'save'");
check('the partial watches what it is given and calls its save method', /@js\(\$watch \?\? 'data'\)/.test(blade) && /@js\(\$save \?\? 'save'\)/.test(blade));
check('it stays hidden with Simplify installed', /x-show="!window\.SimplifyUnsaved && \(changed\(\) \|\| asking\)"/.test(blade));

const run = async (withCore) => {
  const listeners = {}, docListeners = {}, hooks = [];
  const state = { data: { motd: 'Hello', max: 20 } };
  const calls = [];
  const navigated = [];
  let reloaded = 0;
  const wire = { $id: 'c1', $get: (name) => JSON.parse(JSON.stringify(state[name])), call: (method) => calls.push(method) };
  const sandbox = {
    window: withCore ? { SimplifyUnsaved: {} } : {},
    addEventListener: (type, fn) => (listeners[type] = fn),
    document: { addEventListener: (type, fn) => (docListeners[type] = fn) },
    location: { reload: () => reloaded++ },
    Livewire: { hook: (name, fn) => hooks.push(fn), navigate: (url) => navigated.push(url) },
    setTimeout: (fn) => fn(),
  };
  const make = new Function('$wire', ...Object.keys(sandbox), `return (${expr});`);
  const bar = make(wire, ...Object.values(sandbox));
  bar.$el = { isConnected: true };
  bar.init();
  const commit = (method, errors = {}) => hooks.forEach((hook) => hook({ component: { id: 'c1', snapshot: { memo: { errors } } }, commit: { calls: [{ method, params: [] }] }, succeed: (fn) => fn() }));
  const navigate = (url) => { let stopped = false; docListeners['livewire:navigate']?.({ detail: { url }, preventDefault: () => (stopped = true) }); return stopped; };
  const unload = () => { let stopped = false; listeners.beforeunload?.({ preventDefault: () => (stopped = true) }); return stopped; };
  const fire = (type) => listeners[type]?.();
  return { fire, bar, state, calls, navigated, commit, navigate, unload, reloaded: () => reloaded, shown: () => !sandbox.window.SimplifyUnsaved && (bar.changed() || bar.asking) };
};

(async () => {
  const t = await run(false);
  check('nothing changed: no bar', !t.shown());
  t.state.data.motd = 'Welcome';
  check('a change shows Changes made', t.shown() && !t.bar.asking);
  check('closing the tab with changes asks the browser\'s question', t.unload());
  check('a menu click with changes is stopped and asks', t.navigate('/next') && t.bar.asking && t.navigated.length === 0);
  t.bar.stay();
  check('Cancel stays, with the change', !t.bar.asking && t.shown() && t.navigated.length === 0);
  t.bar.keep();
  check('Save calls the save method', t.calls.join() === 'save');
  t.commit('save', { motd: ['too long'] });
  check('a save with errors keeps the bar', t.shown());
  t.commit('save');
  check('a save without errors takes the bar away', !t.shown() && !t.unload());
  t.state.data.max = 30;
  t.navigate('/next');
  t.bar.discard();
  check('Discard in the question goes on', t.navigated.join() === '/next');
  const r = await run(false);
  r.state.data.max = 5;
  r.bar.discard();
  check('Discard in the bar loads the page again', r.reloaded() === 1);
  const s = await run(false);
  s.state.data.max = 5;
  s.navigate('/next');
  s.bar.keep();
  s.commit('save');
  check('Save in the question saves, then goes on', s.navigated.join() === '/next');
  const done = await run(false);
  done.state.data.max = 5;
  done.fire('simplify-unsaved-done');
  check('after "done" (Server Maker after Create) leaving asks nothing', !done.unload() && !done.navigate('/server'));
  const core = await run(true);
  core.state.data.max = 5;
  check('with Simplify installed the partial shows and asks nothing', !core.shown() && !core.unload() && !core.navigate('/next'));
  if (failed) { console.log(`${failed} failed`); process.exit(1); }
  console.log('PASS Changes made without Simplify');
})();
