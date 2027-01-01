# Personalização da interface (UI)

O Ragnos usa o **AdminLTE 4** (baseado no **Bootstrap 5**) com um esquema moderno de **navegação superior (_Top Navigation Layout_)**, integrado ao sistema de views do CodeIgniter 4. Aqui explicamos como personalizar os elementos comuns, como a navegação, o logotipo e a barra superior.

## Barra superior (Topbar) e navegação global

A barra superior fica em:
📂 `app/Views/template/topbar.php`

Toda a navegação do sistema está centralizada na barra superior e é configurada pela classe `MenuBuilder`, para facilitar a manutenção e o controle dinâmico de acessos.

### Configuração do menu de navegação

O menu é definido na classe:
📂 `app/Libraries/MenuBuilder.php`

Esta classe contém o método `getTopMenu()`, que devolve um array com a estrutura do menu. Cada elemento pode ser um link simples ou um submenu com filhos (`children`), com suporte a validações de grupos e permissões por meio de `Admin_aut`.

**Exemplo de estrutura em `MenuBuilder`:**

```php
public function getTopMenu(): array
{
    $auth = service('Admin_aut');
    $menu = [];

    // Link simples
    $menu[] = [
        'title' => 'Início',
        'url'   => site_url('admin'),
        'icon'  => 'bi-house-door',
    ];

    // Submenu
    $menu[] = [
        'title'    => 'Catálogos',
        'icon'     => 'bi-file-spreadsheet-fill',
        'children' => [
            [
                'title' => 'Escritórios',
                'url'   => site_url('tienda/oficinas'),
                'icon'  => 'bi-building',
            ],
            ['divider' => true],
            [
                'title' => 'Pagamentos',
                'url'   => site_url('tienda/pagos'),
                'icon'  => 'bi-cash',
            ],
        ],
    ];

    // Seção com controle de permissões
    if ($auth->isUserInGroup('administrador')) {
        $menu[] = [
            'title'    => 'Administração',
            'icon'     => 'bi-shield-lock',
            'children' => [
                [
                    'title' => 'Usuários',
                    'url'   => site_url('usuarios'),
                    'icon'  => 'bi-person-circle',
                ],
                [
                    'title' => 'Grupos de Usuários',
                    'url'   => site_url('gruposdeusuarios'),
                    'icon'  => 'bi-people',
                ],
                ['divider' => true],
                [
                    'title' => 'Perfil do Usuário',
                    'url'   => site_url('admin/perfil'),
                    'icon'  => 'bi-person-badge-fill',
                ],
            ],
        ];
    }

    return $menu;
}
```

### Uso na view superior

Para renderizar o menu, a view `topbar.php` usa o serviço `menu`:

```php
<?php foreach (service('menu')->getTopMenu() as $item): ?>
    <!-- Lógica de renderização de links e submenus -->
<?php endforeach; ?>
```

Isso permite adicionar novas opções de navegação simplesmente editando `MenuBuilder`, sem precisar modificar o HTML do template.

## Menu declarativo (`RagnosMenu`) {#menu-declarativo-ragnosmenu}

Para adicionar seus módulos ao menu você não precisa mexer em `MenuBuilder`: declare-os em
📂 `app/Config/RagnosMenu.php`. Cada entrada aparece depois dos menus da demo e antes de *Administração*:

```php
public array $items = [
    ['title' => 'Alunos', 'url' => 'escola/alunos', 'icon' => 'bi-people', 'parent' => 'Escola'],
    ['title' => 'Turmas', 'url' => 'escola/turmas', 'parent' => 'Escola'],
    ['title' => 'Folha',  'url' => 'rh/folha', 'parent' => 'Recursos humanos', 'groups' => ['Administrador', 'RH']],
    ['title' => 'Ajuda',  'url' => 'https://ragnos.build/docs/pt/'],
    // ragnos:make adiciona as entradas novas acima desta linha (não a apague).
];
```

| Chave | Uso |
| :-- | :-- |
| `title`, `url` | Obrigatórias. `url` é um caminho relativo (`escola/alunos`) ou um endereço completo. |
| `icon` | Ícone do [Bootstrap Icons](https://icons.getbootstrap.com) (por padrão `bi-table`). |
| `parent` | Submenu onde vai. Se já existe um com esse título (por exemplo, *Catálogos* da demo), é adicionado ali; se não, é criado. Sem `parent`, vai direto na barra. |
| `parentIcon` | Ícone do submenu quando ele é criado (por padrão `bi-folder`). |
| `groups` | Grupos que veem a entrada. Vazio: todos os usuários com sessão. |

`php spark ragnos:make ... --menu="Escola"` adiciona a entrada por você ([Gerador CLI](../fundamentos/plantilla.md)). Não apague a linha do comentário marcador: o gerador insere acima dela.

!!! warning "Ocultar não é proteger"

    `groups` só decide quem vê o link. Para impedir o acesso ao módulo, use `checkUserInGroup()` no controlador dele.

## Personalização do logotipo e do título

### Título da aplicação

O nome que aparece na barra superior e no cabeçalho é configurado globalmente em `app/Config/RagnosConfig.php`:

```php
public $Ragnos_application_title = 'Minha Empresa';
```

### Logotipo da marca

O logotipo fica à esquerda da barra superior, em `topbar.php`:

```html
<a
  class="navbar-brand d-flex align-items-center gap-2"
  href="<?= site_url('admin') ?>"
>
  <img
    src="<?= base_url('img/favicon.webp') ?>"
    alt="Logo"
    class="brand-image rounded"
    style="width: 28px; height: 28px;"
  />
  <span class="brand-text fw-bold fs-5"><?= $appTitle ?></span>
</a>
```

## Modo escuro / modo claro (Dark/Light Theme)

O template básico traz um seletor rápido de tema claro/escuro na barra superior, com persistência em `localStorage` e suporte nativo do Bootstrap 5 (`data-bs-theme`), o que permite uma experiência visual fluida, sem piscadas ao carregar (_anti-flicker_).

### Padrões de classes e cores para compatibilidade com o tema

Ao criar views e componentes no Ragnos, use as classes semânticas do Bootstrap 5 em vez de cores fixas:

| Elemento | ❌ Evitar (cor fixa) | ✅ Usar (semântico) | Descrição |
| :-- | :-- | :-- | :-- |
| **Texto principal** | `text-dark`, `text-black` | `text-body` | Adapta-se automaticamente à cor de texto conforme o tema. |
| **Texto secundário** | `text-muted` com hex fixos | `text-body-secondary`, `text-muted` | Mantém a legibilidade e o contraste adequados. |
| **Fundos de cartões/blocos** | `bg-white` | `bg-body`, `bg-body-tertiary` | Permite que os cartões e contêineres alternem entre fundo escuro e claro. |
| **Fundos secundários** | `bg-light` | `bg-body-secondary` | Oferece um contraste suave nos dois temas. |
| **Bordas** | `border-white`, `border-dark` | `border`, `border-secondary-subtle` | Evita bordas rígidas ou invisíveis. |

### Regras CSS contextuais

Para estilos personalizados ou componentes externos (DataTables, ECharts, Tom Select), usa-se o seletor `[data-bs-theme="dark"]`:

```css
/* Exemplo de estilos contextuais para o modo escuro */
[data-bs-theme="dark"] .meu-componente {
  background-color: var(--bs-body-bg);
  border-color: var(--bs-border-color);
  color: var(--bs-body-color);
}
```
