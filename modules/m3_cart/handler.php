<?php
declare(strict_types=1);

/**
 * ITCS333 Project — m3_cart handler.
 * Contract: contracts/cart.md   Table owned: cart_items
 *
 *   GET    /api/cart          -> list the current user's cart + total
 *   POST   /api/cart          -> add a product (merges with an existing line)
 *   PATCH  /api/cart/{id}     -> change the quantity of one line
 *   DELETE /api/cart/{id}     -> remove one line
 *
 * Dependencies (through contracts only, no code includes):
 *   - M1 auth:    $_SESSION['user_id'] identifies the shopper.
 *   - M2 catalog: products.id / products.price (read-only).
 * Consumer: M4 orders reads cart_items at checkout and clears it.
 *
 * Security: every query on cart_items filters by user_id, so a user can never
 * read, change or delete another user's cart lines. All SQL is prepared.
 */

$rest   = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();

// Normalise the path: "", "/" -> "" ; "/5" or "/5/" -> "/5"
$rest = rtrim($rest, '/');

/* ----------------------------------------------------------------------
 * Helpers (prefixed cart_ so they never clash with other modules)
 * -------------------------------------------------------------------- */

/** The logged-in user's id, or stop with 401 AUTH_REQUIRED. */
function cart_current_user(): int
{
    $uid = $_SESSION['user_id'] ?? null;
    if ($uid === null || (int) $uid <= 0) {
        send_error(401, 'AUTH_REQUIRED');
    }
    return (int) $uid;
}

/**
 * Validate a quantity from the JSON body.
 * Accepts whole numbers only (2 or "2"), rejects 0, negatives, 2.5, "abc".
 * Returns the int, or stops with 422 VALIDATION.
 */
function cart_valid_qty(array $body): int
{
    $raw = $body['qty'] ?? null;
    $ok  = (is_int($raw))
        || (is_string($raw) && preg_match('/^\d+$/', $raw) === 1)
        || (is_float($raw) && floor($raw) === $raw);
    $qty = $ok ? (int) $raw : 0;
    if ($qty < 1) {
        send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
    }
    return $qty;
}

/** Build one cart line in the exact contract shape. */
function cart_line(int $id, int $productId, int $qty, $price): array
{
    $unit = (float) $price;
    return [
        'id'         => $id,
        'product_id' => $productId,
        'qty'        => $qty,
        'unit_price' => $unit,
        'subtotal'   => round($unit * $qty, 2),
    ];
}

/** Fetch one of the user's cart lines joined with its current price, or null. */
function cart_find_line(PDO $pdo, int $lineId, int $uid): ?array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
           FROM cart_items c
           JOIN products p ON p.id = c.product_id
          WHERE c.id = ? AND c.user_id = ?'
    );
    $stmt->execute([$lineId, $uid]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/* ----------------------------------------------------------------------
 * Routing
 * -------------------------------------------------------------------- */

$lineId = null;
if (preg_match('#^/(\d+)$#', $rest, $m)) {
    $lineId = (int) $m[1];
}

// Unknown path (e.g. /api/cart/abc) -> 404 before touching the database.
if ($rest !== '' && $lineId === null) {
    send_error(404, 'NOT_FOUND');
}

$pdo = db();

/* GET /api/cart — the user's cart with line subtotals and a total. */
if ($method === 'GET' && $lineId === null) {
    $uid  = cart_current_user();
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
           FROM cart_items c
           JOIN products p ON p.id = c.product_id
          WHERE c.user_id = ?
          ORDER BY c.id'
    );
    $stmt->execute([$uid]);

    $lines = [];
    $total = 0.0;
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $line    = cart_line((int) $r['id'], (int) $r['product_id'], (int) $r['qty'], $r['price']);
        $total  += $line['subtotal'];
        $lines[] = $line;
    }
    send_json(200, ['data' => $lines, 'total' => round($total, 2)]);
}

/* POST /api/cart — add a product; if it is already in the cart, add to that line. */
if ($method === 'POST' && $lineId === null) {
    $uid  = cart_current_user();
    $body = json_body();

    $productId = param_id(isset($body['product_id']) ? (string) $body['product_id'] : null);
    if ($productId === null) {
        send_error(422, 'VALIDATION', ['fields' => ['product_id' => 'required']]);
    }
    $qty = cart_valid_qty($body);

    // The product must exist in the catalog (M2's table, read-only for us).
    $p = $pdo->prepare('SELECT id, price FROM products WHERE id = ?');
    $p->execute([$productId]);
    $product = $p->fetch(PDO::FETCH_ASSOC);
    if (!$product) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    // Same product already in this user's cart? Increase that line instead of
    // creating a duplicate, so the cart stays one line per product.
    $e = $pdo->prepare('SELECT id, qty FROM cart_items WHERE user_id = ? AND product_id = ?');
    $e->execute([$uid, $productId]);
    $existing = $e->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $id     = (int) $existing['id'];
        $newQty = (int) $existing['qty'] + $qty;
        $u = $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ? AND user_id = ?');
        $u->execute([$newQty, $id, $uid]);
    } else {
        $id     = db_insert_and_get_id($pdo, 'cart_items', [
            'user_id'    => $uid,
            'product_id' => $productId,
            'qty'        => $qty,
        ]);
        $newQty = $qty;
    }

    send_json(201, cart_line($id, $productId, $newQty, $product['price']));
}

/* PATCH /api/cart/{id} — set the quantity of one of the user's lines. */
if ($method === 'PATCH' && $lineId !== null) {
    $uid  = cart_current_user();
    $line = cart_find_line($pdo, $lineId, $uid);
    if ($line === null) {
        send_error(404, 'NOT_FOUND');
    }
    $qty = cart_valid_qty(json_body());

    $u = $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ? AND user_id = ?');
    $u->execute([$qty, $lineId, $uid]);

    send_json(200, cart_line($lineId, (int) $line['product_id'], $qty, $line['price']));
}

/* DELETE /api/cart/{id} — remove one of the user's lines. */
if ($method === 'DELETE' && $lineId !== null) {
    $uid = cart_current_user();
    $d   = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND user_id = ?');
    $d->execute([$lineId, $uid]);
    if ($d->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }
    send_json(200, ['deleted' => true]);
}

// Known path, unsupported method (e.g. PUT /api/cart).
send_error(405, 'METHOD_NOT_ALLOWED');
