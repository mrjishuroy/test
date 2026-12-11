<?php
/*
 * DrugSetu API Tester
 * Run on a PHP server with cURL enabled.
 * Browser calls this same file; PHP calls api.drugsetu.com server-to-server,
 * avoiding browser CORS restrictions.
 */
declare(strict_types=1);

const DRUGSETU_BASE = 'https://api.drugsetu.com';

function send_json(int $status, array $data): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_GET['action'] ?? '') === 'api') {

    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) send_json(400, ['error' => 'Invalid JSON request.']);

    $apiKey = trim((string)($body['api_key'] ?? ''));
    $action = (string)($body['api_action'] ?? '');
    if ($apiKey === '') send_json(400, ['error' => 'Enter your DrugSetu publishable API key.']);

    // Only permit the three documented product endpoints.
    $allowed = ['list', 'search', 'detail'];
    if (!in_array($action, $allowed, true)) {
        send_json(400, ['error' => 'Unsupported API action.']);
    }

    $params = [];
    $path = '';

    if ($action === 'list') {
        $path = '/v1/products';
        $limit = (int)($body['limit'] ?? 20);
        if ($limit < 1 || $limit > 200) {
            send_json(400, ['error' => 'Page size must be between 1 and 200.']);
        }
        $params['limit'] = $limit;
        $type = (string)($body['type'] ?? '');
        if (in_array($type, ['drug', 'non-med'], true)) $params['type'] = $type;
        $cursor = trim((string)($body['cursor'] ?? ''));
        if ($cursor !== '') $params['cursor'] = $cursor;

    } elseif ($action === 'search') {
        $path = '/v1/products/search';
        $term = trim((string)($body['term'] ?? ''));
        $queryParam = trim((string)($body['query_param'] ?? 'q'));
        if ($term === '') send_json(400, ['error' => 'Enter a medicine search term.']);
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $queryParam)) {
            send_json(400, ['error' => 'Invalid search parameter name.']);
        }
        $params[$queryParam] = $term;
        $type = (string)($body['type'] ?? '');
        if (in_array($type, ['drug', 'non-med'], true)) $params['type'] = $type;

    } else {
        $id = trim((string)($body['product_id'] ?? ''));
        if ($id === '') send_json(400, ['error' => 'Enter a product ID, not a medicine name.']);
        $path = '/v1/products/' . rawurlencode($id);
    }

    $url = DRUGSETU_BASE . $path;
    if ($params) $url .= '?' . http_build_query($params);

    if (!function_exists('curl_init')) {
        send_json(500, ['error' => 'PHP cURL extension is not enabled on this server.']);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => [
            'api-key: ' . $apiKey,
            'Accept: application/json'
        ],
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 35,
        CURLOPT_FOLLOWLOCATION => false
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpStatus = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        send_json(502, ['error' => 'Could not connect to DrugSetu.', 'details' => $curlError]);
    }

    $decoded = json_decode($response, true);
    send_json(200, [
        'upstream_http_status' => $httpStatus,
        'success' => $httpStatus >= 200 && $httpStatus < 300,
        'request_url' => $url,
        'data' => $decoded !== null ? $decoded : $response
    ]);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>DrugSetu API Tester</title>
