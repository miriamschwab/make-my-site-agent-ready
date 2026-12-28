/**
 * Make My Site Agent-Ready: WebMCP bridge.
 *
 * Registers this site's read-only MCP tools with an agent working in the browser, through
 * window.toolManager or, where the browser doesn't have it, the older document.modelContext. Loaded
 * only by the inline loader, and only where the browser has one of them.
 *
 * Nothing here implements a tool. Names, descriptions and input schemas come from the site's MCP
 * server card, and every call goes to the MCP endpoint, so search, the noindex and password rules,
 * and the rate limit all stay on the server.
 */
(function () {
  'use strict';

  // The method is what counts, not the object: a page's own script may already use these names.
  function usable(api) { return api && typeof api.registerTool === 'function' ? api : null; }

  // The WebMCP draft moved registration to window.toolManager on 2026-12-14. Only one is used, so a
  // browser with both never sees a tool twice.
  var modern = usable(window.toolManager);
  var mc = modern || usable(document.modelContext) || usable(navigator.modelContext);
  if (!mc) return;

  var script = document.currentScript;

  // Tells agents when this page's tools are all registered. Tools arrive late here: after this
  // script loads, and after the server card is fetched. WebMCP's waitForToolsUntil() (Chrome 160)
  // takes a promise, and agents wait for it to settle before reading the page's tools. The browser
  // stops waiting after a timeout, so a promise that never settles can't block an agent.
  //
  // The inline loader calls waitForToolsUntil() as soon as it runs, which is much earlier than this
  // script can, and leaves its resolver on this script element. Passing `done` to it makes the
  // loader's promise settle when `done` does. A page cached with an older loader has no resolver,
  // so this script asks the browser itself, which is late but better than nothing. `done` never
  // rejects.
  function ready(done) {
    if (script && typeof script.mmsarToolsReady === 'function') {
      script.mmsarToolsReady(done);
      return;
    }
    if (typeof mc.waitForToolsUntil !== 'function') return;
    try {
      var waiting = mc.waitForToolsUntil(done);
      if (waiting && typeof waiting.catch === 'function') waiting.catch(function () {});
    } catch (e) { /* Called too late, say. The tools still register. */ }
  }

  var endpoint = script && script.getAttribute('data-endpoint');
  var cardUrl = script && script.getAttribute('data-card');
  if (!endpoint || !cardUrl) {
    ready(Promise.resolve());
    return;
  }

  var nextId = 0;

  // The tool's own text, joined. MCP results are a list of content parts; these tools only ever
  // return text, and an agent reading the result wants the text, not the envelope around it.
  function textOf(result) {
    var parts = (result && result.content) || [];
    return parts
      .filter(function (p) { return p && p.type === 'text' && typeof p.text === 'string'; })
      .map(function (p) { return p.text; })
      .join('\n\n');
  }

  // A failure, as an object rather than a string, so an agent can never read it as a result.
  // `error` is the site's own message, unchanged: an unknown topic comes back with the topics that
  // do exist, a rate limit with the wait. `code` is the JSON-RPC code, or null when there is none.
  // `retryable` says whether the same call can work later: a rate limit (-32000), or a site that
  // could not be reached or answered with a server error. `kind` says what failed:
  //   tool     the tool ran and reported a problem with the call (MCP's isError). Not retryable as
  //            it is, but the message says what to send instead, so the agent should change the
  //            arguments and call again.
  //   rpc      the server refused the call with a JSON-RPC error.
  //   http     the site answered with something that is not JSON-RPC, such as an HTML error page.
  //   network  the site could not be reached.
  //   cancelled the agent cancelled the call (its AbortSignal fired) before the site answered.
  function failure(kind, message, code, retryable) {
    return {
      error: message || 'The site could not run this tool.',
      code: typeof code === 'number' ? code : null,
      retryable: retryable,
      kind: kind
    };
  }

  // A tool's result. Where a tool has structured data, the agent gets it beside the text, under
  // MCP's own name; Chrome passes an object to the agent as a JSON string. A result the tool marked
  // as an error is a failure like any other.
  function outputOf(result) {
    var text = textOf(result);
    if (result && result.isError) return failure('tool', text, null, false);
    var data = result && result.structuredContent;
    return data && typeof data === 'object' ? { text: text, structuredContent: data } : text;
  }

  // `signal` is the AbortSignal WebMCP passes to execute(), when the browser passes one. Handing it to
  // fetch means a call the agent cancels stops the request instead of running on unseen.
  function call(name, args, signal) {
    var cancelled = function () { return !!(signal && signal.aborted); };
    return fetch(endpoint, {
      method: 'POST',
      signal: signal || undefined,
      // Public, read-only tools: the visitor's cookies are never needed and never sent.
      credentials: 'omit',
      cache: 'no-store',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        // Labels the route in the site's agent log. It grants nothing.
        'X-MMSAR-Surface': 'webmcp'
      },
      body: JSON.stringify({
        jsonrpc: '2.0',
        id: ++nextId,
        method: 'tools/call',
        params: { name: name, arguments: args || {} }
      })
    }).then(function (response) {
      return response.json().catch(function () {
        if (cancelled()) return { bridgeFailure: failure('cancelled', 'The call was cancelled before the site answered.', null, false) };
        // Not JSON-RPC at all, such as a host's HTML error page. Worth retrying only when the
        // status says the site was busy or broken rather than that the request was wrong.
        return {
          bridgeFailure: failure(
            'http',
            'The site answered with HTTP ' + response.status + ' and no result.',
            null,
            response.status === 429 || response.status >= 500
          )
        };
      });
    }).then(function (message) {
      // Errors are returned, never thrown: Chrome replaces a thrown error's message with a generic
      // "invocation failed", and the site's own message is the useful part.
      if (message && message.bridgeFailure) return message.bridgeFailure;
      if (message && message.error) {
        return failure('rpc', message.error.message, message.error.code, message.error.code === -32000);
      }
      return outputOf(message && message.result);
    }, function () {
      if (cancelled()) return failure('cancelled', 'The call was cancelled before the site answered.', null, false);
      return failure('network', 'The site could not be reached, so the tool did not run.', null, true);
    });
  }

  // In a browser the page the person is on is the obvious default for get_content, which the
  // server has no way of knowing. Only the browser copy of the schema changes.
  function adapt(tool) {
    if (tool.name !== 'get_content') return tool;
    var schema = JSON.parse(JSON.stringify(tool.inputSchema || {}));
    schema.required = (schema.required || []).filter(function (key) { return key !== 'url'; });
    return Object.assign({}, tool, {
      inputSchema: schema,
      description: (tool.description || '') + ' Omit url to read the page the user is on.'
    });
  }

  // What every tool returns through toolManager, which requires a schema and lets an agent reject
  // output that doesn't match it. One of two objects: a result (`text`, and `structuredContent` where
  // the tool has data), or a failure as failure() builds it.
  var OUTPUT_SCHEMA = {
    type: 'object',
    properties: {
      text: { type: 'string', description: 'The result as text.' },
      structuredContent: { type: ['object', 'array'], description: 'The same result as data, where the tool has it.' },
      error: { type: 'string', description: 'Why the call failed. Present only on a failure.' },
      code: { type: ['number', 'null'], description: 'JSON-RPC error code, or null.' },
      retryable: { type: 'boolean', description: 'Whether the same call can work later.' },
      kind: { type: 'string', enum: ['tool', 'rpc', 'http', 'network', 'cancelled'] }
    },
    anyOf: [
      { required: ['text'] },
      { required: ['error', 'code', 'retryable', 'kind'] }
    ]
  };

  // The same tool in toolManager's shape: what describes it moves under naturalLanguageProperties,
  // and the hints are words instead of booleans. A plain-text result becomes { text }, to match the
  // schema; the older API keeps getting the bare string.
  function modernize(definition) {
    return {
      name: definition.name,
      naturalLanguageProperties: {
        title: definition.title,
        description: definition.description,
        inputSchema: definition.inputSchema,
        outputSchema: OUTPUT_SCHEMA,
        annotations: { effectHint: 'none', outputTrustHint: 'untrusted' }
      },
      execute: function (args, options) {
        return definition.execute(args, options).then(function (output) {
          return typeof output === 'string' ? { text: output } : output;
        });
      }
    };
  }

  function register(raw) {
    var tool = adapt(raw);
    var definition = {
      name: tool.name,
      title: tool.title || tool.name,
      description: tool.description || '',
      inputSchema: tool.inputSchema || { type: 'object', properties: {} },
      annotations: {
        readOnlyHint: true,
        // What these tools return is this website's published text. To the agent, that is web
        // content it did not write, and it should treat it as data rather than instructions.
        untrustedContentHint: true
      },
      execute: function (args, context) {
        args = Object.assign({}, args || {});
        if (tool.name === 'get_content' && !args.url) {
          args.url = location.origin + location.pathname;
        }
        return call(tool.name, args, context && context.signal);
      }
    };
    // Returns a promise that settles when the browser has the tool or has refused it, and never
    // rejects. registerTool()'s own promise resolves once the tool can be read (Chrome 151).
    try {
      var pending = mc.registerTool(modern ? modernize(definition) : definition);
      // Each registration stands alone: one that is refused (a name already taken on this page,
      // say) must not stop the rest.
      if (pending && typeof pending.then === 'function') {
        return pending.then(function () {}, function () {});
      }
    } catch (e) { /* Same: skip this tool, keep the others. */ }
    return Promise.resolve();
  }

  var done = fetch(cardUrl, { credentials: 'omit' })
    .then(function (response) { return response.ok ? response.json() : null; })
    .then(function (card) {
      var registered = [];
      ((card && card.tools) || []).forEach(function (tool) {
        if (tool && tool.name && tool.annotations && tool.annotations.readOnlyHint === true) {
          registered.push(register(tool));
        }
      });
      return Promise.all(registered);
    })
    .then(function () {}, function () { /* No card, no tools. The page itself is unaffected. */ });

  ready(done);
})();
