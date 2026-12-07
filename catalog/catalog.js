const MAX_PRICE = 250;

const CATEGORIES = {
	'Chaveiro': '',
	'Decoração': '',
	'Feirinha': '',
	'Magic': '',
	'Pokémon': '',
	'Religioso': '',
	'Setup': '',
	'Outros': ''
};

const FILAMENT_COLORS = [
	{ name: 'Cores originais', hex: 'conic-gradient(#ef4444, #f59e0b, #22c55e, #3b82f6, #a855f7, #ef4444)' },
	{ name: 'Preto', hex: '#111827' },
	{ name: 'Branco', hex: '#f8fafc' },
	{ name: 'Roxo', hex: '#7c3aed' },
	{ name: 'Laranja', hex: '#f97316' },
	{ name: 'Vermelho', hex: '#dc2626' },
	{ name: 'Azul', hex: '#2563eb' },
	{ name: 'Verde', hex: '#16a34a' },
	{ name: 'Amarelo', hex: '#facc15' },
	{ name: 'Rosa', hex: '#ec4899' }
];

const STATUS_LABEL = {
	pronta: 'Pronta entrega',
	encomenda: 'Sob encomenda'
};

const ORDER_STATUS_LABEL = {
	processing: 'Em processamento',
	dispatched: 'Enviado',
	finished: 'Concluído',
	canceled: 'Cancelado'
};

let PRODUCTS = [];
let currentUser = null;

let state = {
	searchQuery: '',
	selectedCategories: [],
	status: 'todos',
	maxPrice: MAX_PRICE,
	sortBy: 'default',
	cart: [],
	activeProduct: {
		product: null,
		color: FILAMENT_COLORS[0].name,
		quantity: 1
	}
};

const $ = id => document.getElementById(id);

const catalogGrid = $('catalogGrid');
const searchInput = $('searchInput');
const categoryFiltersContainer = $('categoryFilters');
const categoryStrip = $('categoryStrip');
const statusFilter = $('statusFilter');
const priceRange = $('priceRange');
const priceRangeValue = $('priceRangeValue');
const resetFiltersBtn = $('resetFilters');
const resultsCount = $('resultsCount');
const sortSelect = $('sortSelect');

const productModal = $('productModal');
const modalPreviewImg = $('modalPreviewImg');
const modalProductTitle = $('modalProductTitle');
const modalProductCategory = $('modalProductCategory');
const modalStatus = $('modalStatus');
const modalStatusInfo = $('modalStatusInfo');
const modalStockInfo = $('modalStockInfo');
const colorGroup = $('colorGroup');
const colorSelector = $('colorSelector');
const colorName = $('colorName');
const qtyValue = $('qtyValue');
const modalPrice = $('modalPrice');
const addToCartBtn = $('addToCartBtn');

const cartBadge = $('cartBadge');
const cartDrawer = $('cartDrawer');
const drawerOverlay = $('drawerOverlay');
const cartItemsContainer = $('cartItemsContainer');
const cartTotalItems = $('cartTotalItems');
const cartLeadTime = $('cartLeadTime');
const cartSubtotal = $('cartSubtotal');

const checkoutModal = $('checkoutModal');
const orderForm = $('orderForm');
const deliveryModeSelect = $('deliveryMode');
const deliveryAddressGroup = $('deliveryAddressGroup');
const deliveryAddressInput = $('deliveryAddress');

window.addEventListener('DOMContentLoaded', async () => {
	setupEventListeners();
	syncDeliveryAddressField();
	await loadUserSession();
	await loadProductsFromDB();
	await loadUserCart();
	await loadMyOrders();
	initStoreInfo();
	initFilters();
	renderCatalog();
	updateCartUI();
});

function escapeHtml(str) {
	const div = document.createElement('div');
	div.textContent = str ?? '';
	return div.innerHTML;
}

function syncDeliveryAddressField() {
	const isDelivery = deliveryModeSelect.value === 'Entrega';
	deliveryAddressGroup.hidden = !isDelivery;
	deliveryAddressInput.required = isDelivery;
	if (!isDelivery) {
		deliveryAddressInput.value = '';
	}
}

