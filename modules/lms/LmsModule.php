<?php

declare(strict_types=1);

namespace Milagu\Modules\Lms;

use Milagu\Core\Auth\Auth;
use Milagu\Core\Content\Markdown;
use Milagu\Core\Contract\ThemeLoader;
use Milagu\Core\Contract\ViewContext;
use Milagu\Core\Events\EventBus;
use Milagu\Core\Http\Csrf;
use Milagu\Core\Http\Flash;
use Milagu\Core\Http\RateLimiter;
use Milagu\Core\Http\Request;
use Milagu\Core\Http\Response;
use Milagu\Core\Mail\MailMessage;
use Milagu\Core\Mail\MailRouter;
use Milagu\Core\Module\ModuleContext;
use Milagu\Core\Module\ModuleInterface;
use Milagu\Core\Support\AuditLog;

/**
 * LMS & Courses vertical module (Module Contract v1).
 * Owns strictly lms_* tables, listens on EventBus for commerce.order.paid / billing.invoice.paid
 * (zero cross-module SQL joins), and sends enrollment/completion mail via Core MailRouter.
 */
final class LmsModule implements ModuleInterface
{
    private const LEARNER_KEY = 'mlg_lms_email';

    /** @param list<string> $trustedProxies */
    public function __construct(
        private readonly LmsRepository $repo,
        private readonly Auth $auth,
        private readonly ThemeLoader $themes,
        private readonly EventBus $events,
        private readonly AuditLog $audit,
        private readonly RateLimiter $limiter,
        private readonly ?MailRouter $mail = null,
        private readonly array $trustedProxies = [],
    ) {
    }

    public static function fromContext(ModuleContext $context): self
    {
        return new self(
            repo: new LmsRepository($context->dbFor('lms')),
            auth: $context->auth,
            themes: $context->themes,
            events: $context->events,
            audit: $context->audit,
            limiter: $context->limiter,
            mail: $context->mail,
            trustedProxies: $context->trustedProxies,
        );
    }

    public function boot(ModuleContext $context): void
    {
        $r = $context->router;
        $r->get('/courses', fn (Request $req): Response => $this->renderCatalog($req));
        $r->get('/courses/certificate/{code}', fn (Request $req): Response => $this->renderCertificate((string) ($req->params['code'] ?? '')));
        $r->get('/courses/{slug}', fn (Request $req): Response => $this->renderCourse((string) ($req->params['slug'] ?? '')));
        $r->get('/courses/{slug}/checkout', fn (Request $req): Response => $this->renderCheckout((string) ($req->params['slug'] ?? '')));
        $r->post('/courses/{slug}/checkout', fn (Request $req): Response => $this->handleCheckout($req));
        $r->post('/courses/{slug}/enroll', fn (Request $req): Response => $this->handleEnroll($req));
        $r->get('/courses/{slug}/lesson/{lesson}', fn (Request $req): Response => $this->renderLesson((string) ($req->params['slug'] ?? ''), (string) ($req->params['lesson'] ?? '')));
        $r->post('/courses/{slug}/lesson/{lesson}/complete', fn (Request $req): Response => $this->handleCompleteLesson($req));

        $r->get('/admin/lms', fn (Request $req): Response => $this->adminIndex($req));
        $r->post('/admin/lms/courses/save', fn (Request $req): Response => $this->handleAdminSaveCourse($req));
        $r->post('/admin/lms/lessons/save', fn (Request $req): Response => $this->handleAdminSaveLesson($req));

        $r->get('/api/v1/agent/lms/courses', fn (Request $req): Response => $this->apiListCourses($req));
        $r->post('/api/v1/agent/lms/courses/save', fn (Request $req): Response => $this->apiSaveCourse($req));
        $r->post('/api/v1/agent/lms/lessons/save', fn (Request $req): Response => $this->apiSaveLesson($req));
        $r->get('/api/v1/agent/lms/enrollments', fn (Request $req): Response => $this->apiListEnrollments($req));
        $r->post('/api/v1/agent/lms/enroll', fn (Request $req): Response => $this->apiEnroll($req));
    }

