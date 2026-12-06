<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

function respond(int $status, $data): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function getId(): ?int
{
    if (!isset($_GET['id'])) {
        return null;
    }
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

function findProduct(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? formatProduct($row) : null;
}

function formatProduct(array $row): array
{
    return [
        'id'    => (int) $row['id'],
        'name'  => (string) $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ];
}

function readJson(): ?array
{
    $data = json_decode((string) file_get_contents('php://input'), true);
    return is_array($data) ? $data : null;
}

function validateProduct(?array $data): array
{
    $errors = [];

    if ($data === null) {
        return [null, ['body' => 'invalid JSON']];
    }

    $name = $data['name'] ?? null;
    if (!is_string($name) || trim($name) === '') {
        $errors['name'] = 'required';
    } elseif (mb_strlen(trim($name)) > 100) {
        $errors['name'] = 'must be 1-100 characters';
    }

    $price = $data['price'] ?? null;
    if (!is_int($price) && !is_float($price)) {
        $errors['price'] = 'required number';
    } elseif ($price < 0) {
        $errors['price'] = 'must be >= 0';
    }

    $stock = $data['stock'] ?? 0;
    if (!is_int($stock)) {
        $errors['stock'] = 'must be an integer';
    } elseif ($stock < 0) {
        $errors['stock'] = 'must be >= 0';
    }

    if ($errors) {
        return [null, $errors];
    }

    return [[
        'name'  => trim($name),
        'price' => (float) $price,
        'stock' => $stock,
    ], []];
}

try {
    switch ($method) {
        case 'GET':
            if (isset($_GET['id'])) {
                $id = getId();
                if ($id === null) {
                    respond(404, ['error' => 'not found']);
                }
                $product = findProduct($pdo, $id);
                if ($product === null) {
                    respond(404, ['error' => 'not found']);
                }
                respond(200, $product);
            }

            $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products ORDER BY id');
            $stmt->execute();
            respond(200, array_map('formatProduct', $stmt->fetchAll()));
            break;

        case 'POST':
            [$clean, $errors] = validateProduct(readJson());
            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }

            $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (?, ?, ?)');
            $stmt->execute([$clean['name'], $clean['price'], $clean['stock']]);
            $newId = (int) $pdo->lastInsertId();

            respond(201, findProduct($pdo, $newId));
            break;
                    case 'PUT':
            $id = getId();
            if ($id === null || findProduct($pdo, $id) === null) {
                respond(404, ['error' => 'not found']);
            }

            [$clean, $errors] = validateProduct(readJson());
            if ($errors) {
                respond(422, ['error' => 'validation', 'fields' => $errors]);
            }

            $stmt = $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?');
            $stmt->execute([$clean['name'], $clean['price'], $clean['stock'], $id]);

            respond(200, findProduct($pdo, $id));
            break;

        case 'DELETE':
            $id = getId();
            if ($id === null) {
                respond(404, ['error' => 'not found']);
            }

            $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                respond(404, ['error' => 'not found']);
            }

            respond(200, ['deleted' => true]);
            break;

        default:
            respond(405, ['error' => 'method not allowed']);
    }
} catch (Throwable $e) {
    respond(500, ['error' => 'server error']);
}