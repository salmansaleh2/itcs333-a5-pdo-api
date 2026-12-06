<?php
declare(strict_types=1);

/**
 * ITCS333 A5 - products CRUD API.
 * All queries use PDO prepared statements.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

// send a JSON response and stop
function send(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

// make sure the types are right (id and stock = int, price = float)
function format_product(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ];
}

// find one product by id, or null
function find_product(PDO $pdo, int $id)
{
    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }
    return format_product($row);
}

// read ?id= and return it as an int, or null if it is missing or not a number
function read_id()
{
    if (!isset($_GET['id'])) {
        return null;
    }
    $id = $_GET['id'];
    if (!is_string($id) || !ctype_digit($id)) {
        return 0; // not a valid id, so it will never be found (404)
    }
    return (int) $id;
}

// validate the JSON body, returns [cleanData, errors]
function validate_product($body): array
{
    $errors = [];
    $data = ['name' => '', 'price' => 0.0, 'stock' => 0];

    if (!is_array($body)) {
        return [$data, ['body' => 'JSON object required']];
    }

    // name: required, 1-100 chars
    if (!isset($body['name']) || !is_string($body['name'])) {
        $errors['name'] = 'name is required and must be text';
    } else {
        $name = trim($body['name']);
        $len = mb_strlen($name);
        if ($len < 1 || $len > 100) {
            $errors['name'] = 'name must be 1-100 characters';
        } else {
            $data['name'] = $name;
        }
    }

    // price: required, number >= 0
    if (!isset($body['price']) || is_bool($body['price']) || !is_numeric($body['price'])) {
        $errors['price'] = 'price must be a number';
    } else if ((float) $body['price'] < 0) {
        $errors['price'] = 'price cannot be negative';
    } else {
        $data['price'] = (float) $body['price'];
    }

    // stock: optional, whole number >= 0 (default 0)
    if (isset($body['stock'])) {
        $stock = $body['stock'];
        if (is_bool($stock) || !is_numeric($stock) || (float) $stock != floor((float) $stock)) {
            $errors['stock'] = 'stock must be a whole number';
        } else if ((int) $stock < 0) {
            $errors['stock'] = 'stock must be 0 or more';
        } else {
            $data['stock'] = (int) $stock;
        }
    }

    return [$data, $errors];
}

try {
    $pdo = db();
    $method = $_SERVER['REQUEST_METHOD'];
    $id = read_id();

    if ($method == 'GET') {
        if ($id === null) {
            // list all
            $rows = $pdo->query('SELECT id, name, price, stock FROM products ORDER BY id')->fetchAll();
            $list = [];
            foreach ($rows as $row) {
                $list[] = format_product($row);
            }
            send(200, $list);
        }
        $product = find_product($pdo, $id);
        if ($product === null) {
            send(404, ['error' => 'not found']);
        }
        send(200, $product);
    }

    if ($method == 'POST') {
        $body = json_decode((string) file_get_contents('php://input'), true);
        [$data, $errors] = validate_product($body);
        if (count($errors) > 0) {
            send(422, ['error' => 'validation', 'fields' => $errors]);
        }
        $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
        $stmt->execute([':name' => $data['name'], ':price' => $data['price'], ':stock' => $data['stock']]);
        $newId = (int) $pdo->lastInsertId();
        send(201, find_product($pdo, $newId));
    }

    if ($method == 'PUT') {
        if ($id === null || find_product($pdo, $id) === null) {
            send(404, ['error' => 'not found']);
        }
        $body = json_decode((string) file_get_contents('php://input'), true);
        [$data, $errors] = validate_product($body);
        if (count($errors) > 0) {
            send(422, ['error' => 'validation', 'fields' => $errors]);
        }
        $stmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
        $stmt->execute([':name' => $data['name'], ':price' => $data['price'], ':stock' => $data['stock'], ':id' => $id]);
        send(200, find_product($pdo, $id));
    }

    if ($method == 'DELETE') {
        if ($id === null) {
            send(404, ['error' => 'not found']);
        }
        $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);
        if ($stmt->rowCount() == 0) {
            send(404, ['error' => 'not found']);
        }
        send(200, ['deleted' => true]);
    }

    send(405, ['error' => 'method not allowed']);
} catch (PDOException $e) {
    send(500, ['error' => 'server error']);
}