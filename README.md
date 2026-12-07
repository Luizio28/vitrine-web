# Euna3D — Catálogo, Pedidos e Painel Administrativo (PHP + SQLite)

Aplicação web multi-página para catálogo de peças em impressão 3D, carrinho vinculado à conta do usuário, registro de pedidos com endereço de entrega e painel administrativo com gerenciamento de estoque, produtos, status de pedidos e usuários.

---

## Disclaimer de IA

- **Aviso:** Essa branch contém código assistido ou gerado por IA (Inteligência Artificial). A responsabilidade pela manutenção e revisão antes da implementação é humana, com isenção legal e técnica da parte da IA.
- **Modelos utilizados:** Gemini (Auto), Claude Code.

---

## Estrutura do Projeto

```text
.
├── index.php              # Redireciona a raiz para catalog/
├── style.css              # Folha de estilos compartilhada
├── img/                   # Imagens de produtos e logo (logo-euna3d.svg)
├── login/
│   ├── index.html         # Tela de login e cadastro de comprador
│   └── login.js           # Lógica de autenticação e registro via API
├── catalog/
│   ├── index.html         # Catálogo, modal de produto, carrinho e pedidos do usuário
│   └── catalog.js         # Filtros, busca, carrinho por usuário, endereço e pedidos
├── admin/
│   ├── index.html         # Painel administrativo (produtos, estoque, pedidos e usuários)
│   └── admin.js           # Operações CRUD do admin e alteração de status de pedidos
└── api/
    ├── db.php             # Conexão SQLite (euna3d.sqlite), schema, seed e helpers de cookie
    ├── auth.php           # Login, cadastro, logout e verificação de sessão (SHA-256 + cookie)
    ├── products.php       # Listagem, criação, atualização e exclusão de produtos/estoque
    ├── cart.php           # Carrinho persistido em SQLite por user_id
    ├── orders.php         # Criação de pedidos, baixa de estoque e atualização de status
    └── users.php          # Listagem e gestão de usuários (compradores e administradores)
```

---

## Funcionalidades

### 1. Autenticação e Sessão (`login/` e `api/auth.php`)
- Login com usuário/e-mail e senha.
- Senhas criptografadas com **SHA-256** (`hash('sha256', ...)`).
- Sessão gerenciada por token armazenado em SQLite e enviado em cookie `HttpOnly` (`euna3d_token`).
- Usuário administrador padrão pré-configurado:
  - **Usuário/E-mail:** `admin`
  - **Senha:** `admin`
- Cadastro de novas contas de comprador (`role = buyer`) e encerramento de sessão (`logout`).

### 2. Catálogo e Carrinho por Usuário (`catalog/` e `api/cart.php`)
- Busca por texto, filtro por disponibilidade (`todos`, `pronta`, `encomenda`), seleção de categorias, filtro de preço máximo e ordenação.
- Modal de produto com seleção de cor de filamento (para itens sob encomenda), ajuste de quantidade e visualização de estoque.
- Carrinho vinculado diretamente ao usuário autenticado no banco SQLite (`cart_items`), sem itens pré-populados.

### 3. Pedidos e Endereço de Entrega (`catalog/` e `api/orders.php`)
- Registro de pedidos diretamente no banco SQLite (`orders`) a partir do carrinho do usuário.
- Quando o tipo de recebimento é **Entrega**, o campo de **Endereço de entrega** é exibido e obrigatório.
- Validação e abatimento automático de estoque para itens a **pronta entrega** dentro de transação SQLite.
- Consulta de pedidos do usuário logado na seção **Meus pedidos**.

### 4. Painel Administrativo (`admin/`, `api/products.php`, `api/orders.php`, `api/users.php`)
- Acesso restrito a usuários com papel `admin`.
- **Produtos e Estoque:** adicionar novos produtos, editar dados/preço/estoque, excluir produtos e acompanhar estoque atualizado.
- **Status de Pedidos:** alterar o status de pedidos para `processing`, `dispatched`, `finished` ou `canceled`.
- **Contas:** visualizar contas cadastradas e gerenciar permissões/usuários.

---

## Como Rodar

### Pré-requisitos
- **PHP 8.0+** com extensões **PDO** e **PDO_SQLITE** habilitadas.

### Executando localmente
1. Abra um terminal na pasta raiz do projeto.
2. Inicie o servidor embutido do PHP:
   ```bash
   php -S localhost:8000
   ```
3. Acesse no navegador:
   - Catálogo: `http://localhost:8000/catalog/`
   - Login: `http://localhost:8000/login/`
   - Admin: `http://localhost:8000/admin/`

Na primeira requisição, o arquivo `api/euna3d.sqlite` é criado automaticamente com as tabelas, o usuário `admin` (`admin` / `admin`) e os produtos iniciais.
