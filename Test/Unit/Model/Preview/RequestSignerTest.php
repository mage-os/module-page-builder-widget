<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Unit\Model\Preview;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Exception\LocalizedException;
use MageOS\PageBuilderWidget\Model\Preview\RequestSigner;
use PHPUnit\Framework\TestCase;

class RequestSignerTest extends TestCase
{
    /** @var array<string, string> */
    private array $cache = [];

    /**
     * Signer
     *
     * @param string $key
     */
    private function signer(string $key = "old-key\nnew-key"): RequestSigner
    {
        $config = $this->createStub(DeploymentConfig::class);
        $config->method('get')->willReturn($key);
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $id) => $this->cache[$id] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $id) {
            $this->cache[$id] = $data;

            return true;
        });

        return new RequestSigner($config, $cache);
    }

    /**
     * Test a signed body is accepted once
     */
    public function testASignedBodyIsAcceptedOnce(): void
    {
        $signer = $this->signer();
        $body = $signer->createBody(['store_id' => 1, 'items' => ['a' => '{{widget type="X"}}']], 1000);

        $payload = $signer->verify($body, $signer->sign($body), 1000);
        $this->assertSame(1, $payload['store_id']);

        $this->expectException(LocalizedException::class);
        $signer->verify($body, $signer->sign($body), 1001);
    }

    /**
     * Test a changed body is rejected
     */
    public function testAChangedBodyIsRejected(): void
    {
        $signer = $this->signer();
        $body = $signer->createBody(['store_id' => 1], 1000);
        $signature = $signer->sign($body);

        $this->expectException(LocalizedException::class);
        $signer->verify(str_replace('"store_id":1', '"store_id":2', $body), $signature, 1000);
    }

    /**
     * Test an expired body is rejected
     */
    public function testAnExpiredBodyIsRejected(): void
    {
        $signer = $this->signer();
        $body = $signer->createBody(['store_id' => 1], 1000);

        $this->expectException(LocalizedException::class);
        $signer->verify($body, $signer->sign($body), 1000 + RequestSigner::LIFETIME + 1);
    }

    /**
     * Test another installation can not sign
     */
    public function testAnotherInstallationCanNotSign(): void
    {
        $body = $this->signer()->createBody(['store_id' => 1], 1000);
        $foreign = $this->signer('another-key')->sign($body);

        $this->expectException(LocalizedException::class);
        $this->signer()->verify($body, $foreign, 1000);
    }

    /**
     * Test the newest key is used
     */
    public function testTheNewestKeyIsUsed(): void
    {
        $this->assertSame($this->signer("old\nnew")->sign('x'), $this->signer('new')->sign('x'));
    }
}
