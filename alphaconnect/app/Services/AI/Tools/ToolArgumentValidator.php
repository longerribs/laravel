<?php

namespace App\Services\AI\Tools;

use Carbon\Carbon;

final class ToolArgumentValidator
{
    /**
     * @return array{valid: bool, args: array<string, mixed>, errors: array<string, string>}
     */
    public function validate(ToolDefinition $definition, array $rawArgs): array
    {
        $properties = $definition->parameters['properties'] ?? [];
        $required = $definition->parameters['required'] ?? [];
        $errors = [];
        $validated = [];

        foreach ($rawArgs as $key => $value) {
            if (!array_key_exists($key, $properties)) {
                $errors[$key] = 'Unknown argument.';
            }
        }

        foreach ($required as $reqKey) {
            if (!array_key_exists($reqKey, $rawArgs) || $rawArgs[$reqKey] === null || $rawArgs[$reqKey] === '') {
                $errors[$reqKey] = 'This field is required.';
            }
        }

        foreach ($properties as $key => $spec) {
            if (!array_key_exists($key, $rawArgs) || $rawArgs[$key] === null) {
                if (array_key_exists('default', $spec)) {
                    $validated[$key] = $spec['default'];
                }
                continue;
            }

            $value = $rawArgs[$key];
            $type = $spec['type'] ?? 'string';

            $coerced = $this->coerce($value, $type);
            if ($coerced === null && $value !== null) {
                $errors[$key] = "Expected {$type}.";
                continue;
            }

            if ($type === 'string') {
                $str = trim((string) $coerced);
                if (isset($spec['minLength']) && mb_strlen($str) < (int) $spec['minLength']) {
                    $errors[$key] = "Must be at least {$spec['minLength']} characters.";
                    continue;
                }
                if (isset($spec['maxLength']) && mb_strlen($str) > (int) $spec['maxLength']) {
                    $errors[$key] = "Must be at most {$spec['maxLength']} characters.";
                    continue;
                }
                if (($spec['format'] ?? null) === 'date' && !$this->isValidDate($str)) {
                    $errors[$key] = 'Must be a valid YYYY-MM-DD date.';
                    continue;
                }
                if (($spec['format'] ?? null) === 'month' && !$this->isValidMonth($str)) {
                    $errors[$key] = 'Must be a valid YYYY-MM month.';
                    continue;
                }
                $coerced = $str;
            }

            if (($type === 'integer' || $type === 'number')) {
                if (isset($spec['min']) && $coerced < $spec['min']) {
                    $errors[$key] = "Must be at least {$spec['min']}.";
                    continue;
                }
                if (isset($spec['max']) && $coerced > $spec['max']) {
                    $errors[$key] = "Must be at most {$spec['max']}.";
                    continue;
                }
            }

            if (isset($spec['enum']) && !in_array($coerced, $spec['enum'], true)) {
                $errors[$key] = 'Must be one of: ' . implode(', ', $spec['enum']) . '.';
                continue;
            }

            $validated[$key] = $coerced;
        }

        return [
            'valid' => $errors === [],
            'args' => $validated,
            'errors' => $errors,
        ];
    }

    private function coerce(mixed $value, string $type): mixed
    {
        return match ($type) {
            'string' => is_scalar($value) ? (string) $value : null,
            'integer' => is_int($value)
                ? $value
                : (is_numeric($value) && (string) (int) $value === trim((string) $value) ? (int) $value : null),
            'number' => is_numeric($value) ? (float) $value : null,
            'boolean' => is_bool($value)
                ? $value
                : match (strtolower((string) $value)) {
                        'true', '1' => true,
                        'false', '0' => false,
                        default => null,
                    },
            default => null,
        };
    }

    private function isValidDate(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);

            return $parsed !== false && $parsed->format('Y-m-d') === $value;
        } catch (\Throwable) {
            return false;
        }
    }

    private function isValidMonth(string $value): bool
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $value)) {
            return false;
        }
        try {
            $parsed = Carbon::createFromFormat('Y-m', $value);

            return $parsed !== false && $parsed->format('Y-m') === $value;
        } catch (\Throwable) {
            return false;
        }
    }
}

