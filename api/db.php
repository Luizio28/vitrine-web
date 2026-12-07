<?php
$dbPath = __DIR__ . DIRECTORY_SEPARATOR . 'euna3d.sqlite';

try {
	$pdo = new PDO('sqlite:' . $dbPath);
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	$pdo->exec('PRAGMA foreign_keys = ON;');

	$pdo->exec("
		CREATE TABLE IF NOT EXISTS products (
			id TEXT PRIMARY KEY,
			title TEXT NOT NULL,
			price REAL NOT NULL,
			status TEXT NOT NULL CHECK(status IN ('pronta', 'encomenda')),
			categories_json TEXT NOT NULL,
			image TEXT NOT NULL,
			stock INTEGER NOT NULL DEFAULT 10
		)
	");

	$pdo->exec("
		CREATE TABLE IF NOT EXISTS users (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			name TEXT NOT NULL,
			email TEXT NOT NULL UNIQUE,
			password_hash TEXT NOT NULL,
			role TEXT NOT NULL CHECK(role IN ('buyer', 'admin')),
			session_token TEXT DEFAULT NULL,
			created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
		)
	");

	$pdo->exec("
		CREATE TABLE IF NOT EXISTS cart_items (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			user_id INTEGER NOT NULL,
			product_id TEXT NOT NULL,
			color TEXT DEFAULT NULL,
			quantity INTEGER NOT NULL DEFAULT 1,
			FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
			FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
		)
	");

	$pdo->exec("
		CREATE TABLE IF NOT EXISTS orders (
			id INTEGER PRIMARY KEY AUTOINCREMENT,
			user_id INTEGER NOT NULL,
			customer_name TEXT NOT NULL,
			customer_email TEXT NOT NULL,
			delivery_mode TEXT NOT NULL,
			address TEXT DEFAULT NULL,
			notes TEXT DEFAULT NULL,
			items_json TEXT NOT NULL,
			total REAL NOT NULL,
			status TEXT NOT NULL DEFAULT 'processing' CHECK(status IN ('processing', 'dispatched', 'finished', 'canceled')),
			created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
			FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
		)
	");

	// Ensure existing databases have the 'address' column
	$orderCols = $pdo->query("PRAGMA table_info(orders)")->fetchAll();
	$colNames = array_column($orderCols, 'name');
	if (!in_array('address', $colNames, true)) {
		$pdo->exec("ALTER TABLE orders ADD COLUMN address TEXT DEFAULT NULL");
	}

	// Seed default admin ('admin' / 'admin') and sample buyer (no cart items seeded)
	$adminHash = hash('sha256', 'admin');
	$stmtUser = $pdo->prepare("
		INSERT OR IGNORE INTO users (name, email, password_hash, role)
		VALUES (:name, :email, :password_hash, :role)
	");
	$stmtUser->execute([
		':name' => 'Administrador Euna3D',
		':email' => 'admin',
		':password_hash' => $adminHash,
		':role' => 'admin'
	]);
	$stmtUser->execute([
		':name' => 'Cliente Teste',
		':email' => 'cliente@euna3d.local',
		':password_hash' => hash('sha256', '123456'),
		':role' => 'buyer'
	]);

	// Seed all 44 products mapped to existing files in img/produtos/
	$count = (int) $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
	if ($count === 0) {
		$initialProducts = [
			['squirtle', 'Squirtle', 50, 'encomenda', ['Pokémon'], '../img/produtos/squirtle.jpg', 10],
			['luminaria-personalizada-com-fotos', 'Luminária Personalizada com Fotos', 150, 'encomenda', ['Decoração'], '../img/produtos/morte-com-gatinho.webp', 10],
			['chaveiro-potter', 'Chaveiro Potter', 18, 'pronta', ['Chaveiro'], '../img/produtos/chaveiro-capitao-america.webp', 15],
			['suporte-tier-4', 'Suporte Tier 4', 120, 'encomenda', ['Feirinha'], '../img/produtos/suporte-bulbassaur.jpg', 10],
			['gardevoir-20cm', 'Gardevoir 20cm', 80, 'encomenda', ['Pokémon'], '../img/produtos/gardevoir-20cm.jpg', 10],
			['charizard-decorativo', 'Charizard Decorativo', 48, 'encomenda', ['Pokémon', 'Decoração'], '../img/produtos/charizard-decorativo.jpg', 10],
			['deck-box', 'Deck Box', 90, 'encomenda', ['Magic', 'Pokémon'], '../img/produtos/deckbox-pokemon.jpg', 10],
			['furia-da-luz', 'Chaveiro Fúria da Luz', 15, 'pronta', ['Chaveiro'], '../img/produtos/chaveiro-furia-da-noite.webp', 15],
			['porta-alianca', 'Porta Aliança', 10, 'encomenda', ['Chaveiro'], '../img/produtos/clickers-fofos.jpg', 10],
			['hello-kitty-x-godzilla-9cm', 'Hello Kitty x Godzilla 9cm', 60, 'pronta', ['Outros'], '../img/produtos/hello-kitty-x-godzilla-9cm.webp', 8],
			['marca-pagina-gothic-raven', 'Marca-Página Gothic Raven Skull & Roses', 15, 'encomenda', ['Outros'], '../img/produtos/marca-pagina-gothic-raven-skull-roses.webp', 10],
			['chaveiro-chapeu-seletor', 'Chaveiro Chapéu Seletor', 10, 'pronta', ['Chaveiro'], '../img/produtos/chaveiro-capitao-america.webp', 15],
			['jesus-sentado-5cm', 'Jesus Sentado – Faixa Vermelha 5cm', 12, 'pronta', ['Religioso'], '../img/produtos/morte-com-gatinho.webp', 12],
			['suporte-gta-vi', 'Suporte GTA VI', 160, 'pronta', ['Setup'], '../img/produtos/suporte-controle-para-2-controles-gta-vi.webp', 6],
			['pikachu-10cm', 'Pikachu 10cm', 50, 'encomenda', ['Pokémon'], '../img/produtos/pikachu-10-cm.jpg', 10],
			['macca-the-gator', 'Macca the Gator', 210, 'encomenda', ['Decoração'], '../img/produtos/charizard-decorativo.jpg', 10],
			['le-boudoir-caixa-de-joias', 'Le Boudoir – Playset Caixa de Joias', 130, 'encomenda', ['Decoração'], '../img/produtos/marca-pagina-gothic-raven-skull-roses.webp', 10],
			['deck-box-gride', 'Deck Box Gride', 50, 'encomenda', ['Pokémon'], '../img/produtos/deckbox-pokemon.jpg', 10],
			['charmander-fofo', 'Charmander Fofo', 50, 'encomenda', ['Pokémon'], '../img/produtos/charizard-decorativo.jpg', 10],
			['flor-minecraft-10cm', 'Flor Minecraft 10cm', 25, 'encomenda', ['Setup'], '../img/produtos/flor-minecraft-10cm.webp', 10],
			['chaveiro-furia-da-noite', 'Chaveiro Fúria da Noite', 15, 'pronta', ['Chaveiro'], '../img/produtos/chaveiro-furia-da-noite.webp', 15],
			['chaveiro-flexivel-homem-aranha', 'Chaveiro Flexível Homem-Aranha', 12, 'encomenda', ['Chaveiro'], '../img/produtos/chaveiro-capitao-america.webp', 10],
			['pokemon-janela-grande', 'Pokémon Janela Grande', 100, 'encomenda', ['Pokémon'], '../img/produtos/pokemon-janela-grande.jpg', 10],
			['chaveiro-articulado-homem-de-ferro', 'Chaveiro Articulado Homem de Ferro', 12, 'pronta', ['Chaveiro'], '../img/produtos/chaveiro-capitao-america.webp', 15],
			['suporte-2-controles-gta-vi', 'Suporte para 2 Controles GTA VI', 180, 'encomenda', ['Setup'], '../img/produtos/suporte-controle-para-2-controles-gta-vi.webp', 10],
			['suporte-bulbassaur', 'Suporte Bulbasaur', 150, 'encomenda', ['Pokémon', 'Setup'], '../img/produtos/suporte-bulbassaur.jpg', 10],
			['bulbassauro-16cm', 'Bulbasaur 16cm', 80, 'encomenda', ['Pokémon'], '../img/produtos/bulbassauro-16-cm.jpg', 10],
			['morte-com-gatinho', 'Morte com Gatinho', 20, 'encomenda', ['Decoração'], '../img/produtos/morte-com-gatinho.webp', 10],
			['chaveiro-miranha-articulado', 'Chaveiro Miranha Articulado', 15, 'encomenda', ['Chaveiro'], '../img/produtos/chaveiro-capitao-america.webp', 10],
			['kit-monster', 'Kit Monster', 70, 'encomenda', ['Outros'], '../img/produtos/clickers-fofos.jpg', 10],
			['deckbox-magic-com-trava', 'Deck Box Magic com Trava', 125, 'encomenda', ['Magic'], '../img/produtos/deckbox-pokemon.jpg', 10],
			['deck-box-quatro-decks', 'Deck Box para Quatro Decks', 170, 'encomenda', ['Magic', 'Pokémon'], '../img/produtos/deckbox-pokemon.jpg', 10],
			['suporte-ghost-face', 'Suporte Ghost Face Fone + Controle', 110, 'encomenda', ['Setup'], '../img/produtos/suporte-controle-para-2-controles-gta-vi.webp', 10],
			['expositor-pokemon-simples', 'Expositor Pokémon Simples', 10, 'pronta', ['Pokémon'], '../img/produtos/pokemon-janela-grande.jpg', 12],
			['deckbox-magic-simples', 'Deck Box Magic Simples', 40, 'encomenda', ['Magic'], '../img/produtos/deckbox-pokemon.jpg', 10],
			['chaveiro-capitao-america', 'Chaveiro Capitão América', 8, 'encomenda', ['Chaveiro'], '../img/produtos/chaveiro-capitao-america.webp', 10],
			['ultra-ball-gigante', 'Ultra Ball Gigante (Bulking)', 230, 'encomenda', ['Pokémon'], '../img/produtos/bulking-gigante-ultra-ball.jpg', 10],
			['clickers-fofos', 'Clickers Fofos', 15, 'pronta', ['Chaveiro'], '../img/produtos/clickers-fofos.jpg', 15],
			['chaveiro-doutor-destino', 'Chaveiro Doutor Destino', 12, 'encomenda', ['Chaveiro'], '../img/produtos/chaveiro-capitao-america.webp', 10],
			['suporte-controle-gta-vi', 'Suporte Controle GTA VI', 50, 'encomenda', ['Setup'], '../img/produtos/suporte-controle-para-2-controles-gta-vi.webp', 10],
			['suporte-broca-nail', 'Suporte Broca Nail', 100, 'encomenda', ['Outros'], '../img/produtos/suporte-bulbassaur.jpg', 10],
			['deckbox-pokemon', 'Deck Box Pokémon', 60, 'encomenda', ['Pokémon'], '../img/produtos/deckbox-pokemon.jpg', 10],
			['hello-kitty-x-godzilla-16cm', 'Hello Kitty x Godzilla 16cm', 120, 'encomenda', ['Outros'], '../img/produtos/hello-kitty-x-godzilla-16cm.webp', 10],
			['suporte-headfone', 'Suporte Headfone', 35, 'encomenda', ['Setup'], '../img/produtos/suporte-controle-para-2-controles-gta-vi.webp', 10]
		];

		$pdo->beginTransaction();
		$stmt = $pdo->prepare("
			INSERT INTO products (id, title, price, status, categories_json, image, stock)
			VALUES (:id, :title, :price, :status, :categories_json, :image, :stock)
		");

		foreach ($initialProducts as [$id, $title, $price, $status, $cats, $image, $stock]) {
			$stmt->execute([
				':id' => $id,
				':title' => $title,
				':price' => $price,
				':status' => $status,
				':categories_json' => json_encode($cats, JSON_UNESCAPED_UNICODE),
				':image' => $image,
				':stock' => $stock
			]);
		}
		$pdo->commit();
	}
} catch (PDOException $e) {
	http_response_code(500);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['error' => 'Erro no banco SQLite: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
	exit;
}

function getCurrentUser(PDO $pdo): ?array {
	$token = $_COOKIE['euna3d_token'] ?? '';
	if (!is_string($token) || strlen($token) < 16) {
		return null;
	}
	$stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE session_token = :token LIMIT 1");
	$stmt->execute([':token' => $token]);
	$user = $stmt->fetch();
	return $user ?: null;
}

function setAuthCookie(string $token): void {
	setcookie('euna3d_token', $token, [
		'expires' => time() + 60 * 60 * 24 * 7,
		'path' => '/',
		'httponly' => true,
		'samesite' => 'Lax'
	]);
}

function clearAuthCookie(): void {
	setcookie('euna3d_token', '', [
		'expires' => time() - 3600,
		'path' => '/',
		'httponly' => true,
		'samesite' => 'Lax'
	]);
}
