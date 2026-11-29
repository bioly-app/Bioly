<?php

declare(strict_types=1);

namespace Bioly\Tests\Unit;

use Bioly\Http\Controller\SiteController;
use Bioly\Kernel;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Error pages get the same security headers as normal pages,
 * and unknown backend addresses look exactly like existing ones.
 */
final class ErrorPageTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $repo = dirname(__DIR__, 2);
        $this->root = sys_get_temp_dir() . '/bioly-error-test-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/data', 0775, true);

        foreach (['config', 'lang', 'migrations', 'public', 'resources', 'src', 'templates', 'vendor', 'VERSION'] as $name) {
            symlink($repo . '/' . $name, $this->root . '/' . $name);
        }
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root . '/data', \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root . '/data');
        foreach (scandir($this->root) ?: [] as $name) {
            if (is_link($this->root . '/' . $name)) {
                unlink($this->root . '/' . $name);
            }
        }
        rmdir($this->root);
    }

    public function testNotFoundPageCarriesSecurityHeaders(): void
    {
        // Not installed: /install/... still runs through routing and ends in a 404.
        $response = $this->request('GET', '/install/unknown');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringContainsString("default-src 'self'", $response->getHeaderLine('Content-Security-Policy'));
        self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        self::assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'));
        self::assertSame('max-age=31536000', $response->getHeaderLine('Strict-Transport-Security'));
    }

    #[RunInSeparateProcess]
    public function testUnknownBackendPagesBehaveLikeExistingOnes(): void
    {
        $this->install();

        $existing = $this->request('GET', '/admin/settings');
        $unknown = $this->request('GET', '/admin/does-not-exist');
        $wrongMethod = $this->request('GET', '/admin/logout');

        self::assertSame(302, $existing->getStatusCode());
        self::assertSame('/admin/login', $existing->getHeaderLine('Location'));
        self::assertSame(302, $unknown->getStatusCode());
        self::assertSame('/admin/login', $unknown->getHeaderLine('Location'));
        self::assertSame(302, $wrongMethod->getStatusCode());

        $existingApi = $this->request('GET', '/admin/api/state');
        $unknownApi = $this->request('GET', '/admin/api/nothing-here');

        self::assertSame(401, $existingApi->getStatusCode());
        self::assertSame(401, $unknownApi->getStatusCode());
        self::assertSame((string) $existingApi->getBody(), (string) $unknownApi->getBody());
    }

    #[RunInSeparateProcess]
    public function testNoSecurityTxtWithoutContact(): void
    {
        $this->install();

        self::assertSame(404, $this->request('GET', '/.well-known/security.txt')->getStatusCode());
    }

    #[RunInSeparateProcess]
    public function testOptionalServerSettings(): void
    {
        $this->install();
        $this->addToConfig(['hsts_include_subdomains' => true, 'security_contact' => 'security@example.org']);

        $response = $this->request('GET', '/.well-known/security.txt');
        $body = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('text/plain', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString("Contact: mailto:security@example.org\n", $body);
        self::assertMatchesRegularExpression('/^Expires: \d{4}-\d{2}-\d{2}T00:00:00Z$/m', $body);
        self::assertSame('max-age=31536000; includeSubDomains', $response->getHeaderLine('Strict-Transport-Security'));
    }

    public function testSecurityContactAcceptsOnlyMailAndHttps(): void
    {
        self::assertSame('mailto:a@example.org', SiteController::securityContact('a@example.org'));
        self::assertSame('mailto:a@example.org', SiteController::securityContact('mailto:a@example.org'));
        self::assertSame('https://example.org/security', SiteController::securityContact('https://example.org/security'));
        self::assertNull(SiteController::securityContact('http://example.org'));
        self::assertNull(SiteController::securityContact("a@example.org\nContact: x"));
        self::assertNull(SiteController::securityContact(''));
    }

    /** Like an owner editing data/config.php by hand. @param array<string, mixed> $extra */
    private function addToConfig(array $extra): void
    {
        $values = (require $this->root . '/data/config.php') + $extra;
        file_put_contents($this->root . '/data/config.php', '<?php return ' . var_export($values, true) . ';');
    }

    private function install(): void
    {
        $services = \Bioly\Services::fromRoot($this->root);
        $services->ensureDataFolders();
        $services->config()->create();
        $services->migrator()->migrate();
        $services->settingsRepository()->set('install', ['completed_at' => '2026-01-01T00:00:00Z', 'version' => $services->settings['version']]);

        // Like the first request after an install: brings data and published page up to date.
        if ($services->afterUpdate()->needed()) {
            $services->afterUpdate()->run();
        }
    }

    private function request(string $method, string $path): ResponseInterface
    {
        $request = (new ServerRequestFactory())->createServerRequest($method, 'https://bioly.test' . $path);

        return Kernel::create($this->root)->handle($request);
    }
}
