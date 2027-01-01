<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Controller\Preview;

use Laminas\Http\Headers;
use MageOS\PageBuilderWidget\Model\Preview\RequestSigner;
use MageOS\PageBuilderWidget\Model\Preview\ResponseParser;
use MageOS\PageBuilderWidget\Test\Integration\Fixture\CmsBlock;
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\TestFramework\Fixture\Config as ConfigFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * The storefront route that renders the stage previews: it renders signed requests only.
 *
 * @magentoAppArea frontend
 * @magentoDbIsolation enabled
 */
class RenderTest extends AbstractController
{
    private const URI = 'pagebuilderwidget/preview/render';

    /**
     * Test a request signed by the admin is rendered as a storefront page with the widgets
     */
    #[DataFixture(CmsBlock::class, ['content' => '<p>Preview of the fixture block</p>'], 'block')]
    public function testASignedRequestRendersTheWidgets(): void
    {
        $body = $this->body($this->blockDirective());
        $this->post($body, $this->signer()->sign($body));

        $this->assertSame(200, $this->httpResponse()->getHttpResponseCode());
        $preview = $this->get(ResponseParser::class)->parse(
            (string)$this->httpResponse()->getBody(),
            (string)json_decode($body, true)['nonce']
        );
        $this->assertStringContainsString('Preview of the fixture block', $preview['items']['w1']['html']);
        $this->assertFalse($preview['items']['w1']['error']);
    }

