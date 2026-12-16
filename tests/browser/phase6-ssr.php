<?php

declare(strict_types=1);

use Earjon\Rendering\RenderingMode;
use Earjon\Rendering\ServerComponentInterface;
use Earjon\Rendering\ServerNode;
use Earjon\Rendering\ServerRenderer;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$component = new class implements ServerComponentInterface {
    public function render(array $props, array $state): ServerNode|string|int|float|bool|array|null
    {
        return ServerNode::element('button', [
            'class' => 'server-counter',
        ], ['Count: ', $state['count']]);
    }
};

$renderer = new ServerRenderer();
$body = $renderer->renderComponent($component, [], ['count' => 12]);
echo $renderer->renderPage($body, [
    'mode' => RenderingMode::HYBRID,
    'component' => 'Counter',
    'state' => ['count' => 12],
    'seo' => ['title' => 'EARJON PHP SSR integration'],
    'script' => '/tests/browser/phase6-ssr.js',
]);
