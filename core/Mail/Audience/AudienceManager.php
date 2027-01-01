<?php

declare(strict_types=1);

namespace Milagu\Core\Mail\Audience;

use Milagu\Core\Env;

/**
 * Unified newsletter/audience control plane.
 * Always keeps subscriber data portable (local CSV/JSONL exportable even when syncing to external providers).
 */
final class AudienceManager
{
    /** @var array<string, AudienceAdapterInterface> */
    private array $adapters = [];

    public function __construct(
        private readonly string $provider,
        private readonly LocalAudienceAdapter $local,
        private readonly bool $mirrorLocal = true,
    ) {
        $this->adapters['local'] = $local;
    }

    public function registerAdapter(AudienceAdapterInterface $adapter): void
    {
        $this->adapters[$adapter->id()] = $adapter;
    }

    public function isEnabled(): bool
    {
        return $this->provider !== 'disabled';
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function local(): LocalAudienceAdapter
    {
        return $this->local;
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{ok: bool, provider: string, duplicate: bool, error: string}
     */
    public function subscribe(string $email, string $source = 'blog', array $meta = []): array
    {
        if (!$this->isEnabled()) {
            return ['ok' => false, 'provider' => 'disabled', 'duplicate' => false, 'error' => 'Newsletter signup is currently disabled.'];
        }
        $normalized = strtolower(trim($email));
        if (!filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'provider' => $this->provider, 'duplicate' => false, 'error' => 'Invalid email address.'];
        }

        // Always keep a portable local backup copy unless explicitly disabled.
        $localRes = $this->mirrorLocal || $this->provider === 'local'
            ? $this->local->subscribe($normalized, $source, $meta)
            : ['ok' => true, 'provider' => 'local', 'duplicate' => false, 'error' => ''];

        if ($this->provider === 'local') {
            return $localRes;
        }

        $adapter = $this->adapters[$this->provider] ?? null;
        if ($adapter === null || !$adapter->isConfigured()) {
            // Fall back safely to local list so no subscriber is ever silently lost.
            return $this->local->subscribe($normalized, $source, $meta);
        }

        return $adapter->subscribe($normalized, $source, $meta);
    }

    /** @return array{enabled: bool, provider: string, mirrorLocal: bool, subscriberCount: int, configuredProviders: list<string>} */
    public function describe(): array
    {
        $configured = [];
        foreach ($this->adapters as $id => $adapter) {
            if ($adapter->isConfigured()) {
                $configured[] = $id;
            }
        }
        return [
            'enabled' => $this->isEnabled(),
            'provider' => $this->provider,
            'mirrorLocal' => $this->mirrorLocal,
            'subscriberCount' => count($this->local->listSubscribers()),
            'configuredProviders' => $configured,
        ];
    }

    public static function fromEnv(Env $env, string $rootDir): self
    {
        $provider = strtolower(trim($env->get('NEWSLETTER_PROVIDER', 'local')));
        if (!in_array($provider, ['disabled', 'local', 'mailchimp', 'mailgun', 'webhook'], true)) {
            $provider = 'local';
        }
        $mirrorLocal = $env->getBool('NEWSLETTER_MIRROR_LOCAL', true);
        $local = new LocalAudienceAdapter(rtrim($rootDir, '\\/') . '/site/storage/newsletter.jsonl');
        $mgr = new self($provider, $local, $mirrorLocal);
        $mgr->registerAdapter(new MailchimpAudienceAdapter(
            $env->get('MAILCHIMP_API_KEY'),
            $env->get('MAILCHIMP_LIST_ID'),
        ));
        $mgr->registerAdapter(new MailgunAudienceAdapter(
            $env->get('MAILGUN_API_KEY'),
            $env->get('MAILGUN_LIST_ADDRESS'),
            $env->get('MAILGUN_REGION', 'us'),
        ));
        $mgr->registerAdapter(new WebhookAudienceAdapter(
            $env->get('NEWSLETTER_WEBHOOK_URL'),
            $env->get('NEWSLETTER_WEBHOOK_SECRET'),
        ));
        return $mgr;
    }
}
