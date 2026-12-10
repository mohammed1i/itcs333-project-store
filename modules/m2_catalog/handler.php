<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m2_catalog handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

// TODO: implement your module's endpoints here (see contracts/).


$method = http_method();

function catalog_product(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'category_id' => (int) $row['category_id'],
        'name' => $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ];
}

if ($method === 'GET') {

    if ($rest === '/products') {
        $sql = 'SELECT id, category_id, name, price, stock 
                FROM products WHERE 1 = 1';

        $params = [];

        $category = $_GET['category_id'] ?? '';
        $search = $_GET['q'] ?? '';

        if (is_string($category) && is_numeric($category)) {
            $sql .= ' AND category_id = ?';
            $params[] = (int) $category;
        }

        if (is_string($search) && trim($search) !== '') {
            $sql .= ' AND LOWER(name) LIKE LOWER(?)';
            $params[] = '%' . trim($search) . '%';
        }

        $sql .= ' ORDER BY id';

        $stmt = db()->prepare($sql);
        $stmt->execute($params);

        $products = [];

        foreach ($stmt->fetchAll() as $row) {
            $products[] = catalog_product($row);
        }

        send_json(200, ['data' => $products]);
    }

    if ($rest === '/categories') {

        $stmt = db()->prepare(
            'SELECT id, name FROM categories ORDER BY id'
        );

        $stmt->execute();

        $categories = [];

        foreach ($stmt->fetchAll() as $row) {
            $categories[] = [
                'id' => (int) $row['id'],
                'name' => $row['name']
            ];
        }

        send_json(200, ['data' => $categories]);
    }

    // Get an individual product by ID
    if (preg_match('#^/products/(\d+)$#', $rest, $matches)) {

        $stmt = db()->prepare(
            'SELECT id, category_id, name, price, stock 
             FROM products WHERE id = ?'
        );

        $stmt->execute([(int) $matches[1]]);

        $product = $stmt->fetch();

        if ($product === false) {
            send_error(404, 'NOT_FOUND');
        }

        send_json(200, catalog_product($product));
    }
}

send_error(404, 'NOT_FOUND');
?>        