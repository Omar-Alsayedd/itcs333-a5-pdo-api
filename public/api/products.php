<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

// Send JSON response
function respond(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// Find a product by ID
function findProduct(PDO $pdo, int $id)
{
    $stmt = $pdo->prepare(
        'SELECT * FROM products WHERE id = ?'
    );
    $stmt->execute([$id]);

    return $stmt->fetch();
}

// Validate product data
function validateProduct(array $data): array
{
    $errors = [];

    if (
        !isset($data['name']) ||
        !is_string($data['name']) ||
        mb_strlen(trim($data['name'])) < 1 ||
        mb_strlen(trim($data['name'])) > 100
    ) {
        $errors['name'] = 'Name must be 1-100 characters';
    }

    if (
        !isset($data['price']) ||
        (!is_int($data['price']) && !is_float($data['price'])) ||
        !is_finite((float) $data['price']) ||
        $data['price'] < 0
    ) {
        $errors['price'] = 'Price must be a non-negative number';
    }

    if (
        array_key_exists('stock', $data) &&
        (!is_int($data['stock']) || $data['stock'] < 0)
    ) {
        $errors['stock'] = 'Stock must be a non-negative integer';
    }

    return $errors;
}

// Validate ID
$id = null;

if (isset($_GET['id'])) {
    $id = filter_var(
        $_GET['id'],
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($id === false) {
        respond(404, ['error' => 'not found']);
    }
}

// GET: List products or get a single product
if ($method === 'GET') {

    if ($id !== null) {
        $product = findProduct($pdo, $id);

        if (!$product) {
            respond(404, ['error' => 'not found']);
        }

        respond(200, $product);
    }

    $stmt = $pdo->prepare(
        'SELECT * FROM products ORDER BY id'
    );
    $stmt->execute();

    respond(200, $stmt->fetchAll());
}

// POST: Create a product
if ($method === 'POST') {

    $data = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($data)) {
        $data = [];
    }

    $errors = validateProduct($data);

    if (!empty($errors)) {
        respond(422, [
            'error' => 'validation',
            'fields' => $errors
        ]);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO products (name, price, stock)
         VALUES (?, ?, ?)'
    );

    $stmt->execute([
        trim($data['name']),
        $data['price'],
        $data['stock'] ?? 0
    ]);

    $newId = (int) $pdo->lastInsertId();

    respond(201, findProduct($pdo, $newId));
}

// PUT: Update a product
if ($method === 'PUT') {

    if ($id === null || !findProduct($pdo, $id)) {
        respond(404, ['error' => 'not found']);
    }

    $data = json_decode(
        file_get_contents('php://input'),
        true
    );

    if (!is_array($data)) {
        $data = [];
    }

    $errors = validateProduct($data);

    if (!empty($errors)) {
        respond(422, [
            'error' => 'validation',
            'fields' => $errors
        ]);
    }

    $stmt = $pdo->prepare(
        'UPDATE products
         SET name = ?, price = ?, stock = ?
         WHERE id = ?'
    );

    $stmt->execute([
        trim($data['name']),
        $data['price'],
        $data['stock'] ?? 0,
        $id
    ]);

    respond(200, findProduct($pdo, $id));
}

// DELETE: Delete a product
if ($method === 'DELETE') {

    if ($id === null) {
        respond(404, ['error' => 'not found']);
    }

    $stmt = $pdo->prepare(
        'DELETE FROM products WHERE id = ?'
    );

    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        respond(404, ['error' => 'not found']);
    }

    respond(200, ['deleted' => true]);
}

// Unsupported HTTP method
header('Allow: GET, POST, PUT, DELETE');

respond(405, ['error' => 'method not allowed']);
