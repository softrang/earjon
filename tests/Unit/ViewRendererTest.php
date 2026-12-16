<?php

declare(strict_types=1);

namespace Earjon\Tests\Unit;

use Earjon\View\Renderer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ViewRendererTest extends TestCase
{
    public function testItRendersTemplatesWithLayoutAndEscapedData(): void
    {
        $renderer = new Renderer(dirname(__DIR__) . '/Fixtures/views');

        self::assertSame(
            '<main>&lt;EARJON&gt;</main>' . PHP_EOL,
            $renderer->render('pages.home', ['name' => '<EARJON>'], 'layout')
        );
    }

    public function testItRejectsTraversalAndReportsMissingTemplates(): void
    {
        $renderer = new Renderer(dirname(__DIR__) . '/Fixtures/views');

        try {
            $renderer->render('../README');
            self::fail('Traversal in view names should be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(RuntimeException::class);
        $renderer->render('missing');
    }

    public function testItCleansNestedOutputBuffersWhenATemplateThrows(): void
    {
        $renderer = new Renderer(dirname(__DIR__) . '/Fixtures/views');
        $initialBufferLevel = ob_get_level();

        try {
            $renderer->render('broken');
            self::fail('The template exception should propagate.');
        } catch (RuntimeException $exception) {
            self::assertSame('template failed', $exception->getMessage());
        }

        self::assertSame($initialBufferLevel, ob_get_level());
    }
}
