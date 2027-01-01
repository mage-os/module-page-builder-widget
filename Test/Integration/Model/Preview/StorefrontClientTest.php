<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Model\Preview;

use GuzzleHttp\Client;
use GuzzleHttp\ClientFactory;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use MageOS\PageBuilderWidget\Model\Preview\BatchFailedException;
use MageOS\PageBuilderWidget\Model\Preview\StorefrontClient;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which failures may come from one widget of the batch
 *
 * @magentoAppArea adminhtml
 */
class StorefrontClientTest extends TestCase
{
    /**
     * Failures provider: answer of the storefront, whether one widget may be the reason
     *
     * @return array<string, array{Response|ConnectException, bool}>
     */
    public static function failuresProvider(): array
    {
        $request = new Request('POST', 'https://example.com/');

        return [
            'fatal error' => [new Response(500), true],
            'crash behind a proxy' => [new Response(502), true],
            'page without previews' => [new Response(200, [], '<html></html>'), true],
            'too slow' => [
                new ConnectException('timeout', $request, null, ['errno' => 28, 'pretransfer_time' => 0.01]),
                true,
            ],
            'not reachable' => [
                new ConnectException('timeout', $request, null, ['errno' => 28, 'pretransfer_time' => 0.0]),
                false,
            ],
            'unknown host' => [new ConnectException('no host', $request), false],
            'refused' => [new Response(403), false],
            'other site' => [new Response(302), false],
            'maintenance' => [new Response(503), false],
        ];
    }

    /**
     * Test only failures of the rendering are reported as failures of the batch
     *
     * @param Response|ConnectException $answer
     * @param bool $isBatchFailure
     * @dataProvider failuresProvider
     */
    #[DataProvider('failuresProvider')]
    public function testFailuresOfTheRenderingAreReported(
        Response|ConnectException $answer,
        bool $isBatchFailure
    ): void {
        $objectManager = Bootstrap::getObjectManager();
        $factory = $this->createStub(ClientFactory::class);
        $factory->method('create')->willReturn(new Client(['handler' => new MockHandler([$answer])]));
        $client = $objectManager->create(StorefrontClient::class, ['clientFactory' => $factory]);

        try {
            $client->render($objectManager->get(StoreManagerInterface::class)->getStore(1), 0, ['w1' => '{{widget }}']);
            $this->fail('No exception');
        } catch (LocalizedException $e) {
            $this->assertSame($isBatchFailure, $e instanceof BatchFailedException);
            $this->assertStringNotContainsString('://', $e->getMessage(), 'the URL is only in the log');
        }
    }
}
