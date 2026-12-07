<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
	$user = getCurrentUser($pdo);
	echo json_encode(['user' => $user], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($method === 'POST') {
	$data = json_decode(file_get_contents('php://input'), true) ?: [];
	$action = $data['action'] ?? 'login';

	if ($action === 'logout') {
		$token = $_COOKIE['euna3d_token'] ?? '';
		if ($token !== '') {
			$stmt = $pdo->prepare("UPDATE users SET session_token = NULL WHERE session_token = :token");
			$stmt->execute([':token' => $token]);
		}
		clearAuthCookie();
		echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
		exit;
	}

	if ($action === 'register') {
		$name = trim($data['name'] ?? '');
		$email = strtolower(trim($data['email'] ?? ''));
		$password = (string) ($data['password'] ?? '');

		if ($name === '' || $email === '' || strlen($password) < 4) {
			http_response_code(400);
			echo json_encode(['error' => 'Preencha nome, e-mail e senha (mínimo 4 caracteres).'], JSON_UNESCAPED_UNICODE);
			exit;
		}

		$check = $pdo->prepare("SELECT id FROM users WHERE email = :email");
		$check->execute([':email' => $email]);
		if ($check->fetch()) {
			http_response_code(409);
			echo json_encode(['error' => 'Este e-mail já está cadastrado.'], JSON_UNESCAPED_UNICODE);
			exit;
		}

		$hash = hash('sha256', $password);
		$token = bin2hex(random_bytes(24));

		$ins = $pdo->prepare("
			INSERT INTO users (name, email, password_hash, role, session_token)
			VALUES (:name, :email, :password_hash, 'buyer', :token)
		");
		$ins->execute([
			':name' => $name,
			':email' => $email,
			':password_hash' => $hash,
			':token' => $token
		]);

		setAuthCookie($token);
		echo json_encode([
			'ok' => true,
			'user' => [
				'id' => (int) $pdo->lastInsertId(),
				'name' => $name,
				'email' => $email,
				'role' => 'buyer'
			]
		], JSON_UNESCAPED_UNICODE);
		exit;
	}

	// Default: login
	$email = trim($data['email'] ?? '');
	$password = (string) ($data['password'] ?? '');
	$lookup = ($email === 'admin') ? 'admin' : strtolower($email);
	$hash = hash('sha256', $password);

	$stmt = $pdo->prepare("
		SELECT id, name, email, role, password_hash
		FROM users
		WHERE email = :email
		LIMIT 1
	");
	$stmt->execute([':email' => $lookup]);
	$user = $stmt->fetch();

	if (!$user || !hash_equals($user['password_hash'], $hash)) {
		http_response_code(401);
		echo json_encode(['error' => 'Credenciais inválidas.'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	$token = bin2hex(random_bytes(24));
	$upd = $pdo->prepare("UPDATE users SET session_token = :token WHERE id = :id");
	$upd->execute([':token' => $token, ':id' => $user['id']]);

	setAuthCookie($token);
	echo json_encode([
		'ok' => true,
		'user' => [
			'id' => (int) $user['id'],
			'name' => $user['name'],
			'email' => $user['email'],
			'role' => $user['role']
		]
	], JSON_UNESCAPED_UNICODE);
	exit;
}

http_response_code(405);
echo json_encode(['error' => 'Método não permitido.']);