<style>
:root{color-scheme:dark;--bg:#0b1020;--panel:#151e31;--line:#2b3953;--text:#eef3ff;--muted:#aab7cc;--blue:#3478e5}
*{box-sizing:border-box}
body{margin:0;padding:14px;background:var(--bg);color:var(--text);font:15px/1.5 system-ui,Arial,sans-serif}
main{max-width:850px;margin:auto}
h1{font-size:24px;margin:4px 0}.intro{color:var(--muted);margin:0 0 16px}
.card{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:15px;margin:13px 0}
h2{font-size:18px;margin:0 0 12px}
label{display:block;font-weight:650;margin:12px 0 6px}
input,select,button{width:100%;min-height:47px;border:1px solid var(--line);border-radius:9px;padding:11px 12px;background:#0b1427;color:var(--text);font:inherit}
button{background:var(--blue);border:0;font-weight:700;margin-top:12px;cursor:pointer}
button.alt{background:#2a3955}button:disabled{opacity:.45}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.note{font-size:12px;color:var(--muted)}
.warn{color:#facc15}
#status{padding:11px;border:1px solid var(--line);border-radius:9px;margin:8px 0;overflow-wrap:anywhere}
pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#070c17;padding:13px;border-radius:9px;max-height:55vh;overflow:auto;font-size:12px}
@media(max-width:520px){body{padding:10px}.grid{grid-template-columns:1fr}.card{padding:12px}}
</style>
</head>
<body>
<main>
<h1>DrugSetu API Tester</h1>
<p class="intro">Test approved medicine products from your phone.</p>

<section class="card">
<h2>API credentials</h2>
<label for="apiKey">Publishable API key (api-key)</label>
<input id="apiKey" type="password" autocomplete="off" placeholder="Paste your ds_pk_... key">
<p class="note warn">Use your publishable ds_pk_ key. Do not use a private ds_ key in a browser-based tester. The key is not saved by this page.</p>
</section>

<section class="card">
<h2>Search products</h2>
<label for="term">Medicine / product name</label>
<input id="term" placeholder="Example: Dolo 650">
<div class="grid">
<div>
<label for="queryParam">Search parameter name</label>
<input id="queryParam" value="q" placeholder="Exact name from Search docs">
</div>
<div>
<label for="searchType">Product type</label>
<select id="searchType"><option value="">All types</option><option value="drug">drug</option><option value="non-med">non-med</option></select>
</div>
</div>
<button id="searchBtn">Search medicine</button>
<p class="note">GET /v1/products/search. Confirm the exact query parameter in the expanded DrugSetu search documentation. The default “q” is editable, not verified from your screenshot.</p>
</section>

<section class="card">
<h2>List approved products</h2>
<div class="grid">
<div><label for="limit">Page size (1–200)</label><input id="limit" type="number" min="1" max="200" value="20"></div>
<div><label for="listType">Product type</label><select id="listType"><option value="">All types</option><option value="drug">drug</option><option value="non-med">non-med</option></select></div>
</div>
<button id="listBtn" class="alt">List first page</button>
<button id="nextBtn" class="alt" disabled>Load next page</button>
<p class="note">GET /v1/products. Page size is capped by your subscription plan. Pagination uses next_cursor from the previous response.</p>
</section>

<section class="card">
<h2>Get product by ID</h2>
<label for="productId">Product ID</label>
<input id="productId" placeholder="Paste the actual product ID from API response">
<button id="detailBtn" class="alt">Get product details</button>
<p class="note">GET /v1/products/{id}. A brand name such as “Dolo” is not necessarily a product ID.</p>
</section>

<section class="card">
<h2>API response</h2>
<div id="status">Waiting for request.</div>
<pre id="output">Response will appear here.</pre>
</section>
</main>

<script>
const el = (id) => document.getElementById(id);
let nextCursor = null;

function showStatus(message, isError = false) {
  el('status').textContent = message;
  el('status').style.borderColor = isError ? '#ef4444' : '#2b3953';
}

async function callBackend(payload) {
  const apiKey = el('apiKey').value.trim();
  if (!apiKey) {
    showStatus('Enter your DrugSetu publishable API key first.', true);
    return null;
  }

  showStatus('Contacting your PHP server…');
  el('output').textContent = 'Loading…';

  try {
    const response = await fetch('?action=api', {
      method: 'POST',
      headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
      body: JSON.stringify({...payload, api_key: apiKey})
    });

    const raw = await response.text();
    let result;
    try { result = JSON.parse(raw); }
    catch { throw new Error('PHP returned non-JSON output. Check PHP errors/server setup: ' + raw.slice(0,500)); }

    if (!response.ok || result.error) {
      showStatus('Tester error: ' + (result.error || response.statusText), true);
      el('output').textContent = JSON.stringify(result, null, 2);
      return null;
    }

    const upstream = result.upstream_http_status;
    showStatus('DrugSetu HTTP status: ' + upstream + (result.success ? ' — success' : ' — API returned an error'), !result.success);
    el('output').textContent = JSON.stringify(result.data, null, 2);
    return result;
  } catch (error) {
    showStatus('Request failed: ' + error.message, true);
    el('output').textContent = error.message + '\n\nIf the error mentions PHP/cURL, enable the PHP cURL extension or run this on a PHP-enabled host. This page must be opened through a PHP server, not Live Server or file://.';
    return null;
  }
}

el('searchBtn').addEventListener('click', async () => {
  const term = el('term').value.trim();
  const queryParam = el('queryParam').value.trim();
  if (!term) return showStatus('Enter a medicine name.', true);
  if (!queryParam) return showStatus('Enter the exact search parameter from DrugSetu docs.', true);
  nextCursor = null;
  await callBackend({api_action:'search', term, query_param:queryParam, type:el('searchType').value});
});

el('listBtn').addEventListener('click', async () => {
  const limit = Math.max(1, Math.min(200, Number(el('limit').value) || 20));
  const result = await callBackend({api_action:'list', limit, type:el('listType').value});
  const data = result && result.data;
  nextCursor = data && typeof data === 'object' ? (data.next_cursor || data.data?.next_cursor || null) : null;
  el('nextBtn').disabled = !nextCursor;
});

el('nextBtn').addEventListener('click', async () => {
  if (!nextCursor) return;
  const limit = Math.max(1, Math.min(200, Number(el('limit').value) || 20));
  const result = await callBackend({api_action:'list', limit, cursor:nextCursor, type:el('listType').value});
  const data = result && result.data;
  nextCursor = data && typeof data === 'object' ? (data.next_cursor || data.data?.next_cursor || null) : null;
  el('nextBtn').disabled = !nextCursor;
});

el('detailBtn').addEventListener('click', async () => {
  const productId = el('productId').value.trim();
  if (!productId) return showStatus('Enter a real product ID from a response.', true);
  await callBackend({api_action:'detail', product_id:productId});
});
</script>
</body>
</html>