    /** @param array<string, mixed> $envelope */
    public function onCommerceOrderPaid(array $envelope): void
    {
        $payload = is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [];
        $email = (string) ($payload['customer_email'] ?? '');
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        if ($email === '') {
            return;
        }
        foreach ($items as $it) {
            $sku = strtolower(trim((string) ($it['sku'] ?? '')));
            if ($sku === '') {
                continue;
            }
            $course = $this->repo->findCourseBySlug($sku, true);
            if ($course !== null) {
                $this->enrollAndNotify((int) $course['id'], (string) $course['slug'], (string) $course['title'], $email, 'commerce:' . (string) ($payload['order_number'] ?? ''));
            }
        }
    }

    /** @param array<string, mixed> $envelope */
    public function onBillingInvoicePaid(array $envelope): void
    {
        $payload = is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [];
        $email = (string) ($payload['customer_email'] ?? '');
        $courseSlug = strtolower(trim((string) ($payload['course_slug'] ?? '')));
        if ($email === '' || $courseSlug === '') {
            return;
        }
        $course = $this->repo->findCourseBySlug($courseSlug, true);
        if ($course !== null) {
            $this->enrollAndNotify((int) $course['id'], (string) $course['slug'], (string) $course['title'], $email, 'billing:' . (string) ($payload['invoice_number'] ?? ''));
        }
    }

    private function enrollAndNotify(int $courseId, string $slug, string $title, string $email, string $source): void
    {
        $res = $this->repo->enroll($courseId, $email, $source);
        if (!$res['created']) {
            return;
        }
        $this->events->emit('lms.course.enrolled', [
            'course_slug' => $slug,
            'learner_email' => strtolower(trim($email)),
            'source' => $source,
        ], 'lms.enrolled:' . $courseId . ':' . strtolower(trim($email)));
        $this->mail?->send('lms', new MailMessage(
            to: $email,
            subject: 'You are enrolled: ' . $title,
            html: '<p>Welcome! You now have access to <strong>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong>.</p><p><a href="/courses/' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '">Start learning &rarr;</a></p>',
        ));
    }

    private function renderCatalog(Request $request): Response
    {
        $filter = (string) ($request->query['filter'] ?? 'all');
        return $this->renderThemed('Milagu Academy', LmsViews::catalog($this->repo->listCourses('published'), $filter), 'page');
    }

    private function renderCourse(string $slug): Response
    {
        $course = $this->repo->findCourseBySlug($slug, false);
        if ($course === null) {
            return $this->renderThemed('Course Not Found', '<p>Course not found.</p>', 'error', 404);
        }
        $email = $this->currentLearnerEmail();
        $en = $email !== '' ? $this->repo->findEnrollment((int) $course['id'], $email) : null;
        $completed = $en !== null ? $this->repo->completedLessonIds((int) $en['id']) : [];
        $descHtml = Markdown::render((string) ($course['description_md'] ?? ''));
        $flash = Flash::consume();
        $notice = $flash !== null ? $flash['message'] : '';
        return $this->renderThemed((string) $course['title'], LmsViews::course($course, $descHtml, $en !== null, $completed, Csrf::token(), $notice), 'course');
    }

    private function renderCheckout(string $slug): Response
    {
        $course = $this->repo->findCourseBySlug($slug, false);
        if ($course === null) {
            return $this->renderThemed('Course Not Found', '<p>Course not found.</p>', 'error', 404);
        }
        $flash = Flash::consume();
        $error = ($flash !== null && ($flash['type'] ?? '') === 'error') ? $flash['message'] : '';
        return $this->renderThemed(
            'Checkout · ' . (string) $course['title'],
            LmsViews::checkout($course, Csrf::token(), $error, $this->currentLearnerEmail()),
            'course'
        );
    }

