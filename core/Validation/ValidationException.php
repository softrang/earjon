<?php

declare(strict_types=1);

namespace Earjon\Validation;

use Earjon\Http\HttpException;

final class ValidationException extends HttpException
{
    /**
     * @param array<string, list<string>> $errors
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(
            'The submitted data is invalid.',
            422,
            'validation_failed',
            ['fields' => $errors]
        );
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }
}
