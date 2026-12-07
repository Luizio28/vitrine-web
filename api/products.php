<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
	$stmt = $pdo->query("SELECT id, title, price, status, categories_json, image, stock FROM products ORDER BY rowid ASC");
	$rows = $stmt->fetchAll();

	$products = array_map(function ($row) {
		$cats = json_decode($row['categories_json'], true);
		if (!is_array($cats) || count($cats) === 0) {
			$cats = ['Outros'];
		}
		return [
			'id' => $row['id'],
			'title' => $row['title'],
			'price' => (float) $row['price'],
			'status' => $row['status'],
			'categories' => $cats,
			'image' => $row['image'],
			'stock' => (int) $row['stock']
		];
	}, $rows);

	echo json_encode($products, JSON_UNESCAPED_UNICODE);
	exit;
}

$user = getCurrentUser($pdo);
if (!$user || $user['role'] !== 'admin') {
	http_response_code(403);
	echo json_encode(['error' => 'Acesso restrito a administradores.'], JSON_UNESCAPED_UNICODE);
	exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?: [];

if ($method === 'POST') {
	$title = trim($data['title'] ?? '');
	$price = (float) ($data['price'] ?? 0);
	$status = (($data['status'] ?? 'encomenda') === 'pronta') ? 'pronta' : 'encomenda';
	$stock = max(0, (int) ($data['stock'] ?? 10));
	$category = trim($data['category'] ?? 'Outros');
	$image = trim($data['image'] ?? '../img/produtos/clickers-fofos.jpg');

	if ($title === '' || $price <= 0) {
		http_response_code(400);
		echo json_encode(['error' => 'Informe um título e um preço válido.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$slug = preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title)));
	$slug = trim($slug, '-') ?: 'peca';
	$id = $slug . '-' . substr(uniqid(), -4);

	$stmt = $pdo->prepare("
		INSERT INTO products (id, title, price, status, categories_json, image, stock)
		VALUES (:id, :title, :price, :status, :categories_json, :image, :stock)
	");
	$stmt->execute([
		':id' => $id,
		':title' => $title,
		':price' => $price,
		':status' => $status,
		':categories_json' => json_encode([$category ?: 'Outros'], JSON_UNESCAPED_UNICODE),
		':image' => $image,
		':stock' => $stock
	]);

	echo json_encode(['ok' => true, 'id' => $id], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'PUT') {
	$id = trim($data['id'] ?? '');
	if ($id === '') {
		http_response_code(400);
		echo json_encode(['error' => 'ID do produto obrigatório.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$fields = [];
	$params = [':id' => $id];

	if (isset($data['stock'])) {
		$fields[] = "stock = :stock";
		$params[':stock'] = max(0, (int) $data['stock']);
	}
	if (isset($data['price']) && (float) $data['price'] > 0) {
		$fields[] = "price = :price";
		$params[':price'] = (float) $data['price'];
	}
	if (isset($data['status']) && in_array($data['status'], ['pronta', 'encomenda'], true)) {
		$fields[] = "status = :status";
		$params[':status'] = $data['status'];
	}

	if (empty($fields)) {
		http_response_code(400);
		echo json_encode(['error' => 'Nada para atualizar.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$sql = "UPDATE products SET " . implode(', ', $fields) . " WHERE id = :id";
	$stmt = $pdo->prepare($sql);
	$stmt->execute($params);

	echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'DELETE') {
	$id = trim($_GET['id'] ?? ($data['id'] ?? ''));
	if ($id === '') {
		http_response_code(400);
		echo json_encode(['error' => 'ID do produto obrigatório.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$stmt = $pdo->prepare("DELETE FROM products WHERE id = :id");
	$stmt->execute([':id' => $id]);
	echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
	exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método não permitido.']);