function syncAuthNav() {
	const navLogin = $('navLoginLink');
	const navLogout = $('navLogoutBtn');
	const navAdmin = $('navAdminLink');
	const footerLogin = $('footerLoginLink');

	if (currentUser) {
		if (navLogin) navLogin.remove();
		if (footerLogin) footerLogin.remove();
		if (navLogout) navLogout.hidden = false;
		if (navAdmin) navAdmin.hidden = currentUser.role !== 'admin';
		if (currentUser.name && !$('customerName').value) {
			$('customerName').value = currentUser.name;
		}
		$('cartAccountLabel').textContent = currentUser.email;
	} else {
		if (navLogin) navLogin.hidden = false;
		if (footerLogin) footerLogin.hidden = false;
		if (navLogout) navLogout.hidden = true;
		if (navAdmin) navAdmin.hidden = true;
		$('cartAccountLabel').textContent = 'Não autenticado';
	}
}

async function loadUserSession() {
	try {
		const res = await fetch('../api/auth.php', { credentials: 'same-origin' });
		const data = await res.json();
		currentUser = data.user || null;
	} catch {
		currentUser = null;
	}
	syncAuthNav();
}

async function loadProductsFromDB() {
	try {
		const res = await fetch('../api/products.php', { credentials: 'same-origin' });
		if (!res.ok) throw new Error(`HTTP ${res.status}`);
		const data = await res.json();
		if (Array.isArray(data)) {
			PRODUCTS = data;
		}
	} catch (err) {
		console.error('Erro ao carregar produtos:', err);
		catalogGrid.innerHTML = `
			<div class="empty-state">
				<h3>Erro ao carregar o catálogo</h3>
				<p>Verifique se o servidor PHP está rodando e se o banco SQLite está acessível.</p>
			</div>
		`;
	}
}

