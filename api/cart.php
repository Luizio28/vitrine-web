<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

$user = getCurrentUser($pdo);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
	if (!$user) {
		echo json_encode([], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$stmt = $pdo->prepare("
		SELECT c.id AS cart_row_id, c.product_id, c.color, c.quantity,
		       p.title, p.price, p.status, p.image, p.stock
		FROM cart_items c
		JOIN products p ON p.id = c.product_id
		WHERE c.user_id = :uid
		ORDER BY c.id ASC
	");
	$stmt->execute([':uid' => $user['id']]);
	$rows = $stmt->fetchAll();

	$items = array_map(function ($r) {
		return [
			'cartItemId' => 'db_' . $r['cart_row_id'],
			'dbId' => (int) $r['cart_row_id'],
			'productId' => $r['product_id'],
			'color' => $r['color'],
			'quantity' => (int) $r['quantity'],
			'title' => $r['title'],
			'price' => (float) $r['price'],
			'status' => $r['status'],
			'image' => $r['image'],
			'stock' => (int) $r['stock']
		];
	}, $rows);

	echo json_encode($items, JSON_UNESCAPED_UNICODE);
	exit;
}

if (!$user) {
	http_response_code(401);
	echo json_encode(['error' => 'Faça login para gerenciar seu carrinho.'], JSON_UNESCAPED_UNICODE);
	exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?: [];

if ($method === 'POST') {
	$productId = trim($data['productId'] ?? '');
	$color = isset($data['color']) && $data['color'] !== '' ? trim($data['color']) : null;
	$qty = max(1, (int) ($data['quantity'] ?? 1));

	if ($productId === '') {
		http_response_code(400);
		echo json_encode(['error' => 'Produto inválido.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$pStmt = $pdo->prepare("SELECT id, status, stock FROM products WHERE id = :pid LIMIT 1");
	$pStmt->execute([':pid' => $productId]);
	$prod = $pStmt->fetch();
	if (!$prod) {
		http_response_code(404);
		echo json_encode(['error' => 'Produto não encontrado.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	if ($color === null) {
		$find = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE user_id = :uid AND product_id = :pid AND color IS NULL LIMIT 1");
		$find->execute([':uid' => $user['id'], ':pid' => $productId]);
	} else {
		$find = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE user_id = :uid AND product_id = :pid AND color = :color LIMIT 1");
		$find->execute([':uid' => $user['id'], ':pid' => $productId, ':color' => $color]);
	}
	$existing = $find->fetch();

	if ($existing) {
		$newQty = (int) $existing['quantity'] + $qty;
		$upd = $pdo->prepare("UPDATE cart_items SET quantity = :qty WHERE id = :id AND user_id = :uid");
		$upd->execute([':qty' => $newQty, ':id' => $existing['id'], ':uid' => $user['id']]);
	} else {
		$ins = $pdo->prepare("
			INSERT INTO cart_items (user_id, product_id, color, quantity)
			VALUES (:uid, :pid, :color, :qty)
		");
		$ins->execute([
			':uid' => $user['id'],
			':pid' => $productId,
			':color' => $color,
			':qty' => $qty
		]);
	}

	echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'PUT') {
	$dbId = (int) ($data['dbId'] ?? 0);
	$delta = (int) ($data['delta'] ?? 0);

	$stmt = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE id = :id AND user_id = :uid");
	$stmt->execute([':id' => $dbId, ':uid' => $user['id']]);
	$row = $stmt->fetch();

	if (!$row) {
		http_response_code(404);
		echo json_encode(['error' => 'Item não encontrado no seu carrinho.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$nextQty = (int) $row['quantity'] + $delta;
	if ($nextQty <= 0) {
		$del = $pdo->prepare("DELETE FROM cart_items WHERE id = :id AND user_id = :uid");
		$del->execute([':id' => $dbId, ':uid' => $user['id']]);
	} else {
		$upd = $pdo->prepare("UPDATE cart_items SET quantity = :qty WHERE id = :id AND user_id = :uid");
		$upd->execute([':qty' => $nextQty, ':id' => $dbId, ':uid' => $user['id']]);
	}

	echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'DELETE') {
	$dbId = (int) ($_GET['dbId'] ?? ($data['dbId'] ?? 0));
	$del = $pdo->prepare("DELETE FROM cart_items WHERE id = :id AND user_id = :uid");
	$del->execute([':id' => $dbId, ':uid' => $user['id']]);
	echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
	exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método não permitido.']);
