const ORDER_STATUSES = ['processing', 'dispatched', 'finished', 'canceled'];
const ORDER_STATUS_LABEL = {
	processing: 'Em processamento',
	dispatched: 'Enviado',
	finished: 'Concluído',
	canceled: 'Cancelado'
};
const USER_ROLE_LABEL = {
	admin: 'Administrador',
	customer: 'Cliente',
	user: 'Cliente'
};

let currentUser = null;
let products = [];

const $ = id => document.getElementById(id);

function escapeHtml(str) {
	const div = document.createElement('div');
	div.textContent = str ?? '';
	return div.innerHTML;
}

function formatBRL(v) {
	return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function showToast(msg) {
	const el = document.createElement('div');
	el.className = 'toast';
	el.textContent = msg;
	$('toastContainer').appendChild(el);
	setTimeout(() => el.remove(), 2600);
}

async function safeJson(url) {
	const res = await fetch(url, { credentials: 'same-origin' });
	const text = await res.text();
	try {
		return { ok: res.ok, status: res.status, data: JSON.parse(text) };
	} catch {
		return { ok: false, status: res.status, data: { error: text || `HTTP ${res.status}` } };
	}
}

async function init() {
	try {
		const auth = await safeJson('../api/auth.php');
		currentUser = (auth.data && auth.data.user) || null;

		if (!currentUser || currentUser.role !== 'admin') {
			$('adminUserInfo').textContent = 'Acesso restrito a administradores';
			$('adminGate').hidden = false;
			$('adminPanel').hidden = true;
			return;
		}

		$('adminGate').hidden = true;
		$('adminPanel').hidden = false;
		$('adminUserInfo').textContent = `Logado como ${currentUser.name} (${currentUser.email})`;

		bindEvents();
		await Promise.all([loadProducts(), loadOrders(), loadUsers()]);
	} catch (err) {
		console.error(err);
		$('adminUserInfo').textContent = 'Erro ao inicializar o painel admin';
		$('adminGate').hidden = false;
		$('adminPanel').hidden = true;
	}
}

async function loadProducts() {
	const res = await safeJson('../api/products.php');
	products = Array.isArray(res.data) ? res.data : [];
	renderProducts();
}

function renderProducts() {
	$('productsCount').textContent = `${products.length} produtos`;
	if (!products.length) {
		$('productsTableBody').innerHTML = `<tr><td colspan="6" class="muted">Nenhum produto encontrado.</td></tr>`;
		return;
	}
	$('productsTableBody').innerHTML = products.map(p => `
		<tr>
			<td>
				<strong>${escapeHtml(p.title)}</strong><br>
				<span class="muted">${escapeHtml(p.id)}</span>
			</td>
			<td>${escapeHtml((p.categories || []).join(', '))}</td>
			<td>${formatBRL(p.price)}</td>
			<td><span class="badge ${p.status === 'pronta' ? 'badge-ok' : 'badge-warn'}">${p.status === 'pronta' ? 'Pronta entrega' : 'Sob encomenda'}</span></td>
			<td>${Number(p.stock ?? 0)}</td>
			<td>
				<div class="table-actions">
					<button type="button" class="btn btn-sm" data-edit="${escapeHtml(p.id)}">Editar</button>
					<button type="button" class="btn btn-danger btn-sm" data-del="${escapeHtml(p.id)}">Excluir</button>
				</div>
			</td>
		</tr>
	`).join('');
}

async function loadOrders() {
	const res = await safeJson('../api/orders.php');
	const orders = Array.isArray(res.data) ? res.data : [];
	$('ordersCount').textContent = `${orders.length} pedidos`;

	if (!orders.length) {
		$('ordersTableBody').innerHTML = `<tr><td colspan="7" class="muted">Nenhum pedido registrado.</td></tr>`;
		return;
	}

	$('ordersTableBody').innerHTML = orders.map(o => {
		let items = [];
		try { items = JSON.parse(o.items_json) || []; } catch {}
		const summary = items.map(i => `${i.quantity}x ${i.title}${i.color ? ` (${i.color})` : ''}`).join(', ');
		const currentStatus = ORDER_STATUSES.includes(o.status) ? o.status : 'processing';

		const optionsHtml = ORDER_STATUSES.map(st =>
			`<option value="${st}" ${st === currentStatus ? 'selected' : ''}>${ORDER_STATUS_LABEL[st] || st}</option>`
		).join('');

		return `
			<tr>
				<td>#${o.id}</td>
				<td>
					<strong>${escapeHtml(o.customer_name)}</strong><br>
					<span class="muted">${escapeHtml(o.customer_email)}</span>
				</td>
				<td>
					${escapeHtml(o.delivery_mode)}
					${o.address ? `<br><span class="muted">End.: ${escapeHtml(o.address)}</span>` : ''}
				</td>
				<td>
					<div>${escapeHtml(summary)}</div>
					${o.notes ? `<div class="muted">Obs.: ${escapeHtml(o.notes)}</div>` : ''}
				</td>
				<td><strong>${formatBRL(o.total)}</strong></td>
				<td>
					<select class="form-control order-status-select" data-order-id="${o.id}" aria-label="Status do pedido #${o.id}" style="min-width:135px;">
						${optionsHtml}
					</select>
				</td>
				<td><span class="muted">${escapeHtml(o.created_at)}</span></td>
			</tr>
		`;
	}).join('');
}

async function loadUsers() {
	const res = await safeJson('../api/users.php');
	const users = Array.isArray(res.data) ? res.data : [];
	$('usersCount').textContent = `${users.length} usuários`;

	if (!users.length) {
		$('usersTableBody').innerHTML = `<tr><td colspan="5" class="muted">Nenhum usuário encontrado.</td></tr>`;
		return;
	}

	$('usersTableBody').innerHTML = users.map(u => `
		<tr>
			<td>${u.id}</td>
			<td>${escapeHtml(u.name)}</td>
			<td>${escapeHtml(u.email)}</td>
			<td><span class="badge ${u.role === 'admin' ? 'badge-warn' : 'badge-ok'}">${escapeHtml(USER_ROLE_LABEL[u.role] || u.role)}</span></td>
			<td><span class="muted">${escapeHtml(u.created_at)}</span></td>
		</tr>
	`).join('');
}

function bindEvents() {
	$('logoutBtn').addEventListener('click', async () => {
		await fetch('../api/auth.php', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'same-origin',
			body: JSON.stringify({ action: 'logout' })
		});
		window.location.href = '../login/';
	});

	function setImagePreview(src, label) {
		const fallback = '../img/produtos/squirtle.jpg';
		const cleanSrc = src || fallback;
		$('prodImage').value = cleanSrc;
		$('prodImagePreview').src = cleanSrc;
		$('prodImageName').textContent = label || cleanSrc;
	}

	$('prodImageFile').addEventListener('change', (e) => {
		const file = e.target.files && e.target.files[0];
		if (!file) return;
		const objectUrl = URL.createObjectURL(file);
		$('prodImagePreview').src = objectUrl;
		$('prodImageName').textContent = file.name;
	});

	$('resetFormBtn').addEventListener('click', () => {
		$('editingId').value = '';
		$('prodId').disabled = false;
		$('prodId').value = '';
		$('prodTitle').value = '';
		$('prodPrice').value = '';
		$('prodStock').value = '10';
		$('prodStatus').value = 'encomenda';
		$('prodImageFile').value = '';
		setImagePreview('../img/produtos/squirtle.jpg');
		$('prodCategories').value = 'Outros';
		$('formHeading').textContent = 'Novo produto';
	});

	$('productForm').addEventListener('submit', async (e) => {
		e.preventDefault();
		const editingId = $('editingId').value.trim();
		const fileInput = $('prodImageFile');
		const file = fileInput.files && fileInput.files[0];

		const formData = new FormData();
		formData.append('id', editingId || $('prodId').value.trim());
		formData.append('title', $('prodTitle').value.trim());
		formData.append('price', String(parseFloat($('prodPrice').value)));
		formData.append('stock', String(parseInt($('prodStock').value, 10)));
		formData.append('status', $('prodStatus').value);
		formData.append('image', $('prodImage').value.trim());
		formData.append('categories', $('prodCategories').value.trim());
		if (editingId) {
			formData.append('_method', 'PUT');
		}
		if (file) {
			formData.append('imageFile', file);
		}

		const res = await fetch('../api/products.php', {
			method: 'POST',
			credentials: 'same-origin',
			body: formData
		});
		const text = await res.text();
		let data = {};
		try { data = JSON.parse(text); } catch { data = { error: text }; }

		if (!res.ok) {
			showToast(data.error || 'Erro ao salvar produto');
			return;
		}
		showToast(editingId ? 'Produto atualizado!' : 'Produto criado!');
		$('resetFormBtn').click();
		await loadProducts();
	});

	$('productsTableBody').addEventListener('click', async (e) => {
		const editId = e.target.dataset.edit;
		const delId = e.target.dataset.del;

		if (editId) {
			const p = products.find(item => item.id === editId);
			if (!p) return;
			$('editingId').value = p.id;
			$('prodId').value = p.id;
			$('prodId').disabled = true;
			$('prodTitle').value = p.title;
			$('prodPrice').value = p.price;
			$('prodStock').value = p.stock;
			$('prodStatus').value = p.status;
			$('prodImageFile').value = '';
			setImagePreview(p.image);
			$('prodCategories').value = (p.categories || []).join(', ');
			$('formHeading').textContent = `Editando: ${p.title}`;
			window.scrollTo({ top: 0, behavior: 'smooth' });
		}

		if (delId) {
			if (!confirm(`Excluir o produto "${delId}"?`)) return;
			const res = await fetch(`../api/products.php?id=${encodeURIComponent(delId)}`, {
				method: 'DELETE',
				credentials: 'same-origin'
			});
			if (res.ok) {
				showToast('Produto excluído');
				await loadProducts();
			}
		}
	});

	$('ordersTableBody').addEventListener('change', async (e) => {
		const select = e.target.closest('.order-status-select');
		if (!select) return;

		const orderId = Number(select.dataset.orderId);
		const status = select.value;

		const res = await fetch('../api/orders.php', {
			method: 'PUT',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'same-origin',
			body: JSON.stringify({ orderId, status })
		});
		const data = await res.json();
		if (!res.ok) {
			showToast(data.error || 'Erro ao atualizar status do pedido');
			await loadOrders();
			return;
		}
		showToast(`Pedido #${orderId} atualizado para "${ORDER_STATUS_LABEL[status] || status}"`);
	});
}

init();
