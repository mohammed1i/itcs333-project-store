// m3_cart — cart page logic (vanilla JS).
// Uses the shared helpers from /app.js: apiFetch() (degrades on 503 / network
// errors with an inline banner), showBanner(), hideBanner(), escapeHtml().
// Talks to other modules only through their JSON contracts:
//   M2 catalog  GET  /api/catalog/products   (product names for display)
//   M3 cart     GET/POST/PATCH/DELETE /api/cart
//   M4 orders   POST /api/orders              (checkout)

'use strict';

const cartState = { products: {}, lines: [] };

function money(n) {
  return '$' + Number(n).toFixed(2);
}

function showNotice(msg) {
  const el = document.getElementById('notice');
  el.textContent = msg;
  el.style.display = msg ? 'block' : 'none';
}

async function jsonOf(res) {
  try { return await res.json(); } catch (e) { return {}; }
}

function sendJson(method, path, body) {
  return apiFetch(path, {
    method: method,
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: body === undefined ? undefined : JSON.stringify(body)
  });
}

// Product names come from M2. If the catalog is down, the cart still works
// (we fall back to "Product #id") and the banner explains why.
async function loadCatalog() {
  const res = await apiFetch('/api/catalog/products', { credentials: 'same-origin' });
  const select = document.getElementById('add-product');
  if (!res || !res.ok) {
    select.innerHTML = '<option value="">Catalog unavailable</option>';
    select.disabled = true;
    return;
  }
  const body = await jsonOf(res);
  const list = Array.isArray(body.data) ? body.data : [];
  cartState.products = {};
  list.forEach((p) => { cartState.products[p.id] = p; });
  select.disabled = false;
  select.innerHTML = list.map((p) =>
    `<option value="${Number(p.id)}">${escapeHtml(p.name)} — ${money(p.price)}</option>`
  ).join('');
}

function productName(id) {
  const p = cartState.products[id];
  return p ? p.name : 'Product #' + id;
}

function renderCart(body) {
  const lines = Array.isArray(body.data) ? body.data : [];
  cartState.lines = lines;
  const table = document.getElementById('cart-table');
  const empty = document.getElementById('cart-empty');
  const tbody = document.getElementById('cart-body');

  tbody.innerHTML = lines.map((l) => `
    <tr data-id="${Number(l.id)}">
      <td>${escapeHtml(productName(l.product_id))}</td>
      <td class="num">${money(l.unit_price)}</td>
      <td><input type="number" min="1" value="${Number(l.qty)}" class="qty-input"
                 aria-label="Quantity"></td>
      <td class="num">${money(l.subtotal)}</td>
      <td><button class="danger remove-btn">Remove</button></td>
    </tr>`).join('');

  table.hidden = lines.length === 0;
  empty.hidden = lines.length !== 0;
  document.getElementById('cart-total').textContent = money(body.total || 0);
  document.getElementById('checkout-btn').disabled = lines.length === 0;
}

async function loadCart() {
  const res = await apiFetch('/api/cart', { credentials: 'same-origin' });
  if (!res) return;
  if (res.status === 401) {
    showNotice('Please log in to see your cart.');
    renderCart({ data: [], total: 0 });
    document.getElementById('add-form').querySelector('button').disabled = true;
    return;
  }
  if (!res.ok) {
    showBanner('Could not load your cart (HTTP ' + res.status + ').');
    return;
  }
  renderCart(await jsonOf(res));
}

async function addToCart(ev) {
  ev.preventDefault();
  hideBanner();
  const productId = Number(document.getElementById('add-product').value);
  const qty = Number(document.getElementById('add-qty').value);
  if (!productId) return;
  if (!Number.isInteger(qty) || qty < 1) {
    showNotice('Quantity must be a whole number of at least 1.');
    return;
  }
  const res = await sendJson('POST', '/api/cart', { product_id: productId, qty: qty });
  if (!res) return;
  const body = await jsonOf(res);
  if (res.status === 201) {
    showNotice('Added ' + productName(productId) + ' to your cart.');
    await loadCart();
  } else if (res.status === 404) {
    showNotice('That product no longer exists.');
  } else if (res.status === 422) {
    showNotice('Invalid input: ' + JSON.stringify(body.fields || {}));
  } else if (res.status === 401) {
    showNotice('Please log in first.');
  } else {
    showBanner('Could not add to cart (HTTP ' + res.status + ').');
  }
}

async function updateQty(lineId, qty) {
  if (!Number.isInteger(qty) || qty < 1) {
    showNotice('Quantity must be a whole number of at least 1.');
    await loadCart();
    return;
  }
  const res = await sendJson('PATCH', '/api/cart/' + lineId, { qty: qty });
  if (!res) return;
  if (!res.ok) showNotice('Could not update that line (HTTP ' + res.status + ').');
  await loadCart();
}

async function removeLine(lineId) {
  const res = await sendJson('DELETE', '/api/cart/' + lineId);
  if (!res) return;
  if (!res.ok) showNotice('That line was already removed.');
  await loadCart();
}

async function checkout() {
  const btn = document.getElementById('checkout-btn');
  btn.disabled = true;
  const res = await sendJson('POST', '/api/orders', {});
  if (!res) { btn.disabled = false; return; } // orders module down: banner shown
  const body = await jsonOf(res);
  if (res.status === 201) {
    showNotice('Order #' + body.id + ' placed. Total ' + money(body.total) + '.');
  } else if (res.status === 409) {
    showNotice('Not enough stock for ' + productName(body.product_id) + '. Please lower the quantity.');
  } else if (res.status === 400) {
    showNotice('Your cart is empty.');
  } else {
    showBanner('Checkout failed (HTTP ' + res.status + ').');
  }
  await loadCart();
}

document.addEventListener('DOMContentLoaded', async () => {
  document.getElementById('add-form').addEventListener('submit', addToCart);
  document.getElementById('checkout-btn').addEventListener('click', checkout);

  // Event delegation for the rows rendered by renderCart().
  const tbody = document.getElementById('cart-body');
  tbody.addEventListener('change', (ev) => {
    if (!ev.target.classList.contains('qty-input')) return;
    const id = Number(ev.target.closest('tr').dataset.id);
    updateQty(id, Number(ev.target.value));
  });
  tbody.addEventListener('click', (ev) => {
    if (!ev.target.classList.contains('remove-btn')) return;
    const id = Number(ev.target.closest('tr').dataset.id);
    removeLine(id);
  });

  await loadCatalog();
  await loadCart();
});
