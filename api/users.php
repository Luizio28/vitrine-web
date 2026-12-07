<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

$user = getCurrentUser($pdo);
if (!$user || $user['role'] !== 'admin') {
	http_response_code(403);
	echo json_encode(['error' => 'Acesso restrito a administradores.'], JSON_UNESCAPED_UNICODE);
	exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
	$stmt = $pdo->query("SELECT id, name, email, role, created_at FROM users ORDER BY id ASC");
	echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
	exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?: [];

if ($method === 'POST') {
	$name = trim($data['name'] ?? '');
	$email = trim($data['email'] ?? '');
	$password = (string) ($data['password'] ?? '');
	$role = (($data['role'] ?? 'admin') === 'buyer') ? 'buyer' : 'admin';

	$normEmail = ($email === 'admin') ? 'admin' : strtolower($email);

	if ($name === '' || $normEmail === '' || strlen($password) < 4) {
		http_response_code(400);
		echo json_encode(['error' => 'Preencha nome, e-mail/usuário e senha (mínimo 4 caracteres).'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$chk = $pdo->prepare("SELECT id FROM users WHERE email = :email");
	$chk->execute([':email' => $normEmail]);
	if ($chk->fetch()) {
		http_response_code(409);
		echo json_encode(['error' => 'Essa conta já existe.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$ins = $pdo->prepare("
		INSERT INTO users (name, email, password_hash, role)
		VALUES (:name, :email, :hash, :role)
	");
	$ins->execute([
		':name' => $name,
		':email' => $normEmail,
		':hash' => hash('sha256', $password),
		':role' => $role
	]);

	echo json_encode(['ok' => true, 'id' => (int) $pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'PUT') {
	$targetId = (int) ($data['id'] ?? 0);
	$role = (($data['role'] ?? '') === 'admin') ? 'admin' : 'buyer';
	if ($targetId <= 0) {
		http_response_code(400);
		echo json_encode(['error' => 'Usuário inválido.'], JSON_UNESCAPED_UNICODE);
		exit;
	}
	$upd = $pdo->prepare("UPDATE users SET role = :role WHERE id = :id");
	$upd->execute([':role' => $role, ':id' => $targetId]);
	echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'DELETE') {
	$targetId = (int) ($_GET['id'] ?? ($data['id'] ?? 0));
	if ($targetId <= 0 || $targetId === (int) $user['id']) {
		http_response_code(400);
		echo json_encode(['error' => 'Não é possível remover sua própria conta ativa.'], JSON_UNESCAPED_UNICODE);
		exit;
	}
	$del = $pdo->prepare("DELETE FROM users WHERE id = :id");
	$del->execute([':id' => $targetId]);
	echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
	exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método não permitido.']);
