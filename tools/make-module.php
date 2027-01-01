<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

/**
 * Module Contract v1 scaffolder (Django `startapp` equivalent for Milagu).
 * Usage: php tools/make-module.php <slug> [category]
 * Example: php tools/make-module.php booking app
 */
$slug = strtolower(trim((string) ($argv[1] ?? '')));
$category = strtolower(trim((string) ($argv[2] ?? 'app')));
$allowedCats = ['cms', 'commerce', 'lms', 'billing', 'streaming', 'media', 'docs', 'app'];

if (preg_match('/^[a-z][a-z0-9-]{1,31}$/', $slug) !== 1) {
    fwrite(STDERR, "Usage: php tools/make-module.php <slug> [category]\nSlug must match /^[a-z][a-z0-9-]{1,31}$/.\n");
    exit(1);
}
if (!in_array($category, $allowedCats, true)) {
    $category = 'app';
}

$root = dirname(__DIR__);
$dir = $root . '/modules/' . $slug;
if (is_dir($dir)) {
    fwrite(STDERR, "Refusing to overwrite existing module directory: modules/{$slug}\n");
    exit(1);
}

$studly = str_replace(' ', '', ucwords(str_replace('-', ' ', $slug)));
$prefix = str_replace('-', '_', $slug) . '_';
$envKey = 'DB_' . strtoupper(str_replace('-', '_', $slug)) . '_DSN';
$ns = "Milagu\\Modules\\{$studly}";

@mkdir($dir . '/migrations', 0750, true);

$manifest = [
    '$schema' => 'https://raw.githubusercontent.com/pphlx/Milagu/main/docs/module.schema.json',
    'slug' => $slug,
    'name' => $studly,
    'version' => '1.0.0',
    'description' => "Custom {$studly} module built on Milagu Module Contract v1.",
    'author' => 'Custom',
    'license' => 'MIT',
    'category' => $category,
    'origin' => 'custom',
    'contractVersion' => 1,
    'requiresMilagu' => '>=1.0.0 <2.0.0',
    'entrypoint' => [
        'class' => "{$ns}\\{$studly}Module",
        'file' => "{$studly}Module.php",
    ],
    'database' => [
        'tablePrefix' => $prefix,
        'migrationsDir' => 'migrations',
        'pgSchema' => str_replace('-', '_', $slug),
        'envDsnKey' => $envKey,
    ],
    'permissions' => ["{$slug}:read", "{$slug}:write"],
    'adminNav' => [
        ['label' => $studly, 'href' => "/admin/{$slug}", 'group' => 'Apps', 'order' => 200],
    ],
    'publicRoutes' => [
        ['method' => 'GET', 'path' => "/{$slug}", 'description' => "{$studly} index"],
    ],
    'events' => ['emits' => [], 'listens' => []],
    'agentTools' => [
        ['name' => "{$slug}_list", 'scope' => "{$slug}:read", 'method' => 'GET', 'path' => "/api/v1/agent/{$slug}", 'description' => "List {$studly} records."],
    ],
];
file_put_contents($dir . '/module.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

file_put_contents($dir . "/migrations/001_{$prefix}init.php", <<<PHP
<?php

declare(strict_types=1);

use Milagu\\Core\\Db\\Database;

return static function (Database \$db): void {
    \$id = \$db->autoIdColumn();
    \$db->pdo()->exec("CREATE TABLE IF NOT EXISTS {$prefix}items (
        id {\$id},
        title VARCHAR(255) NOT NULL,
        created_at VARCHAR(40) NOT NULL
    )");
};

PHP);

file_put_contents($dir . "/{$studly}Repository.php", <<<PHP
<?php

declare(strict_types=1);

namespace {$ns};

use Milagu\\Core\\Db\\Database;

final class {$studly}Repository
{
    public function __construct(private readonly Database \$db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listItems(): array
    {
        return \$this->db->fetchAll('SELECT id, title, created_at FROM {$prefix}items ORDER BY id DESC LIMIT 100');
    }

    public function create(string \$title): int
    {
        \$this->db->execute('INSERT INTO {$prefix}items (title, created_at) VALUES (?, ?)', [trim(\$title), gmdate('c')]);
        return (int) \$this->db->lastInsertId();
    }
}

PHP);

file_put_contents($dir . "/{$studly}Module.php", <<<PHP
<?php

declare(strict_types=1);

namespace {$ns};

use Milagu\\Core\\Auth\\Auth;
use Milagu\\Core\\Http\\Csrf;
use Milagu\\Core\\Http\\Flash;
use Milagu\\Core\\Http\\Request;
use Milagu\\Core\\Http\\Response;
use Milagu\\Core\\Module\\AdminShell;
use Milagu\\Core\\Module\\ModuleContext;
use Milagu\\Core\\Module\\ModuleInterface;

final class {$studly}Module implements ModuleInterface
{
    public function __construct(
        private readonly {$studly}Repository \$repo,
        private readonly Auth \$auth,
    ) {
    }

    public static function fromContext(ModuleContext \$context): self
    {
        return new self(new {$studly}Repository(\$context->dbFor('{$slug}')), \$context->auth);
    }

    public function boot(ModuleContext \$context): void
    {
        \$r = \$context->router;
        \$r->get('/{$slug}', fn (): Response => Response::json(['module' => '{$slug}', 'items' => \$this->repo->listItems()]));
        \$r->get('/admin/{$slug}', fn (): Response => \$this->adminIndex());
        \$r->post('/admin/{$slug}/save', fn (Request \$req): Response => \$this->handleSave(\$req));
        \$r->get('/api/v1/agent/{$slug}', function (Request \$req) use (\$context): Response {
            if (\$context->auth->verifyAgentKey(\$req->bearerToken(), '{$slug}:read') === null) {
                return Response::json(['error' => 'Unauthorized'], 401);
            }
            return Response::json(['items' => \$this->repo->listItems()]);
        });
    }

    private function adminIndex(): Response
    {
        \$user = \$this->auth->currentUser();
        if (\$user === null) {
            return Response::redirect('/admin/login');
        }
        \$csrf = Csrf::token();
        \$flash = Flash::consume();
        \$body = '<div class="mlg-card"><h2 class="mlg-card-title">{$studly}</h2>'
            . '<form method="post" action="/admin/{$slug}/save" style="display:flex;gap:8px;margin-top:12px">'
            . '<input type="hidden" name="_csrf" value="' . htmlspecialchars(\$csrf, ENT_QUOTES, 'UTF-8') . '">'
            . '<input class="mlg-input" name="title" placeholder="New item title" required>'
            . '<button class="mlg-btn mlg-btn-primary" type="submit">Add</button></form></div>';
        return Response::html(AdminShell::render('{$studly}', '{$slug}', \$body, \$csrf, \$flash['message'] ?? '', \$user));
    }

    private function handleSave(Request \$req): Response
    {
        if (\$this->auth->currentUser() === null || !Csrf::verify((string) (\$req->body['_csrf'] ?? ''))) {
            return Response::text('Forbidden', 403);
        }
        \$title = trim((string) (\$req->body['title'] ?? ''));
        if (\$title !== '') {
            \$this->repo->create(\$title);
            Flash::set('success', 'Item created.');
        }
        return Response::redirect('/admin/{$slug}');
    }
}

PHP);

echo "Created Contract v1 module: modules/{$slug}/\n";
echo "  - module.json (origin: custom, prefix: {$prefix}, optional env: {$envKey})\n";
echo "  - migrations/001_{$prefix}init.php\n";
echo "  - {$studly}Repository.php\n";
echo "  - {$studly}Module.php (wired with AdminShell + Agent API)\n";
