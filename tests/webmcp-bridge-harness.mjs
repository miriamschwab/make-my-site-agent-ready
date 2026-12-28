// Runs assets/webmcp.js as a browser would, with a fake document.modelContext and a fake fetch,
// then calls one registered tool and prints what the bridge returned, as JSON.
//
// Input on stdin: { "endpoint": { "reject": true } | { "status": 200, "body": <object> | <string> } }
// A string body is sent as non-JSON text. Used by tests/WebMcpErrorsTest.php.
//
// Or, to check how the bridge tells agents its tools are ready (tests/WebMcpReadyTest.php):
// { "ready": "loader" | "browser" | "none", "card": "ok" | "missing" | "unreachable" }
// "loader": the inline loader left a resolver on the script element. "browser": no resolver, and
// document.modelContext has waitForToolsUntil(). "none": neither. Prints what was waited on and the
// order in which tools became available and the promise settled.
//
// Any scenario may add "api": "modelContext" (the default), "toolManager", "both", or "decoy" (a page
// global named toolManager without registerTool(), beside modelContext). "describe": true prints the
// definitions each API received instead of calling a tool (tests/WebMcpToolManagerTest.php).
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const scenario = JSON.parse(readFileSync(0, 'utf8'));
const source = readFileSync(fileURLToPath(new URL('../assets/webmcp.js', import.meta.url)), 'utf8');

const api = scenario.api || 'modelContext';
const received = { toolManager: [], modelContext: [] };
const tools = [];
const events = [];
const waits = [];
const card = {
  tools: [{
    name: 'list_content',
    description: 'List content.',
    inputSchema: { type: 'object', properties: { topic: { type: 'string' } } },
    annotations: { readOnlyHint: true }
  }, {
    name: 'get_content',
    description: 'Read a page.',
    inputSchema: { type: 'object', properties: { url: { type: 'string' } }, required: ['url'] },
    annotations: { readOnlyHint: true }
  }]
};

// A tool becomes readable a few turns after registerTool() is called, as it does in Chrome, where
// the promise resolves once other documents can see the tool.
function registerTool(definition) {
  tools.push(definition);
  return new Promise((resolve) => {
    setImmediate(() => setImmediate(() => { events.push('available:' + definition.name); resolve(); }));
  });
}

const makeApi = (name) => {
  const object = { registerTool: (definition) => { received[name].push(definition); return registerTool(definition); } };
  if (scenario.ready === 'browser') {
    object.waitForToolsUntil = (promise) => { waits.push({ via: 'browser', promise }); };
  }
  return object;
};
const modelContext = api === 'toolManager' ? undefined : makeApi('modelContext');
const toolManager = api === 'decoy' ? { tools: [] } : (api === 'modelContext' ? undefined : makeApi('toolManager'));
const currentScript = { getAttribute: (key) => ({ 'data-endpoint': '/mcp', 'data-card': '/card' }[key] || null) };
if (scenario.ready === 'loader') {
  currentScript.mmsarToolsReady = (promise) => { waits.push({ via: 'loader', promise }); };
}

function reply(status, body) {
  const text = typeof body === 'string' ? body : JSON.stringify(body);
  return { ok: status >= 200 && status < 300, status, json: async () => JSON.parse(text) };
}

// The agent's AbortSignal, handed to execute(). An `abort` scenario cancels the call mid-fetch, and
// only once the bridge has passed this very signal to fetch: if it did not, the call fails as a
// network error instead and the test sees the wrong kind.
const controller = new AbortController();

const context = {
  window: { toolManager },
  document: {
    modelContext,
    currentScript
  },
  navigator: {},
  location: { origin: 'https://example.test', pathname: '/' },
  fetch: async (url, init) => {
    if (url === '/card') {
      if (scenario.card === 'unreachable') throw new TypeError('Failed to fetch');
      return scenario.card === 'missing' ? reply(404, '<html>Not found</html>') : reply(200, card);
    }
    if (scenario.endpoint.reject) throw new TypeError('Failed to fetch');
    if (scenario.endpoint.abort) {
      if (!init || init.signal !== controller.signal) throw new TypeError('Failed to fetch');
      controller.abort();
      const error = new Error('The operation was aborted.');
      error.name = 'AbortError';
      throw error;
    }
    return reply(scenario.endpoint.status, scenario.endpoint.body);
  },
  JSON, Object, Promise, TypeError
};

vm.runInNewContext(source, context);

if (scenario.ready) {
  // Whatever was handed over must settle by itself; a bridge that never settles it fails here
  // rather than hanging, as the browser's own timeout would make it.
  const outcome = await Promise.race([
    waits.length ? waits[0].promise.then(() => 'settled', () => 'rejected') : Promise.resolve('nothing'),
    new Promise((r) => setTimeout(() => r('timeout'), 2000))
  ]);
  events.push(outcome);
  process.stdout.write(JSON.stringify({ waits: waits.map((w) => w.via), events }));
  process.exit(0);
}

for (let i = 0; i < 20 && !tools.length; i++) await new Promise((r) => setImmediate(r));
if (!tools.length) {
  process.stdout.write(JSON.stringify({ harness: 'no tool registered' }));
} else if (scenario.describe) {
  process.stdout.write(JSON.stringify(received));
} else {
  const result = await tools[0].execute({ topic: 'x' }, { signal: controller.signal });
  process.stdout.write(JSON.stringify({ result }));
}
