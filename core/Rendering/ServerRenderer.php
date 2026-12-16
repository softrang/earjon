<?php

declare(strict_types=1);

namespace Earjon\Rendering;

use InvalidArgumentException;
use JsonException;

final class ServerRenderer
{
    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta',
        'param', 'source', 'track', 'wbr',
    ];

    private const BOOLEAN_ATTRIBUTES = [
        'allowfullscreen', 'async', 'autofocus', 'autoplay', 'checked', 'controls',
        'disabled', 'hidden', 'loop', 'multiple', 'muted', 'open', 'readonly',
        'required', 'selected',
    ];

    private const URL_ATTRIBUTES = ['href', 'src', 'action', 'formaction', 'poster', 'xlink:href'];

    private const FORBIDDEN_ELEMENTS = [
        'script', 'style', 'template', 'iframe', 'object', 'embed', 'base', 'meta', 'link',
    ];

    /**
     * @param array<string, mixed> $props
     * @param array<string, mixed> $state
     */
    public function renderComponent(ServerComponentInterface $component, array $props = [], array $state = []): string
    {
        return $this->renderNode($component->render($props, $state));
    }

    /**
     * @param array<string, mixed> $options
     * @throws JsonException
     */
    public function renderPage(string $content, array $options = []): string
    {
        $mode = $this->mode($options['mode'] ?? RenderingMode::HYBRID);
        $rootId = $options['rootId'] ?? 'app';
        if (!is_string($rootId) || preg_match('/^[A-Za-z][A-Za-z0-9_:.-]*$/D', $rootId) !== 1) {
            throw new InvalidArgumentException('The hydration root ID must be a valid HTML identifier.');
        }

        $component = $options['component'] ?? null;
        if ($component !== null && (!is_string($component) || $component === '')) {
            throw new InvalidArgumentException('The component name must be a non-empty string or null.');
        }
        $props = $this->objectOption($options, 'props');
        $state = $this->objectOption($options, 'state');
        $seo = $options['seo'] ?? [];
        if (!is_array($seo)) {
            throw new InvalidArgumentException('SEO metadata must be an array.');
        }
        $language = $options['language'] ?? 'en';
        if (!is_string($language) || preg_match('/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/D', $language) !== 1) {
            throw new InvalidArgumentException('The document language tag is invalid.');
        }

        $stateId = $rootId . '-state';
        $manifest = json_encode([
            'mode' => $mode->value,
            'component' => $component,
            'props' => $props,
            'state' => $state,
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        $rootContent = $mode === RenderingMode::CSR ? '' : $content;
        $componentAttribute = $component === null
            ? ''
            : ' data-earjon-component="' . $this->escape($component) . '"';
        $document = '<!doctype html><html lang="' . $this->escape($language) . '"><head>'
            . '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . $this->renderSeo($seo)
            . '</head><body><div id="' . $this->escape($rootId) . '" data-earjon-mode="'
            . $mode->value . '" data-earjon-state-id="' . $this->escape($stateId) . '"'
            . $componentAttribute . '>' . $rootContent . '</div><script type="application/json" id="'
            . $this->escape($stateId) . '">' . $manifest . '</script>';

        $script = $options['script'] ?? null;
        if ($script !== null) {
            if ($mode === RenderingMode::SSR) {
                throw new InvalidArgumentException('SSR-only pages cannot include a client application module.');
            }
            if (!is_string($script) || $script === '' || str_starts_with($script, '//')
                || preg_match('/^(?:javascript|vbscript|data):/i', preg_replace('/[\x00-\x20\x7f]/', '', $script) ?? $script) === 1) {
                throw new InvalidArgumentException('The application module URL is invalid.');
            }
            $document .= '<script type="module" src="' . $this->escape($script) . '"></script>';
        }

        return $document . '</body></html>';
    }

    private function renderNode(ServerNode|string|int|float|bool|array|null $node): string
    {
        if ($node === null || is_bool($node)) {
            return '';
        }
        if (is_string($node) || is_int($node) || is_float($node)) {
            return $this->escape((string) $node);
        }
        if (is_array($node)) {
            $html = '';
            foreach ($node as $child) {
                $html .= $this->renderNode($child);
            }

            return $html;
        }
        if (!$node instanceof ServerNode) {
            throw new InvalidArgumentException('Server component children must be scalar values, arrays, or ServerNode instances.');
        }

        $tag = strtolower($node->tag);
        if (preg_match('/^[A-Za-z][A-Za-z0-9-]*$/D', $node->tag) !== 1
            || in_array($tag, self::FORBIDDEN_ELEMENTS, true)) {
            throw new InvalidArgumentException(sprintf('The <%s> element is not allowed in server-rendered components.', $node->tag));
        }
        if (in_array($tag, self::VOID_ELEMENTS, true) && $node->children !== []) {
            throw new InvalidArgumentException(sprintf('The <%s> element cannot have children.', $tag));
        }

        $html = '<' . $tag;
        foreach ($node->attributes as $name => $value) {
            if (!is_string($name) || preg_match('/^[A-Za-z_:][A-Za-z0-9:._-]*$/D', $name) !== 1) {
                throw new InvalidArgumentException('Server-rendered attribute names must be valid HTML names.');
            }
            $normalizedName = strtolower($name);
            if (str_starts_with($normalizedName, 'on')
                || in_array($normalizedName, ['style', 'srcdoc', 'srcset', 'innerhtml', 'outerhtml', 'data-earjon-event-id'], true)) {
                throw new InvalidArgumentException(sprintf('The "%s" attribute is not allowed in server-rendered components.', $name));
            }
            if ($value === null || (in_array($normalizedName, self::BOOLEAN_ATTRIBUTES, true) && $value === false)) {
                continue;
            }
            if (in_array($normalizedName, self::BOOLEAN_ATTRIBUTES, true)) {
                if ($value !== true) {
                    throw new InvalidArgumentException(sprintf('The "%s" attribute must have a boolean value.', $name));
                }
                $html .= ' ' . $normalizedName;
                continue;
            }
            if (!is_scalar($value)) {
                throw new InvalidArgumentException(sprintf('The "%s" attribute value must be scalar.', $name));
            }

            $stringValue = (string) $value;
            if (in_array($normalizedName, self::URL_ATTRIBUTES, true)
                && preg_match('/^(?:javascript|vbscript|data):/i', preg_replace('/[\x00-\x20\x7f]/', '', $stringValue) ?? $stringValue) === 1) {
                throw new InvalidArgumentException(sprintf('Unsafe URL protocol in the "%s" attribute.', $name));
            }
            $html .= ' ' . $normalizedName . '="' . $this->escape($stringValue) . '"';
        }
        $html .= '>';
        if (in_array($tag, self::VOID_ELEMENTS, true)) {
            return $html;
        }
        foreach ($node->children as $child) {
            $html .= $this->renderNode($child);
        }

        return $html . '</' . $tag . '>';
    }

    /** @param array<string, mixed> $seo */
    private function renderSeo(array $seo): string
    {
        $html = '';
        if (isset($seo['title'])) {
            $html .= '<title>' . $this->escape($this->stringOption($seo, 'title')) . '</title>';
        }

        foreach (['description', 'keywords', 'robots'] as $name) {
            if (isset($seo[$name])) {
                $html .= '<meta name="' . $name . '" content="' . $this->escape($this->stringOption($seo, $name)) . '">';
            }
        }
        if (isset($seo['canonical'])) {
            $canonical = $this->stringOption($seo, 'canonical');
            $this->assertSafeUrl($canonical);
            $html .= '<link rel="canonical" href="' . $this->escape($canonical) . '">';
        }

        foreach (['og:title' => 'ogTitle', 'og:description' => 'ogDescription', 'og:image' => 'ogImage'] as $property => $key) {
            if (isset($seo[$key])) {
                $value = $this->stringOption($seo, $key);
                if ($key === 'ogImage') {
                    $this->assertSafeUrl($value);
                }
                $html .= '<meta property="' . $property . '" content="' . $this->escape($value) . '">';
            }
        }

        return $html;
    }

    private function mode(mixed $mode): RenderingMode
    {
        if (is_string($mode)) {
            $mode = RenderingMode::tryFrom($mode);
        }
        if (!$mode instanceof RenderingMode) {
            throw new InvalidArgumentException('Rendering mode must be ssr, csr, or hybrid.');
        }

        return $mode;
    }

    /** @param array<string, mixed> $options */
    private function objectOption(array $options, string $name): object
    {
        $value = $options[$name] ?? [];
        if (!is_array($value)) {
            throw new InvalidArgumentException(sprintf('The "%s" option must be an array.', $name));
        }
        foreach (array_keys($value) as $key) {
            if (!is_string($key)) {
                throw new InvalidArgumentException(sprintf('The "%s" option must use string keys.', $name));
            }
        }

        return (object) $value;
    }

    /** @param array<string, mixed> $options */
    private function stringOption(array $options, string $name): string
    {
        if (!is_string($options[$name])) {
            throw new InvalidArgumentException(sprintf('The "%s" SEO value must be a string.', $name));
        }

        return $options[$name];
    }

    private function assertSafeUrl(string $url): void
    {
        $normalized = preg_replace('/[\x00-\x20\x7f]/', '', $url) ?? $url;
        if (str_starts_with($normalized, '//')
            || preg_match('/^(?:javascript|vbscript|data):/i', $normalized) === 1) {
            throw new InvalidArgumentException('Unsafe URL protocols are not allowed in SEO metadata.');
        }
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
