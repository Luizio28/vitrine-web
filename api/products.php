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

function handleUploadedProductImage(string $slugBase): ?string {
	if (!isset($_FILES['imageFile']) || !is_array($_FILES['imageFile'])) {
		return null;
	}
	$file = $_FILES['imageFile'];
	if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
		return null;
	}
	if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
		throw new RuntimeException('Falha no envio do arquivo de imagem.');
	}

	$finfo = new finfo(FILEINFO_MIME_TYPE);
	$mime = $finfo->file($file['tmp_name']);
	$allowed = [
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
		'image/webp' => 'webp',
		'image/gif' => 'gif'
	];
	if (!isset($allowed[$mime])) {
		throw new RuntimeException('Formato de imagem inválido. Use JPG, PNG, WEBP ou GIF.');
	}

	$uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'produtos';
	if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true)) {
		throw new RuntimeException('Não foi possível criar a pasta de imagens.');
	}

	$safeSlug = preg_replace('/[^a-z0-9-]+/', '-', strtolower($slugBase));
	$safeSlug = trim($safeSlug, '-') ?: 'produto';
	$filename = $safeSlug . '-' . substr(uniqid(), -5) . '.' . $allowed[$mime];
	$destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

	if (!move_uploaded_file($file['tmp_name'], $destPath)) {
		throw new RuntimeException('Não foi possível salvar a imagem no servidor.');
	}

	return '../img/produtos/' . $filename;
}

function parseCategories($raw): array {
	if (is_array($raw)) {
		$list = array_values(array_filter(array_map('trim', $raw), fn($v) => $v !== ''));
		return count($list) > 0 ? $list : ['Outros'];
	}
	$str = trim((string) $raw);
	if ($str === '') {
		return ['Outros'];
	}
	$list = array_values(array_filter(array_map('trim', explode(',', $str)), fn($v) => $v !== ''));
	return count($list) > 0 ? $list : ['Outros'];
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
	$data = json_decode(file_get_contents('php://input'), true) ?: [];
} else {
	$data = $_POST;
}

if ($method === 'POST' && isset($data['_method']) && strtoupper((string) $data['_method']) === 'PUT') {
	$method = 'PUT';
}

if ($method === 'POST') {
	$title = trim((string) ($data['title'] ?? ''));
	$price = (float) ($data['price'] ?? 0);
	$status = (($data['status'] ?? 'encomenda') === 'pronta') ? 'pronta' : 'encomenda';
	$stock = max(0, (int) ($data['stock'] ?? 10));
	$cats = parseCategories($data['categories'] ?? ($data['category'] ?? 'Outros'));
	$image = trim((string) ($data['image'] ?? '../img/produtos/squirtle.jpg'));

	if ($title === '' || $price <= 0) {
		http_response_code(400);
		echo json_encode(['error' => 'Informe um título e um preço válido.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$rawId = trim((string) ($data['id'] ?? ''));
	if ($rawId !== '') {
		$id = trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower($rawId)), '-');
	} else {
		$slug = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title)));
		$slug = trim($slug, '-') ?: 'peca';
		$id = $slug . '-' . substr(uniqid(), -4);
	}

	if ($id === '') {
		http_response_code(400);
		echo json_encode(['error' => 'ID do produto inválido.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	try {
		$uploadedPath = handleUploadedProductImage($id);
		if ($uploadedPath !== null) {
			$image = $uploadedPath;
		}
	} catch (Throwable $e) {
		http_response_code(400);
		echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$chk = $pdo->prepare("SELECT id FROM products WHERE id = :id");
	$chk->execute([':id' => $id]);
	if ($chk->fetch()) {
		http_response_code(409);
		echo json_encode(['error' => 'Já existe um produto com este ID.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$stmt = $pdo->prepare("
		INSERT INTO products (id, title, price, status, categories_json, image, stock)
		VALUES (:id, :title, :price, :status, :categories_json, :image, :stock)
	");
	$stmt->execute([
		':id' => $id,
		':title' => $title,
		':price' => $price,
		':status' => $status,
		':categories_json' => json_encode($cats, JSON_UNESCAPED_UNICODE),
		':image' => $image !== '' ? $image : '../img/produtos/squirtle.jpg',
		':stock' => $stock
	]);

	echo json_encode(['ok' => true, 'id' => $id, 'image' => $image], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'PUT') {
	$id = trim((string) ($data['id'] ?? ''));
	if ($id === '') {
		http_response_code(400);
		echo json_encode(['error' => 'ID do produto obrigatório.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	try {
		$uploadedPath = handleUploadedProductImage($id);
		if ($uploadedPath !== null) {
			$data['image'] = $uploadedPath;
		}
	} catch (Throwable $e) {
		http_response_code(400);
		echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$fields = [];
	$params = [':id' => $id];

	if (isset($data['title']) && trim((string) $data['title']) !== '') {
		$fields[] = "title = :title";
		$params[':title'] = trim((string) $data['title']);
	}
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
	if (isset($data['categories'])) {
		$fields[] = "categories_json = :categories_json";
		$params[':categories_json'] = json_encode(parseCategories($data['categories']), JSON_UNESCAPED_UNICODE);
	}
	if (isset($data['image']) && trim((string) $data['image']) !== '') {
		$fields[] = "image = :image";
		$params[':image'] = trim((string) $data['image']);
	}

	if (empty($fields)) {
		http_response_code(400);
		echo json_encode(['error' => 'Nada para atualizar.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$sql = "UPDATE products SET " . implode(', ', $fields) . " WHERE id = :id";
	$stmt = $pdo->prepare($sql);
	$stmt->execute($params);

	echo json_encode(['ok' => true, 'image' => $params[':image'] ?? null], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'DELETE') {
	$id = trim((string) ($_GET['id'] ?? ($data['id'] ?? '')));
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
