<?php

declare(strict_types=1);

namespace Earjon\Api;

use Earjon\Http\HttpException;
use Earjon\Http\Request;
use Earjon\Http\Response;
use Earjon\Routing\MiddlewareInterface;
use Earjon\Routing\RequestHandlerInterface;
use JsonException;

final class ApiMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly ApiResponder $responder = new ApiResponder())
    {
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        if (!$this->acceptsJson($request->header('accept'))) {
            return $this->responder->error(
                406,
                'not_acceptable',
                'This API only produces JSON responses.'
            );
        }

        try {
            return $handler->handle($request);
        } catch (HttpException $exception) {
            return $this->responder->fromException($exception);
        } catch (JsonException $exception) {
            return $this->responder->error(
                500,
                'response_encoding_failed',
                'The API response could not be encoded as JSON.'
            );
        }
    }

    private function acceptsJson(?string $header): bool
    {
        if ($header === null || trim($header) === '') {
            return true;
        }

        $bestSpecificity = -1;
        $bestQuality = 0.0;
        foreach (explode(',', $header) as $range) {
            $parts = array_map('trim', explode(';', $range));
            $mediaType = strtolower(array_shift($parts) ?? '');
            $specificity = match ($mediaType) {
                'application/json' => 2,
                'application/*' => 1,
                '*/*' => 0,
                default => -1,
            };
            if ($specificity < 0) {
                continue;
            }

            $quality = 1.0;
            foreach ($parts as $parameter) {
                if (preg_match('/^q\s*=\s*(.+)$/i', $parameter, $matches) === 1) {
                    $quality = is_numeric($matches[1]) ? (float) $matches[1] : 0.0;
                    if ($quality < 0.0 || $quality > 1.0) {
                        $quality = 0.0;
                    }
                    break;
                }
            }
            if ($specificity > $bestSpecificity
                || ($specificity === $bestSpecificity && $quality > $bestQuality)) {
                $bestSpecificity = $specificity;
                $bestQuality = $quality;
            }
        }

        return $bestSpecificity >= 0 && $bestQuality > 0.0;
    }
}
