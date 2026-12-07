const $ = id => document.getElementById(id);

function showToast(msg) {
	const c = $('toastContainer');
	const t = document.createElement('div');
	t.className = 'toast';
	t.textContent = msg;
	c.appendChild(t);
	setTimeout(() => {
		t.style.opacity = '0';
		t.style.transform = 'translateX(100%)';
		setTimeout(() => t.remove(), 300);
	}, 2500);
}

function renderSession(user) {
	const banner = $('sessionBanner');
	const adminHeaderLink = $('adminHeaderLink');
	const sessionAdminBtn = $('sessionAdminBtn');

	if (!user) {
		banner.hidden = true;
		adminHeaderLink.hidden = true;
		sessionAdminBtn.hidden = true;
		return;
	}

	banner.hidden = false;
	$('sessionRoleLabel').textContent = user.role === 'admin' ? 'Administrador' : 'Comprador';
	$('sessionUserText').textContent = `${user.name} (${user.email})`;
	const isAdmin = user.role === 'admin';
	adminHeaderLink.hidden = !isAdmin;
	sessionAdminBtn.hidden = !isAdmin;
}

async function checkSession() {
	try {
		const res = await fetch('../api/auth.php');
		const data = await res.json();
		renderSession(data.user || null);
	} catch {
		renderSession(null);
	}
}

$('loginForm').addEventListener('submit', async (e) => {
	e.preventDefault();
	const res = await fetch('../api/auth.php', {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify({
			action: 'login',
			email: $('loginEmail').value.trim(),
			password: $('loginPassword').value
		})
	});
	const data = await res.json();
	if (!res.ok) {
		showToast(data.error || 'Falha no login');
		return;
	}
	showToast(`Bem-vindo, ${data.user.name}!`);
	renderSession(data.user);
	setTimeout(() => {
		window.location.href = data.user.role === 'admin' ? '../admin/' : '../catalog/';
	}, 500);
});

$('registerForm').addEventListener('submit', async (e) => {
	e.preventDefault();
	const res = await fetch('../api/auth.php', {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify({
			action: 'register',
			name: $('regName').value.trim(),
			email: $('regEmail').value.trim(),
			password: $('regPassword').value
		})
	});
	const data = await res.json();
	if (!res.ok) {
		showToast(data.error || 'Erro ao cadastrar');
		return;
	}
	showToast('Conta criada! Redirecionando ao catálogo...');
	setTimeout(() => {
		window.location.href = '../catalog/';
	}, 500);
});

$('logoutBtn').addEventListener('click', async () => {
	await fetch('../api/auth.php', {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify({ action: 'logout' })
	});
	renderSession(null);
	showToast('Você saiu da conta');
});

window.addEventListener('DOMContentLoaded', checkSession);