function formatBRL(value) {
	return Number(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
}

function normalize(text) {
	return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

async function loadUserCart() {
	state.cart = [];
	if (!currentUser) return;

	try {
		const res = await fetch('../api/cart.php', { credentials: 'same-origin' });
		if (res.ok) {
			const rows = await res.json();
			if (Array.isArray(rows)) {
				state.cart = rows.filter(item => PRODUCTS.some(p => p.id === item.productId));
			}
		}
	} catch (err) {
		console.error('Erro ao carregar carrinho do usuário:', err);
	}
}

async function loadMyOrders() {
	const box = $('myOrdersContainer');
	if (!box) return;

	if (!currentUser) {
		box.innerHTML = `<p class="muted-small">Faça <a href="../login/">login</a> para ver ou registrar pedidos na sua conta.</p>`;
		return;
	}

	try {
		const res = await fetch('../api/orders.php', { credentials: 'same-origin' });
		if (!res.ok) {
			box.innerHTML = `<p class="muted-small">Não foi possível carregar os pedidos.</p>`;
			return;
		}
		const orders = await res.json();
		if (!Array.isArray(orders) || orders.length === 0) {
			box.innerHTML = `<p class="muted-small">Você ainda não possui pedidos registrados.</p>`;
			return;
		}

		box.innerHTML = `<div style="display:flex; flex-direction:column; gap:0.75rem;">` + orders.map(o => {
			let items = [];
			try { items = JSON.parse(o.items_json) || []; } catch {}
			const summary = items.map(i => `${i.quantity}x ${i.title}${i.color ? ` (${i.color})` : ''}`).join(', ');
			const statusText = ORDER_STATUS_LABEL[o.status] || o.status || 'Em processamento';
			return `
				<div class="cart-item" style="flex-direction:column; gap:0.25rem;">
					<div style="display:flex; justify-content:space-between; gap:0.5rem; flex-wrap:wrap;">
						<strong>Pedido #${o.id} — ${escapeHtml(o.customer_name)}</strong>
						<span class="accent" style="font-weight:800;">${formatBRL(o.total)}</span>
					</div>
					<div class="cart-item-meta">Status: <strong>${escapeHtml(statusText)}</strong> · ${escapeHtml(o.delivery_mode)} · ${escapeHtml(o.created_at)}</div>
					${o.address ? `<div class="muted-small">Endereço: ${escapeHtml(o.address)}</div>` : ''}
					<div class="muted-small">${escapeHtml(summary)}</div>
					${o.notes ? `<div class="muted-small">Obs.: ${escapeHtml(o.notes)}</div>` : ''}
				</div>
			`;
		}).join('') + `</div>`;
	} catch {
		box.innerHTML = `<p class="muted-small">Erro ao carregar pedidos.</p>`;
	}
}

function getProduct(id) {
	return PRODUCTS.find(p => p.id === id);
}

function initStoreInfo() {
	if (PRODUCTS.length === 0) return;

	const ready = PRODUCTS.filter(p => p.status === 'pronta').length;
	const minPrice = Math.min(...PRODUCTS.map(p => Number(p.price)));
	$('heroStats').innerHTML = `
		<li><strong>${PRODUCTS.length}</strong> peças no catálogo</li>
		<li><strong>${ready}</strong> a pronta entrega</li>
		<li>a partir de <strong>${formatBRL(minPrice)}</strong></li>
	`;
}

function initFilters() {
	const counts = {};
	PRODUCTS.forEach(p => (p.categories || []).forEach(cat => {
		counts[cat] = (counts[cat] || 0) + 1;
	}));

	const categories = Object.keys(CATEGORIES).filter(cat => counts[cat]);

	categoryFiltersContainer.innerHTML = categories.map(cat => `
		<label class="checkbox-label">
			<input type="checkbox" value="${cat}" class="cat-checkbox">
			<span>${CATEGORIES[cat] ? `${CATEGORIES[cat]} ` : ''}${cat}</span>
			<span class="count">${counts[cat]}</span>
		</label>
	`).join('');

	categoryStrip.innerHTML = `
		<button type="button" class="chip active" data-cat="">Tudo</button>
		${categories.map(cat => `<button type="button" class="chip" data-cat="${cat}">${CATEGORIES[cat] ? `${CATEGORIES[cat]} ` : ''}${cat}</button>`).join('')}
	`;
}

function getFilteredProducts() {
	const query = normalize(state.searchQuery);

	let filtered = PRODUCTS.filter(product => {
		const cats = Array.isArray(product.categories) ? product.categories : ['Outros'];
		const matchesSearch = !query ||
			normalize(product.title).includes(query) ||
			cats.some(cat => normalize(cat).includes(query));

		const matchesCategory = state.selectedCategories.length === 0 ||
			cats.some(cat => state.selectedCategories.includes(cat));

		const matchesStatus = state.status === 'todos' || product.status === state.status;
		const matchesPrice = Number(product.price) <= state.maxPrice;

		return matchesSearch && matchesCategory && matchesStatus && matchesPrice;
	});

	if (state.sortBy === 'price-asc') {
		filtered.sort((a, b) => Number(a.price) - Number(b.price));
	} else if (state.sortBy === 'price-desc') {
		filtered.sort((a, b) => Number(b.price) - Number(a.price));
	} else if (state.sortBy === 'name') {
		filtered.sort((a, b) => a.title.localeCompare(b.title, 'pt-BR'));
	}

	return filtered;
}

function renderCatalog() {
	const filtered = getFilteredProducts();
	resultsCount.textContent = `${filtered.length} de ${PRODUCTS.length} produtos`;

	if (filtered.length === 0) {
		catalogGrid.innerHTML = `
			<div class="empty-state">
				<h3>Nenhuma peça encontrada</h3>
				<p>Ajuste os filtros ou limpe a busca para ver todas as peças.</p>
			</div>
		`;
		return;
	}

	catalogGrid.innerHTML = filtered.map(product => {
		const cats = Array.isArray(product.categories) ? product.categories : ['Outros'];
		return `
			<article class="product-card">
				<button type="button" class="card-preview" data-open="${product.id}" aria-label="Ver detalhes de ${escapeHtml(product.title)}">
					<img src="${escapeHtml(product.image)}" alt="${escapeHtml(product.title)}" class="product-img" loading="lazy">
					<span class="status-badge ${product.status}">${STATUS_LABEL[product.status] || product.status}</span>
				</button>
				<div class="card-body">
					<div class="card-category">${escapeHtml(cats.join(' · '))}</div>
					<h4 class="card-title">${escapeHtml(product.title)}</h4>
					<div class="card-footer">
						<span class="price-val">${formatBRL(product.price)}</span>
						<button type="button" class="btn btn-outline btn-sm" data-open="${product.id}">
							${product.status === 'pronta' ? 'Adicionar' : 'Encomendar'}
						</button>
					</div>
				</div>
			</article>
		`;
	}).join('');
}

function syncCategoryUI() {
	document.querySelectorAll('.cat-checkbox').forEach(cb => {
		cb.checked = state.selectedCategories.includes(cb.value);
	});
	document.querySelectorAll('#categoryStrip .chip').forEach(chip => {
		const cat = chip.dataset.cat;
		const active = cat === '' ? state.selectedCategories.length === 0 :
			state.selectedCategories.length === 1 && state.selectedCategories[0] === cat;
		chip.classList.toggle('active', active);
	});
}

function openProduct(productId) {
	const product = getProduct(productId);
	if (!product) return;

	const a = state.activeProduct;
	a.product = product;
	a.quantity = 1;
	a.color = FILAMENT_COLORS[0].name;

	const cats = Array.isArray(product.categories) ? product.categories : ['Outros'];
	modalProductTitle.textContent = product.title;
	modalProductCategory.textContent = cats.map(cat => CATEGORIES[cat] ? `${CATEGORIES[cat]} ${cat}` : cat).join(' · ');
	modalPreviewImg.src = product.image;
	modalPreviewImg.alt = product.title;

	modalStatus.textContent = STATUS_LABEL[product.status] || product.status;
	modalStatus.className = `status-badge ${product.status}`;

	const isOrder = product.status === 'encomenda';
	modalStatusInfo.textContent = isOrder
		? 'Peça produzida sob encomenda em impressão 3D (FDM). Escolha a cor de preferência.'
		: 'Peça pronta para envio ou retirada. A cor é a da foto.';
	modalStockInfo.textContent = `Estoque registrado: ${product.stock} unidade(s)`;
	colorGroup.hidden = !isOrder;
	addToCartBtn.textContent = isOrder ? 'Adicionar encomenda' : 'Adicionar ao carrinho';

	colorSelector.innerHTML = FILAMENT_COLORS.map((c, i) => `
		<button type="button" class="color-swatch ${i === 0 ? 'active' : ''}" style="background: ${c.hex};" data-name="${c.name}" title="${c.name}" aria-label="${c.name}"></button>
	`).join('');

	updateModal();
	productModal.classList.add('active');
}

function updateModal() {
	const a = state.activeProduct;
	qtyValue.textContent = a.quantity;
	colorName.textContent = `· ${a.color}`;
	modalPrice.textContent = formatBRL(Number(a.product.price) * a.quantity);
}

function closeModal(modal) {
	modal.classList.remove('active');
}

async function addToCart() {
	if (!currentUser) {
		showToast('Faça login para adicionar itens ao seu carrinho');
		closeModal(productModal);
		setTimeout(() => { window.location.href = '../login/'; }, 600);
		return;
	}

	const a = state.activeProduct;
	const color = a.product.status === 'encomenda' ? a.color : null;

	const res = await fetch('../api/cart.php', {
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		credentials: 'same-origin',
		body: JSON.stringify({
			productId: a.product.id,
			color,
			quantity: a.quantity
		})
	});
	const data = await res.json();
	if (!res.ok) {
		showToast(data.error || 'Erro ao adicionar ao carrinho');
		return;
	}

	await loadUserCart();
	updateCartUI();
	closeModal(productModal);
	showToast(`${a.product.title} adicionado ao seu carrinho`);
}

function updateCartUI() {
	const totalCount = state.cart.reduce((sum, item) => sum + Number(item.quantity), 0);
	cartBadge.textContent = totalCount;

	if (!currentUser) {
		cartItemsContainer.innerHTML = `
			<div class="empty-state">
				<p>Entre na sua conta para usar o carrinho.</p>
				<p class="muted-small"><a href="../login/">Ir para a tela de login</a></p>
			</div>
		`;
		cartTotalItems.textContent = '0';
		cartLeadTime.textContent = '--';
		cartSubtotal.textContent = formatBRL(0);
		return;
	}

	if (state.cart.length === 0) {
		cartItemsContainer.innerHTML = `
			<div class="empty-state">
				<p>Seu carrinho está vazio.</p>
				<p class="muted-small">Escolha uma peça na coleção para começar.</p>
			</div>
		`;
		cartTotalItems.textContent = '0';
		cartLeadTime.textContent = '--';
		cartSubtotal.textContent = formatBRL(0);
		return;
	}

	let subtotal = 0;

	cartItemsContainer.innerHTML = state.cart.map(item => {
		const product = getProduct(item.productId) || item;
		const itemTotal = Number(product.price) * Number(item.quantity);
		subtotal += itemTotal;

		return `
			<div class="cart-item">
				<div class="cart-item-preview">
					<img src="${escapeHtml(product.image)}" alt="${escapeHtml(product.title)}">
				</div>
				<div class="cart-item-details">
					<div class="cart-item-title">${escapeHtml(product.title)}</div>
					<div class="cart-item-meta">${STATUS_LABEL[product.status] || product.status}${item.color ? ` • ${escapeHtml(item.color)}` : ''}</div>
					<div class="cart-item-price">${formatBRL(itemTotal)}</div>
					<div class="qty-control">
						<button class="qty-btn" data-qty="-1" data-dbid="${item.dbId}" aria-label="Diminuir">−</button>
						<span>${item.quantity}</span>
						<button class="qty-btn" data-qty="1" data-dbid="${item.dbId}" aria-label="Aumentar">+</button>
					</div>
				</div>
				<button class="remove-btn" data-remove="${item.dbId}" aria-label="Remover ${escapeHtml(product.title)}">✕</button>
			</div>
		`;
	}).join('');

	const hasOrder = state.cart.some(item => (getProduct(item.productId) || item).status === 'encomenda');
	cartTotalItems.textContent = totalCount;
	cartLeadTime.textContent = hasOrder ? 'Sob encomenda' : 'Pronta entrega';
	cartSubtotal.textContent = formatBRL(subtotal);
}

async function changeQty(dbId, delta) {
	if (!currentUser || !dbId) return;
	const res = await fetch('../api/cart.php', {
		method: 'PUT',
		headers: { 'Content-Type': 'application/json' },
		credentials: 'same-origin',
		body: JSON.stringify({ dbId: Number(dbId), delta })
	});
	if (res.ok) {
		await loadUserCart();
		updateCartUI();
	}
}

async function removeItem(dbId) {
	if (!currentUser || !dbId) return;
	const res = await fetch(`../api/cart.php?dbId=${Number(dbId)}`, {
		method: 'DELETE',
		credentials: 'same-origin'
	});
	if (res.ok) {
		await loadUserCart();
		updateCartUI();
		showToast('Item removido');
	}
}

function setupEventListeners() {
	searchInput.addEventListener('input', (e) => {
		state.searchQuery = e.target.value.trim();
		renderCatalog();
	});

	categoryFiltersContainer.addEventListener('change', () => {
		state.selectedCategories = Array.from(document.querySelectorAll('.cat-checkbox:checked')).map(cb => cb.value);
		syncCategoryUI();
		renderCatalog();
	});

	categoryStrip.addEventListener('click', (e) => {
		const chip = e.target.closest('.chip');
		if (!chip) return;
		state.selectedCategories = chip.dataset.cat ? [chip.dataset.cat] : [];
		syncCategoryUI();
		renderCatalog();
	});

	statusFilter.addEventListener('click', (e) => {
		const btn = e.target.closest('button');
		if (!btn) return;
		statusFilter.querySelectorAll('button').forEach(b => b.classList.toggle('active', b === btn));
		state.status = btn.dataset.status;
		renderCatalog();
	});

	priceRange.addEventListener('input', (e) => {
		state.maxPrice = parseFloat(e.target.value);
		priceRangeValue.textContent = `R$ ${state.maxPrice}`;
		renderCatalog();
	});

	sortSelect.addEventListener('change', (e) => {
		state.sortBy = e.target.value;
		renderCatalog();
	});

	resetFiltersBtn.addEventListener('click', () => {
		state.searchQuery = '';
		state.selectedCategories = [];
		state.status = 'todos';
		state.maxPrice = MAX_PRICE;
		state.sortBy = 'default';

		searchInput.value = '';
		priceRange.value = MAX_PRICE;
		priceRangeValue.textContent = `R$ ${MAX_PRICE}`;
		sortSelect.value = 'default';
		statusFilter.querySelectorAll('button').forEach(b => b.classList.toggle('active', b.dataset.status === 'todos'));

		syncCategoryUI();
		renderCatalog();
		showToast('Filtros limpos');
	});

	catalogGrid.addEventListener('click', (e) => {
		const trigger = e.target.closest('[data-open]');
		if (trigger) openProduct(trigger.dataset.open);
	});

	colorSelector.addEventListener('click', (e) => {
		const swatch = e.target.closest('.color-swatch');
		if (!swatch) return;
		colorSelector.querySelectorAll('.color-swatch').forEach(s => s.classList.toggle('active', s === swatch));
		state.activeProduct.color = swatch.dataset.name;
		updateModal();
	});

	$('qtyMinus').addEventListener('click', () => {
		state.activeProduct.quantity = Math.max(1, state.activeProduct.quantity - 1);
		updateModal();
	});

	$('qtyPlus').addEventListener('click', () => {
		state.activeProduct.quantity += 1;
		updateModal();
	});

	addToCartBtn.addEventListener('click', addToCart);
	$('closeProduct').addEventListener('click', () => closeModal(productModal));

	const openDrawer = () => {
		cartDrawer.classList.add('active');
		drawerOverlay.classList.add('active');
	};
	const closeDrawer = () => {
		cartDrawer.classList.remove('active');
		drawerOverlay.classList.remove('active');
	};

	$('cartTrigger').addEventListener('click', openDrawer);
	$('closeDrawer').addEventListener('click', closeDrawer);
	drawerOverlay.addEventListener('click', closeDrawer);

	cartItemsContainer.addEventListener('click', (e) => {
		const qtyBtn = e.target.closest('[data-qty]');
		if (qtyBtn) changeQty(qtyBtn.dataset.dbid, parseInt(qtyBtn.dataset.qty, 10));
		const removeBtn = e.target.closest('[data-remove]');
		if (removeBtn) removeItem(removeBtn.dataset.dbid);
	});

	deliveryModeSelect.addEventListener('change', syncDeliveryAddressField);

	$('checkoutBtn').addEventListener('click', () => {
		if (!currentUser) {
			showToast('Faça login para finalizar o pedido');
			setTimeout(() => { window.location.href = '../login/'; }, 600);
			return;
		}
		if (state.cart.length === 0) {
			showToast('Seu carrinho está vazio');
			return;
		}
		closeDrawer();
		syncDeliveryAddressField();
		checkoutModal.classList.add('active');
		$('customerName').focus();
	});

	$('closeCheckout').addEventListener('click', () => {
		closeModal(checkoutModal);
		openDrawer();
	});

	orderForm.addEventListener('submit', async (e) => {
		e.preventDefault();
		const customerName = $('customerName').value.trim();
		const deliveryMode = deliveryModeSelect.value;
		const address = deliveryAddressInput.value.trim();
		const notes = $('orderNotes').value.trim();

		if (deliveryMode === 'Entrega' && !address) {
			showToast('Preencha o endereço de entrega');
			deliveryAddressInput.focus();
			return;
		}

		const res = await fetch('../api/orders.php', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'same-origin',
			body: JSON.stringify({
				customerName,
				deliveryMode,
				address,
				notes
			})
		});
		const data = await res.json();
		if (!res.ok) {
			showToast(data.error || 'Erro ao registrar pedido');
			return;
		}

		deliveryAddressInput.value = '';
		$('orderNotes').value = '';
		syncDeliveryAddressField();
		state.cart = [];
		await loadProductsFromDB();
		await loadMyOrders();
		renderCatalog();
		updateCartUI();
		closeModal(checkoutModal);
		showToast(`Pedido #${data.orderId} registrado no banco!`);
	});

	$('navLogoutBtn').addEventListener('click', async () => {
		await fetch('../api/auth.php', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			credentials: 'same-origin',
			body: JSON.stringify({ action: 'logout' })
		});
		currentUser = null;
		window.location.href = '../login/';
	});

	[productModal, checkoutModal].forEach(modal => {
		modal.addEventListener('click', (e) => {
			if (e.target === modal) closeModal(modal);
		});
	});

	document.addEventListener('keydown', (e) => {
		if (e.key !== 'Escape') return;
		closeModal(productModal);
		closeModal(checkoutModal);
		closeDrawer();
	});
}

function showToast(message) {
	const container = $('toastContainer');
	const toast = document.createElement('div');
	toast.className = 'toast';
	toast.textContent = message;
	container.appendChild(toast);

	setTimeout(() => {
		toast.style.opacity = '0';
		toast.style.transform = 'translateX(100%)';
		toast.style.transition = 'all 0.3s ease';
		setTimeout(() => toast.remove(), 300);
	}, 2500);
}
