<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

$allowedStatuses = ['processing', 'dispatched', 'finished', 'canceled'];
$user = getCurrentUser($pdo);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
	if (!$user) {
		http_response_code(401);
		echo json_encode(['error' => 'Não autenticado.'], JSON_UNESCAPED_UNICODE);
		exit;
	}
	if ($user['role'] === 'admin') {
		$stmt = $pdo->query("
			SELECT id, user_id, customer_name, customer_email, delivery_mode, address, notes, items_json, total, status, created_at
			FROM orders
			ORDER BY id DESC
		");
		echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
	} else {
		$stmt = $pdo->prepare("
			SELECT id, user_id, customer_name, customer_email, delivery_mode, address, notes, items_json, total, status, created_at
			FROM orders
			WHERE user_id = :uid
			ORDER BY id DESC
		");
		$stmt->execute([':uid' => $user['id']]);
		echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
	}
	exit;
}

if ($method === 'POST') {
	if (!$user) {
		http_response_code(401);
		echo json_encode(['error' => 'Faça login para concluir seu pedido.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$data = json_decode(file_get_contents('php://input'), true) ?: [];
	$customerName = trim($data['customerName'] ?? $user['name']);
	$deliveryMode = trim($data['deliveryMode'] ?? 'Retirada');
	$address = trim($data['address'] ?? '');
	$notes = trim($data['notes'] ?? '');

	if (!in_array($deliveryMode, ['Retirada', 'Entrega'], true)) {
		$deliveryMode = 'Retirada';
	}

	if ($customerName === '') {
		http_response_code(400);
		echo json_encode(['error' => 'Informe seu nome para o pedido.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	if ($deliveryMode === 'Entrega' && $address === '') {
		http_response_code(400);
		echo json_encode(['error' => 'Informe o endereço de entrega.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$pdo->beginTransaction();
	try {
		$cStmt = $pdo->prepare("
			SELECT c.id AS cart_id, c.product_id, c.color, c.quantity,
			       p.title, p.price, p.status, p.stock
			FROM cart_items c
			JOIN products p ON p.id = c.product_id
			WHERE c.user_id = :uid
			ORDER BY c.id ASC
		");
		$cStmt->execute([':uid' => $user['id']]);
		$cartRows = $cStmt->fetchAll();

		if (count($cartRows) === 0) {
			throw new RuntimeException('Seu carrinho está vazio.');
		}

		$total = 0;
		$normalizedItems = [];

		foreach ($cartRows as $row) {
			$qty = max(1, (int) $row['quantity']);
			if ($row['status'] === 'pronta') {
				if ((int) $row['stock'] < $qty) {
					throw new RuntimeException('Estoque insuficiente para ' . $row['title'] . ' (disponível: ' . $row['stock'] . ').');
				}
				$dec = $pdo->prepare("UPDATE products SET stock = stock - :qty WHERE id = :id");
				$dec->execute([':qty' => $qty, ':id' => $row['product_id']]);
			}

			$lineTotal = (float) $row['price'] * $qty;
			$total += $lineTotal;
			$normalizedItems[] = [
				'productId' => $row['product_id'],
				'title' => $row['title'],
				'price' => (float) $row['price'],
				'status' => $row['status'],
				'color' => $row['color'],
				'quantity' => $qty
			];
		}

		$ins = $pdo->prepare("
			INSERT INTO orders (user_id, customer_name, customer_email, delivery_mode, address, notes, items_json, total, status)
			VALUES (:uid, :cname, :cemail, :dmode, :address, :notes, :items_json, :total, 'processing')
		");
		$ins->execute([
			':uid' => $user['id'],
			':cname' => $customerName,
			':cemail' => $user['email'],
			':dmode' => $deliveryMode,
			':address' => $deliveryMode === 'Entrega' ? $address : null,
			':notes' => $notes !== '' ? $notes : null,
			':items_json' => json_encode($normalizedItems, JSON_UNESCAPED_UNICODE),
			':total' => $total
		]);

		$clr = $pdo->prepare("DELETE FROM cart_items WHERE user_id = :uid");
		$clr->execute([':uid' => $user['id']]);

		$orderId = (int) $pdo->lastInsertId();
		$pdo->commit();

		echo json_encode([
			'ok' => true,
			'orderId' => $orderId,
			'total' => $total,
			'status' => 'processing'
		], JSON_UNESCAPED_UNICODE);
	} catch (Throwable $e) {
		$pdo->rollBack();
		http_response_code(400);
		echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
	}
	exit;
}

if ($method === 'PUT' || $method === 'PATCH') {
	if (!$user || $user['role'] !== 'admin') {
		http_response_code(403);
		echo json_encode(['error' => 'Acesso restrito a administradores.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$data = json_decode(file_get_contents('php://input'), true) ?: [];
	$orderId = (int) ($data['orderId'] ?? $data['id'] ?? 0);
	$status = trim($data['status'] ?? '');

	if ($orderId <= 0 || !in_array($status, $allowedStatuses, true)) {
		http_response_code(400);
		echo json_encode(['error' => 'Pedido ou status inválido. Use: processing, dispatched, finished, canceled.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$stmt = $pdo->prepare("UPDATE orders SET status = :status WHERE id = :id");
	$stmt->execute([':status' => $status, ':id' => $orderId]);

	if ($stmt->rowCount() === 0) {
		$check = $pdo->prepare("SELECT id FROM orders WHERE id = :id");
		$check->execute([':id' => $orderId]);
		if (!$check->fetch()) {
			http_response_code(404);
			echo json_encode(['error' => 'Pedido não encontrado.'], JSON_UNESCAPED_UNICODE);
			exit;
		}
	}

	echo json_encode(['ok' => true, 'orderId' => $orderId, 'status' => $status], JSON_UNESCAPED_UNICODE);
	exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método não permitido.']);
