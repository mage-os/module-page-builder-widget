<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Test\Integration\Controller\Adminhtml;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\Data\PageInterfaceFactory;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Model\Template\FilterProvider;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Data\Form\FormKey;
use Magento\Store\Model\App\Emulation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The admin controllers of the CMS Widget element: widget list, building the directive, previews, permissions.
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class WidgetElementTest extends AbstractBackendController
{
    private const URL = 'backend/pagebuilderwidget/contenttype_widget/';

    /**
     * Test the element lists the widgets that can be inserted
     */
    public function testTheElementListsTheWidgets(): void
    {
        $widgets = $this->postJson('metadata', []);

        $this->assertContains('Magento\Cms\Block\Widget\Block', array_column($widgets, 'type'));
        $this->assertContains('Magento\Cms\Block\Widget\Page\Link', array_column($widgets, 'type'));
        $this->assertSame('', $widgets[0]['type'], 'the first entry is the "Please Select" option');
    }

    /**
     * Values provider
     *
     * @return array<string, array{string}>
     */
    public static function valuesProvider(): array
    {
        return [
            'quotes and braces' => ['Tom & "Jerry" {braces} 100%'],
            'percent sequences' => ['Sale %41 off 100%25'],
        ];
    }

    /**
     * Test the form values become a directive that renders them unchanged on the storefront
     *
     * @param string $anchorText
     * @dataProvider valuesProvider
     */
    #[DataProvider('valuesProvider')]
    public function testTheFormBecomesADirectiveThatKeepsTheValues(string $anchorText): void
    {
        // Created here: Magento's CMS page data fixture only exists from 2.4.9 (the class's DB isolation removes it)
        $page = $this->get(PageInterfaceFactory::class)->create();
        $page->setIdentifier('mageos-pbw-link-target')->setTitle('PBW link target')->setIsActive(true);
        $page->setData('stores', [0]);
        $page = $this->get(PageRepositoryInterface::class)->save($page);
        $this->assertInstanceOf(PageInterface::class, $page);

        $result = $this->postJson('build', [
            'widget_type' => 'Magento\Cms\Block\Widget\Page\Link',
            'parameters' => [
                'page_id' => (string)$page->getId(),
                'anchor_text' => $anchorText,
                'template' => 'widget/link/link_inline.phtml',
                'not_a_parameter' => 'dropped',
            ],
        ]);

        $directive = (string)$result['widgetDeclaration'];
        $this->assertStringStartsWith('{{widget type="Magento\Cms\Block\Widget\Page\Link"', $directive);
        $this->assertStringNotContainsString('not_a_parameter', $directive);
        $emulation = $this->get(Emulation::class);
        $emulation->startEnvironmentEmulation(1, Area::AREA_FRONTEND, true);
        try {
            $html = $this->get(FilterProvider::class)->getPageFilter()->filter($directive);
        } finally {
            $emulation->stopEnvironmentEmulation();
        }
        $this->assertStringContainsString(
            $anchorText,
            html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5),
            'the storefront shows the anchor text as typed: ' . $html
        );
    }

    /**
     * Test an unknown widget type gives no directive
     */
    public function testAnUnknownWidgetTypeGivesNoDirective(): void
    {
        $result = $this->postJson('build', ['widget_type' => 'Magento\Framework\DataObject', 'parameters' => []]);

        $this->assertNull($result['widgetDeclaration']);
    }

    /**
     * Test the preview controller refuses anything but widget directives before asking the storefront
     */
    public function testThePreviewRefusesAnythingButWidgetDirectives(): void
    {
        $this->assertSame(['error' => 'Nothing to preview.'], $this->postJson('preview', ['items' => []]));

        $result = $this->postJson('preview', ['items' => ['w1' => '<script>alert(1)</script>']]);

        $this->assertTrue($result['items']['w1']['error']);
        $this->assertSame('', $result['items']['w1']['html']);
        $this->assertStringContainsString('too long to preview', $result['items']['w1']['message']);
    }

    /**
     * Test the element is refused without Content > Widgets
     */
    public function testTheElementIsRefusedWithoutContentWidgets(): void
    {
        $this->denyResources(['Magento_Widget::widget_instance']);

        $this->dispatchPost('metadata', []);

        $this->assertSame(403, $this->httpResponse()->getHttpResponseCode());
    }

    /**
     * Denies ACL resources to the admin user of the test
     *
     * @param list<string> $resources
     */
    private function denyResources(array $resources): void
    {
        $user = $this->_auth->getUser();
        $this->assertInstanceOf(User::class, $user);
        $acl = $this->get(AclBuilder::class)->getAcl();
        foreach ($resources as $resource) {
            // the user's own roles, as Magento's AbstractBackendController::testAclNoAccess() does
            $acl->deny($user->getRoles(), $resource);
        }
    }

    /**
     * Posts to an action of the element and returns the decoded JSON
     *
     * @param string $action
     * @param array<string, mixed> $post
     * @return array<int|string, mixed>
     */
    private function postJson(string $action, array $post): array
    {
        $this->dispatchPost($action, $post);
        $result = json_decode((string)$this->httpResponse()->getBody(), true);
        $this->assertIsArray($result, (string)$this->httpResponse()->getBody());

        return $result;
    }

    /**
     * Posts to an action of the element with a form key
     *
     * @param string $action
     * @param array<string, mixed> $post
     */
    private function dispatchPost(string $action, array $post): void
    {
        $request = $this->httpRequest();
        $request->setMethod('POST');
        $request->setPostValue($post + ['form_key' => $this->get(FormKey::class)->getFormKey()]);
        $this->dispatch(self::URL . $action);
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