    private function handleCheckout(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $slug = (string) ($request->params['slug'] ?? '');
        $course = $this->repo->findCourseBySlug($slug, false);
        if ($course === null) {
            return Response::text('Course not found.', 404);
        }
        $email = strtolower(trim((string) ($request->body['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Flash::set('error', 'Please enter a valid email address.');
            return Response::redirect('/courses/' . rawurlencode($slug) . '/checkout');
        }
        $method = in_array((string) ($request->body['method'] ?? 'card'), ['card', 'upi'], true) ? (string) ($request->body['method'] ?? 'card') : 'card';
        $_SESSION[self::LEARNER_KEY] = $email;
        $this->enrollAndNotify((int) $course['id'], $slug, (string) $course['title'], $email, 'checkout:' . $method);
        $this->audit->record($email, 'lms.course_purchased_demo', $slug, ['method' => $method, 'price_cents' => (int) ($course['price_cents'] ?? 0)]);
        Flash::set('success', 'Payment confirmed! Welcome to ' . (string) $course['title'] . '.');
        $lessons = is_array($course['lessons'] ?? null) ? $course['lessons'] : [];
        if ($lessons !== []) {
            return Response::redirect('/courses/' . rawurlencode($slug) . '/lesson/' . rawurlencode((string) $lessons[0]['slug']));
        }
        return Response::redirect('/courses/' . rawurlencode($slug));
    }

    private function handleEnroll(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $slug = (string) ($request->params['slug'] ?? '');
        $course = $this->repo->findCourseBySlug($slug, false);
        if ($course === null || ($course['access_mode'] ?? 'free') !== 'free') {
            return Response::text('Course unavailable for self-enrollment.', 422);
        }
        $email = strtolower(trim((string) ($request->body['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Flash::set('success', 'Please enter a valid email address.');
            return Response::redirect('/courses/' . rawurlencode($slug));
        }
        $_SESSION[self::LEARNER_KEY] = $email;
        $this->enrollAndNotify((int) $course['id'], $slug, (string) $course['title'], $email, 'self');
        Flash::set('success', 'Enrolled! Start any lesson below.');
        return Response::redirect('/courses/' . rawurlencode($slug));
    }

    private function renderLesson(string $courseSlug, string $lessonSlug): Response
    {
        $course = $this->repo->findCourseBySlug($courseSlug, false);
        if ($course === null) {
            return $this->renderThemed('Not Found', '<p>Course not found.</p>', 'error', 404);
        }
        $lessons = is_array($course['lessons'] ?? null) ? $course['lessons'] : [];
        $idx = -1;
        foreach ($lessons as $i => $l) {
            if (($l['slug'] ?? '') === $lessonSlug) {
                $idx = $i;
                break;
            }
        }
        if ($idx < 0) {
            return $this->renderThemed('Not Found', '<p>Lesson not found.</p>', 'error', 404);
        }
        $lesson = $lessons[$idx];
        $email = $this->currentLearnerEmail();
        $en = $email !== '' ? $this->repo->findEnrollment((int) $course['id'], $email) : null;
        $completed = $en !== null ? $this->repo->completedLessonIds((int) $en['id']) : [];
        $prev = $idx > 0 ? $lessons[$idx - 1] : null;
        $next = $idx < count($lessons) - 1 ? $lessons[$idx + 1] : null;
        $flash = Flash::consume();
        $notice = $flash !== null ? $flash['message'] : '';
        $bodyHtml = Markdown::render((string) ($lesson['body_md'] ?? ''));

        return $this->renderThemed(
            (string) $lesson['title'],
            LmsViews::lesson($course, $lesson, $bodyHtml, $prev, $next, $en !== null, $completed, Csrf::token(), $notice),
            'lesson'
        );
    }

    private function handleCompleteLesson(Request $request): Response
    {
        if (!Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        $courseSlug = (string) ($request->params['slug'] ?? '');
        $lessonSlug = (string) ($request->params['lesson'] ?? '');
        $course = $this->repo->findCourseBySlug($courseSlug, false);
        $email = $this->currentLearnerEmail();
        if ($course === null || $email === '') {
            return Response::redirect('/courses/' . rawurlencode($courseSlug));
        }
        $en = $this->repo->findEnrollment((int) $course['id'], $email);
        if ($en === null) {
            return Response::redirect('/courses/' . rawurlencode($courseSlug));
        }
        foreach ($course['lessons'] as $l) {
            if (($l['slug'] ?? '') === $lessonSlug) {
                $prog = $this->repo->completeLesson((int) $en['id'], (int) $course['id'], (int) $l['id'], $email);
                if (!empty($prog['newlyCompletedCourse']) && $prog['certificateCode'] !== null) {
                    $this->events->emit('lms.course.completed', [
                        'course_slug' => $courseSlug,
                        'learner_email' => $email,
                        'certificate_code' => $prog['certificateCode'],
                    ], 'lms.completed:' . $en['id']);
                    Flash::set('success', 'Course complete! Certificate: ' . $prog['certificateCode']);
                } else {
                    Flash::set('success', "Lesson complete ({$prog['progressPct']}% done).");
                }
                break;
            }
        }
        return Response::redirect('/courses/' . rawurlencode($courseSlug) . '/lesson/' . rawurlencode($lessonSlug));
    }

    private function renderCertificate(string $code): Response
    {
        $cert = $this->repo->findCertificate($code);
        if ($cert === null) {
            return $this->renderThemed('Certificate Not Found', '<p>No certificate matches that code.</p>', 'error', 404);
        }
        return $this->renderThemed('Certificate ' . $code, LmsViews::certificate($cert), 'page');
    }

    private function adminIndex(Request $request): Response
    {
        $user = $this->requireAdmin($request, false);
        if ($user instanceof Response) {
            return $user;
        }
        $flashData = Flash::consume();
        $flash = $flashData !== null ? $flashData['message'] : '';
        $flashType = $flashData !== null ? $flashData['type'] : 'success';
        return Response::html(LmsViews::admin($this->repo->listCourses(null), $this->repo->listEnrollments(100), Csrf::token(), $flash, $user, $flashType));
    }

    private function handleAdminSaveCourse(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $priceRaw = str_replace(',', '', trim((string) ($request->body['price'] ?? '0')));
        $priceCents = is_numeric($priceRaw) ? (int) round(((float) $priceRaw) * 100) : 0;
        try {
            $this->repo->saveCourse([
                'slug' => (string) ($request->body['slug'] ?? ''),
                'title' => (string) ($request->body['title'] ?? ''),
                'summary' => (string) ($request->body['summary'] ?? ''),
                'access_mode' => (string) ($request->body['access_mode'] ?? 'free'),
                'price_cents' => $priceCents,
                'status' => 'published',
            ]);
            $this->audit->record((string) $user['email'], 'lms.course_saved', (string) ($request->body['slug'] ?? ''));
            Flash::set('success', 'Course saved.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/admin/lms');
    }

    private function handleAdminSaveLesson(Request $request): Response
    {
        $user = $this->requireAdmin($request, true);
        if ($user instanceof Response) {
            return $user;
        }
        $course = $this->repo->findCourseBySlug((string) ($request->body['course_slug'] ?? ''), true);
        if ($course === null) {
            Flash::set('error', 'Course not found.');
            return Response::redirect('/admin/lms');
        }
        try {
            $this->repo->saveLesson((int) $course['id'], $request->body);
            $this->audit->record((string) $user['email'], 'lms.lesson_saved', (string) ($request->body['slug'] ?? ''));
            Flash::set('success', 'Lesson saved.');
        } catch (\Throwable $e) {
            Flash::set('error', $e->getMessage());
        }
        return Response::redirect('/admin/lms');
    }

    private function apiListCourses(Request $request): Response
    {
        $agent = $this->requireScope($request, 'lms:read');
        if ($agent instanceof Response) {
            return $agent;
        }
        return Response::json(['courses' => $this->repo->listCourses(null)]);
    }

    private function apiSaveCourse(Request $request): Response
    {
        $agent = $this->requireScope($request, 'lms:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        try {
            $id = $this->repo->saveCourse($request->body);
            return Response::json(['ok' => true, 'id' => $id], 201);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function apiSaveLesson(Request $request): Response
    {
        $agent = $this->requireScope($request, 'lms:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $course = $this->repo->findCourseBySlug((string) ($request->body['course_slug'] ?? ''), true);
        if ($course === null) {
            return Response::json(['error' => 'Course not found.'], 404);
        }
        try {
            $id = $this->repo->saveLesson((int) $course['id'], $request->body);
            return Response::json(['ok' => true, 'id' => $id], 201);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function apiListEnrollments(Request $request): Response
    {
        $agent = $this->requireScope($request, 'lms:read');
        if ($agent instanceof Response) {
            return $agent;
        }
        return Response::json(['enrollments' => $this->repo->listEnrollments(100)]);
    }

    private function apiEnroll(Request $request): Response
    {
        $agent = $this->requireScope($request, 'lms:write');
        if ($agent instanceof Response) {
            return $agent;
        }
        $course = $this->repo->findCourseBySlug((string) ($request->body['course_slug'] ?? ''), true);
        if ($course === null) {
            return Response::json(['error' => 'Course not found.'], 404);
        }
        try {
            $this->enrollAndNotify((int) $course['id'], (string) $course['slug'], (string) $course['title'], (string) ($request->body['email'] ?? ''), 'agent:' . $agent['label']);
            return Response::json(['ok' => true]);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }
    }

    private function currentLearnerEmail(): string
    {
        if (isset($_SESSION[self::LEARNER_KEY]) && is_string($_SESSION[self::LEARNER_KEY])) {
            return strtolower(trim($_SESSION[self::LEARNER_KEY]));
        }
        $user = $this->auth->currentUser();
        return $user !== null ? strtolower(trim((string) ($user['email'] ?? ''))) : '';
    }

    private function renderThemed(string $title, string $html, string $layoutKey, int $status = 200): Response
    {
        $themeSlug = 'milagu-org';
        $manifest = $this->themes->loadManifest($themeSlug);
        $rawAssets = is_array($manifest['assets'] ?? null) ? $manifest['assets'] : [];
        $css = [];
        foreach ((array) ($rawAssets['css'] ?? []) as $file) {
            $name = basename((string) $file);
            $disk = $this->themes->themeDir($themeSlug) . '/assets/' . $name;
            $ver = is_file($disk) ? substr((string) hash_file('sha256', $disk), 0, 10) : '1.0.0';
            $css[] = '/theme-assets/' . $themeSlug . '/' . $name . '?v=' . $ver;
        }
        $js = [];
        foreach ((array) ($rawAssets['js'] ?? []) as $file) {
            $name = basename((string) $file);
            $disk = $this->themes->themeDir($themeSlug) . '/assets/' . $name;
            $ver = is_file($disk) ? substr((string) hash_file('sha256', $disk), 0, 10) : '1.0.0';
            $js[] = '/theme-assets/' . $themeSlug . '/' . $name . '?v=' . $ver;
        }
        $ctx = new ViewContext(
            site: ['name' => 'Milagu', 'tagline' => 'Courses', 'version' => '1.0.0', 'newsletter_enabled' => false],
            tokens: $this->themes->resolveTokens($themeSlug),
            menus: [
                'header' => [
                    ['label' => 'Home', 'url' => '/'],
                    ['label' => 'Courses', 'url' => '/courses'],
                    ['label' => 'Shop', 'url' => '/shop'],
                    ['label' => 'Docs', 'url' => '/docs'],
                ],
                'footer' => [],
            ],
            page: ['title' => $title, 'html' => $html, 'blocks' => [], 'wide' => true],
            items: [],
            user: $this->auth->currentUser(),
            csrf: Csrf::token(),
            routes: ['home' => '/', 'blog' => '/blog'],
            assets: ['css' => $css, 'js' => $js],
            themeSlug: $themeSlug,
        );
        return Response::html($this->themes->render($themeSlug, $layoutKey, $ctx), $status);
    }

    /** @return array<string, mixed>|Response */
    private function requireAdmin(Request $request, bool $checkCsrf): array|Response
    {
        $user = $this->auth->currentUser();
        if ($user === null) {
            return Response::redirect('/admin/login');
        }
        if (!in_array(strtolower((string) ($user['role'] ?? '')), ['admin', 'editor'], true)) {
            return Response::html('<h1>403 — Forbidden</h1>', 403);
        }
        if ($checkCsrf && !Csrf::verify((string) ($request->body['_csrf'] ?? ''))) {
            return Response::text('Invalid CSRF token.', 403);
        }
        return $user;
    }

    /** @return array<string, mixed>|Response */
    private function requireScope(Request $request, string $scope): array|Response
    {
        if (!$this->limiter->allow('agent:' . $request->clientIp($this->trustedProxies), 120, 60)) {
            return Response::json(['error' => 'Rate limit exceeded.'], 429);
        }
        $agent = $this->auth->verifyAgentKey($request->bearerToken(), $scope);
        if ($agent === null) {
            return Response::json(['error' => "Invalid or missing agent key with scope '{$scope}'."], 401);
        }
        return $agent;
    }
}
