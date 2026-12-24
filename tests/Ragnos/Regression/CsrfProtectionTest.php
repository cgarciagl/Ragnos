<?php

namespace Tests\Ragnos\Regression;

use CodeIgniter\Config\Services;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Ragnos\RagnosTestCase;

/**
 * La protección CSRF está activa por defecto: un POST del navegador sin token
 * se rechaza; con token pasa; el modo API con Bearer no necesita token.
 */
final class CsrfProtectionTest extends RagnosTestCase
{
    use FeatureTestTrait;

    private const HTML = '<table><tr><td>1</td></tr></table>';

    protected function tearDown(): void
    {
        $cookieName = config(\Config\Security::class)->cookieName;
        unset($_COOKIE[$cookieName]);
        service('superglobals')->unsetCookie($cookieName);
        Services::resetSingle('security');
        parent::tearDown();
    }

    public function testFiltersConfigEnablesCsrfAndSecureHeaders(): void
    {
        $filters = config(\Config\Filters::class);

        $this->assertSame(\Ragnos\Filters\RagnosCsrf::class, $filters->aliases['csrf']);
        $this->assertArrayHasKey('csrf', $filters->globals['before']);
        $this->assertContains('secureheaders', $filters->globals['after']);
    }

    public function testPostWithoutTokenIsRejected(): void
    {
        $this->expectException(SecurityException::class);

        $this->call('POST', 'ragnos/export-xlsx', ['html' => self::HTML, 'filename' => 'x.xlsx']);
    }

    public function testPostWithTokenPasses(): void
    {
        $result = $this->withSession(['usu_id' => 1])->call('POST', 'ragnos/export-xlsx', ['html' => self::HTML, 'filename' => 'x.xlsx'] + $this->csrfFields());

        $result->assertStatus(200);
    }

    public function testTokenInHeaderPasses(): void
    {
        $fields = $this->csrfFields();
        $config = config(\Config\Security::class);

        $result = $this->withSession(['usu_id' => 1])->withHeaders([$config->headerName => reset($fields)])
            ->call('POST', 'ragnos/export-xlsx', ['html' => self::HTML, 'filename' => 'x.xlsx']);

        $result->assertStatus(200);
    }

    public function testBearerRequestSkipsCsrf(): void
    {
        // Con Bearer el filtro CSRF no actúa; se inicia sesión para pasar checkLogin
        // y comprobar que la petición llega al controlador (200), no que la frena el CSRF.
        $result = $this->withSession(['usu_id' => 1])->withHeaders(['Authorization' => 'Bearer abc123'])
            ->call('POST', 'ragnos/export-xlsx', ['html' => self::HTML, 'filename' => 'x.xlsx']);

        $result->assertStatus(200);
    }

    public function testBearerDetection(): void
    {
        $request = Services::incomingrequest(null, false);

        $request->setHeader('Authorization', 'Bearer abc');
        $this->assertTrue(\Ragnos\Filters\RagnosCsrf::hasBearerToken($request));

        $request->setHeader('Authorization', 'Basic abc');
        $this->assertFalse(\Ragnos\Filters\RagnosCsrf::hasBearerToken($request));

        $request->setHeader('Authorization', 'Bearer ');
        $this->assertFalse(\Ragnos\Filters\RagnosCsrf::hasBearerToken($request));
    }
}
