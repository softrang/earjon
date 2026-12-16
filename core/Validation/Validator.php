<?php

declare(strict_types=1);

namespace Earjon\Validation;

use InvalidArgumentException;

final class Validator
{
    /**
     * Validate input and return only declared fields. Rules are pipe-delimited strings or lists
     * such as "required|string|min:3".
     *
     * @param array<string, mixed> $input
     * @param array<string, string|list<string>> $rules
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function validate(array $input, array $rules): array
    {
        $validated = [];
        $errors = [];

        foreach ($rules as $field => $fieldRules) {
            if (!is_string($field) || $field === '') {
                throw new InvalidArgumentException('Validation field names must be non-empty strings.');
            }
            $checks = $this->normalizeRules($fieldRules);
            $present = array_key_exists($field, $input);
            $value = $present ? $input[$field] : null;

            if (in_array('required', $checks, true) && $this->isEmpty($value, $present)) {
                $errors[$field][] = 'This field is required.';
                continue;
            }
            if (!$present || ($value === null && in_array('nullable', $checks, true))) {
                if ($present) {
                    $validated[$field] = $value;
                }
                continue;
            }

            foreach ($checks as $check) {
                if (in_array($check, ['required', 'nullable'], true)) {
                    continue;
                }
                $message = $this->validateRule(
                    $field,
                    $value,
                    $check,
                    in_array('integer', $checks, true)
                );
                if ($message !== null) {
                    $errors[$field][] = $message;
                }
            }
            if (!isset($errors[$field])) {
                $validated[$field] = $value;
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $validated;
    }

    /** @param string|list<string> $rules
     *  @return list<string>
     */
    private function normalizeRules(string|array $rules): array
    {
        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }
        if (!array_is_list($rules)) {
            throw new InvalidArgumentException('Field validation rules must be a list of strings.');
        }
        foreach ($rules as $rule) {
            if (!is_string($rule) || trim($rule) === '') {
                throw new InvalidArgumentException('Each validation rule must be a non-empty string.');
            }
        }

        return array_map('trim', $rules);
    }

    private function validateRule(string $field, mixed $value, string $rule, bool $numeric = false): ?string
    {
        [$name, $argument] = array_pad(explode(':', $rule, 2), 2, null);
        return match ($name) {
            'string' => is_string($value) ? null : sprintf('The %s field must be a string.', $field),
            'integer' => $this->isInteger($value) ? null : sprintf('The %s field must be an integer.', $field),
            'boolean' => in_array($value, [true, false, 0, 1, '0', '1'], true)
                ? null
                : sprintf('The %s field must be a boolean.', $field),
            'email' => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                ? null
                : sprintf('The %s field must be a valid email address.', $field),
            'min' => $this->compareBound($field, $value, $argument, true, $numeric),
            'max' => $this->compareBound($field, $value, $argument, false, $numeric),
            'in' => $this->inSet($field, $value, $argument),
            default => throw new InvalidArgumentException(sprintf('Unknown validation rule "%s".', $name)),
        };
    }

    private function compareBound(
        string $field,
        mixed $value,
        ?string $argument,
        bool $minimum,
        bool $numeric
    ): ?string
    {
        if ($argument === null || !is_numeric($argument) || (float) $argument < 0) {
            throw new InvalidArgumentException('The min and max rules require a non-negative numeric argument.');
        }
        $bound = (float) $argument;
        if ($numeric && (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)))) {
            $actual = (float) $value;
        } elseif ($numeric) {
            return sprintf('The %s field must be numeric for this rule.', $field);
        } elseif (is_string($value)) {
            $actual = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        } elseif (is_int($value) || is_float($value)) {
            $actual = $value;
        } elseif (is_array($value)) {
            $actual = count($value);
        } else {
            return sprintf('The %s field must be a string, number, or array for this rule.', $field);
        }

        $valid = $minimum ? $actual >= $bound : $actual <= $bound;
        if ($valid) {
            return null;
        }

        return $minimum
            ? sprintf('The %s field must be at least %s.', $field, $argument)
            : sprintf('The %s field must not exceed %s.', $field, $argument);
    }

    private function inSet(string $field, mixed $value, ?string $argument): ?string
    {
        if ($argument === null || $argument === '') {
            throw new InvalidArgumentException('The in rule requires a comma-separated list.');
        }
        $allowed = explode(',', $argument);
        if (is_scalar($value) && in_array((string) $value, $allowed, true)) {
            return null;
        }

        return sprintf('The %s field contains an unsupported value.', $field);
    }

    private function isInteger(mixed $value): bool
    {
        if (is_int($value)) {
            return true;
        }

        return is_string($value) && filter_var($value, FILTER_VALIDATE_INT) !== false;
    }

    private function isEmpty(mixed $value, bool $present): bool
    {
        return !$present || $value === null || $value === ''
            || (is_string($value) && trim($value) === '');
    }
}
