<?php

declare(strict_types=1);

namespace Milagu\Core\Mail;

use Milagu\Core\Env;
use Milagu\Core\Mail\Drivers\LogMailDriver;
use Milagu\Core\Mail\Drivers\MailgunMailDriver;
use Milagu\Core\Mail\Drivers\ResendMailDriver;
use Milagu\Core\Mail\Drivers\SmtpMailDriver;
use Milagu\Core\Support\AuditLog;

/**
 * Single atomic mail router with per-service provider mapping:
 * e.g. default -> smtp, auth -> resend, billing -> mailgun, forms -> smtp.
 */
final class MailRouter
{
    /** @var list<string> */
    public const CHANNELS = ['default', 'auth', 'billing', 'commerce', 'lms', 'forms', 'newsletter'];

    /** @var array<string, MailDriverInterface> */
    private array $drivers = [];

    /** @var array<string, string> */
    private array $routes = [];

    public function __construct(
        private readonly string $defaultDriver = 'log',
        private readonly string $fromEmail = 'noreply@localhost',
        private readonly string $fromName = 'Milagu',
        private readonly ?AuditLog $audit = null,
    ) {
    }

    public function registerDriver(MailDriverInterface $driver): void
    {
        $this->drivers[$driver->id()] = $driver;
    }

    public function route(string $channel, string $driverId): void
    {
        $ch = strtolower(trim($channel));
        $id = strtolower(trim($driverId));
        if ($ch !== '' && $id !== '') {
            $this->routes[$ch] = $id;
        }
    }

    public function resolveDriver(string $channel): MailDriverInterface
    {
        $ch = strtolower(trim($channel));
        $target = $this->routes[$ch] ?? $this->routes['default'] ?? $this->defaultDriver;
        if (isset($this->drivers[$target]) && $this->drivers[$target]->isConfigured()) {
            return $this->drivers[$target];
        }
        if (isset($this->drivers[$this->defaultDriver]) && $this->drivers[$this->defaultDriver]->isConfigured()) {
            return $this->drivers[$this->defaultDriver];
        }
        return $this->drivers['log'] ?? new LogMailDriver(sys_get_temp_dir() . '/milagu_mail.log');
    }

    /** @return array{ok: bool, provider: string, messageId: string, error: string} */
    public function send(string $channel, MailMessage $message): array
    {
        $driver = $this->resolveDriver($channel);
        $prepared = $message->withFrom($this->fromEmail, $this->fromName);
        $res = $driver->send($prepared);
        $this->audit?->record('mail', $res['ok'] ? 'mail.sent' : 'mail.failed', $channel, [
            'provider' => $res['provider'],
            'toHash' => hash('sha256', strtolower($prepared->to)),
        ]);
        return $res;
    }

    /** @return array{defaultDriver: string, fromEmail: string, fromName: string, configuredDrivers: list<string>, routes: array<string, string>} */
    public function describe(): array
    {
        $configured = [];
        foreach ($this->drivers as $id => $driver) {
            if ($driver->isConfigured()) {
                $configured[] = $id;
            }
        }
        $resolvedRoutes = [];
        foreach (self::CHANNELS as $ch) {
            $resolvedRoutes[$ch] = $this->resolveDriver($ch)->id();
        }
        return [
            'defaultDriver' => $this->defaultDriver,
            'fromEmail' => $this->fromEmail,
            'fromName' => $this->fromName,
            'configuredDrivers' => $configured,
            'routes' => $resolvedRoutes,
        ];
    }

    public static function fromEnv(Env $env, string $rootDir, ?AuditLog $audit = null): self
    {
        $default = strtolower(trim($env->get('MAIL_DRIVER', 'log')));
        $fromEmail = $env->get('MAIL_FROM_EMAIL', 'noreply@localhost');
        $fromName = $env->get('MAIL_FROM_NAME', 'Milagu');
        $router = new self($default, $fromEmail, $fromName, $audit);

        $router->registerDriver(new LogMailDriver(rtrim($rootDir, '\\/') . '/site/storage/mail.log'));
        $ehlo = (string) (parse_url($env->get('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost');
        $router->registerDriver(new SmtpMailDriver(
            host: $env->get('SMTP_HOST'),
            port: $env->getInt('SMTP_PORT', 587),
            username: $env->get('SMTP_USER'),
            password: $env->get('SMTP_PASS'),
            encryption: $env->get('SMTP_ENCRYPTION', 'tls'),
            ehloHost: $ehlo,
        ));
        $router->registerDriver(new ResendMailDriver($env->get('RESEND_API_KEY')));
        $router->registerDriver(new MailgunMailDriver(
            $env->get('MAILGUN_API_KEY'),
            $env->get('MAILGUN_DOMAIN'),
            $env->get('MAILGUN_REGION', 'us'),
        ));

        foreach (['auth', 'billing', 'commerce', 'lms', 'forms', 'newsletter'] as $ch) {
            $mapped = $env->get('MAIL_ROUTE_' . strtoupper($ch));
            if ($mapped !== '') {
                $router->route($ch, $mapped);
            }
        }
        return $router;
    }
}
