<?php

declare(strict_types=1);

namespace Milagu\Core\Module;

use Milagu\Core\Auth\Auth;
use Milagu\Core\Auth\MemberAuth;
use Milagu\Core\Content\StaticCache;
use Milagu\Core\Contract\ThemeInstaller;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Db\Database;
use Milagu\Core\Db\DatabaseRegistry;
use Milagu\Core\Db\Migrator;
use Milagu\Core\Env;
use Milagu\Core\Events\EventBus;
use Milagu\Core\Events\Scheduler;
use Milagu\Core\Http\DeployReceiver;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Router;
use Milagu\Core\Mail\Audience\AudienceManager;
use Milagu\Core\Mail\MailRouter;
use Milagu\Core\Media\MediaManager;
use Milagu\Core\Support\AuditLog;
use Milagu\Core\Support\IntegrityChecker;

/**
 * Service context passed to every Module Contract v1 module on boot.
 */
final class ModuleContext
{
    /** @var list<array<string, mixed>> */
    private array $agentTools = [];

    /** @var list<array<string, mixed>> */
    private array $adminNav = [];

    /** @var list<string> */
    private array $permissions = [];

    /**
     * @param list<string> $trustedProxies
     */
    public function __construct(
        public readonly string $milaguVersion,
        public readonly string $rootDir,
        public readonly string $codeDir,
        public readonly Env $env,
        public readonly Router $router,
        public readonly DatabaseRegistry $dbRegistry,
        public readonly Migrator $migrator,
        public readonly EventBus $events,
        public readonly Auth $auth,
        public readonly ThemeLoader $themes,
        public readonly ThemeInstaller $themeInstaller,
        public readonly IntegrityChecker $integrity,
        public readonly DeployReceiver $deploy,
        public readonly MediaManager $media,
        public readonly AuditLog $audit,
        public readonly RateLimiter $limiter,
        public readonly StaticCache $cache,
        public readonly string $previewSecret,
        public readonly string $appUrl,
        public readonly array $trustedProxies = [],
        public readonly ?MailRouter $mail = null,
        public readonly ?AudienceManager $audience = null,
        public readonly ?MemberAuth $members = null,
        public readonly ?Scheduler $scheduler = null,
    ) {
    }

    public function dbFor(string $module): Database
    {
        return $this->dbRegistry->for($module);
    }

    /** @param array<string, mixed> $tool */
    public function registerAgentTool(array $tool): void
    {
        if (!isset($tool['name'], $tool['method'], $tool['path'], $tool['scope'])) {
            return;
        }
        $name = (string) $tool['name'];
        foreach ($this->agentTools as $existing) {
            if (($existing['name'] ?? '') === $name) {
                return;
            }
        }
        $this->agentTools[] = $tool;
    }

    /** @param array<string, mixed> $item */
    public function registerAdminNav(array $item): void
    {
        if (!isset($item['label'], $item['href'])) {
            return;
        }
        $this->adminNav[] = $item;
    }

    public function registerPermission(string $permission): void
    {
        if ($permission !== '' && !in_array($permission, $this->permissions, true)) {
            $this->permissions[] = $permission;
        }
        $this->auth->registerScope($permission);
    }

    /** @return list<array<string, mixed>> */
    public function agentTools(): array
    {
        return $this->agentTools;
    }

    /** @return list<array<string, mixed>> */
    public function adminNav(): array
    {
        $items = $this->adminNav;
        usort($items, static fn (array $a, array $b): int => ((int) ($a['order'] ?? 100)) <=> ((int) ($b['order'] ?? 100)));
        return $items;
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return $this->permissions;
    }
}
