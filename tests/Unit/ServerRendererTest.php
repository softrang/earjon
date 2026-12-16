<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\Rendering\RenderingMode;
use Earjon\Rendering\ServerComponentInterface;
use Earjon\Rendering\ServerNode;
use Earjon\Rendering\ServerRenderer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ServerRendererTest extends TestCase
{
    public function testItRendersSafeServerComponentsAndEscapesTextAndAttributes(): void
    {
        $renderer = new ServerRenderer();
        $component = new class implements ServerComponentInterface {
            public function render(array $props, array $state): ServerNode|string|int|float|bool|array|null
            {
                return ServerNode::element('button', [
                    'class' => $props['class'],
                    'disabled' => false,
                ], ['Hello ', $state['name']]);
            }
        };

        self::assertSame(
            '<button class="&quot;primary&quot;">Hello &lt;EARJON&gt;</button>',
            $renderer->renderComponent($component, ['class' => '"primary"'], ['name' => '<EARJON>'])
        );
    }

    public function testItRendersPageModesSeoAndScriptSafeHydrationState(): void
    {
        $renderer = new ServerRenderer();
        $page = $renderer->renderPage('<main>Counter</main>', [
            'mode' => RenderingMode::HYBRID,
            'component' => 'Counter',
            'props' => ['label' => 'count'],
            'state' => ['value' => '</script><script>alert(1)</script>'],
            'seo' => [
                'title' => 'EARJON <Framework>',
                'description' => 'A & safe description',
                'canonical' => '/counter',
            ],
        ]);

        self::assertStringContainsString('data-earjon-mode="hybrid"', $page);
        self::assertStringContainsString('data-earjon-component="Counter"', $page);
        self::assertStringContainsString('"props":{"label":"count"}', $page);
        self::assertStringContainsString('<title>EARJON &lt;Framework&gt;</title>', $page);
        self::assertStringContainsString('name="description" content="A &amp; safe description"', $page);
        self::assertStringContainsString('href="/counter"', $page);
        self::assertStringContainsString('<main>Counter</main>', $page);
        self::assertStringContainsString('\u003C/script\u003E', $page);

        $clientPage = $renderer->renderPage('<p>not rendered on client-only routes</p>', [
            'mode' => RenderingMode::CSR,
        ]);
        self::assertStringContainsString('data-earjon-mode="csr"', $clientPage);
        self::assertStringContainsString('"props":{}', $clientPage);
        self::assertStringNotContainsString('not rendered on client-only routes', $clientPage);
    }

    public function testItRejectsUnsafeServerRenderedUrls(): void
    {
        $renderer = new ServerRenderer();

        $this->expectException(InvalidArgumentException::class);
        $renderer->renderComponent(new class implements ServerComponentInterface {
            public function render(array $props, array $state): ServerNode|string|int|float|bool|array|null
            {
                return ServerNode::element('img', ['src' => 'javascript:alert(1)']);
            }
        });
    }

    public function testItRejectsInlineEventAttributesAndExecutableElements(): void
    {
        $renderer = new ServerRenderer();
        $component = new class implements ServerComponentInterface {
            public function render(array $props, array $state): ServerNode|string|int|float|bool|array|null
            {
                return ServerNode::element('button', ['onclick' => 'alert(1)']);
            }
        };

        try {
            $renderer->renderComponent($component);
            self::fail('Inline event attributes should be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $component = new class implements ServerComponentInterface {
            public function render(array $props, array $state): ServerNode|string|int|float|bool|array|null
            {
                return ServerNode::element('script');
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $renderer->renderComponent($component);
    }

    public function testSsrOnlyPagesCannotLoadTheClientApplicationModule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ServerRenderer())->renderPage('', [
            'mode' => RenderingMode::SSR,
            'script' => '/assets/app.js',
        ]);
    }
}