    /**
     * Test a store view that shares its URL with the default one is rendered in its own language
     *
     * No transaction: a new store view may need new sequence tables. The fixtures remove what they create.
     */
    #[
        DbIsolation(false),
        DataFixture(StoreFixture::class, ['code' => 'pbw_italian'], 'store'),
        ConfigFixture('general/locale/code', 'it_IT', 'store', 'pbw_italian'),
        DataFixture(CmsBlock::class, ['content' => '<p>Preview of the fixture block</p>'], 'block')
    ]
    public function testASwitchedStoreViewIsRenderedInItsLanguage(): void
    {
        $store = DataFixtureStorageManager::getStorage()->get('store');
        $this->assertInstanceOf(StoreInterface::class, $store);
        $body = $this->body($this->blockDirective(), (int)$store->getId());
        $this->post($body, $this->signer()->sign($body));

        $this->assertSame(200, $this->httpResponse()->getHttpResponseCode());
        $this->assertSame('it_IT', $this->get(ResolverInterface::class)->getLocale());
        $this->assertStringContainsString('/it_IT/', (string)$this->httpResponse()->getBody());
    }

    /**
     * Test the preview doesn't share the block cache with the storefront; a refused request doesn't switch it off
     */
    #[DataFixture(CmsBlock::class, ['content' => '<p>Preview of the fixture block</p>'], 'block')]
    public function testThePreviewDoesNotUseTheBlockCache(): void
    {
        $cacheState = $this->get(CacheState::class);
        $before = $cacheState->isEnabled(AbstractBlock::CACHE_GROUP);
        $cacheState->setEnabled(AbstractBlock::CACHE_GROUP, true);
        try {
            $body = $this->body($this->blockDirective());
            $this->post($body, '');
            $this->assertTrue($cacheState->isEnabled(AbstractBlock::CACHE_GROUP));

            $this->getRequest()->setDispatched(false);
            $this->post($body, $this->signer()->sign($body));
            $this->assertFalse($cacheState->isEnabled(AbstractBlock::CACHE_GROUP));
        } finally {
            $cacheState->setEnabled(AbstractBlock::CACHE_GROUP, $before);
        }
    }

    /**
     * Test a widget that fails is reported as an error, and the widgets after it are rendered
     */
    #[DataFixture(CmsBlock::class, ['content' => '<p>Preview of the fixture block</p>'], 'block')]
    public function testAFailingWidgetIsReportedAsAnError(): void
    {
        $directive = $this->blockDirective();
        $body = $this->signer()->createBody(['store_id' => 1, 'theme_id' => 0, 'items' => [
            'broken' => str_replace('default.phtml', 'missing.phtml', $directive),
            'good' => $directive,
        ]]);
        $this->post($body, $this->signer()->sign($body));

        $items = $this->get(ResponseParser::class)->parse(
            (string)$this->httpResponse()->getBody(),
            (string)json_decode($body, true)['nonce']
        )['items'];
        $this->assertTrue($items['broken']['error']);
        $this->assertSame('', $items['broken']['html']);
        $this->assertFalse($items['good']['error']);
        $this->assertStringContainsString('Preview of the fixture block', $items['good']['html']);
    }

    /**
     * Test a custom theme that was deleted is replaced by the theme of the store view
     */
    #[DataFixture(CmsBlock::class, ['content' => '<p>Preview of the fixture block</p>'], 'block')]
    public function testADeletedThemeIsReplacedByTheThemeOfTheStoreView(): void
    {
        $body = $this->body($this->blockDirective(), 1, 999999);
        $this->post($body, $this->signer()->sign($body));

        $this->assertSame(200, $this->httpResponse()->getHttpResponseCode());
        $this->assertStringContainsString('Preview of the fixture block', (string)$this->httpResponse()->getBody());
    }

    /**
     * Test a request without a signature is refused
     */
    #[DataFixture(CmsBlock::class, ['content' => '<p>Preview of the fixture block</p>'], 'block')]
    public function testAnUnsignedRequestIsRefused(): void
    {
        $this->post($this->body($this->blockDirective()), '');

        $this->assertSame(403, $this->httpResponse()->getHttpResponseCode());
        $this->assertStringNotContainsString('Preview of the fixture block', (string)$this->httpResponse()->getBody());
    }

    /**
     * Test a signed request whose body was changed is refused
     */
    #[DataFixture(CmsBlock::class, ['content' => '<p>Preview of the fixture block</p>'], 'block')]
    public function testAChangedRequestIsRefused(): void
    {
        $body = $this->body($this->blockDirective());
        $signature = $this->signer()->sign($body);

        $this->post(str_replace('"store_id":1', '"store_id":0', $body), $signature);

        $this->assertSame(403, $this->httpResponse()->getHttpResponseCode());
    }

    /**
     * Test a signed request with something other than a widget directive is refused
     */
    public function testOnlyWidgetDirectivesAreRendered(): void
    {
        $body = $this->body('{{config path="web/secure/base_url"}}');
        $this->post($body, $this->signer()->sign($body));

        $this->assertSame(403, $this->httpResponse()->getHttpResponseCode());
    }

    /**
     * The directive of the CMS Static Block widget for the fixture block
     */
    private function blockDirective(): string
    {
        $block = DataFixtureStorageManager::getStorage()->get('block');
        $this->assertInstanceOf(BlockInterface::class, $block);

        return '{{widget type="Magento\Cms\Block\Widget\Block" template="widget/static_block/default.phtml"'
            . ' block_id="' . (int)$block->getId() . '"}}';
    }

    /**
     * A preview batch as the admin creates it
     *
     * @param string $directive
     * @param int $storeId
     * @param int $themeId
     */
    private function body(string $directive, int $storeId = 1, int $themeId = 0): string
    {
        return $this->signer()->createBody([
            'store_id' => $storeId,
            'theme_id' => $themeId,
            'items' => ['w1' => $directive],
        ]);
    }

    /**
     * Posts a batch to the storefront route
     *
     * @param string $body
     * @param string $signature
     */
    private function post(string $body, string $signature): void
    {
        $request = $this->httpRequest();
        $request->setMethod('POST');
        $request->setContent($body);
        if ($signature !== '') {
            $headers = $request->getHeaders();
            $this->assertInstanceOf(Headers::class, $headers);
            $headers->addHeaderLine(RequestSigner::HEADER, $signature);
        }
        $this->dispatch(self::URI);
    }

    /**
     * Request signer
     */
    private function signer(): RequestSigner
    {
        return $this->get(RequestSigner::class);
    }

    /**
     * The HTTP request of the test
     */
    private function httpRequest(): HttpRequest
    {
        $request = $this->getRequest();
        $this->assertInstanceOf(HttpRequest::class, $request);

        return $request;
    }

    /**
     * The HTTP response of the test
     */
    private function httpResponse(): HttpResponse
    {
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);

        return $response;
    }

    /**
     * An object of the application
     *
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function get(string $class): object
    {
        $object = $this->_objectManager->get($class);
        if (!$object instanceof $class) {
            $this->fail($class . ' is not available');
        }

        return $object;
    }
}
